<?php
declare(strict_types=1);
require __DIR__.'/app-db.php';
require_once __DIR__.'/lab-sync.php';
if(($argv[1]??'')!=='--apply'){fwrite(STDERR,"Use --apply after checking target database and table-name collisions.\n");exit(1);}
$config=hd_app_db_config();$db=hd_app_db();
function hd_existing_schema(PDO $db,string $schema):array{
    $q=$db->prepare('SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,ORDINAL_POSITION');$q->execute([$schema]);return $q->fetchAll();
}
$before=hd_existing_schema($db,$config['database']);$tables=array_unique(array_column($before,'TABLE_NAME'));
foreach($tables as $table)if(str_starts_with(strtolower($table),'hdcc_'))throw new RuntimeException('Stop: hdcc_ table already exists; inspect ownership before continuing');
$sql=file_get_contents(dirname(__DIR__).'/sql/hdcc_application_schema.sql');
$sql=preg_replace('/--[^\n]*/','',$sql);$statements=array_filter(array_map('trim',explode(';',$sql)));
foreach($statements as $statement)if(!preg_match('/^(CREATE\s+TABLE|INSERT\s+INTO)\s+hdcc_[a-z_]+\b/i',$statement))throw new RuntimeException('Unexpected migration target');
$dir=hd_private_dir().'/runtime';if(!is_dir($dir))mkdir($dir,0700,true);
file_put_contents($dir.'/app-db-schema-before.json',json_encode($before,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT));
foreach($statements as $statement)$db->exec($statement);
$after=hd_existing_schema($db,$config['database']);
$oldAfter=array_values(array_filter($after,fn($r)=>!str_starts_with(strtolower($r['TABLE_NAME']),'hdcc_')));
if($before!==$oldAfter)throw new RuntimeException('Existing schema metadata changed; inspect before proceeding');
echo json_encode(['database'=>$config['database'],'host'=>$config['host'],'existing_tables'=>count($tables),
 'new_hdcc_tables'=>count(array_unique(array_column($after,'TABLE_NAME')))-count($tables),'existing_columns_unchanged'=>true],JSON_PRETTY_PRINT).PHP_EOL;
