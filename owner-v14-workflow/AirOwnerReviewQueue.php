<?php
declare(strict_types=1);

/* Owner-only metadata triage; never a mapping, order authorization or publication.
 * The review record is separate from the provider observer, application DB and cron.
 */
final class AirOwnerReviewQueue {
    private const MAX_FILE=5000000;
    private const DECISIONS=['reviewed','hold'];
    private string $dir;
    public function __construct(private string $home){
        if(!is_dir($home)||realpath($home)!==$home||$home==='/')throw new AirError('Private review location unavailable',503);
        $this->dir=$home.'/.air-owner-catalog-review-v1';
    }
    public static function forApp(array $c):self{
        $h=AirOwnerObserver::privateHome($c);
        if($h===null)throw new AirError('Owner review available only on protected staging',403);
        return new self($h);
    }
    private function evidence():array{
        $e=AirOwnerObserver::catalogEvidence($this->home.'/.air-readonly-observer-v1',time());
        if($e===null)throw new AirError('Private catalog snapshot unavailable',503);
        return $e;
    }
    private function label(mixed $v,int $max):string{
        if(!is_string($v)||trim($v)===''||strlen($v)>$max||!preg_match('//u',$v)||preg_match('/[\x00-\x1f\x7f]/',$v))
            throw new AirError('Catalog metadata requires review',503);
        return $v;
    }
    private function row(array $r):array{
        $id=$r['service_id']??null;$min=$r['min']??null;$max=$r['max']??null;
        if(!is_int($id)||$id<1||!is_int($min)||!is_int($max)||$min<1||$max<$min||$max>2147483647)
            throw new AirError('Catalog metadata requires review',503);
        foreach(['refill','cancel'] as $k)if(!array_key_exists($k,$r)||!in_array($r[$k],[null,true,false],true))throw new AirError('Catalog metadata requires review',503);
        $out=['service_id'=>$id,'name'=>$this->label($r['name']??null,2048),'category'=>$this->label($r['category']??null,512),
            'type'=>$this->label($r['type']??null,120),'reported_rate_usd'=>$r['reported_rate_usd'],'rate_basis_units'=>$r['rate_basis_units'],
            'min'=>$min,'max'=>$max,'refill'=>$r['refill'],'cancel'=>$r['cancel']];
        $out['fingerprint']=hash('sha256',json_encode($out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
        return $out;
    }
    private function ensureDir(bool $create):bool{
        if(!file_exists($this->dir)&&!is_link($this->dir)){
            if(!$create)return false;
            if(!@mkdir($this->dir,0700)&&!is_dir($this->dir))throw new AirError('Private review storage unavailable',503);
        }
        if(!is_dir($this->dir)||is_link($this->dir)||realpath($this->dir)!==$this->dir||
            (@fileperms($this->dir)&0777)!==0700||@fileowner($this->dir)!==@fileowner($this->home))
            throw new AirError('Private review storage unavailable',503);
        return true;
    }
    private function validFile(string $path):bool{
        return is_file($path)&&!is_link($path)&&realpath($path)===$path&&(@fileperms($path)&0777)===0600&&
            @fileowner($path)===@fileowner($this->dir);
    }
    private function load():array{
        if(!$this->ensureDir(false))return [];
        $path=$this->dir.'/decisions.json';
        if(!file_exists($path)&&!is_link($path))return [];
        if(!$this->validFile($path))throw new AirError('Private review data unavailable',503);
        $f=@fopen($path,'rb');if(!$f)throw new AirError('Private review data unavailable',503);
        try{
            $st=fstat($f);
            if(!$st||($st['mode']&0777)!==0600||$st['uid']!==@fileowner($this->dir)||$st['size']>self::MAX_FILE)
                throw new AirError('Private review data unavailable',503);
            $raw=stream_get_contents($f,self::MAX_FILE+1);if(!is_string($raw)||strlen($raw)>self::MAX_FILE)throw new AirError('Private review data unavailable',503);
            $obj=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            if(!is_array($obj)||($obj['version']??null)!==1||!is_array($obj['records']??null)||count($obj['records'])>15000)
                throw new AirError('Private review data unavailable',503);
            foreach($obj['records'] as $id=>$record){
                if(!is_int($id)||$id<1||!is_array($record)||!in_array($record['decision']??null,self::DECISIONS,true)||
                   !is_string($record['fingerprint']??null)||!preg_match('/^[a-f0-9]{64}$/D',$record['fingerprint'])||
                   !is_string($record['revision']??null)||!preg_match('/^[a-f0-9]{32}$/D',$record['revision'])||
                   !is_string($record['reviewed_at_utc']??null)||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/D',$record['reviewed_at_utc']))
                   throw new AirError('Private review data unavailable',503);
            }
            return $obj['records'];
        }catch(AirError $e){throw $e;}catch(Throwable){throw new AirError('Private review data unavailable',503);}finally{fclose($f);}
    }
    private function persist(array $rows):void{
        if(count($rows)>15000)throw new AirError('Review storage limit reached',409);
        $target=$this->dir.'/decisions.json';
        if((file_exists($target)||is_link($target))&&!$this->validFile($target))throw new AirError('Private review data unavailable',503);
        $raw=json_encode(['version'=>1,'records'=>$rows],JSON_THROW_ON_ERROR);
        if(strlen($raw)>self::MAX_FILE)throw new AirError('Review storage limit reached',409);
        $tmp=$this->dir.'/.new-'.bin2hex(random_bytes(16));$f=@fopen($tmp,'xb');
        if(!$f)throw new AirError('Private review storage unavailable',503);
        try{
            if(!chmod($tmp,0600)||fwrite($f,$raw)!==strlen($raw)||!fflush($f)||!fsync($f))throw new AirError('Review save failed',503);
            fclose($f);$f=null;
            if(!rename($tmp,$target))throw new AirError('Review save failed',503);
        }finally{if(is_resource($f))fclose($f);if(file_exists($tmp))unlink($tmp);}
    }
    private function status(array $r,?array $saved):array{
        $matched=$saved!==null&&hash_equals($saved['fingerprint'],$r['fingerprint']);
        return ['review_state'=>$saved===null?'unreviewed':($matched?$saved['decision']:'changed_since_review'),
            'review_revision'=>$saved['revision']??null,'reviewed_at_utc'=>$saved['reviewed_at_utc']??null];
    }
    public function page(array $p):array{
        $query=$p['query']??'';$basis=$p['basis']??'all';$review=$p['review']??'all';$change=$p['change']??'all';$page=$p['page']??1;$limit=$p['limit']??20;
        if(!is_string($query)||strlen($query)>120||!preg_match('//u',$query)||!in_array($basis,['all','classified','unverified'],true)||
            !in_array($review,['all','unreviewed','reviewed','hold','changed_since_review'],true)||
            !in_array($change,['all','latest'],true)||!is_int($page)||$page<1||$page>10000||!in_array($limit,[20,40],true))
            throw new AirError('Invalid review filters',400);
        $e=$this->evidence();$records=$this->load();$changed=[];
        $d=$e['state']['last_change']??null;
        if(is_array($d)&&($d['baseline_exists']??null)===true){
            foreach($d['added_ids']??[] as $id)if(is_int($id))$changed[$id]='added';
            foreach($d['changed']??[] as $x)if(is_array($x)&&is_int($x['service_id']??null))$changed[$x['service_id']]='changed';
        }
        $counts=['unreviewed'=>0,'reviewed'=>0,'hold'=>0,'changed_since_review'=>0];
        $matches=[];$query=trim($query);
        foreach($e['state']['last_valid']['services'] as $source){
            $r=$this->row($source);$r+=$this->status($r,$records[$r['service_id']]??null);$counts[$r['review_state']]++;
            $r['latest_change']=$changed[$r['service_id']]??null;
            if($basis==='classified'&&$r['rate_basis_units']!==1000)continue;
            if($basis==='unverified'&&$r['rate_basis_units']!==null)continue;
            if($review!=='all'&&$r['review_state']!==$review)continue;
            if($change==='latest'&&$r['latest_change']===null)continue;
            if($query!==''&&stripos($r['name'].' '.$r['category'].' '.$r['type'].' '.$r['service_id'],$query)===false)continue;
            $matches[]=$r;
        }
        $total=count($matches);$pages=max(1,(int)ceil($total/$limit));$page=min($page,$pages);
        return ['snapshot_freshness'=>$e['summary']['freshness'],'last_success_utc'=>$e['summary']['last_success_utc'],
            'review_counts'=>$counts,'total'=>$total,'page'=>$page,'pages'=>$pages,'limit'=>$limit,
            'rows'=>array_slice($matches,($page-1)*$limit,$limit),'latest_delta'=>$e['summary']['latest_nonempty_delta'],
            'customer_import_enabled'=>false,'customer_dispatch_enabled'=>false,'review_is_approval'=>false];
    }
    public function mark(array $p):array{
        $id=$p['service_id']??null;$fp=$p['fingerprint']??null;$revision=$p['review_revision']??null;$decision=$p['decision']??null;
        if(!is_int($id)||$id<1||!is_string($fp)||!preg_match('/^[a-f0-9]{64}$/D',$fp)||
            ($revision!==null&&(!is_string($revision)||!preg_match('/^[a-f0-9]{32}$/D',$revision)))||!in_array($decision,self::DECISIONS,true))
            throw new AirError('Invalid review decision',400);
        // The lock does not share or interfere with the cron's observer lock.
        $this->ensureDir(true);$lock=$this->dir.'/review.lock';
        if((file_exists($lock)||is_link($lock))&&!$this->validFile($lock))throw new AirError('Private review storage unavailable',503);
        $oldMask=umask(0077);$f=@fopen($lock,'c+');umask($oldMask);
        if(!$f||!chmod($lock,0600)||!flock($f,LOCK_EX|LOCK_NB)){if(is_resource($f))fclose($f);throw new AirError('Another review is saving; try again',409);}
        try{
            $e=$this->evidence();if($e['summary']['freshness']!=='fresh')throw new AirError('Snapshot is stale. Wait for a successful refresh before reviewing.',409);
            $records=$this->load();$row=null;
            foreach($e['state']['last_valid']['services'] as $s)if($s['service_id']===$id){$row=$this->row($s);break;}
            if($row===null||!hash_equals($row['fingerprint'],$fp))throw new AirError('Service changed or disappeared. Reload review first.',409);
            $prior=$records[$id]??null;
            if($prior!==null&&$prior['decision']===$decision&&hash_equals($prior['fingerprint'],$fp))
                return ['ok'=>true,'changed'=>false,'review_is_approval'=>false,'customer_dispatch_enabled'=>false];
            if(($prior['revision']??null)!==$revision)throw new AirError('Review changed in another session. Reload first.',409);
            $records[$id]=['decision'=>$decision,'fingerprint'=>$fp,'revision'=>bin2hex(random_bytes(16)),'reviewed_at_utc'=>gmdate('c')];
            $this->persist($records);
            return ['ok'=>true,'changed'=>true,'review_is_approval'=>false,'customer_dispatch_enabled'=>false];
        }finally{flock($f,LOCK_UN);fclose($f);}
    }
}
