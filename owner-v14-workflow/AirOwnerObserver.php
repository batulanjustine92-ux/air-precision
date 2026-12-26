<?php
declare(strict_types=1);

/**
 * Owner-only private evidence reader for the installed hourly observer.
 * Reads exactly two bounded, permission-checked files. No credential access,
 * provider transport, customer catalog/price change, checkout or dispatch.
 */
final class AirOwnerObserver {
    private const MAX_BYTES=12000000;
    private const FRESH_SECONDS=7200; // two missed hourly windows
    private const STATUSES=['pending','processing','in progress','completed','partial','canceled','cancelled','failed'];
    public static function privateHome(array $config):?string {
        // Never expose live observer data through production or an arbitrary host.
        if(($config['mode']??null)!=='sandbox'||($config['origin']??null)!=='https://air-staging.suavetaps.xyz')
            return null;
        $private=realpath(__DIR__);
        if(!is_string($private)||!str_ends_with($private,'/domains/air-staging.suavetaps.xyz/air-private'))
            return null;
        return dirname($private,3);
    }
    public static function forApp(array $config):array {
        $home=self::privateHome($config);
        return $home===null?self::empty((($config['mode']??null)==='sandbox'&&($config['origin']??null)==='https://air-staging.suavetaps.xyz')?'unavailable':'disabled'):self::summary($home.'/.air-readonly-observer-v1',time());
    }
    private static function empty(string $state):array {
        return ['state'=>$state,'read_only'=>true,'customer_dispatch_enabled'=>false,'customer_import_enabled'=>false,
            'catalog'=>null,'pilot'=>null,'cron_schedule_verified_by_app'=>false];
    }
    private static function read(string $dir,string $name):?array {
        if(!in_array($name,['catalog.json','status.json'],true))return null;
        $path=$dir.'/'.$name;
        if(!is_file($path)||is_link($path)||realpath($path)!==$path||(@fileperms($path)&0777)!==0600||
            @fileowner($path)!==@fileowner($dir))return null;
        $f=@fopen($path,'rb'); if($f===false)return null;
        try {
            $st=fstat($f);
            if(!$st||($st['mode']&0777)!==0600||($st['mode']&0170000)!==0100000||$st['uid']!==@fileowner($dir)||
                $st['size']<2||$st['size']>self::MAX_BYTES)return null;
            $raw=stream_get_contents($f,self::MAX_BYTES+1);
            if(!is_string($raw)||strlen($raw)>self::MAX_BYTES)return null;
            $v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
            return is_array($v)?$v:null;
        }catch(Throwable){return null;}finally{fclose($f);}
    }
    private static function timestamp(mixed $v,int $now):?int {
        // Observer emits gmdate('c'), with explicit UTC offset; invalid/future times cannot be fresh.
        if(!is_string($v)||!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\+00:00|Z)$/D',$v))return null;
        try {
            $dt=new DateTimeImmutable($v);
            if($dt->format('Y-m-d\TH:i:s')!==substr($v,0,19))return null;
            $t=$dt->getTimestamp();return $t>0&&$t<=$now+300?$t:null;
        }catch(Throwable){return null;}
    }
    private static function utc(?int $t):?string{return $t===null?null:gmdate('Y-m-d\TH:i:s\Z',$t);}
    private static function decimal(mixed $v):?string{
        return is_string($v)&&preg_match('/^(0|[1-9]\d{0,6})\.\d{8}$/D',$v)?$v:null;
    }
    private static function countSafe(mixed $v,int $max):?int{return is_int($v)&&$v>=0&&$v<=$max?$v:null;}
    private static function listCount(mixed $v,int $max=10000):?int{return is_array($v)&&array_is_list($v)&&count($v)<=$max?count($v):null;}
    private static function catalog(?array $state,int $now):?array{
        if($state===null)return null;
        $v=$state['last_valid']??null;
        if(!is_array($v)||($v['base_currency']??null)!=='USD')return null;
        $services=$v['services']??null;$n=self::listCount($services);
        if($n===null||$n<1)return null;
        $nonstandard=self::countSafe($v['nonstandard_rate_basis_unverified']??null,$n);
        $balance=self::decimal($v['balance_usd']??null);
        $success=self::timestamp($state['last_success_utc']??null,$now);
        $checked=self::timestamp($state['last_checked_utc']??null,$now);
        $failures=self::countSafe($state['failure_count']??null,1000000);
        if($nonstandard===null||$balance===null||$success===null||$checked===null||$checked<$success||$failures===null)return null;
        // Count only expected normalized fields; do not expose raw provider rows, labels or IDs.
        $seen=[];$countUnknown=0;
        foreach($services as $r){
            if(!is_array($r)||!is_int($r['service_id']??null)||$r['service_id']<1||isset($seen[$r['service_id']])||
                !array_key_exists('rate_basis_units',$r)||!in_array($r['rate_basis_units'],[1000,null],true)||
                self::decimal($r['reported_rate_usd']??null)===null)return null;
            $seen[$r['service_id']]=true;if($r['rate_basis_units']===null)$countUnknown++;
        }
        if($countUnknown!==$nonstandard)return null;
        $age=max(0,$now-$success);
        $fresh=$age<=self::FRESH_SECONDS&&$failures===0&&($state['freshness']??null)==='valid';
        $delta=null;$d=$state['last_change']??null;
        if(is_array($d)&&is_bool($d['baseline_exists']??null)){
            $date=self::timestamp($d['observed_at_utc']??null,$now);
            $added=self::listCount($d['added_ids']??null);$removed=self::listCount($d['removed_ids']??null);$changed=self::listCount($d['changed']??null);
            if($date!==null&&$date<=$success&&$added!==null&&$removed!==null&&$changed!==null)
                $delta=['observed_at_utc'=>self::utc($date),'baseline_created'=>!$d['baseline_exists'],'added'=>$added,'removed'=>$removed,'changed'=>$changed];
        }
        return ['freshness'=>$fresh?'fresh':'stale','last_success_utc'=>self::utc($success),'last_checked_utc'=>self::utc($checked),
            'age_seconds'=>$age,'consecutive_failures'=>$failures,'service_count'=>$n,'standard_basis_classified'=>$n-$nonstandard,
            'nonstandard_basis_unverified'=>$nonstandard,'observed_balance_usd'=>$balance,'latest_nonempty_delta'=>$delta,
            'is_full_audit_history'=>false];
    }
    private static function pilot(?array $state,int $now):?array{
        $v=$state['last_valid']??null;
        if(!is_array($v)||!in_array($v['provider_status']??null,self::STATUSES,true)||($v['currency']??null)!=='USD'||
            ($v['new_order_placed']??null)!==false||($v['write_actions_available']??null)!==false)return null;
        $date=self::timestamp($v['observed_at_utc']??null,$now);
        $charge=self::decimal($v['charge_usd']??null);
        $remains=self::countSafe($v['remains']??null,999999999999);
        $complete=($v['provider_status']==='completed'&&$remains===0&&($v['provider_reports_completed_with_zero_remaining']??null)===true);
        if($date===null||$charge===null)return null;
        return ['provider_reported_status'=>$v['provider_status'],'observed_at_utc'=>self::utc($date),'remaining'=>$remains,
            'observed_charge_usd'=>$charge,'provider_reported_completion'=>$complete,
            'balance_observed'=>($v['balance_observed']??null)===true,'final_settlement_verified'=>false,
            'independent_fulfillment_verified'=>false,'automated_customer_dispatch'=>false];
    }
    private static function isPrivateDir(string $dir):bool{
        return str_ends_with($dir,'/.air-readonly-observer-v1')&&is_dir($dir)&&!is_link($dir)&&
            realpath($dir)===$dir&&(@fileperms($dir)&0777)===0700;
    }
    // Server-side evidence only. Review API constructs an explicitly bounded response.
    public static function catalogEvidence(string $dir,int $now):?array{
        if(!self::isPrivateDir($dir))return null;
        $state=self::read($dir,'catalog.json');
        $summary=self::catalog($state,$now);
        return $summary===null?null:['state'=>$state,'summary'=>$summary];
    }
    public static function summary(string $dir,int $now):array{
        if(!self::isPrivateDir($dir))return self::empty('unavailable');
        $catalog=self::catalog(self::read($dir,'catalog.json'),$now);
        $pilot=self::pilot(self::read($dir,'status.json'),$now);
        $out=self::empty($catalog===null?'unavailable':$catalog['freshness']);
        $out['catalog']=$catalog;$out['pilot']=$pilot;
        return $out;
    }
}
