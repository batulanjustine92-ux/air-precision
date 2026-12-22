<?php
declare(strict_types=1);
require __DIR__.'/../private/App.php';
$path=tempnam(sys_get_temp_dir(),'air-contacts-');$results=[];
try{
 ini_set('session.use_cookies','0');session_start();$_SESSION['csrf']=bin2hex(random_bytes(32));
 $cfg=['db'=>$path,'mode'=>'sandbox','manual_payment_enabled'=>false,'payment_instructions'=>'','policy_url'=>'','privacy_url'=>''];
 $app=new AirApp($cfg);$app->db->exec(file_get_contents(__DIR__.'/../private/schema.sql'));
 $app->db->exec('DROP TABLE support_contacts'); // Existing v4 installations have no optional table.
 $test=function(string $name,callable $fn)use(&$results){try{$results[$name]=(bool)$fn();}catch(Throwable $e){$results[$name]=false;}};
 $deny=function(callable $fn,int $status=400){try{$fn();return false;}catch(AirError $e){return $e->status===$status;}};
 $login=function(int $id)use($app){$_SESSION['uid']=$id;$_SESSION['version']=(int)$app->row('SELECT session_version FROM users WHERE id=?',[$id])['session_version'];};
 foreach(['owner','customer','operator'] as $role){$app->write("INSERT INTO users(email,name,password_hash,role,verified_at) VALUES(?,?,?,?,CURRENT_TIMESTAMP)",[$role.'@example.test',$role,password_hash('fixture-password',PASSWORD_DEFAULT),$role]);$ids[$role]=$app->id();}
 $blank=['telegram'=>'','facebook'=>'','messenger'=>''];
 $good=['telegram'=>'https://t.me/air_fixture','facebook'=>'https://www.facebook.com/air.fixture','messenger'=>'https://m.me/air.fixture'];
 $exists=fn()=>(bool)$app->row("SELECT name FROM sqlite_master WHERE type='table' AND name='support_contacts'");
 $test('existing_v4_reads_blank_without_writes',fn()=>$app->dispatch('session',[])['support_contacts']===$blank&&!$exists());
 $test('guest_save_denied',fn()=>$deny(fn()=>$app->dispatch('support_contacts_save',$good),401)&&!$exists());
 $login($ids['customer']);$test('customer_save_denied',fn()=>$deny(fn()=>$app->dispatch('support_contacts_save',$good),403)&&!$exists());
 $login($ids['operator']);$test('operator_save_denied',fn()=>$deny(fn()=>$app->dispatch('support_contacts_save',$good),403)&&!$exists());
 $login($ids['owner']);
 $bad=[
  ['telegram','http://t.me/air_fixture'],['telegram','https://t.me.evil.test/air_fixture'],['telegram','https://t.me@evil.test/air_fixture'],['telegram','https://t.me:443/air_fixture'],['telegram','https://t.me/air_fixture?text=oops'],['telegram','https://t.me/share'],['telegram','https://t.me/air_fixture/other'],['telegram','https://t.me/air%2ffixture'],['telegram','https://t.me/air_fixture#oops'],['telegram',"https://t.me/air_fixture\n"],['facebook','https://www.facebook.com/l.php?u=evil.test'],['facebook','https://facebook.com/login'],['facebook','https://facebook.com/profile.php?id=1&next=oops'],['facebook','https://facebook.com/air..fixture'],['facebook','https://m.me/air.fixture'],['messenger','https://messenger.com/login'],['messenger','https://m.me/air.fixture?text=secret'],['messenger','https://www.messenger.com/t/../oops'],['messenger','javascript:alert(1)'],['messenger',str_repeat('x',241)]
 ];
 // Whitespace trim is required for owner input; interior whitespace still fails.
 $bad[9]=['telegram',"https://t.me/air\n_fixture"];
 foreach($bad as $i=>[$key,$value])$test('reject_'.$i,fn()=>$deny(fn()=>$app->dispatch('support_contacts_save',array_replace($good,[$key=>$value])))&&!$exists());
 $test('unknown_fields_rejected',fn()=>$deny(fn()=>$app->dispatch('support_contacts_save',$good+['extra'=>'https://evil.test']))&&!$exists());
 $test('missing_fields_rejected',fn()=>$deny(fn()=>$app->dispatch('support_contacts_save',['telegram'=>$good['telegram']]))&&!$exists());
 $test('owner_save_creates_optional_table',fn()=>$app->dispatch('support_contacts_save',$good)['ok']&&$exists()&&$app->dispatch('settings_get',[])['support_contacts']===$good&&(int)$app->db->query('PRAGMA user_version')->fetchColumn()===6);
 $test('public_session_exposes_only_safe_public_links',fn()=>$app->dispatch('session',[])['support_contacts']===$good);
 $test('persists_and_audited',function()use($cfg,$good,$app){return (new AirApp($cfg))->supportContacts()===$good&&(int)$app->row("SELECT COUNT(*) n FROM audit WHERE action='support_contacts:save'")['n']===1;});
 $test('valid_messenger_and_facebook_profile_urls',function()use($app,$good){$next=array_replace($good,['facebook'=>'https://facebook.com/profile.php?id=12345678','messenger'=>'https://www.messenger.com/t/air.fixture']);return $app->dispatch('support_contacts_save',$next)['ok']&&$app->supportContacts()===$next;});
 $test('atomic_rejection_preserves_existing',function()use($app,$deny,$good){$before=$app->supportContacts();return $deny(fn()=>$app->dispatch('support_contacts_save',array_replace($good,['messenger'=>'https://evil.test/bad'])))&&$app->supportContacts()===$before;});
 $test('clearing_disables_links',fn()=>$app->dispatch('support_contacts_save',$blank)['ok']&&$app->supportContacts()===$blank);
 $app->write("INSERT INTO support_contacts(channel,url) VALUES('telegram','https://t.me.evil.test/air_fixture')");
 $test('invalid_stored_values_never_exposed',fn()=>$app->supportContacts()===$blank);
 $login($ids['customer']);
 $test('customer_view_no_owner_controls',fn()=>$deny(fn()=>$app->dispatch('settings_get',[]),403)&&$app->dispatch('session',[])['support_contacts']===$blank);
 unset($app);
}finally{@unlink($path);}
echo json_encode(['passed'=>count(array_filter($results)),'total'=>count($results),'results'=>$results],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
exit(in_array(false,$results,true)?1:0);
