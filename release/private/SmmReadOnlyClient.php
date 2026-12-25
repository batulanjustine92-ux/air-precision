<?php
declare(strict_types=1);

/**
 * Owner CLI diagnostic only. Fixed documented JSON POST contract; no order,
 * refill, cancellation, mapping, wallet or database operations.
 */
final class SmmReadOnlyClient
{
    public const ENDPOINT = 'https://my.smmworld.org/api/v2';
    private const MAX_BYTES = 2097152;
    private const ACTIONS = ['balance', 'services'];
    private const STAGING = 'https://air-staging.suavetaps.xyz';

    public function __construct(private array $config, private ?Closure $fixture = null) {}

    private function sandbox(): bool
    {
        return ($this->config['mode'] ?? null) === 'sandbox' &&
            ($this->config['origin'] ?? null) === self::STAGING;
    }

    private function key(): string
    {
        $value=$this->config['smm_provider_api_key']??'';
        return is_string($value) && strlen($value)<=512 && !preg_match('/[\x00-\x20\x7f]/', $value) ? $value : '';
    }

    private function enabled(): bool
    {
        return $this->sandbox() && PHP_SAPI==='cli' &&
            ($this->config['smm_readonly_enabled']??false)===true;
    }

    public function status(): array
    {
        $allowed=($this->config['smm_provider_endpoint']??self::ENDPOINT)===self::ENDPOINT;
        return [
            'readonly_enabled'=>$this->enabled(),
            'endpoint_allowed'=>$allowed,
            'credentials_configured'=>$this->key()!=='',
            'curl_available'=>function_exists('curl_init'),
            'write_actions_enabled'=>false,
            'network_tested'=>false,
        ];
    }

    private function request(string $action): array
    {
        if (!in_array($action,self::ACTIONS,true)) throw new RuntimeException('ACTION_FORBIDDEN');
        if (!$this->enabled()) throw new RuntimeException('TRANSPORT_DISABLED');
        if (($this->config['smm_provider_endpoint']??self::ENDPOINT)!==self::ENDPOINT) {
            throw new RuntimeException('ENDPOINT_NOT_ALLOWED');
        }
        $key=$this->key();
        if ($key==='') throw new RuntimeException('MISSING_CREDENTIALS');
        // Only fixed reserved fields are sent. Never give a fixture a real key.
        $payload=['key'=>$this->fixture!==null?'FIXTURE_KEY_NOT_REAL':$key,'action'=>$action];
        $body=json_encode($payload,JSON_THROW_ON_ERROR);
        try {
            $result=$this->fixture!==null
                ? ($this->fixture)(self::ENDPOINT,$body,'application/json')
                : $this->curlPost($body);
        } catch(Throwable $e) {
            $allowed=['TIMEOUT','TRANSPORT_ERROR','UPSTREAM_HTTP_ERROR','RESPONSE_TOO_LARGE','CURL_UNAVAILABLE'];
            throw new RuntimeException($this->fixture===null && in_array($e->getMessage(),$allowed,true)?$e->getMessage():'TRANSPORT_ERROR');
        }
        if(!is_array($result)||!is_int($result['status']??null)||!is_int($result['errno']??null))throw new RuntimeException('INVALID_RESPONSE');
        if(($result['oversize']??false)===true)throw new RuntimeException('RESPONSE_TOO_LARGE');
        if($result['errno']!==0)throw new RuntimeException($result['errno']===28?'TIMEOUT':'TRANSPORT_ERROR');
        if($result['status']!==200)throw new RuntimeException('UPSTREAM_HTTP_ERROR');
        $raw=$result['body']??null;
        if(!is_string($raw)||$raw==='')throw new RuntimeException('INVALID_RESPONSE');
        if(strlen($raw)>self::MAX_BYTES)throw new RuntimeException('RESPONSE_TOO_LARGE');
        try{$decoded=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new RuntimeException('INVALID_RESPONSE');}
        if(!is_array($decoded))throw new RuntimeException('INVALID_RESPONSE');
        if(array_key_exists('error',$decoded))throw new RuntimeException('UPSTREAM_REJECTED');
        // The provider should never echo credentials, including escaped JSON.
        if($this->containsCredential($decoded,$key)||$this->containsCredential($decoded,$payload['key']))throw new RuntimeException('INVALID_RESPONSE');
        return $decoded;
    }

