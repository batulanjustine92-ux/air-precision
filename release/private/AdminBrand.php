<?php
declare(strict_types=1);

trait AirAdminBrand {
    private function brandTableExists(string $name):bool {
        return $this->row("SELECT name FROM sqlite_master WHERE type='table' AND name=?",[$name])!==null;
    }

    /** Public text and validated raster data only; no private business credentials. */
    public function brandPublic():array {
        $defaults=['display_name'=>'','tagline'=>'','description'=>'','legal_name'=>'','public_email'=>'','logo'=>'','favicon'=>''];
        if(!$this->brandTableExists('adm_brand_profile'))return $defaults;
        $r=$this->row('SELECT display_name,tagline,description,legal_name,public_email,logo,favicon FROM adm_brand_profile WHERE id=1')??$defaults;
        foreach(['logo','favicon'] as $which){
            // Do not expose unsafe manually-inserted database values. Canonicalization also enforces bounded PNG raster data.
            try{$r[$which]=$this->brandPng((string)($r[$which]??''),$which);}catch(AirError $e){$r[$which]='';}
        }
        return $r;
    }

    /** Audience filtering occurs before any announcement data reaches the client. */
    public function activeBroadcasts(?array $u):array {
        if(!$this->brandTableExists('adm_broadcasts')){
            return $u?$this->rows('SELECT id,body,created_at FROM announcements ORDER BY id DESC LIMIT 20'):[];
        }
        $aud=['everyone'];if($u){$aud[]='members';if(($u['role']??null)==='customer')$aud[]='customers';if(in_array($u['role']??null,['owner','operator'],true))$aud[]='staff';}
        $now=time();$marks=implode(',',array_fill(0,count($aud),'?'));
        return $this->rows("SELECT id,title,body,created_at,starts_at,expires_at FROM adm_broadcasts WHERE state='published' AND starts_at<=? AND (expires_at IS NULL OR expires_at>?) AND audience IN ($marks) ORDER BY starts_at DESC,id DESC LIMIT 20",array_merge([$now,$now],$aud));
    }

    private function brandFields(array $p,array $allowed):void {
        if(array_diff(array_keys($p),array_merge(['action'],$allowed)))throw new AirError('Unknown brand or announcement field');
    }

    private function brandNeedSchema():void {
        if(!$this->brandTableExists('adm_brand_profile')||!$this->brandTableExists('adm_broadcasts'))throw new AirError('Brand management requires the approved additive database migration',503);
    }

    /** Tight PNG parser: no SVG, redirects, arbitrary URLs, uploads to public root, text chunks or unbounded decode. */
    private function brandPng(string $input,string $which):string {
        if($input==='')return '';
        if(!in_array($which,['logo','favicon'],true))throw new AirError('Invalid raster asset');
        $cap=$which==='logo'?8192:3072;
        $prefix='data:image/png;base64,';
        if(strlen($input)>strlen($prefix)+4*(int)ceil($cap/3)||!str_starts_with($input,$prefix))throw new AirError('Choose a small PNG raster image');
        $raw=base64_decode(substr($input,strlen($prefix)),true);
        if($raw===false||strlen($raw)>$cap||!str_starts_with($raw,"\x89PNG\r\n\x1a\n")||strlen($raw)<45)throw new AirError('Invalid PNG raster data');
        $i=8;$header=null;$idat='';$ended=false;$seenData=false;$seenAfterData=false;$length=strlen($raw);
        $dims=null;
        while($i<$length){
            if($i+12>$length)throw new AirError('Invalid PNG chunk');
            $n=unpack('N',substr($raw,$i,4))[1];$kind=substr($raw,$i+4,4);
            if($n>$cap||$i+12+$n>$length)throw new AirError('Invalid PNG chunk size');
            $content=substr($raw,$i+8,$n);$crc=substr($raw,$i+8+$n,4);
            if(!hash_equals(pack('N',crc32($kind.$content)),$crc))throw new AirError('Invalid PNG checksum');
            if(!$header&&$kind!=='IHDR')throw new AirError('PNG header missing');
            if($kind==='IHDR'){
                if($header!==null||$n!==13||$i!==8)throw new AirError('Invalid PNG header');
                $header=$content;$dims=unpack('Nw/Nh/Cdepth/Ctype/Ccompression/Cfilter/Cinterlace',$header);
                $w=$dims['w'];$h=$dims['h'];
                $ok=$which==='logo'?($w<=256&&$h<=128):($w<=64&&$h<=64&&$w===$h);
                if(!$ok||$w<1||$h<1||$dims['depth']!==8||!in_array($dims['type'],[2,6],true)||$dims['compression']!==0||$dims['filter']!==0||$dims['interlace']!==0)throw new AirError('Use a small RGB/RGBA PNG (logo up to 256 × 128; square icon up to 64 × 64)');
            }elseif($kind==='IDAT'){
                if($seenAfterData||$ended)throw new AirError('Invalid PNG data sequence');
                $seenData=true;$idat.=$content;
            }elseif($kind==='IEND'){
                if(!$seenData||$n!==0||$i+12!==$length)throw new AirError('Invalid PNG ending');
                $ended=true;break;
            }else{
                // Ignore only well-known, bounded rendering metadata from browser canvas; never retain it.
                if(!in_array($kind,['sRGB','gAMA','cHRM','pHYs','iCCP'],true))throw new AirError('Unsupported PNG metadata');
                if($seenData)$seenAfterData=true;
            }
            $i+=12+$n;
        }
        if(!$ended||!$dims||$idat==='')throw new AirError('PNG data missing');
        $stride=1+$dims['w']*($dims['type']===6?4:3);$expected=$stride*$dims['h'];
        $pixels=@zlib_decode($idat,$expected+1);
        if($pixels===false||strlen($pixels)!==$expected)throw new AirError('Invalid PNG raster dimensions');
        for($y=0;$y<$dims['h'];$y++)if(ord($pixels[$y*$stride])>4)throw new AirError('Invalid PNG scanline');
        // Re-encode the bounded scanlines and retain only the necessary chunks. Trailing content/metadata cannot survive.
        $chunk=static fn(string $kind,string $bytes):string=>pack('N',strlen($bytes)).$kind.$bytes.pack('N',crc32($kind.$bytes));
        $compressed=gzcompress($pixels,9);if($compressed===false)throw new AirError('PNG compression failed');
        $canonical="\x89PNG\r\n\x1a\n".$chunk('IHDR',$header).$chunk('IDAT',$compressed).$chunk('IEND','');
        if(strlen($canonical)>$cap)throw new AirError('Raster remains too large; use a simpler graphic');
        return $prefix.base64_encode($canonical);
    }

