<?php
declare(strict_types=1);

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
