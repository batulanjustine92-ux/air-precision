<?php
declare(strict_types=1);
/** Fixed private sidecar. An existing invalid/disabled sidecar masks legacy configuration. */
final class AirAriGroqSecret {
    public const FILE='ari-groq.secret.json';
    public const DISABLED=['enabled'=>false,'allow_sandbox'=>false,'api_key'=>''];
    public static function validKey(mixed $key):bool{return is_string($key)&&preg_match('/^gsk_[A-Za-z0-9_-]{16,160}$/D',$key)===1;}
    public static function deploymentAllowed(array $config,array $ari):bool{
        $mode=$config['mode']??null;
        if($mode==='production')return ($config['owner_approved']??false)===true;
        return $mode==='sandbox'&&($config['origin']??null)==='https://air-staging.suavetaps.xyz'&&($ari['allow_sandbox']??false)===true;
    }
    private static function safeDir(string $dir):bool{
        $p=@fileperms($dir);return is_dir($dir)&&$p!==false&&($p&0022)===0;
    }
    public static function read(string $dir):?array{
        $path=rtrim($dir,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.self::FILE;clearstatcache(true,$path);
        if(is_link($path))return self::DISABLED;
        if(!file_exists($path))return null;
        $p=@fileperms($path);$size=@filesize($path);
        if(!self::safeDir($dir)||!is_file($path)||$p===false||($p&0777)!==0600||$size===false||$size<2||$size>512)return self::DISABLED;
        $raw=@file_get_contents($path,false,null,0,513);if(!is_string($raw)||strlen($raw)>512)return self::DISABLED;
        try{$v=json_decode($raw,true,4,JSON_THROW_ON_ERROR);}catch(Throwable $e){return self::DISABLED;}
        if(!is_array($v)||count($v)!==3||!is_bool($v['enabled']??null)||!is_bool($v['allow_sandbox']??null)||!is_string($v['api_key']??null))return self::DISABLED;
        return $v['enabled']&&self::validKey($v['api_key'])?$v:self::DISABLED;
    }
    public static function effective(array $config,string $dir):array{
        $sidecar=self::read($dir);if($sidecar!==null)return $sidecar;
        return is_array($config['ari_groq']??null)?$config['ari_groq']:self::DISABLED;
    }
    /** Only the private CLI calls mutation. No shell or network requests. */
    public static function store(string $dir,array $config,bool $enable,string $key=''):void{
        if(!self::safeDir($dir))throw new RuntimeException('Private directory is missing or writable by other accounts.');
        $candidate=self::DISABLED;
        if($enable){
            $candidate=['enabled'=>true,'allow_sandbox'=>($config['mode']??null)==='sandbox','api_key'=>$key];
            if(!self::validKey($key))throw new RuntimeException('Invalid Groq key format.');
            if(!self::deploymentAllowed($config,$candidate))throw new RuntimeException('Activation is not allowed on this host or release mode.');
        }
        $path=rtrim($dir,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.self::FILE;
        if(is_link($path)||file_exists($path)&&!is_file($path))throw new RuntimeException('Refusing unsafe sidecar path.');
        $oldMask=umask(0077);$temp=null;$fp=null;
        try{
            $temp=$dir.DIRECTORY_SEPARATOR.'.ari-groq-'.bin2hex(random_bytes(12)).'.tmp';
            $fp=@fopen($temp,'x+b');if(!is_resource($fp)||!@chmod($temp,0600))throw new RuntimeException('Private sidecar could not be created.');
            $encoded=json_encode($candidate,JSON_THROW_ON_ERROR)."\n";
            if(@fwrite($fp,$encoded)!==strlen($encoded)||!@fflush($fp))throw new RuntimeException('Private sidecar write failed.');
            fclose($fp);$fp=null;
            if(is_link($path)||!@rename($temp,$path))throw new RuntimeException('Private sidecar replacement failed.');
            $temp=null;
        }finally{
            if(is_resource($fp))fclose($fp);
            if($temp!==null&&is_file($temp))@unlink($temp);
            umask($oldMask);
        }
    }
    public static function status(array $config,string $dir):array{
        $ari=self::effective($config,$dir);$keyOk=self::validKey($ari['api_key']??null);
        $enabled=($ari['enabled']??false)===true;$host=self::deploymentAllowed($config,$ari);$curl=function_exists('curl_init');
        return ['enabled'=>$enabled,'valid_key_format'=>$keyOk,'allowed_host'=>$host,'curl_available'=>$curl,'ready'=>$enabled&&$keyOk&&$host&&$curl,'key_source'=>self::read($dir)!==null?'private sidecar':'legacy configuration','network_tested'=>false];
    }
}

/** Optional Ari-only completion service. No credentials, conversations or personal records are sent. */
trait AirAriGroq {
    private const ARI_GROQ_URL='https://api.groq.com/openai/v1/chat/completions';
    private const ARI_GROQ_MODEL='openai/gpt-oss-20b';
    private const ARI_GROQ_INTENTS=['getting_started','creative_brief','delivery_insights'];
    private function ariResolvedConfig():array{
        // Test-only injected transports use their isolated fixture config, never a live host sidecar.
        if($this->ariTransport!==null)return is_array($this->config['ari_groq']??null)?$this->config['ari_groq']:AirAriGroqSecret::DISABLED;
        return AirAriGroqSecret::effective($this->config,__DIR__);
    }
    private function ariDeploymentAllowed(?array $ari=null):bool{return AirAriGroqSecret::deploymentAllowed($this->config,$ari??$this->ariResolvedConfig());}
    public function ariAiReady():bool{
        $c=$this->ariResolvedConfig();
        if(($c['enabled']??false)!==true||!AirAriGroqSecret::validKey($c['api_key']??null))return false;
        if($this->ariTransport!==null&&($this->config['mode']??null)==='sandbox')return true;
        return $this->ariDeploymentAllowed($c)&&($this->ariTransport!==null||function_exists('curl_init'));
    }
    private function ariQuota(int $uid):bool{
        // Four persistent hashed counters. Consume every attempted provider request, including failures.
        $rules=[['ari-user-minute',(string)$uid,2,60],['ari-user-day',(string)$uid,6,86400],['ari-global-minute','all',4,60],['ari-global-day','all',40,86400]];
        return $this->txn(function()use($rules){
            $n=time();$updates=[];
            foreach($rules as [$bucket,$key,$max,$seconds]){
                $k=hash('sha256',$bucket.'|'.$key);$r=$this->row('SELECT count,window FROM throttles WHERE key=?',[$k]);
                $expired=!$r||(int)$r['window']+$seconds<=$n;$count=$expired?1:(int)$r['count']+1;$window=$expired?$n:(int)$r['window'];
                if($count>$max)return false;
                $updates[]=[$k,$count,$window];
            }
            foreach($updates as $row)$this->write('INSERT INTO throttles(key,count,window) VALUES(?,?,?) ON CONFLICT(key) DO UPDATE SET count=excluded.count,window=excluded.window',$row);
            return true;
        });
    }
    private function ariFacts(string $intent):?array{
        if($intent==='getting_started')return ['goal'=>'Help someone understand how to order original creative work.','facts'=>['Browse the genuine creative services catalog for scope and estimated price.','Choose a service, describe the work, review the estimate and confirm the order.','Orders can be tracked from the Orders screen.','No order is placed by this assistant.']];
        if($intent==='creative_brief')return ['goal'=>'Offer practical tips for a clear, non-confidential creative brief.','facts'=>['Describe the goal, intended audience, desired tone and deliverable.','Mention any format constraints without sharing credentials or confidential data.','The customer should review instructions and the estimate before confirming.']];
        // Only publicly offered analytics; suppress small cohorts and strip every identifier/name/price.
        if((int)($this->settings()['public_catalog']??0)!==1)return null;
        $publicIds=array_fill_keys(array_map(fn($r)=>(int)$r['id'],$this->organizedServices(true)),true);
        $snap=$this->insights(true);$rows=[];
        foreach($snap['services'] as $s){
            if(!isset($publicIds[(int)$s['id']])||$s['median_minutes']===null||(int)$s['completed_count']<5)continue;
            // Existing insights enforces at least 3 customers; stricter provider sharing requires 5 distinct customers.
            $cohort=$this->row("SELECT COUNT(DISTINCT r.user_id) AS n FROM requests r JOIN
              (SELECT request_id,MIN(created_at) AS delivered FROM request_events WHERE kind='delivered' GROUP BY request_id) e ON e.request_id=r.id
              WHERE r.service_id=? AND r.state='complete' AND e.delivered>=datetime('now','-30 days') AND e.delivered<=CURRENT_TIMESTAMP AND e.delivered>=r.created_at",[(int)$s['id']]);
            if((int)($cohort['n']??0)<5)continue;
            $rows[]=['completed_count'=>min(1000,(int)$s['completed_count']),'median_minutes'=>min(43200,max(1,(int)round((float)$s['median_minutes'])))];
            if(count($rows)>=3)break;
        }
        if(!$rows)return null;
        return ['goal'=>'Explain how anonymous measured delivery history can help compare creative services without making a guarantee.','facts'=>[($this->config['mode']??null)==='sandbox'?'Fictional staging analytics, not real customer measurements.':'Measured public creative delivery history.','Thirty-day window. Each included anonymous service has at least five completed orders from five distinct customers.','First delivery median is historical, not a promise; scope and availability vary.','Ari’s local panel displays current named service recommendations.'],'anonymous_aggregates'=>$rows];
    }
    private function ariGroqRequest(array $facts):?string{
        $c=$this->ariResolvedConfig();
        // Recheck enablement immediately before the external request; a removed key fails closed.
        if(($c['enabled']??false)!==true||!AirAriGroqSecret::validKey($c['api_key']??null)||($this->ariTransport===null&&!$this->ariDeploymentAllowed($c)))return null;
        $payload=['model'=>self::ARI_GROQ_MODEL,'messages'=>[
            ['role'=>'system','content'=>'You are Ari, a friendly brief guide to genuine creative services. Answer only the supplied generic goal and facts. Use at most two concise plain-text sentences. Do not add details, numbers, names, order status, links, markdown, financial or other commitments. Avoid guarantees, speculation and instructions to buy artificial engagement. Never request private data, secrets or credentials. No tools.'],
            ['role'=>'user','content'=>json_encode($facts,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)]
        ],'temperature'=>0.2,'max_completion_tokens'=>224,'reasoning_effort'=>'low','include_reasoning'=>false,'stream'=>false];
        try{
            $encoded=json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
            if(strlen($encoded)>4096)return null;
            if($this->ariTransport!==null){$r=($this->ariTransport)(self::ARI_GROQ_URL,$c['api_key'],$encoded);if(!is_array($r)||($r['status']??0)!==200||!is_string($r['body']??null)||strlen($r['body'])>32768)return null;$raw=$r['body'];}
            else{
                $ch=curl_init(self::ARI_GROQ_URL);if($ch===false)return null;$raw='';
                try{
                    if(!curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$encoded,CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$c['api_key']],
                      CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT_MS=>2000,CURLOPT_TIMEOUT_MS=>6500,
                      CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HEADER=>false,CURLOPT_RETURNTRANSFER=>false,CURLOPT_WRITEFUNCTION=>function($h,string $chunk)use(&$raw){if(strlen($raw)+strlen($chunk)>32768)return 0;$raw.=$chunk;return strlen($chunk);}] ))return null;
                    if(curl_exec($ch)===false||(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE)!==200)return null;
                }finally{curl_close($ch);}
            }
            $d=json_decode($raw,true,12,JSON_THROW_ON_ERROR);$choice=$d['choices'][0]??null;$message=$choice['message']??null;
            if(!is_array($message)||($choice['finish_reason']??null)!=='stop'||isset($message['tool_calls'])||isset($message['function_call'])||!is_string($message['content']??null))return null;
            $answer=trim($message['content']);
            if(strlen($answer)<8||strlen($answer)>560||!preg_match('//u',$answer)||preg_match('/[\x00-\x1F\x7F]|https?:|www\.|<|>|@|\d|(?:guaranteed|password|credential|artificial engagement|buy followers)/iu',$answer))return null;
            return $answer;
        }catch(Throwable $e){return null;} // Never log provider bodies, keys, diagnostics or prompts.
    }
    public function ariAi(string $action,array $p,array $u):array{
        if($action==='ari_ai_status'){$this->owner($u);return ['ready'=>$this->ariAiReady(),'model'=>self::ARI_GROQ_MODEL,'limits'=>['per_user_minute'=>2,'per_user_day'=>6,'global_minute'=>4,'global_day'=>40]];}
        if($action!=='ari_ai_ask')throw new AirError('Unknown Ari action',404);
        if(array_diff(array_keys($p),['action','intent','consent'])||($p['consent']??null)!==true)throw new AirError('Choose an approved AI topic and consent to send only generic facts.');
        $intent=$this->select($p,'intent',self::ARI_GROQ_INTENTS);
        if(!$this->ariAiReady())return ['source'=>'local','reason'=>'disabled'];
        $facts=$this->ariFacts($intent);if($facts===null)return ['source'=>'local','reason'=>'insufficient_history'];
        if(!$this->ariQuota((int)$u['id']))return ['source'=>'local','reason'=>'rate_limit'];
        $answer=$this->ariGroqRequest($facts);
        return $answer===null?['source'=>'local','reason'=>'unavailable']:['source'=>'groq','text'=>$answer];
    }
}
