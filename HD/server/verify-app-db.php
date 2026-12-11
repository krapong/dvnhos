<?php
declare(strict_types=1);
require __DIR__.'/lab-sync.php';
$db=hd_app_owned_db();$config=hd_app_db_config();
$before=json_decode(file_get_contents(hd_private_dir().'/runtime/app-db-schema-before.json'),true,512,JSON_THROW_ON_ERROR);
$q=$db->prepare("SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,ORDINAL_POSITION");$q->execute([$config['database']]);
$columns=$q->fetchAll();$old=array_values(array_filter($columns,fn($r)=>!str_starts_with(strtolower($r['TABLE_NAME']),'hdcc_')));
if($before!==$old)throw new RuntimeException('Existing column metadata differs');
$duplicateLabs=(int)$db->query('SELECT COUNT(*) FROM (SELECT source_system,lab_order_number,lab_items_code FROM hdcc_lab_results GROUP BY source_system,lab_order_number,lab_items_code HAVING COUNT(*)>1) duplicate_rows')->fetchColumn();
if($duplicateLabs!==0)throw new RuntimeException('Duplicate Lab results');
$orphans=(int)$db->query('SELECT COUNT(*) FROM hdcc_deceased_registry d LEFT JOIN hdcc_patients p ON p.patient_id=d.patient_id WHERE p.patient_id IS NULL')->fetchColumn();
if($orphans!==0)throw new RuntimeException('Deceased registry has missing patient');
$counts=[];foreach(['hdcc_patients','hdcc_deceased_registry','hdcc_lab_results','hdcc_snapshots','hdcc_sync_log'] as $table)$counts[$table]=(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
echo json_encode(['host'=>$config['host'],'database'=>$config['database'],'existing_tables_unchanged'=>count(array_unique(array_column($old,'TABLE_NAME'))),
 'new_hdcc_tables'=>count(array_unique(array_column(array_filter($columns,fn($r)=>str_starts_with(strtolower($r['TABLE_NAME']),'hdcc_')),'TABLE_NAME'))),
 'lab_sync_registry'=>count(hd_app_registry()),'duplicate_lab_keys'=>$duplicateLabs,'missing_patient_links'=>$orphans,'stored_counts'=>$counts],JSON_PRETTY_PRINT).PHP_EOL;
