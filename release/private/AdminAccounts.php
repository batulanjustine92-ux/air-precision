<?php
declare(strict_types=1);
trait AirAdminAccounts {
 private const ACCT_PAGE_SIZE=20;
 private function acctTarget(int $id):array{$row=$this->row('SELECT id,name,email,role,active,verified_at,terms_accepted_at,theme,created_at,session_version AS revision FROM users WHERE id=?',[$id]);if(!$row)throw new AirError('Account not found',404);return $row;}
 private function acctMutable(int $id):array{$row=$this->acctTarget($id);if($row['role']==='owner')throw new AirError('Owner account is protected; manage your own account separately',403);return $row;}
 private function acctPage(int $total,int $requested,int $size=20):array{$pages=max(1,(int)ceil($total/$size));$page=min($pages,$requested);return ['page'=>$page,'pages'=>$pages,'total'=>$total,'size'=>$size,'offset'=>($page-1)*$size];}
 private function acctRequireConfirm(array $p):void{if(($p['confirmed']??false)!==true)throw new AirError('Explicit confirmation required');}
 public function adminAccounts(string $action,array $p,array $u):array{
  $this->owner($u);$actor=(int)$u['id'];$size=$this->num($p+['page_size'=>20],'page_size',20,100);if(!in_array($size,[20,50,100],true))throw new AirError('Choose 20, 50 or 100 records per page');
  if($action==='adm_accounts_list'){
   $q=$this->value($p+['q'=>''],'q',0,120);$role=$this->select($p+['role'=>'all'],'role',['all','customer','operator','owner']);$status=$this->select($p+['status'=>'all'],'status',['all','active','suspended','unverified']);$requested=$this->num($p+['page'=>1],'page',1,100000);$where=[];$args=[];
   if($q!==''){$where[]='(instr(lower(name),lower(?))>0 OR instr(lower(email),lower(?))>0 OR CAST(id AS TEXT)=?)';array_push($args,$q,$q,$q);}if($role!=='all'){$where[]='role=?';$args[]=$role;}if($status==='active')$where[]='active=1 AND verified_at IS NOT NULL';elseif($status==='suspended')$where[]='active=0';elseif($status==='unverified')$where[]='active=1 AND verified_at IS NULL';
   $predicate=$where?' WHERE '.implode(' AND ',$where):'';$total=(int)($this->row('SELECT COUNT(*) AS n FROM users'.$predicate,$args)['n']??0);$pg=$this->acctPage($total,$requested,$size);$rows=$this->rows('SELECT id,name,email,role,active,verified_at,created_at FROM users'.$predicate.' ORDER BY id DESC LIMIT '.$size.' OFFSET '.$pg['offset'],$args);unset($pg['offset']);return ['rows'=>$rows,'pagination'=>$pg];
  }
  $id=$this->num($p,'id',1,PHP_INT_MAX);
  if($action==='adm_accounts_detail'){
   $account=$this->acctTarget($id);$section=$this->select($p+['section'=>'orders'],'section',['orders','tickets','ledger','notes','audit']);$requested=$this->num($p+['page'=>1],'page',1,100000);
   $counts=['orders'=>(int)$this->row('SELECT COUNT(*) AS n FROM requests WHERE user_id=?',[$id])['n'],'tickets'=>(int)$this->row('SELECT COUNT(*) AS n FROM tickets WHERE user_id=?',[$id])['n'],'ledger'=>(int)$this->row('SELECT COUNT(*) AS n FROM ledger WHERE user_id=?',[$id])['n'],'notes'=>(int)$this->row('SELECT COUNT(*) AS n FROM admin_account_notes WHERE account_id=?',[$id])['n'],'audit'=>(int)$this->row("SELECT COUNT(*) AS n FROM audit WHERE entity='user' AND entity_id=?",[$id])['n']];
   $queries=['orders'=>'SELECT id,service_name,units,total,state,created_at FROM requests WHERE user_id=? ORDER BY id DESC','tickets'=>'SELECT id,request_id,subject,state,created_at FROM tickets WHERE user_id=? ORDER BY id DESC','ledger'=>'SELECT id,kind,amount,reference,created_at FROM ledger WHERE user_id=? ORDER BY id DESC','notes'=>'SELECT n.id,n.body,n.created_at,n.author_id,u.name AS author FROM admin_account_notes n JOIN users u ON u.id=n.author_id WHERE n.account_id=? ORDER BY n.id DESC','audit'=>"SELECT id,actor_id,action,created_at FROM audit WHERE entity='user' AND entity_id=? ORDER BY id DESC"];
   $pg=$this->acctPage($counts[$section],$requested,$size);$rows=$this->rows($queries[$section].' LIMIT '.$size.' OFFSET '.$pg['offset'],[$id]);unset($pg['offset']);return ['account'=>$account,'counts'=>$counts,'balance'=>$this->balance($id),'section'=>$section,'rows'=>$rows,'pagination'=>$pg];
  }
  if(!in_array($action,['adm_accounts_name','adm_accounts_note','adm_accounts_access','adm_accounts_revoke'],true))throw new AirError('Unknown accounts action',404);$this->acctRequireConfirm($p);
  if($action==='adm_accounts_name'){
   $name=$this->value($p,'name',1,80);$expected=$this->value($p,'expected_name',1,80);
   return $this->txn(function()use($id,$name,$expected,$actor){$r=$this->acctMutable($id);if($r['name']!==$expected)throw new AirError('Account changed; refresh before updating',409);if($r['name']!==$name){$this->write("UPDATE users SET name=? WHERE id=? AND role<>'owner'",[$name,$id]);$this->log($actor,'admin:name_corrected','user',$id);}return ['ok'=>true,'message'=>'Display name saved. Login email and credentials unchanged.'];});
  }
  if($action==='adm_accounts_note'){
   $body=$this->value($p,'body',1,1500);
   return $this->txn(function()use($id,$body,$actor){$this->acctMutable($id);$this->write('INSERT INTO admin_account_notes(account_id,author_id,body) VALUES(?,?,?)',[$id,$actor,$body]);$this->log($actor,'admin:note_added','user',$id);return ['ok'=>true,'message'=>'Internal note added. It is not shown to the account.'];});
  }
  $version=$this->num($p,'revision',1,PHP_INT_MAX);
  if($action==='adm_accounts_access'){
   $role=$this->select($p,'role',['customer','operator']);$active=$this->num($p,'active',0,1);
   return $this->txn(function()use($id,$version,$role,$active,$actor){$r=$this->acctMutable($id);if((int)$r['revision']!==$version)throw new AirError('Security state changed; refresh before updating',409);if($r['role']===$role&&(int)$r['active']===$active)return ['ok'=>true,'message'=>'No permission changes needed.'];if(!$this->write("UPDATE users SET role=?,active=?,session_version=session_version+1 WHERE id=? AND session_version=? AND role<>'owner'",[$role,$active,$id,$version]))throw new AirError('Security state changed; refresh before updating',409);$this->write("UPDATE access_tokens SET consumed=1 WHERE user_id=? AND purpose='reset' AND consumed=0",[$id]);$this->log($actor,'admin:access_changed','user',$id);return ['ok'=>true,'message'=>'Access saved; prior sessions and unused password-reset links revoked.'];});
  }
  return $this->txn(function()use($id,$version,$actor){$r=$this->acctMutable($id);if((int)$r['revision']!==$version)throw new AirError('Security state changed; refresh before revoking',409);if(!$this->write("UPDATE users SET session_version=session_version+1 WHERE id=? AND session_version=? AND role<>'owner'",[$id,$version]))throw new AirError('Security state changed; refresh before revoking',409);$this->write("UPDATE access_tokens SET consumed=1 WHERE user_id=? AND purpose='reset' AND consumed=0",[$id]);$this->log($actor,'admin:sessions_revoked','user',$id);return ['ok'=>true,'message'=>'Prior sessions and unused password-reset links revoked.'];});
 }
}
