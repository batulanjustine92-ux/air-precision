<?php
declare(strict_types=1);

/**
 * Read-only owner staging checks. Reports counts and evidence, never claims
 * that a provider, service, price, merchant or production release is approved.
 * No external transport, mapping write, customer order, or payment action.
 */
final class AirLaunchReadiness {
    public static function check(PDO $db,array $config):array{
        if(($config['mode']??null)!=='sandbox'||($config['origin']??null)!=='https://air-staging.suavetaps.xyz')
            throw new AirError('Readiness rehearsal is protected staging only',403);
        $prior=(int)$db->query('PRAGMA query_only')->fetchColumn();
        $started=false;
        try{
            $db->exec('PRAGMA query_only=ON');
            $db->exec('BEGIN');$started=true;
            $count=static function(string $sql)use($db):int{return (int)$db->query($sql)->fetchColumn();};
            $schema=$count('PRAGMA user_version');
            $integrity=$db->query('PRAGMA quick_check(1)')->fetchColumn()==='ok';
            $fk=$db->query('PRAGMA foreign_key_check')->fetch()===false;
            $owners=$count("SELECT COUNT(*) FROM users WHERE role='owner' AND active=1 AND verified_at IS NOT NULL");
            $services=$count("SELECT COUNT(*) FROM services");
            $enabled=$count("SELECT COUNT(*) FROM services WHERE enabled=1");
            $malformed=$count("SELECT COUNT(*) FROM services WHERE length(trim(name))=0 OR length(trim(description))=0 OR price<100 OR version<1 OR category NOT IN ('Content','Design','Strategy')");
            $maps=$count("SELECT COUNT(*) FROM provider_service_map");
            $dispatch=$count("SELECT COUNT(*) FROM provider_dispatch_jobs");
            $refills=$count("SELECT COUNT(*) FROM provider_refills");
            $adapterEnabled=(new SmmWorldAdapter($config))->enabled();
            $deposits=$count("SELECT COUNT(*) FROM deposits");
            $approved=$count("SELECT COUNT(*) FROM deposits WHERE state='approved'");
            $pending=$count("SELECT COUNT(*) FROM deposits WHERE state='pending'");
            $depositMismatch=$count("SELECT COUNT(*) FROM deposits d LEFT JOIN ledger l ON l.reference='deposit:'||d.id
                WHERE (d.state='approved' AND (l.id IS NULL OR l.kind!='sandbox_credit' OR l.user_id!=d.user_id OR l.amount!=d.amount OR d.reviewed_by IS NULL))
                   OR (d.state!='approved' AND l.id IS NOT NULL)");
            $reservationMismatch=$count("SELECT COUNT(*) FROM requests r LEFT JOIN ledger l ON l.reference='request:'||r.id
                WHERE l.id IS NULL OR l.kind!='reservation' OR l.user_id!=r.user_id OR l.amount!=-r.total");
            $releaseMismatch=$count("SELECT COUNT(*) FROM requests r LEFT JOIN ledger l ON l.reference='release:'||r.id
                WHERE (r.state='cancelled' AND (l.id IS NULL OR l.kind!='release' OR l.user_id!=r.user_id OR l.amount!=r.total))
                   OR (r.state!='cancelled' AND l.id IS NOT NULL)");
            $orphans=$count("SELECT COUNT(*) FROM ledger l LEFT JOIN deposits d ON l.reference='deposit:'||d.id
                LEFT JOIN requests q ON l.reference='request:'||q.id LEFT JOIN requests r ON l.reference='release:'||r.id
                WHERE (substr(l.reference,1,8)='deposit:' AND d.id IS NULL)
                OR (substr(l.reference,1,8)='request:' AND q.id IS NULL)
                OR (substr(l.reference,1,8)='release:' AND r.id IS NULL)
                OR (l.kind='reservation' AND q.id IS NULL)
                OR (l.kind='release' AND r.id IS NULL)");
            $negative=$count("SELECT COUNT(*) FROM (SELECT user_id FROM ledger GROUP BY user_id HAVING SUM(amount)<0)");
            $unexpectedMoney=$count("SELECT COUNT(*) FROM ledger WHERE kind IN ('manual_credit','refund')");
            $requests=$count("SELECT COUNT(*) FROM requests");
            $cancelled=$count("SELECT COUNT(*) FROM requests WHERE state='cancelled'");
            $completed=$count("SELECT COUNT(*) FROM requests WHERE state='complete'");
            $settings=$db->query("SELECT public_catalog,new_requests_open,max_items FROM workspace_settings WHERE id=1")->fetch(PDO::FETCH_ASSOC);
            $gate=[
                ['id'=>'schema','label'=>'Staging schema & integrity','state'=>$schema===8&&$integrity&&$fk?'pass':'review','finding'=>'Schema '.$schema.'; quick check '.($integrity?'passed':'requires review').'; foreign keys '.($fk?'consistent':'require review')],
                ['id'=>'owner','label'=>'Owner access','state'=>$owners===1?'pass':'review','finding'=>$owners.' active verified owner account(s)'],
                ['id'=>'catalog','label'=>'Local sample catalog structure','state'=>$enabled>0&&$malformed===0?'pass':'review','finding'=>$enabled.' enabled local listing(s); '.$malformed.' structurally incomplete'],
                ['id'=>'provider','label'=>'External provider dispatch locked','state'=>!$adapterEnabled&&$maps===0&&$dispatch===0&&$refills===0?'pass':'review','finding'=>$maps.' map(s), '.$dispatch.' dispatch job(s), '.$refills.' refill record(s); no transport run'],
                ['id'=>'payment','label'=>'No live payment configuration','state'=>!(bool)($config['manual_payment_enabled']??false)?'pass':'review','finding'=>($config['manual_payment_enabled']??false)?'Manual-payment configuration needs review':'Real manual payment disabled; protected sample credits only'],
                ['id'=>'deposit','label'=>'Sample deposit reconciliation','state'=>$depositMismatch===0?'pass':'review','finding'=>$depositMismatch.' mismatches across '.$deposits.' deposit record(s)'],
                ['id'=>'order','label'=>'Sample reservations & cancellation release','state'=>$reservationMismatch===0&&$releaseMismatch===0?'pass':'review','finding'=>$reservationMismatch.' reservation mismatch(es); '.$releaseMismatch.' release mismatch(es)'],
                ['id'=>'ledger','label'=>'Sample ledger exception check','state'=>$orphans===0&&$negative===0&&$unexpectedMoney===0?'pass':'review','finding'=>$orphans.' orphan reference(s); '.$negative.' negative balance(s); '.$unexpectedMoney.' manual-credit/refund entries requiring review'],
            ];
            $manual=[
              ['id'=>'scope','label'=>'Genuine service scope and permission','detail'=>'Independently verify legitimate original deliverables, rights, provider/platform terms, support and fulfillment. No third-party mapping is approved by this checklist.'],
              ['id'=>'pricing','label'=>'Commercial pricing and rate basis','detail'=>'Verify contracted quantity/billing rules, currency conversion, fees, margin and customer quotation; do not use unverified rate bases.'],
              ['id'=>'merchant','label'=>'Merchant payments and refunds','detail'=>'Verify the business merchant account, actual settlement, payment references, dispute/refund rules and reconciliation. No real money test is performed here.'],
              ['id'=>'legal','label'=>'Terms, privacy and support','detail'=>'Review actual business identity, customer terms, privacy, cancellation/refund rules and support process before inviting customers.'],
              ['id'=>'recovery','label'=>'Security and recovery','detail'=>'Verify private file permissions, authentication/authorization, recovery backup/restore, monitoring and rollback on the actual launch environment.'],
              ['id'=>'release','label'=>'Separate production release decision','detail'=>'Owner reviews evidence and authorizes a specific release only after all launch gates are independently satisfied. This card cannot unlock a production deployment.'],
            ];
            return ['checked_at_utc'=>gmdate('c'),'staging_only'=>true,'production_ready'=>false,'live_dispatch_enabled'=>false,'customer_import_enabled'=>false,
               'passed'=>count(array_filter($gate,static fn($x)=>$x['state']==='pass')),'total'=>count($gate),'checks'=>$gate,
               'sample_counts'=>['local_services'=>$services,'enabled_local_services'=>$enabled,'sample_orders'=>$requests,'sample_completed'=>$completed,
               'sample_cancelled'=>$cancelled,'sample_deposits'=>$deposits,'sample_approved_deposits'=>$approved,'sample_pending_deposits'=>$pending,
               'sample_catalog_visible'=>isset($settings['public_catalog'])&&(int)$settings['public_catalog']===1,
               'sample_orders_open'=>isset($settings['new_requests_open'])&&(int)$settings['new_requests_open']===1],
               'manual_gates'=>array_map(static fn($g)=>$g+['state'=>'not_verified'],$manual)];
        }catch(Throwable $e){throw new AirError('Readiness check unavailable; no change made',503);}
        finally{if($started)$db->exec('ROLLBACK');$db->exec('PRAGMA query_only='.($prior?'ON':'OFF'));}
    }
    /** Fixed original creative-work cases; no actual provider IDs, rates or mappings. */
    public static function samplePlans():array{
        return ['mode'=>'fictional_manual_delivery_plan','plans'=>[
            ['code'=>'sample-caption','category'=>'Content','offer'=>'Original caption writing','scope'=>'One original caption drafted for owner-approved brief','delivery'=>'Human-reviewed text; customer accepts or requests revision','unit_label'=>'Original caption','sample_php_cents'=>15000],
            ['code'=>'sample-review','category'=>'Strategy','offer'=>'Creative draft review','scope'=>'One human review of a supplied creative draft','delivery'=>'Original written feedback; scoped ticket for clarification','unit_label'=>'Original review','sample_php_cents'=>25000],
            ['code'=>'sample-design','category'=>'Design','offer'=>'Original graphic concept','scope'=>'One original visual concept and creative direction','delivery'=>'Reviewed original design concept; no external order or automated publishing','unit_label'=>'Original concept','sample_php_cents'=>35000]
        ],'customer_import_enabled'=>false,'provider_mapping_enabled'=>false,'live_dispatch_enabled'=>false];
    }
}