    private function brandSchedule(array $p):array {
        $starts=$p['starts_at']??null;$expires=$p['expires_at']??null;
        // UTC Unix seconds. Cap at 2100, allowing legitimate historical start times.
        if(!is_int($starts)||$starts<0||$starts>4102444800)throw new AirError('Invalid announcement start time');
        if($expires!==null&&(!is_int($expires)||$expires<=$starts||$expires>4102444800))throw new AirError('Expiry must be after the start time');
        return [$starts,$expires];
    }

    private function brandBroadcast(int $id):array {
        $row=$this->row('SELECT id,title,body,state,audience,starts_at,expires_at,created_at,updated_at FROM adm_broadcasts WHERE id=?',[$id]);
        if(!$row)throw new AirError('Announcement not found',404);
        return $this->brandBroadcastStatus($row);
    }

    private function brandBroadcastStatus(array $r):array {
        $r['starts_at']=(int)$r['starts_at'];$r['expires_at']=$r['expires_at']===null?null:(int)$r['expires_at'];
        $r['visibility']=$r['state'];
        if($r['state']==='published')$r['visibility']=$r['expires_at']!==null&&$r['expires_at']<=time()?'expired':($r['starts_at']>time()?'scheduled':'live');
        return $r;
    }

    /** Called only after normal authenticated API dispatch. Every public admin action rechecks owner authority. */
    public function adminBrand(string $action,array $p,array $u):array {
        $this->owner($u);$this->brandNeedSchema();$actor=(int)$u['id'];
        if($action==='adm_brand_get'){
            $window=$this->adminWindow($p,'broadcasts','adm_broadcasts b','b.id,b.title,b.body,b.state,b.audience,b.starts_at,b.expires_at,b.created_at,b.updated_at','b.id DESC',['b.title','b.body','b.state','b.audience','CAST(b.id AS TEXT)']);return ['branding'=>$this->brandPublic(),'broadcasts'=>array_map(fn($r)=>$this->brandBroadcastStatus($r),$window['rows']),'windows'=>['broadcasts'=>$window['meta']],'server_now'=>time()];
        }
        if($action==='adm_brand_save'){
            $this->brandFields($p,['display_name','tagline','description','legal_name','public_email']);
            $name=$this->value($p,'display_name',0,60);$tag=$this->value($p,'tagline',0,80);$desc=$this->value($p,'description',0,240);$legal=$this->value($p,'legal_name',0,120);$email=$this->value($p,'public_email',0,254);
            if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))throw new AirError('Use a valid public contact email');
            return $this->txn(function()use($actor,$name,$tag,$desc,$legal,$email){
                $this->write('INSERT INTO adm_brand_profile(id,display_name,tagline,description,legal_name,public_email) VALUES(1,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET display_name=excluded.display_name,tagline=excluded.tagline,description=excluded.description,legal_name=excluded.legal_name,public_email=excluded.public_email,updated_at=CURRENT_TIMESTAMP',[$name,$tag,$desc,$legal,$email]);
                $this->log($actor,'brand:save','workspace',1);
                return ['ok'=>true,'message'=>'Business profile saved.','branding'=>$this->brandPublic()];
            });
        }
        if($action==='adm_brand_asset'){
            $this->brandFields($p,['kind','image']);$which=$this->select($p,'kind',['logo','favicon']);
            $value=$this->brandPng($this->value($p,'image',0,11000),$which);
            return $this->txn(function()use($actor,$which,$value){
                // Column names validated against the two fixed values above.
                $this->write("INSERT INTO adm_brand_profile(id,$which) VALUES(1,?) ON CONFLICT(id) DO UPDATE SET $which=excluded.$which,updated_at=CURRENT_TIMESTAMP",[$value]);
                $this->log($actor,'brand:'.$which,'workspace',1);
                return ['ok'=>true,'message'=>$value===''?'Default graphic restored.':'Raster graphic saved.','branding'=>$this->brandPublic()];
            });
        }
        if($action==='adm_brand_legacy_publish'){
            // Backwards-compatible existing immediate announcement form; members-only as before.
            $this->brandFields($p,['body']);$body=$this->value($p,'body',1,240);
            return $this->txn(function()use($actor,$body){
                $this->write("INSERT INTO adm_broadcasts(title,body,state,audience,starts_at,created_by) VALUES('Announcement',?,'published','members',?,?)",[$body,time(),$actor]);$id=$this->id();$this->log($actor,'announcement:publish','announcement',$id);return ['ok'=>true,'id'=>$id];
            });
        }
        if($action==='adm_brand_draft'){
            $this->brandFields($p,['id','title','body','audience','starts_at','expires_at']);
            $id=$this->num($p,'id',0,PHP_INT_MAX);$title=$this->value($p,'title',1,80);$body=$this->value($p,'body',1,240);$audience=$this->select($p,'audience',['everyone','members','customers','staff']);[$starts,$expires]=$this->brandSchedule($p);
            return $this->txn(function()use($actor,$id,$title,$body,$audience,$starts,$expires){
                if($id===0){$this->write('INSERT INTO adm_broadcasts(title,body,audience,starts_at,expires_at,created_by) VALUES(?,?,?,?,?,?)',[$title,$body,$audience,$starts,$expires,$actor]);$id=$this->id();}
                else{if(!$this->write("UPDATE adm_broadcasts SET title=?,body=?,audience=?,starts_at=?,expires_at=?,updated_at=CURRENT_TIMESTAMP WHERE id=? AND state='draft'",[$title,$body,$audience,$starts,$expires,$id]))throw new AirError('Only drafts can be edited. Archive a published announcement and create a new draft.',409);}
                $this->log($actor,'announcement:draft','announcement',$id);return ['ok'=>true,'message'=>'Draft saved. Not published.','broadcast'=>$this->brandBroadcast($id)];
            });
        }
        if($action==='adm_brand_preview'){
            $this->brandFields($p,['id']);
            return ['broadcast'=>$this->brandBroadcast($this->num($p,'id',1,PHP_INT_MAX)),'preview_only'=>true];
        }
        if($action==='adm_brand_publish'||$action==='adm_brand_archive'){
            $this->brandFields($p,['id']);$id=$this->num($p,'id',1,PHP_INT_MAX);
            return $this->txn(function()use($actor,$id,$action){
                $r=$this->brandBroadcast($id);
                if($action==='adm_brand_publish'){
                    if($r['state']!=='draft')throw new AirError('Only a draft can be published',409);
                    if($r['expires_at']!==null&&$r['expires_at']<=time())throw new AirError('Expiry is in the past; edit the draft first',409);
                    $this->write("UPDATE adm_broadcasts SET state='published',updated_at=CURRENT_TIMESTAMP WHERE id=? AND state='draft'",[$id]);$log='announcement:publish';$message='Announcement published for its configured audience and schedule.';
                }else{
                    if($r['state']==='archived')throw new AirError('Announcement is already archived',409);
                    $this->write("UPDATE adm_broadcasts SET state='archived',updated_at=CURRENT_TIMESTAMP WHERE id=? AND state<>'archived'",[$id]);$log='announcement:archive';$message='Announcement archived and no longer visible.';
                }
                $this->log($actor,$log,'announcement',$id);return ['ok'=>true,'message'=>$message,'broadcast'=>$this->brandBroadcast($id)];
            });
        }
        throw new AirError('Unknown brand management action',404);
    }
}
