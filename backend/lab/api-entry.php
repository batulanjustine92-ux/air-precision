<?php
declare(strict_types=1);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function respond(int $status,array $payload): never {
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_SLASHES);
    exit;
}
if (!airLabAuthorized()) respond(403,['error'=>'Private staging authentication required']);
$method=$_SERVER['REQUEST_METHOD']??'';
if (!in_array($method,['GET','POST'],true)) respond(405,['error'=>'Method not allowed']);
if ($method==='POST') {
    if (($_SERVER['HTTP_ORIGIN']??'')!=='https://air-staging.suavetaps.xyz') respond(403,['error'=>'Origin rejected']);
    if (strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]))!=='application/json') respond(415,['error'=>'JSON required']);
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>2048) respond(413,['error'=>'Request too large']);
}
session_name('AirLabSession');
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_set_cookie_params(['lifetime'=>0,'path'=>'/air-lab/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
if (!session_start()) respond(503,['error'=>'Staging session unavailable']);
$who=hash('sha256',(string)$_SERVER['REMOTE_USER']);
if (($_SESSION['owner']??null)!==$who) {
    session_regenerate_id(true);
    $_SESSION=['owner'=>$who,'db'=>bin2hex(random_bytes(24)),'csrf'=>bin2hex(random_bytes(32))];
}
if ($method==='POST' && !hash_equals($_SESSION['csrf'],(string)($_SERVER['HTTP_X_AIR_CSRF']??''))) respond(403,['error'=>'CSRF rejected']);
$now=time(); $recent=array_values(array_filter($_SESSION['recent']??[],fn($t)=>is_int($t)&&$t>$now-60));
if (count($recent)>=60) respond(429,['error'=>'Too many requests; wait one minute']);
$recent[]=$now; $_SESSION['recent']=$recent;
$domainRoot=realpath(dirname(__DIR__,2));
if ($domainRoot===false || !extension_loaded('pdo_sqlite')) respond(503,['error'=>'Private storage unavailable']);
$dir=$domainRoot.'/.air-lab-data';
try {
    if (!is_dir($dir) && !mkdir($dir,0700) && !is_dir($dir)) throw new RuntimeException('Storage');
    if (is_link($dir) || realpath($dir)!==$dir || !chmod($dir,0700)) throw new RuntimeException('Storage permissions');
    if (!is_string($_SESSION['db']??null) || !preg_match('/^[a-f0-9]{48}$/D',$_SESSION['db'])) respond(503,['error'=>'Staging session invalid']);
    $path=$dir.'/'.$_SESSION['db'].'.sqlite';
    // Keep synthetic staging records bounded. Never touch other files.
    $dbFiles=glob($dir.'/*.sqlite')?:[];
    foreach ($dbFiles as $old) {
        if ($old!==$path && !is_link($old) && preg_match('/^[a-f0-9]{48}\.sqlite$/D',basename($old)) && filemtime($old)<time()-86400) @unlink($old);
    }
    if (!is_file($path) && count(glob($dir.'/*.sqlite')?:[])>=100) respond(503,['error'=>'Staging demo capacity reached']);
    $new=!is_file($path);
    if (is_link($path)) throw new RuntimeException('Storage path');
    $store=new AirDemoStore($path);
    if (!chmod($path,0600)) throw new RuntimeException('Storage permissions');
    if ($new) { $store->install($schema); $store->seed(1001); }
    $creative=new AirCreativeRequests($path);
    $ledger=new AirSampleLedger($path);
    $ledger->seed(1001);
    $receipt=null;
    if ($method==='POST') {
        $raw=file_get_contents('php://input',false,null,0,2049);
        if ($raw===false || strlen($raw)>2048) respond(413,['error'=>'Request too large']);
        $input=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if (!is_array($input)) respond(400,['error'=>'Invalid request']);
        $action=$input['action']??'';
        switch ($action) {
            case 'preferences':
                foreach (['theme','currency','locale'] as $k) if (!is_string($input[$k]??null)) respond(400,['error'=>'Invalid preferences']);
                $store->updatePreferences(1001,$input['theme'],$input['currency'],$input['locale']);
                break;
            case 'create':
                if (!is_string($input['topic']??null)) respond(400,['error'=>'Invalid topic']);
                if (count($store->listTickets(1001))>=50) respond(409,['error'=>'Sample ticket limit reached']);
                $store->createTicket(1001,$input['topic']);
                break;
            case 'reply':
            case 'close':
                if (!is_int($input['id']??null)||$input['id']<=0) respond(400,['error'=>'Invalid ticket']);
                if ($action==='reply') $store->sampleReply(1001,$input['id']);
                else $store->closeTicket(1001,$input['id']);
                break;
            case 'creative-create':
                if (!is_string($input['service']??null)||!is_int($input['units']??null)||!is_string($input['key']??null)) respond(400,['error'=>'Invalid sample request']);
                $createdId=$creative->create(1001,$input['service'],$input['units'],$input['key']);
                foreach ($creative->all(1001) as $record) if ((int)$record['id']===$createdId) {$receipt=$record;break;}
                break;
            case 'creative-transition':
                if (!is_int($input['id']??null)||$input['id']<=0||!is_string($input['status']??null)) respond(400,['error'=>'Invalid request status']);
                if ($input['status']==='cancelled') $ledger->cancel(1001,$input['id']);
                else $creative->transition(1001,$input['id'],$input['status']);
                break;
            case 'sample-credit':
                if(!is_int($input['amount']??null)||!is_string($input['key']??null)) respond(400,['error'=>'Invalid sample credit']);
                $ledger->credit(1001,$input['amount'],$input['key']);
                break;
            case 'sample-reserve':
            case 'sample-release':
                if(!is_int($input['id']??null)||$input['id']<=0) respond(400,['error'=>'Invalid request']);
                if($action==='sample-reserve') $ledger->reserve(1001,$input['id']);
                else $ledger->release(1001,$input['id']);
                break;
            default: respond(400,['error'=>'Unknown action']);
        }
    }
    @touch($path);
    $tickets=array_map(fn($t)=>$store->ticket(1001,(int)$t['id']),$store->listTickets(1001));
    respond(200,['csrf'=>$_SESSION['csrf'],'preferences'=>$store->preferences(1001),'tickets'=>$tickets,'catalog'=>AirCreativeRequests::CATALOG,'creative_requests'=>$creative->all(1001),'creative_report'=>$creative->report(1001),'wallet'=>$ledger->summary(1001),'receipt'=>$receipt,'mode'=>'synthetic-only']);
} catch (InvalidArgumentException|JsonException $e) {
    respond(400,['error'=>'Invalid sample data']);
} catch (DomainException $e) {
    respond(409,['error'=>'Sample action unavailable: check status, limits or available test credits.']);
} catch (Throwable $e) {
    respond(503,['error'=>'Staging storage unavailable; no private details exposed']);
}
