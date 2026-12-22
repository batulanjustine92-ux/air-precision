<?php
declare(strict_types=1);
ini_set('display_errors','0');header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
if(!airLabAuthorized()||($_SERVER['REQUEST_METHOD']??'')!=='GET'){http_response_code(403);exit('{"error":"Private staging access required"}');}
$parent=realpath(dirname(__DIR__,2));if($parent===false||!extension_loaded('pdo_sqlite')){http_response_code(503);exit('{"error":"Private storage unavailable"}');}
$checks=[];$folder=null;$catalog=null;$store=null;$requests=null;
try{
    $candidate=$parent.'/.air-catalog-test-'.bin2hex(random_bytes(16));if(!mkdir($candidate,0700))throw new RuntimeException('Storage');$folder=$candidate;
    $catalog=new AirCatalogSettings($folder.'/catalog.sqlite');
    $store=new AirDemoStore($folder.'/workspace.sqlite');$store->install($schema);$store->seed(1001);
    $original=$catalog->catalog()['creative-review'];$checks['default_catalog_seeded']=$original['unit_cents']===14900&&count($catalog->catalog())===3;
    $requests=new AirCreativeRequests($folder.'/workspace.sqlite',$catalog->catalog());
    $key='11111111-1111-4111-8111-111111111111';$id=$requests->create(1001,'creative-review',2,$key,14900);
    try{$catalog->update(false,'creative-review',19900,true,1);$checks['customer_update_denied']=false;}catch(DomainException $e){$checks['customer_update_denied']=true;}
    $catalog->update(true,'creative-review',19900,true,1);
    $checks['operator_price_update']=$catalog->catalog()['creative-review']['unit_cents']===19900;
    try{$catalog->update(true,'creative-review',20000,true,1);$checks['stale_setting_denied']=false;}catch(DomainException $e){$checks['stale_setting_denied']=true;}
    try{$catalog->update(true,'creative-review',5,true,2);$checks['out_of_bounds_price_denied']=false;}catch(InvalidArgumentException $e){$checks['out_of_bounds_price_denied']=true;}
    $requests=new AirCreativeRequests($folder.'/workspace.sqlite',$catalog->catalog());
    try{$requests->create(1001,'creative-review',2,'22222222-2222-4222-8222-222222222222',14900);$checks['stale_quote_denied']=false;}catch(DomainException $e){$checks['stale_quote_denied']=true;}
    $new=$requests->create(1001,'creative-review',2,'33333333-3333-4333-8333-333333333333',19900);
    $rows=$requests->all(1001);
    $checks['old_and_new_estimate_snapshots']=(int)$rows[0]['quote_cents']===39800&&(int)$rows[1]['quote_cents']===29800;
    $catalog->update(true,'creative-review',19900,false,2);
    $checks['paused_service_hidden']=!isset($catalog->catalog()['creative-review'])&&$catalog->catalog(true)['creative-review']['enabled']===false;
    $requests=new AirCreativeRequests($folder.'/workspace.sqlite',$catalog->catalog());
    try{$requests->create(1001,'creative-review',2,'44444444-4444-4444-8444-444444444444',19900);$checks['paused_new_request_denied']=false;}catch(DomainException $e){$checks['paused_new_request_denied']=true;}
    $checks['original_idempotent_when_paused']=$requests->create(1001,'creative-review',2,$key,14900)===$id;
    $catalog->setNotice(true,'maintenance',1);
    $catalog=null;$catalog=new AirCatalogSettings($folder.'/catalog.sqlite');
    $checks['settings_and_notice_persist']=$catalog->notice()['code']==='maintenance'&&$catalog->catalog(true)['creative-review']['enabled']===false;
    try{$catalog->setNotice(false,'none',2);$checks['customer_notice_denied']=false;}catch(DomainException $e){$checks['customer_notice_denied']=true;}
}catch(Throwable $e){$checks['unexpected_error']=false;}
finally{$catalog=null;$store=null;$requests=null;if($folder!==null){foreach(['catalog.sqlite','workspace.sqlite'] as $name)foreach(['','-journal','-wal','-shm'] as $suffix){$file=$folder.'/'.$name.$suffix;if(is_file($file))@unlink($file);}$checks['temporary_files_removed']=@rmdir($folder);}else $checks['temporary_files_removed']=false;}
$passed=count(array_filter($checks));$all=$passed===13&&count($checks)===13;if(!$all)http_response_code(503);echo json_encode(['suite'=>'Air managed sample catalog and announcements','passed'=>$passed,'total'=>count($checks),'all_passed'=>$all,'checks'=>$checks],JSON_PRETTY_PRINT);
