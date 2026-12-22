<?php
declare(strict_types=1);


function airLabAuthorized(): bool {
    return (strtolower((string)($_SERVER['HTTPS'] ?? '')) === 'on' || (string)($_SERVER['SERVER_PORT'] ?? '') === '443')
        && strtolower((string)($_SERVER['HTTP_HOST'] ?? '')) === 'air-staging.suavetaps.xyz'
        && strtolower((string)($_SERVER['AUTH_TYPE'] ?? '')) === 'basic'
        && isset($_SERVER['REMOTE_USER']) && $_SERVER['REMOTE_USER'] !== '';
}



/** Pure persistence layer for synthetic accounts and support fixture topics.
 *  Account IDs must come from trusted authentication in any future integration,
 *  never directly from HTTP input. No HTTP route is included here.
 */
final class AirDemoStore
{
    private PDO $db;

    public function __construct(string $path)
    {
        $this->db = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->db->exec('PRAGMA busy_timeout = 3000');
    }

    public function install(string $schema): void
    {
        $this->db->exec($schema);
    }

    public function seed(int $trustedAccount): void
    {
        $q = $this->db->prepare("INSERT INTO account_preferences (account_id, theme, currency, locale) VALUES (?, 'system', 'PHP', 'en')");
        $q->execute([$trustedAccount]);
    }

    public function preferences(int $trustedAccount): array
    {
        $q = $this->db->prepare('SELECT theme, currency, locale FROM account_preferences WHERE account_id = ?');
        $q->execute([$trustedAccount]);
        $row = $q->fetch();
        if ($row === false) throw new DomainException('Account not found');
        return $row;
    }

    public function updatePreferences(int $trustedAccount, string $theme, string $currency, string $locale): array
    {
        if (!in_array($theme, ['light','dark','system'], true) ||
            !in_array($currency, ['PHP','USD','EUR','JPY','TWD'], true) ||
            !in_array($locale, ['en','fil'], true)) {
            throw new InvalidArgumentException('Invalid preferences');
        }
        $this->preferences($trustedAccount);
        $q = $this->db->prepare('UPDATE account_preferences SET theme=?, currency=?, locale=? WHERE account_id=?');
        $q->execute([$theme, $currency, $locale, $trustedAccount]);
        return $this->preferences($trustedAccount);
    }

    public function listTickets(int $trustedAccount): array
    {
        $this->preferences($trustedAccount);
        $q = $this->db->prepare('SELECT id, topic, status, created_at FROM support_tickets WHERE account_id=? ORDER BY id DESC LIMIT 50');
        $q->execute([$trustedAccount]);
        return $q->fetchAll();
    }

    public function ticket(int $trustedAccount, int $id): array
    {
        $q = $this->db->prepare('SELECT id, topic, status, created_at FROM support_tickets WHERE id=? AND account_id=?');
        $q->execute([$id, $trustedAccount]);
        $row = $q->fetch();
        if ($row === false) throw new DomainException('Ticket not found');
        $q = $this->db->prepare('SELECT event_type, created_at FROM support_events WHERE ticket_id=? ORDER BY id');
        $q->execute([$id]);
        $row['timeline'] = $q->fetchAll();
        $row['request_id']=null;
        if($this->db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='ticket_request_links'")->fetchColumn()!==false){
            $link=$this->db->prepare('SELECT request_id FROM ticket_request_links WHERE ticket_id=?');$link->execute([$id]);
            $request=$link->fetchColumn();if($request!==false)$row['request_id']=(int)$request;
        }
        return $row;
    }

