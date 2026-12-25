<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==4||!in_array($argv[1],['backup','restore-check'],true)){fwrite(STDERR,"Usage: php backup.php backup SOURCE.sqlite NEW_BACKUP.sqlite\n       php backup.php restore-check BACKUP.sqlite NEW_REHEARSAL.sqlite\n");exit(1);}
$source=realpath($argv[2]);$dest=$argv[3];$dir=realpath(dirname($dest));
if(!$source||!$dir||!is_file($source)||file_exists($dest)||is_link($dest)){fwrite(STDERR,"Refusing an invalid source or existing destination.\n");exit(1);}
umask(0077);
try{
 $db=new PDO('sqlite:'.$source,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$db->exec('PRAGMA busy_timeout=5000');
 // VACUUM INTO makes a consistent SQLite snapshot without copying an active WAL file.
 $db->exec('VACUUM INTO '.$db->quote($dest));chmod($dest,0600);$copy=new PDO('sqlite:'.$dest,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
 if($copy->query('PRAGMA integrity_check')->fetchColumn()!=='ok'||!in_array((int)$copy->query('PRAGMA user_version')->fetchColumn(),[1,2,3,4,5,6,7,8],true)||$copy->query('PRAGMA foreign_key_check')->fetch()!==false)throw new RuntimeException('Integrity check failed');
 echo json_encode(['mode'=>$argv[1],'integrity'=>'ok','schema_version'=>(int)$copy->query('PRAGMA user_version')->fetchColumn(),'sha256'=>hash_file('sha256',$dest),'size'=>filesize($dest)],JSON_PRETTY_PRINT)."\n";
}catch(Throwable $e){fwrite(STDERR,"Backup/restore rehearsal failed; do not use incomplete output.\n");exit(1);}
