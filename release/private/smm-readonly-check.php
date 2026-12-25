<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
ini_set('display_errors','0');ini_set('log_errors','0');
if($argc!==2||!in_array($argv[1],['status','balance','catalog'],true)){
    fwrite(STDERR,"Usage: php smm-readonly-check.php status|balance|catalog\n");exit(1);
}
require_once __DIR__.'/SmmReadOnlyClient.php';
try{
    $path=__DIR__.'/config.php';
    if(!is_file($path)||is_link($path)||(fileperms($path)&0077)!==0)throw new RuntimeException('PRIVATE_CONFIG_REQUIRED');
    $config=require $path;
    if(!is_array($config)||($config['mode']??null)!=='sandbox'||($config['origin']??null)!=='https://air-staging.suavetaps.xyz')throw new RuntimeException('PROTECTED_STAGING_REQUIRED');
    $client=new SmmReadOnlyClient($config);
    $action=$argv[1];
    $out=match($action){
        'status'=>$client->status(),
        'balance'=>['network_tested'=>true]+$client->fetchBalance(),
        'catalog'=>['network_tested'=>true,'service_count'=>count($client->fetchServices()),'imported'=>0],
    };
    echo json_encode($out,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
}catch(Throwable $e){
    $fixed=['PRIVATE_CONFIG_REQUIRED','PROTECTED_STAGING_REQUIRED','TRANSPORT_DISABLED','ENDPOINT_NOT_ALLOWED','MISSING_CREDENTIALS','CURL_UNAVAILABLE','TIMEOUT','TRANSPORT_ERROR','UPSTREAM_HTTP_ERROR','UPSTREAM_REJECTED','INVALID_RESPONSE','RESPONSE_TOO_LARGE'];
    $code=in_array($e->getMessage(),$fixed,true)?$e->getMessage():'DIAGNOSTIC_FAILED';
    fwrite(STDERR,$code."\n");exit(1);
}
