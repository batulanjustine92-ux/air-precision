<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: no-referrer');
function out(array $v,int $s=200):never{http_response_code($s);echo json_encode($v,JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
try{
    $root=realpath((string)($_SERVER['DOCUMENT_ROOT']??''));$config=realpath(getenv('AIR_CONFIG')?:dirname(__DIR__).'/air-private/config.php');
    if(!$root||!$config||str_starts_with($config,$root.'/')||!is_file($config))out(['error'=>'Release configuration not installed'],503);
    $c=require $config;$mode=$c['mode']??'disabled';$https=($_SERVER['HTTPS']??'')==='on'||($_SERVER['HTTPS']??'')==='1';
    if(!$https||!in_array($mode,['sandbox','production'],true))out(['error'=>'Release not enabled'],503);
    if(!isset($c['origin'])||$c['origin']!=='https://'.($_SERVER['HTTP_HOST']??''))out(['error'=>'Host not configured'],403);
    if($mode==='sandbox'&&(strtolower((string)($_SERVER['AUTH_TYPE']??''))!=='basic'||empty($_SERVER['REMOTE_USER'])))out(['error'=>'Protected sandbox only'],403);
    if($mode==='production'&&(!($c['owner_approved']??false)||!($c['mail_enabled']??false)||!filter_var($c['mail_from']??'',FILTER_VALIDATE_EMAIL)||!filter_var($c['policy_url']??'',FILTER_VALIDATE_URL)||!str_starts_with((string)$c['policy_url'],'https://')||!filter_var($c['privacy_url']??'',FILTER_VALIDATE_URL)||!str_starts_with((string)$c['privacy_url'],'https://')||(($c['manual_payment_enabled']??false)&&empty($c['payment_instructions']))))out(['error'=>'Production release gates not configured'],503);
    $dir=realpath(dirname((string)($c['db']??'')));$db=realpath((string)($c['db']??''));
    if(!$dir||$dir===$root||str_starts_with($dir,$root.'/')||!$db||str_starts_with($db,$root.'/')||!is_file($db))out(['error'=>'Private database not provisioned'],503);
    $appFile=realpath(dirname($config).'/App.php');if(!$appFile||str_starts_with($appFile,$root.'/'))out(['error'=>'Private application unavailable'],503);
    require $appFile;
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');session_name('AIR_RC');session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);session_start();$_SESSION['csrf']??=bin2hex(random_bytes(32));
    if(time()-($_SESSION['seen']??time())>3600){$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));}$_SESSION['seen']=time();
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST')out(['error'=>'POST required'],405);
    if(($_SERVER['HTTP_ORIGIN']??'')!==$c['origin']||strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''),2)[0]))!=='application/json')out(['error'=>'Origin or content type rejected'],403);
    $raw=file_get_contents('php://input',false,null,0,16385);if(strlen($raw)>16384)out(['error'=>'Request too large'],413);
    $p=json_decode($raw,true,16,JSON_THROW_ON_ERROR);if(!is_array($p)||!is_string($p['action']??null))out(['error'=>'Invalid request'],400);
    $action=$p['action'];if($action!=='session'&&!hash_equals($_SESSION['csrf'],(string)($_SERVER['HTTP_X_AIR_CSRF']??'')))out(['error'=>'Session expired; refresh'],403);
    $app=new AirApp($c);out($app->dispatch($action,$p));
}catch(AirError $e){out(['error'=>$e->getMessage()],$e->status);}catch(JsonException $e){out(['error'=>'Malformed JSON'],400);}catch(Throwable $e){error_log('Air release: internal failure');out(['error'=>'Request unavailable'],500);}
