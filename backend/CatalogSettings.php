<?php
declare(strict_types=1);

/** Shared catalog in one protected staging realm; deliberately limited to human creative feedback. */
final class AirCatalogSettings
{
    public const NOTICES=[
        'none'=>null,
        'maintenance'=>'Sample maintenance notice: the private lab is being tested.',
        'hours'=>'Sample support hours: messages are reviewed during business hours.',
        'creative'=>'Creative review is available for sample requests.'
    ];
    private PDO $db;
    public function __construct(string $path)
    {
        $this->db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $this->db->exec('PRAGMA busy_timeout=3000');
        $this->db->exec("CREATE TABLE IF NOT EXISTS catalog_settings (
            service_code TEXT PRIMARY KEY CHECK(service_code IN ('creative-review','caption-review','thumbnail-review')),
            unit_cents INTEGER NOT NULL CHECK(unit_cents BETWEEN 5000 AND 100000),
            enabled INTEGER NOT NULL CHECK(enabled IN (0,1)),
            revision INTEGER NOT NULL DEFAULT 1 CHECK(revision>0)
        );
        CREATE TABLE IF NOT EXISTS notice_settings (
            id INTEGER PRIMARY KEY CHECK(id=1),
            notice_code TEXT NOT NULL CHECK(notice_code IN ('none','maintenance','hours','creative')),
            revision INTEGER NOT NULL DEFAULT 1
        )");
        $this->db->beginTransaction();
        try{
            $q=$this->db->prepare('INSERT OR IGNORE INTO catalog_settings(service_code,unit_cents,enabled) VALUES(?,?,1)');
            foreach(AirCreativeRequests::CATALOG as $key=>$item)$q->execute([$key,$item['unit_cents']]);
            $this->db->exec("INSERT OR IGNORE INTO notice_settings(id,notice_code) VALUES(1,'none')");
            $this->db->commit();
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    public function catalog(bool $includeDisabled=false): array
    {
        $all=[];
        foreach($this->db->query('SELECT * FROM catalog_settings ORDER BY service_code') as $row){
            $code=$row['service_code'];if(!isset(AirCreativeRequests::CATALOG[$code]))continue;
            if(!$includeDisabled&&!(bool)$row['enabled'])continue;
            $all[$code]=array_merge(AirCreativeRequests::CATALOG[$code],['unit_cents'=>(int)$row['unit_cents'],'enabled'=>(bool)$row['enabled'],'revision'=>(int)$row['revision']]);
        }
        return $all;
    }
    public function notice(): array
    {
        $r=$this->db->query('SELECT notice_code,revision FROM notice_settings WHERE id=1')->fetch();
        return ['code'=>$r['notice_code'],'text'=>self::NOTICES[$r['notice_code']],'revision'=>(int)$r['revision']];
    }
    public function update(bool $operator,string $code,int $unit,bool $enabled,int $revision): void
    {
        if(!$operator)throw new DomainException('Operator access required');
        if(!isset(AirCreativeRequests::CATALOG[$code])||$unit<5000||$unit>100000||$revision<1)throw new InvalidArgumentException('Invalid catalog setting');
        $q=$this->db->prepare('UPDATE catalog_settings SET unit_cents=?,enabled=?,revision=revision+1 WHERE service_code=? AND revision=?');
        $q->execute([$unit,$enabled?1:0,$code,$revision]);
        if($q->rowCount()!==1)throw new DomainException('Catalog changed; reload before saving');
    }
    public function setNotice(bool $operator,string $code,int $revision): void
    {
        if(!$operator)throw new DomainException('Operator access required');
        if(!array_key_exists($code,self::NOTICES)||$revision<1)throw new InvalidArgumentException('Unknown notice');
        $q=$this->db->prepare('UPDATE notice_settings SET notice_code=?,revision=revision+1 WHERE id=1 AND revision=?');
        $q->execute([$code,$revision]);if($q->rowCount()!==1)throw new DomainException('Notice changed; reload before saving');
    }
}
