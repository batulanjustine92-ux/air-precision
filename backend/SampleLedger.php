<?php
declare(strict_types=1);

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