    private function containsCredential(mixed $value,string $key):bool
    {
        if(is_string($value))return str_contains($value,$key);
        if(is_array($value))foreach($value as $k=>$v){
            if((is_string($k)&&str_contains($k,$key))||$this->containsCredential($v,$key))return true;
        }
        return false;
    }

    private function curlPost(string $body): array
    {
        if(!function_exists('curl_init'))throw new RuntimeException('CURL_UNAVAILABLE');
        $ch=curl_init(self::ENDPOINT);if($ch===false)throw new RuntimeException('TRANSPORT_ERROR');
        $response='';$oversize=false;
        $opts=[
            CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','Accept: application/json'],
            CURLOPT_RETURNTRANSFER=>false,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>10,
            CURLOPT_PROXY=>'',
            CURLOPT_WRITEFUNCTION=>static function($handle,string $chunk)use(&$response,&$oversize):int{
                if(strlen($response)+strlen($chunk)>self::MAX_BYTES){$oversize=true;return 0;}
                $response.=$chunk;return strlen($chunk);
            },
        ];
        if(defined('CURLOPT_PROTOCOLS_STR'))$opts[constant('CURLOPT_PROTOCOLS_STR')]='HTTPS';
        else $opts[CURLOPT_PROTOCOLS]=CURLPROTO_HTTPS;
        try{
            if(!curl_setopt_array($ch,$opts))throw new RuntimeException('TRANSPORT_ERROR');
            $ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);$errno=curl_errno($ch);
            return ['status'=>$status,'errno'=>$ok===false&&$errno===0?-1:$errno,'oversize'=>$oversize,'body'=>$response];
        }finally{curl_close($ch);}
    }

    private function decimal(mixed $v): string
    {
        if((!is_string($v)&&!is_int($v))||!preg_match('/^\d{1,12}(?:\.\d{1,12})?$/D',(string)$v))throw new RuntimeException('INVALID_RESPONSE');
        return (string)$v;
    }

    private function quantity(mixed $v): int
    {
        if((!is_int($v)&&!is_string($v))||!preg_match('/^[1-9]\d{0,9}$/D',(string)$v)||(int)$v>2147483647)throw new RuntimeException('INVALID_RESPONSE');
        return (int)$v;
    }

    private function shortText(mixed $v,int $max): string
    {
        if(!is_string($v)||$v===''||strlen($v)>$max||preg_match('/[\x00-\x1f\x7f]/',$v))throw new RuntimeException('INVALID_RESPONSE');
        return $v;
    }

    public function fetchBalance(): array
    {
        $data=$this->request('balance');
        $currency=$data['currency']??null;
        if(!is_string($currency)||!preg_match('/^[A-Za-z]{3}$/D',$currency))throw new RuntimeException('INVALID_RESPONSE');
        return ['balance'=>$this->decimal($data['balance']??null),'currency'=>strtoupper($currency)];
    }

    public function fetchServices(): array
    {
        $data=$this->request('services');
        if(!array_is_list($data)||count($data)>5000)throw new RuntimeException('INVALID_RESPONSE');
        $out=[];$ids=[];
        foreach($data as $row){
            if(!is_array($row))throw new RuntimeException('INVALID_RESPONSE');
            $id=$this->quantity($row['service']??null);$min=$this->quantity($row['min']??null);$max=$this->quantity($row['max']??null);
            if(isset($ids[$id])||$max<$min)throw new RuntimeException('INVALID_RESPONSE');
            if(!is_bool($row['refill']??null)||!is_bool($row['cancel']??null))throw new RuntimeException('INVALID_RESPONSE');
            $ids[$id]=true;
            $out[]=['service'=>$id,'name'=>$this->shortText($row['name']??null,512),
                'type'=>$this->shortText($row['type']??null,80),'category'=>$this->shortText($row['category']??null,256),
                'rate'=>$this->decimal($row['rate']??null),'min'=>$min,'max'=>$max,
                'refill'=>$row['refill'],'cancel'=>$row['cancel']];
        }
        return $out;
    }
}
