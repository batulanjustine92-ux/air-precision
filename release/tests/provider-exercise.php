<?php
declare(strict_types=1);
// Build a disposable copy of the actual candidate class to exercise its actual
// PDO, validation and transaction helpers with the additive trait.
$base=__DIR__.'/../private';
$dir=sys_get_temp_dir().'/air-exercise-'.bin2hex(random_bytes(8));
if(!mkdir($dir,0700))throw new RuntimeException('Cannot create fixture.');
$checks=[];
try{
    foreach(glob($base.'/*.php') as $src)copy($src,$dir.'/'.basename($src));
    require $dir.'/App.php';
    $app=new AirApp(['db'=>$dir.'/test.db','mode'=>'sandbox']);
    $app->db->exec(file_get_contents($base.'/schema.sql'));
    $app->write("INSERT INTO users(email,name,password_hash,role,verified_at) VALUES('owner@example.test','Owner','test','owner',CURRENT_TIMESTAMP)");
    $app->write("INSERT INTO users(email,name,password_hash,role,verified_at) VALUES('customer@example.test','Customer','test','customer',CURRENT_TIMESTAMP)");
    // Existing balance and request record must not be touched.
    $app->write("INSERT INTO ledger(user_id,kind,amount,reference) VALUES(2,'sandbox_credit',12345,'test-exercise-isolation')");
    $app->write("INSERT INTO services(name,description,category,price,enabled) VALUES('Existing sample','Existing content','Content',1000,1)");
    $serviceId=$app->id();
    $app->write("INSERT INTO requests(user_id,service_id,service_name,units,unit_price,total,brief,request_key) VALUES(2,?,'Sample',1,1000,1000,'Existing sample brief','existing-key')",[$serviceId]);
    $capture=function()use($app){$snapshot=[];foreach($app->rows("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' AND name NOT LIKE 'exercise_%' AND name<>'throttles' ORDER BY name") as $t){$name=$t['name'];$snapshot[$name]=$app->rows('SELECT * FROM "'.str_replace('"','""',$name).'" ORDER BY rowid');}return $snapshot;};
    $before=$capture();
    $app->db->exec(file_get_contents($base.'/migration-6.sql'));
    $app->db->exec(file_get_contents($base.'/migration-6.sql'));
    $owner=['id'=>1,'role'=>'owner'];$_SESSION=['uid'=>1,'version'=>1,'csrf'=>'fixture'];$run=fn($a,$p=[])=>$app->dispatch('exercise_'.$a,$p);
    $test=function(string $name,callable $f)use(&$checks){try{$checks[$name]=$f()===true;}catch(Throwable $e){$checks[$name]=false;fwrite(STDERR,$name.': '.get_class($e).': '.$e->getMessage().PHP_EOL);}};
    $deny=function(callable $f,int $code){try{$f();return false;}catch(AirError $e){return $e->status===$code;}};
    $req=['service'=>'illustration','revision'=>1,'units'=>2,'key'=>'fixture-key-0001'];
    $test('owner_only',fn()=> $deny(fn()=> $app->providerExercise('exercise_catalog',[],['role'=>'operator']),403)&&$deny(fn()=> $app->providerExercise('exercise_sync',[],['role'=>'customer']),403));
    $test('mode_gated',function()use($app,$run,$deny){$app->config['mode']='production';try{return $deny(fn()=>$run('catalog'),403)&&$deny(fn()=>$run('sync'),403);}finally{$app->config['mode']='sandbox';}});
    $test('unknown_action_denied',fn()=>$deny(fn()=>$run('unknown'),404));
    $test('no_external_fields',fn()=>$deny(fn()=>$run('sync',['url'=>'https://example.test','api_key'=>'SAMPLE']),400));
    $test('safe_fictional_catalog',fn()=>$run('catalog')['revision']===1&&count($run('catalog')['services'])===3&&$run('catalog')['balance']===10000);
    $test('schema_idempotent',fn()=>$run('journal')['total']===1);
    $test('bad_quantity_denied',fn()=>$deny(fn()=>$run('submit',array_replace($req,['units'=>6])),400));
    $test('bad_service_denied',fn()=>$deny(fn()=>$run('submit',array_replace($req,['service'=>'unlisted'])),400));
    $test('bad_key_denied',fn()=>$deny(fn()=>$run('submit',array_replace($req,['key'=>'../not-a-valid-key'])),400));
    $test('submit_atomic',fn()=>$run('submit',$req)===['id'=>1,'state'=>'queued','charge'=>3000,'balance'=>7000,'changed'=>true,'fictional'=>true]);
    $test('duplicate_charge_blocked',fn()=>$run('submit',$req)['changed']===false&&$run('catalog')['balance']===7000&&$run('jobs')['total']===1&&$run('journal')['total']===2);
    $test('conflicting_key_denied',fn()=>$deny(fn()=>$run('submit',array_replace($req,['units'=>1])),409));
    $test('fixed_revision_advance',fn()=>$run('sync')===['revision'=>2,'changed'=>true,'fictional'=>true]&&$run('sync')['changed']===false&&$run('catalog')['revision']===2);
    $test('existing_quote_persists',fn()=>$run('jobs')['jobs'][0]['rate']===1500&&$run('submit',$req)['changed']===false);
    $test('stale_revision_denied',fn()=>$deny(fn()=>$run('submit',array_replace($req,['key'=>'fixture-key-0002'])),409));
    $test('insufficient_credits_denied',fn()=>$deny(fn()=>$run('submit',array_replace($req,['revision'=>2,'units'=>5,'key'=>'fixture-key-0002'])),409)&&$run('catalog')['balance']===7000&&$run('jobs')['total']===1);
    $test('illegal_skip_denied',fn()=>$deny(fn()=>$run('transition',['id'=>1,'state'=>'fulfilled']),409));
    $test('working_transition',fn()=>$run('transition',['id'=>1,'state'=>'working'])['changed']===true&&$run('transition',['id'=>1,'state'=>'working'])['changed']===false);
    $test('failed_refunded_once',fn()=>$run('transition',['id'=>1,'state'=>'failed'])['balance']===10000&&$run('transition',['id'=>1,'state'=>'failed'])['changed']===false&&$run('journal')['total']===3);
    $test('terminal_transition_denied',fn()=>$deny(fn()=>$run('transition',['id'=>1,'state'=>'working']),409)&&$deny(fn()=>$run('transition',['id'=>1,'state'=>'canceled']),409));
    $test('new_price_authoritative',fn()=>$run('submit',array_replace($req,['revision'=>2,'key'=>'fixture-key-0003']))['charge']===3400);
    $test('fulfilled_keeps_charge',fn()=>$run('transition',['id'=>2,'state'=>'working'])['changed']===true&&$run('transition',['id'=>2,'state'=>'fulfilled'])['balance']===6600);
    $test('cancel_releases_once',fn()=>$run('submit',array_replace($req,['revision'=>2,'key'=>'fixture-key-0004','service'=>'caption','units'=>1]))['balance']===6150&&$run('transition',['id'=>3,'state'=>'canceled'])['balance']===6600&&$run('transition',['id'=>3,'state'=>'canceled'])['changed']===false);
    $test('events_pagination',fn()=>$run('events',['id'=>1,'limit'=>1,'page'=>2])['events'][0]['state']==='working'&&$run('events',['id'=>1,'limit'=>1])['total']===3);
    $test('jobs_pagination',fn()=>$run('jobs',['page'=>2,'limit'=>1])['jobs'][0]['id']===2&&$run('jobs')['total']===3);
    $test('journal_pagination',fn()=>$run('journal',['page'=>2,'limit'=>2])['total']===6&&count($run('journal',['page'=>2,'limit'=>2])['entries'])===2);
    $test('page_limit_bounded',fn()=>$deny(fn()=>$run('jobs',['limit'=>51]),400)&&$deny(fn()=>$run('journal',['page'=>0]),400));
    $test('unknown_job_denied',fn()=>$deny(fn()=>$run('events',['id'=>99]),404)&&$deny(fn()=>$run('transition',['id'=>99,'state'=>'working']),404));
    $test('reconcile_totals',fn()=>$run('reconcile')['consistent']===true&&$run('reconcile')['balance']===6600&&$run('reconcile')['charged']===6850&&$run('reconcile')['refunded']===3450);
    $test('diagnostics_read_only',fn()=>$run('reconcile')===$run('reconcile')&&$run('journal')['total']===6);
    $test('no_existing_business_table_changed_except_auth_throttle',fn()=>$capture()===$before);
    $app->write("UPDATE exercise_journal SET amount=-1 WHERE job_id=1 AND kind='charge'");
    $test('reconcile_detects_journal_corruption',fn()=>$run('reconcile')['consistent']===false&&$run('reconcile')['journal_mismatches']===1);
    $app->write("UPDATE exercise_journal SET amount=-3000 WHERE job_id=1 AND kind='charge'");
    $app->write("DELETE FROM exercise_events WHERE job_id=1 AND state='failed'");
    $test('reconcile_detects_event_corruption',fn()=>$run('reconcile')['consistent']===false&&$run('reconcile')['event_mismatches']===1);
    // Force journal insertion error to prove job plus event plus debit rollback.
    $app->db->exec("CREATE TRIGGER exercise_test_fail_charge BEFORE INSERT ON exercise_journal WHEN NEW.kind='charge' BEGIN SELECT RAISE(ABORT,'fixture'); END;");
    $test('transaction_rolls_back_partial_charge',function()use($run,$req){try{$run('submit',array_replace($req,['revision'=>2,'service'=>'review','key'=>'fixture-key-0005']));return false;}catch(PDOException){return $run('jobs')['total']===3&&$run('journal')['total']===6&&$run('catalog')['balance']===6600;}});
    $app->db->exec('DROP TRIGGER exercise_test_fail_charge');
    $passed=count(array_filter($checks));echo json_encode(['passed'=>$passed,'total'=>count($checks),'all_passed'=>$passed===count($checks),'checks'=>$checks],JSON_PRETTY_PRINT).PHP_EOL;
}finally{
    unset($app);
    foreach(glob($dir.'/*') as $file)unlink($file);
    rmdir($dir);
}
if($passed!==count($checks))exit(1);
