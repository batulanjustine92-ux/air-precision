<?php
declare(strict_types=1);
ini_set('display_errors','0');header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
if(!airLabAuthorized()||($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(403);exit('{"error":"Private staging access required"}');}
$parent=realpath(dirname(__DIR__,2));if($parent===false||!extension_loaded('pdo_sqlite')){http_response_code(503);exit('{"error":"Private storage unavailable"}');}
$checks=[];$folder=null;$auth=null;$catalog=null;$store=null;$requests=null;$wallet=null;$staff=null;$other=null;$inbox=null;$otherInbox=null;$paths=[];
try {
    $candidate=$parent.'/.air-beta-test-'.bin2hex(random_bytes(16));if(!mkdir($candidate,0700))throw new RuntimeException('Storage');$folder=$candidate;
    $auth=new AirDemoIdentity($folder.'/auth.sqlite');$paths[]=$folder.'/auth.sqlite';
    $catalog=new AirCatalogSettings($folder.'/catalog.sqlite');$paths[]=$folder.'/catalog.sqlite';
    $pw=bin2hex(random_bytes(16));$alpha=$auth->register('demo-alpha',$pw);$beta=$auth->register('demo-beta',bin2hex(random_bytes(16)));
    $checks['named_identity_separated']=$alpha['db_key']!==$beta['db_key'];
    $checks['valid_demo_login']=$auth->login('demo-alpha',$pw)['id']===$alpha['id'];
    $checks['invalid_demo_login']=$auth->login('demo-alpha',bin2hex(random_bytes(16)))===null;
    foreach([$alpha,$beta] as $identity){
        $path=$folder.'/identity-'.$identity['db_key'].'.sqlite';$paths[]=$path;
        $s=new AirDemoStore($path);$s->install($schema);$s->seed(1001);
        $r=new AirCreativeRequests($path,$catalog->catalog());$w=new AirSampleLedger($path);$w->seed(1001);
        $s=null;$r=null;$w=null;
    }
    $pa=$paths[2];$pb=$paths[3];
    $store=new AirDemoStore($pa);$requests=new AirCreativeRequests($pa,$catalog->catalog());$wallet=new AirSampleLedger($pa);
    $other=new AirDemoStore($pb);$store->updatePreferences(1001,'dark','EUR','fil');
    $checks['account_preferences_isolated']=$store->preferences(1001)['currency']==='EUR'&&$other->preferences(1001)['currency']==='PHP';
    $checks['default_sample_catalog']=count($catalog->catalog())===3;
    $batchKey='11111111-1111-4111-8111-111111111111';
    $rows=[['service'=>'creative-review','units'=>2,'expected_unit_cents'=>14900],['service'=>'caption-review','units'=>1,'expected_unit_cents'=>9900]];
    $ids=$requests->createBatch(1001,$rows,$batchKey);
    $checks['batch_saved_as_two_requests']=count($ids)===2&&count($requests->all(1001))===2;
    $checks['batch_retry_idempotent']=$requests->createBatch(1001,array_reverse($rows),$batchKey)===$ids&&count($requests->all(1001))===2;
    try{$requests->createBatch(1001,[$rows[0],$rows[0]],'22222222-2222-4222-8222-222222222222');$checks['duplicate_batch_service_denied']=false;}catch(InvalidArgumentException $e){$checks['duplicate_batch_service_denied']=true;}
    $bad=[['service'=>'caption-review','units'=>2,'expected_unit_cents'=>9900],['service'=>'creative-review','units'=>3,'expected_unit_cents'=>1]];
    try{$requests->createBatch(1001,$bad,'33333333-3333-4333-8333-333333333333');$checks['stale_batch_rolls_back_all']=false;}catch(DomainException $e){$checks['stale_batch_rolls_back_all']=count($requests->all(1001))===2;}
    $creativeId=0;$captionId=0;
    foreach($requests->all(1001) as $r){if($r['service_code']==='creative-review'){$creativeId=(int)$r['id'];$checks['exact_saved_quote']=(int)$r['quote_cents']===29800;}else $captionId=(int)$r['id'];}
    $checks['initial_sample_credits']=$wallet->summary(1001)['balance_cents']===125000;
    $creditKey='44444444-4444-4444-8444-444444444444';
    $credit=$wallet->credit(1001,25000,$creditKey);$checks['sample_credit_idempotent']=$wallet->credit(1001,25000,$creditKey)===$credit&&$wallet->summary(1001)['balance_cents']===150000;
    $reserve=$wallet->reserve(1001,$creativeId);$checks['reservation_idempotent']=$wallet->reserve(1001,$creativeId)===$reserve&&$wallet->summary(1001)['balance_cents']===120200;
    $ticket=$store->createTicket(1001,'creative-review',$creativeId);
    $checks['linked_ticket_owned_request']=$store->ticket(1001,$ticket)['request_id']===$creativeId;
    try{$other->createTicket(1001,'creative-review',$creativeId);$checks['cross_workspace_link_denied']=false;}catch(DomainException $e){$checks['cross_workspace_link_denied']=count($other->listTickets(1001))===0;}
    try{new AirStaffConsole($folder,$auth,false);$checks['ordinary_identity_operator_denied']=false;}catch(DomainException $e){$checks['ordinary_identity_operator_denied']=true;}
    $staff=new AirStaffConsole($folder,$auth,true);
    $details=$staff->act((int)$alpha['id'],'request-cancel',$creativeId);
    $checks['operator_cancellation_restores_budget']=$details['wallet']['balance_cents']===150000;
    $checks['cancelled_estimate_excluded']=(int)$details['report']['active_quote_cents']===9900;
    $staff->act((int)$alpha['id'],'request-review',$captionId);
    $staff->act((int)$alpha['id'],'ticket-reply',$ticket);
    $details=$staff->act((int)$alpha['id'],'ticket-close',$ticket);
    $checks['operator_ticket_timeline_persists']=$details['tickets'][0]['status']==='closed'&&count($details['tickets'][0]['timeline'])===3;
    $checks['operator_event_log_persists']=count($details['operator_events'])===4;
    $inbox=new AirWorkspaceInbox($pa);$otherInbox=new AirWorkspaceInbox($pb);
    $feed=$inbox->feed(1001,$details['requests'],$details['tickets'],$details['wallet']);
    $checks['inbox_uses_actual_sample_records']=$feed['unread']>0&&in_array('ticket',array_column($feed['events'],'type'),true)&&in_array('wallet',array_column($feed['events'],'type'),true);
    $key=$feed['events'][0]['key'];$inbox->mark(1001,$feed['events'],$key);$inbox->mark(1001,$feed['events'],$key);
    $afterInbox=$inbox->feed(1001,$details['requests'],$details['tickets'],$details['wallet']);
    $checks['read_mark_idempotent']=$afterInbox['unread']===$feed['unread']-1;
    try{$inbox->mark(1001,$feed['events'],'unknown-fixture');$checks['unknown_inbox_event_denied']=false;}catch(DomainException $e){$checks['unknown_inbox_event_denied']=true;}
    $inbox->save(1001,true,false,true);
    $checks['inbox_preference_filters']=!in_array('ticket',array_column($inbox->feed(1001,$details['requests'],$details['tickets'],$details['wallet'])['events'],'type'),true);
    $inbox=null;$inbox=new AirWorkspaceInbox($pa);
    $checks['inbox_preferences_persist_and_isolate']=$inbox->preferences(1001)['ticket_events']===false&&$otherInbox->preferences(1001)['ticket_events']===true;
    $catalog->update(true,'creative-review',19900,true,1);
    $checks['catalog_price_change']=$catalog->catalog()['creative-review']['unit_cents']===19900;
    try{$catalog->update(false,'creative-review',15900,true,2);$checks['customer_catalog_change_denied']=false;}catch(DomainException $e){$checks['customer_catalog_change_denied']=true;}
    $requests=new AirCreativeRequests($pa,$catalog->catalog());$old=$requests->all(1001);
    $saved=array_values(array_filter($old,fn($r)=>(int)$r['id']===$creativeId))[0];$checks['existing_quote_unchanged']=(int)$saved['quote_cents']===29800;
    $catalog->setNotice(true,'maintenance',1);$catalog=null;$catalog=new AirCatalogSettings($folder.'/catalog.sqlite');
    $checks['announcement_persisted']=$catalog->notice()['code']==='maintenance';
    $catalog->update(true,'thumbnail-review',12900,false,1);
    $checks['paused_catalog_item_excluded']=!isset($catalog->catalog()['thumbnail-review']);
    $store=null;$requests=null;$wallet=null;$staff=null;$other=null;$auth=null;
    $auth=new AirDemoIdentity($folder.'/auth.sqlite');$staff=new AirStaffConsole($folder,$auth,true);$details=$staff->inspect((int)$alpha['id']);$empty=$staff->inspect((int)$beta['id']);
    $checks['same_identity_data_after_reopen']=$details['preferences']['currency']==='EUR'&&count($details['requests'])===2&&$details['wallet']['balance_cents']===150000;
    $checks['other_identity_stays_empty']=count($empty['requests'])===0&&count($empty['tickets'])===0&&$empty['wallet']['balance_cents']===125000;
}catch(Throwable $e){$checks['unexpected_error']=false;}
finally{
    $auth=null;$catalog=null;$store=null;$requests=null;$wallet=null;$staff=null;$other=null;$s=null;$r=null;$w=null;$inbox=null;$otherInbox=null;
    if($folder!==null){foreach($paths as $p)foreach(['','-journal','-wal','-shm','.lock'] as $suffix)if(is_file($p.$suffix))@unlink($p.$suffix);$checks['temporary_files_removed']=@rmdir($folder);}
    else $checks['temporary_files_removed']=false;
}
$passed=count(array_filter($checks));$all=$passed===33&&count($checks)===33;if(!$all)http_response_code(503);
echo json_encode(['suite'=>'Air protected integrated staging beta','passed'=>$passed,'total'=>count($checks),'all_passed'=>$all,'checks'=>$checks],JSON_PRETTY_PRINT);
