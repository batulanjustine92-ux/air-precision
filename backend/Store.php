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
