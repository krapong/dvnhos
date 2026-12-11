<?php
declare(strict_types=1);
require_once __DIR__.'/app-store.php';

final class HdAuthError extends RuntimeException {
    public function __construct(public int $status,string $message){parent::__construct($message);}
}
const HD_AUTH_IDLE_SECONDS=1800;
const HD_AUTH_MAX_SECONDS=28800;
const HD_AUTH_ROLES=['admin','staff'];

function hd_auth_session():void{
    if(session_status()===PHP_SESSION_ACTIVE)return;
    ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
    session_name('HD_CARE_SESSION');
    session_start(['cookie_httponly'=>true,'cookie_samesite'=>'Strict','cookie_secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','cookie_path'=>'/']);
    if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
}
function hd_auth_csrf(?string $value):void{
    if(!$value||empty($_SESSION['csrf'])||!hash_equals($_SESSION['csrf'],$value))throw new HdAuthError(403,'คำขอหมดอายุ กรุณาโหลดหน้าใหม่');
}
function hd_auth_username(string $value):string{
    $value=strtolower(trim($value));
    if(!preg_match('/^[a-z0-9][a-z0-9._-]{2,49}$/D',$value))throw new HdAuthError(422,'ชื่อผู้ใช้ต้องยาว 3–50 ตัว ใช้ a-z, 0-9, จุด ขีดกลาง หรือขีดล่าง');
    return $value;
}
function hd_auth_password(string $password):void{
    if(trim($password)===''||mb_strlen($password,'UTF-8')<12||strlen($password)>72||str_contains($password,"\0"))throw new HdAuthError(422,'รหัสผ่านต้องมีอย่างน้อย 12 ตัว และไม่เกิน 72 ไบต์');
}
function hd_auth_role(string $role):void{
    if(!in_array($role,HD_AUTH_ROLES,true))throw new HdAuthError(422,'กำหนดสิทธิ์ได้เฉพาะ admin หรือ staff');
}
function hd_auth_public(array $row):array{
    return ['user_id'=>(int)$row['user_id'],'username'=>$row['username'],'display_name'=>$row['display_name'],'role'=>$row['role'],
        'is_active'=>(bool)$row['is_active'],'must_change_password'=>(bool)$row['must_change_password'],
        'last_login_at'=>$row['last_login_at'],'created_at'=>$row['created_at']];
}
function hd_auth_audit(PDO $db,string $actor,string $action,?int $target=null,array $change=[]):void{
    $db->prepare('INSERT INTO hdcc_audit_log(actor_identifier,action_code,entity_type,entity_identifier,change_payload,created_at) VALUES(?,?,?,?,?,?)')->execute([$actor,$action,'hdcc_users',$target===null?null:(string)$target,json_encode($change,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),hd_app_time()]);
}
function hd_auth_user_by_id(PDO $db,int $id):?array{
    $q=$db->prepare('SELECT * FROM hdcc_users WHERE user_id=?');$q->execute([$id]);return $q->fetch()?:null;
}
function hd_auth_current(?PDO $db=null,bool $touch=false):?array{
    if(empty($_SESSION['user_id']))return null;
    $now=time();
    if($now-(int)($_SESSION['last_activity']??0)>HD_AUTH_IDLE_SECONDS||$now-(int)($_SESSION['issued_at']??0)>HD_AUTH_MAX_SECONDS){hd_auth_forget();return null;}
    $db??=hd_app_owned_db();$row=hd_auth_user_by_id($db,(int)$_SESSION['user_id']);
    if(!$row||!(bool)$row['is_active']||(int)$row['auth_version']!==(int)($_SESSION['auth_version']??0)||!in_array($row['role'],HD_AUTH_ROLES,true)){hd_auth_forget();return null;}
    if($touch)$_SESSION['last_activity']=$now;
    return $row;
}
function hd_auth_forget():void{
    $_SESSION=[];
    if(session_status()===PHP_SESSION_ACTIVE){session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));}
}
function hd_auth_require(?array $user,?string $role=null,bool $allowPasswordChange=false):array{
    if(!$user)throw new HdAuthError(401,'กรุณาเข้าสู่ระบบ');
    if($role!==null&&$user['role']!==$role)throw new HdAuthError(403,'บัญชีนี้ไม่มีสิทธิ์จัดการผู้ใช้');
    if(!$allowPasswordChange&&(bool)$user['must_change_password'])throw new HdAuthError(428,'กรุณาตั้งรหัสผ่านใหม่ก่อนใช้งาน');
    return $user;
}
function hd_auth_attempt_key(string $username,string $ip):string{return hash('sha256',strtolower(trim($username)).'|'.$ip);}
function hd_auth_throttled(PDO $db,string $key):bool{
    $cutoff=hd_app_time('-15 minutes');
    $q=$db->prepare('SELECT COUNT(*) FROM hdcc_login_attempts WHERE attempt_key=? AND succeeded=0 AND attempted_at>=? AND attempt_id>COALESCE((SELECT MAX(attempt_id) FROM hdcc_login_attempts WHERE attempt_key=? AND succeeded=1),0)');
    $q->execute([$key,$cutoff,$key]);return (int)$q->fetchColumn()>=5;
}
function hd_auth_login(PDO $db,string $username,string $password,string $ip):array{
    $username=strtolower(trim($username));$key=hd_auth_attempt_key($username,$ip);
    if(hd_auth_throttled($db,$key))throw new HdAuthError(429,'เข้าสู่ระบบไม่สำเร็จหลายครั้ง กรุณาลองใหม่ใน 15 นาที');
    $q=$db->prepare('SELECT * FROM hdcc_users WHERE username=?');$q->execute([$username]);$row=$q->fetch();
    // Fixed valid dummy hash keeps unknown usernames on the same password-verification path.
    $dummy='$2y$12$EA/xnrfVxHLvgp5M72CvHOBST2/ZqeHsMhY/wa.lBHrZEmG6F21qW';
    $verified=password_verify($password,$row['password_hash']??$dummy);
    $valid=strlen($password)<=72&&$verified&&$row&&(bool)$row['is_active']&&in_array($row['role'],HD_AUTH_ROLES,true);
    $db->prepare('INSERT INTO hdcc_login_attempts(attempt_key,succeeded,attempted_at) VALUES(?,?,?)')->execute([$key,$valid?1:0,hd_app_time()]);
    if(!$valid)throw new HdAuthError(401,'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง');
    if(password_needs_rehash($row['password_hash'],PASSWORD_DEFAULT))$db->prepare('UPDATE hdcc_users SET password_hash=? WHERE user_id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$row['user_id']]);
    $db->prepare('UPDATE hdcc_users SET last_login_at=? WHERE user_id=?')->execute([hd_app_time(),$row['user_id']]);
    hd_auth_audit($db,$row['username'],'login_success',(int)$row['user_id']);
    if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);
    $_SESSION=['user_id'=>(int)$row['user_id'],'auth_version'=>(int)$row['auth_version'],'issued_at'=>time(),'last_activity'=>time(),'csrf'=>bin2hex(random_bytes(32))];
    return $row;
}
function hd_auth_create_user(PDO $db,array $input,string $actor):array{
    $username=hd_auth_username((string)($input['username']??''));$password=(string)($input['password']??'');hd_auth_password($password);
    $role=(string)($input['role']??'');hd_auth_role($role);$name=trim((string)($input['display_name']??''));
    if($name===''||mb_strlen($name)>128)throw new HdAuthError(422,'กรุณาระบุชื่อผู้ใช้งานไม่เกิน 128 ตัว');
    $db->beginTransaction();
    try{
        $now=hd_app_time();$q=$db->prepare('INSERT INTO hdcc_users(username,display_name,password_hash,role,is_active,must_change_password,auth_version,created_at,updated_at) VALUES(?,?,?,?,1,1,1,?,?)');
        $q->execute([$username,$name,password_hash($password,PASSWORD_DEFAULT),$role,$now,$now]);$id=(int)$db->lastInsertId();
        hd_auth_audit($db,$actor,'user_created',$id,['username'=>$username,'role'=>$role]);$row=hd_auth_user_by_id($db,$id);$db->commit();return hd_auth_public($row);
    }catch(PDOException $e){if($db->inTransaction())$db->rollBack();if((string)$e->getCode()==='23000')throw new HdAuthError(409,'ชื่อผู้ใช้นี้มีอยู่แล้ว');throw $e;}
    catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function hd_auth_admin_guard(array $target,string $role,bool $active,int $activeAdmins,int $actorId):void{
    hd_auth_role($role);
    $removesAdmin=$target['role']==='admin'&&(bool)$target['is_active']&&($role!=='admin'||!$active);
    if($removesAdmin&&$activeAdmins<=1)throw new HdAuthError(422,'ต้องมี admin ที่เปิดใช้งานอย่างน้อย 1 บัญชี');
    if((int)$target['user_id']===$actorId&&($role!=='admin'||!$active))throw new HdAuthError(422,'ไม่สามารถลดสิทธิ์หรือปิดบัญชีที่กำลังใช้งานได้');
}
function hd_auth_update_user(PDO $db,array $actor,int $id,array $input):array{
    $db->beginTransaction();
    try{
        $lock=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
        $admins=$db->query("SELECT user_id FROM hdcc_users WHERE role='admin' AND is_active=1".$lock)->fetchAll(PDO::FETCH_COLUMN);
        $q=$db->prepare('SELECT * FROM hdcc_users WHERE user_id=?'.$lock);$q->execute([$id]);$target=$q->fetch();if(!$target)throw new HdAuthError(404,'ไม่พบบัญชีผู้ใช้');
        if(array_key_exists('is_active',$input)&&!is_bool($input['is_active']))throw new HdAuthError(422,'สถานะบัญชีต้องเป็น true หรือ false');
        $role=(string)($input['role']??$target['role']);$active=array_key_exists('is_active',$input)?$input['is_active']:(bool)$target['is_active'];
        hd_auth_admin_guard($target,$role,$active,count($admins),(int)$actor['user_id']);
        $name=trim((string)($input['display_name']??$target['display_name']));if($name===''||mb_strlen($name)>128)throw new HdAuthError(422,'กรุณาระบุชื่อผู้ใช้งานไม่เกิน 128 ตัว');
        $bump=($role!==$target['role']||$active!==(bool)$target['is_active'])?1:0;
        $db->prepare('UPDATE hdcc_users SET display_name=?,role=?,is_active=?,auth_version=auth_version+?,updated_at=? WHERE user_id=?')->execute([$name,$role,$active?1:0,$bump,hd_app_time(),$id]);
        hd_auth_audit($db,$actor['username'],'user_updated',$id,['role'=>$role,'is_active'=>$active]);$row=hd_auth_user_by_id($db,$id);$db->commit();return hd_auth_public($row);
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function hd_auth_set_password(PDO $db,int $id,string $password,bool $mustChange,string $actor):array{
    hd_auth_password($password);$db->beginTransaction();
    try{
        $row=hd_auth_user_by_id($db,$id);if(!$row)throw new HdAuthError(404,'ไม่พบบัญชีผู้ใช้');
        if(password_verify($password,$row['password_hash']))throw new HdAuthError(422,'รหัสผ่านใหม่ต้องต่างจากรหัสผ่านเดิม');
        $now=hd_app_time();$db->prepare('UPDATE hdcc_users SET password_hash=?,must_change_password=?,auth_version=auth_version+1,password_changed_at=?,updated_at=? WHERE user_id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$mustChange?1:0,$now,$now,$id]);
        hd_auth_audit($db,$actor,$mustChange?'password_reset':'password_changed',$id);$row=hd_auth_user_by_id($db,$id);$db->commit();return $row;
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
