<?php
declare(strict_types=1);

/**
 * Owner-operated read-only status + balance observer for an existing accepted
 * private pilot receipt. No add/cancel/refill/refund/catalog import, no writes
 * to customer or pilot DB, no secret storage, no automatic status transitions.
 */
final class StatusFault extends RuntimeException {}
final class OwnerOrderStatus
{
    private const MAX_BYTES=65536;
    private const SCALE=100000000;
    private const DUMMY='FIXTURE_KEY_NOT_REAL';
    private string $host;
    private string $endpoint;
    private string $key;
    private ?string $ip=null;
    private array $receipt;

    public function __construct(string $receiptPath,string $endpoint,string $key,private ?Closure $fixture=null)
    {
        if(PHP_SAPI!=='cli'||PHP_INT_SIZE!==8)throw new StatusFault('CLI_64BIT_REQUIRED');
        $parent=dirname($receiptPath);
        if(!is_file($receiptPath)||is_link($receiptPath)||is_link($parent)||realpath($parent)!==$parent||
            (fileperms($parent)&0777)!==0700||(fileperms($receiptPath)&0777)!==0600)throw new StatusFault('PRIVATE_RECEIPT_REQUIRED');
        $db=new PDO('sqlite:'.$receiptPath,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $db->exec('PRAGMA query_only=ON; PRAGMA busy_timeout=5000;');
        $r=$db->query('SELECT state,terms_json,remote_order_id FROM one_order_intent WHERE id=1')->fetch();
        unset($db);
        if(!$r||$r['state']!=='accepted'||!is_string($r['remote_order_id'])||
            !preg_match('/^[1-9]\d{0,17}$/D',$r['remote_order_id']))throw new StatusFault('ACCEPTED_RECEIPT_REQUIRED');
        $terms=json_decode($r['terms_json'],true,12,JSON_THROW_ON_ERROR);
        if(!is_array($terms)||($terms['fixture']??null)!==($fixture!==null))throw new StatusFault('RECEIPT_MODE_MISMATCH');
        $this->units($terms['estimated_debit_usd']??null);$this->units($terms['max_exposure_usd']??null);
        $this->receipt=['order'=>$r['remote_order_id'],'estimated_debit_usd'=>$terms['estimated_debit_usd'],'prior_balance_usd'=>$terms['max_exposure_usd']];
        $p=parse_url($endpoint);
        if(strlen($endpoint)>400||!is_array($p)||($p['scheme']??'')!=='https'||!isset($p['host'],$p['path'])||
            preg_match('/[\x00-\x20\x7f]/',$endpoint)||isset($p['user'])||isset($p['pass'])||isset($p['query'])||isset($p['fragment'])||isset($p['port'])||
            !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/D',$p['host'])||
            filter_var($p['host'],FILTER_VALIDATE_IP)||!preg_match('#^/[A-Za-z0-9_./-]+$#D',$p['path'])||str_contains($p['path'],'..')||
            $endpoint!=='https://'.$p['host'].$p['path'])throw new StatusFault('ENDPOINT_INVALID');
        if($key===''||strlen($key)>512||preg_match('/[\x00-\x20\x7f]/',$key))throw new StatusFault('KEY_INVALID');
        $this->endpoint=$endpoint;$this->host=$p['host'];$this->key=$key;
    }
    public function __debugInfo():array{return ['mode'=>'read-only','credentials'=>'[hidden]'];}
    private function hasSecret(mixed $v,string $key):bool{
        if(is_string($v))return str_contains($v,$key);
        if(is_array($v))foreach($v as $k=>$x)if((is_string($k)&&str_contains($k,$key))||$this->hasSecret($x,$key))return true;
        return false;
    }
    private function request(string $action):array
    {
        if(!in_array($action,['status','balance'],true))throw new StatusFault('ACTION_FORBIDDEN');
        $payload=['key'=>$this->fixture!==null?self::DUMMY:$this->key,'action'=>$action];
        if($action==='status')$payload['order']=$this->receipt['order'];
        $body=json_encode($payload,JSON_THROW_ON_ERROR);
        try{$r=$this->fixture!==null?($this->fixture)($this->endpoint,$body,'application/json'):$this->curlRead($body);}
        catch(Throwable){throw new StatusFault('OBSERVATION_UNAVAILABLE');}
        if(!is_array($r)||($r['status']??null)!==200||($r['errno']??null)!==0||
            !is_string($r['body']??null)||strlen($r['body'])>self::MAX_BYTES)throw new StatusFault('OBSERVATION_UNAVAILABLE');
        try{$v=json_decode($r['body'],true,16,JSON_THROW_ON_ERROR);}catch(Throwable){throw new StatusFault('OBSERVATION_INVALID');}
        if(!is_array($v)||array_key_exists('error',$v)||$this->hasSecret($v,$this->key)||$this->hasSecret($v,self::DUMMY))
            throw new StatusFault('OBSERVATION_INVALID');
        return $v;
    }
    private function curlRead(string $body):array
    {
        if(!function_exists('curl_init'))throw new StatusFault('CURL_UNAVAILABLE');
        if($this->ip===null){
            $ips=@gethostbynamel($this->host);
            if(!is_array($ips)||!$ips)throw new StatusFault('PUBLIC_DNS_REQUIRED');
            foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE|FILTER_FLAG_GLOBAL_RANGE))
                throw new StatusFault('PUBLIC_DNS_REQUIRED');
            $this->ip=$ips[0];
        }
        $ch=curl_init($this->endpoint);if($ch===false)throw new StatusFault('OBSERVATION_UNAVAILABLE');
        $response='';$oversize=false;
        $opts=[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'',CURLOPT_RETURNTRANSFER=>false,
            CURLOPT_FRESH_CONNECT=>true,CURLOPT_FORBID_REUSE=>true,
            CURLOPT_RESOLVE=>[$this->host.':443:'.$this->ip],
            CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$response,&$oversize):int{
                if(strlen($response)+strlen($chunk)>self::MAX_BYTES){$oversize=true;return 0;}$response.=$chunk;return strlen($chunk);
            }];
        if(defined('CURLOPT_PROTOCOLS_STR'))$opts[constant('CURLOPT_PROTOCOLS_STR')]='HTTPS';else $opts[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
        try{
            if(!curl_setopt_array($ch,$opts))throw new StatusFault('OBSERVATION_UNAVAILABLE');
            $ok=curl_exec($ch);return ['status'=>(int)curl_getinfo($ch,CURLINFO_HTTP_CODE),
                'errno'=>$ok===false?(curl_errno($ch)?:-1):($oversize?-1:0),'body'=>$response];
        }finally{curl_close($ch);}
    }
    private function units(mixed $s):int
    {
        if(!is_string($s)||!preg_match('/^(0|[1-9]\d{0,6})(?:\.(\d{1,8}))?$/D',$s,$m))throw new StatusFault('USD_DECIMAL_NOT_VERIFIED');
        return (int)$m[1]*self::SCALE+(int)str_pad($m[2]??'',8,'0');
    }
    private function usd(int $v):string{
        $n=abs($v);return ($v<0?'-':'').intdiv($n,self::SCALE).'.'.str_pad((string)($n%self::SCALE),8,'0',STR_PAD_LEFT);
    }
    private function countValue(mixed $v):?int
    {
        if($v===null||$v===''||$v==='-')return null;
        if((!is_string($v)&&!is_int($v))||!preg_match('/^(0|[1-9]\d{0,11})$/D',(string)$v))throw new StatusFault('COUNT_NOT_VERIFIED');
        return (int)$v;
    }
    public function observe():array
    {
        $v=$this->request('status');
        if(($v['currency']??null)!=='USD'||!is_string($v['status']??null))throw new StatusFault('STATUS_NOT_VERIFIED');
        if(isset($v['order'])&&((!is_int($v['order'])&&!is_string($v['order']))||(string)$v['order']!==$this->receipt['order']))
            throw new StatusFault('ORDER_ID_MISMATCH');
        $status=strtolower(trim($v['status']));
        $known=['pending','processing','in progress','completed','partial','canceled','cancelled','failed'];
        if(!in_array($status,$known,true))throw new StatusFault('STATUS_NOT_VERIFIED');
        $charge=$this->units($v['charge']??null);
        $start=$this->countValue($v['start_count']??null);$remains=$this->countValue($v['remains']??null);
        $out=['mode'=>'existing_order_read_only','observed_at_utc'=>gmdate('c'),'queried_saved_order_id'=>true,'provider_echoed_matching_order_id'=>isset($v['order'])?true:null,
            'provider_status'=>$status,'charge_usd'=>$this->usd($charge),'currency'=>'USD',
            'start_count'=>$start,'remains'=>$remains,'charge_matches_original_quote'=>$charge===$this->units($this->receipt['estimated_debit_usd']),
            'provider_reports_completed_with_zero_remaining'=>$status==='completed'&&$remains===0,
            'actual_fulfillment_independently_verified'=>false,'final_settlement_verified'=>false,'new_order_placed'=>false,'write_actions_available'=>false];
        // Balance is a second read-only observation; a failure must not erase a valid status observation.
        try{
            $balance=$this->request('balance');
            if(($balance['currency']??null)!=='USD')throw new StatusFault('BALANCE_CURRENCY_NOT_VERIFIED');
            $delta=$this->units($this->receipt['prior_balance_usd'])-$this->units($balance['balance']??null);
            $out['balance_observed']=true;$out['observed_net_balance_decrease_usd']=$this->usd($delta);
            $out['net_decrease_matches_displayed_charge']=$delta===$charge;
            $out['balance_delta_is_not_proof_of_final_settlement']=true;
        }catch(Throwable){$out['balance_observed']=false;$out['balance_note']='BALANCE_OBSERVATION_UNAVAILABLE';}
        return $out;
    }
}
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    ini_set('display_errors','0');ini_set('log_errors','0');
    try{
        $home=realpath((string)getenv('HOME'));if($home===false||$home==='/')throw new StatusFault('PRIVATE_HOME_REQUIRED');
        $read=static function():string{$v=fgets(STDIN,1024);if($v===false||!str_ends_with($v,"\n"))throw new StatusFault('INPUT_INVALID');return rtrim($v,"\r\n");};
        $endpoint=$read();$key=$read();
        $observer=new OwnerOrderStatus($home.'/.air-owner-one-order-pilot-v1/pilot.sqlite',$endpoint,$key);unset($key,$endpoint);
        echo json_encode($observer->observe(),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
    }catch(Throwable $e){echo json_encode(['mode'=>'existing_order_read_only','observed_at_utc'=>gmdate('c'),
        'error'=>$e instanceof StatusFault?$e->getMessage():'OBSERVATION_FAILED','new_order_placed'=>false],JSON_PRETTY_PRINT).PHP_EOL;exit(1);}
}
