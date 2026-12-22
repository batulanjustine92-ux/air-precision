<?php
declare(strict_types=1);
/** Owner-only catalog organization and pricing for legitimate creative deliverables. */
trait AirAdminCatalog {
    /** Catalog read helper, used by public and authenticated service lists. Stable category keys remain canonical. */
    public function organizedServices(bool $public=false,?int $uid=null):array {
        $cols=$public?'s.id,s.name,s.description,s.category,s.price':'s.*';
         $result=$this->rows("SELECT $cols, c.display_name AS category_label, c.sort_order AS category_order,
          COALESCE(o.sort_order,100) AS sort_order FROM services s
          JOIN catalog_categories c ON c.category=s.category
          LEFT JOIN catalog_service_order o ON o.service_id=s.id
          WHERE s.enabled=1 ORDER BY c.sort_order,c.category,COALESCE(o.sort_order,100),s.name,s.id".($public?' LIMIT 12':''));
        if(!$public&&$uid!==null){$overrides=[];foreach($this->rows("SELECT c.service_id,c.price FROM catalog_customer_rates c JOIN users u ON u.id=c.user_id WHERE c.user_id=? AND u.role='customer' AND u.active=1 AND u.verified_at IS NOT NULL",[$uid]) as $r){$overrides[(int)$r['service_id']]=(int)$r['price'];}foreach($result as &$s){$s['price']=$overrides[(int)$s['id']]??(int)$s['price'];}unset($s);}
        return $result;
    }
    public function effectiveCatalogPrice(int $uid,int $serviceId,int $base):int {
        $r=$this->row("SELECT c.price FROM catalog_customer_rates c JOIN users u ON u.id=c.user_id WHERE c.user_id=? AND c.service_id=? AND u.role='customer' AND u.active=1 AND u.verified_at IS NOT NULL",[$uid,$serviceId]);
        return $r?(int)$r['price']:$base;
    }
    private function adminCatalogRows():array {
        return $this->rows("SELECT s.*, c.display_name AS category_label, COALESCE(o.sort_order,100) AS sort_order,
          COALESCE(o.version,0) AS order_version FROM services s JOIN catalog_categories c ON c.category=s.category
          LEFT JOIN catalog_service_order o ON o.service_id=s.id
          ORDER BY c.sort_order,c.category,COALESCE(o.sort_order,100),s.name,s.id");
    }
    private function adminCatalogBatchPreview(array $p):array {
        $items=$p['items']??null;
        if(!is_array($items)||!array_is_list($items)||count($items)<1||count($items)>100)throw new AirError('Choose 1–100 services');
        $rows=[];$ids=[];
        foreach($items as $i){
            if(!is_array($i))throw new AirError('Invalid service price');
            $id=$this->num($i,'id',1,PHP_INT_MAX);$price=$this->num($i,'price',100,10000000);$version=$this->num($i,'version',1,PHP_INT_MAX);
            if(isset($ids[$id]))throw new AirError('Duplicate service');
            $ids[$id]=true;
            $old=$this->row('SELECT id,name,price,version,enabled FROM services WHERE id=?',[$id]);
            if(!$old)throw new AirError('Service no longer exists',404);
            if((int)$old['version']!==$version)throw new AirError('Catalog changed. Reload and preview again.',409);
            if((int)$old['price']===$price)continue;
            $rows[]=['id'=>$id,'name'=>$old['name'],'old_price'=>(int)$old['price'],'new_price'=>$price,'version'=>$version,'enabled'=>(int)$old['enabled']];
        }
        if(!$rows)throw new AirError('No prices changed');
        usort($rows,fn($a,$b)=>$a['id']<=>$b['id']);
        return ['rows'=>$rows,'digest'=>hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR))];
    }
    public function adminCatalog(string $action,array $p,array $u):array {
        $this->owner($u);$uid=(int)$u['id'];
        if($action==='adm_catalog_get'){
            $lists=[
              'services'=>$this->adminWindow($p,'services','services s JOIN catalog_categories c ON c.category=s.category LEFT JOIN catalog_service_order o ON o.service_id=s.id','s.*,c.display_name AS category_label,COALESCE(o.sort_order,100) AS sort_order,COALESCE(o.version,0) AS order_version','c.sort_order,c.category,COALESCE(o.sort_order,100),s.name,s.id',['s.name','CAST(s.id AS TEXT)','c.display_name']),
              'history'=>$this->adminWindow($p,'history','catalog_price_history h JOIN services s ON s.id=h.service_id','h.*,s.name','h.id DESC',['s.name','CAST(h.service_id AS TEXT)']),
              'customers'=>$this->adminWindow($p,'customers','users u','u.id,u.name','u.id DESC',['u.name','CAST(u.id AS TEXT)'],"u.role='customer' AND u.active=1 AND u.verified_at IS NOT NULL"),
              'customer_rates'=>$this->adminWindow($p,'customer_rates','catalog_customer_rates c JOIN services s ON s.id=c.service_id JOIN users u ON u.id=c.user_id','c.*,s.name AS service_name,s.version,u.name AS customer_name','c.user_id,c.service_id',['s.name','u.name','CAST(c.user_id AS TEXT)','CAST(c.service_id AS TEXT)']),
              'customer_history'=>$this->adminWindow($p,'customer_history','catalog_customer_rate_history h JOIN services s ON s.id=h.service_id','h.*,s.name AS service_name','h.id DESC',['s.name','CAST(h.user_id AS TEXT)','CAST(h.service_id AS TEXT)'])
            ];
            $out=['categories'=>$this->rows('SELECT * FROM catalog_categories ORDER BY sort_order,category'),'windows'=>[]];foreach($lists as $key=>$v){$out[$key]=$v['rows'];$out['windows'][$key]=$v['meta'];}return $out;
        }
        if($action==='adm_catalog_category'){
            $category=$this->select($p,'category',['Content','Design','Strategy']);$name=$this->value($p,'display_name',1,60);$sort=$this->num($p,'sort_order',0,9999);$version=$this->num($p,'version',1,PHP_INT_MAX);
            return $this->txn(function()use($uid,$category,$name,$sort,$version){
                if(!$this->write('UPDATE catalog_categories SET display_name=?,sort_order=?,version=version+1 WHERE category=? AND version=?',[$name,$sort,$category,$version]))throw new AirError('Category changed. Reload first.',409);
                $this->log($uid,'catalog:category','catalog');return ['ok'=>true];
            });
        }
        if($action==='adm_catalog_order'){
            $id=$this->num($p,'id',1,PHP_INT_MAX);$sort=$this->num($p,'sort_order',0,9999);$version=$this->num($p,'version',0,PHP_INT_MAX);
            return $this->txn(function()use($uid,$id,$sort,$version){
                if(!$this->row('SELECT id FROM services WHERE id=?',[$id]))throw new AirError('Service not found',404);
                if($version===0){$changed=$this->write('INSERT OR IGNORE INTO catalog_service_order(service_id,sort_order) VALUES(?,?)',[$id,$sort]);}
                else {$changed=$this->write('UPDATE catalog_service_order SET sort_order=?,version=version+1 WHERE service_id=? AND version=?',[$sort,$id,$version]);}
                if(!$changed)throw new AirError('Service ordering changed. Reload first.',409);
                $this->log($uid,'catalog:sort','service',$id);return ['ok'=>true];
            });
        }
        if($action==='adm_catalog_customer_rate'){
            $customer=$this->num($p,'customer_id',1,PHP_INT_MAX);$id=$this->num($p,'service_id',1,PHP_INT_MAX);$version=$this->num($p,'version',1,PHP_INT_MAX);
            $op=$this->select($p,'operation',['set','clear']);$price=$op==='set'?$this->num($p,'price',100,10000000):null;
            return $this->txn(function()use($uid,$customer,$id,$version,$op,$price){
                $u=$this->row("SELECT id FROM users WHERE id=? AND role='customer' AND active=1 AND verified_at IS NOT NULL",[$customer]);
                if(!$u&&$op==='set')throw new AirError('Not an active verified customer',404);
                $s=$this->row('SELECT price,version FROM services WHERE id=?',[$id]);
                if(!$s||(int)$s['version']!==$version)throw new AirError('Catalog changed. Reload first.',409);
                $old=$this->row('SELECT price FROM catalog_customer_rates WHERE user_id=? AND service_id=?',[$customer,$id]);
                $previous=$old?(int)$old['price']:null;
                if($price===$previous)return ['ok'=>true,'changed'=>false];
                if($op==='clear')$this->write('DELETE FROM catalog_customer_rates WHERE user_id=? AND service_id=?',[$customer,$id]);
                else $this->write('INSERT INTO catalog_customer_rates(user_id,service_id,price) VALUES(?,?,?) ON CONFLICT(user_id,service_id) DO UPDATE SET price=excluded.price,updated_at=CURRENT_TIMESTAMP',[$customer,$id,$price]);
                if(!$this->write('UPDATE services SET version=version+1 WHERE id=? AND version=?',[$id,$version]))throw new AirError('Catalog changed. Reload first.',409);
                $this->write('INSERT INTO catalog_customer_rate_history(user_id,service_id,actor_id,old_price,new_price,service_version) VALUES(?,?,?,?,?,?)',[$customer,$id,$uid,$previous,$price,$version+1]);
                $this->log($uid,'catalog:customer-rate','service',$id);return ['ok'=>true,'changed'=>true];
            });
        }
        if($action==='adm_catalog_price_preview')return $this->adminCatalogBatchPreview($p);
        if($action==='adm_catalog_price_apply'){
            $digest=$this->value($p,'digest',64,64);
            return $this->txn(function()use($uid,$p,$digest){
                $preview=$this->adminCatalogBatchPreview($p);
                if(!hash_equals($preview['digest'],$digest))throw new AirError('Preview no longer matches the proposed prices',409);
                foreach($preview['rows'] as $r){
                    if(!$this->write('UPDATE services SET price=?,version=version+1 WHERE id=? AND version=? AND price=?',[$r['new_price'],$r['id'],$r['version'],$r['old_price']]))throw new AirError('Catalog changed. Reload and preview again.',409);
                    $this->log($uid,'catalog:rate','service',$r['id']);
                }
                return ['ok'=>true,'changed'=>count($preview['rows'])];
            });
        }
        throw new AirError('Unknown catalog action',404);
    }
}
