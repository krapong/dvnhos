<?php
declare(strict_types=1);
require dirname(__DIR__).'/server/auth.php';
function check(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function rejects(callable $f,int $status):void{try{$f();}catch(HdAuthError $e){check($e->status===$status,'Wrong error '.$e->status);return;}throw new RuntimeException('Expected rejection');}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE hdcc_users(user_id INTEGER PRIMARY KEY AUTOINCREMENT,username TEXT UNIQUE,display_name TEXT,password_hash TEXT,role TEXT,is_active INTEGER,must_change_password INTEGER,auth_version INTEGER,last_login_at TEXT,password_changed_at TEXT,created_at TEXT,updated_at TEXT);CREATE TABLE hdcc_login_attempts(attempt_id INTEGER PRIMARY KEY AUTOINCREMENT,attempt_key TEXT,succeeded INTEGER,attempted_at TEXT);CREATE TABLE hdcc_audit_log(actor_identifier TEXT,action_code TEXT,entity_type TEXT,entity_identifier TEXT,change_payload TEXT,created_at TEXT)');
$pw='Test-only!Password123';$admin=hd_auth_create_user($db,['username'=>'admin','display_name'=>'Admin','role'=>'admin','password'=>$pw],'test');
$staff=hd_auth_create_user($db,['username'=>'staff','display_name'=>'Staff','role'=>'staff','password'=>$pw],'test');
check(!isset($admin['password_hash']),'Hash exposed');check(password_verify($pw,hd_auth_user_by_id($db,1)['password_hash']),'Hash verification');
rejects(fn()=>hd_auth_role('doctor'),422);rejects(fn()=>hd_auth_password('short'),422);
rejects(fn()=>hd_auth_create_user($db,['username'=>'admin','display_name'=>'X','role'=>'admin','password'=>$pw],'test'),409);
$_SESSION=['csrf'=>'test'];rejects(fn()=>hd_auth_csrf('wrong'),403);hd_auth_csrf('test');
$a=hd_auth_login($db,'ADMIN',$pw,'test');check(hd_auth_current($db)!==null,'Session missing');rejects(fn()=>hd_auth_require($a),428);
$s=hd_auth_user_by_id($db,2);rejects(fn()=>hd_auth_require($s,'admin',true),403);
rejects(fn()=>hd_auth_update_user($db,$a,1,['role'=>'staff']),422);
$db->exec('UPDATE hdcc_users SET must_change_password=0');$a=hd_auth_user_by_id($db,1);hd_auth_require($a,'admin');
hd_auth_login($db,'staff',$pw,'test');hd_auth_update_user($db,$a,2,['is_active'=>false]);check(hd_auth_current($db)===null,'Inactive session survives');
hd_auth_update_user($db,$a,2,['is_active'=>true]);hd_auth_login($db,'staff',$pw,'test');hd_auth_update_user($db,$a,2,['role'=>'admin']);check(hd_auth_current($db)===null,'Role session survives');
hd_auth_login($db,'staff',$pw,'test');hd_auth_set_password($db,2,'Changed!Password123',true,'admin');check(hd_auth_current($db)===null,'Reset session survives');
for($i=0;$i<5;$i++)rejects(fn()=>hd_auth_login($db,'missing','bad','test'),401);
rejects(fn()=>hd_auth_login($db,'missing','bad','test'),429);
hd_auth_login($db,'admin',$pw,'test');$_SESSION['last_activity']=time()-1801;check(hd_auth_current($db)===null,'Idle expired session survives');
check(!str_contains(json_encode($db->query('SELECT * FROM hdcc_audit_log')->fetchAll()),$pw),'Audit contains password');
echo "Passed: hashing, two roles, forced password change, CSRF, duplicate account, staff denial, last-admin protection, session revocation, timeout and login throttling.\n";
