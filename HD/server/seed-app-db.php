<?php
declare(strict_types=1);
require_once __DIR__.'/lab-sync.php';require_once __DIR__.'/app-store.php';
$db=hd_app_owned_db();$audit=hd_json_file('HD_identification_sources_2026-12-10.json');$now=hd_app_time();
$db->beginTransaction();
try{
    foreach($audit['patients'] as $p){
        $id=hd_app_patient($db,$p['patient']['hn'],$p['patient']['name']);
        $sources=[['hosxp_evidence','historical_hd',0]];
        if($p['in_excel'])$sources[]=['excel_baseline','listed',1];
        foreach($sources as [$source,$status,$sync]){
            $check=$db->prepare('SELECT registry_id FROM hdcc_hd_registry WHERE patient_id=? AND registration_source=?');$check->execute([$id,$source]);
            if(!$check->fetchColumn())$db->prepare('INSERT INTO hdcc_hd_registry(patient_id,registration_source,status_code,sync_labs,evidence_text,created_at,updated_at) VALUES(?,?,?,?,?,?,?)')->execute([$id,$source,$status,$sync,json_encode($p['evidence'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$now,$now]);
        }
    }
    $db->prepare('INSERT INTO hdcc_audit_log(actor_identifier,action_code,entity_type,change_payload,created_at) VALUES(?,?,?,?,?)')->execute(['local-setup','seed_historical_registry','hdcc_hd_registry',json_encode(['hd_patients'=>count($audit['patients']),'excel_baseline'=>22]),$now]);
    $db->commit();
}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
$deathFile=hd_private_dir().'/HD_deceased_snapshot.json';if(is_file($deathFile))hd_app_store_deceased(json_decode(file_get_contents($deathFile),true,512,JSON_THROW_ON_ERROR),$db);
foreach(['HD_identification_sources_2026-12-10.json','HD_registry_comparison_2026-12-10.json','HD_admissions_snapshot.json','HD_period_snapshot.json','HD_deceased_snapshot.json'] as $file){
    $key=hd_app_file_key($file);$payload=json_decode(file_get_contents(hd_private_dir().'/'.$file),true,512,JSON_THROW_ON_ERROR);
    hd_app_snapshot($db,hash('sha256',$key),str_replace(':','_',$key),$now,$payload);
}
$local=hd_lab_cache();$snapshots=$local->query('SELECT cache_key,payload FROM snapshots ORDER BY synced_at ASC')->fetchAll(PDO::FETCH_ASSOC);
$copied=0;foreach($snapshots as $snapshot){$p=json_decode($snapshot['payload'],true,512,JSON_THROW_ON_ERROR);if(isset($p['registry'],$p['results'])&&($p['sync_state']??'')==='ok'){hd_app_store_labs($p,$snapshot['cache_key'],$db);$copied++;}}
$counts=[];foreach(['hdcc_patients','hdcc_hd_registry','hdcc_deceased_registry','hdcc_lab_results','hdcc_snapshots'] as $table)$counts[$table]=(int)$db->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
echo json_encode(['stored_counts'=>$counts,'copied_lab_snapshots'=>$copied],JSON_PRETTY_PRINT).PHP_EOL;
