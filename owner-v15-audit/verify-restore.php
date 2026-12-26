<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||$argc!==3){http_response_code(404);exit(1);}
try{
 $a=realpath($argv[1]);$b=realpath($argv[2]);
 if(!$a||!$b||$a===$b||dirname($a)!==dirname($b)||!str_contains(basename(dirname($a)),'air-v15-recovery.')||
    is_link($argv[1])||is_link($argv[2])||(@fileperms(dirname($a))&0777)!==0700||
    (@fileperms($a)&0777)!==0600||(@fileperms($b)&0777)!==0600)throw new RuntimeException();
 $open=static function(string $path):PDO{
    $p=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $p->exec('PRAGMA query_only=ON; PRAGMA foreign_keys=ON');
    if((int)$p->query('PRAGMA user_version')->fetchColumn()!==8||$p->query('PRAGMA integrity_check')->fetchColumn()!=='ok'||$p->query('PRAGMA foreign_key_check')->fetch()!==false)throw new RuntimeException();
    return $p;
 };
 $left=$open($a);$right=$open($b);
 $schema=static fn(PDO $db)=>$db->query("SELECT type,name,tbl_name,sql FROM sqlite_master WHERE name NOT LIKE 'sqlite_%' ORDER BY type,name")->fetchAll();
 if($schema($left)!==$schema($right))throw new RuntimeException();
 $tables=$left->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
 if(!$tables)throw new RuntimeException();
 $logical=static function(PDO $db,string $table):array{
   if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$table))throw new RuntimeException();
   $cols=$db->query('PRAGMA table_info("'.$table.'")')->fetchAll(PDO::FETCH_ASSOC);
   $keys=[];foreach($cols as $c){if(!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D',$c['name']))throw new RuntimeException();$keys[]='"'.$c['name'].'"';}
   if(!$keys)throw new RuntimeException();
   // Read in deterministic value order; hash typed records without showing contents.
   $q=$db->query('SELECT * FROM "'.$table.'" ORDER BY '.implode(',',$keys));
   $n=0;$h=hash_init('sha256');
   while($r=$q->fetch(PDO::FETCH_NUM)){hash_update($h,serialize($r));$n++;}
   return [$n,hash_final($h)];
 };
 $rows=0;foreach($tables as $t){$x=$logical($left,$t);$y=$logical($right,$t);if($x!==$y)throw new RuntimeException();$rows+=$x[0];}
 echo json_encode(['isolated_restore'=>'passed','schema_version'=>8,'schema_objects_match'=>true,'tables_compared'=>count($tables),
 'total_rows_compared'=>$rows,'logical_rows_match'=>true,'live_database_overwritten'=>false],JSON_PRETTY_PRINT).PHP_EOL;
}catch(Throwable){echo "Isolated restore comparison failed; retain original snapshot for review.\n";exit(1);}
