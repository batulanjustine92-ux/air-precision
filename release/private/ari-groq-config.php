<?php
declare(strict_types=1);
// Install alongside private App.php/config.php, never under public_html.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/AriGroq.php';
ini_set('display_errors','0');
ini_set('log_errors','0');
function ariCliMessage(string $message,int $exit=0):never{fwrite($exit?STDERR:STDOUT,$message."\n");exit($exit);}
if($argc!==3||!in_array($argv[1],['enable','disable','status'],true)){
    ariCliMessage("Usage: php ari-groq-config.php enable|disable|status /absolute/private/config.php\nFor enable, provide the Groq key via piped standard input only; never as an argument.",1);
}
$operation=$argv[1];$file=realpath($argv[2]);$private=realpath(__DIR__);
if(!$file||!$private||dirname($file)!==$private||!is_file($file)||is_link($argv[2])||basename($file)==='ari-groq-config.php')ariCliMessage('Use the installed private configuration file alongside this helper.',1);
try{
    ob_start();try{$config=require $file;}finally{ob_end_clean();}if(!is_array($config))throw new RuntimeException();
    if($operation==='enable'){
        if(!function_exists('stream_isatty')||stream_isatty(STDIN))ariCliMessage('For secret entry, use a silent shell read piped to this command. Never type a key into an echoed terminal.',1);
        $raw=stream_get_contents(STDIN,512);if(!is_string($raw)||strlen($raw)>=512)throw new RuntimeException();
        $key=rtrim($raw,"\r\n");unset($raw);
        AirAriGroqSecret::store($private,$config,true,$key);unset($key);
    }elseif($operation==='disable')AirAriGroqSecret::store($private,$config,false);
    $status=AirAriGroqSecret::status($config,$private);
    ariCliMessage(json_encode($status,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
}catch(Throwable $e){ariCliMessage('Ari configuration was not changed or could not be verified. Check the private directory, host release mode and secret format. No network request was made.',1);}
