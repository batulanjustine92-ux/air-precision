<?php
declare(strict_types=1);
require __DIR__.'/catalog.php';
require __DIR__.'/order-status.php';

/* Isolated observer storage. Nothing here updates the pilot receipt, staging,
 * customer wallet, catalog or provider. Owner must manually arm a schedule later.
 */
final class ObserverError extends RuntimeException {}
final class ObserverStore {
    private $lock;
    public function __construct(private string $dir) {
        if(!is_dir($dir)||is_link($dir)||realpath($dir)!==$dir||(fileperms($dir)&0777)!==0700)
            throw new ObserverError('PRIVATE_OBSERVER_DIR_REQUIRED');
        $path=$dir.'/observer.lock';
        if(file_exists($path)||is_link($path))$this->validate($path);
        $this->lock=fopen($path,'c+');
        if(!$this->lock||!chmod($path,0600)||!flock($this->lock,LOCK_EX|LOCK_NB))
            throw new ObserverError('OBSERVER_BUSY');
    }
    public function __destruct(){if(is_resource($this->lock)){flock($this->lock,LOCK_UN);fclose($this->lock);}}
    private function validate(string $p):void{
        if(!is_file($p)||is_link($p)||(fileperms($p)&0777)!==0600||fileinode($p)===false)
            throw new ObserverError('PRIVATE_OBSERVER_FILE_REQUIRED');
    }
    public function load(string $name):?array {
        $p=$this->path($name);
        if(!file_exists($p)&&!is_link($p))return null;
        $this->validate($p);
        $size=filesize($p);if($size===false||$size>12000000)throw new ObserverError('OBSERVER_STATE_INVALID');
        $v=json_decode(file_get_contents($p),true,32,JSON_THROW_ON_ERROR);
        if(!is_array($v))throw new ObserverError('OBSERVER_STATE_INVALID');
        return $v;
    }
    private function path(string $name):string {
        if(!in_array($name,['catalog','status','config'],true))throw new ObserverError('OBSERVER_FILE_INVALID');
        return $this->dir.'/'.$name.'.json';
    }
    public function save(string $name,array $v):void{
        $p=$this->path($name);
        if(file_exists($p)||is_link($p))$this->validate($p);
        $data=json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        if(strlen($data)>12000000)throw new ObserverError('OBSERVER_STATE_INVALID');
        $tmp=$this->dir.'/.tmp-'.bin2hex(random_bytes(16));
        $f=fopen($tmp,'xb');
        if(!$f)throw new ObserverError('OBSERVER_WRITE_FAILED');
        try {
            if(!chmod($tmp,0600)||fwrite($f,$data)!==strlen($data)||!fflush($f)||!fsync($f))
                throw new ObserverError('OBSERVER_WRITE_FAILED');
            fclose($f);$f=null;
            if(!rename($tmp,$p))throw new ObserverError('OBSERVER_WRITE_FAILED');
        } finally {if(is_resource($f))fclose($f);if(file_exists($tmp))unlink($tmp);}
    }
}
function catalogDiff(?array $old,array $new):array {
    $prev=[];$next=[];
    foreach($old['services']??[] as $r)$prev[$r['service_id']]=$r;
    foreach($new['services'] as $r)$next[$r['service_id']]=$r;
    $added=array_diff_key($next,$prev);$removed=array_diff_key($prev,$next);$changed=[];
    foreach(array_intersect_key($next,$prev) as $id=>$v)if($v!==$prev[$id]){
        $fields=[];foreach($v as $k=>$value)if(($prev[$id][$k]??null)!==$value)$fields[]=$k;
        $changed[]=['service_id'=>$id,'fields'=>$fields];
    }
    return ['baseline_exists'=>$old!==null,'added_ids'=>array_keys($added),'removed_ids'=>array_keys($removed),'changed'=>$changed];
}
function runObserver(ObserverStore $store,string $job,Closure $reader):array{
    if(!in_array($job,['catalog','status'],true))throw new ObserverError('JOB_INVALID');
    $state=$store->load($job)??['last_valid'=>null,'last_change'=>null,'failure_count'=>0];
    if($job==='status'&&(($state['last_valid']['provider_reports_completed_with_zero_remaining']??false)===true)
        &&($state['last_valid']['balance_observed']??false)===true){
        return ['job'=>'status','state'=>'completed_observation_already_saved','network_called'=>false,'write_actions_available'=>false,'new_order_placed'=>false,'customer_database_changed'=>false];
    }
    $now=gmdate('c');$state['last_checked_utc']=$now;
    try {
        $v=$reader();
        if(!is_array($v))throw new ObserverError('OBSERVATION_INVALID');
        if($job==='catalog'){
            if(!isset($v['services'],$v['balance_usd']))throw new ObserverError('OBSERVATION_INVALID');
            $d=catalogDiff($state['last_valid'],$v);
            $changed=count($d['added_ids'])+count($d['removed_ids'])+count($d['changed']);
            if($changed>0||!$d['baseline_exists'])$state['last_change']=$d+['observed_at_utc'=>$now];
            $result=['job'=>$job,'state'=>'ok','service_count'=>count($v['services']),
                'baseline_exists'=>$d['baseline_exists'],'added'=>count($d['added_ids']),'removed'=>count($d['removed_ids']),
                'changed'=>count($d['changed']),'nonstandard_rate_basis_unverified'=>$v['nonstandard_rate_basis_unverified'],
                'balance_observed'=>true];
        }else{
            if(!isset($v['provider_status'])||($v['new_order_placed']??null)!==false)throw new ObserverError('OBSERVATION_INVALID');
            $result=['job'=>$job,'state'=>'ok','provider_status'=>$v['provider_status'],
                'start_count'=>$v['start_count'],'remains'=>$v['remains'],
                'charge_matches_original_quote'=>$v['charge_matches_original_quote'],'balance_observed'=>$v['balance_observed'],
                'final_settlement_verified'=>false,'independent_fulfillment_verified'=>false];
        }
        $state['last_valid']=$v;$state['last_success_utc']=$now;
        $state['failure_count']=0;$state['freshness']='valid';$state['last_error']=null;
        if($job==='status'&&$v['balance_observed']!==true){
            $state['freshness']='status_valid_balance_unavailable';
            $result['state']='partial_observation';
        }
    }catch(Throwable){
        // Preserve last valid snapshot and change evidence; don't classify failed reads as removals.
        $state['failure_count']=min(1000000,($state['failure_count']??0)+1);
        $state['freshness']='stale_or_unknown';$state['last_error']='READ_FAILED';
        $result=['job'=>$job,'state'=>'stale_or_unknown','last_success_utc'=>$state['last_success_utc']??null,
            'consecutive_failed_runs'=>$state['failure_count'],'last_valid_preserved'=>$state['last_valid']!==null];
    }
    $store->save($job,$state);
    return $result+['write_actions_available'=>false,'new_order_placed'=>false,'customer_database_changed'=>false];
}
if(PHP_SAPI==='cli'&&realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    ini_set('display_errors','0');ini_set('log_errors','0');umask(0077);
    try{
        if(PHP_INT_SIZE!==8)throw new ObserverError('CLI_64BIT_REQUIRED');
        $home=realpath((string)getenv('HOME'));if($home===false||$home==='/')throw new ObserverError('PRIVATE_HOME_REQUIRED');
        $private=$home.'/.air-readonly-observer-v1';$job=$argv[1]??'';
        if($job==='setup'){
            if(count($argv)!==2)throw new ObserverError('JOB_INVALID');
            if(!file_exists($private)&&!is_link($private)&&!mkdir($private,0700))throw new ObserverError('PRIVATE_OBSERVER_DIR_REQUIRED');
            $s=new ObserverStore($private);
            if($s->load('config')!==null)throw new ObserverError('CONFIG_ALREADY_EXISTS');
            $line=static function():string{$v=fgets(STDIN,1024);if($v===false||!str_ends_with($v,"\n"))throw new ObserverError('INPUT_INVALID');return rtrim($v,"\r\n");};
            $endpoint=$line();$key=$line();
            // Validate against same private accepted receipt without making any HTTP call.
            $o=new OwnerOrderStatus($home.'/.air-owner-one-order-pilot-v1/pilot.sqlite',$endpoint,$key);
            $c=new PrivateCatalogReader($endpoint,$key);
            $s->save('config',['endpoint'=>$endpoint,'key'=>$key]);
            unset($endpoint,$key,$o,$c);
            $r=['state'=>'private_configuration_ready','network_called'=>false,'cron_installed'=>false];
        }elseif(in_array($job,['status','catalog'],true)&&count($argv)===2){
            $s=new ObserverStore($private);$cfg=$s->load('config');
            if(!is_string($cfg['endpoint']??null)||!is_string($cfg['key']??null))throw new ObserverError('CONFIG_REQUIRED');
            $r=runObserver($s,$job,static function()use($job,$cfg,$home){
                if($job==='status')return (new OwnerOrderStatus($home.'/.air-owner-one-order-pilot-v1/pilot.sqlite',$cfg['endpoint'],$cfg['key']))->observe();
                return (new PrivateCatalogReader($cfg['endpoint'],$cfg['key']))->snapshot();
            });
            unset($cfg);
        }else throw new ObserverError('JOB_INVALID');
        echo json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
        exit(($r['state']??null)==='stale_or_unknown'||($r['state']??null)==='partial_observation'?1:0);
    }catch(Throwable $e){
        // Do not print arbitrary exception messages, paths, raw responses or configuration.
        $known=['PRIVATE_OBSERVER_DIR_REQUIRED','PRIVATE_OBSERVER_FILE_REQUIRED','OBSERVER_BUSY','CONFIG_REQUIRED','CONFIG_ALREADY_EXISTS','JOB_INVALID','INPUT_INVALID','PRIVATE_HOME_REQUIRED','CLI_64BIT_REQUIRED'];
        echo json_encode(['state'=>'not_run','error'=>in_array($e->getMessage(),$known,true)?$e->getMessage():'PREFLIGHT_FAILED','new_order_placed'=>false]).PHP_EOL;exit(1);
    }
}
