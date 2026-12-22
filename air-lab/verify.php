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
        return $row;
    }

    public function createTicket(int $trustedAccount, string $topic): int
    {
        if (!in_array($topic, ['creative-review','invoice-question','account-help'], true)) {
            throw new InvalidArgumentException('Unknown fixture topic');
        }
        $this->preferences($trustedAccount);
        $this->db->beginTransaction();
        try {
            $q = $this->db->prepare("INSERT INTO support_tickets (account_id, topic, status) VALUES (?, ?, 'open')");
            $q->execute([$trustedAccount, $topic]);
            $id = (int)$this->db->lastInsertId();
            $q = $this->db->prepare("INSERT INTO support_events (ticket_id, event_type) VALUES (?, 'created')");
            $q->execute([$id]);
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
    public const CATALOG=[
        'creative-review'=>['label'=>'Creative review','description'=>'Human feedback on a sample campaign design.','unit_cents'=>14900],
        'caption-review'=>['label'=>'Caption feedback','description'=>'Editorial feedback on sample caption copy.','unit_cents'=>9900],
        'thumbnail-review'=>['label'=>'Thumbnail feedback','description'=>'Human feedback on a sample thumbnail.','unit_cents'=>12900]
    ];
    public function __construct(string $path)
    {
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
    }
    public function all(int $account): array
    {
        $q=$this->db->prepare('SELECT id,service_code,units,unit_cents,quote_cents,status,created_at FROM creative_requests WHERE account_id=? ORDER BY id DESC LIMIT 50');
        $q->execute([$account]);
        return $q->fetchAll();
    }
    public function create(int $account,string $service,int $units,string $key): int
    {
        if(!isset(self::CATALOG[$service]) || $units<1 || $units>10 || !preg_match('/^[a-f0-9-]{36}$/D',$key))throw new InvalidArgumentException('Invalid sample request');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT id,service_code,units FROM creative_requests WHERE account_id=? AND request_key=?');
            $q->execute([$account,$key]);
            $old=$q->fetch();
            if($old!==false) {
                if($old['service_code']!==$service || (int)$old['units']!==$units)throw new DomainException('Request key conflict');
                $this->db->commit();return (int)$old['id'];
            }
            $q=$this->db->prepare('SELECT count(*) FROM creative_requests WHERE account_id=?');
            $q->execute([$account]);
            if((int)$q->fetchColumn()>=50)throw new DomainException('Sample limit reached');
            $price=self::CATALOG[$service]['unit_cents'];
            $q=$this->db->prepare("INSERT INTO creative_requests(account_id,request_key,service_code,units,unit_cents,quote_cents,status) VALUES(?,?,?,?,?,?,'requested')");
            $q->execute([$account,$key,$service,$units,$price,$price*$units]);
            $id=(int)$this->db->lastInsertId();
            $this->db->commit();
            return $id;
        } catch(Throwable $e) {if($this->db->inTransaction())$this->db->rollBack();throw $e;}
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
