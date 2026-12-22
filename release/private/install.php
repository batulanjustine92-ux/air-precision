<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==2){fwrite(STDERR,"Usage: php install.php /absolute/private/config.php\n");exit(1);}
$c=require $argv[1];if(!in_array($c['mode']??'', ['sandbox','production'],true)||!isset($c['db'])||file_exists($c['db'])){fwrite(STDERR,"Configuration invalid or database already exists. No existing database will be overwritten.\n");exit(1);}
umask(0077);$db=new PDO('sqlite:'.$c['db'],null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$db->exec(file_get_contents(__DIR__.'/schema.sql'));chmod($c['db'],0600);
if($c['mode']==='sandbox'){$db->exec(file_get_contents(__DIR__.'/migration-6.sql'));$q=$db->prepare("INSERT INTO services(name,description,category,price,enabled) VALUES(?,?,?,?,1)");foreach([['Caption writing','Original caption with a clear call to action.','Content',15000],['Creative review','Human review of one creative draft.','Strategy',25000],['Graphic concept','One original visual concept and creative direction.','Design',35000]] as $x)$q->execute($x);}
echo "New isolated database initialized. Provision owner separately.\n";
