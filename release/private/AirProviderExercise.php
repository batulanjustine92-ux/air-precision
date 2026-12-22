<?php
declare(strict_types=1);

/**
 * Fictional creative-work exercise only, not a provider integration.
 * No credentials, URL inputs, outbound transport, customer/order records,
 * or real balance changes. Owner-only on explicit sandbox mode.
 */
trait AirProviderExercise
{
    public function providerExercise(string $action, array $p, array $u): array
    {
        if (($this->config['mode'] ?? null) !== 'sandbox' || ($u['role'] ?? null) !== 'owner') {
            throw new AirError('Sandbox owner access required.',403);
        }
        $fields=match($action){
            'exercise_catalog','exercise_sync','exercise_reconcile'=>[],
            'exercise_jobs','exercise_journal'=>['page','limit'],
            'exercise_submit'=>['service','revision','units','key'],
            'exercise_transition'=>['id','state'],
            'exercise_events'=>['id','page','limit'],
            default=>throw new AirError('Unknown exercise action.',404),
        };
        if(array_diff(array_keys($p),array_merge(['action'],$fields))) throw new AirError('Unexpected exercise input.');
        return match($action) {
            'exercise_catalog' => $this->exerciseCatalog(),
            'exercise_sync' => $this->exerciseSync(),
            'exercise_jobs' => $this->exerciseJobs($p),
            'exercise_submit' => $this->exerciseSubmit($p),
            'exercise_transition' => $this->exerciseTransition($p),
            'exercise_events' => $this->exerciseEvents($p),
            'exercise_journal' => $this->exerciseJournal($p),
            'exercise_reconcile' => $this->exerciseReconcile(),
            default => throw new AirError('Unknown exercise action.',404),
        };
    }

