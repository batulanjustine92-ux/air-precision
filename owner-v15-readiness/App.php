<?php
declare(strict_types=1);
require_once __DIR__.'/CreativeRenderer.php';
require_once __DIR__.'/AirProviderExercise.php';
require_once __DIR__.'/AdminAccounts.php';
require_once __DIR__.'/AdminOperations.php';
require_once __DIR__.'/AdminCatalog.php';
require_once __DIR__.'/AdminFinance.php';
require_once __DIR__.'/AdminBrand.php';
require_once __DIR__.'/AdminRewards.php';
require_once __DIR__.'/AriGroq.php';
require_once __DIR__.'/SmmWorldAdapter.php';
require_once __DIR__.'/AirOwnerObserver.php';
require_once __DIR__.'/AirOwnerReviewQueue.php';
require_once __DIR__.'/AirLaunchReadiness.php';
final class AirError extends RuntimeException { public function __construct(string $m,public int $status=400){parent::__construct($m);} }
final class AirApp {
    use AirProviderExercise, AirAdminAccounts, AirAdminOperations, AirAdminCatalog, AirAdminFinance, AirAdminBrand, AirAdminRewards, AirAriGroq;
    public PDO $db;
    public function __construct(public array $config,private ?Closure $renderTransport=null,private ?Closure $ariTransport=null,private ?Closure $smmTransport=null){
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

    // Optional support-contact extension for schema v4: no migration required. Only a valid owner save creates it on existing databases.
    private const CONTACT_CHANNELS=['telegram','facebook','messenger'];
    private function contactUrl(string $channel,string $url):string{
        if($url==='')return '';
        if(!in_array($channel,self::CONTACT_CHANNELS,true)||strlen($url)>240||!preg_match('~\Ahttps://[A-Za-z0-9.-]+/[A-Za-z0-9._/?=]+\z~D',$url))throw new AirError('Use an approved HTTPS '.$channel.' support URL');
        $parts=parse_url($url);
        if(!$parts||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])||isset($parts['fragment']))throw new AirError('Use an approved HTTPS '.$channel.' support URL');
        $host=strtolower($parts['host']??'');
        $path=rtrim($parts['path']??'','/');
        $query=$parts['query']??null;
        $valid=false;$handle='';
        if($channel==='telegram'&&$host==='t.me'&&$query===null&&preg_match('~\A/([A-Za-z][A-Za-z0-9_]{4,31})\z~D',$path,$m)){
            $valid=true;$handle=$m[1];
            if(in_array(strtolower($handle),['share','login','proxy','socks','joinchat','addstickers','addemoji','confirmphone','iv','setlanguage','boost','bg','invoice','giftcode','contact','addtheme','premium_offer','business','passport','addlist','resolve','start','startapp','shareurl','forward'],true))$valid=false;
        }
        if($channel==='facebook'&&in_array($host,['facebook.com','www.facebook.com','m.facebook.com'],true)){
            if($path==='/profile.php'&&$query!==null&&preg_match('~\Aid=[0-9]{5,30}\z~D',$query))$valid=true;
            elseif($query===null&&preg_match('~\A/([A-Za-z0-9][A-Za-z0-9.]{1,99})\z~D',$path,$m)){$valid=true;$handle=$m[1];}
        }
        if($channel==='messenger'&&$query===null){
            if($host==='m.me'&&preg_match('~\A/([A-Za-z0-9][A-Za-z0-9.]{1,99})\z~D',$path,$m)){$valid=true;$handle=$m[1];}
            if(in_array($host,['messenger.com','www.messenger.com'],true)&&preg_match('~\A/t/([A-Za-z0-9][A-Za-z0-9.]{1,99})\z~D',$path,$m)){$valid=true;$handle=$m[1];}
        }
        if($channel!=='telegram'&&$handle!==''&&(str_contains($handle,'..')||str_ends_with($handle,'.')||str_ends_with(strtolower($handle),'.php')||in_array(strtolower($handle),['login','logout','share','sharer','redirect','help','support','home','watch','groups','marketplace','pages','events','search','dialog','oauth','settings','recover','recovery','checkpoint','privacy','terms','policies','messages','messenger','about','friends','gaming','reel','reels','story','stories','permalink','l','flx','connect','me'],true)))$valid=false;
        if(!$valid)throw new AirError('Use an approved HTTPS '.$channel.' support URL');
        return 'https://'.$host.$path.($query===null?'':'?'.$query);
    }
    public function supportContacts():array{
        $contacts=array_fill_keys(self::CONTACT_CHANNELS,'');
        // A deployed schema v4 candidate may not have this optional extension yet.
        if(!$this->row("SELECT name FROM sqlite_master WHERE type='table' AND name='support_contacts'"))return $contacts;
        foreach($this->rows('SELECT channel,url FROM support_contacts') as $item){
            if(!array_key_exists($item['channel'],$contacts))continue;
            try{$contacts[$item['channel']]=$this->contactUrl($item['channel'],$item['url']);}catch(AirError $e){/* Corrupted or obsolete values remain disabled. */}
        }
        return $contacts;
    }
    private function saveSupportContacts(array $u,array $p):array{
        $this->owner($u);
        if(array_diff(array_keys($p),array_merge(['action'],self::CONTACT_CHANNELS)))throw new AirError('Unknown support-contact field');
        $links=[];
        // Validate every input before starting any write.
        foreach(self::CONTACT_CHANNELS as $channel)$links[$channel]=$this->contactUrl($channel,$this->value($p,$channel,0,240));
        return $this->txn(function()use($u,$links){
            $this->db->exec("CREATE TABLE IF NOT EXISTS support_contacts(channel TEXT PRIMARY KEY CHECK(channel IN ('telegram','facebook','messenger')),url TEXT NOT NULL CHECK(length(url) BETWEEN 1 AND 240))");
            foreach($links as $channel=>$url){
                if($url==='')$this->write('DELETE FROM support_contacts WHERE channel=?',[$channel]);
                else $this->write('INSERT INTO support_contacts(channel,url) VALUES(?,?) ON CONFLICT(channel) DO UPDATE SET url=excluded.url',[$channel,$url]);
            }
            $this->log((int)$u['id'],'support_contacts:save','workspace',1);
            return ['ok'=>true,'message'=>'Support shortcuts saved.','support_contacts'=>$links];
        });
    }
    private function assertRequestsOpen():void{if(!(int)$this->settings()['new_requests_open'])throw new AirError('New orders are temporarily paused',409);}
    private function sampleScenario(string $scenario):array{
        // Fixed fictional local creative examples. No provider endpoints, credentials, import mappings or purchase calls.
        $rows=[['label'=>'Fictional copy studio','category'=>'Content','note'=>'One original caption draft','estimate'=>15000,'status'=>'available'],['label'=>'Fictional design studio','category'=>'Design','note'=>'One original design concept','estimate'=>35000,'status'=>'available'],['label'=>'Fictional strategy studio','category'=>'Strategy','note'=>'One human review','estimate'=>25000,'status'=>'available']];
        if($scenario==='revision'){$rows[1]['status']='changed';$rows[1]['note']='Scope revision in example data';$rows[1]['estimate']=37500;}
        if($scenario==='unavailable'){$rows[2]['status']='paused';$rows[2]['note']='Fictional temporarily unavailable listing';}
        return $rows;
    }
    private function mirror():array{
        $r=$this->row('SELECT id,scenario,digest,snapshot_json,changed_count,created_at FROM demo_mirror_snapshots ORDER BY id DESC LIMIT 1');
        if(!$r)return ['revision'=>0,'scenario'=>null,'digest'=>null,'rows'=>[],'created_at'=>null];
        return ['revision'=>(int)$r['id'],'scenario'=>$r['scenario'],'digest'=>$r['digest'],'rows'=>json_decode($r['snapshot_json'],true,16,JSON_THROW_ON_ERROR),'created_at'=>$r['created_at']];
    }
    private function previewMirror(string $scenario):array {
        $current=$this->mirror();$rows=$this->sampleScenario($scenario);$old=array_column($current['rows'],null,'label');$diff=[];foreach($rows as $r)$diff[]=$r+['prior_estimate'=>$old[$r['label']]['estimate']??null,'difference'=>!isset($old[$r['label']])?'new':($old[$r['label']]===$r?'unchanged':'changed')];
        $digest=hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));return ['expected_revision'=>$current['revision'],'rows'=>$rows,'diff'=>$diff,'digest'=>$digest,'changed'=>count(array_filter($diff,fn($r)=>$r['difference']!=='unchanged'))];
    }
    private function insights(bool $allow):array{
        if(!$allow)return ['as_of'=>gmdate('c'),'window_days'=>30,'min_samples'=>3,'services'=>[]];
        // First delivery of completed work in a recent 30-day window. A minimum of three completed requests from at least three distinct customers prevents misleading speed labels.
        $sql="WITH first_delivery AS (
            SELECT r.id,r.service_id,r.user_id,CAST(strftime('%s',MIN(e.created_at)) AS INTEGER)-CAST(strftime('%s',r.created_at) AS INTEGER) AS seconds,MIN(e.created_at) AS delivered
            FROM requests r JOIN request_events e ON e.request_id=r.id AND e.kind='delivered'
            WHERE r.state='complete' GROUP BY r.id,r.service_id,r.user_id,r.created_at
        ), valid AS (
            SELECT * FROM first_delivery WHERE seconds>=0 AND delivered>=datetime('now','-30 days') AND delivered<=CURRENT_TIMESTAMP
        ), counts AS (SELECT service_id,COUNT(*) AS completed_count,COUNT(DISTINCT user_id) AS customer_count FROM valid GROUP BY service_id),
        ranked AS (SELECT service_id,seconds,ROW_NUMBER() OVER(PARTITION BY service_id ORDER BY seconds) AS n,COUNT(*) OVER(PARTITION BY service_id) AS c FROM valid),
        medians AS (SELECT service_id,AVG(seconds)/60.0 AS median_minutes FROM ranked WHERE n IN ((c+1)/2,(c+2)/2) GROUP BY service_id)
        SELECT s.id,s.name,s.category,s.price,COALESCE(c.completed_count,0) AS completed_count,
        CASE WHEN c.completed_count>=3 AND c.customer_count>=3 THEN m.median_minutes ELSE NULL END AS median_minutes
        FROM services s LEFT JOIN counts c ON c.service_id=s.id LEFT JOIN medians m ON m.service_id=s.id WHERE s.enabled=1
        ORDER BY CASE WHEN c.completed_count>=3 AND c.customer_count>=3 THEN 0 ELSE 1 END,m.median_minutes,s.name";
        $rows=$this->rows($sql);foreach($rows as &$r){$r['completed_count']=(int)$r['completed_count'];$r['median_minutes']=$r['median_minutes']===null?null:round((float)$r['median_minutes'],1);}unset($r);
        return ['as_of'=>gmdate('c'),'window_days'=>30,'min_samples'=>3,'services'=>$rows];
    }
    private function publicFaq():array{return $this->rows('SELECT intent,keyword,question,answer FROM faq_entries WHERE enabled=1 ORDER BY id DESC LIMIT 40');}
    private function renderReady():bool{
        if(($this->config['mode']??'')!=='production'||!($this->config['owner_approved']??false))return false;
        return (new AirCreativeRenderer($this->config,$this->renderTransport))->ready();
    }
    private function eligibleRender(int $id):array {
        $svc=(int)($this->config['creatomate']['service_id']??0);
        $r=$this->row("SELECT r.id,r.state,r.service_id,r.service_name FROM requests r JOIN services s ON s.id=r.service_id WHERE r.id=? AND r.service_id=? AND r.state='in_progress' AND r.units=1 AND s.category='Design'",[$id,$svc]);
        if(!$r)throw new AirError('Order is not eligible for the approved creative template',409);return $r;
    }
    private function renderJob(int $id):array{
        $r=$this->row('SELECT * FROM creative_render_jobs WHERE id=?',[$id]);if(!$r)throw new AirError('Render job not found',404);return $r;
    }
    private function redactRender(array $r):array{return ['id'=>$r['id'],'request_id'=>$r['request_id'],'status'=>$r['status'],'provider_id'=>$r['provider_id'],'output_url'=>$r['output_url'],'released'=>(int)$r['released'],'created_at'=>$r['created_at'],'updated_at'=>$r['updated_at']];}
    private function publishedReviews():array{return $this->rows("SELECT v.rating,v.body,v.created_at,r.service_name FROM reviews v JOIN requests r ON r.id=v.request_id AND r.user_id=v.user_id WHERE v.state='published' AND v.consent=1 AND r.state='complete' ORDER BY v.id DESC LIMIT 12");}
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
        $s=$this->num($p,'service',1,PHP_INT_MAX);$n=$this->num($p,'units',1,10);$version=$this->num($p,'version',1,PHP_INT_MAX);$brief=$this->value($p,'brief',10,2000);$reference=$p['reference_url']??'';if(!is_string($reference)||strlen($reference)>400)throw new AirError('Invalid reference link');$reference=trim($reference);if($reference!==''){$parts=parse_url($reference);if(!filter_var($reference,FILTER_VALIDATE_URL)||!is_array($parts)||!in_array(strtolower($parts['scheme']??''),['https','http'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))throw new AirError('Enter a valid HTTP or HTTPS reference link');$brief='Reference: '.$reference."\n\n".$brief;if(strlen($brief)>2000)throw new AirError('Order details and reference must fit within 2,000 characters');}$key=$this->value($p,'key',32,64);if(!ctype_xdigit($key))throw new AirError('Invalid request key');
        $r=$this->row('SELECT * FROM requests WHERE user_id=? AND request_key=?',[$uid,$key]);if($r){if((int)$r['service_id']!==$s||(int)$r['units']!==$n||$r['brief']!==$brief)throw new AirError('Request key already used',409);return ['id'=>$r['id']];}
        $this->assertRequestsOpen();if($n>(int)$this->settings()['max_items'])throw new AirError('Quantity exceeds current workspace limit',409);$svc=$this->row('SELECT * FROM services WHERE id=? AND enabled=1',[$s]);if(!$svc||(int)$svc['version']!==$version)throw new AirError('Catalog changed; review quote again',409);$effective=$this->effectiveCatalogPrice($uid,$s,(int)$svc['price']);$total=$effective*$n;if($this->balance($uid)<$total)throw new AirError('Insufficient available balance',409);
        $this->write('INSERT INTO requests(user_id,service_id,service_name,units,unit_price,total,brief,request_key) VALUES(?,?,?,?,?,?,?,?)',[$uid,$s,$svc['name'],$n,$effective,$total,$brief,$key]);$id=$this->id();$this->write("INSERT INTO ledger(user_id,kind,amount,reference) VALUES(?,'reservation',?,?)",[$uid,-$total,'request:'.$id]);$this->write("INSERT INTO request_events(request_id,actor_id,kind,body) VALUES(?,?,'submitted','Request received')",[$id,$uid]);$this->log($uid,'submit','request',$id);return ['id'=>$id];
    }
    /** Owner modules call with fixed internal SQL only; caller-supplied text is bound. */
    private function adminWindow(array $p,string $key,string $from,string $cols,string $order,array $search,string $where='1=1',array $args=[]):array {
        $windows=$p['windows']??[];if(!is_array($windows))throw new AirError('Invalid list windows');$w=$windows[$key]??[];if(!is_array($w))throw new AirError('Invalid list window');
        $size=$this->num($w+['size'=>20],'size',20,100);if(!in_array($size,[20,50,100],true))throw new AirError('Choose 20, 50 or 100 records per page');
        $page=$this->num($w+['page'=>1],'page',1,1000000);$query=$this->value($w+['query'=>''],'query',0,120);
        if($query!==''&&$search){$where.=' AND ('.implode(' OR ',array_map(fn($x)=>'instr(lower('.$x.'),lower(?))>0',$search)).')';foreach($search as $_)$args[]=ltrim($query,'#');}
        $fromSql=' FROM '.$from.' WHERE '.$where;$total=(int)$this->row('SELECT COUNT(*) n'.$fromSql,$args)['n'];$pages=max(1,(int)ceil($total/$size));$page=min($pages,$page);
        return ['rows'=>$this->rows('SELECT '.$cols.$fromSql.' ORDER BY '.$order.' LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args),'meta'=>['page'=>$page,'size'=>$size,'pages'=>$pages,'total'=>$total,'query'=>$query]];
    }
    /** Bounded, indexed record windows. Lists are scoped on the server, not sliced from a cached dashboard. */
    private function recordWindow(array $u,array $p):array {
        $kind=$this->select($p,'kind',['orders','tickets','ledger','deposits','catalog','staff_orders','staff_tickets','staff_deposits','staff_audit','staff_accounts','staff_catalog']);
        $uid=(int)$u['id'];$page=$this->num($p+['page'=>1],'page',1,1000000);
        $size=$this->num($p+['page_size'=>20],'page_size',20,100);if(!in_array($size,[20,50,100],true))throw new AirError('Choose 20, 50 or 100 records per page');
        $q=$this->value($p+['query'=>''],'query',0,120);$state=$this->value($p+['state'=>'all'],'state',1,40);
        $date=function(string $name)use($p){$s=$p[$name]??'';if($s==='')return '';if(!is_string($s)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$s))throw new AirError('Invalid date');$d=DateTimeImmutable::createFromFormat('!Y-m-d',$s,new DateTimeZone('UTC'));if(!$d||$d->format('Y-m-d')!==$s)throw new AirError('Invalid date');return $s;};
        $from=$date('from');$to=$date('to');if($from!==''&&$to!==''&&$from>$to)throw new AirError('Choose a valid date period');
        $staff=str_starts_with($kind,'staff_');if($staff)$this->staff($u);if(in_array($kind,['staff_deposits','staff_audit','staff_accounts','staff_catalog'],true))$this->owner($u);
        $k=$staff?substr($kind,6):$kind;$where=[];$args=[];$search=[];$states=[];$stateExpr='';$dateExpr='r.created_at';
        $account=$staff&&$u['role']==='owner'?'r.user_id,':'';
        if($k==='orders'){$table='requests r';$cols='r.id,'.$account.'r.service_name,r.units,'.($staff&&$u['role']!=='owner'?'NULL AS total,':'r.total,').'r.state,r.created_at';$search=['CAST(r.id AS TEXT)','r.service_name'];$states=['submitted','in_progress','delivered','revision','complete','cancelled'];$stateExpr='r.state';}
        elseif($k==='tickets'){$table='tickets r';$cols='r.id,'.$account.'r.subject,r.request_id,r.state,r.created_at';$search=['CAST(r.id AS TEXT)','r.subject'];$states=['open','closed'];$stateExpr='r.state';}
        elseif($k==='ledger'){$table='ledger r';$cols='r.id,r.kind,r.amount,r.reference,r.created_at';$search=['CAST(r.id AS TEXT)','r.kind','r.reference'];$states=['sandbox_credit','manual_credit','reservation','release','refund'];$stateExpr='r.kind';}
        elseif($k==='deposits'){$table='deposits r';$cols='r.id,'.$account.($staff?'r.payment_ref,':'').'r.amount,r.state,r.created_at';$search=['CAST(r.id AS TEXT)'];if($staff)$search[]='r.payment_ref';$states=['pending','approved','rejected'];$stateExpr='r.state';}
        elseif($k==='audit'){$table='audit r';$cols='r.id,r.actor_id,r.action,r.entity,r.entity_id,r.created_at';$search=['CAST(r.id AS TEXT)','r.action','r.entity','CAST(r.actor_id AS TEXT)'];}
        elseif($k==='accounts'){$table='users r';$cols='r.id,r.name,r.role,r.active,r.verified_at,r.created_at';$search=['CAST(r.id AS TEXT)','r.name','r.role'];$states=['customer','operator','owner'];$stateExpr='r.role';}
        else{$table=$this->catalogJoin('r');$cols='r.id,r.name,r.description,r.category,r.price,r.enabled,r.version,'.$this->catalogMetaColumns('r');$search=['CAST(r.id AS TEXT)','r.name','r.description','COALESCE(pc.display_name,c.display_name)',"COALESCE(pc.platform,'general')"];$states=self::CATALOG_BASES;$stateExpr='r.category';$dateExpr='';}
        if(!$staff&&$k!=='catalog'){$where[]='r.user_id=?';$args[]=$uid;}
        if(!$staff&&$k==='catalog')$where[]='r.enabled=1';
        if($state!=='all'){if($k==='catalog'&&preg_match('/^(base:(Content|Design|Strategy)|custom:[1-9][0-9]{0,17})$/D',$state))$where[]=$this->catalogKeyExpression('r').'=?';else{if(!in_array($state,$states,true))throw new AirError('Invalid record filter');$where[]=$stateExpr.'=?';}$args[]=$state;}
        if($k==='catalog'){$platform=$this->select($p+['platform'=>'all'],'platform',array_merge(['all'],self::CATALOG_PLATFORMS));if($platform!=='all'){$where[]="COALESCE(pc.platform,'general')=?";$args[]=$platform;}}
        if($q!==''){$term=ltrim($q,'#');$where[]='('.implode(' OR ',array_map(fn($v)=>'instr(lower('.$v.'),lower(?))>0',$search)).')';foreach($search as $_)$args[]=$term;}
        if($dateExpr){if($from!==''){$where[]=$dateExpr.'>=?';$args[]=$from.' 00:00:00';}if($to!==''){$where[]=$dateExpr.'<=?';$args[]=$to.' 23:59:59';}}
        elseif($from!==''||$to!=='')throw new AirError('Date filter is unavailable for catalog');
        $predicate=$where?' WHERE '.implode(' AND ',$where):'';
        $n=(int)$this->row('SELECT COUNT(*) n FROM '.$table.$predicate,$args)['n'];$pages=max(1,(int)ceil($n/$size));$page=min($page,$pages);
        $order=$k==='catalog'?$this->catalogSort('r'):'r.id DESC';
        $rows=$this->rows('SELECT '.$cols.' FROM '.$table.$predicate.' ORDER BY '.$order.' LIMIT '.$size.' OFFSET '.(($page-1)*$size),$args);
        if(!$staff&&$k==='catalog')foreach($rows as &$r){$r['price']=$this->effectiveCatalogPrice($uid,(int)$r['id'],(int)$r['price']);}unset($r);
        // Operator order queues need a total for order detail parity, but never receive wallet or financial history.
        return ['kind'=>$kind,'rows'=>$rows,'page'=>$page,'page_size'=>$size,'pages'=>$pages,'total'=>$n]+($k==='catalog'?['catalog_categories'=>$this->catalogCategoryMetadata(!$staff)]:[]);
    }

    private function smmAdapter(): SmmWorldAdapter {
        return new SmmWorldAdapter($this->config, $this->smmTransport);
    }
    private function smmAdmin(string $action, array $p, array $u): array {
        $this->owner($u);
        $adapter = $this->smmAdapter();
        if ($action === 'smm_status') {
            return ['enabled' => $adapter->enabled(), 'jobs' => $this->rows('SELECT request_id,provider_key,status,provider_order_id,updated_at FROM provider_dispatch_jobs ORDER BY id DESC LIMIT 50')];
        }
        if ($action === 'smm_balance') {
            return $adapter->balance();
        }
        if ($action === 'smm_services') {
            return ['services' => $adapter->services()];
        }
        throw new AirError('Unknown SMM action', 404);
    }

    public function dispatch(string $action,array $p):array{
        if($action==='session')return ['user'=>$this->user(),'csrf'=>$_SESSION['csrf'],'ari_ai_ready'=>$this->user()!==null&&$this->ariAiReady(),'mode'=>$this->config['mode'],'settings'=>$this->settings(),'support_contacts'=>$this->supportContacts(),'branding'=>$this->brandPublic(),'announcements'=>$this->activeBroadcasts($this->user()),'finance_display'=>$this->adminFinanceDisplay(),'insights'=>$this->insights($this->user()!==null||(int)$this->settings()['public_catalog']===1),'faq'=>$this->publicFaq(),'public_reviews'=>$this->publishedReviews(),'public_services'=>(int)$this->settings()['public_catalog']?$this->organizedServices(true):[],'catalog_categories'=>(int)$this->settings()['public_catalog']?$this->catalogCategoryMetadata(true):[],'manual_payment'=>$this->config['mode']==='sandbox'||$this->config['manual_payment_enabled'],'payment_instructions'=>$this->config['mode']==='sandbox'?'Fictional payment reference only. Do not send money.':($this->user()?$this->config['payment_instructions']:''),'policy_url'=>$this->config['policy_url'],'privacy_url'=>$this->config['privacy_url']];
        if($action==='service_insights'){$this->throttle('insights',(string)($_SERVER['REMOTE_ADDR']??'local'),60,60);return ['insights'=>$this->insights($this->user()!==null||(int)$this->settings()['public_catalog']===1),'faq'=>$this->publicFaq()];}
        if(in_array($action,['login','register','forgot','resend','verify','reset'],true))return $this->auth($action,$p);
        $u=$this->mustUser();$uid=(int)$u['id'];$this->throttle('user',$uid.'',180,60);
        if(in_array($action,['ari_ai_ask','ari_ai_status'],true))return $this->ariAi($action,$p,$u);
        if($action==='records_page')return $this->recordWindow($u,$p);
        if(str_starts_with($action,'exercise_'))return $this->providerExercise($action,$p,$u);
        if($action==='owner_launch_readiness'){$this->owner($u);return AirLaunchReadiness::check($this->db,$this->config);}
        if($action==='owner_launch_sample_plans'){$this->owner($u);if(($this->config['mode']??null)!=='sandbox'||($this->config['origin']??null)!=='https://air-staging.suavetaps.xyz')throw new AirError('Fictional sample plans are protected staging only',403);return AirLaunchReadiness::samplePlans();}
        if($action==='owner_observer_summary'){$this->owner($u);return AirOwnerObserver::forApp($this->config);}
        if(in_array($action,['owner_review_page','owner_review_mark'],true)){$this->owner($u);$q=AirOwnerReviewQueue::forApp($this->config);return $action==='owner_review_page'?$q->page($p):$q->mark($p);}
        if(str_starts_with($action,'smm_'))return $this->smmAdmin($action,$p,$u);
        if(str_starts_with($action,'adm_accounts_'))return $this->adminAccounts($action,$p,$u);
        if(str_starts_with($action,'adm_operations_'))return $this->adminOperations($action,$p,$u);
        if(str_starts_with($action,'adm_catalog_'))return $this->adminCatalog($action,$p,$u);
        if(str_starts_with($action,'adm_finance_'))return $this->adminFinance($action,$p,$u);
        if(str_starts_with($action,'adm_brand_'))return $this->adminBrand($action,$p,$u);
        if(str_starts_with($action,'adm_rewards_'))return $this->adminRewards($action,$p,$u);
        if(str_starts_with($action,'rewards_'))return $this->adminRewards($action,$p,$u);
        if($action==='logout'){$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));return ['ok'=>true];}
        if($action==='dashboard')return ['balance'=>$this->balance($uid),'summary'=>$this->rows('SELECT state,COUNT(*) AS count,SUM(total) AS total FROM requests WHERE user_id=? GROUP BY state',[$uid]),'requests'=>$this->rows('SELECT id,service_name,total,state,created_at FROM requests WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid]),'ledger'=>$this->rows('SELECT kind,amount,reference,created_at FROM ledger WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid]),'tickets'=>$this->rows('SELECT id,subject,state,request_id,created_at FROM tickets WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid]),'deposits'=>$this->rows('SELECT id,amount,state,created_at FROM deposits WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid]),'services'=>$this->organizedServices(false,$uid),'catalog_categories'=>$this->catalogCategoryMetadata(true),'announcements'=>$this->activeBroadcasts($u),'reviews'=>$this->rows('SELECT id,request_id,rating,body,consent,state,created_at FROM reviews WHERE user_id=? ORDER BY id DESC LIMIT 100',[$uid])];
        if($action==='profile'){ $name=$this->value($p,'name',1,80);$theme=$this->select($p,'theme',['system','light','dark']);$this->write('UPDATE users SET name=?,theme=? WHERE id=?',[$name,$theme,$uid]);return ['ok'=>true];}
        if($action==='password'){ $old=$p['current']??'';$new=$this->pass($p);$r=$this->row('SELECT password_hash FROM users WHERE id=?',[$uid]);if(!is_string($old)||strlen($old)>72||!password_verify($old,$r['password_hash']))throw new AirError('Current password incorrect');$this->write('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$uid]);$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));return ['ok'=>true];}
        if($action==='submit')return $this->txn(fn()=>$this->submitWithin($uid,$p));
        if($action==='batch'){
            $items=$p['items']??null;if(!is_array($items)||!array_is_list($items)||count($items)<1||count($items)>3)throw new AirError('Choose one to three services');
            return $this->txn(function()use($uid,$items){$ids=[];$services=[];foreach($items as $item){if(!is_array($item))throw new AirError('Invalid batch item');$sid=$this->num($item,'service',1,PHP_INT_MAX);if(in_array($sid,$services,true))throw new AirError('Duplicate service in batch');$services[]=$sid;$ids[]=$this->submitWithin($uid,$item)['id'];}return ['ids'=>$ids];});
        }
        if($action==='request'){ $id=$this->num($p,'id',1,PHP_INT_MAX);$r=$this->owned('requests',$id,$u,($p['staff']??false)===true);return ['request'=>$r,'events'=>$this->rows('SELECT kind,body,created_at FROM request_events WHERE request_id=? ORDER BY id',[$id]),'creative_output'=>($p['staff']??false)===true?null:($this->row("SELECT output_url FROM creative_render_jobs WHERE request_id=? AND status='succeeded' AND released=1",[$id])['output_url']??null),'review'=>($p['staff']??false)===true?null:$this->row('SELECT id,rating,body,consent,state FROM reviews WHERE request_id=? AND user_id=?',[$id,$uid])];}
        if($action==='request_state'){ $id=$this->num($p,'id',1,PHP_INT_MAX);$target=$this->select($p,'state',['in_progress','delivered','revision','complete','cancelled']);$staff=($p['staff']??false)===true;$body=$this->value($p,'body',1,2000);return $this->txn(function()use($u,$uid,$id,$target,$staff,$body){$r=$this->owned('requests',$id,$u,$staff);$allowed=$staff?['submitted'=>['in_progress','cancelled'],'in_progress'=>['delivered','cancelled'],'revision'=>['delivered','cancelled']]:['submitted'=>['cancelled'],'delivered'=>['revision','complete']];if(!in_array($target,$allowed[$r['state']]??[],true))throw new AirError('Invalid status transition',409);$this->write('UPDATE requests SET state=? WHERE id=?',[$target,$id]);if($target==='cancelled')$this->write("INSERT INTO ledger(user_id,kind,amount,reference) VALUES(?,'release',?,?)",[$r['user_id'],$r['total'],'release:'.$id]);$this->write('INSERT INTO request_events(request_id,actor_id,kind,body) VALUES(?,?,?,?)',[$id,$uid,$target,$body]);$this->log($uid,'state:'.$target,'request',$id);return ['ok'=>true];});}
        if($action==='deposit'){if($this->config['mode']!=='sandbox'&&!$this->config['manual_payment_enabled'])throw new AirError('Payments unavailable',503);$amount=$this->num($p,'amount',10000,10000000);$ref=$this->value($p,'reference',5,80);if(!preg_match('/^[A-Za-z0-9._-]+$/D',$ref))throw new AirError('Invalid payment reference');return $this->txn(function()use($uid,$amount,$ref){if($this->row('SELECT id FROM deposits WHERE payment_ref=?',[$ref]))throw new AirError('Reference already submitted',409);$this->write('INSERT INTO deposits(user_id,amount,payment_ref) VALUES(?,?,?)',[$uid,$amount,$ref]);return ['id'=>$this->id()];});}
        if($action==='deposit_review'){$this->owner($u);$id=$this->num($p,'id',1,PHP_INT_MAX);$state=$this->select($p,'state',['approved','rejected']);return $this->txn(function()use($u,$uid,$id,$state){$r=$this->owned('deposits',$id,$u,true);if($r['state']!=='pending')throw new AirError('Already reviewed',409);if($this->config['mode']!=='sandbox'&&!$this->config['manual_payment_enabled'])throw new AirError('Payments unavailable',503);$this->write('UPDATE deposits SET state=?,reviewed_by=? WHERE id=?',[$state,$uid,$id]);if($state==='approved')$this->write('INSERT INTO ledger(user_id,kind,amount,reference) VALUES(?,?,?,?)',[$r['user_id'],$this->config['mode']==='sandbox'?'sandbox_credit':'manual_credit',$r['amount'],'deposit:'.$id]);$this->log($uid,'deposit:'.$state,'deposit',$id);return ['ok'=>true];});}
        if($action==='ticket_create'){$subject=$this->value($p,'subject',3,100);$body=$this->value($p,'body',1,2000);$link=$p['request_id']??null;if($link!==null){$link=$this->num($p,'request_id',1,PHP_INT_MAX);$this->owned('requests',$link,$u);}return $this->txn(function()use($uid,$subject,$body,$link){$this->write('INSERT INTO tickets(user_id,request_id,subject) VALUES(?,?,?)',[$uid,$link,$subject]);$id=$this->id();$this->write('INSERT INTO ticket_messages(ticket_id,actor_id,body) VALUES(?,?,?)',[$id,$uid,$body]);return ['id'=>$id];});}
        if($action==='ticket'){$id=$this->num($p,'id',1,PHP_INT_MAX);$r=$this->owned('tickets',$id,$u,($p['staff']??false)===true);return ['ticket'=>$r,'messages'=>$this->rows('SELECT m.body,m.created_at,u.role FROM ticket_messages m JOIN users u ON u.id=m.actor_id WHERE m.ticket_id=? ORDER BY m.id',[$id])];}
        if($action==='ticket_update'){$id=$this->num($p,'id',1,PHP_INT_MAX);$staff=($p['staff']??false)===true;$operation=$this->select($p,'operation',['reply','close']);$body=$operation==='reply'?$this->value($p,'body',1,2000):'';return $this->txn(function()use($uid,$u,$id,$staff,$operation,$body){$r=$this->owned('tickets',$id,$u,$staff);if($r['state']!=='open')throw new AirError('Ticket closed',409);if($operation==='close')$this->write("UPDATE tickets SET state='closed' WHERE id=?",[$id]);else $this->write('INSERT INTO ticket_messages(ticket_id,actor_id,body) VALUES(?,?,?)',[$id,$uid,$body]);$this->log($uid,'ticket:'.$operation,'ticket',$id);return ['ok'=>true];});}
        if($action==='settings_get'){$this->owner($u);return ['settings'=>$this->settings(),'mode'=>$this->config['mode'],'payment_enabled'=>$this->config['mode']==='sandbox'||($this->config['manual_payment_enabled']??false),'identity'=>'Email and password','support_contacts'=>$this->supportContacts()];}
        if($action==='support_contacts_save')return $this->saveSupportContacts($u,$p);
        if($action==='settings_save'){$this->owner($u);$public=$this->num($p,'public_catalog',0,1);$open=$this->num($p,'new_requests_open',0,1);$max=$this->num($p,'max_items',1,10);return $this->txn(function()use($uid,$public,$open,$max){$this->write('UPDATE workspace_settings SET public_catalog=?,new_requests_open=?,max_items=?,updated_at=CURRENT_TIMESTAMP WHERE id=1',[$public,$open,$max]);$this->log($uid,'settings:save','workspace',1);return ['ok'=>true];});}
        if($action==='operations_report'){$this->owner($u);return $this->operationsReport();}
        if($action==='staff_performance'){$this->staff($u);return $this->insights(true);}
        if($action==='faq_admin'){$this->owner($u);return ['entries'=>$this->rows('SELECT * FROM faq_entries ORDER BY id DESC LIMIT 100')];}
        if($action==='faq_save'){$this->owner($u);$id=$this->num($p,'id',0,PHP_INT_MAX);$intent=$this->select($p,'intent',['services','wallet','track','account','guide','support','brief']);$keyword=strtolower($this->value($p,'keyword',3,60));$question=$this->value($p,'question',3,100);$answer=$this->value($p,'answer',10,500);$enabled=$this->num($p,'enabled',0,1);return $this->txn(function()use($id,$uid,$intent,$keyword,$question,$answer,$enabled){if($id){if(!$this->write('UPDATE faq_entries SET intent=?,keyword=?,question=?,answer=?,enabled=?,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$intent,$keyword,$question,$answer,$enabled,$id]))throw new AirError('FAQ record not found',404);}else{$this->write('INSERT INTO faq_entries(intent,keyword,question,answer,enabled) VALUES(?,?,?,?,?)',[$intent,$keyword,$question,$answer,$enabled]);$id=$this->id();}$this->log($uid,'faq:save','faq',$id);return ['id'=>$id];});}
        if($action==='render_admin'){$this->owner($u);$ready=$this->renderReady();$svc=(int)($this->config['creatomate']['service_id']??0);return ['ready'=>$ready,'provider'=>'Creatomate image rendering','template_check'=>$this->row('SELECT template_name,provider_updated_at,checked_at FROM creative_provider_state WHERE id=1'),'jobs'=>array_map(fn($r)=>$this->redactRender($r),$this->rows('SELECT * FROM creative_render_jobs ORDER BY id DESC LIMIT 100')),'eligible'=>$ready?$this->rows("SELECT r.id,r.service_name FROM requests r JOIN services s ON s.id=r.service_id WHERE r.service_id=? AND s.category='Design' AND r.state='in_progress' AND r.units=1 AND NOT EXISTS (SELECT 1 FROM creative_render_jobs j WHERE j.request_id=r.id) ORDER BY r.id DESC LIMIT 100",[$svc]):[]];}
        if($action==='render_template_check'){$this->owner($u);if(!$this->renderReady())throw new AirError('Creative renderer is not configured',503);$this->throttle('template-check',(string)$uid,5,300);try{$r=(new AirCreativeRenderer($this->config,$this->renderTransport))->checkApprovedTemplate();$this->write('INSERT INTO creative_provider_state(id,template_id,template_name,provider_updated_at,checked_at) VALUES(1,?,?,?,?) ON CONFLICT(id) DO UPDATE SET template_id=excluded.template_id,template_name=excluded.template_name,provider_updated_at=excluded.provider_updated_at,checked_at=excluded.checked_at',[$r['id'],$r['name'],$r['updated_at'],time()]);$this->log($uid,'render:template-check','creative_provider',1);return ['ok'=>true];}catch(Throwable $e){throw new AirError('Approved creative template could not be verified',503);}}
        if($action==='render_create'){
            $this->owner($u);if(!$this->renderReady())throw new AirError('Creative renderer is not configured',503);
            $check=$this->row('SELECT template_id,checked_at FROM creative_provider_state WHERE id=1');if(!$check||$check['template_id']!==$this->config['creatomate']['template_id']||(int)$check['checked_at']<time()-86400)throw new AirError('Check the approved template before rendering',409);$rid=$this->num($p,'id',1,PHP_INT_MAX);$copy=$this->value($p,'approved_copy',1,300);if(($p['approve']??null)!=='yes')throw new AirError('Explicit approval is needed for one creative render');$this->eligibleRender($rid);
            // Owner approval is required before the paid external request. Persist dispatch intent before the network call; an ambiguous failure cannot auto-retry.
            $id=$this->txn(function()use($rid,$uid){$this->eligibleRender($rid);if($this->row('SELECT id FROM creative_render_jobs WHERE request_id=?',[$rid]))throw new AirError('A render already exists; reconcile its status before further action',409);$limit=(int)$this->config['creatomate']['daily_limit'];$n=(int)$this->row("SELECT COUNT(*) n FROM creative_render_jobs WHERE date(created_at)=date('now')")['n'];if($n>=$limit)throw new AirError('Daily render limit reached',409);$nonce=bin2hex(random_bytes(16));$this->write("INSERT INTO creative_render_jobs(request_id,actor_id,nonce,status) VALUES(?,?,?,'dispatching')",[$rid,$uid,$nonce]);$id=$this->id();$this->log($uid,'render:approved','creative_render',$id);return $id;});
            $job=$this->renderJob($id);try{$res=(new AirCreativeRenderer($this->config,$this->renderTransport))->create($copy,$job['nonce']);$this->write('UPDATE creative_render_jobs SET provider_id=?,status=?,output_url=?,checked_at=?,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$res['id'],$res['status'],$res['url'],time(),$id]);}catch(Throwable $e){$this->write("UPDATE creative_render_jobs SET status='uncertain',updated_at=CURRENT_TIMESTAMP WHERE id=?",[$id]);throw new AirError('Render outcome uncertain. Review the provider dashboard; automatic retry is disabled.',409);}return ['job'=>$this->redactRender($this->renderJob($id))];
        }
        if($action==='render_refresh'){
            $this->owner($u);if(!$this->renderReady())throw new AirError('Creative renderer is not configured',503);$id=$this->num($p,'id',1,PHP_INT_MAX);$job=$this->renderJob($id);
            if(!$job['provider_id']||in_array($job['status'],['succeeded','failed','uncertain'],true))throw new AirError('No active render to refresh',409);
            $locked=$this->write('UPDATE creative_render_jobs SET checked_at=? WHERE id=? AND checked_at<=?',[time(),$id,time()-15]);if(!$locked)throw new AirError('Wait before refreshing again',429);
            try{$res=(new AirCreativeRenderer($this->config,$this->renderTransport))->status($job['provider_id']);$this->write('UPDATE creative_render_jobs SET status=?,output_url=?,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$res['status'],$res['url'],$id]);}catch(Throwable $e){throw new AirError('Render status unavailable; try again later',503);}return ['job'=>$this->redactRender($this->renderJob($id))];
        }
        if($action==='render_deliver'){$this->owner($u);$id=$this->num($p,'id',1,PHP_INT_MAX);if(($p['approve']??null)!=='yes')throw new AirError('Explicit approval is required to deliver reviewed artwork');return $this->txn(function()use($uid,$id){$j=$this->renderJob($id);$r=$this->row('SELECT id,state FROM requests WHERE id=?',[$j['request_id']]);$url=$j['output_url'];if($j['status']!=='succeeded'||(int)$j['released']===1||!$r||$r['state']!=='in_progress'||!is_string($url)||!in_array($url,['https://cdn.creatomate.com/renders/'.$j['provider_id'].'.png','https://cdn.creatomate.com/renders/'.$j['provider_id'].'.jpg'],true))throw new AirError('Reviewed output is not eligible for delivery',409);$this->write('UPDATE creative_render_jobs SET released=1,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$id]);$this->write("UPDATE requests SET state='delivered' WHERE id=?",[$r['id']]);$this->write("INSERT INTO request_events(request_id,actor_id,kind,body) VALUES(?,?,'delivered','Reviewed original image delivered by the Air team.')",[$r['id'],$uid]);$this->log($uid,'render:delivered','creative_render',$id);return ['ok'=>true];});}
        if($action==='review_submit'){$id=$this->num($p,'id',1,PHP_INT_MAX);$rating=$this->num($p,'rating',1,5);$body=$this->value($p,'body',10,500);$consent=$this->num($p,'consent',0,1);return $this->txn(function()use($uid,$u,$id,$rating,$body,$consent){$r=$this->owned('requests',$id,$u);if($r['state']!=='complete')throw new AirError('Only completed work can be reviewed',409);if($this->row('SELECT id FROM reviews WHERE request_id=?',[$id]))throw new AirError('A review already exists for this order',409);$this->write('INSERT INTO reviews(request_id,user_id,rating,body,consent,state) VALUES(?,?,?,?,?,?)',[$id,$uid,$rating,$body,$consent,$consent?'pending':'private']);$rid=$this->id();return ['id'=>$rid];});}
        if($action==='review_withdraw'){$id=$this->num($p,'id',1,PHP_INT_MAX);return $this->txn(function()use($uid,$id){if(!$this->write("UPDATE reviews SET consent=0,state='private' WHERE id=? AND user_id=?",[$id,$uid]))throw new AirError('Review not found',404);return ['ok'=>true];});}
        if($action==='reviews_admin'){$this->owner($u);return ['reviews'=>$this->rows("SELECT v.id,v.rating,v.body,v.state,v.created_at,r.service_name FROM reviews v JOIN requests r ON r.id=v.request_id WHERE v.consent=1 ORDER BY v.id DESC LIMIT 200")];}
        if($action==='review_moderate'){$this->owner($u);$id=$this->num($p,'id',1,PHP_INT_MAX);$state=$this->select($p,'state',['published','hidden']);return $this->txn(function()use($uid,$id,$state){if(!$this->write("UPDATE reviews SET state=? WHERE id=? AND consent=1 AND request_id IN (SELECT id FROM requests WHERE state='complete')",[$state,$id]))throw new AirError('Review not eligible for public display',409);$this->log($uid,'review:'.$state,'review',$id);return ['ok'=>true];});}
        if($action==='demo_sync_preview'){$this->staff($u);if($this->config['mode']!=='sandbox')throw new AirError('Offline simulation disabled outside sandbox',403);return $this->previewMirror($this->select($p,'scenario',['baseline','revision','unavailable']));}
        if($action==='demo_sync_apply'){$this->owner($u);if($this->config['mode']!=='sandbox')throw new AirError('Offline simulation disabled outside sandbox',403);$scenario=$this->select($p,'scenario',['baseline','revision','unavailable']);$expected=$this->num($p,'expected_revision',0,PHP_INT_MAX);return $this->txn(function()use($uid,$scenario,$expected){$now=$this->mirror();$preview=$this->previewMirror($scenario);if($now['digest']===$preview['digest'])return ['revision'=>$now['revision'],'changed'=>0,'replayed'=>true];if($now['revision']!==$expected)throw new AirError('Mirror changed; preview again',409);$this->write('INSERT INTO demo_mirror_snapshots(actor_id,scenario,digest,snapshot_json,changed_count) VALUES(?,?,?,?,?)',[$uid,$scenario,$preview['digest'],json_encode($preview['rows'],JSON_THROW_ON_ERROR),$preview['changed']]);$id=$this->id();$this->log($uid,'demo:mirror','demo_catalog',$id);return ['revision'=>$id,'changed'=>$preview['changed'],'replayed'=>false];});}
        if($action==='demo_catalog'){$this->staff($u);if($this->config['mode']!=='sandbox')return ['enabled'=>false,'rows'=>[],'history'=>[]];return ['enabled'=>true,'rows'=>$this->sampleScenario('baseline'),'history'=>$this->rows('SELECT scenario,available,changed,checked_at FROM demo_catalog_reviews ORDER BY id DESC LIMIT 50'),'mirror'=>$this->mirror(),'mirror_history'=>$this->rows('SELECT id,scenario,changed_count,created_at FROM demo_mirror_snapshots ORDER BY id DESC LIMIT 50')];}
        if($action==='demo_catalog_review'){$this->owner($u);if($this->config['mode']!=='sandbox')throw new AirError('Offline examples are disabled outside sandbox',403);$scenario=$this->select($p,'scenario',['baseline','revision','unavailable']);$rows=$this->sampleScenario($scenario);$available=count(array_filter($rows,fn($r)=>$r['status']!=='paused'));$changed=count(array_filter($rows,fn($r)=>$r['status']!=='available'));return $this->txn(function()use($uid,$scenario,$rows,$available,$changed){$this->write('INSERT INTO demo_catalog_reviews(actor_id,scenario,available,changed) VALUES(?,?,?,?)',[$uid,$scenario,$available,$changed]);$this->log($uid,'demo:review','demo_catalog',$this->id());return ['rows'=>$rows,'available'=>$available,'changed'=>$changed];});}
        if($action==='staff'){
            $this->staff($u);
            $isOwner=$u['role']==='owner';
            $count=fn(string $sql):int=>(int)($this->row($sql)['total']??0);
            $counts=[
                'open_orders'=>$count("SELECT COUNT(*) AS total FROM requests WHERE state IN ('submitted','in_progress','revision')"),
                'open_tickets'=>$count("SELECT COUNT(*) AS total FROM tickets WHERE state='open'"),
                'catalog'=>$count('SELECT COUNT(*) AS total FROM services'),
            ];
            if($isOwner)$counts+=[
                'pending_payments'=>$count("SELECT COUNT(*) AS total FROM deposits WHERE state='pending'"),
                'accounts'=>$count('SELECT COUNT(*) AS total FROM users'),
                'audit_events'=>$count('SELECT COUNT(*) AS total FROM audit'),
            ];
            $columns=$isOwner?'id,service_name,total,state,created_at':'id,service_name,state,created_at';
            return ['counts'=>$counts,'requests'=>$this->rows("SELECT $columns FROM requests ORDER BY id DESC LIMIT 5")];
        }
        if($action==='service_save')return $this->saveCatalogService($p,$u);
        if($action==='role'){$this->owner($u);$id=$this->num($p,'id',1,PHP_INT_MAX);$role=$this->select($p,'role',['customer','operator']);$active=$this->num($p,'active',0,1);return $this->txn(function()use($uid,$id,$role,$active){if(!$this->write("UPDATE users SET role=?,active=?,session_version=session_version+1 WHERE id=? AND role<>'owner'",[$role,$active,$id]))throw new AirError('Account not eligible',409);$this->log($uid,'role','user',$id);return ['ok'=>true];});}
        if($action==='announcement')return $this->adminBrand('adm_brand_legacy_publish',$p,$u);
        throw new AirError('Unknown action',404);
    }
}
