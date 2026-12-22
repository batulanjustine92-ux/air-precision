<?php
declare(strict_types=1);
require_once __DIR__.'/../private/App.php';

$checks=[];$calls=[];$fakeKey='gsk_FICTIONAL_NOT_A_LIVE_KEY_12345';$answer='Review the scope and estimate before confirming your creative work.';
$response=['status'=>200,'body'=>json_encode(['choices'=>[['finish_reason'=>'stop','message'=>['content'=>$answer]]]])];
$mock=static function(string $url,string $key,string $body)use(&$calls,&$response):array{$calls[]=[$url,$key,$body];if($response===null)throw new RuntimeException('Fictional transport error with private detail');return $response;};
$test=function(string $name,callable $f)use(&$checks){try{$checks[$name]=$f()===true;}catch(Throwable $e){$checks[$name]=false;fwrite(STDERR,$name.': '.get_class($e).' '.$e->getMessage()."\n");}};
$deny=function(callable $f,int $status){try{$f();return false;}catch(AirError $e){return $e->status===$status;}};
$config=['mode'=>'sandbox','db'=>':memory:','ari_groq'=>['enabled'=>true,'api_key'=>$fakeKey],'manual_payment_enabled'=>false,'payment_instructions'=>'','policy_url'=>'','privacy_url'=>''];
$app=new AirApp($config,null,$mock);$app->db->exec(file_get_contents(__DIR__.'/../private/schema.sql'));
$_SESSION=['csrf'=>'fixture-csrf'];
$addUser=function(string $role='customer')use($app){static $i=0;$i++;$app->write("INSERT INTO users(email,name,password_hash,role,verified_at) VALUES(?,?,?, ?,CURRENT_TIMESTAMP)",["private$i@example.test","PRIVATE CUSTOMER $i",'private-hash',$role]);return $app->id();};
$owner=$addUser('owner');$customers=[];for($i=0;$i<6;$i++)$customers[]=$addUser();$login=function(?int $id)use($app){$_SESSION=['csrf'=>'fixture-csrf'];if($id!==null){$_SESSION['uid']=$id;$_SESSION['version']=(int)$app->row('SELECT session_version FROM users WHERE id=?',[$id])['session_version'];}};
$ask=fn(string $intent='getting_started')=>$app->dispatch('ari_ai_ask',['action'=>'ari_ai_ask','intent'=>$intent,'consent'=>true]);
$clearLimits=fn()=>$app->write('DELETE FROM throttles');
$test('sandbox_live_transport_disabled_even_with_key',fn()=>!(new AirApp($config))->ariAiReady());
$gate=new ReflectionMethod(AirApp::class,'ariDeploymentAllowed');
$test('staging_exact_origin_explicit_opt_in',function()use($config,$gate){
    $c=array_replace($config,['origin'=>'https://air-staging.suavetaps.xyz','ari_groq'=>array_replace($config['ari_groq'],['allow_sandbox'=>true])]);
    $stage=new AirApp($c);return $gate->invoke($stage)===true&&$gate->invoke(new AirApp(array_replace($c,['origin'=>'https://air-staging.suavetaps.xyz.evil.test'])))===false&&$gate->invoke(new AirApp(array_replace($c,['ari_groq'=>$config['ari_groq']])))===false;
});
$test('production_requires_owner_approval',function()use($config,$gate){$c=array_replace($config,['mode'=>'production']);return $gate->invoke(new AirApp($c))===false&&$gate->invoke(new AirApp(array_replace($c,['owner_approved'=>true])))===true;});
$test('default_disabled',fn()=>!(new AirApp(['db'=>':memory:','mode'=>'sandbox'],null,$mock))->ariAiReady());
$test('invalid_key_denied',fn()=>!(new AirApp(array_replace($config,['ari_groq'=>['enabled'=>true,'api_key'=>"gsk_fake\r\nheader"]]),null,$mock))->ariAiReady());
$test('mock_only_ready',fn()=>$app->ariAiReady());
$test('guest_denied_no_provider',function()use($deny,$ask,&$calls){return $deny($ask,401)&&count($calls)===0;});
$login($owner);
$test('owner_readiness_no_provider',function()use($app,&$calls,$fakeKey){return ($app->dispatch('ari_ai_status',[])['ready']===true)&&count($calls)===0&&!str_contains(json_encode($app->dispatch('ari_ai_status',[])),$fakeKey);});
$login($customers[0]);
$test('customer_status_denied',fn()=>$deny(fn()=>$app->dispatch('ari_ai_status',[]),403));
$test('no_consent_denied_no_provider',function()use($deny,$app,&$calls){return $deny(fn()=>$app->dispatch('ari_ai_ask',['intent'=>'getting_started','consent'=>false]),400)&&count($calls)===0;});
$test('raw_text_and_ids_rejected',function()use($deny,$app,&$calls){return $deny(fn()=>$app->dispatch('ari_ai_ask',['intent'=>'getting_started','consent'=>true,'text'=>'private conversation','id'=>74]),400)&&count($calls)===0;});
$test('arbitrary_intent_denied',function()use($deny,$ask,&$calls){return $deny(fn()=>$ask('wallet'),400)&&count($calls)===0;});
$test('generic_response_fixed_endpoint_no_private_payload',function()use($ask,&$calls,$fakeKey,$answer){
    $r=$ask();$p=json_decode($calls[0][2],true);$text=$calls[0][2];
    return $r===['source'=>'groq','text'=>$answer]&&$calls[0][0]==='https://api.groq.com/openai/v1/chat/completions'&&$calls[0][1]===$fakeKey&&$p['model']==='openai/gpt-oss-20b'&&$p['max_completion_tokens']<=224&&$p['stream']===false&&$p['include_reasoning']===false&&!isset($p['tools'])&&!isset($p['functions'])&&!str_contains($text,$fakeKey)&&!str_contains($text,'PRIVATE CUSTOMER')&&!str_contains($text,'@example.test');
});
$test('second_allowed_third_local_fallback',function()use($ask,&$calls){return $ask('creative_brief')['source']==='groq'&&$ask()['reason']==='rate_limit'&&count($calls)===2;});
$clearLimits();
$app->write("INSERT INTO services(name,description,category,price,enabled) VALUES('IDENTIFIER TEST CREATIVE','Private details should never be sent','Design',25000,1)");$service=$app->id();
$addDelivery=function(int $uid,int $sid)use($app){static $k=0;$k++;$app->write("INSERT INTO requests(user_id,service_id,service_name,units,unit_price,total,brief,state,request_key,created_at) VALUES(?,?,'PRIVATE SERVICE NAME',1,25000,25000,'SENSITIVE PRIVATE CUSTOMER BRIEF','complete',?,datetime('now','-1 day'))",[$uid,$sid,'fixture-delivery-'.$k]);$rid=$app->id();$app->write("INSERT INTO request_events(request_id,actor_id,kind,body,created_at) VALUES(?,?,'delivered','PRIVATE DELIVERY OUTPUT',datetime('now','-1 day','+20 minutes'))",[$rid,$uid]);};
for($i=0;$i<4;$i++)$addDelivery($customers[$i],$service);
$test('small_analytics_cohort_no_provider',function()use($ask,&$calls){return $ask('delivery_insights')['reason']==='insufficient_history'&&count($calls)===2;});
$addDelivery($customers[4],$service);
$test('anonymous_analytics_aggregate_only',function()use($ask,&$calls,$service){
    $r=$ask('delivery_insights');$text=end($calls)[2];$p=json_decode($text,true);$facts=json_decode($p['messages'][1]['content'],true);
    return $r['source']==='groq'&&$facts['anonymous_aggregates']===[['completed_count'=>5,'median_minutes'=>20]]&&!str_contains($text,'IDENTIFIER TEST')&&!str_contains($text,'PRIVATE SERVICE')&&!str_contains($text,'PRIVATE CUSTOMER')&&!str_contains($text,'PRIVATE DELIVERY')&&!str_contains($text,'25000')&&!str_contains($text,'service_id')&&!str_contains($text,'user_id')&&!str_contains($text,'customer_id');
});
$app->write("UPDATE workspace_settings SET public_catalog=0 WHERE id=1");
$test('hidden_catalog_no_provider',function()use($ask,&$calls){return $ask('delivery_insights')['reason']==='insufficient_history'&&count($calls)===3;});
$app->write("UPDATE workspace_settings SET public_catalog=1 WHERE id=1");
$clearLimits();
$bad=[
 ['status'=>429,'body'=>'provider detail'],
 ['status'=>200,'body'=>'invalid JSON'],
 ['status'=>200,'body'=>json_encode(['choices'=>[['finish_reason'=>'length','message'=>['content'=>'Partial reply']]]])],
 ['status'=>200,'body'=>json_encode(['choices'=>[['finish_reason'=>'stop','message'=>['content'=>'Open this service','tool_calls'=>[['id'=>'never-execute']]]]]])],
 ['status'=>200,'body'=>json_encode(['choices'=>[['finish_reason'=>'stop','message'=>['content'=>'Visit https://example.test for help']]]])],
 ['status'=>200,'body'=>str_repeat('x',32769)],
 null
];
foreach($bad as $i=>$value){$clearLimits();$response=$value;$test('failure_local_fallback_'.$i,fn()=>$ask()===['source'=>'local','reason'=>'unavailable']);}
$response=['status'=>200,'body'=>json_encode(['choices'=>[['finish_reason'=>'stop','message'=>['content'=>$answer]]]])];
$clearLimits();$before=count($calls);
for($i=0;$i<4;$i++){$login($customers[$i]);$ask();}
$login($customers[5]);$test('global_minute_cap',function()use($ask,&$calls,$before){return $ask()['reason']==='rate_limit'&&count($calls)===$before+4;});
$clearLimits();$before=count($calls);
$app->write('INSERT INTO throttles(key,count,window) VALUES(?,?,?)',[hash('sha256','ari-global-day|all'),40,time()]);
$test('global_day_cap',function()use($ask,&$calls,$before){return $ask()['reason']==='rate_limit'&&count($calls)===$before;});
$clearLimits();$app->write('INSERT INTO throttles(key,count,window) VALUES(?,?,?)',[hash('sha256','ari-user-day|'.$customers[5]),6,time()]);
$test('user_day_cap',function()use($ask,&$calls,$before){return $ask()['reason']==='rate_limit'&&count($calls)===$before;});
$test('no_prompt_response_or_credential_audit',fn()=>(int)$app->row('SELECT COUNT(*) n FROM audit')['n']===0&&!str_contains(json_encode($app->rows('SELECT * FROM throttles')),$fakeKey));
$passed=count(array_filter($checks));echo json_encode(['suite'=>'Ari Groq mock-only integration','passed'=>$passed,'total'=>count($checks),'all_passed'=>$passed===count($checks),'checks'=>$checks],JSON_PRETTY_PRINT)."\n";if($passed!==count($checks))exit(1);
