<?php
declare(strict_types=1);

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
