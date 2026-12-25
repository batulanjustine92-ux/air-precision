<?php
declare(strict_types=1);

/**
 * AIR private READ-ONLY catalog and balance evidence. No order, refund, balance write,
 * catalog import, credential storage or web route. Only services and balance
 * JSON POST actions, as in the previously verified read-only reference contract.
 */
final class PrivateCatalogReader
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
        if(!is_array($v)||array_key_exists('error',$v)||$this->containsSecret($v,$this->key)||$this->containsSecret($v,self::DUMMY)||$this->containsSecret($v,$this->endpoint))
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


    /** Private evidence only; no imports or price changes. */
    public function snapshot():array {
        $list=$this->request('services');
        $balance=$this->request('balance');
        if(!array_is_list($list)||count($list)<1||count($list)>10000)throw new RuntimeException('CATALOG_INVALID');
        if(($balance['currency']??null)!=='USD')throw new RuntimeException('USD_ACCOUNT_REQUIRED');
        $available=$this->usd($this->units($balance['balance']??null));
        $rows=[];$unsupported=0;
        foreach($list as $row){
            if(!is_array($row))throw new RuntimeException('CATALOG_INVALID');
            $id=$this->qty($row['service']??null);
            if(isset($rows[$id]))throw new RuntimeException('SERVICE_ID_DUPLICATED');
            $type=$this->label($row['type']??null,120);
            $name=$this->label($row['name']??null,2048);
            $category=$this->label($row['category']??null,512);
            $currency=$row['currency']??'USD';
            // Strict rates, even if service type has a different billing basis.
            if($currency!=='USD')throw new RuntimeException('USD_SERVICE_REQUIRED');
            $rate=$this->usd($this->units($row['rate']??null));
            $min=$this->qty($row['min']??null);$max=$this->qty($row['max']??null);
            if($min>$max)throw new RuntimeException('SERVICE_PARAMETERS_INVALID');
            $standard=$type==='Default'; if(!$standard)$unsupported++;
            $rows[$id]=['service_id'=>$id,'name'=>$name,'category'=>$category,'type'=>$type,
                'reported_rate_usd'=>$rate,'rate_basis_units'=>$standard?1000:null,
                'min'=>$min,'max'=>$max,'refill'=>$this->flag($row['refill']??null),
                'cancel'=>$this->flag($row['cancel']??null)];
        }
        ksort($rows,SORT_NUMERIC);
        return ['observed_at_utc'=>gmdate('c'),'base_currency'=>'USD','balance_usd'=>$available,
            'nonstandard_rate_basis_unverified'=>$unsupported,'services'=>array_values($rows)];
    }
    private function label(mixed $v,int $max):string{
        if(!is_string($v)||trim($v)===''||strlen($v)>$max||preg_match('/[\x00-\x1f\x7f]/',$v))
            throw new RuntimeException('CATALOG_TEXT_INVALID');
        return $v;
    }
    private function flag(mixed $v):?bool{
        if($v===null)return null;
        if(in_array($v,[true,1,'1','true'],true))return true;
        if(in_array($v,[false,0,'0','false'],true))return false;
        throw new RuntimeException('CATALOG_FLAG_INVALID');
    }
}
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
