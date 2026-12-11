<?php
declare(strict_types=1);
require __DIR__.'/workflow.php';require __DIR__.'/lab-sync.php';
$db=hd_app_owned_db();$today=hd_wf_today();$d=hd_wf_data($db,substr($today,0,7).'-01',$today);
$counts=[];foreach(['hdcc_status_events','hdcc_dialysis_sessions','hdcc_lab_plans'] as $table)$counts[$table]=(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
echo json_encode(['patients'=>count($d['patients']),'summary'=>$d['summary'],'stored_workflow_rows'=>$counts,'available_lab_items'=>count($d['lab_items']),'lab_data_at'=>$d['lab_data_at']],JSON_PRETTY_PRINT).PHP_EOL;
