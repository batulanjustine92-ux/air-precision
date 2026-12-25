<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('display_errors','0');ini_set('log_errors','0');
$action=$argv[1]??'';
$stdinKey=$argc===3&&$argv[2]==='--stdin-key';
if(!in_array($action,['status','balance','catalog','probe'],true)
    ||($argc!==2&&!$stdinKey)||($action==='status'&&$stdinKey)||($action==='probe'&&!$stdinKey)){
    fwrite(STDERR,"Usage: php smm-readonly-check.php status | balance|catalog [--stdin-key] | probe --stdin-key\n");exit(1);
}
require_once __DIR__.'/SmmReadOnlyClient.php';
try{
    $path=__DIR__.'/config.php';
    if(!is_file($path)||is_link($path)||(fileperms($path)&0077)!==0)throw new RuntimeException('PRIVATE_CONFIG_REQUIRED');
    $config=require $path;
    if(!is_array($config)||($config['mode']??null)!=='sandbox'||($config['origin']??null)!=='https://air-staging.suavetaps.xyz')throw new RuntimeException('PROTECTED_STAGING_REQUIRED');
    // Explicit one-shot opt-in: read a credential from private stdin only,
    // never from argv, never persist it, never alter the installed config.
    if($stdinKey){
        $key=fgets(STDIN,514);
        if($key===false)throw new RuntimeException('MISSING_CREDENTIALS');
        $key=rtrim($key,"\r\n");
        if($key===''||strlen($key)>512||preg_match('/[\x00-\x20\x7f]/',$key))throw new RuntimeException('MISSING_CREDENTIALS');
        $config['smm_readonly_enabled']=true;
        $config['smm_provider_api_key']=$key;
        unset($key);
    }
    $client=new SmmReadOnlyClient($config);
    $out=match($action){
        'status'=>$client->status(),
        'balance'=>['network_tested'=>true]+$client->fetchBalance(),
        'catalog'=>['network_tested'=>true,'service_count'=>count($client->fetchServices()),'imported'=>0],
        'probe'=>['network_tested'=>true,'balance'=>$client->fetchBalance(),'service_count'=>count($client->fetchServices()),'imported'=>0,'write_actions_enabled'=>false],
    };
    echo json_encode($out,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}catch(Throwable $e){
    $fixed=['PRIVATE_CONFIG_REQUIRED','PROTECTED_STAGING_REQUIRED','TRANSPORT_DISABLED','ENDPOINT_NOT_ALLOWED','MISSING_CREDENTIALS','CURL_UNAVAILABLE','TIMEOUT','TRANSPORT_ERROR','UPSTREAM_HTTP_ERROR','UPSTREAM_REJECTED','INVALID_RESPONSE','RESPONSE_TOO_LARGE'];
    $code=in_array($e->getMessage(),$fixed,true)?$e->getMessage():'DIAGNOSTIC_FAILED';
    fwrite(STDERR,$code."\n");exit(1);
}
