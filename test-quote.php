<?php
declare(strict_types=1);
require __DIR__.'/quote.php';
$endpoint='https://provider.example.test/api/v2';$key='FAKE_PRIVATE_OWNER_KEY_NOT_REAL';
$state=(object)['services'=>[['service'=>101,'type'=>'Default','min'=>'5','max'=>'100','rate'=>'0.12345678']],
'bal'=>['balance'=>'0.02','currency'=>'USD'],'calls'=>[],'status'=>200,'errno'=>0,'raw'=>null];
$fixture=static function($url,$body,$mime)use($state){
    $p=json_decode($body,true,512,JSON_THROW_ON_ERROR);
    $state->calls[]=[$url,$p,$mime];
    $v=$p['action']==='services'?$state->services:$state->bal;
    return ['status'=>$state->status,'errno'=>$state->errno,'body'=>$state->raw??json_encode($v,JSON_THROW_ON_ERROR)];
};
$q=new PrivateOwnerQuote($endpoint,$key,$fixture);
$checks=[];
$test=static function(string $name,Closure $fn)use(&$checks){try{$checks[$name]=$fn()===true;}catch(Throwable $e){$checks[$name]=false;fwrite(STDERR,$name.': '.$e->getMessage().PHP_EOL);}};
$deny=static function(Closure $fn,string $code):bool{try{$fn();return false;}catch(RuntimeException $e){return $e->getMessage()===$code;}};
$r=$q->quote(101,0,'0.05');
$test('zero_quantity_previews_minimum_without_purchase',static fn()=> $r['preview_quantity']===5&&$r['minimum_quantity']===5&&$r['estimated_debit_usd']==='0.00061729'&&$r['rate_basis_units']===1000&&!$r['purchase_made']);
$test('only_two_read_only_post_actions_and_dummy_key',static fn()=> $state->calls===[
 [$endpoint,['key'=>'FIXTURE_KEY_NOT_REAL','action'=>'services'],'application/json'],
 [$endpoint,['key'=>'FIXTURE_KEY_NOT_REAL','action'=>'balance'],'application/json']]);
$test('shareable_report_has_no_identity_key_service_id_or_destination',static fn()=>!str_contains(json_encode($r),$key)&&!str_contains(json_encode($r),$endpoint)&&!isset($r['service_id'],$r['destination'])&&!$r['live_order_enabled']&&!$r['write_actions_available']);
$r=$q->quote(101,10,'0.05');
$test('explicit_quantity_rate_per_1000',static fn()=> $r['preview_quantity']===10&&$r['estimated_debit_usd']==='0.00123457'&&$r['quote_within_cap']&&$r['balance_sufficient']&&$r['entire_available_provider_balance_within_cap']);
$r=$q->quote(101,10,'0.0001');
$test('cost_above_cap_flagged',static fn()=> !$r['quote_within_cap']&&!$r['entire_available_provider_balance_within_cap']&&!$r['purchase_made']);
$state->bal=['balance'=>'0.0001','currency'=>'USD'];
$r=$q->quote(101,10,'0.05');
$test('insufficient_funds_flagged',static fn()=> !$r['balance_sufficient']&&!$r['purchase_made']);
$state->bal=['balance'=>'0.10','currency'=>'USD'];
$r=$q->quote(101,10,'0.05');
$test('entire_provider_balance_above_cap_flagged_even_when_quote_affordable',static fn()=> $r['balance_sufficient']&&$r['quote_within_cap']&&!$r['entire_available_provider_balance_within_cap']&&$r['funding_no_overdraft_still_requires_owner_verification']);
$state->bal=['balance'=>'0.02','currency'=>'PHP'];
$test('non_usd_base_account_denied',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'USD_ACCOUNT_REQUIRED'));
$state->bal=['balance'=>'0.02','currency'=>'USD'];
$state->services[0]['currency']='EUR';
$test('explicit_non_usd_service_denied',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'USD_SERVICE_REQUIRED'));
unset($state->services[0]['currency']);
$test('below_min_and_above_max_denied',static fn()=> $deny(fn()=>$q->quote(101,1,'0.05'),'PILOT_QUANTITY_OUTSIDE_LIMITS')&&$deny(fn()=>$q->quote(101,101,'0.05'),'PILOT_QUANTITY_OUTSIDE_LIMITS'));
$state->services[0]['rate']='0.123456789';
$test('unrepresentable_precision_denied',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'USD_DECIMAL_NOT_VERIFIED'));
$state->services[0]['rate']='0.12345678';
$state->services[]=$state->services[0];
$test('duplicate_service_id_denied',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'SERVICE_ID_DUPLICATED'));
array_pop($state->services);
$state->services[0]['type']='Package';
$test('nonstandard_service_denied',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'STANDARD_SERVICE_NOT_FOUND'));
$state->services[0]['type']='Default';
$state->raw='{"error":"invalid key"}';
$test('http_200_error_rejected',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'READ_RESPONSE_INVALID'));
$state->raw='{"echo":"FIXTURE_KEY_NOT_REAL"}';
$test('credential_echo_rejected',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'READ_RESPONSE_INVALID'));
$state->raw='invalid json';
$test('malformed_json_rejected',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'READ_RESPONSE_INVALID'));
$state->raw=str_repeat('x',2097153);
$test('oversize_response_rejected',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'READ_RESPONSE_UNAVAILABLE'));
$state->raw=null;$state->status=302;
$test('redirect_denied',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'READ_RESPONSE_UNAVAILABLE'));
$state->status=200;$state->errno=28;
$test('timeout_denied',static fn()=> $deny(fn()=>$q->quote(101,5,'0.05'),'READ_RESPONSE_UNAVAILABLE'));
$state->errno=0;
$test('endpoint_shapes_rejected_without_request',static function()use($key,$fixture,$deny){
 foreach(['http://provider.example.test/api/v2','https://127.0.0.1/api/v2','https://user@provider.example.test/api/v2','https://provider.example.test:8443/api/v2','https://provider.example.test/api/v2?key=x','https://provider.example.test/../api'] as $bad)
    if(!$deny(fn()=>new PrivateOwnerQuote($bad,$key,$fixture),'ENDPOINT_INVALID'))return false;
 return true;
});
$test('invalid_cap_fails_before_reads',static function()use($q,$state,$deny){$before=count($state->calls);return $deny(fn()=>$q->quote(101,5,'0'),'PILOT_CAP_INVALID')&&count($state->calls)===$before;});
$test('all_requests_remained_read_only',static fn()=>count(array_filter($state->calls,fn($c)=>!in_array($c[1]['action'],['services','balance'],true)))===0);
$pass=count(array_filter($checks));echo json_encode(['passed'=>$pass,'total'=>count($checks),'all_passed'=>$pass===count($checks),'checks'=>$checks],JSON_PRETTY_PRINT).PHP_EOL;exit($pass===count($checks)?0:1);
