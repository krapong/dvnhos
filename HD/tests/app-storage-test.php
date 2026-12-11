<?php
declare(strict_types=1);
require dirname(__DIR__).'/server/app-store.php';
function ensure(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);}
$old=[];foreach(['HD_APP_DB_HOST','HD_APP_DB_PORT','HD_APP_DB_NAME','HD_APP_DB_USER','HD_APP_DB_PASSWORD','HD_DB_PASSWORD'] as $key){$old[$key]=getenv($key);putenv($key);}
try{
    putenv('HD_DB_PASSWORD=hosxp-only-test');
    $c=hd_app_db_config();
    ensure($c['host']==='10.0.2.14'&&$c['database']==='nursing_center'&&$c['port']===3306,'Correct application target');
    ensure($c['password']===''&&$c['user']==='','Must not reuse HOSxP credentials');
    putenv('HD_APP_DB_NAME=invalid;db');$failed=false;try{hd_app_db_config();}catch(InvalidArgumentException $e){$failed=true;}ensure($failed,'Reject invalid database name');
    putenv('HD_APP_DB_NAME');putenv('HD_APP_DB_PORT=70000');$failed=false;try{hd_app_db_config();}catch(InvalidArgumentException $e){$failed=true;}ensure($failed,'Reject invalid port');
    $html='<html><script id="private-clinical-data">'.str_repeat('x',3000000).'</script><script id="navigation">keep</script></html>';
    $replaced=hd_app_replace_bootstrap($html,'<script id="private-clinical-data">new</script>');
    ensure(str_contains($replaced,'new</script><script id="navigation">keep'),'Large bootstrap replacement preserves following scripts');
    ensure(!str_contains($replaced,'xxxxx'),'Original private data removed');
    $failed=false;try{hd_app_replace_bootstrap('<html></html>','new');}catch(RuntimeException $e){$failed=true;}ensure($failed,'Missing bootstrap fails explicitly');
}finally{foreach($old as $key=>$value)putenv($value===false?$key:$key.'='.$value);}
echo "Passed: separate credentials, corrected database target, config validation and large bootstrap replacement.\n";
