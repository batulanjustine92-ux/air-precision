<?php
declare(strict_types=1);
/** Owner-only catalog organization and pricing for legitimate creative deliverables. */
trait AirAdminCatalog {
 private const CATALOG_PLATFORMS=['general','instagram','facebook','tiktok','youtube','telegram','x','linkedin','whatsapp','snapchat','threads','spotify','twitch','shopee'];
 private const CATALOG_BASES=['Content','Design','Strategy'];
 private function catalogJoin(string $a):string{if(!in_array($a,['s','r'],true))throw new LogicException('Catalog alias');return "services $a JOIN catalog_categories c ON c.category=$a.category LEFT JOIN catalog_service_order o ON o.service_id=$a.id LEFT JOIN catalog_service_platform_category m ON m.service_id=$a.id LEFT JOIN catalog_platform_categories pc ON pc.id=m.category_id";}
 private function catalogKeyExpression(string $a):string{if(!in_array($a,['s','r'],true))throw new LogicException('Catalog alias');return "(CASE WHEN pc.id IS NULL THEN 'base:'||$a.category ELSE 'custom:'||pc.id END)";}
 private function catalogMetaColumns(string $a):string{return "COALESCE(pc.display_name,c.display_name) AS category_label,COALESCE(pc.sort_order,c.sort_order) AS category_order,".$this->catalogKeyExpression($a)." AS category_key,pc.id AS category_id,COALESCE(pc.platform,'general') AS platform";}
 private function catalogSort(string $a):string{if(!in_array($a,['s','r'],true))throw new LogicException('Catalog alias');return "COALESCE(pc.sort_order,c.sort_order),COALESCE(pc.platform,'general'),COALESCE(pc.display_name,c.display_name),COALESCE(o.sort_order,100),$a.name,$a.id";}
 public function catalogCategoryMetadata(bool $publishedOnly=false):array{
  $base=$this->rows("SELECT 'base:'||c.category AS category_key,c.display_name AS category_label,c.category,'general' AS platform,c.sort_order,c.version,NULL AS category_id FROM catalog_categories c".($publishedOnly?" WHERE EXISTS(SELECT 1 FROM services s LEFT JOIN catalog_service_platform_category m ON m.service_id=s.id WHERE s.enabled=1 AND s.category=c.category AND m.service_id IS NULL)":""));
  $custom=$this->rows("SELECT 'custom:'||pc.id AS category_key,pc.display_name AS category_label,pc.base_category AS category,pc.platform,pc.sort_order,pc.version,pc.id AS category_id FROM catalog_platform_categories pc".($publishedOnly?" WHERE EXISTS(SELECT 1 FROM catalog_service_platform_category m JOIN services s ON s.id=m.service_id WHERE m.category_id=pc.id AND s.enabled=1)":""));$result=array_merge($base,$custom);usort($result,fn($a,$b)=>[(int)$a['sort_order'],$a['platform'],strtolower($a['category_label']),$a['category_key']]<=>[(int)$b['sort_order'],$b['platform'],strtolower($b['category_label']),$b['category_key']]);return $result;
 }
 private function catalogResolveKey(string $key):array{if(str_starts_with($key,'base:')){$base=substr($key,5);if(!in_array($base,self::CATALOG_BASES,true))throw new AirError('Invalid base category');return ['category'=>$base,'category_id'=>null];}if(!preg_match('/^custom:([1-9][0-9]{0,17})$/D',$key,$m))throw new AirError('Invalid category');$r=$this->row('SELECT id,base_category FROM catalog_platform_categories WHERE id=?',[(int)$m[1]]);if(!$r)throw new AirError('Category no longer exists',404);return ['category'=>$r['base_category'],'category_id'=>(int)$r['id']];}
 public function saveCatalogService(array $p,array $u):array{
  $this->owner($u);$uid=(int)$u['id'];$id=$this->num($p,'id',0,PHP_INT_MAX);$name=$this->value($p,'name',3,80);$desc=$this->value($p,'description',10,500);$price=$this->num($p,'price',100,10000000);$enabled=$this->num($p,'enabled',0,1);$key=array_key_exists('category_key',$p)?$this->value($p,'category_key',6,40):null;$legacy=$key===null?$this->select($p,'category',self::CATALOG_BASES):null;
  return $this->txn(function()use($uid,$id,$name,$desc,$price,$enabled,$key,$legacy){$old=$id?$this->row('SELECT s.category,m.category_id FROM services s LEFT JOIN catalog_service_platform_category m ON m.service_id=s.id WHERE s.id=?',[$id]):null;if($id&&!$old)throw new AirError('Not found',404);$choice=$key!==null?$this->catalogResolveKey($key):['category'=>$legacy,'category_id'=>$old&&$old['category']===$legacy?$old['category_id']:null];$cat=$choice['category'];$categoryId=$choice['category_id'];if($id)$this->write('UPDATE services SET name=?,description=?,price=?,category=?,enabled=?,version=version+1 WHERE id=?',[$name,$desc,$price,$cat,$enabled,$id]);else{$this->write('INSERT INTO services(name,description,price,category,enabled) VALUES(?,?,?,?,?)',[$name,$desc,$price,$cat,$enabled]);$id=$this->id();}if($categoryId===null)$this->write('DELETE FROM catalog_service_platform_category WHERE service_id=?',[$id]);else $this->write('INSERT INTO catalog_service_platform_category(service_id,category_id) VALUES(?,?) ON CONFLICT(service_id) DO UPDATE SET category_id=excluded.category_id',[$id,$categoryId]);$this->log($uid,'save','service',$id);return ['id'=>$id];});
 }
 private function savePlatformCategory(array $p,array $u):array{
  $uid=(int)$u['id'];$id=$this->num($p,'id',0,PHP_INT_MAX);$version=$this->num($p,'version',0,PHP_INT_MAX);if(($id===0)!==($version===0))throw new AirError('Category revision is invalid');$name=$this->value($p,'display_name',1,60);$platform=$this->select($p,'platform',self::CATALOG_PLATFORMS);$base=$this->select($p,'base_category',self::CATALOG_BASES);$sort=$this->num($p,'sort_order',0,9999);
  return $this->txn(function()use($uid,$id,$version,$name,$platform,$base,$sort){if($this->row('SELECT id FROM catalog_platform_categories WHERE platform=? AND display_name=? COLLATE NOCASE AND id<>?',[$platform,$name,$id])||($platform==='general'&&$this->row('SELECT category FROM catalog_categories WHERE display_name=? COLLATE NOCASE',[$name])))throw new AirError('A category with this display name already exists for the platform',409);if($id){$old=$this->row('SELECT * FROM catalog_platform_categories WHERE id=?',[$id]);if(!$old||(int)$old['version']!==$version)throw new AirError('Category changed. Reload first.',409);if(!$this->write('UPDATE catalog_platform_categories SET base_category=?,platform=?,display_name=?,sort_order=?,version=version+1 WHERE id=? AND version=?',[$base,$platform,$name,$sort,$id,$version]))throw new AirError('Category changed. Reload first.',409);if($old['base_category']!==$base||$old['platform']!==$platform||$old['display_name']!==$name)$this->write('UPDATE services SET category=?,version=version+1 WHERE id IN (SELECT service_id FROM catalog_service_platform_category WHERE category_id=?)',[$base,$id]);}else{$this->write('INSERT INTO catalog_platform_categories(base_category,platform,display_name,sort_order) VALUES(?,?,?,?)',[$base,$platform,$name,$sort]);$id=$this->id();}$this->log($uid,'catalog:platform-category','catalog_category',$id);return ['ok'=>true,'id'=>$id];});
 }

