<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') { http_response_code(404); exit; }
if($argc!==3) { fwrite(STDERR,"Usage: php bootstrap-owner.php /absolute/private/config.php owner@example.com\nPassword is read from stdin (use a secure terminal).\n"); exit(1); }
$c=require $argv[1]; $email=strtolower(trim($argv[2])); $p=rtrim((string)fgets(STDIN),"\r\n");
if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($p)<14||strlen($p)>72||!in_array($c['mode']??'', ['sandbox','production'],true)||!is_file($c['db']??'')||($c['mode']==='sandbox'&&!str_ends_with($email,'.test')))exit(1);
$db=new PDO('sqlite:'.$c['db'],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);if((int)$db->query('PRAGMA user_version')->fetchColumn()!==2){fwrite(STDERR,"Database not initialized.\n");exit(1);}
$db->exec('BEGIN IMMEDIATE');try {if((int)$db->query("SELECT COUNT(*) FROM users WHERE role='owner'")->fetchColumn()!==0)throw new RuntimeException('Owner already exists');$q=$db->prepare("INSERT INTO users(email,name,password_hash,role,verified_at) VALUES(?, 'Air owner', ?, 'owner', CURRENT_TIMESTAMP)");$q->execute([$email,password_hash($p,PASSWORD_DEFAULT)]);$db->exec('COMMIT');echo "Owner provisioned.\n";}catch(Throwable $e){$db->exec('ROLLBACK');fwrite(STDERR,"Provisioning failed.\n");exit(1);}
