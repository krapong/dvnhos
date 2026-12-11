<?php
declare(strict_types=1);
require __DIR__.'/auth.php';
if(($argv[1]??'')!=='--apply'){fwrite(STDERR,"Use --apply to create the new HD authentication tables.\n");exit(1);}
$db=hd_app_owned_db();
if($db->query('SELECT COUNT(*) FROM hdcc_schema_versions WHERE version_no=2')->fetchColumn()){echo json_encode(['installed'=>true,'credentials_created'=>false]).PHP_EOL;exit;}
$config=hd_app_db_config();$q=$db->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME IN ('hdcc_users','hdcc_login_attempts')");$q->execute([$config['database']]);
if($q->fetchColumn())throw new RuntimeException('Stop: authentication table name exists without version 2 ownership marker');
$sql=preg_replace('/--[^\n]*/','',file_get_contents(dirname(__DIR__).'/sql/hdcc_auth_schema.sql'));
foreach(array_filter(array_map('trim',explode(';',$sql))) as $statement){if(!preg_match('/^CREATE\s+TABLE\s+hdcc_(users|login_attempts)\b/i',$statement))throw new RuntimeException('Unexpected table target');$db->exec($statement);}
$credentials=[];$db->beginTransaction();
try{
    foreach([['admin','ผู้ดูแลระบบ','admin'],['staff','เจ้าหน้าที่','staff']] as [$username,$name,$role]){
        $password='Hdc!'.rtrim(strtr(base64_encode(random_bytes(12)),'+/','-_'),'=');$now=hd_app_time();
        $db->prepare('INSERT INTO hdcc_users(username,display_name,password_hash,role,is_active,must_change_password,auth_version,created_at,updated_at) VALUES(?,?,?,?,1,1,1,?,?)')->execute([$username,$name,password_hash($password,PASSWORD_DEFAULT),$role,$now,$now]);
        hd_auth_audit($db,'local-setup','initial_user_created',(int)$db->lastInsertId(),['username'=>$username,'role'=>$role]);
        $credentials[]=['username'=>$username,'temporary_password'=>$password,'role'=>$role];
    }
    $db->prepare('INSERT INTO hdcc_schema_versions(version_no,application_key,installed_at) VALUES(2,?,?)')->execute(['hd-command-center',hd_app_time()]);$db->commit();
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
echo json_encode(['installed'=>true,'credentials_created'=>true,'must_change_on_first_login'=>true,'credentials'=>$credentials],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
