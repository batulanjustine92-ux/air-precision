<?php
declare(strict_types=1);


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



/** HTTPS smoke test only. Built into a standalone diagnostic by the packaging script.
 *  No external data, service providers, email, credentials or payment APIs.
 */
function airSelfTest(string $schema, string $privateParent): array
{
    $checks = [];
    $folder = null;
    $store = null;
    $path = null;
    try {
        $candidate = $privateParent . '/.air-slice-check-' . bin2hex(random_bytes(16));
        if (!mkdir($candidate, 0700)) throw new RuntimeException('Create private directory');
        $folder = $candidate;
        $path = $folder . '/sample.sqlite';
        $store = new AirDemoStore($path);
        if (!chmod($path, 0600)) throw new RuntimeException('Set database permissions');
        $store->install($schema);
        $store->seed(1001);
        $store->seed(1002);
        $checks['account_defaults'] = $store->preferences(1001)['currency'] === 'PHP';
        $checks['preferences_update'] = $store->updatePreferences(1001,'dark','USD','fil') === ['theme'=>'dark','currency'=>'USD','locale'=>'fil'];
        $checks['account_isolation'] = $store->preferences(1002)['currency'] === 'PHP';
        try { $store->updatePreferences(1001,'neon','USD','en'); $checks['invalid_preference_rejected']=false; }
        catch (InvalidArgumentException $e) { $checks['invalid_preference_rejected']=true; }
        $ticket=$store->createTicket(1001,'creative-review');
        $checks['ticket_created'] = $store->ticket(1001,$ticket)['status'] === 'open';
        $checks['ticket_list_isolated'] = count($store->listTickets(1001))===1 && count($store->listTickets(1002))===0;
        try { $store->ticket(1002,$ticket); $checks['cross_account_read_denied']=false; } catch (DomainException $e) { $checks['cross_account_read_denied']=true; }
        try { $store->closeTicket(1002,$ticket); $checks['cross_account_write_denied']=false; } catch (DomainException $e) { $checks['cross_account_write_denied']=$store->ticket(1001,$ticket)['status']==='open'; }
        $store->sampleReply(1001,$ticket);
        $store->sampleReply(1001,$ticket);
        $checks['reply_idempotent'] = count($store->ticket(1001,$ticket)['timeline'])===2;
        $store->closeTicket(1001,$ticket);
        $store->closeTicket(1001,$ticket);
        $checks['close_idempotent'] = $store->ticket(1001,$ticket)['status']==='closed' && count($store->ticket(1001,$ticket)['timeline'])===3;
        try { $store->sampleReply(1001,$ticket); $checks['closed_reply_denied']=false; } catch (DomainException $e) { $checks['closed_reply_denied']=true; }
        $store=null;
        $store=new AirDemoStore($path);
        $checks['persistence_after_reopen'] = $store->preferences(1001)['theme']==='dark' && $store->ticket(1001,$ticket)['status']==='closed';
    } catch (Throwable $e) {
        $checks['unexpected_error']=false;
    } finally {
        $store=null;
        if ($folder!==null) {
            foreach (['sample.sqlite','sample.sqlite-journal','sample.sqlite-wal','sample.sqlite-shm'] as $file) {
                if (is_file($folder.'/'.$file)) @unlink($folder.'/'.$file);
            }
            $checks['temporary_files_removed']=@rmdir($folder);
        } else {
            $checks['temporary_files_removed']=false;
        }
    }
    return $checks;
}

ini_set('display_errors','0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' ||
    (strtolower((string)($_SERVER['HTTPS'] ?? '')) !== 'on' && (string)($_SERVER['SERVER_PORT'] ?? '') !== '443')) {
    http_response_code(403);
    echo json_encode(['error'=>'HTTPS GET required']);
    exit;
}
$root=realpath(__DIR__);
$parent=realpath(dirname(__DIR__));
if ($parent===false || $root===false || $parent===$root || !extension_loaded('pdo_sqlite')) {
    http_response_code(503);
    echo json_encode(['error'=>'Private directory or SQLite unavailable']);
    exit;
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
$checks=airSelfTest($schema,$parent);
$passed=count(array_filter($checks));
if ($passed!==count($checks) || count($checks)!==13) http_response_code(503);
echo json_encode(['suite'=>'Air backend slice 1','checks'=>$checks,'passed'=>$passed,'total'=>count($checks),'all_passed'=>$passed===13 && count($checks)===13],JSON_PRETTY_PRINT);
