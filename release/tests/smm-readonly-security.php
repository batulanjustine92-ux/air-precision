<?php
declare(strict_types=1);
require_once __DIR__.'/../private/SmmReadOnlyClient.php';
$ok=0;function check(bool $value,string $name):void{global $ok;if(!$value)throw new RuntimeException('FAIL '.$name);$ok++;echo "PASS $name\n";}
function expect(string $message,callable $fn):bool{try{$fn();return false;}catch(Throwable $e){return $e->getMessage()===$message;}}
$base=['mode'=>'sandbox','origin'=>'https://air-staging.suavetaps.xyz','smm_readonly_enabled'=>true,
'smm_provider_endpoint'=>SmmReadOnlyClient::ENDPOINT,'smm_provider_api_key'=>'FAKE_OWNER_CREDENTIAL_NEVER_SEND'];
$captured=[];$validRow=['service'=>101,'name'=>'Synthetic creative fixture','category'=>'Design','type'=>'Default','rate'=>'0.125','min'=>'1','max'=>'100','refill'=>false,'cancel'=>false];
$respond=fn(string $body,int $status=200,int $errno=0)=>['status'=>$status,'errno'=>$errno,'body'=>$body,'oversize'=>false];
$fixture=function($url,$body,$type)use(&$captured,$validRow,$respond){$captured=[$url,json_decode($body,true),$type];return $respond(match($captured[1]['action']){
'balance'=>'{"balance":"6.00000","currency":"php"}','services'=>json_encode([$validRow+['extra'=>'ignored']]),default=>throw new RuntimeException('unexpected action')});};
$disabled=new SmmReadOnlyClient(array_replace($base,['smm_readonly_enabled'=>false]),$fixture);
check(expect('TRANSPORT_DISABLED',fn()=>$disabled->fetchBalance()),'Disabled fails closed even with fixture');
check($captured===[],'Disabled did not invoke transport');
foreach(['http://my.smmworld.org/api/v2','https://evil.test/api/v2','https://my.smmworld.org/api/v2?debug=1','https://user@my.smmworld.org/api/v2','https://my.smmworld.org:443/api/v2','https://my.smmworld.org/api/v2#fragment','https://my.smmworld.org/other'] as $url){
 $client=new SmmReadOnlyClient(array_replace($base,['smm_provider_endpoint'=>$url]),$fixture);
 check(expect('ENDPOINT_NOT_ALLOWED',fn()=>$client->fetchBalance()),'Non-exact endpoint rejected');
}
foreach([['mode'=>'production'],['origin'=>'https://other.example.test']] as $over){
 check(expect('TRANSPORT_DISABLED',fn()=>(new SmmReadOnlyClient(array_replace($base,$over),$fixture))->fetchBalance()),'Only protected staging allowed');
}
check(expect('MISSING_CREDENTIALS',fn()=>(new SmmReadOnlyClient(array_replace($base,['smm_provider_api_key'=>'']),$fixture))->fetchBalance()),'Missing credential rejected');
check(expect('MISSING_CREDENTIALS',fn()=>(new SmmReadOnlyClient(array_replace($base,['smm_provider_api_key'=>"bad\nkey"]),$fixture))->fetchBalance()),'Control characters in credential rejected');
$c=new SmmReadOnlyClient($base,$fixture);
check($c->fetchBalance()===['balance'=>'6.00000','currency'=>'PHP'],'Balance decimal and currency normalized');
check($captured===[SmmReadOnlyClient::ENDPOINT,['key'=>'FIXTURE_KEY_NOT_REAL','action'=>'balance'],'application/json'],'Exact endpoint, JSON and fake auth only');
$services=$c->fetchServices();check(count($services)===1&&$services[0]['min']===1&&$services[0]['max']===100&&!isset($services[0]['extra']),'Catalog normalized without extra fields');
check($captured[1]===['key'=>'FIXTURE_KEY_NOT_REAL','action'=>'services'],'Catalog payload is read only');
foreach(['add','refill','cancel','refund','request'] as $method){check(!is_callable([$c,$method]),'No callable write/request action '.$method);}
$tests=[
 ['UPSTREAM_REJECTED',$respond('{"error":"FAKE_OWNER_CREDENTIAL_NEVER_SEND"}')],
 ['INVALID_RESPONSE',$respond('<html>gateway</html>')],
 ['INVALID_RESPONSE',$respond('{"balance":"not numeric","currency":"USD"}')],
 ['INVALID_RESPONSE',$respond('{"balance":"6","currency":"FAKE_OWNER_CREDENTIAL_NEVER_SEND"}')],
 ['UPSTREAM_HTTP_ERROR',$respond('{"balance":"6","currency":"USD"}',302)],
 ['UPSTREAM_HTTP_ERROR',$respond('{"error":"upstream"}',500)],
 ['TIMEOUT',$respond('',0,28)],
 ['TRANSPORT_ERROR',$respond('',0,7)],
 ['RESPONSE_TOO_LARGE',$respond(str_repeat('x',2097153))],
 ['INVALID_RESPONSE',$respond('{"balance":"1","currency":"USD","secret":"FIXTURE_KEY_NOT_REAL"}')],
];
foreach($tests as [$err,$result]){
 check(expect($err,fn()=>(new SmmReadOnlyClient($base,fn()=>$result))->fetchBalance()),'Masked and rejected response '.$err);
}
check(expect('TRANSPORT_ERROR',fn()=>(new SmmReadOnlyClient($base,fn()=>throw new RuntimeException('sensitive detail')))->fetchBalance()),'Fixture exception masked');
check(expect('INVALID_RESPONSE',fn()=>(new SmmReadOnlyClient($base,fn()=>$respond(json_encode([$validRow,$validRow]))))->fetchServices()),'Duplicate service ids rejected');
check(expect('INVALID_RESPONSE',fn()=>(new SmmReadOnlyClient($base,fn()=>$respond(json_encode([array_replace($validRow,['min'=>'200','max'=>'100'])]))))->fetchServices()),'Inverted quantity bounds rejected');
check(expect('INVALID_RESPONSE',fn()=>(new SmmReadOnlyClient($base,fn()=>$respond(json_encode([array_replace($validRow,['refill'=>'false'])]))))->fetchServices()),'Invalid boolean flag rejected');
$st=$c->status();check($st['write_actions_enabled']===false&&$st['network_tested']===false&&$st['credentials_configured']===true&&!str_contains(json_encode($st),'FAKE_OWNER'),'Status leaks no key or claimed live test');
echo "$ok read-only security checks passed; no real network access or database used.\n";
