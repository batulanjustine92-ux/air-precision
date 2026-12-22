<?php
declare(strict_types=1);
/** Optional Ari-only completion service. No credentials, conversations or personal records are sent. */
trait AirAriGroq {
    private const ARI_GROQ_URL='https://api.groq.com/openai/v1/chat/completions';
    private const ARI_GROQ_MODEL='openai/gpt-oss-20b';
    private const ARI_GROQ_INTENTS=['getting_started','creative_brief','delivery_insights'];
    private function ariDeploymentAllowed():bool{
        $mode=$this->config['mode']??null;
        if($mode==='production')return ($this->config['owner_approved']??false)===true;
        return $mode==='sandbox'&&($this->config['origin']??null)==='https://air-staging.suavetaps.xyz'&&($this->config['ari_groq']['allow_sandbox']??false)===true;
    }
    public function ariAiReady():bool{
        $c=$this->config['ari_groq']??[];
        if(!is_array($c)||($c['enabled']??false)!==true||!is_string($c['api_key']??null)||!preg_match('/^gsk_[A-Za-z0-9_-]{16,160}$/D',$c['api_key']))return false;
        // The production HTTP entry never supplies an injected transport; explicit sandbox fixture tests may.
        if($this->ariTransport!==null&&($this->config['mode']??null)==='sandbox')return true;
        return $this->ariDeploymentAllowed()&&($this->ariTransport!==null||function_exists('curl_init'));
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
        $c=$this->config['ari_groq'];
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
