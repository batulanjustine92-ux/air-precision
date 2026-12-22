<?php
declare(strict_types=1);
trait AirAdminRewards {
    private function rewardsSandbox():void {if(($this->config['mode']??'')!=='sandbox')throw new AirError('Sample promotional credits are disabled outside sandbox',403);}
    private function rewardsCustomer(array $u):void {
        if($u['role']!=='customer'||!str_ends_with($u['email'],'.test'))throw new AirError('Fictional customer account required',403);
    }
    private function rewardCode(array $p):string{
        $code=strtoupper($this->value($p,'code',5,24));
        if(!preg_match('/^[A-Z0-9-]{5,24}$/D',$code))throw new AirError('Use 5–24 letters, numbers or hyphens');
        return $code;
    }
    private function rewardExpiry(array $p):string{
        $d=$this->value($p,'expires_at',10,10);$dt=DateTimeImmutable::createFromFormat('!Y-m-d',$d,new DateTimeZone('UTC'));
        if(!$dt||$dt->format('Y-m-d')!==$d||$d<gmdate('Y-m-d')||$d>gmdate('Y-m-d',time()+366*86400))throw new AirError('Choose today through one year from now');
        return $d.' 23:59:59';
    }
    public function adminRewards(string $action,array $p,array $u):array {
        $this->rewardsSandbox();$uid=(int)$u['id'];
        if(str_starts_with($action,'adm_rewards_'))$this->owner($u);else $this->rewardsCustomer($u);
        if($action==='adm_rewards_list'){
            $c=$this->adminWindow($p,'coupons','air_coupons c','c.*,(SELECT COUNT(*) FROM air_coupon_claims q WHERE q.coupon_id=c.id) AS redeemed','c.id DESC',['c.code','CAST(c.id AS TEXT)']);
            $r=$this->adminWindow($p,'referrals','air_referrals r JOIN users a ON a.id=r.referrer_id JOIN users b ON b.id=r.customer_id',"r.*,a.name AS referrer_name,b.name AS customer_name,EXISTS(SELECT 1 FROM requests o WHERE o.user_id=r.customer_id AND o.state='complete') AS completed",'r.id DESC',['a.name','b.name','r.state','CAST(r.id AS TEXT)']);
            return ['coupons'=>$c['rows'],'referrals'=>$r['rows'],'windows'=>['coupons'=>$c['meta'],'referrals'=>$r['meta']]];
        }
        if($action==='adm_rewards_create'){
            $code=$this->rewardCode($p);$amount=$this->num($p,'amount',100,100000);$limit=$this->num($p,'usage_limit',1,1000);$exp=$this->rewardExpiry($p);
            return $this->txn(function()use($code,$amount,$limit,$exp,$uid){
                if($this->row('SELECT id FROM air_coupons WHERE code=?',[$code]))throw new AirError('Code already exists',409);
                $this->write('INSERT INTO air_coupons(code,amount,usage_limit,expires_at,actor_id) VALUES(?,?,?,?,?)',[$code,$amount,$limit,$exp,$uid]);$id=$this->id();$this->log($uid,'coupon:create','coupon',$id);return ['ok'=>true,'id'=>$id];
            });
        }
        if($action==='adm_rewards_toggle'){
            $id=$this->num($p,'id',1,PHP_INT_MAX);$enabled=$this->num($p,'enabled',0,1);
            return $this->txn(function()use($id,$enabled,$uid){$c=$this->row('SELECT * FROM air_coupons WHERE id=?',[$id]);if(!$c)throw new AirError('Code not found',404);if((int)$c['enabled']===$enabled)return ['ok'=>true];if($enabled&&$c['expires_at']<gmdate('Y-m-d H:i:s'))throw new AirError('Code expired',409);$this->write('UPDATE air_coupons SET enabled=? WHERE id=?',[$enabled,$id]);$this->log($uid,'coupon:'.($enabled?'enable':'disable'),'coupon',$id);return ['ok'=>true];});
        }
        if($action==='rewards_redeem'){
            $code=$this->rewardCode($p);$this->throttle('coupon',(string)$uid,10,300);
            return $this->txn(function()use($uid,$code){
                $c=$this->row('SELECT * FROM air_coupons WHERE code=?',[$code]);if(!$c)throw new AirError('Code unavailable',404);$id=(int)$c['id'];
                if($this->row('SELECT id FROM air_coupon_claims WHERE coupon_id=? AND user_id=?',[$id,$uid]))return ['ok'=>true,'message'=>'Sample code already redeemed; no duplicate credit.'];
                if(!(int)$c['enabled']||$c['expires_at']<gmdate('Y-m-d H:i:s')||(int)$this->row('SELECT COUNT(*) n FROM air_coupon_claims WHERE coupon_id=?',[$id])['n']>=(int)$c['usage_limit'])throw new AirError('Code unavailable',409);
                $this->write('INSERT INTO air_coupon_claims(coupon_id,user_id,amount) VALUES(?,?,?)',[$id,$uid,(int)$c['amount']]);$claim=$this->id();$this->write("INSERT INTO ledger(user_id,kind,amount,reference) VALUES(?,'sandbox_credit',?,?)",[$uid,(int)$c['amount'],'coupon:'.$claim]);$this->log($uid,'coupon:redeem','coupon',$id);return ['ok'=>true,'message'=>'Sample promotional credit added.'];
            });
        }
        if($action==='rewards_status'){
            return ['code'=>$this->row('SELECT code FROM air_referral_codes WHERE user_id=?',[$uid])['code']??null,'attributed'=>$this->row('SELECT state FROM air_referrals WHERE customer_id=?',[$uid])['state']??null,'referrals'=>$this->rows('SELECT state,COUNT(*) AS count,SUM(reward) AS reward FROM air_referrals WHERE referrer_id=? GROUP BY state',[$uid]),'claims'=>$this->rows('SELECT c.code,q.amount,q.created_at FROM air_coupon_claims q JOIN air_coupons c ON c.id=q.coupon_id WHERE q.user_id=? ORDER BY q.id DESC LIMIT 30',[$uid])];
        }
        if($action==='rewards_code'){
            return $this->txn(function()use($uid){$row=$this->row('SELECT code FROM air_referral_codes WHERE user_id=?',[$uid]);if($row)return ['ok'=>true,'code'=>$row['code']];$code='AIR-'.strtoupper(bin2hex(random_bytes(8)));$this->write('INSERT INTO air_referral_codes(user_id,code) VALUES(?,?)',[$uid,$code]);$this->log($uid,'referral:code','user',$uid);return ['ok'=>true,'code'=>$code];});
        }
        if($action==='rewards_attribute'){
            $code=$this->rewardCode($p);$this->throttle('referral',(string)$uid,10,300);
            return $this->txn(function()use($uid,$code){
                $r=$this->row("SELECT c.user_id FROM air_referral_codes c JOIN users u ON u.id=c.user_id WHERE c.code=? AND u.active=1 AND u.role='customer' AND u.verified_at IS NOT NULL",[$code]);
                if(!$r||(int)$r['user_id']===$uid)throw new AirError('Referral unavailable',409);
                $existing=$this->row('SELECT referrer_id FROM air_referrals WHERE customer_id=?',[$uid]);if($existing){if((int)$existing['referrer_id']===(int)$r['user_id'])return ['ok'=>true,'message'=>'Referral already recorded.'];throw new AirError('Existing referral cannot be changed',409);}
                if($this->row('SELECT id FROM requests WHERE user_id=? LIMIT 1',[$uid]))throw new AirError('Referral must be recorded before the first order',409);
                $this->write('INSERT INTO air_referrals(referrer_id,customer_id) VALUES(?,?)',[(int)$r['user_id'],$uid]);$id=$this->id();$this->log($uid,'referral:record','referral',$id);return ['ok'=>true,'message'=>'Referral recorded for review.'];
            });
        }
        if($action==='adm_rewards_decide'){
            $id=$this->num($p,'id',1,PHP_INT_MAX);$state=$this->select($p,'state',['approved','rejected']);$note=$this->value($p,'note',3,240);$reward=$this->num($p,'reward',0,100000);if($state==='rejected'&&$reward!==0)throw new AirError('Rejected referrals receive no credit');
            return $this->txn(function()use($uid,$id,$state,$note,$reward){
                $r=$this->row('SELECT r.*,u.active,u.role,u.email,u.verified_at FROM air_referrals r JOIN users u ON u.id=r.referrer_id WHERE r.id=?',[$id]);if(!$r)throw new AirError('Referral not found',404);if($r['state']!=='pending')throw new AirError('Referral already reviewed',409);
                if($state==='approved'&&(!$this->row("SELECT id FROM requests WHERE user_id=? AND state='complete' LIMIT 1",[(int)$r['customer_id']])||!(int)$r['active']||$r['role']!=='customer'||!$r['verified_at']||!str_ends_with($r['email'],'.test')))throw new AirError('Requires completed creative work and active fictional referrer',409);
                $this->write('UPDATE air_referrals SET state=?,reward=?,decision_actor=?,decision_note=? WHERE id=?',[$state,$reward,$uid,$note,$id]);if($reward>0)$this->write("INSERT INTO ledger(user_id,kind,amount,reference) VALUES(?,'sandbox_credit',?,?)",[(int)$r['referrer_id'],$reward,'referral:'.$id]);$this->log($uid,'referral:'.$state,'referral',$id);return ['ok'=>true];
            });
        }
        throw new AirError('Unknown reward action',404);
    }
}
