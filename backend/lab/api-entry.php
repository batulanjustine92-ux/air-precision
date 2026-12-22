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
    if (!session_regenerate_id(true)) respond(503,['error'=>'Staging session renewal failed']);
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
    $identityPath=$dir.'/auth-'.$who.'.sqlite';
    if(is_link($identityPath))throw new RuntimeException('Identity storage');
    $identityStore=new AirDemoIdentity($identityPath);
    $catalogPath=$dir.'/catalog-'.$who.'.sqlite';
    if(is_link($catalogPath))throw new RuntimeException('Catalog storage');
    $catalogSettings=new AirCatalogSettings($catalogPath);
    if(!chmod($catalogPath,0600))throw new RuntimeException('Catalog storage permissions');
    if(!chmod($identityPath,0600))throw new RuntimeException('Identity storage permissions');
    $identity=null;
    if(isset($_SESSION['identity_id'])){
        $candidate=$identityStore->lookup((int)$_SESSION['identity_id']);
        if($candidate!==null && (int)$candidate['credential_version']===(int)($_SESSION['credential_version']??0)
            && $now-(int)($_SESSION['identity_since']??0)<28800 && $now-(int)($_SESSION['identity_last']??0)<7200){
            $identity=$candidate;$_SESSION['identity_last']=$now;
        }else{
            unset($_SESSION['identity_id'],$_SESSION['credential_version'],$_SESSION['identity_since'],$_SESSION['identity_last']);
            if (!session_regenerate_id(true)) respond(503,['error'=>'Staging session renewal failed']); $_SESSION['csrf']=bin2hex(random_bytes(32));
            if($method==='POST')respond(409,['error'=>'Demo sign-in changed or expired; reload before continuing']);
        }
    }
    $input=[];$action='';
    if($method==='POST'){
        $raw=file_get_contents('php://input',false,null,0,2049);
        if($raw===false||strlen($raw)>2048)respond(413,['error'=>'Request too large']);
        $input=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($input))respond(400,['error'=>'Invalid request']);
        $action=$input['action']??'';
        if(in_array($action,['identity-register','identity-login'],true)){
            if($identity!==null)respond(409,['error'=>'Sign out of the current demo identity first']);
            if(!is_string($input['username']??null)||!is_string($input['password']??null))respond(400,['error'=>'Invalid demo identity']);
            $identity=$action==='identity-register'?$identityStore->register($input['username'],$input['password']):$identityStore->login($input['username'],$input['password']);
            unset($input['password'],$raw);
            if($identity===null)respond(401,['error'=>'Demo sign-in unsuccessful']);
            if (!session_regenerate_id(true)) respond(503,['error'=>'Staging session renewal failed']);
            $_SESSION['identity_id']=(int)$identity['id'];$_SESSION['credential_version']=(int)$identity['credential_version'];
            $_SESSION['identity_since']=$now;$_SESSION['identity_last']=$now;$_SESSION['csrf']=bin2hex(random_bytes(32));
        }elseif($action==='identity-logout'){
            $identity=null;unset($_SESSION['identity_id'],$_SESSION['credential_version'],$_SESSION['identity_since'],$_SESSION['identity_last']);
            if (!session_regenerate_id(true)) respond(503,['error'=>'Staging session renewal failed']);$_SESSION['csrf']=bin2hex(random_bytes(32));
        }elseif($action==='identity-password'){
            if($identity===null||!is_string($input['current']??null)||!is_string($input['next']??null))respond(400,['error'=>'Demo identity required']);
            $changed=$identityStore->changePassword((int)$identity['id'],$input['current'],$input['next']);
            unset($input['current'],$input['next'],$raw);
            if($changed===null)respond(401,['error'=>'Demo password change unsuccessful']);
            $identity=$changed;$_SESSION['credential_version']=(int)$identity['credential_version'];if (!session_regenerate_id(true)) respond(503,['error'=>'Staging session renewal failed']);$_SESSION['csrf']=bin2hex(random_bytes(32));
        }
    }
    $key=$identity===null?$_SESSION['db']:$identity['db_key'];
    if(!is_string($key)||!preg_match('/^[a-f0-9]{48}$/D',$key))throw new RuntimeException('Workspace key');
    $path=$dir.'/'.($identity===null?'':'identity-').$key.'.sqlite';
    // Serialize same-identity requests across browser sessions before initializing storage.
    $lock=null;
    if($identity!==null){
        if(is_link($path.'.lock'))throw new RuntimeException('Workspace lock');
        $lock=fopen($path.'.lock','c');
        if($lock===false||!chmod($path.'.lock',0600)||!flock($lock,LOCK_EX))throw new RuntimeException('Workspace lock');
    }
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
    $creative=new AirCreativeRequests($path,$catalogSettings->catalog());
    $ledger=new AirSampleLedger($path);
    $ledger->seed(1001);
    $inbox=new AirWorkspaceInbox($path);
    $receipt=null;$batchReceipt=null;$staff=null;
    if ($method==='POST') {
        switch ($action) {
            case 'identity-register':
            case 'identity-login':
            case 'identity-logout':
            case 'identity-password':
                break;
            case 'catalog-update':
                if($identity!==null)respond(403,['error'=>'Named demo accounts cannot change the catalog']);
                if(!is_string($input['code']??null)||!is_int($input['unit']??null)||!is_bool($input['enabled']??null)||!is_int($input['revision']??null))respond(400,['error'=>'Invalid catalog settings']);
                $catalogSettings->update(true,$input['code'],$input['unit'],$input['enabled'],$input['revision']);
                break;
            case 'notice-update':
                if($identity!==null)respond(403,['error'=>'Named demo accounts cannot change announcements']);
                if(!is_string($input['code']??null)||!is_int($input['revision']??null))respond(400,['error'=>'Invalid announcement setting']);
                $catalogSettings->setNotice(true,$input['code'],$input['revision']);
                break;
            case 'staff-overview':
            case 'staff-inspect':
            case 'staff-act':
                if($identity!==null)respond(403,['error'=>'Named demo accounts cannot access the operator console']);
                $operator=new AirStaffConsole($dir,$identityStore,true);
                $staff=['accounts'=>$operator->accounts(),'selected'=>null];
                if($action!=='staff-overview'){
                    if(!is_int($input['identity']??null)||$input['identity']<=0)respond(400,['error'=>'Invalid sample identity']);
                    if($action==='staff-act'){
                        if(!is_string($input['operation']??null)||!is_int($input['record']??null))respond(400,['error'=>'Invalid operator action']);
                        $staff['selected']=$operator->act($input['identity'],$input['operation'],$input['record']);
                    }else $staff['selected']=$operator->inspect($input['identity']);
                }
                break;
            case 'inbox-preferences':
                foreach(['request_events','ticket_events','wallet_events'] as $k)if(!is_bool($input[$k]??null))respond(400,['error'=>'Invalid inbox preferences']);
                $inbox->save(1001,$input['request_events'],$input['ticket_events'],$input['wallet_events']);
                break;
            case 'inbox-mark':
                if(isset($input['key'])&&!is_string($input['key']))respond(400,['error'=>'Invalid sample event']);
                $visible=$inbox->feed(1001,$creative->all(1001),array_map(fn($t)=>$store->ticket(1001,(int)$t['id']),$store->listTickets(1001)),$ledger->summary(1001));
                $inbox->mark(1001,$visible['events'],$input['key']??null);
                break;
            case 'preferences':
                foreach (['theme','currency','locale'] as $k) if (!is_string($input[$k]??null)) respond(400,['error'=>'Invalid preferences']);
                $store->updatePreferences(1001,$input['theme'],$input['currency'],$input['locale']);
                break;
            case 'create':
                if (!is_string($input['topic']??null)) respond(400,['error'=>'Invalid topic']);
                if (count($store->listTickets(1001))>=50) respond(409,['error'=>'Sample ticket limit reached']);
                if(isset($input['request_id'])&&(!is_int($input['request_id'])||$input['request_id']<=0))respond(400,['error'=>'Invalid linked sample request']);
                $store->createTicket(1001,$input['topic'],$input['request_id']??null);
                break;
            case 'reply':
            case 'close':
                if (!is_int($input['id']??null)||$input['id']<=0) respond(400,['error'=>'Invalid ticket']);
                if ($action==='reply') $store->sampleReply(1001,$input['id']);
                else $store->closeTicket(1001,$input['id']);
                break;
            case 'creative-create':
                if (!is_string($input['service']??null)||!is_int($input['units']??null)||!is_string($input['key']??null)||!is_int($input['expected_unit_cents']??null)) respond(400,['error'=>'Invalid sample request']);
                $createdId=$creative->create(1001,$input['service'],$input['units'],$input['key'],$input['expected_unit_cents']);
                foreach ($creative->all(1001) as $record) if ((int)$record['id']===$createdId) {$receipt=$record;break;}
                break;
            case 'creative-batch':
                if(!is_array($input['rows']??null)||!is_string($input['key']??null))respond(400,['error'=>'Invalid sample batch']);
                $ids=$creative->createBatch(1001,$input['rows'],$input['key']);
                $batchReceipt=array_values(array_filter($creative->all(1001),fn($row)=>in_array((int)$row['id'],$ids,true)));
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
    respond(200,['csrf'=>$_SESSION['csrf'],'preferences'=>$store->preferences(1001),'tickets'=>$tickets,'catalog'=>$catalogSettings->catalog(),'catalog_labels'=>AirCreativeRequests::CATALOG,'managed_catalog'=>$identity===null?$catalogSettings->catalog(true):null,'notice'=>$catalogSettings->notice(),'creative_requests'=>$creative->all(1001),'creative_report'=>$creative->report(1001),'wallet'=>$ledger->summary(1001),'inbox'=>$inbox->feed(1001,$creative->all(1001),$tickets,$ledger->summary(1001)),'identity'=>$identity===null?null:['name'=>$identity['username']],'staff'=>$staff,'receipt'=>$receipt,'batch_receipt'=>$batchReceipt,'mode'=>'synthetic-only']);
} catch (InvalidArgumentException|JsonException $e) {
    respond(400,['error'=>isset($action)&&is_string($action)&&str_starts_with($action,'identity-')?'Use a demo-username and a 12–72 byte fictional password.':'Invalid sample data']);
} catch (DomainException $e) {
    respond(409,['error'=>in_array($action??null,['creative-create','creative-batch'],true)?'Service unavailable or quote changed. Refresh the catalog before saving.':(isset($action)&&is_string($action)&&str_starts_with($action,'identity-')?'Demo identity action unavailable; check limits or try again later.':(in_array($action??'', ['catalog-update','notice-update'],true)?'Settings changed or invalid. Refresh before saving.':'Sample action unavailable: check status, limits or available test credits.'))]);
} catch (Throwable $e) {
    respond(503,['error'=>'Staging storage unavailable; no private details exposed']);
}
