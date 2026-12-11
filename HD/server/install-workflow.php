<?php
declare(strict_types=1);
require __DIR__.'/app-store.php';
if(($argv[1]??'')!=='--apply')exit("Use --apply\n");
$db=hd_app_owned_db();
if($db->query('SELECT COUNT(*) FROM hdcc_schema_versions WHERE version_no=3')->fetchColumn())exit("Workflow schema already installed.\n");
$names=['hdcc_status_events','hdcc_dialysis_sessions','hdcc_lab_plans'];
$q=$db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME IN (?,?,?)');$q->execute([hd_app_db_config()['database'],...$names]);if($q->fetchColumn())throw new RuntimeException('Stop: table name exists without ownership marker');
$sql=preg_replace('/--[^\n]*/','',file_get_contents(dirname(__DIR__).'/sql/hdcc_workflow_schema.sql'));
$sql=ltrim($sql,"\xEF\xBB\xBF");
foreach(array_filter(array_map('trim',explode(';',$sql))) as $s){if(!preg_match('/^CREATE TABLE (hdcc_status_events|hdcc_dialysis_sessions|hdcc_lab_plans)\b/',$s))throw new RuntimeException('Unexpected table');$db->exec($s);}
$db->prepare('INSERT INTO hdcc_schema_versions(version_no,application_key,installed_at) VALUES(3,?,?)')->execute(['hd-command-center',hd_app_time()]);
echo "Installed 3 HD workflow tables; no patient status or clinical plans assigned automatically.\n";
