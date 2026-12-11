<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/server/auth.php';
require_once dirname(__DIR__).'/server/auth-pages.php';
require_once dirname(__DIR__).'/server/lab-sync.php';
date_default_timezone_set('Asia/Bangkok');
ini_set('display_errors','0');header('X-HD-Application: HD-Command-Center');
hd_auth_session();
$path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);$method=$_SERVER['REQUEST_METHOD'];$api=str_starts_with($path,'/api/');
function hd_redirect(string $to):never{header('Location: '.$to,true,303);exit;}
function hd_reply(array $value):never{header('Content-Type: application/json; charset=utf-8');echo json_encode($value,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);exit;}
try{
    $db=hd_app_owned_db();$user=hd_auth_current($db,!$api);
    if((int)($_SERVER['CONTENT_LENGTH']??0)>16384)throw new HdAuthError(413,'คำขอมีขนาดใหญ่เกินไป');
    $input=$_POST;
    if($api&&in_array($method,['POST','PATCH'],true)){
        try{$input=json_decode(file_get_contents('php://input'),true,32,JSON_THROW_ON_ERROR);}catch(Throwable $e){throw new HdAuthError(400,'ข้อมูลไม่ถูกต้อง');}
        if(!is_array($input)||array_is_list($input))throw new HdAuthError(400,'ข้อมูลไม่ถูกต้อง');
    }
    if(!in_array($method,['GET','HEAD'],true))hd_auth_csrf($_SERVER['HTTP_X_CSRF_TOKEN']??($input['csrf']??null));
    if($path==='/login'){
        if($user)hd_redirect($user['must_change_password']?'/change-password':'/');
        if($method==='POST'){$user=hd_auth_login($db,(string)($input['username']??''),(string)($input['password']??''),$_SERVER['REMOTE_ADDR']);hd_redirect($user['must_change_password']?'/change-password':'/');}
        if(!in_array($method,['GET','HEAD'],true))throw new HdAuthError(405,'Method not allowed');
        hd_auth_page('login');exit;
    }
    if($path==='/logout'){
        if($method!=='POST')throw new HdAuthError(405,'Method not allowed');
        if($user)hd_auth_audit($db,$user['username'],'logout',(int)$user['user_id']);hd_auth_forget();hd_redirect('/login');
    }
    if(!$user){if($api)throw new HdAuthError(401,'กรุณาเข้าสู่ระบบ');hd_redirect('/login');}
    if($path==='/change-password'){
        if($method==='POST'){
            if(!password_verify((string)($input['current_password']??''),$user['password_hash']))throw new HdAuthError(422,'รหัสผ่านปัจจุบันไม่ถูกต้อง');
            if(($input['new_password']??'')!==($input['confirm_password']??null))throw new HdAuthError(422,'ยืนยันรหัสผ่านไม่ตรงกัน');
            $user=hd_auth_set_password($db,(int)$user['user_id'],(string)($input['new_password']??''),false,$user['username']);
            session_regenerate_id(true);$_SESSION['auth_version']=(int)$user['auth_version'];$_SESSION['csrf']=bin2hex(random_bytes(32));hd_redirect('/');
        }
        if(!in_array($method,['GET','HEAD'],true))throw new HdAuthError(405,'Method not allowed');
        hd_auth_page('password');exit;
    }
    if($path==='/api/auth/me')hd_reply(['user'=>hd_auth_public($user),'csrf'=>$_SESSION['csrf']]);
    if($path==='/api/auth/touch'){
        if($method!=='POST')throw new HdAuthError(405,'Method not allowed');$_SESSION['last_activity']=time();hd_reply(['ok'=>true]);
    }
    hd_auth_require($user);
    if(str_starts_with($path,'/api/workflow')){
        require_once dirname(__DIR__).'/server/workflow.php';
        hd_reply(hd_wf_dispatch($db,$user,$path,$method,$input));
    }
    if(str_starts_with($path,'/api/users')){
        hd_auth_require($user,'admin');
        if($path==='/api/users'){
            if($method==='GET')hd_reply(['users'=>array_map('hd_auth_public',$db->query('SELECT * FROM hdcc_users ORDER BY username')->fetchAll())]);
            if($method==='POST')hd_reply(['user'=>hd_auth_create_user($db,$input,$user['username'])]);
        }elseif(preg_match('~^/api/users/([1-9][0-9]*)(/reset-password)?$~D',$path,$m)){
            $id=(int)$m[1];
            if(empty($m[2])&&$method==='PATCH')hd_reply(['user'=>hd_auth_update_user($db,$user,$id,$input)]);
            if(!empty($m[2])&&$method==='POST'){
                if($id===(int)$user['user_id'])throw new HdAuthError(422,'กรุณาใช้เมนูเปลี่ยนรหัสผ่านสำหรับบัญชีตนเอง');
                hd_reply(['user'=>hd_auth_public(hd_auth_set_password($db,$id,(string)($input['password']??''),true,$user['username']))]);
            }
        }
        throw new HdAuthError(405,'Method not allowed');
    }
    if(!in_array($method,['GET','HEAD'],true))throw new HdAuthError(405,'Method not allowed');
    if(in_array($path,['/api/labs','/api/deceased'],true)){
        session_write_close();
        if($path==='/api/deceased'){require_once dirname(__DIR__).'/server/deceased.php';hd_reply(hd_sync_deceased(($_GET['force']??'')==='1'));}
        [$start,$end]=hd_date_range($_GET['start']??null,$_GET['end']??null);hd_reply(hd_sync_labs($start,$end,($_GET['force']??'')==='1'));
    }
    $identity=['user'=>hd_auth_public($user),'role'=>$user['role'],'csrf'=>$_SESSION['csrf']];session_write_close();
    $html=file_get_contents(hd_private_dir().'/HD_Command_Center_private.html');if($html===false)throw new RuntimeException('Viewer missing');
    $html=hd_app_replace_bootstrap($html,hd_app_bootstrap_script($user['role']==='admin'));
    $head='<script>window.hdAuth='.json_encode($identity,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR).';</script><link rel="stylesheet" href="/auth-ui.css">';
    $html=str_replace('</head>',$head.'</head>',$html);
    header('Content-Type: text/html; charset=utf-8');
    echo str_replace('</body>','<script src="/auth-ui.js"></script><script src="/users.js"></script><script src="/workflow.js"></script><script src="/live-lab-sync.js"></script></body>',$html);
}catch(HdAuthError $e){
    http_response_code($e->status);
    if($api)hd_reply(['message'=>$e->getMessage()]);
    if($e->status===428)hd_redirect('/change-password');
    if(in_array($path,['/login','/change-password'],true)){hd_auth_page($path==='/login'?'login':'password',$e->getMessage(),(string)($_POST['username']??''));exit;}
    header('Content-Type: text/plain; charset=utf-8');echo $e->getMessage();
}catch(InvalidArgumentException $e){http_response_code(400);hd_reply(['message'=>'ช่วงวันที่ไม่ถูกต้อง']);}
catch(Throwable $e){http_response_code(503);if($api)hd_reply(['message'=>'ระบบยังไม่พร้อมใช้งาน กรุณาลองใหม่']);header('Content-Type: text/plain; charset=utf-8');echo 'ระบบยังไม่พร้อมใช้งาน กรุณาติดต่อผู้ดูแลระบบ';}
