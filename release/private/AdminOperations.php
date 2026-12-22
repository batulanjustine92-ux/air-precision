<?php
declare(strict_types=1);

/**
 * Additive staff-only operations metadata. No customer financial/account
 * details, external services, payment operations, or provider requests.
 * Existing AirApp dispatch authenticates and rate-limits before calling this.
 */
trait AirAdminOperations {
    private function admOpsRecordSpec(string $kind): array {
        return match($kind) {
            'orders'=>['requests','request_id','adm_ops_order_assignments','service_name','request'],
            'tickets'=>['tickets','ticket_id','adm_ops_ticket_assignments','subject','ticket'],
            default=>throw new AirError('Invalid operations record type')
        };
    }

    /**
     * Require both an enabled staff role and a verified account; this mirrors
     * AirApp::user()'s enabled/verified requirements for actual sign-in.
     * Must be called inside the mutation transaction when used for assignment.
     */
    private function admOpsCheckAssignee(?int $id): void {
        if($id===null)return;
        if(!$this->row("SELECT id FROM users WHERE id=? AND active=1 AND verified_at IS NOT NULL AND role IN ('owner','operator')",[$id])) {
            throw new AirError('Choose an enabled, verified staff account',409);
        }
    }
    private function admOpsOptionalId(array $p,string $key): ?int {
        if(!array_key_exists($key,$p))throw new AirError('Missing '.$key);
        return $p[$key]===null?null:$this->num($p,$key,1,PHP_INT_MAX);
    }
    private function admOpsStaffList(): array {
        // Names/roles only; no email address, password hash, or session data.
        return $this->rows("SELECT id,name,role FROM users WHERE active=1 AND verified_at IS NOT NULL AND role IN ('owner','operator') ORDER BY name COLLATE NOCASE,id");
    }
    private function admOpsPaging(array $p): array {
        return [$this->num(['page'=>$p['page']??1],'page',1,100000000),
                $this->num(['page_size'=>$p['page_size']??20],'page_size',1,100)];
    }
    private function admOpsList(array $p,array $u): array {
        $kind=$this->select($p,'kind',['orders','tickets','tasks']);
        [$requestedPage,$count]=$this->admOpsPaging($p);
        if($kind==='tasks'){
            $from="adm_ops_tasks r LEFT JOIN users staff ON staff.id=r.assignee_id";
            $fields="r.id,r.title,r.details,r.state,r.due_date,r.version,r.created_at,r.updated_at,r.assignee_id";
            $assigned='r.assignee_id';
            $search='r.title';
            $states=['all','todo','in_progress','done','cancelled'];
            $sort="CASE WHEN r.state IN ('done','cancelled') THEN 1 ELSE 0 END,CASE WHEN r.due_date IS NULL THEN 1 ELSE 0 END,r.due_date ASC,r.id DESC";
        }else{
            [$table,$idCol,$assignTable,$nameCol]=$this->admOpsRecordSpec($kind);
            $from="$table r LEFT JOIN $assignTable m ON m.$idCol=r.id LEFT JOIN users staff ON staff.id=m.assignee_id";
            // Exclude customer addresses, payment references, order brief and
            // prices. Authorized details remain available in the existing view.
            $fields="r.id,r.$nameCol AS title,r.state,r.created_at,m.assignee_id,m.updated_at AS assigned_at";
            $assigned='m.assignee_id';
            $search="r.$nameCol";
            $states=$kind==='orders'?['all','submitted','in_progress','delivered','revision','complete','cancelled']:['all','open','closed'];
            $sort='r.id DESC';
        }
        $state=$this->select(['state'=>$p['state']??'all'],'state',$states);
        $query=$this->value(['query'=>$p['query']??''],'query',0,100);
        $filter=$p['assignee']??'all';
        if(!in_array($filter,['all','unassigned','mine'],true)&&(!is_int($filter)||$filter<1))throw new AirError('Invalid assignee filter');
        $where=[];$args=[];
        if($state!=='all'){$where[]='r.state=?';$args[]=$state;}
        if($query!==''){
            $idSearch=ltrim($query,'#');
            if(ctype_digit($idSearch)&&strlen($idSearch)<=15){
                $where[]='r.id=?';$args[]=(int)$idSearch;
            }else{
                // Search literally: percent and underscore cannot be wildcards.
                $where[]="$search LIKE ? ESCAPE '!'";
                $args[]='%'.strtr($query,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            }
        }
        if($filter==='unassigned')$where[]="$assigned IS NULL";
        elseif($filter==='mine'){$where[]="$assigned=?";$args[]=(int)$u['id'];}
        elseif(is_int($filter)){$where[]="$assigned=?";$args[]=$filter;}
        $clause=$where?' WHERE '.implode(' AND ',$where):'';
        $total=(int)($this->row("SELECT COUNT(*) AS total FROM $from$clause",$args)['total']??0);
        $pages=max(1,(int)ceil($total/$count));$page=min($requestedPage,$pages);$offset=($page-1)*$count;
        $rows=$this->rows("SELECT $fields,staff.name AS assignee_name,
            CASE WHEN staff.id IS NULL THEN NULL WHEN staff.active=1 AND staff.verified_at IS NOT NULL AND staff.role IN ('owner','operator') THEN 1 ELSE 0 END AS assignee_enabled
            FROM $from$clause ORDER BY $sort LIMIT $count OFFSET $offset",$args);
        return ['rows'=>$rows,'page'=>$page,'page_size'=>$count,'pages'=>$pages,'total'=>$total,'staff'=>$this->admOpsStaffList()];
    }

    private function admOpsAssignment(array $p,array $u): array {
        $kind=$this->select($p,'kind',['orders','tickets']);
        [$table,$idCol,$assignTable,, $entity]=$this->admOpsRecordSpec($kind);
        $id=$this->num($p,'id',1,PHP_INT_MAX);
        $assignee=$this->admOpsOptionalId($p,'assignee_id');
        $expected=$this->admOpsOptionalId($p,'expected_assignee_id');
        return $this->txn(function()use($table,$idCol,$assignTable,$entity,$id,$assignee,$expected,$u){
            $record=$this->owned($table,$id,$u,true);
            if($assignee!==null&&in_array($record['state'],['complete','cancelled','closed'],true))throw new AirError('Closed work cannot be assigned',409);
            $this->admOpsCheckAssignee($assignee);
            $current=$this->row("SELECT assignee_id FROM $assignTable WHERE $idCol=?",[$id]);
            $currentId=isset($current['assignee_id'])?(int)$current['assignee_id']:null;
            if($expected!==$currentId)throw new AirError('Assignment changed. Refresh and try again.',409);
            if($assignee===$currentId)return ['ok'=>true,'changed'=>false];
            $this->write("INSERT INTO $assignTable($idCol,assignee_id,updated_by) VALUES(?,?,?) ON CONFLICT($idCol) DO UPDATE SET assignee_id=excluded.assignee_id,updated_by=excluded.updated_by,updated_at=CURRENT_TIMESTAMP",[$id,$assignee,(int)$u['id']]);
            $this->log((int)$u['id'],$assignee===null?'ops:unassign':'ops:assign',$entity,$id);
            return ['ok'=>true,'changed'=>true];
        });
    }

    private function admOpsNotes(array $p,array $u): array {
        $kind=$this->select($p,'kind',['orders','tickets']);
        [$table,$idCol]=$this->admOpsRecordSpec($kind);
        $id=$this->num($p,'id',1,PHP_INT_MAX);
        $this->owned($table,$id,$u,true);
        [$requestedPage,$count]=$this->admOpsPaging($p);
        $total=(int)($this->row("SELECT COUNT(*) AS total FROM adm_ops_private_notes WHERE $idCol=?",[$id])['total']??0);
        $pages=max(1,(int)ceil($total/$count));$page=min($requestedPage,$pages);$offset=($page-1)*$count;
        return ['notes'=>$this->rows("SELECT n.id,n.body,n.created_at,u.name AS author_name FROM adm_ops_private_notes n JOIN users u ON n.author_id=u.id WHERE n.$idCol=? ORDER BY n.id DESC LIMIT $count OFFSET $offset",[$id]),'page'=>$page,'pages'=>$pages,'total'=>$total];
    }
    private function admOpsAddNote(array $p,array $u): array {
        $kind=$this->select($p,'kind',['orders','tickets']);
        [$table,$idCol,,, $entity]=$this->admOpsRecordSpec($kind);
        $id=$this->num($p,'id',1,PHP_INT_MAX);
        $body=$this->value($p,'body',1,2000);
        return $this->txn(function()use($table,$idCol,$entity,$id,$body,$u){
            $this->owned($table,$id,$u,true);
            $this->write("INSERT INTO adm_ops_private_notes($idCol,author_id,body) VALUES(?,?,?)",[$id,(int)$u['id'],$body]);
            $noteId=$this->id();
            // Never copy private text into customer events or audit text.
            $this->log((int)$u['id'],'ops:private-note',$entity,$id);
            return ['ok'=>true,'id'=>$noteId];
        });
    }

    private function admOpsBulk(array $p,array $u): array {
        $kind=$this->select($p,'kind',['orders','tickets']);
        if(($p['confirmed']??null)!==true)throw new AirError('Review and confirm the selected records');
        $ids=$p['ids']??null;
        if(!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>25)throw new AirError('Select one to 25 records');
        foreach($ids as $id)$this->num(['id'=>$id],'id',1,PHP_INT_MAX);
        if(count(array_unique($ids,SORT_REGULAR))!==count($ids))throw new AirError('Duplicate selected record');
        // Intentionally offer only the two original safe, non-financial state
        // transitions. Cancellation releases funds and delivery entails actual
        // completed work: neither is available as a bulk operation.
        $operation=$kind==='orders'?'start':'close';
        $this->select($p,'operation',[$operation]);
        $body=$kind==='orders'?$this->value($p,'body',1,2000):'';
        [$table]=$this->admOpsRecordSpec($kind);
        return $this->txn(function()use($kind,$table,$ids,$body,$u){
            $uid=(int)$u['id'];
            foreach($ids as $id){
                $record=$this->owned($table,$id,$u,true);
                if($record['state']!==($kind==='orders'?'submitted':'open'))throw new AirError('A selected record is no longer eligible. No changes were saved.',409);
            }
            foreach($ids as $id){
                if($kind==='orders'){
                    // Same transactional invariant and audit/event trail as
                    // request_state's staff submitted -> in_progress branch.
                    if($this->write("UPDATE requests SET state='in_progress' WHERE id=? AND state='submitted'",[$id])!==1)throw new AirError('Order changed. Retry selection.',409);
                    $this->write("INSERT INTO request_events(request_id,actor_id,kind,body) VALUES(?,?,'in_progress',?)",[$id,$uid,$body]);
                    $this->log($uid,'state:in_progress','request',$id);
                }else{
                    // Same precondition and audit trail as ticket_update close.
                    if($this->write("UPDATE tickets SET state='closed' WHERE id=? AND state='open'",[$id])!==1)throw new AirError('Ticket changed. Retry selection.',409);
                    $this->log($uid,'ticket:close','ticket',$id);
                }
            }
            return ['ok'=>true,'count'=>count($ids)];
        });
    }
    private function admOpsDueDate(array $p): ?string {
        $v=$p['due_date']??null;
        if($v===null||$v==='')return null;
        if(!is_string($v)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$v)||!checkdate((int)substr($v,5,2),(int)substr($v,8,2),(int)substr($v,0,4)))throw new AirError('Use a valid due date');
        return $v;
    }
    private function admOpsTaskValues(array $p): array {
        return [$this->value($p,'title',1,100),$this->value(['details'=>$p['details']??''],'details',0,2000),
            $this->select($p,'state',['todo','in_progress','done','cancelled']),$this->admOpsDueDate($p),$this->admOpsOptionalId($p,'assignee_id')];
    }
    private function admOpsCreateTask(array $p,array $u): array {
        [$title,$details,$state,$due,$assignee]=$this->admOpsTaskValues($p);
        if($state!=='todo'&&$state!=='in_progress')throw new AirError('New tasks must be open');
        return $this->txn(function()use($title,$details,$state,$due,$assignee,$u){
            $this->admOpsCheckAssignee($assignee);
            $uid=(int)$u['id'];
            $this->write('INSERT INTO adm_ops_tasks(title,details,state,due_date,assignee_id,created_by,updated_by) VALUES(?,?,?,?,?,?,?)',[$title,$details,$state,$due,$assignee,$uid,$uid]);
            $id=$this->id();$this->log($uid,'ops:task-create','internal-task',$id);
            return ['ok'=>true,'id'=>$id];
        });
    }
    private function admOpsUpdateTask(array $p,array $u): array {
        $id=$this->num($p,'id',1,PHP_INT_MAX);$version=$this->num($p,'version',1,PHP_INT_MAX);
        [$title,$details,$state,$due,$assignee]=$this->admOpsTaskValues($p);
        return $this->txn(function()use($id,$version,$title,$details,$state,$due,$assignee,$u){
            $record=$this->row('SELECT * FROM adm_ops_tasks WHERE id=?',[$id]);
            if(!$record)throw new AirError('Task not found',404);
            if((int)$record['version']!==$version)throw new AirError('Task changed. Refresh and try again.',409);
            $oldAssignee=isset($record['assignee_id'])?(int)$record['assignee_id']:null;
            if($assignee!==$oldAssignee)$this->admOpsCheckAssignee($assignee);
            $uid=(int)$u['id'];
            if($this->write('UPDATE adm_ops_tasks SET title=?,details=?,state=?,due_date=?,assignee_id=?,updated_by=?,updated_at=CURRENT_TIMESTAMP,version=version+1 WHERE id=? AND version=?',[$title,$details,$state,$due,$assignee,$uid,$id,$version])!==1)throw new AirError('Task changed. Refresh and try again.',409);
            $this->log($uid,'ops:task-update','internal-task',$id);
            return ['ok'=>true,'version'=>$version+1];
        });
    }
    public function adminOperations(string $action,array $p,array $u):array {
        $this->staff($u);
        return match($action){
            'adm_operations_list'=>$this->admOpsList($p,$u),
            'adm_operations_assign'=>$this->admOpsAssignment($p,$u),
            'adm_operations_notes'=>$this->admOpsNotes($p,$u),
            'adm_operations_note_add'=>$this->admOpsAddNote($p,$u),
            'adm_operations_bulk'=>$this->admOpsBulk($p,$u),
            'adm_operations_task_create'=>$this->admOpsCreateTask($p,$u),
            'adm_operations_task_update'=>$this->admOpsUpdateTask($p,$u),
            default=>throw new AirError('Unknown operations action',404)
        };
    }
}
