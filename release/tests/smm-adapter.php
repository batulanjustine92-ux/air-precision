<?php
declare(strict_types=1);
require_once __DIR__.'/../private/App.php';
$count=0;
function ok(bool $value,string $name):void {
    global $count;
    if(!$value)throw new RuntimeException('FAIL '.$name);
    ++$count;echo "PASS $name\n";
}
function denied(callable $fn,int $status):bool {
    try{$fn();return false;}catch(AirError $e){return $e->status===$status;}
}
$cfg=['mode'=>'sandbox','smmworld'=>['enabled'=>true,'api_key'=>'fixture-config-key']];
putenv('AIR_SMMWORLD_API_KEY=fixture-env-key');
try {
    $real=new SmmWorldAdapter($cfg);
    ok(!$real->enabled(),'Hard disabled even with configuration flag and fake credentials');
    ok(denied(fn()=>$real->balance(),503),'Balance without fixture blocked');
    ok(denied(fn()=>$real->services(),503),'Services without fixture blocked');
    ok(denied(fn()=>$real->add(['service'=>101]),503),'Dispatch without fixture blocked');
    ok(denied(fn()=>$real->refill('1'),503),'Refill without fixture blocked');
    ok(denied(fn()=>$real->cancel(['1']),503),'Cancellation without fixture blocked');
    $captured=[];$transport=function($url,$p)use(&$captured){
        $captured=$p;
        return match($p['action']){
            'balance'=>['balance'=>'12.3400','currency'=>'USD','private'=>'not returned'],
            'services'=>[['service'=>101,'name'=>'Sample original artwork','rate'=>'1.20','min'=>1,'max'=>5,'extra'=>'not returned']],
            'add'=>['order'=>'99','extra'=>'not returned'],
            'status'=>['status'=>'pending','extra'=>'not returned'],
            'refill'=>['refill'=>'55','extra'=>'not returned'],
            'cancel'=>['ok'=>true,'extra'=>'not returned'],
        };
    };
    $fixture=new SmmWorldAdapter($cfg,$transport);
    ok(!$fixture->enabled(),'Fixture remains offline');
    ok($fixture->balance()===['balance'=>'12.3400','currency'=>'USD'],'Balance normalized without unexpected fields');
    ok(count($fixture->services())===1 && !isset($fixture->services()[0]['extra']),'Services filtered');
    ok($fixture->add(['key'=>'caller-key','action'=>'balance','quantity'=>1])===['order'=>'99'],'Fictional dispatch response filtered');
    ok($captured['key']==='TEST_FAKE_KEY_DO_NOT_USE'&&$captured['action']==='add','Reserved action/key cannot be overridden');
    ok($fixture->status('99')===['status'=>'pending'],'Fictional status normalized');
    ok($fixture->refill('99')===['refill'=>'55'],'Fictional refill normalized');
    ok($fixture->cancel(['99'])===['ok'=>true,'count'=>1],'Fictional cancel requires confirmation');
    ok(denied(fn()=>(new SmmWorldAdapter(['mode'=>'production'],$transport))->balance(),503),'Fixtures unavailable outside sandbox');
    ok(denied(fn()=>(new SmmWorldAdapter(['mode'=>'sandbox','smmworld'=>['api_url'=>'https://example.invalid/']],$transport))->balance(),503),'Non-allowlisted endpoint blocked');
    ok(denied(fn()=>(new SmmWorldAdapter($cfg,fn()=>['balance'=>'not numeric']))->balance(),502),'Invalid decimal rejected');
    ok(denied(fn()=>(new SmmWorldAdapter($cfg,fn()=>['error'=>'private details']))->services(),502),'Fixture error rejected');
    ok(denied(fn()=>(new SmmWorldAdapter($cfg,fn()=>['ok'=>false]))->cancel(['99']),502),'Unconfirmed cancellation is not success');
    try{(new SmmWorldAdapter($cfg,fn()=>throw new RuntimeException('private-fixture-error')))->balance();throw new RuntimeException('Expected denial');}
    catch(AirError $e){ok($e->status===502&&!str_contains($e->getMessage(),'private-fixture-error'),'Transport error is generic');}
} finally { putenv('AIR_SMMWORLD_API_KEY'); }
echo "$count offline adapter checks passed. No network transport used.\n";
