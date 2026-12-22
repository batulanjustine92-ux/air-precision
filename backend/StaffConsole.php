<?php
declare(strict_types=1);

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
