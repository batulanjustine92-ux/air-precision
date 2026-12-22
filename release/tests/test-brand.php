<?php
declare(strict_types=1);
require __DIR__.'/../private/App.php';
$path=tempnam(sys_get_temp_dir(),'air-brand-');$results=[];
try {
 ini_set('session.use_cookies','0');session_start();$_SESSION['csrf']=bin2hex(random_bytes(32));
 $cfg=['db'=>$path,'mode'=>'sandbox','manual_payment_enabled'=>false,'policy_url'=>'','privacy_url'=>'','payment_instructions'=>''];$app=new AirApp($cfg);
 $app->db->exec(file_get_contents(__DIR__.'/../private/schema.sql'));$schemaVersion=(int)$app->db->query('PRAGMA user_version')->fetchColumn();
 foreach(['owner','customer','operator'] as $role){$app->write("INSERT INTO users(email,name,password_hash,role,verified_at) VALUES(?,?,?,?,CURRENT_TIMESTAMP)",[$role.'@example.test',$role,password_hash('fictional-password',PASSWORD_DEFAULT),$role]);$ids[$role]=$app->id();}
 $login=function($role)use($app,$ids){$_SESSION['uid']=$ids[$role];$_SESSION['version']=(int)$app->row('SELECT session_version FROM users WHERE id=?',[$ids[$role]])['session_version'];};
 $test=function($name,$fn)use(&$results){try{$results[$name]=(bool)$fn();}catch(Throwable $e){$results[$name]=false;echo "FAIL $name: ".$e->getMessage()."\n";}};
 $deny=function($fn,$status=400){try{$fn();return false;}catch(AirError $e){return $e->status===$status;}};
 $dispatch=fn($action,$p=[])=>$app->dispatch($action,$p);
 $profile=['display_name'=>'Air Example','tagline'=>'Quality first','description'=>'Public fictional brand description','legal_name'=>'Air Example Studio','public_email'=>'hello@example.test'];
 $test('before-migration-public-default-safe',fn()=>$dispatch('session')['branding']['display_name']===''&&$dispatch('session')['announcements']===[]);
 $test('guest-cannot-update',fn()=>$deny(fn()=>$dispatch('adm_brand_save',$profile),401));
 $app->write('INSERT INTO announcements(body) VALUES(?)',['Legacy members-only note']);$app->db->exec(file_get_contents(__DIR__.'/../private/migration-5.sql'));$app->db->exec(file_get_contents(__DIR__.'/../private/migration-5.sql'));
 $test('legacy-migration-idempotent',fn()=>(int)$app->row('SELECT COUNT(*) n FROM adm_broadcasts')['n']===1&&(int)$app->db->query('PRAGMA user_version')->fetchColumn()===$schemaVersion);
 $test('guest-not-shown-legacy-note',fn()=>$dispatch('session')['announcements']===[]);
 $login('customer');$test('legacy-note-preserved-for-members',fn()=>$dispatch('dashboard')['announcements'][0]['body']==='Legacy members-only note');
 $test('customer-cannot-view-owner',fn()=>$deny(fn()=>$dispatch('adm_brand_get'),403));
 $test('customer-cannot-save',fn()=>$deny(fn()=>$dispatch('adm_brand_save',$profile),403));
 $login('operator');$test('operator-cannot-save',fn()=>$deny(fn()=>$dispatch('adm_brand_save',$profile),403));
 $login('owner');$test('owner-profile-save',fn()=>$dispatch('adm_brand_save',$profile)['ok']&&$dispatch('session')['branding']['display_name']==='Air Example');
 $test('profile-persist',fn()=>(new AirApp($cfg))->brandPublic()['tagline']==='Quality first');
 $test('reject-extra-fields',fn()=>$deny(fn()=>$dispatch('adm_brand_save',$profile+['token'=>'secret'])));
 $test('reject-email',fn()=>$deny(fn()=>$dispatch('adm_brand_save',array_replace($profile,['public_email'=>'notmailto'])))&&$dispatch('session')['branding']['public_email']==='hello@example.test');
 $chunk=fn($k,$v)=>pack('N',strlen($v)).$k.$v.pack('N',crc32($k.$v));$png=fn($w,$h,$pixels)=>"\x89PNG\r\n\x1a\n".$chunk('IHDR',pack('NNCCCCC',$w,$h,8,6,0,0,0)).$chunk('IDAT',gzcompress($pixels)).$chunk('IEND','');$raw=$png(1,1,"\0\xa8\xbf\xc0\xff");$uri='data:image/png;base64,'.base64_encode($raw);
 $test('safe-PNG-logo-persists',fn()=>$dispatch('adm_brand_asset',['kind'=>'logo','image'=>$uri])['ok']&&str_starts_with($dispatch('session')['branding']['logo'],'data:image/png;base64,'));
 $test('safe-PNG-favicon-persists',fn()=>$dispatch('adm_brand_asset',['kind'=>'favicon','image'=>$uri])['ok']&&str_starts_with($dispatch('session')['branding']['favicon'],'data:image/png;base64,'));
 foreach([
   'svg'=>'data:image/svg+xml;base64,'.base64_encode('<svg><script>alert(1)</script></svg>'),
   'remote'=>'https://example.test/logo.png',
   'incorrect-crc'=>'data:image/png;base64,'.base64_encode(substr($raw,0,-1).'x'),
   'extra-trailing'=>'data:image/png;base64,'.base64_encode($raw.'<script>alert(1)</script>'),
   'oversized'=>'data:image/png;base64,'.base64_encode($png(256,256,"\0")),
   'invalid-scanline'=>'data:image/png;base64,'.base64_encode($png(1,1,"\x05\x11\x22\x33\xff")),
   'raster-length'=>'data:image/png;base64,'.base64_encode($png(1,1,"\0")),
   'byte-limit'=>'data:image/png;base64,'.str_repeat('AAAA',3000),
   'bad-base64'=>'data:image/png;base64,not-base64!!!'
 ] as $name=>$bad)$test('reject-asset-'.$name,fn()=>$deny(fn()=>$dispatch('adm_brand_asset',['kind'=>'logo','image'=>$bad])));
 $test('favicon-square-limit',fn()=>$deny(fn()=>$dispatch('adm_brand_asset',['kind'=>'favicon','image'=>'data:image/png;base64,'.base64_encode($png(2,1,"\0".str_repeat("\x11",8)))])));
 $test('clear-logo',fn()=>$dispatch('adm_brand_asset',['kind'=>'logo','image'=>''])['ok']&&$dispatch('session')['branding']['logo']==='');
 $now=time();$p=['id'=>0,'title'=>'Future fixture','body'=>'Scheduled fictional announcement','audience'=>'everyone','starts_at'=>$now+120,'expires_at'=>$now+600];
 $draft=$dispatch('adm_brand_draft',$p)['broadcast']['id'];
 $test('draft-hidden-from-public-session',fn()=>!in_array($draft,array_column($dispatch('session')['announcements'],'id')));
 $test('preview-no-publication',fn()=>$dispatch('adm_brand_preview',['id'=>$draft])['preview_only']&&$dispatch('adm_brand_preview',['id'=>$draft])['broadcast']['state']==='draft');
 $test('scheduled-publish',fn()=>$dispatch('adm_brand_publish',['id'=>$draft])['broadcast']['visibility']==='scheduled'&&!in_array($draft,array_column($dispatch('session')['announcements'],'id')));
 $test('published-edit-denied',fn()=>$deny(fn()=>$dispatch('adm_brand_draft',array_replace($p,['id'=>$draft])),409));
 // Rehearse time passage without waiting or real scheduler.
 $app->write('UPDATE adm_broadcasts SET starts_at=?,expires_at=? WHERE id=?',[$now-1,$now+300,$draft]);
 $test('schedule-active-at-time',fn()=>in_array($draft,array_column($dispatch('session')['announcements'],'id')));
 $app->write('UPDATE adm_broadcasts SET starts_at=?,expires_at=? WHERE id=?',[$now-500,$now-1,$draft]);
 $test('expired-hidden',fn()=>!in_array($draft,array_column($dispatch('session')['announcements'],'id')));
 $test('expiry-not-before-start',fn()=>$deny(fn()=>$dispatch('adm_brand_draft',array_replace($p,['expires_at'=>$now]))));
 $test('unknown-audience-denied',fn()=>$deny(fn()=>$dispatch('adm_brand_draft',array_replace($p,['audience'=>'unknown']))));
 $live=[];foreach(['everyone','customers','staff','members'] as $aud){$r=$dispatch('adm_brand_draft',array_replace($p,['title'=>'Fixture '.$aud,'audience'=>$aud,'starts_at'=>$now-1,'expires_at'=>null]))['broadcast'];$live[$aud]=$r['id'];$dispatch('adm_brand_publish',['id'=>$r['id']]);}
 $visible=fn()=>array_map('intval',array_column($dispatch('session')['announcements'],'id'));
 $test('owner-audience',fn()=>in_array($live['staff'],$visible(),true)&&in_array($live['members'],$visible(),true)&&!in_array($live['customers'],$visible(),true));
 $login('customer');$test('customer-audience',fn()=>in_array($live['customers'],$visible(),true)&&in_array($live['everyone'],$visible(),true)&&!in_array($live['staff'],$visible(),true));
 $test('customer-cannot-publish-or-preview',fn()=>$deny(fn()=>$dispatch('adm_brand_publish',['id'=>$draft]),403)&&$deny(fn()=>$dispatch('adm_brand_preview',['id'=>$draft]),403));
 unset($_SESSION['uid'],$_SESSION['version']);$test('guest-audience',fn()=>$visible()===[$live['everyone']]);
 $login('owner');$test('archive-hides',fn()=>$dispatch('adm_brand_archive',['id'=>$live['everyone']])['ok']&&!in_array($live['everyone'],$visible(),true));
 $test('archive-cannot-publish',fn()=>$deny(fn()=>$dispatch('adm_brand_publish',['id'=>$live['everyone']]),409));
 $test('legacy-immediate-form-preserved',fn()=>$dispatch('announcement',['body'=>'Compatibility note'])['ok']&&in_array('Compatibility note',array_column($dispatch('dashboard')['announcements'],'body'),true));
 $test('audited',fn()=>(int)$app->row("SELECT COUNT(*) n FROM audit WHERE action='brand:save'")['n']===1&&(int)$app->row("SELECT COUNT(*) n FROM audit WHERE action='announcement:publish'")['n']===6);
 unset($app);
}finally{@unlink($path);}
echo json_encode(['passed'=>count(array_filter($results)),'total'=>count($results),'results'=>$results],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
exit(in_array(false,$results,true)?1:0);
