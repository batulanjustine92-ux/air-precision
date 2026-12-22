<?php
declare(strict_types=1);
require __DIR__.'/../private/AriGroq.php';
$checks=[];$key='gsk_FICTIONAL_PRIVATE_TEST_KEY_123456';$old='gsk_FICTIONAL_LEGACY_NOT_LIVE_123456';$dir=sys_get_temp_dir().'/air-ari-config-'.bin2hex(random_bytes(8));mkdir($dir,0700);
$path=$dir.'/'.AirAriGroqSecret::FILE;$config=['mode'=>'sandbox','origin'=>'https://air-staging.suavetaps.xyz','db'=>'unrelated.sqlite','private_setting'=>'keep','ari_groq'=>['enabled'=>true,'allow_sandbox'=>true,'api_key'=>$old]];
file_put_contents($dir.'/config.php',"<?php return ".var_export($config,true).";");$originalHash=hash_file('sha256',$dir.'/config.php');
$test=function(string $name,callable $fn)use(&$checks){try{$checks[$name]=$fn()===true;}catch(Throwable $e){$checks[$name]=false;}};
$deny=function(callable $fn):bool {try{$fn();return false;}catch(RuntimeException $e){return true;}};
try{
 $test('missing_sidecar_preserves_legacy',fn()=>AirAriGroqSecret::effective($config,$dir)['api_key']===$old);
 $test('wrong_host_denied_without_file',fn()=>$deny(fn()=>AirAriGroqSecret::store($dir,array_replace($config,['origin'=>'https://air-staging.suavetaps.xyz.evil.test']),true,$key))&&!file_exists($path));
 $test('production_requires_owner_approval',fn()=>$deny(fn()=>AirAriGroqSecret::store($dir,array_replace($config,['mode'=>'production']),true,$key))&&!file_exists($path));
 $test('disabled_release_denied',fn()=>$deny(fn()=>AirAriGroqSecret::store($dir,array_replace($config,['mode'=>'disabled']),true,$key))&&!file_exists($path));
 $test('invalid_key_denied',fn()=>$deny(fn()=>AirAriGroqSecret::store($dir,$config,true,"gsk_bad\r\nheader"))&&!file_exists($path));
 $test('enable_creates_mode_0600',function()use($dir,$config,$key,$path){AirAriGroqSecret::store($dir,$config,true,$key);clearstatcache(true,$path);return ((int)fileperms($path)&0777)===0600&&AirAriGroqSecret::read($dir)===['enabled'=>true,'allow_sandbox'=>true,'api_key'=>$key];});
 $test('status_does_not_include_secret_or_network',function()use($dir,$config,$key,$old){$s=AirAriGroqSecret::status($config,$dir);$encoded=json_encode($s);return $s['enabled']&&$s['valid_key_format']&&$s['allowed_host']&&$s['key_source']==='private sidecar'&&!$s['network_tested']&&!str_contains($encoded,$key)&&!str_contains($encoded,$old);});
 $test('sidecar_overrides_legacy',fn()=>AirAriGroqSecret::effective($config,$dir)['api_key']===$key);
 $test('invalid_rotation_preserves_current',fn()=>$deny(fn()=>AirAriGroqSecret::store($dir,$config,true,'invalid'))&&AirAriGroqSecret::read($dir)['api_key']===$key);
 $test('unsafe_permissions_fail_closed',function()use($dir,$config,$path){chmod($path,0644);$r=AirAriGroqSecret::effective($config,$dir);chmod($path,0600);return $r===AirAriGroqSecret::DISABLED;});
 $test('directory_not_private_fail_closed',function()use($dir,$config,$key,$deny){chmod($dir,0777);$r=AirAriGroqSecret::effective($config,$dir);$forbid=$deny(fn()=>AirAriGroqSecret::store($dir,$config,true,$key));chmod($dir,0700);return $r===AirAriGroqSecret::DISABLED&&$forbid;});
 $test('malformed_sidecar_masks_legacy',function()use($dir,$config,$path,$key){file_put_contents($path,'invalid JSON');$r=AirAriGroqSecret::effective($config,$dir);AirAriGroqSecret::store($dir,$config,true,$key);return $r===AirAriGroqSecret::DISABLED;});
 $test('enabled_production_sidecar_owner_gate',function()use($dir,$config,$key){$p=array_replace($config,['mode'=>'production','owner_approved'=>true]);AirAriGroqSecret::store($dir,$p,true,$key);$s=AirAriGroqSecret::read($dir);return $s['enabled']&&!$s['allow_sandbox']&&AirAriGroqSecret::deploymentAllowed($p,$s);});
 $test('rotate_replaces_secret',function()use($dir,$config,$key,$old,$path){AirAriGroqSecret::store($dir,$config,true,$old);$contents=file_get_contents($path);return AirAriGroqSecret::read($dir)['api_key']===$old&&!str_contains($contents,$key)&&((int)fileperms($path)&0777)===0600;});
 $test('disable_removes_sidecar_key_and_masks_legacy',function()use($dir,$config,$path,$key,$old){AirAriGroqSecret::store($dir,$config,false);$contents=file_get_contents($path);return AirAriGroqSecret::effective($config,$dir)===AirAriGroqSecret::DISABLED&&!str_contains($contents,$key)&&!str_contains($contents,$old);});
 $test('disable_on_unapproved_mode_still_safe',function()use($dir,$config){AirAriGroqSecret::store($dir,array_replace($config,['mode'=>'disabled']),false);return AirAriGroqSecret::read($dir)===AirAriGroqSecret::DISABLED;});
 $test('symlink_sidecar_fail_closed_and_not_overwritten',function()use($dir,$config,$path,$key,$deny){unlink($path);$target=$dir.'/other';file_put_contents($target,'untouched');if(!symlink($target,$path))return false;$r=AirAriGroqSecret::effective($config,$dir);$forbid=$deny(fn()=>AirAriGroqSecret::store($dir,$config,true,$key));$same=file_get_contents($target)==='untouched';unlink($path);unlink($target);return $r===AirAriGroqSecret::DISABLED&&$forbid&&$same;});
 $test('config_and_unrelated_settings_preserved',fn()=>hash_file('sha256',$dir.'/config.php')===$originalHash);
 $test('no_temporary_secret_artifacts',fn()=>glob($dir.'/.ari-groq-*.tmp')===[]);
}finally{
 foreach(scandir($dir)?:[] as $f)if($f!=='.'&&$f!=='..')@unlink($dir.'/'.$f);@rmdir($dir);
}
$pass=count(array_filter($checks));echo json_encode(['suite'=>'Ari private sidecar configuration','passed'=>$pass,'total'=>count($checks),'all_passed'=>$pass===count($checks),'checks'=>$checks],JSON_PRETTY_PRINT)."\n";if($pass!==count($checks))exit(1);
