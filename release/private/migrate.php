<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==2){fwrite(STDERR,"Usage: php migrate.php /absolute/private/config.php\nBack up the isolated Air candidate database first.\n");exit(1);}
$c=require $argv[1];$path=realpath((string)($c['db']??''));if(!$path||!is_file($path)||!in_array($c['mode']??'',['sandbox','production'],true)){fwrite(STDERR,"Invalid isolated candidate database.\n");exit(1);}
$db=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$db->exec('PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000');
$v=(int)$db->query('PRAGMA user_version')->fetchColumn();
if($v===6){echo "Already version 6.\n";exit;}
if(!in_array($v,[1,2,3,4,5],true)||!$db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='requests'")->fetchColumn()||!$db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetchColumn()||!in_array('request_key',array_column($db->query('PRAGMA table_info(requests)')->fetchAll(PDO::FETCH_ASSOC),'name'),true)||!in_array('session_version',array_column($db->query('PRAGMA table_info(users)')->fetchAll(PDO::FETCH_ASSOC),'name'),true)){fwrite(STDERR,"Refusing unrelated or unsupported database.\n");exit(1);}
$db->exec('BEGIN IMMEDIATE');try{if($v===1)$db->exec(file_get_contents(__DIR__.'/migration-2.sql'));if($v<3)$db->exec(file_get_contents(__DIR__.'/migration-3.sql'));if($v<4)$db->exec(file_get_contents(__DIR__.'/migration-4.sql'));if($v<5)$db->exec(file_get_contents(__DIR__.'/migration-5.sql'));if($c['mode']==='sandbox')$db->exec(file_get_contents(__DIR__.'/migration-6.sql'));$db->exec('PRAGMA user_version=6');if($db->query('PRAGMA foreign_key_check')->fetch()!==false)throw new RuntimeException();$db->exec('COMMIT');echo "Air schema v6 installed; existing records retained.\n";}catch(Throwable $e){$db->exec('ROLLBACK');fwrite(STDERR,"Migration failed and rolled back.\n");exit(1);}