    private function exerciseBalance(): int
    {
        return (int)$this->row('SELECT COALESCE(SUM(amount),0) n FROM exercise_journal')['n'];
    }
    private function exerciseRevision(): int
    {
        return (int)$this->row('SELECT revision FROM exercise_snapshot WHERE singleton=1')['revision'];
    }
    private function exerciseCatalog(): array
    {
        return $this->txn(fn()=>[
            'revision'=>$this->exerciseRevision(),
            'services'=>$this->rows('SELECT service,title,rate FROM exercise_catalog WHERE revision=? ORDER BY service',[$this->exerciseRevision()]),
            'balance'=>$this->exerciseBalance(),
            'fictional'=>true,
        ]);
    }
    private function exerciseSync(): array
    {
        return $this->txn(function(){
            // Demonstrate a single deterministic fixture revision, not remote sync.
            $changed=$this->write('UPDATE exercise_snapshot SET revision=2 WHERE singleton=1 AND revision=1')===1;
            return ['revision'=>$this->exerciseRevision(),'changed'=>$changed,'fictional'=>true];
        });
    }
    private function exercisePage(array $p): array
    {
        $page=$this->num(array_replace(['page'=>1],$p),'page',1,10000);
        $limit=$this->num(array_replace(['limit'=>25],$p),'limit',1,50);
        return [$page,$limit,($page-1)*$limit];
    }
    private function exerciseJobs(array $p): array
    {
        [$page,$limit,$offset]=$this->exercisePage($p);
        return $this->txn(fn()=>[
            'page'=>$page,'limit'=>$limit,
            'total'=>(int)$this->row('SELECT COUNT(*) n FROM exercise_jobs')['n'],
            'jobs'=>$this->rows("SELECT id,service,revision,units,rate,charge,state,created_at,updated_at FROM exercise_jobs ORDER BY id DESC LIMIT $limit OFFSET $offset"),
            'fictional'=>true,
        ]);
    }
    private function exerciseSubmit(array $p): array
    {
        $service=$this->select($p,'service',['illustration','caption','review']);
        $revision=$this->num($p,'revision',1,2);
        $units=$this->num($p,'units',1,5);
        $key=$this->value($p,'key',16,64);
        if (!preg_match('/\A[A-Za-z0-9_-]{16,64}\z/D',$key)) throw new AirError('Invalid exercise key.');
        return $this->txn(function()use($service,$revision,$units,$key){
            $old=$this->row('SELECT * FROM exercise_jobs WHERE request_key=?',[$key]);
            if($old){
                if($old['service']!==$service||(int)$old['revision']!==$revision||(int)$old['units']!==$units) throw new AirError('Exercise key conflict.',409);
                return ['id'=>(int)$old['id'],'state'=>$old['state'],'charge'=>(int)$old['charge'],'balance'=>$this->exerciseBalance(),'changed'=>false,'fictional'=>true];
            }
            if($revision!==$this->exerciseRevision()) throw new AirError('Exercise rates changed. Reload fictional catalog.',409);
            $s=$this->row('SELECT rate FROM exercise_catalog WHERE revision=? AND service=?',[$revision,$service]);
            if(!$s)throw new AirError('Unknown fictional exercise.',404);
            $rate=(int)$s['rate'];$charge=$units*$rate;
            if($charge>$this->exerciseBalance()) throw new AirError('Insufficient sample exercise credits.',409);
            $this->write("INSERT INTO exercise_jobs(request_key,service,revision,units,rate,charge,state) VALUES(?,?,?,?,?,?,'queued')",[$key,$service,$revision,$units,$rate,$charge]);
            $id=$this->id();
            $this->write("INSERT INTO exercise_journal(job_id,kind,amount) VALUES(?,'charge',?)",[$id,-$charge]);
            $this->write("INSERT INTO exercise_events(job_id,state) VALUES(?,'queued')",[$id]);
            return ['id'=>$id,'state'=>'queued','charge'=>$charge,'balance'=>$this->exerciseBalance(),'changed'=>true,'fictional'=>true];
        });
    }
    private function exerciseTransition(array $p): array
    {
        $id=$this->num($p,'id',1,PHP_INT_MAX);
        $state=$this->select($p,'state',['queued','working','fulfilled','failed','canceled']);
        return $this->txn(function()use($id,$state){
            $r=$this->row('SELECT state,charge FROM exercise_jobs WHERE id=?',[$id]);
            if(!$r)throw new AirError('Unknown exercise job.',404);
            if($r['state']===$state)return ['id'=>$id,'state'=>$state,'changed'=>false,'balance'=>$this->exerciseBalance(),'fictional'=>true];
            $allowed=['queued'=>['working','canceled'],'working'=>['fulfilled','failed','canceled']];
            if(!in_array($state,$allowed[$r['state']]??[],true))throw new AirError('Exercise transition not allowed.',409);
            $this->write('UPDATE exercise_jobs SET state=?,updated_at=CURRENT_TIMESTAMP WHERE id=?',[$state,$id]);
            $this->write('INSERT INTO exercise_events(job_id,state) VALUES(?,?)',[$id,$state]);
            if(in_array($state,['failed','canceled'],true)){
                $this->write("INSERT INTO exercise_journal(job_id,kind,amount) VALUES(?,'refund',?)",[$id,(int)$r['charge']]);
            }
            return ['id'=>$id,'state'=>$state,'changed'=>true,'balance'=>$this->exerciseBalance(),'fictional'=>true];
        });
    }
    private function exerciseEvents(array $p): array
    {
        $id=$this->num($p,'id',1,PHP_INT_MAX);
        [$page,$limit,$offset]=$this->exercisePage($p);
        return $this->txn(function()use($id,$page,$limit,$offset){
            if(!$this->row('SELECT id FROM exercise_jobs WHERE id=?',[$id])) throw new AirError('Unknown exercise job.',404);
            return ['page'=>$page,'limit'=>$limit,
                'total'=>(int)$this->row('SELECT COUNT(*) n FROM exercise_events WHERE job_id=?',[$id])['n'],
                'events'=>$this->rows("SELECT id,job_id,state,created_at FROM exercise_events WHERE job_id=? ORDER BY id LIMIT $limit OFFSET $offset",[$id]),
                'fictional'=>true];
        });
    }
    private function exerciseJournal(array $p): array
    {
        [$page,$limit,$offset]=$this->exercisePage($p);
        return $this->txn(fn()=>[
            'page'=>$page,'limit'=>$limit,
            'total'=>(int)$this->row('SELECT COUNT(*) n FROM exercise_journal')['n'],
            'entries'=>$this->rows("SELECT id,job_id,kind,amount,created_at FROM exercise_journal ORDER BY id DESC LIMIT $limit OFFSET $offset"),
            'fictional'=>true,
        ]);
    }
    private function exerciseReconcile(): array
    {
        return $this->txn(function(){
            $j=$this->row("SELECT COALESCE(SUM(CASE WHEN kind='opening' THEN amount ELSE 0 END),0) opening,
                COALESCE(SUM(CASE WHEN kind='charge' THEN -amount ELSE 0 END),0) charged,
                COALESCE(SUM(CASE WHEN kind='refund' THEN amount ELSE 0 END),0) refunded,
                COALESCE(SUM(amount),0) balance FROM exercise_journal");
            $expected=$this->row("SELECT COALESCE(SUM(charge),0) charged,
                COALESCE(SUM(CASE WHEN state IN ('failed','canceled') THEN charge ELSE 0 END),0) refunded,
                COUNT(*) jobs FROM exercise_jobs");
            $mismatches=(int)$this->row("SELECT COUNT(*) n FROM exercise_jobs j
                LEFT JOIN exercise_journal c ON c.job_id=j.id AND c.kind='charge'
                LEFT JOIN exercise_journal r ON r.job_id=j.id AND r.kind='refund'
                WHERE c.id IS NULL OR c.amount<>-j.charge OR
                    (j.state IN ('failed','canceled') AND (r.id IS NULL OR r.amount<>j.charge)) OR
                    (j.state NOT IN ('failed','canceled') AND r.id IS NOT NULL)")['n'];
            $eventMismatch=(int)$this->row("SELECT COUNT(*) n FROM exercise_jobs j
                WHERE NOT EXISTS(SELECT 1 FROM exercise_events e WHERE e.job_id=j.id AND e.state='queued')
                OR COALESCE((SELECT e.state FROM exercise_events e WHERE e.job_id=j.id ORDER BY id DESC LIMIT 1),'')<>j.state")['n'];
            $j=array_map('intval',$j);$expected=array_map('intval',$expected);
            return $j+['expected_charged'=>$expected['charged'],'expected_refunded'=>$expected['refunded'],
                'jobs'=>$expected['jobs'],'journal_mismatches'=>$mismatches,'event_mismatches'=>$eventMismatch,
                'consistent'=>$j['opening']===10000 && $j['balance']>=0 && $j['charged']===$expected['charged'] &&
                    $j['refunded']===$expected['refunded'] && $mismatches===0 && $eventMismatch===0,
                'fictional'=>true];
        });
    }
}
