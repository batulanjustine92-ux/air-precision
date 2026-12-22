<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if(!airLabAuthorized()||($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(403);exit('{"error":"Private staging access required"}');}
$parent=realpath(dirname(__DIR__,2));if($parent===false||!extension_loaded('pdo_sqlite')){http_response_code(503);exit('{"error":"Private storage unavailable"}');}
$checks=[];$folder=null;$store=null;$creative=null;$ledger=null;
try {
    $candidate=$parent.'/.air-ledger-test-'.bin2hex(random_bytes(16));
    if(!mkdir($candidate,0700))throw new RuntimeException('Storage');
    $folder=$candidate;$path=$folder.'/sample.sqlite';
    $store=new AirDemoStore($path);if(!chmod($path,0600))throw new RuntimeException('Storage permissions');
    $store->install($schema);$store->seed(1001);$store->seed(1002);
    $creative=new AirCreativeRequests($path);
    $ledger=new AirSampleLedger($path);$ledger->seed(1001);$ledger->seed(1001);$ledger->seed(1002);
    $checks['opening_credit_once']=$ledger->summary(1001)['balance_cents']===125000;
    $key='11111111-1111-4111-8111-111111111111';
    $id=$creative->create(1001,'creative-review',2,$key);
    $same=$creative->create(1001,'creative-review',2,$key);
    $checks['request_idempotent']=$id===$same&&count($creative->all(1001))===1;
    $checks['quote_server_authoritative']=(int)$creative->all(1001)[0]['quote_cents']===29800;
    try{$creative->create(1001,'creative-review',0,'22222222-2222-4222-8222-222222222222');$checks['invalid_units_denied']=false;}catch(InvalidArgumentException $e){$checks['invalid_units_denied']=true;}
    $r=$ledger->reserve(1001,$id);$r2=$ledger->reserve(1001,$id);
    $checks['reservation_idempotent']=$r===$r2&&$ledger->summary(1001)['balance_cents']===95200;
    try{$ledger->reserve(1002,$id);$checks['cross_account_denied']=false;}catch(DomainException $e){$checks['cross_account_denied']=true;}
    $checks['second_account_unchanged']=$ledger->summary(1002)['balance_cents']===125000&&count($creative->all(1002))===0;
    $ledger->cancel(1001,$id);$ledger->cancel(1001,$id);
    $checks['cancel_releases_once']=$ledger->summary(1001)['balance_cents']===125000&&count($ledger->summary(1001)['entries'])===3;
    $report=$creative->report(1001);
    $checks['cancelled_estimate_excluded']=(int)$report['cancelled']===1&&(int)$report['active_quote_cents']===0;
    $top=$ledger->credit(1001,25000,'33333333-3333-4333-8333-333333333333');
    $checks['credit_idempotent']=$top===$ledger->credit(1001,25000,'33333333-3333-4333-8333-333333333333')&&$ledger->summary(1001)['balance_cents']===150000;
    try{$ledger->credit(1001,1,'44444444-4444-4444-8444-444444444444');$checks['invalid_credit_denied']=false;}catch(InvalidArgumentException $e){$checks['invalid_credit_denied']=true;}
    $id2=$creative->create(1001,'thumbnail-review',3,'55555555-5555-4555-8555-555555555555');
    $ledger->reserve(1001,$id2);$ledger->release(1001,$id2);$ledger->release(1001,$id2);
    $checks['manual_release_once']=$ledger->summary(1001)['balance_cents']===150000;
    $creative->transition(1001,$id2,'reviewed');$report=$creative->report(1001);
    $checks['reviewed_estimate_report']=(int)$report['reviewed']===1&&(int)$report['active_quote_cents']===38700;
    $id3=$creative->create(1001,'creative-review',10,'66666666-6666-4666-8666-666666666666');
    $id4=$creative->create(1001,'caption-review',10,'77777777-7777-4777-8777-777777777777');
    $ledger->reserve(1001,$id3);
    try{$ledger->reserve(1001,$id4);$checks['insufficient_credits_denied']=false;}catch(DomainException $e){$checks['insufficient_credits_denied']=$ledger->summary(1001)['balance_cents']===1000;}
    $store=null;$creative=null;$ledger=null;
    $creative=new AirCreativeRequests($path);$ledger=new AirSampleLedger($path);
    $checks['reopen_persists']=$ledger->summary(1001)['balance_cents']===1000&&count($creative->all(1001))===4;
}catch(Throwable $e){$checks['unexpected_error']=false;}
finally{
    $store=null;$creative=null;$ledger=null;
    if($folder!==null){foreach(['sample.sqlite','sample.sqlite-journal','sample.sqlite-wal','sample.sqlite-shm'] as $file)if(is_file($folder.'/'.$file))@unlink($folder.'/'.$file);$checks['temporary_files_removed']=@rmdir($folder);}
    else $checks['temporary_files_removed']=false;
}
$passed=count(array_filter($checks));$all=$passed===16&&count($checks)===16;
if(!$all)http_response_code(503);
echo json_encode(['suite'=>'Air synthetic creative requests and budget','passed'=>$passed,'total'=>count($checks),'all_passed'=>$all,'checks'=>$checks],JSON_PRETTY_PRINT);