    /** Catalog read helper, used by public and authenticated service lists. Stable category keys remain canonical. */
 public function organizedServices(bool $public=false,?int $uid=null):array{
  $cols=$public?'s.id,s.name,s.description,s.category,s.price':'s.*';$result=$this->rows('SELECT '.$cols.','.$this->catalogMetaColumns('s').',COALESCE(o.sort_order,100) AS sort_order FROM '.$this->catalogJoin('s').' WHERE s.enabled=1 ORDER BY '.$this->catalogSort('s').($public?' LIMIT 12':''));
  if(!$public&&$uid!==null){$overrides=[];foreach($this->rows("SELECT c.service_id,c.price FROM catalog_customer_rates c JOIN users u ON u.id=c.user_id WHERE c.user_id=? AND u.role='customer' AND u.active=1 AND u.verified_at IS NOT NULL",[$uid]) as $r){$overrides[(int)$r['service_id']]=(int)$r['price'];}foreach($result as &$s){$s['price']=$overrides[(int)$s['id']]??(int)$s['price'];}unset($s);}return $result;
 }
    public function effectiveCatalogPrice(int $uid,int $serviceId,int $base):int {
        $r=$this->row("SELECT c.price FROM catalog_customer_rates c JOIN users u ON u.id=c.user_id WHERE c.user_id=? AND c.service_id=? AND u.role='customer' AND u.active=1 AND u.verified_at IS NOT NULL",[$uid,$serviceId]);
        return $r?(int)$r['price']:$base;
    }
 private function adminCatalogRows():array{return $this->rows('SELECT s.*,'.$this->catalogMetaColumns('s').',COALESCE(o.sort_order,100) AS sort_order,COALESCE(o.version,0) AS order_version FROM '.$this->catalogJoin('s').' ORDER BY '.$this->catalogSort('s'));}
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
              'services'=>$this->adminWindow($p,'services',$this->catalogJoin('s'),'s.*,'.$this->catalogMetaColumns('s').',COALESCE(o.sort_order,100) AS sort_order,COALESCE(o.version,0) AS order_version',$this->catalogSort('s'),['s.name','CAST(s.id AS TEXT)','COALESCE(pc.display_name,c.display_name)',"COALESCE(pc.platform,'general')"]),
              'history'=>$this->adminWindow($p,'history','catalog_price_history h JOIN services s ON s.id=h.service_id','h.*,s.name','h.id DESC',['s.name','CAST(h.service_id AS TEXT)']),
              'customers'=>$this->adminWindow($p,'customers','users u','u.id,u.name','u.id DESC',['u.name','CAST(u.id AS TEXT)'],"u.role='customer' AND u.active=1 AND u.verified_at IS NOT NULL"),
              'customer_rates'=>$this->adminWindow($p,'customer_rates','catalog_customer_rates c JOIN services s ON s.id=c.service_id JOIN users u ON u.id=c.user_id','c.*,s.name AS service_name,s.version,u.name AS customer_name','c.user_id,c.service_id',['s.name','u.name','CAST(c.user_id AS TEXT)','CAST(c.service_id AS TEXT)']),
              'customer_history'=>$this->adminWindow($p,'customer_history','catalog_customer_rate_history h JOIN services s ON s.id=h.service_id','h.*,s.name AS service_name','h.id DESC',['s.name','CAST(h.user_id AS TEXT)','CAST(h.service_id AS TEXT)'])
            ];
            $out=['categories'=>$this->rows('SELECT * FROM catalog_categories ORDER BY sort_order,category'),'platform_categories'=>$this->rows('SELECT * FROM catalog_platform_categories ORDER BY sort_order,platform,display_name,id'),'catalog_categories'=>$this->catalogCategoryMetadata(false),'platforms'=>self::CATALOG_PLATFORMS,'windows'=>[]];foreach($lists as $key=>$v){$out[$key]=$v['rows'];$out['windows'][$key]=$v['meta'];}return $out;
        }
        if($action==='adm_catalog_platform_category')return $this->savePlatformCategory($p,$u);
        if($action==='adm_catalog_category'){
            $category=$this->select($p,'category',['Content','Design','Strategy']);$name=$this->value($p,'display_name',1,60);$sort=$this->num($p,'sort_order',0,9999);$version=$this->num($p,'version',1,PHP_INT_MAX);
            return $this->txn(function()use($uid,$category,$name,$sort,$version){
                if($this->row("SELECT id FROM catalog_platform_categories WHERE platform='general' AND display_name=? COLLATE NOCASE",[$name]))throw new AirError('A custom General category already uses this label',409);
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
