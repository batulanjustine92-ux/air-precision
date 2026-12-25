<?php
declare(strict_types=1);

/**
 * AIR private READ-ONLY quote preview. No database, order, refund, balance write,
 * catalog import, credential storage or web route. Only services and balance
 * JSON POST actions, as in the previously verified read-only reference contract.
 */
final class PrivateOwnerQuote
{
    private const SCALE=100000000;
    private const MAX_BYTES=2097152;
    private const DUMMY='FIXTURE_KEY_NOT_REAL';
    private string $host;
    private string $endpoint;
    private string $key;

    public function __construct(string $endpoint,string $key,private ?Closure $fixture=null)
    {
        if(PHP_SAPI!=='cli'||PHP_INT_SIZE!==8)throw new RuntimeException('CLI_64BIT_REQUIRED');
        $p=parse_url($endpoint);
        if(strlen($endpoint)>400||!is_array($p)||($p['scheme']??'')!=='https'||!isset($p['host'],$p['path'])||
            preg_match('/[\x00-\x20\x7f]/',$endpoint)||isset($p['user'])||isset($p['pass'])||isset($p['port'])||
            isset($p['query'])||isset($p['fragment'])||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/D',$p['host'])||
            filter_var($p['host'],FILTER_VALIDATE_IP)||!preg_match('#^/[A-Za-z0-9_./-]+$#D',$p['path'])||str_contains($p['path'],'..')||
            $endpoint!=='https://'.$p['host'].$p['path'])
            throw new RuntimeException('ENDPOINT_INVALID');
        if($key===''||strlen($key)>512||preg_match('/[\x00-\x20\x7f]/',$key))throw new RuntimeException('KEY_INVALID');
        $this->endpoint=$endpoint;$this->host=$p['host'];$this->key=$key;
    }
    public function __debugInfo():array{return ['mode'=>'read-only','credentials'=>'[hidden]'];}