    public function createTicket(int $trustedAccount, string $topic, ?int $requestId=null): int
    {
        if (!in_array($topic, ['creative-review','invoice-question','account-help'], true)) {
            throw new InvalidArgumentException('Unknown fixture topic');
        }
        $this->preferences($trustedAccount);
        if($requestId!==null){
            $this->db->exec("CREATE TABLE IF NOT EXISTS ticket_request_links (
                ticket_id INTEGER PRIMARY KEY REFERENCES support_tickets(id),
                request_id INTEGER NOT NULL REFERENCES creative_requests(id)
            )");
        }
        $this->db->beginTransaction();
        try {
            if($requestId!==null){
                $req=$this->db->prepare('SELECT id FROM creative_requests WHERE id=? AND account_id=?');$req->execute([$requestId,$trustedAccount]);
                if($req->fetchColumn()===false)throw new DomainException('Sample request unavailable');
            }
            $q = $this->db->prepare("INSERT INTO support_tickets (account_id, topic, status) VALUES (?, ?, 'open')");
            $q->execute([$trustedAccount, $topic]);
            $id = (int)$this->db->lastInsertId();
            $q = $this->db->prepare("INSERT INTO support_events (ticket_id, event_type) VALUES (?, 'created')");
            $q->execute([$id]);
            if($requestId!==null){
                $link=$this->db->prepare('INSERT INTO ticket_request_links(ticket_id,request_id) VALUES(?,?)');$link->execute([$id,$requestId]);
            }
            $this->db->commit();
            return $id;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function sampleReply(int $trustedAccount, int $id): void
    {
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("INSERT OR IGNORE INTO support_events (ticket_id,event_type) SELECT id,'sample-reply' FROM support_tickets WHERE id=? AND account_id=? AND status='open'");
            $q->execute([$id,$trustedAccount]);
            $ticket=$this->ticket($trustedAccount,$id);
            if ($ticket['status'] !== 'open') throw new DomainException('Ticket closed');
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function closeTicket(int $trustedAccount, int $id): void
    {
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("UPDATE support_tickets SET status='closed' WHERE id=? AND account_id=? AND status='open'");
            $q->execute([$id,$trustedAccount]);
            $this->ticket($trustedAccount,$id);
            $q=$this->db->prepare("INSERT OR IGNORE INTO support_events (ticket_id,event_type) VALUES (?, 'closed')");
            $q->execute([$id]);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}



/** Staging-only requests for human creative work. No execution or payment. */
final class AirCreativeRequests
{
    private PDO $db;
    private array $catalog;
    public const CATALOG=[
        'creative-review'=>['label'=>'Creative review','description'=>'Human feedback on a sample campaign design.','unit_cents'=>14900],
        'caption-review'=>['label'=>'Caption feedback','description'=>'Editorial feedback on sample caption copy.','unit_cents'=>9900],
        'thumbnail-review'=>['label'=>'Thumbnail feedback','description'=>'Human feedback on a sample thumbnail.','unit_cents'=>12900]
    ];
    public function __construct(string $path, ?array $catalog=null)
    {
        $this->catalog=$catalog??self::CATALOG;
        $this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA foreign_keys=ON');
        $this->db->exec('PRAGMA busy_timeout=3000');
        $this->db->exec("CREATE TABLE IF NOT EXISTS creative_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_id INTEGER NOT NULL REFERENCES account_preferences(account_id),
            request_key TEXT NOT NULL,
            service_code TEXT NOT NULL CHECK(service_code IN ('creative-review','caption-review','thumbnail-review')),
            units INTEGER NOT NULL CHECK(units BETWEEN 1 AND 10),
            unit_cents INTEGER NOT NULL CHECK(unit_cents BETWEEN 1 AND 1000000),
            quote_cents INTEGER NOT NULL CHECK(quote_cents=units*unit_cents),
            status TEXT NOT NULL CHECK(status IN ('requested','reviewed','cancelled')),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(account_id,request_key)
        )");
        $this->db->exec("CREATE TABLE IF NOT EXISTS creative_batches (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_id INTEGER NOT NULL REFERENCES account_preferences(account_id),
            batch_key TEXT NOT NULL,
            signature TEXT NOT NULL,
            request_ids TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(account_id,batch_key)
        )");
    }
    public function all(int $account): array
    {
        $q=$this->db->prepare('SELECT id,service_code,units,unit_cents,quote_cents,status,created_at FROM creative_requests WHERE account_id=? ORDER BY id DESC LIMIT 50');
        $q->execute([$account]);
        return $q->fetchAll();
    }
    public function create(int $account,string $service,int $units,string $key, ?int $expectedUnitCents=null): int
    {
        if(!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$key))throw new InvalidArgumentException('Invalid request key');
        $this->db->beginTransaction();
        try {
            $id=$this->createWithinTransaction($account,$service,$units,$key,$expectedUnitCents);
            $this->db->commit();return $id;
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function createWithinTransaction(int $account,string $service,int $units,string $key,?int $expectedUnitCents): int
    {
        if(!isset(self::CATALOG[$service])||$units<1||$units>10||!preg_match('/^[a-f0-9-]{36}$/D',$key))throw new InvalidArgumentException('Invalid sample request');
        $q=$this->db->prepare('SELECT id,service_code,units FROM creative_requests WHERE account_id=? AND request_key=?');
        $q->execute([$account,$key]);$old=$q->fetch();
        if($old!==false){
            if($old['service_code']!==$service||(int)$old['units']!==$units)throw new DomainException('Request key conflict');
            return (int)$old['id'];
        }
        $q=$this->db->prepare('SELECT count(*) FROM creative_requests WHERE account_id=?');
        $q->execute([$account]);
        if((int)$q->fetchColumn()>=50)throw new DomainException('Sample limit reached');
        if(!isset($this->catalog[$service]))throw new DomainException('Service is currently unavailable');
        $price=(int)$this->catalog[$service]['unit_cents'];
        if($expectedUnitCents!==null&&$price!==$expectedUnitCents)throw new DomainException('Quote changed; reload before saving');
        $q=$this->db->prepare("INSERT INTO creative_requests(account_id,request_key,service_code,units,unit_cents,quote_cents,status) VALUES(?,?,?,?,?,?,'requested')");
        $q->execute([$account,$key,$service,$units,$price,$price*$units]);
        return (int)$this->db->lastInsertId();
    }
    public function createBatch(int $account,array $rows,string $key): array
    {
        if(count($rows)<1||count($rows)>3||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$key))throw new InvalidArgumentException('Invalid batch');
        $normalized=[];
        foreach($rows as $row){
            if(!is_array($row)||!is_string($row['service']??null)||!is_int($row['units']??null)||!is_int($row['expected_unit_cents']??null))throw new InvalidArgumentException('Invalid batch row');
            $code=$row['service'];if(isset($normalized[$code])||!isset(self::CATALOG[$code])||$row['units']<1||$row['units']>10)throw new InvalidArgumentException('Duplicate or invalid sample service');
            $normalized[$code]=[$row['units'],$row['expected_unit_cents']];
        }
        ksort($normalized);
        $signature=hash('sha256',json_encode($normalized,JSON_THROW_ON_ERROR));
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('SELECT signature,request_ids FROM creative_batches WHERE account_id=? AND batch_key=?');
            $q->execute([$account,$key]);$old=$q->fetch();
            if($old!==false){
                if(!hash_equals($old['signature'],$signature))throw new DomainException('Batch key conflict');
                $ids=json_decode($old['request_ids'],true,8,JSON_THROW_ON_ERROR);$this->db->commit();return $ids;
            }
            $ids=[];
            foreach($normalized as $code=>[$units,$price]){
                $rowKey=substr(hash('sha256','batch:'.$key.':'.$code),0,36);
                $ids[]=$this->createWithinTransaction($account,$code,$units,$rowKey,$price);
            }
            $q=$this->db->prepare('INSERT INTO creative_batches(account_id,batch_key,signature,request_ids) VALUES(?,?,?,?)');
            $q->execute([$account,$key,$signature,json_encode($ids,JSON_THROW_ON_ERROR)]);
            $this->db->commit();return $ids;
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function transition(int $account,int $id,string $target): void
    {
        if(!in_array($target,['reviewed','cancelled'],true))throw new InvalidArgumentException('Invalid status');
        $q=$this->db->prepare("UPDATE creative_requests SET status=? WHERE account_id=? AND id=? AND status='requested'");
        $q->execute([$target,$account,$id]);
        if($q->rowCount()===1)return;
        $q=$this->db->prepare('SELECT status FROM creative_requests WHERE account_id=? AND id=?');
        $q->execute([$account,$id]);
        if($q->fetchColumn()!==$target)throw new DomainException('Request unavailable or status cannot change');
    }
    public function report(int $account): array
    {
        $q=$this->db->prepare("SELECT count(*) AS total,
            coalesce(sum(CASE WHEN status='requested' THEN 1 ELSE 0 END),0) AS requested,
            coalesce(sum(CASE WHEN status='reviewed' THEN 1 ELSE 0 END),0) AS reviewed,
            coalesce(sum(CASE WHEN status='cancelled' THEN 1 ELSE 0 END),0) AS cancelled,
            coalesce(sum(CASE WHEN status!='cancelled' THEN quote_cents ELSE 0 END),0) AS active_quote_cents
            FROM creative_requests WHERE account_id=?");
        $q->execute([$account]);
        return $q->fetch();
    }
}



/** Fictional PHP-denominated test credits only. Never a payment or real wallet. */
final class AirSampleLedger
{
    private PDO $db;
    public function __construct(string $path)
    {
        $this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA foreign_keys=ON');
        $this->db->exec('PRAGMA busy_timeout=3000');
        $this->db->exec("CREATE TABLE IF NOT EXISTS sample_ledger (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            account_id INTEGER NOT NULL REFERENCES account_preferences(account_id),
            event_key TEXT NOT NULL,
            kind TEXT NOT NULL CHECK(kind IN ('opening','credit','reserve','release')),
            amount_cents INTEGER NOT NULL CHECK(amount_cents!=0),
            request_id INTEGER REFERENCES creative_requests(id),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(account_id,event_key),
            CHECK((kind IN ('opening','credit') AND amount_cents>0 AND request_id IS NULL)
            OR (kind='reserve' AND amount_cents<0 AND request_id IS NOT NULL)
            OR (kind='release' AND amount_cents>0 AND request_id IS NOT NULL))
        )");
    }
    public function seed(int $account): void
    {
        $q=$this->db->prepare("INSERT OR IGNORE INTO sample_ledger(account_id,event_key,kind,amount_cents) VALUES(?,'opening','opening',125000)");
        $q->execute([$account]);
    }
    private function balance(int $account): int
    {
        $q=$this->db->prepare('SELECT COALESCE(SUM(amount_cents),0) FROM sample_ledger WHERE account_id=?');
        $q->execute([$account]);return (int)$q->fetchColumn();
    }
    private function event(int $account,string $key): ?array
    {
        $q=$this->db->prepare('SELECT id,kind,amount_cents,request_id FROM sample_ledger WHERE account_id=? AND event_key=?');
        $q->execute([$account,$key]);$row=$q->fetch();return $row===false?null:$row;
    }
    private function add(int $account,string $key,string $kind,int $amount,?int $id=null): int
    {
        $q=$this->db->prepare('INSERT INTO sample_ledger(account_id,event_key,kind,amount_cents,request_id) VALUES(?,?,?,?,?)');
        $q->execute([$account,$key,$kind,$amount,$id]);return (int)$this->db->lastInsertId();
    }
    private function request(int $account,int $id): array
    {
        $q=$this->db->prepare('SELECT quote_cents,status FROM creative_requests WHERE account_id=? AND id=?');
        $q->execute([$account,$id]);$r=$q->fetch();if($r===false)throw new DomainException('Request not found');return $r;
    }
    public function summary(int $account): array
    {
        $q=$this->db->prepare('SELECT id,kind,amount_cents,request_id,created_at FROM sample_ledger WHERE account_id=? ORDER BY id DESC LIMIT 160');
        $q->execute([$account]);$entries=$q->fetchAll();
        $reserves=[];
        foreach (array_reverse($entries) as $entry) if ($entry['request_id']!==null) $reserves[(int)$entry['request_id']]=$entry['kind']==='reserve'?'reserved':'released';
        return ['balance_cents'=>$this->balance($account),'entries'=>$entries,'request_budget'=>$reserves,'currency'=>'PHP','synthetic'=>true];
    }
    public function credit(int $account,int $amount,string $key): int
    {
        if(!in_array($amount,[10000,25000,50000],true)||!preg_match('/^[a-f0-9-]{36}$/D',$key))throw new InvalidArgumentException('Invalid sample credit');
        $key='credit-'.$key;
        $this->db->beginTransaction();
        try{
            $old=$this->event($account,$key);
            if($old!==null){
                if((int)$old['amount_cents']!==$amount)throw new DomainException('Sample credit conflict');
                $this->db->commit();return (int)$old['id'];
            }
            $q=$this->db->prepare("SELECT count(*) FROM sample_ledger WHERE account_id=? AND kind='credit'");
            $q->execute([$account]);if((int)$q->fetchColumn()>=50)throw new DomainException('Sample credit limit reached');
            $id=$this->add($account,$key,'credit',$amount);
            $this->db->commit();return $id;
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function reserve(int $account,int $id): int
    {
        $this->db->beginTransaction();
        try {
            $req=$this->request($account,$id);
            if($req['status']!=='requested')throw new DomainException('Request not reservable');
            if($this->event($account,'release-'.$id)!==null)throw new DomainException('Reservation was released');
            $old=$this->event($account,'reserve-'.$id);
            if($old!==null){$this->db->commit();return (int)$old['id'];}
            $amount=(int)$req['quote_cents'];if($this->balance($account)<$amount)throw new DomainException('Insufficient sample credits');
            $receipt=$this->add($account,'reserve-'.$id,'reserve',-$amount,$id);
            $this->db->commit();return $receipt;
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function releaseWithinTransaction(int $account,int $id): ?int
    {
        $old=$this->event($account,'release-'.$id);
        if($old!==null)return (int)$old['id'];
        $reserved=$this->event($account,'reserve-'.$id);
        if($reserved===null)return null;
        return $this->add($account,'release-'.$id,'release',-(int)$reserved['amount_cents'],$id);
    }
    public function release(int $account,int $id): ?int
    {
        $this->db->beginTransaction();
        try{$this->request($account,$id);$receipt=$this->releaseWithinTransaction($account,$id);$this->db->commit();return $receipt;}
        catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function cancel(int $account,int $id): void
    {
        $this->db->beginTransaction();
        try{
            $req=$this->request($account,$id);
            if($req['status']==='reviewed')throw new DomainException('Reviewed request cannot be cancelled');
            $q=$this->db->prepare("UPDATE creative_requests SET status='cancelled' WHERE account_id=? AND id=? AND status='requested'");
            $q->execute([$account,$id]);
            $this->releaseWithinTransaction($account,$id);
            $this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}



/** Application-level demo credentials inside a separately authenticated staging lab.
 * Uses only explicitly fake usernames. No email, recovery, MFA or production accounts.
 */
final class AirDemoIdentity
{
    private PDO $db;
    public function __construct(string $path)
    {
        $this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA busy_timeout=3000');
        $this->db->exec("CREATE TABLE IF NOT EXISTS demo_identity (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            db_key TEXT NOT NULL UNIQUE,
            credential_version INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS demo_auth_rate (
            id INTEGER PRIMARY KEY CHECK(id=1),
            window_start INTEGER NOT NULL,
            attempts INTEGER NOT NULL CHECK(attempts>=0)
        )");
    }
    private function validate(string $username,string $password): void
    {
        if(!preg_match('/^demo-[a-z0-9-]{3,24}$/D',$username) || strlen($password)<12 || strlen($password)>72 || str_contains($password,"\0"))throw new InvalidArgumentException('Use demo username and a synthetic password of 12–72 bytes');
    }
    private function throttle(): void
    {
        $time=time();$this->db->beginTransaction();
        try{
            // Write first to serialize concurrent auth attempts.
            $q=$this->db->prepare('INSERT OR IGNORE INTO demo_auth_rate(id,window_start,attempts) VALUES(1,?,0)');$q->execute([$time]);
            $q=$this->db->prepare('UPDATE demo_auth_rate SET window_start=?,attempts=0 WHERE id=1 AND window_start<?');$q->execute([$time,$time-600]);
            $q=$this->db->query('SELECT attempts FROM demo_auth_rate WHERE id=1');
            if((int)$q->fetchColumn()>=12)throw new DomainException('Too many demo authentication attempts; wait ten minutes');
            $this->db->exec('UPDATE demo_auth_rate SET attempts=attempts+1 WHERE id=1');
            $this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function hash(string $password): string
    {
        return password_hash($password,defined('PASSWORD_ARGON2ID')?PASSWORD_ARGON2ID:PASSWORD_DEFAULT);
    }
    public function listDemoAccounts(): array
    {
        return $this->db->query('SELECT id,username FROM demo_identity ORDER BY id LIMIT 3')->fetchAll();
    }
    public function lookup(int $id): ?array
    {
        $q=$this->db->prepare('SELECT id,username,db_key,credential_version FROM demo_identity WHERE id=?');$q->execute([$id]);
        $row=$q->fetch();return $row===false?null:$row;
    }
    public function register(string $username,string $password): array
    {
        $this->validate($username,$password);$this->throttle();
        $hash=$this->hash($password);
        $this->db->beginTransaction();
        try{
            $this->db->exec('UPDATE demo_auth_rate SET attempts=attempts WHERE id=1');
            if((int)$this->db->query('SELECT count(*) FROM demo_identity')->fetchColumn()>=3)throw new DomainException('Demo account limit reached');
            $q=$this->db->prepare('INSERT INTO demo_identity(username,password_hash,db_key) VALUES(?,?,?)');
            try{$q->execute([$username,$hash,bin2hex(random_bytes(24))]);}catch(PDOException $e){throw new DomainException('Demo account could not be created');}
            $id=(int)$this->db->lastInsertId();$this->db->commit();return $this->lookup($id)??throw new RuntimeException('Identity not found');
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function login(string $username,string $password): ?array
    {
        $this->validate($username,$password);$this->throttle();
        $q=$this->db->prepare('SELECT id,password_hash FROM demo_identity WHERE username=?');$q->execute([$username]);$row=$q->fetch();
        $hash=$row===false?$this->hash(bin2hex(random_bytes(18))):$row['password_hash'];
        if(!password_verify($password,$hash)||$row===false)return null;
        return $this->lookup((int)$row['id']);
    }
    public function changePassword(int $id,string $current,string $next): ?array
    {
        $row=$this->lookup($id);if($row===null)return null;
        $this->validate($row['username'],$current);$this->validate($row['username'],$next);$this->throttle();
        $q=$this->db->prepare('SELECT password_hash,credential_version FROM demo_identity WHERE id=?');$q->execute([$id]);$prior=$q->fetch();
        if($prior===false||!password_verify($current,$prior['password_hash']))return null;
        $q=$this->db->prepare('UPDATE demo_identity SET password_hash=?,credential_version=credential_version+1 WHERE id=? AND credential_version=?');
        $q->execute([$this->hash($next),$id,$prior['credential_version']]);
        return $q->rowCount()===1?$this->lookup($id):null;
    }
}



/** Outer authenticated owner only. Named demo identities never gain operator access. */
final class AirStaffConsole
{
    public function __construct(private string $directory,private AirDemoIdentity $identities,bool $operator)
    {
        if(!$operator)throw new DomainException('Operator access required');
    }
    public function accounts(): array
    {
        return $this->identities->listDemoAccounts();
    }
    private function workspace(int $identity): array
    {
        $row=$this->identities->lookup($identity);
        if($row===null||!preg_match('/^[a-f0-9]{48}$/D',$row['db_key']))throw new DomainException('Sample account unavailable');
        $path=$this->directory.'/identity-'.$row['db_key'].'.sqlite';
        if(!is_file($path)||is_link($path)||is_link($path.'.lock'))throw new DomainException('Sample workspace not initialized');
        $lock=fopen($path.'.lock','c');
        if($lock===false||!chmod($path.'.lock',0600)||!flock($lock,LOCK_EX)){if(is_resource($lock))fclose($lock);throw new RuntimeException('Workspace lock');}
        return [$row,$path,$lock];
    }
    private function auditConnection(string $path): PDO
    {
        $db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA busy_timeout=3000');
        $db->exec("CREATE TABLE IF NOT EXISTS sample_staff_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            action TEXT NOT NULL CHECK(action IN ('request-review','request-cancel','ticket-reply','ticket-close')),
            record_id INTEGER NOT NULL CHECK(record_id>0),
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(action,record_id)
        )");return $db;
    }
    private function details(array $row,AirDemoStore $store,AirCreativeRequests $requests,AirSampleLedger $wallet,PDO $audit): array
    {
        return ['account'=>['id'=>(int)$row['id'],'name'=>$row['username']],
            'preferences'=>$store->preferences(1001),
            'requests'=>$requests->all(1001),
            'report'=>$requests->report(1001),
            'tickets'=>array_map(fn($item)=>$store->ticket(1001,(int)$item['id']),$store->listTickets(1001)),
            'wallet'=>$wallet->summary(1001),
            'operator_events'=>$audit->query('SELECT id,action,record_id,created_at FROM sample_staff_events ORDER BY id DESC LIMIT 100')->fetchAll()];
    }
    public function inspect(int $identity): array
    {
        [$row,$path,$lock]=$this->workspace($identity);
        try{
            return $this->details($row,new AirDemoStore($path),new AirCreativeRequests($path),new AirSampleLedger($path),$this->auditConnection($path));
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    public function act(int $identity,string $action,int $record): array
    {
        if($record<=0||!in_array($action,['request-review','request-cancel','ticket-reply','ticket-close'],true))throw new InvalidArgumentException('Invalid sample staff action');
        [$row,$path,$lock]=$this->workspace($identity);
        try{
            $store=new AirDemoStore($path);$requests=new AirCreativeRequests($path);$wallet=new AirSampleLedger($path);$audit=$this->auditConnection($path);
            switch($action){
                case 'request-review':$requests->transition(1001,$record,'reviewed');break;
                case 'request-cancel':$wallet->cancel(1001,$record);break;
                case 'ticket-reply':$store->sampleReply(1001,$record);break;
                case 'ticket-close':$store->closeTicket(1001,$record);break;
            }
            // Idempotent sample event. Not a production-grade tamper-evident audit log.
            $q=$audit->prepare('INSERT OR IGNORE INTO sample_staff_events(action,record_id) VALUES(?,?)');$q->execute([$action,$record]);
            return $this->details($row,$store,$requests,$wallet,$audit);
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
}



/** Shared catalog in one protected staging realm; deliberately limited to human creative feedback. */
final class AirCatalogSettings
{
    public const NOTICES=[
        'none'=>null,
        'maintenance'=>'Sample maintenance notice: the private lab is being tested.',
        'hours'=>'Sample support hours: messages are reviewed during business hours.',
        'creative'=>'Creative review is available for sample requests.'
    ];
    private PDO $db;
    public function __construct(string $path)
    {
        $this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA busy_timeout=3000');
        $this->db->exec("CREATE TABLE IF NOT EXISTS catalog_settings (
            service_code TEXT PRIMARY KEY CHECK(service_code IN ('creative-review','caption-review','thumbnail-review')),
            unit_cents INTEGER NOT NULL CHECK(unit_cents BETWEEN 5000 AND 100000),
            enabled INTEGER NOT NULL CHECK(enabled IN (0,1)),
            revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
        );
        CREATE TABLE IF NOT EXISTS notice_settings (
            id INTEGER PRIMARY KEY CHECK(id=1),
            notice_code TEXT NOT NULL CHECK(notice_code IN ('none','maintenance','hours','creative')),
            revision INTEGER NOT NULL DEFAULT 1
        )");
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('INSERT OR IGNORE INTO catalog_settings(service_code,unit_cents,enabled) VALUES(?,?,1)');
            foreach(AirCreativeRequests::CATALOG as $key=>$item)$q->execute([$key,$item['unit_cents']]);
            $this->db->exec("INSERT OR IGNORE INTO notice_settings(id,notice_code) VALUES(1,'none')");
            $this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function catalog(bool $includeDisabled=false): array
    {
        $all=[];
        foreach($this->db->query('SELECT * FROM catalog_settings ORDER BY service_code') as $row){
            $code=$row['service_code'];if(!isset(AirCreativeRequests::CATALOG[$code]))continue;
            if(!$includeDisabled&&!(bool)$row['enabled'])continue;
            $all[$code]=array_merge(AirCreativeRequests::CATALOG[$code],['unit_cents'=>(int)$row['unit_cents'],'enabled'=>(bool)$row['enabled'],'revision'=>(int)$row['revision']]);
        }
        return $all;
    }
    public function notice(): array
    {
        $r=$this->db->query('SELECT notice_code,revision FROM notice_settings WHERE id=1')->fetch();
        return ['code'=>$r['notice_code'],'text'=>self::NOTICES[$r['notice_code']],'revision'=>(int)$r['revision']];
    }
    public function update(bool $operator,string $code,int $unit,bool $enabled,int $revision): void
    {
        if(!$operator)throw new DomainException('Operator access required');
        if(!isset(AirCreativeRequests::CATALOG[$code])||$unit<5000||$unit>100000||$revision<1)throw new InvalidArgumentException('Invalid catalog setting');
        $q=$this->db->prepare('UPDATE catalog_settings SET unit_cents=?,enabled=?,revision=revision+1 WHERE service_code=? AND revision=?');
        $q->execute([$unit,$enabled?1:0,$code,$revision]);
        if($q->rowCount()!==1)throw new DomainException('Catalog changed; reload before saving');
    }
    public function setNotice(bool $operator,string $code,int $revision): void
    {
        if(!$operator)throw new DomainException('Operator access required');
        if(!array_key_exists($code,self::NOTICES)||$revision<1)throw new InvalidArgumentException('Unknown notice');
        $q=$this->db->prepare('UPDATE notice_settings SET notice_code=?,revision=revision+1 WHERE id=1 AND revision=?');
        $q->execute([$code,$revision]);if($q->rowCount()!==1)throw new DomainException('Notice changed; reload before saving');
    }
}



/** Internal recent sample activity only; no email, SMS, social messaging or external delivery. */
final class AirWorkspaceInbox
{
    private PDO $db;
    public function __construct(string $path)
    {
        $this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA foreign_keys=ON');$this->db->exec('PRAGMA busy_timeout=3000');
        $this->db->exec("CREATE TABLE IF NOT EXISTS inbox_preferences (
            account_id INTEGER PRIMARY KEY REFERENCES account_preferences(account_id),
            request_events INTEGER NOT NULL DEFAULT 1 CHECK(request_events IN (0,1)),
            ticket_events INTEGER NOT NULL DEFAULT 1 CHECK(ticket_events IN (0,1)),
            wallet_events INTEGER NOT NULL DEFAULT 1 CHECK(wallet_events IN (0,1))
        );
        CREATE TABLE IF NOT EXISTS inbox_read (
            account_id INTEGER NOT NULL REFERENCES account_preferences(account_id),
            event_key TEXT NOT NULL,
            PRIMARY KEY(account_id,event_key)
        )");
    }
    public function preferences(int $account): array
    {
        $q=$this->db->prepare('INSERT OR IGNORE INTO inbox_preferences(account_id) VALUES(?)');$q->execute([$account]);
        $q=$this->db->prepare('SELECT request_events,ticket_events,wallet_events FROM inbox_preferences WHERE account_id=?');$q->execute([$account]);
        $row=$q->fetch();if($row===false)throw new DomainException('Account not found');
        return array_map(fn($v)=>(bool)$v,$row);
    }
    public function save(int $account,bool $requests,bool $tickets,bool $wallet): array
    {
        $this->preferences($account);
        $q=$this->db->prepare('UPDATE inbox_preferences SET request_events=?,ticket_events=?,wallet_events=? WHERE account_id=?');
        $q->execute([$requests?1:0,$tickets?1:0,$wallet?1:0,$account]);
        return $this->preferences($account);
    }
    public function feed(int $account,array $requests,array $tickets,array $wallet): array
    {
        $prefs=$this->preferences($account);$items=[];
        if($prefs['request_events'])foreach($requests as $r)$items[]=['key'=>'request-'.$r['id'],'type'=>'request','id'=>(int)$r['id'],'label'=>'Creative request #'.$r['id'].' saved · current status '.$r['status'],'at'=>$r['created_at']];
        if($prefs['ticket_events'])foreach($tickets as $t)foreach($t['timeline'] as $event)$items[]=['key'=>'ticket-'.$t['id'].'-'.$event['event_type'],'type'=>'ticket','id'=>(int)$t['id'],'label'=>'Sample ticket #'.$t['id'].' · '.$event['event_type'],'at'=>$event['created_at']];
        if($prefs['wallet_events'])foreach($wallet['entries'] as $entry)$items[]=['key'=>'wallet-'.$entry['id'],'type'=>'wallet','id'=>(int)$entry['id'],'label'=>'Sample receipt #'.$entry['id'].' · '.$entry['kind'],'at'=>$entry['created_at']];
        usort($items,fn($a,$b)=>strcmp($b['at'],$a['at'])?:strcmp($b['key'],$a['key']));
        $items=array_slice($items,0,30);
        $q=$this->db->prepare('SELECT event_key FROM inbox_read WHERE account_id=?');$q->execute([$account]);$read=array_fill_keys(array_column($q->fetchAll(),'event_key'),true);
        $unread=0;foreach($items as &$item){$item['read']=isset($read[$item['key']]);if(!$item['read'])$unread++;}unset($item);
        return ['preferences'=>$prefs,'events'=>$items,'unread'=>$unread];
    }
    public function mark(int $account,array $visible,?string $key=null): void
    {
        $keys=array_column($visible,'key');
        if($key!==null){if(!in_array($key,$keys,true))throw new DomainException('Unknown sample event');$keys=[$key];}
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('INSERT OR IGNORE INTO inbox_read(account_id,event_key) VALUES(?,?)');foreach($keys as $k)$q->execute([$account,$k]);
            $this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}

$schema=<<<'AIR_SCHEMA'
PRAGMA foreign_keys = ON;
CREATE TABLE account_preferences (
    account_id INTEGER PRIMARY KEY CHECK (account_id > 0),
    theme TEXT NOT NULL CHECK (theme IN ('light','dark','system')),
    currency TEXT NOT NULL CHECK (currency IN ('PHP','USD','EUR','JPY','TWD')),
    locale TEXT NOT NULL CHECK (locale IN ('en','fil'))
);
CREATE TABLE support_tickets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    account_id INTEGER NOT NULL REFERENCES account_preferences(account_id),
    topic TEXT NOT NULL CHECK (topic IN ('creative-review','invoice-question','account-help')),
    status TEXT NOT NULL CHECK (status IN ('open','closed')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE support_events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ticket_id INTEGER NOT NULL REFERENCES support_tickets(id),
    event_type TEXT NOT NULL CHECK (event_type IN ('created','sample-reply','closed')),
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(ticket_id,event_type)
);
AIR_SCHEMA;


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
