<?php
declare(strict_types=1);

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
