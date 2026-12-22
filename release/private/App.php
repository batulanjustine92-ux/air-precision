<?php
declare(strict_types=1);
final class AirError extends RuntimeException { public function __construct(string $m,public int $status=400){parent::__construct($m);} }
final class AirApp {
    public PDO $db;
    public function __construct(public array $config){
        $this->db=new PDO('sqlite:'.$config['db'],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
    }
    public function rows(string $sql,array $args=[]):array{$q=$this->db->prepare($sql);$q->execute($args);return $q->fetchAll();}
    public function row(string $sql,array $args=[]):?array{return $this->rows($sql,$args)[0]??null;}
    public function write(string $sql,array $args=[]):int{$q=$this->db->prepare($sql);$q->execute($args);return $q->rowCount();}
    public function id():int{return (int)$this->db->lastInsertId();}
    public function txn(callable $f):mixed{$this->db->exec('BEGIN IMMEDIATE');try{$v=$f();$this->db->exec('COMMIT');return $v;}catch(Throwable $e){$this->db->exec('ROLLBACK');throw $e;}}
    public function value(array $p,string $key,int $min,int $max):string{$v=$p[$key]??null;if(!is_string($v)||!preg_match('//u',$v))throw new AirError('Invalid '.$key);$v=trim($v);if(strlen($v)<$min||strlen($v)>$max)throw new AirError('Invalid '.$key);return $v;}
    public function num(array $p,string $key,int $min,int $max):int{$v=$p[$key]??null;if(!is_int($v)||$v<$min||$v>$max)throw new AirError('Invalid '.$key);return $v;}
    public function select(array $p,string $k,array $choices):string{$v=$p[$k]??null;if(!in_array($v,$choices,true))throw new AirError('Invalid '.$k);return $v;}
    public function email(array $p):string{$e=strtolower($this->value($p,'email',3,254));if(!filter_var($e,FILTER_VALIDATE_EMAIL))throw new AirError('Invalid email');if($this->config['mode']==='sandbox'&&!str_ends_with($e,'.test'))throw new AirError('Sandbox requires a fictional .test address');return $e;}
    public function pass(array $p):string{$v=$p['password']??null;if(!is_string($v)||strlen($v)<12||strlen($v)>72||str_contains($v,"\0"))throw new AirError('Use a password of 12–72 bytes');return $v;}
    public function throttle(string $bucket,string $key,int $max,int $seconds):void {
        $k=hash('sha256',$bucket.'|'.$key);$n=time();$allowed=$this->txn(function()use($k,$n,$max,$seconds){$r=$this->row('SELECT count,window FROM throttles WHERE key=?',[$k]);$count=(!$r||$r['window']+$seconds<=$n)?1:((int)$r['count']+1);$window=(!$r||$r['window']+$seconds<=$n)?$n:(int)$r['window'];$this->write('INSERT INTO throttles(key,count,window) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET count=excluded.count,window=excluded.window',[$k,$count,$window]);return $count<=$max;});if(!$allowed)throw new AirError('Try again later',429);
    }
    public function token(int $id,string $purpose):string{$t=bin2hex(random_bytes(32));$this->write('UPDATE access_tokens SET consumed=1 WHERE user_id=? AND purpose=?',[$id,$purpose]);$this->write('INSERT INTO access_tokens(digest,user_id,purpose,expires) VALUES(?,?,?,?)',[hash('sha256',$t),$id,$purpose,time()+($purpose==='verify'?86400:1800)]);return $t;}
    public function sendToken(int $id,string $email,string $purpose):void{
        if($this->config['mode']==='sandbox')return;
        $t=$this->txn(fn()=>$this->token($id,$purpose));$url=rtrim($this->config['origin'],'/').'/#'.$purpose.'='.$t;
        // Mail headers are configured server-side and checked at startup. No token is returned to HTTP clients.
        if(!mail($email,$purpose==='verify'?'Verify your Air account':'Reset your Air password',"Open this link to continue:\n".$url."\nIf you did not request it, ignore this message.",'From: '.$this->config['mail_from']))error_log('Air: transactional mail unavailable');
    }
    public function consume(array $p,string $purpose):array {
        $token=$this->value($p,'token',64,64);if(!ctype_xdigit($token))throw new AirError('Invalid or expired link');$password=$purpose==='reset'?$this->pass($p):null;
        return $this->txn(function()use($token,$purpose,$password){$r=$this->row('SELECT * FROM access_tokens WHERE digest=? AND purpose=? AND consumed=0 AND expires>=?',[hash('sha256',$token),$purpose,time()]);if(!$r)throw new AirError('Invalid or expired link');$this->write('UPDATE access_tokens SET consumed=1 WHERE digest=?',[$r['digest']]);if($purpose==='verify')$this->write('UPDATE users SET verified_at=CURRENT_TIMESTAMP WHERE id=? AND active=1',[$r['user_id']]);else $this->write('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=? AND active=1',[password_hash($password,PASSWORD_DEFAULT),$r['user_id']]);return ['ok'=>true];});
    }
    public function user():?array{
        $id=$_SESSION['uid']??null;if(!is_int($id))return null;
        $r=$this->row('SELECT id,email,name,role,active,verified_at,session_version,theme FROM users WHERE id=?',[$id]);
        if(!$r||!$r['active']||!$r['verified_at']||(int)$r['session_version']!==($_SESSION['version']??null)){unset($_SESSION['uid'],$_SESSION['version']);return null;}return $r;
    }
    public function mustUser():array{$r=$this->user();if(!$r)throw new AirError('Sign in first',401);return $r;}
    public function staff(array $u):void{if(!in_array($u['role'],['operator','owner'],true))throw new AirError('Not authorized',403);}
    public function owner(array $u):void{if($u['role']!=='owner')throw new AirError('Owner access required',403);}
    public function log(int $u,string $act,string $entity,?int $id=null):void{$this->write('INSERT INTO audit(actor_id,action,entity,entity_id) VALUES(?,?,?,?)',[$u,$act,$entity,$id]);}
    public function balance(int $u):int{return (int)($this->row('SELECT COALESCE(SUM(amount),0) AS balance FROM ledger WHERE user_id=?',[$u])['balance']??0);}
    public function owned(string $table,int $id,array $u,bool $staff=false):array{
        if(!in_array($table,['requests','tickets','deposits'],true))throw new LogicException('table');
        if($staff)$this->staff($u);$r=$this->row("SELECT * FROM $table WHERE id=?".($staff?'':' AND user_id=?'),$staff?[$id]:[$id,$u['id']]);if(!$r)throw new AirError('Record not found',404);return $r;
    }
    public function auth(string $action,array $p):array{
        $ip=(string)($_SERVER['REMOTE_ADDR']??'local');$this->throttle('auth-ip',$ip,30,600);
        if($action==='verify'||$action==='reset')return $this->consume($p,$action);
        $e=$this->email($p);$this->throttle($action,$e,8,900);
        if($action==='register'){
            $pass=$this->pass($p);$name=$this->value($p,'name',1,80);$sandbox=$this->config['mode']==='sandbox';if(!$sandbox&&($p['terms']??null)!=='accepted')throw new AirError('Accept the terms and privacy notice first');
            $id=$this->txn(function()use($e,$pass,$name,$sandbox){if($this->row('SELECT id FROM users WHERE email=?',[$e]))return null;$this->write('INSERT INTO users(email,name,password_hash,verified_at,terms_accepted_at) VALUES(?,?,?,?,?)',[$e,$name,password_hash($pass,PASSWORD_DEFAULT),$sandbox?gmdate('Y-m-d H:i:s'):null,$sandbox?null:gmdate('Y-m-d H:i:s')]);return $this->id();});
            if($id!==null)$this->sendToken($id,$e,'verify');return ['ok'=>true,'message'=>$sandbox?'Fictional account created; sign in.':'If the address can be registered, check your email.'];
        }
        $r=$this->row('SELECT * FROM users WHERE email=?',[$e]);
        if($action==='forgot'||$action==='resend'){if($r&&$r['active']&&($action==='forgot'?$r['verified_at']:!$r['verified_at']))$this->sendToken((int)$r['id'],$e,$action==='forgot'?'reset':'verify');return ['ok'=>true,'message'=>'If eligible, an email will be sent.'];}
        if($action==='login'){$pass=$p['password']??'';if(!is_string($pass)||strlen($pass)>72)throw new AirError('Invalid credentials',401);
            $hash=$r['password_hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi';$valid=password_verify($pass,$hash);
            if(!$valid||!$r||!$r['active']||!$r['verified_at'])throw new AirError('Invalid credentials or unverified account',401);
            session_regenerate_id(true);$_SESSION['uid']=(int)$r['id'];$_SESSION['version']=(int)$r['session_version'];$_SESSION['csrf']=bin2hex(random_bytes(32));return ['ok'=>true];
        }throw new AirError('Unknown action',404);
    }
    public function settings():array{return $this->row('SELECT public_catalog,new_requests_open,max_items,updated_at FROM workspace_settings WHERE id=1')??['public_catalog'=>1,'new_requests_open'=>1,'max_items'=>10,'updated_at'=>null];}
    private function assertRequestsOpen():void{if(!(int)$this->settings()['new_requests_open'])throw new AirError('New requests are temporarily paused',409);}
    private function sampleScenario(string $scenario):array{
        // Fixed fictional local creative examples. No provider endpoints, credentials, import mappings or purchase calls.
        $rows=[['label'=>'Fictional copy studio','category'=>'Content','note'=>'One original caption draft','status'=>'available'],['label'=>'Fictional design studio','category'=>'Design','note'=>'One original design concept','status'=>'available'],['label'=>'Fictional strategy studio','category'=>'Strategy','note'=>'One human review','status'=>'available']];
        if($scenario==='revision'){$rows[1]['status']='changed';$rows[1]['note']='Scope revision in example data';}
        if($scenario==='unavailable'){$rows[2]['status']='paused';$rows[2]['note']='Fictional temporarily unavailable listing';}
        return $rows;
    }
    private function operationsReport():array {
        return [
            'requests'=>$this->rows('SELECT state,COUNT(*) AS count,COALESCE(SUM(total),0) AS total FROM requests GROUP BY state ORDER BY state'),
            'payments'=>$this->rows('SELECT state,COUNT(*) AS count,COALESCE(SUM(amount),0) AS total FROM deposits GROUP BY state ORDER BY state'),
            'ledger'=>$this->rows('SELECT kind,COUNT(*) AS count,COALESCE(SUM(amount),0) AS total FROM ledger GROUP BY kind ORDER BY kind'),
            'tickets'=>$this->rows('SELECT state,COUNT(*) AS count FROM tickets GROUP BY state ORDER BY state'),
            'catalog'=>$this->rows('SELECT category,enabled,COUNT(*) AS count FROM services GROUP BY category,enabled ORDER BY category,enabled'),
            'accounts'=>$this->rows('SELECT role,active,COUNT(*) AS count FROM users GROUP BY role,active ORDER BY role,active'),
            'available_balance'=>(int)($this->row('SELECT COALESCE(SUM(amount),0) AS total FROM ledger')['total']??0),
        ];
    }
    private function submitWithin(int $uid,array $p):array{
        $s=$this->num($p,'service',1,PHP_INT_MAX);$n=$this->num($p,'units',1,10);$version=$this->num($p,'version',1,PHP_INT_MAX);$brief=$this->value($p,'brief',10,2000);$key=$this->value($p,'key',32,64);if(!ctype_xdigit($key))throw new AirError('Invalid request key');
        $r=$this->row('SELECT * FROM requests WHERE user_id=? AND request_key=?',[$uid,$key]);if($r){if((int)$r['service_id']!==$s||(int)$r['units']!==$n||$r['brief']!==$brief)throw new AirError('Request key already used',409);return ['id'=>$r['id']];}
        $this->assertRequestsOpen();if($n>(int)$this->settings()['max_items'])throw new AirError('Quantity exceeds current workspace limit',409);$svc=$this->row('SELECT * FROM services WHERE id=? AND enabled=1',[$s]);if(!$svc||(int)$svc['version']!==$version)throw new AirError('Catalog changed; review quote again',409);$total=(int)$svc['price']*$n;if($this->balance($uid)<$total)throw new AirError('Insufficient available balance',409);
        $this->write('INSERT INTO requests(user_id,service_id,service_name,units,unit_price,total,brief,request_key) VALUES(?,?,?,?,?,?,?,?)',[$uid,$s,$svc['name'],$n,$svc['price'],$total,$brief,$key]);$id=$this->id();$this->write("INSERT INTO ledger(user_id,kind,amount,reference) VALUES(?,'reservation',?,?)",[$uid,-$total,'request:'.$id]);$this->write("INSERT INTO request_events(request_id,actor_id,kind,body) VALUES(?,?,'submitted','Request received')",[$id,$uid]);$this->log($uid,'submit','request',$id);return ['id'=>$id];
    }
    public function dispatch(string $action,array $p):array{
        if($action==='session')return ['user'=>$this->user(),'csrf'=>$_SESSION['csrf'],'mode'=>$this->config['mode'],'settings'=>$this->settings(),'public_services'=>(int)$this->settings()['public_catalog']?$this->rows('SELECT id,name,description,category,price FROM services WHERE enabled=1 ORDER BY category,name LIMIT 12'):[],'manual_payment'=>$this->config['mode']==='sandbox'||$this->config['manual_payment_enabled'],'payment_instructions'=>$this->config['mode']==='sandbox'?'Fictional payment reference only. Do not send money.':($this->user()?$this->config['payment_instructions']:''),'policy_url'=>$this->config['policy_url'],'privacy_url'=>$this->config['privacy_url']];
        if(in_array($action,['login','register','forgot','resend','verify','reset'],true))return $this->auth($action,$p);
        $u=$this->mustUser();$uid=(int)$u['id'];$this->throttle('user',$uid.'',180,60);
        if($action==='logout'){$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));return ['ok'=>true];}
        if($action==='dashboard')return ['balance'=>$this->balance($uid),'summary'=>$this->rows('SELECT state,COUNT(*) AS count,SUM(total) AS total FROM requests WHERE user_id=? GROUP BY state',[$uid]),'requests'=>$this->rows('SELECT id,service_name,total,state,created_at FROM requests WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid]),'ledger'=>$this->rows('SELECT kind,amount,reference,created_at FROM ledger WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid]),'tickets'=>$this->rows('SELECT id,subject,state,request_id,created_at FROM tickets WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid]),'deposits'=>$this->rows('SELECT id,amount,state,created_at FROM deposits WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid]),'services'=>$this->rows('SELECT * FROM services WHERE enabled=1 ORDER BY category,name'),'announcements'=>$this->rows('SELECT * FROM announcements ORDER BY id DESC LIMIT 20')];
        if($action==='profile'){ $name=$this->value($p,'name',1,80);$theme=$this->select($p,'theme',['system','light','dark']);$this->write('UPDATE users SET name=?,theme=? WHERE id=?',[$name,$theme,$uid]);return ['ok'=>true];}
        if($action==='password'){ $old=$p['current']??'';$new=$this->pass($p);$r=$this->row('SELECT password_hash FROM users WHERE id=?',[$uid]);if(!is_string($old)||strlen($old)>72||!password_verify($old,$r['password_hash']))throw new AirError('Current password incorrect');$this->write('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$uid]);$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));return ['ok'=>true];}
        if($action==='submit')return $this->txn(fn()=>$this->submitWithin($uid,$p));
        if($action==='batch'){
            $items=$p['items']??null;if(!is_array($items)||!array_is_list($items)||count($items)<1||count($items)>3)throw new AirError('Choose one to three services');
            return $this->txn(function()use($uid,$items){$ids=[];$services=[];foreach($items as $item){if(!is_array($item))throw new AirError('Invalid batch item');$sid=$this->num($item,'service',1,PHP_INT_MAX);if(in_array($sid,$services,true))throw new AirError('Duplicate service in batch');$services[]=$sid;$ids[]=$this->submitWithin($uid,$item)['id'];}return ['ids'=>$ids];});
        }
        if($action==='request'){ $id=$this->num($p,'id',1,PHP_INT_MAX);$r=$this->owned('requests',$id,$u,($p['staff']??false)===true);return ['request'=>$r,'events'=>$this->rows('SELECT kind,body,created_at FROM request_events WHERE request_id=? ORDER BY id',[$id])];}
        if($action==='request_state'){ $id=$this->num($p,'id',1,PHP_INT_MAX);$target=$this->select($p,'state',['in_progress','delivered','revision','complete','cancelled']);$staff=($p['staff']??false)===true;$body=$this->value($p,'body',1,2000);return $this->txn(function()use($u,$uid,$id,$target,$staff,$body){$r=$this->owned('requests',$id,$u,$staff);$allowed=$staff?['submitted'=>['in_progress','cancelled'],'in_progress'=>['delivered','cancelled'],'revision'=>['delivered','cancelled']]:['submitted'=>['cancelled'],'delivered'=>['revision','complete']];if(!in_array($target,$allowed[$r['state']]??[],true))throw new AirError('Invalid status transition',409);$this->write('UPDATE requests SET state=? WHERE id=?',[$target,$id]);if($target==='cancelled')$this->write("INSERT INTO ledger(user_id,kind,amount,reference) VALUES(?,'release',?,?)",[$r['user_id'],$r['total'],'release:'.$id]);$this->write('INSERT INTO request_events(request_id,actor_id,kind,body) VALUES(?,?,?,?)',[$id,$uid,$target,$body]);$this->log($uid,'state:'.$target,'request',$id);return ['ok'=>true];});}
        if($action==='deposit'){if($this->config['mode']!=='sandbox'&&!$this->config['manual_payment_enabled'])throw new AirError('Payments unavailable',503);$amount=$this->num($p,'amount',10000,10000000);$ref=$this->value($p,'reference',5,80);if(!preg_match('/^[A-Za-z0-9._-]+$/D',$ref))throw new AirError('Invalid payment reference');return $this->txn(function()use($uid,$amount,$ref){if($this->row('SELECT id FROM deposits WHERE payment_ref=?',[$ref]))throw new AirError('Reference already submitted',409);$this->write('INSERT INTO deposits(user_id,amount,payment_ref) VALUES(?,?,?)',[$uid,$amount,$ref]);return ['id'=>$this->id()];});}
        if($action==='deposit_review'){$this->owner($u);$id=$this->num($p,'id',1,PHP_INT_MAX);$state=$this->select($p,'state',['approved','rejected']);return $this->txn(function()use($u,$uid,$id,$state){$r=$this->owned('deposits',$id,$u,true);if($r['state']!=='pending')throw new AirError('Already reviewed',409);if($this->config['mode']!=='sandbox'&&!$this->config['manual_payment_enabled'])throw new AirError('Payments unavailable',503);$this->write('UPDATE deposits SET state=?,reviewed_by=? WHERE id=?',[$state,$uid,$id]);if($state==='approved')$this->write('INSERT INTO ledger(user_id,kind,amount,reference) VALUES(?,?,?,?)',[$r['user_id'],$this->config['mode']==='sandbox'?'sandbox_credit':'manual_credit',$r['amount'],'deposit:'.$id]);$this->log($uid,'deposit:'.$state,'deposit',$id);return ['ok'=>true];});}
        if($action==='ticket_create'){$subject=$this->value($p,'subject',3,100);$body=$this->value($p,'body',1,2000);$link=$p['request_id']??null;if($link!==null){$link=$this->num($p,'request_id',1,PHP_INT_MAX);$this->owned('requests',$link,$u);}return $this->txn(function()use($uid,$subject,$body,$link){$this->write('INSERT INTO tickets(user_id,request_id,subject) VALUES(?,?,?)',[$uid,$link,$subject]);$id=$this->id();$this->write('INSERT INTO ticket_messages(ticket_id,actor_id,body) VALUES(?,?,?)',[$id,$uid,$body]);return ['id'=>$id];});}
        if($action==='ticket'){$id=$this->num($p,'id',1,PHP_INT_MAX);$r=$this->owned('tickets',$id,$u,($p['staff']??false)===true);return ['ticket'=>$r,'messages'=>$this->rows('SELECT m.body,m.created_at,u.role FROM ticket_messages m JOIN users u ON u.id=m.actor_id WHERE m.ticket_id=? ORDER BY m.id',[$id])];}
        if($action==='ticket_update'){$id=$this->num($p,'id',1,PHP_INT_MAX);$staff=($p['staff']??false)===true;$operation=$this->select($p,'operation',['reply','close']);$body=$operation==='reply'?$this->value($p,'body',1,2000):'';return $this->txn(function()use($uid,$u,$id,$staff,$operation,$body){$r=$this->owned('tickets',$id,$u,$staff);if($r['state']!=='open')throw new AirError('Ticket closed',409);if($operation==='close')$this->write("UPDATE tickets SET state='closed' WHERE id=?",[$id]);else $this->write('INSERT INTO ticket_messages(ticket_id,actor_id,body) VALUES(?,?,?)',[$id,$uid,$body]);$this->log($uid,'ticket:'.$operation,'ticket',$id);return ['ok'=>true];});}
        if($action==='settings_get'){$this->owner($u);return ['settings'=>$this->settings(),'mode'=>$this->config['mode'],'payment_enabled'=>$this->config['mode']==='sandbox'||($this->config['manual_payment_enabled']??false),'identity'=>'Email and password'];}
        if($action==='settings_save'){$this->owner($u);$public=$this->num($p,'public_catalog',0,1);$open=$this->num($p,'new_requests_open',0,1);$max=$this->num($p,'max_items',1,10);return $this->txn(function()use($uid,$public,$open,$max){$this->write('UPDATE workspace_settings SET public_catalog=?,new_requests_open=?,max_items=?,updated_at=CURRENT_TIMESTAMP WHERE id=1',[$public,$open,$max]);$this->log($uid,'settings:save','workspace',1);return ['ok'=>true];});}
        if($action==='operations_report'){$this->owner($u);return $this->operationsReport();}
        if($action==='demo_catalog'){$this->staff($u);if($this->config['mode']!=='sandbox')return ['enabled'=>false,'rows'=>[],'history'=>[]];return ['enabled'=>true,'rows'=>$this->sampleScenario('baseline'),'history'=>$this->rows('SELECT scenario,available,changed,checked_at FROM demo_catalog_reviews ORDER BY id DESC LIMIT 50')];}
        if($action==='demo_catalog_review'){$this->owner($u);if($this->config['mode']!=='sandbox')throw new AirError('Offline examples are disabled outside sandbox',403);$scenario=$this->select($p,'scenario',['baseline','revision','unavailable']);$rows=$this->sampleScenario($scenario);$available=count(array_filter($rows,fn($r)=>$r['status']!=='paused'));$changed=count(array_filter($rows,fn($r)=>$r['status']!=='available'));return $this->txn(function()use($uid,$scenario,$rows,$available,$changed){$this->write('INSERT INTO demo_catalog_reviews(actor_id,scenario,available,changed) VALUES(?,?,?,?)',[$uid,$scenario,$available,$changed]);$this->log($uid,'demo:review','demo_catalog',$this->id());return ['rows'=>$rows,'available'=>$available,'changed'=>$changed];});}
        if($action==='staff'){$this->staff($u);return ['services'=>$this->rows('SELECT * FROM services ORDER BY id'),'requests'=>$this->rows('SELECT id,user_id,service_name,total,state,created_at FROM requests ORDER BY id DESC LIMIT 200'),'tickets'=>$this->rows('SELECT id,user_id,subject,state,created_at FROM tickets ORDER BY id DESC LIMIT 200'),'deposits'=>$u['role']==='owner'?$this->rows('SELECT * FROM deposits ORDER BY id DESC LIMIT 200'):[],'users'=>$u['role']==='owner'?$this->rows('SELECT id,name,role,active,verified_at FROM users ORDER BY id DESC LIMIT 200'):[],'audit'=>$u['role']==='owner'?$this->rows('SELECT * FROM audit ORDER BY id DESC LIMIT 200'):[]];}
        if($action==='service_save'){$this->owner($u);$id=$this->num($p,'id',0,PHP_INT_MAX);$name=$this->value($p,'name',3,80);$desc=$this->value($p,'description',10,500);$price=$this->num($p,'price',100,10000000);$cat=$this->select($p,'category',['Content','Design','Strategy']);$enabled=$this->num($p,'enabled',0,1);return $this->txn(function()use($uid,$id,$name,$desc,$price,$cat,$enabled){if($id){if(!$this->write('UPDATE services SET name=?,description=?,price=?,category=?,enabled=?,version=version+1 WHERE id=?',[$name,$desc,$price,$cat,$enabled,$id]))throw new AirError('Not found',404);}else {$this->write('INSERT INTO services(name,description,price,category,enabled) VALUES(?,?,?,?,?)',[$name,$desc,$price,$cat,$enabled]);$id=$this->id();}$this->log($uid,'save','service',$id);return ['id'=>$id];});}
        if($action==='role'){$this->owner($u);$id=$this->num($p,'id',1,PHP_INT_MAX);$role=$this->select($p,'role',['customer','operator']);$active=$this->num($p,'active',0,1);return $this->txn(function()use($uid,$id,$role,$active){if(!$this->write("UPDATE users SET role=?,active=?,session_version=session_version+1 WHERE id=? AND role<>'owner'",[$role,$active,$id]))throw new AirError('Account not eligible',409);$this->log($uid,'role','user',$id);return ['ok'=>true];});}
        if($action==='announcement'){$this->owner($u);$body=$this->value($p,'body',1,240);$this->write('INSERT INTO announcements(body) VALUES(?)',[$body]);return ['ok'=>true];}
        throw new AirError('Unknown action',404);
    }
}