    private function containsSecret(mixed $v,string $key):bool{
        if(is_string($v))return str_contains($v,$key);
        if(is_array($v))foreach($v as $k=>$x)if((is_string($k)&&str_contains($k,$key))||$this->containsSecret($x,$key))return true;
        return false;
    }
    private function request(string $action):array
    {
        // No write action is implemented. No user-controlled request fields or provider URL in output.
        if(!in_array($action,['services','balance'],true))throw new RuntimeException('ACTION_FORBIDDEN');
        $payload=['key'=>$this->fixture!==null?self::DUMMY:$this->key,'action'=>$action];
        $body=json_encode($payload,JSON_THROW_ON_ERROR);
        try{
            $r=$this->fixture!==null?($this->fixture)($this->endpoint,$body,'application/json'):$this->curlRead($body);
        }catch(Throwable $e){throw new RuntimeException($this->fixture===null && in_array($e->getMessage(),['PUBLIC_DNS_REQUIRED','CURL_UNAVAILABLE','READ_TRANSPORT_FAILED'],true)?$e->getMessage():'READ_TRANSPORT_FAILED');}
        if(!is_array($r)||($r['status']??null)!==200||($r['errno']??null)!==0||
            !is_string($r['body']??null)||strlen($r['body'])>self::MAX_BYTES)throw new RuntimeException('READ_RESPONSE_UNAVAILABLE');
        try{$v=json_decode($r['body'],true,16,JSON_THROW_ON_ERROR);}catch(Throwable){throw new RuntimeException('READ_RESPONSE_INVALID');}
        if(!is_array($v)||array_key_exists('error',$v)||$this->containsSecret($v,$this->key)||$this->containsSecret($v,self::DUMMY))
            throw new RuntimeException('READ_RESPONSE_INVALID');
        return $v;
    }
    private function curlRead(string $body):array
    {
        if(!function_exists('curl_init'))throw new RuntimeException('CURL_UNAVAILABLE');
        $ips=@gethostbynamel($this->host);
        if(!is_array($ips)||!$ips)throw new RuntimeException('PUBLIC_DNS_REQUIRED');
        foreach($ips as $ip)if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE|FILTER_FLAG_GLOBAL_RANGE))
            throw new RuntimeException('PUBLIC_DNS_REQUIRED');
        $ip=$ips[0]; // pin DNS resolution for exactly this HTTPS request, TLS validates host.
        $ch=curl_init($this->endpoint);if($ch===false)throw new RuntimeException('READ_TRANSPORT_FAILED');
        $response='';$oversize=false;
        $opts=[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSL_VERIFYPEER=>true,
            CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_PROXY=>'',CURLOPT_RETURNTRANSFER=>false,
            CURLOPT_RESOLVE=>[$this->host.':443:'.$ip],
            CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$response,&$oversize):int{
                if(strlen($response)+strlen($chunk)>self::MAX_BYTES){$oversize=true;return 0;}$response.=$chunk;return strlen($chunk);
            }];
        if(defined('CURLOPT_PROTOCOLS_STR'))$opts[constant('CURLOPT_PROTOCOLS_STR')]='HTTPS';else $opts[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
        try{
            if(!curl_setopt_array($ch,$opts))throw new RuntimeException('READ_TRANSPORT_FAILED');
            $ok=curl_exec($ch);
            return ['status'=>(int)curl_getinfo($ch,CURLINFO_HTTP_CODE),'errno'=>$ok===false?(curl_errno($ch)?:-1):($oversize?-1:0),'body'=>$response];
        }finally{curl_close($ch);}
    }

    private function units(mixed $s):int{
        // Reject greater precision rather than round a provider quote.
        if(!is_string($s)||!preg_match('/^(0|[1-9]\d{0,6})(?:\.(\d{1,8}))?$/D',$s,$m))throw new RuntimeException('USD_DECIMAL_NOT_VERIFIED');
        return (int)$m[1]*self::SCALE+(int)str_pad($m[2]??'',8,'0');
    }
    private function usd(int $v):string{return intdiv($v,self::SCALE).'.'.str_pad((string)($v%self::SCALE),8,'0',STR_PAD_LEFT);}
    private function qty(mixed $v):int{
        if((!is_int($v)&&!is_string($v))||!preg_match('/^[1-9]\d{0,9}$/D',(string)$v)||(int)$v>2147483647)
            throw new RuntimeException('SERVICE_PARAMETERS_INVALID');
        return (int)$v;
    }

    /** quantity=0 means preview at the service minimum; never an order. */
    public function quote(int $serviceId,int $quantity,string $maxUsd):array
    {
        if($serviceId<1||$quantity<0||$quantity>10000)throw new RuntimeException('PILOT_PARAMETERS_INVALID');
        $cap=$this->units($maxUsd);
        if($cap<1||$cap>10000*self::SCALE)throw new RuntimeException('PILOT_CAP_INVALID');
        $list=$this->request('services');$balance=$this->request('balance');
        if(!array_is_list($list)||count($list)>10000)throw new RuntimeException('CATALOG_INVALID');
        $selected=null;
        foreach($list as $row){
            if(!is_array($row)||!array_key_exists('service',$row))throw new RuntimeException('CATALOG_INVALID');
            if($this->qty($row['service'])===$serviceId){
                if($selected!==null)throw new RuntimeException('SERVICE_ID_DUPLICATED');
                $selected=$row;
            }
        }
        if(!$selected||($selected['type']??null)!=='Default')throw new RuntimeException('STANDARD_SERVICE_NOT_FOUND');
        if(($balance['currency']??null)!=='USD')throw new RuntimeException('USD_ACCOUNT_REQUIRED');
        if(array_key_exists('currency',$selected)&&$selected['currency']!=='USD')throw new RuntimeException('USD_SERVICE_REQUIRED');
        $min=$this->qty($selected['min']??null);$max=$this->qty($selected['max']??null);
        if($min>$max)throw new RuntimeException('SERVICE_PARAMETERS_INVALID');
        $effective=$quantity===0?$min:$quantity;
        if($effective<$min||$effective>$max||$effective>10000)throw new RuntimeException('PILOT_QUANTITY_OUTSIDE_LIMITS');
        $rate=$this->units($selected['rate']??null);$available=$this->units($balance['balance']??null);
        if($rate<1||$rate>10000*self::SCALE)throw new RuntimeException('PILOT_RATE_INVALID');
        // Owner-confirmed USD per 1000. Positive exact rate and ceil at 8 decimals.
        $estimated=intdiv($rate*$effective+999,1000);
        $quoteWithinCap=$estimated<=$cap;
        $balanceEnough=$available>=$estimated;
        $entireBalanceWithinCap=$available<=$cap;
        // Deliberately omit endpoint, API key, service ID/name, destination and raw response.
        return ['mode'=>'read_only_quote','base_currency'=>'USD','rate_basis_units'=>1000,
            'rate_usd_per_1000'=>$this->usd($rate),'minimum_quantity'=>$min,'maximum_quantity'=>$max,
            'preview_quantity'=>$effective,'estimated_debit_usd'=>$this->usd($estimated),'requested_cap_usd'=>$this->usd($cap),
            'quote_within_cap'=>$quoteWithinCap,'balance_sufficient'=>$balanceEnough,
            'entire_available_provider_balance_within_cap'=>$entireBalanceWithinCap,
            'funding_no_overdraft_still_requires_owner_verification'=>true,
            'live_order_enabled'=>false,'write_actions_available'=>false,'purchase_made'=>false];
    }
}
if(PHP_SAPI==='cli' && realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){
    try{
        // Five bounded private lines from the read-only wrapper. Never arguments or environment.
        $read=static function():string{$r=fgets(STDIN,1024);if($r===false||!str_ends_with($r,"\n"))throw new RuntimeException('INPUT_INVALID');return rtrim($r,"\r\n");};
        $endpoint=$read();$key=$read();$service=$read();$quantity=$read();$cap=$read();
        if(!preg_match('/^[1-9]\d{0,9}$/D',$service)||!preg_match('/^(0|[1-9]\d{0,4})$/D',$quantity))throw new RuntimeException('INPUT_INVALID');
        $quote=new PrivateOwnerQuote($endpoint,$key);unset($key,$endpoint);
        echo json_encode($quote->quote((int)$service,(int)$quantity,$cap),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
    }catch(Throwable $e){
        // The only details returned are our own narrow error codes, never external errors or PHP traces.
        $msg=$e->getMessage();
        echo json_encode(['mode'=>'read_only_quote','error'=>preg_match('/^[A-Z][A-Z_]{2,80}$/D',$msg)?$msg:'READ_ONLY_PREVIEW_FAILED','purchase_made'=>false],JSON_PRETTY_PRINT).PHP_EOL;
        exit(1);
    }
} elseif(PHP_SAPI!=='cli') { http_response_code(404); exit; }
