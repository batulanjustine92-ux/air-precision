<?php
declare(strict_types=1);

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
