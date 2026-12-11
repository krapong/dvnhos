<?php
declare(strict_types=1);

/** Separate application storage; never reuse the HOSxP source credential. */
function hd_app_db_config(): array {
    $port=(int)(getenv('HD_APP_DB_PORT')?:3306);
    if($port<1||$port>65535)throw new InvalidArgumentException('Invalid application database port');
    $name=getenv('HD_APP_DB_NAME')?:'nursing_center';
    if(!preg_match('/^[a-zA-Z0-9_]+$/D',$name))throw new InvalidArgumentException('Invalid application database name');
    return ['host'=>getenv('HD_APP_DB_HOST')?:'10.0.2.14','port'=>$port,'database'=>$name,
        'user'=>getenv('HD_APP_DB_USER')?:'','password'=>getenv('HD_APP_DB_PASSWORD')?:''];
}
function hd_app_db(): PDO {
    $config=hd_app_db_config();
    if($config['user']===''||$config['password']==='')throw new RuntimeException('Application database credential is not configured');
    $db=new PDO('mysql:host='.$config['host'].';port='.$config['port'].';dbname='.$config['database'].';charset=utf8mb4',
        $config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>10]);
    $db->exec('SET NAMES utf8mb4');
    return $db;
}

