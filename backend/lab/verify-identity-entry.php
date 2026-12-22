<?php
declare(strict_types=1);
ini_set('display_errors','0');header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
if(!airLabAuthorized()||($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(403);exit('{"error":"Private staging access required"}');}
$parent=realpath(dirname(__DIR__,2));if($parent===false||!extension_loaded('pdo_sqlite')){http_response_code(503);exit('{"error":"Private storage unavailable"}');}
$checks=[];$folder=null;$auth=null;$guest=null;$a=null;$b=null;$inspect=null;
try {
    $candidate=$parent.'/.air-identity-test-'.bin2hex(random_bytes(16));if(!mkdir($candidate,0700))throw new RuntimeException('Private storage');
    $folder=$candidate;
    $path=$folder.'/auth.sqlite';$auth=new AirDemoIdentity($path);chmod($path,0600);
    $pw=bin2hex(random_bytes(16));$newPw=bin2hex(random_bytes(16));
    $one=$auth->register('demo-alpha',$pw);$two=$auth->register('demo-beta',bin2hex(random_bytes(16)));
    $checks['distinct_identity_keys']=$one['db_key']!==$two['db_key']&&$one['id']!==$two['id'];
    $inspect=new PDO('sqlite:'.$path);$hash=$inspect->query('SELECT password_hash FROM demo_identity LIMIT 1')->fetchColumn();
    $checks['password_hashed']=is_string($hash)&&$hash!==$pw&&password_verify($pw,$hash);
    $checks['valid_signin']=$auth->login('demo-alpha',$pw)['id']===$one['id'];
    $checks['wrong_password_denied']=$auth->login('demo-alpha',bin2hex(random_bytes(16)))===null;
    try{$auth->register('not-demo',$pw);$checks['non_demo_username_denied']=false;}catch(InvalidArgumentException $e){$checks['non_demo_username_denied']=true;}
    $changed=$auth->changePassword((int)$one['id'],$pw,$newPw);
    $checks['password_version_rotates']=$changed!==null&&(int)$changed['credential_version']===(int)$one['credential_version']+1;
    $checks['old_password_denied']=$auth->login('demo-alpha',$pw)===null;
    $auth=null;$auth=new AirDemoIdentity($path);
    $checks['identity_persists_after_reopen']=$auth->login('demo-alpha',$newPw)['db_key']===$one['db_key'];
    $guest=new AirDemoStore($folder.'/guest.sqlite');$guest->install($schema);$guest->seed(1001);$guest->updatePreferences(1001,'light','EUR','en');
    $a=new AirDemoStore($folder.'/alpha.sqlite');$a->install($schema);$a->seed(1001);$a->updatePreferences(1001,'dark','USD','en');
    $b=new AirDemoStore($folder.'/beta.sqlite');$b->install($schema);$b->seed(1001);
    $checks['workspace_data_isolated']=$guest->preferences(1001)['currency']==='EUR'&&$a->preferences(1001)['currency']==='USD'&&$b->preferences(1001)['currency']==='PHP';
    $inspect->exec('UPDATE demo_auth_rate SET attempts=12 WHERE id=1');
    try{$auth->login('demo-alpha',$newPw);$checks['durable_throttle_denied']=false;}catch(DomainException $e){$checks['durable_throttle_denied']=true;}
} catch(Throwable $e){$checks['unexpected_error']=false;}
finally{
    $auth=null;$inspect=null;$guest=null;$a=null;$b=null;
    if($folder!==null){
        foreach(['auth.sqlite','guest.sqlite','alpha.sqlite','beta.sqlite'] as $db)foreach(['','-journal','-wal','-shm'] as $suffix){$file=$folder.'/'.$db.$suffix;if(is_file($file))@unlink($file);}
        $checks['temporary_files_removed']=@rmdir($folder);
    }else $checks['temporary_files_removed']=false;
}
$passed=count(array_filter($checks));$all=count($checks)===11&&$passed===11;if(!$all)http_response_code(503);
echo json_encode(['suite'=>'Air demo identity','passed'=>$passed,'total'=>count($checks),'all_passed'=>$all,'checks'=>$checks],JSON_PRETTY_PRINT);
