<?php
declare(strict_types=1);

/** Owner-only reporting, safe exports, display metadata and sandbox adjustments. */
trait AirAdminFinance {
    private function financeMethodLabels():array {
        return ['manual_reference'=>'Manual payment reference','bank_transfer'=>'Bank transfer reference','mobile_wallet'=>'Mobile wallet reference'];
    }
    private function financeMethods():array {
        $labels=$this->financeMethodLabels();
        $stored=$this->row("SELECT name FROM sqlite_master WHERE type='table' AND name='admin_finance_methods'")
            ?array_column($this->rows('SELECT method,visible FROM admin_finance_methods'),'visible','method'):['manual_reference'=>1];
        $out=[];foreach($labels as $code=>$label)$out[]=['method'=>$code,'label'=>$label,'visible'=>(int)($stored[$code]??0)===1?1:0];
        return $out;
    }
    /** Public display metadata only; payment availability remains controlled by existing private config. */
    public function adminFinanceDisplay():array {
        if(($this->config['mode']??'')!=='sandbox'&&!($this->config['manual_payment_enabled']??false))return [];
        return array_values(array_map(fn($r)=>['method'=>$r['method'],'label'=>$r['label']],array_filter($this->financeMethods(),fn($r)=>$r['visible']===1)));
    }
    private function financeOptionalDate(array $p,string $k):string {
        $v=$p[$k]??'';if($v==='')return '';
        if(!is_string($v)||!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$v,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||(int)$m[1]<1970||(int)$m[1]>2100)throw new AirError('Invalid '.$k.' date');
        return $v;
    }
    private function financeOptionalText(array $p,string $k,int $max=100):string {
        if(($p[$k]??'')==='')return '';
        $v=$this->value($p,$k,1,$max);
        if(preg_match('/[\x00-\x1f\x7f]/',$v))throw new AirError('Invalid '.$k);
        return $v;
    }
    private function financeFilters(array $p):array {
        $f=[
            'account'=>$this->num($p+['account'=>0],'account',0,PHP_INT_MAX),
            'actor'=>$this->num($p+['actor'=>0],'actor',0,PHP_INT_MAX),
            'from'=>$this->financeOptionalDate($p,'from'),'to'=>$this->financeOptionalDate($p,'to'),
            'kind'=>$this->select($p+['kind'=>''],'kind',['','sandbox_credit','manual_credit','reservation','release','refund']),
            'state'=>$this->select($p+['state'=>''],'state',['','pending','approved','rejected']),
            'reference'=>$this->financeOptionalText($p,'reference',80),
            'audit_action'=>$this->financeOptionalText($p,'audit_action',80),
            'page'=>$this->num($p+['page'=>1],'page',1,100000),'page_size'=>$this->num($p+['page_size'=>20],'page_size',20,100)
        ];
        if(!in_array($f['page_size'],[20,50,100],true))throw new AirError('Choose 20, 50 or 100 records per page');
        if($f['from']!==''&&$f['to']!==''&&$f['from']>$f['to'])throw new AirError('From date must not follow To date');
        return $f;
    }
    /** Scope by UTC date of record; no interpolated user strings or column choices. */
    private function financeScope(string $alias,array $f,string $accountColumn='user_id'):array {
        $where=[];$args=[];
        if($accountColumn==='actor_id'){if($f['actor']){$where[]="$alias.actor_id=?";$args[]=$f['actor'];}}
        elseif($f['account']){$where[]="$alias.user_id=?";$args[]=$f['account'];}
        if($f['from']!==''){$where[]="$alias.created_at>=?";$args[]=$f['from'].' 00:00:00';}
        if($f['to']!==''){$where[]="$alias.created_at<date(?,'+1 day')";$args[]=$f['to'];}
        return [$where,$args];
    }
    private function financeDataset(string $section,array $f):array {
        if($section==='ledger'){
            [$w,$a]=$this->financeScope('l',$f);
            if($f['kind']!==''){$w[]='l.kind=?';$a[]=$f['kind'];}
            if($f['reference']!==''){$w[]='instr(lower(l.reference),lower(?))>0';$a[]=$f['reference'];}
            $base='ledger l LEFT JOIN admin_finance_adjustments d ON d.ledger_id=l.id';
            $cols="l.id,l.user_id,l.kind,l.amount,l.reference,l.created_at,CASE WHEN d.id IS NULL THEN 'posted' ELSE 'demo_adjustment' END AS entry_class";
            $order='l.id DESC';
        }elseif($section==='payments'){
            [$w,$a]=$this->financeScope('d',$f);
            if($f['state']!==''){$w[]='d.state=?';$a[]=$f['state'];}
            if($f['reference']!==''){$w[]='(instr(lower(d.payment_ref),lower(?))>0 OR instr(lower(\'deposit:\'||d.id),lower(?))>0)';$a[]=$f['reference'];$a[]=$f['reference'];}
            $base="deposits d LEFT JOIN ledger l ON l.reference='deposit:'||d.id";
            $cols="d.id,d.user_id,d.amount,d.state,d.created_at,d.reviewed_by,l.id AS ledger_id,l.amount AS ledger_amount,l.kind AS ledger_kind,
                CASE WHEN d.state='approved' AND l.id IS NULL THEN 'missing_credit'
                     WHEN d.state='approved' AND (l.user_id<>d.user_id OR l.amount<>d.amount OR l.kind NOT IN ('sandbox_credit','manual_credit')) THEN 'mismatch'
                     WHEN d.state<>'approved' AND l.id IS NOT NULL THEN 'unexpected_credit'
                     WHEN d.state='approved' THEN 'matched' ELSE 'not_due' END AS reconciliation";
            $order='d.id DESC';
        }elseif($section==='orphans'){
            [$w,$a]=$this->financeScope('l',$f);
            $w[]="l.kind IN ('sandbox_credit','manual_credit')";$w[]="substr(l.reference,1,8)='deposit:'";$w[]='d.id IS NULL';
            if($f['kind']!==''){$w[]='l.kind=?';$a[]=$f['kind'];}
            if($f['reference']!==''){$w[]='instr(lower(l.reference),lower(?))>0';$a[]=$f['reference'];}
            $base="ledger l LEFT JOIN deposits d ON l.reference='deposit:'||d.id";
            $cols='l.id,l.user_id,l.kind,l.amount,l.reference,l.created_at';$order='l.id DESC';
        }elseif($section==='audit'){
            [$w,$a]=$this->financeScope('a',$f,'actor_id');
            if($f['audit_action']!==''){$w[]='instr(lower(a.action),lower(?))>0';$a[]=$f['audit_action'];}
            $base='audit a';$cols='a.id,a.actor_id,a.action,a.entity,a.entity_id,a.created_at';$order='a.id DESC';
        }elseif($section==='adjustments'){
            [$w,$a]=$this->financeScope('d',$f);
            $base='admin_finance_adjustments d';$cols='d.id,d.actor_id,d.user_id,d.amount,d.reason,d.ledger_id,d.created_at';$order='d.id DESC';
        }else throw new AirError('Invalid report section');
        return ['base'=>$base,'cols'=>$cols,'order'=>$order,'where'=>$w?' WHERE '.implode(' AND ',$w):'','args'=>$a];
    }
    private function financeRead(string $section,array $f,int $limit=100,int $offset=0):array {
        $d=$this->financeDataset($section,$f);$from=' FROM '.$d['base'].$d['where'];
        $total=(int)($this->row('SELECT COUNT(*) AS total'.$from,$d['args'])['total']??0);
        $rows=$this->rows('SELECT '.$d['cols'].$from.' ORDER BY '.$d['order'].' LIMIT '.(int)$limit.' OFFSET '.(int)$offset,$d['args']);
        return ['total'=>$total,'rows'=>$rows];
    }
    private function financeReconciliation(array $f):array {
        $d=$this->financeDataset('payments',$f);
        $from=' FROM '.$d['base'].$d['where'];
        $rows=$this->rows('SELECT reconciliation,COUNT(*) AS count,COALESCE(SUM(amount),0) AS amount FROM (SELECT '.$d['cols'].$from.') GROUP BY reconciliation ORDER BY reconciliation',$d['args']);
        $o=$this->financeDataset('orphans',$f);
        $orphans=$this->row('SELECT COUNT(*) AS count,COALESCE(SUM(l.amount),0) AS total FROM '.$o['base'].$o['where'],$o['args']);
        return ['states'=>$rows,'orphans'=>$orphans];
    }
    /** Rollforward scope deliberately uses account/date, excluding type/reference filter. */
    private function financeRollforward(array $f):array {
        $period=$f;[$w,$a]=$this->financeScope('l',$period);
        $d=$this->row("SELECT COALESCE(SUM(CASE WHEN l.amount>0 THEN l.amount ELSE 0 END),0) AS credits,COALESCE(SUM(CASE WHEN l.amount<0 THEN -l.amount ELSE 0 END),0) AS debits,COALESCE(SUM(l.amount),0) AS net FROM ledger l".($w?' WHERE '.implode(' AND ',$w):''),$a);
        $opening=0;if($f['from']!==''){
            $w=['l.created_at<?'];$a=[$f['from'].' 00:00:00'];
            if($f['account']){$w[]='l.user_id=?';$a[]=$f['account'];}
            $opening=(int)($this->row('SELECT COALESCE(SUM(l.amount),0) AS total FROM ledger l WHERE '.implode(' AND ',$w),$a)['total']??0);
        }
        return ['opening'=>$opening,'credits'=>(int)$d['credits'],'debits'=>(int)$d['debits'],'net'=>(int)$d['net'],'closing'=>$opening+(int)$d['net']];
    }
    private function financeSnapshot(callable $fn):array {
        // One SQLite snapshot for counts, rows and totals, even when another session writes.
        $this->db->beginTransaction();
        try{$out=$fn();$this->db->commit();return $out;}catch(Throwable $e){$this->db->rollBack();throw $e;}
    }
    private function financeQuery(array $p):array {
        $f=$this->financeFilters($p);$section=$this->select($p+['section'=>'ledger'],'section',['ledger','payments','orphans','audit','adjustments']);
        $size=$f['page_size'];$window=$this->financeRead($section,$f,$size,($f['page']-1)*$size);$pages=max(1,(int)ceil($window['total']/$size));if($f['page']>$pages){$f['page']=$pages;$window=$this->financeRead($section,$f,$size,($pages-1)*$size);}
        return ['mode'=>$this->config['mode']??'disabled','payment_enabled'=>($this->config['mode']??'')==='sandbox'||($this->config['manual_payment_enabled']??false),
            'methods'=>$this->financeMethods(),'scope'=>$f,'section'=>$section,'page_size'=>$size,'total'=>$window['total'],'rows'=>$window['rows'],
            'rollforward'=>$this->financeRollforward($f),'reconciliation'=>$this->financeReconciliation($f)];
    }
    private function financeCsvValue(mixed $v):string {
        if($v===null)return '';
        // Native numeric cells may contain a leading minus without becoming formula strings.
        if(is_int($v)||is_float($v))return (string)$v;
        $s=(string)$v;return preg_match('/^[\p{Z}\s\x{FEFF}]*[=+\-@]|^[\t\r\n]/u',$s)?"'".$s:$s;
    }
    private function financeExport(array $p):array {
        $f=$this->financeFilters($p);$section=$this->select($p+['section'=>'ledger'],'section',['ledger','payments','orphans','audit','adjustments']);
        $window=$this->financeRead($section,$f,1001,0);
        if($window['total']>1000||count($window['rows'])>1000)throw new AirError('Export exceeds 1,000 records; narrow account or date filters',413);
        $headers=[
            'ledger'=>['id','user_id','kind','amount','reference','created_at','entry_class'],
            'payments'=>['id','user_id','amount','state','created_at','reviewed_by','ledger_id','ledger_amount','ledger_kind','reconciliation'],
            'orphans'=>['id','user_id','kind','amount','reference','created_at'],
            'audit'=>['id','actor_id','action','entity','entity_id','created_at'],
            'adjustments'=>['id','actor_id','user_id','amount','reason','ledger_id','created_at']
        ][$section];
        $file=fopen('php://temp','w+');if(!$file)throw new AirError('Report unavailable',503);
        $csvHeaders=array_map(fn($h)=>in_array($h,['amount','ledger_amount'],true)?$h.'_php_cents':$h,$headers);
        fputcsv($file,$csvHeaders,',','"','');
        foreach($window['rows'] as $r)fputcsv($file,array_map(fn($h)=>$this->financeCsvValue($r[$h]??null),$headers),',','"','');
        rewind($file);$csv=stream_get_contents($file);fclose($file);
        return ['csv'=>$csv,'count'=>count($window['rows']),'section'=>$section];
    }
    private function financeSaveMethods(array $p,array $u):array {
        $labels=$this->financeMethodLabels();$values=[];
        foreach($labels as $code=>$label)$values[$code]=$this->num($p,$code,0,1);
        // Only fixed boolean display controls are accepted; never collect credentials.
        if(array_diff(array_keys($p),array_merge(array_keys($labels),['action'])))throw new AirError('Only display flags are supported');
        return $this->txn(function()use($u,$values){
            foreach($values as $code=>$visible)$this->write('INSERT INTO admin_finance_methods(method,visible) VALUES(?,?) ON CONFLICT(method) DO UPDATE SET visible=excluded.visible',[$code,$visible]);
            $this->log((int)$u['id'],'finance:display','workspace',1);return ['ok'=>true,'methods'=>$this->financeMethods()];
        });
    }
    private function financeAdjust(array $p,array $u):array {
        // This deliberately cannot create, debit, credit, refund or transfer funds in production.
        if(($this->config['mode']??'')!=='sandbox')throw new AirError('Demo adjustments are disabled outside protected sandbox',403);
        if(($p['approve']??null)!=='yes')throw new AirError('Explicit sandbox-only adjustment approval is required');
        $user=$this->num($p,'account',1,PHP_INT_MAX);
        $amount=$this->num($p,'amount',-100000,100000);if($amount===0)throw new AirError('Adjustment amount must be nonzero');
        $reason=$this->value($p,'reason',8,300);if(preg_match('/[\x00-\x1f\x7f]/',$reason))throw new AirError('Reason must be a short single-line explanation');
        $nonce=strtolower($this->value($p,'nonce',32,64));if(!ctype_xdigit($nonce))throw new AirError('Invalid adjustment nonce');
        return $this->txn(function()use($u,$user,$amount,$reason,$nonce){
            $actor=(int)$u['id'];$prior=$this->row('SELECT * FROM admin_finance_adjustments WHERE nonce=?',[$nonce]);
            if($prior){if((int)$prior['actor_id']!==$actor||(int)$prior['user_id']!==$user||(int)$prior['amount']!==$amount||$prior['reason']!==$reason)throw new AirError('Adjustment nonce already used for a different record',409);return ['ok'=>true,'id'=>(int)$prior['id'],'ledger_id'=>(int)$prior['ledger_id'],'replayed'=>true];}
            $target=$this->row("SELECT id,email FROM users WHERE id=? AND active=1 AND verified_at IS NOT NULL AND role='customer'",[$user]);
            if(!$target||!str_ends_with(strtolower($target['email']),'.test'))throw new AirError('Only active verified fictional customer accounts are eligible',403);
            if($this->balance($user)+$amount<0)throw new AirError('Demo balance cannot become negative',409);
            $reference='demo-adjustment:'.bin2hex(random_bytes(16));
            $this->write("INSERT INTO ledger(user_id,kind,amount,reference) VALUES(?,'sandbox_credit',?,?)",[$user,$amount,$reference]);$ledger=$this->id();
            $this->write('INSERT INTO admin_finance_adjustments(actor_id,user_id,amount,reason,nonce,ledger_id) VALUES(?,?,?,?,?,?)',[$actor,$user,$amount,$reason,$nonce,$ledger]);$id=$this->id();
            $this->log($actor,'finance:demo-adjust','finance_adjustment',$id);
            return ['ok'=>true,'id'=>$id,'ledger_id'=>$ledger,'replayed'=>false];
        });
    }
    public function adminFinance(string $action,array $p,array $u):array {
        $this->owner($u);
        return match($action){
            'adm_finance_query'=>$this->financeSnapshot(fn()=>$this->financeQuery($p)),
            'adm_finance_export'=>$this->financeSnapshot(fn()=>$this->financeExport($p)),
            'adm_finance_methods_save'=>$this->financeSaveMethods($p,$u),
            'adm_finance_demo_adjust'=>$this->financeAdjust($p,$u),
            default=>throw new AirError('Unknown finance action',404)
        };
    }
}
