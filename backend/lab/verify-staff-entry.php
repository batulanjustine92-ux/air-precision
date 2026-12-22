<?php
declare(strict_types=1);
ini_set('display_errors','0');header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
if(!airLabAuthorized()||($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(403);exit('{"error":"Private staging access required"}');}
$parent=realpath(dirname(__DIR__,2));if($parent===false||!extension_loaded('pdo_sqlite')){http_response_code(503);exit('{"error":"Private storage unavailable"}');}
$checks=[];$folder=null;$auth=null;$staff=null;$store=null;$req=null;$ledger=null;$paths=[];
try{
    $candidate=$parent.'/.air-staff-test-'.bin2hex(random_bytes(16));if(!mkdir($candidate,0700))throw new RuntimeException('Storage');$folder=$candidate;
    $auth=new AirDemoIdentity($folder.'/auth.sqlite');
    $a=$auth->register('demo-alpha',bin2hex(random_bytes(16)));$b=$auth->register('demo-beta',bin2hex(random_bytes(16)));
    foreach([$a,$b] as $identity){
        $path=$folder.'/identity-'.$identity['db_key'].'.sqlite';$paths[]=$path;
        $store=new AirDemoStore($path);$store->install($schema);$store->seed(1001);
        $req=new AirCreativeRequests($path);$ledger=new AirSampleLedger($path);$ledger->seed(1001);
        if($identity['id']===$a['id']){
            $r1=$req->create(1001,'creative-review',2,'11111111-1111-4111-8111-111111111111');
            $r2=$req->create(1001,'caption-review',1,'22222222-2222-4222-8222-222222222222');
            $ledger->reserve(1001,$r2);$t=$store->createTicket(1001,'account-help');
        }
        $store=null;$req=null;$ledger=null;
    }
    try{new AirStaffConsole($folder,$auth,false);$checks['named_customer_denied']=false;}catch(DomainException $e){$checks['named_customer_denied']=true;}
    $staff=new AirStaffConsole($folder,$auth,true);$accounts=$staff->accounts();
    $checks['account_list_scoped']=count($accounts)===2&&array_keys($accounts[0])===['id','username'];
    $initial=$staff->inspect((int)$a['id']);
    $checks['scoped_account_details']=count($initial['requests'])===2&&count($initial['tickets'])===1;
    $other=$staff->inspect((int)$b['id']);$checks['second_account_isolated']=count($other['requests'])===0&&count($other['tickets'])===0&&$other['wallet']['balance_cents']===125000;
    try{$staff->act((int)$b['id'],'request-review',$r1);$checks['missing_cross_scope_record_denied']=false;}catch(DomainException $e){$checks['missing_cross_scope_record_denied']=true;}
    try{$staff->inspect(999999);$checks['unknown_account_denied']=false;}catch(DomainException $e){$checks['unknown_account_denied']=true;}
    $staff->act((int)$a['id'],'request-review',$r1);
    $c=$staff->act((int)$a['id'],'request-cancel',$r2);
    $checks['operator_request_actions']=(int)$c['report']['reviewed']===1&&(int)$c['report']['cancelled']===1;
    $checks['operator_cancel_returns_sample_budget']=$c['wallet']['balance_cents']===125000;
    $staff->act((int)$a['id'],'ticket-reply',$t);
    $closed=$staff->act((int)$a['id'],'ticket-close',$t);
    $checks['operator_ticket_actions']=$closed['tickets'][0]['status']==='closed'&&count($closed['tickets'][0]['timeline'])===3;
    $staff->act((int)$a['id'],'ticket-close',$t);
    $after=$staff->inspect((int)$a['id']);
    $checks['operator_events_idempotent']=count($after['operator_events'])===4;
    $staff=null;$auth=null;
    $auth=new AirDemoIdentity($folder.'/auth.sqlite');$staff=new AirStaffConsole($folder,$auth,true);
    $after=$staff->inspect((int)$a['id']);
    $checks['reopen_persists']=(int)$after['report']['reviewed']===1&&count($after['operator_events'])===4&&$after['tickets'][0]['status']==='closed';
}catch(Throwable $e){$checks['unexpected_error']=false;}
finally{
    $staff=null;$auth=null;$store=null;$req=null;$ledger=null;
    if($folder!==null){$paths[]=$folder.'/auth.sqlite';foreach($paths as $path)foreach(['','-journal','-wal','-shm','.lock'] as $suffix){$file=$path.$suffix;if(is_file($file))@unlink($file);}$checks['temporary_files_removed']=@rmdir($folder);}
    else $checks['temporary_files_removed']=false;
}
$passed=count(array_filter($checks));$all=count($checks)===12&&$passed===12;if(!$all)http_response_code(503);
echo json_encode(['suite'=>'Air protected staging operator','passed'=>$passed,'total'=>count($checks),'all_passed'=>$all,'checks'=>$checks],JSON_PRETTY_PRINT);
