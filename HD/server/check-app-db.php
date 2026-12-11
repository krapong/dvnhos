<?php
declare(strict_types=1);
require __DIR__.'/app-db.php';
// Read-only inventory. This command does not execute the schema or mutate existing tables.
try{
    $config=hd_app_db_config();$db=hd_app_db();
    $stmt=$db->prepare('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME');
    $stmt->execute([$config['database']]);$tables=$stmt->fetchAll(PDO::FETCH_COLUMN);
    $reserved=array_values(array_filter($tables,fn($name)=>str_starts_with(strtolower($name),'hdcc_')));
    echo json_encode(['host'=>$config['host'],'port'=>$config['port'],'database'=>$config['database'],
        'connected'=>true,'existing_table_count'=>count($tables),'hdcc_name_collisions'=>$reserved,
        'ready_for_new_schema'=>!$reserved,'schema_applied'=>false],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,"Application database check failed. Verify the separate HD_APP_DB_* credential and connection settings.\n");exit(1);}
