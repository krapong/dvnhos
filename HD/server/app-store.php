<?php
declare(strict_types=1);
require_once __DIR__.'/app-db.php';

function hd_app_enabled():bool{return getenv('HD_APP_DB_ENABLED')==='1';}
function hd_app_owned_db():PDO{
    $db=hd_app_db();$marker=$db->query('SELECT application_key FROM hdcc_schema_versions WHERE version_no=1')->fetchColumn();
    if($marker!=='hd-command-center')throw new RuntimeException('Application schema ownership not verified');
    return $db;
}
function hd_app_time(?string $time=null):string{return (new DateTimeImmutable($time??'now',new DateTimeZone('Asia/Bangkok')))->setTimezone(new DateTimeZone('Asia/Bangkok'))->format('Y-m-d H:i:s');}
function hd_app_patient(PDO $db,string $hn,string $name):int{
    $now=hd_app_time();
    $q=$db->prepare('INSERT INTO hdcc_patients(source_system,hn,full_name,created_at,updated_at) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE full_name=VALUES(full_name),updated_at=VALUES(updated_at)');
    $q->execute(['hosxp:maechaem',$hn,$name,$now,$now]);
    $q=$db->prepare('SELECT patient_id FROM hdcc_patients WHERE source_system=? AND hn=?');$q->execute(['hosxp:maechaem',$hn]);return (int)$q->fetchColumn();
}
function hd_app_registry():array{
    $db=hd_app_owned_db();
    $rows=$db->query("SELECT DISTINCT p.hn,p.full_name name FROM hdcc_patients p JOIN hdcc_hd_registry r ON r.patient_id=p.patient_id WHERE r.sync_labs=1 AND r.status_code<>'pending_review' AND p.source_system='hosxp:maechaem' ORDER BY p.hn")->fetchAll();
    if(!$rows)throw new RuntimeException('No approved Lab sync registry in application database');
    $result=[];foreach($rows as $row)$result[(string)$row['hn']]=$row;return $result;
}
function hd_app_file_key(string $file):?string{
    return ['HD_identification_sources_2026-12-10.json'=>'bootstrap:audit','HD_registry_comparison_2026-12-10.json'=>'bootstrap:comparison',
        'HD_admissions_snapshot.json'=>'bootstrap:admissions','HD_period_snapshot.json'=>'bootstrap:period','HD_deceased_snapshot.json'=>'bootstrap:deaths','HD_registry_profiles.json'=>'bootstrap:profiles'][$file]??null;
}
function hd_app_json_file(string $file):array{
    $key=hd_app_file_key($file);if(!$key)throw new RuntimeException('Unknown application snapshot');
    $db=hd_app_owned_db();$q=$db->prepare('SELECT payload FROM hdcc_snapshots WHERE cache_key=?');$q->execute([hash('sha256',$key)]);$payload=$q->fetchColumn();
    if($payload===false)throw new RuntimeException('Application snapshot not initialized');
    return json_decode($payload,true,512,JSON_THROW_ON_ERROR);
}
function hd_app_bootstrap_script(bool $includeStorage=true):string{
    $files=['hdAuditSnapshot'=>'HD_identification_sources_2026-12-10.json','hdComparisonSnapshot'=>'HD_registry_comparison_2026-12-10.json',
        'hdAdmissionsSnapshot'=>'HD_admissions_snapshot.json','hdPeriodSnapshot'=>'HD_period_snapshot.json','hdDeathSnapshot'=>'HD_deceased_snapshot.json','hdRegistryProfiles'=>'HD_registry_profiles.json'];
    $script='';foreach($files as $variable=>$file)$script.='window.'.$variable.'='.json_encode(hd_app_json_file($file),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR).';';
    if($includeStorage){$config=hd_app_db_config();$script.='window.hdAppStorage='.json_encode(['enabled'=>true,'engine'=>'MySQL/MariaDB','host'=>$config['host'],'port'=>$config['port'],'database'=>$config['database'],'prefix'=>'hdcc_'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR).';';}
    return '<script id="private-clinical-data">'.$script.'</script>';
}
function hd_app_replace_bootstrap(string $html,string $script):string{
    $marker='<script id="private-clinical-data">';$start=strpos($html,$marker);
    if($start===false)throw new RuntimeException('Application data block missing');
    $end=strpos($html,'</script>',$start+strlen($marker));
    if($end===false)throw new RuntimeException('Application data block incomplete');
    return substr($html,0,$start).$script.substr($html,$end+strlen('</script>'));
}
function hd_app_snapshot(PDO $db,string $key,string $type,string $at,array $payload):void{
    $q=$db->prepare('INSERT INTO hdcc_snapshots(cache_key,snapshot_type,synced_at,payload) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE snapshot_type=VALUES(snapshot_type),synced_at=VALUES(synced_at),payload=VALUES(payload)');
    $q->execute([$key,$type,hd_app_time($at),json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
}
function hd_app_store_labs(array $payload,string $cacheKey,?PDO $db=null):void{
    if(!$db&&!hd_app_enabled())return;
    $db??=hd_app_owned_db();$db->beginTransaction();
    try{
        $ids=[];foreach($payload['registry'] as $p)$ids[(string)$p['hn']]=hd_app_patient($db,(string)$p['hn'],$p['name']);
        $columns=['patient_id','source_system','lab_order_number','lab_items_code','item_name','result_raw','unit_text','reference_raw','order_date','report_at','approve_at','result_state','source_payload','synced_at'];
        $data=[];$keys=[];$synced=hd_app_time($payload['last_success_at']);
        $dt=fn($date,$time)=>$date&&$date!=='0000-00-00'?$date.' '.($time?:'00:00:00'):null;
        foreach($payload['results'] as $r){
            $hn=(string)$r['hn'];if(!isset($ids[$hn]))throw new RuntimeException('Lab HN outside sync registry');
            $data[]=[$ids[$hn],'hosxp:maechaem',$r['lab_order_number'],(string)$r['lab_items_code'],$r['item_name'],$r['result'],$r['unit'],$r['reference_range'],$r['order_date'],$dt($r['report_date'],$r['report_time']),$dt($r['approve_date'],$r['approve_time']),$r['state'],json_encode($r,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$synced];
            $keys[]=$r['lab_order_number'].':'.$r['lab_items_code'];
        }
        $updates=implode(',',array_map(fn($c)=>"$c=VALUES($c)",array_filter($columns,fn($c)=>!in_array($c,['source_system','lab_order_number','lab_items_code'],true))));
        foreach(array_chunk($data,100) as $chunk){
            $tuple='('.implode(',',array_fill(0,count($columns),'?')).')';
            $q=$db->prepare('INSERT INTO hdcc_lab_results('.implode(',',$columns).') VALUES '.implode(',',array_fill(0,count($chunk),$tuple)).' ON DUPLICATE KEY UPDATE '.$updates);
            $q->execute(array_merge(...$chunk));
        }
        // Reconcile removals only inside this source, this cohort and this selected date range.
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $sql="DELETE FROM hdcc_lab_results WHERE source_system=? AND patient_id IN ($marks) AND order_date BETWEEN ? AND ?";
        $params=['hosxp:maechaem',...array_values($ids),$payload['start'],$payload['end']];
        if($keys){$sql.=' AND CONCAT(lab_order_number,\':\',lab_items_code) NOT IN ('.implode(',',array_fill(0,count($keys),'?')).')';$params=[...$params,...$keys];}
        $db->prepare($sql)->execute($params);
        hd_app_snapshot($db,$cacheKey,'labs',$payload['last_success_at'],$payload);
        $db->prepare('INSERT INTO hdcc_sync_log(sync_type,attempted_at,completed_at,range_start,range_end,outcome,record_count) VALUES(?,?,?,?,?,?,?)')->execute(['labs',$synced,$synced,$payload['start'],$payload['end'],'ok',count($payload['results'])]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function hd_app_store_deceased(array $payload,?PDO $db=null):void{
    if(!$db&&!hd_app_enabled())return;
    $db??=hd_app_owned_db();$db->beginTransaction();
    try{
        $now=hd_app_time($payload['checked_at']);
        foreach($payload['patients'] as $p){
            $id=hd_app_patient($db,$p['hn'],$p['name']);
            $q=$db->prepare("INSERT INTO hdcc_deceased_registry(patient_id,death_date,related_an,confirmation_source,source_payload,review_required,verified_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE death_date=IF(confirmation_source='manual_import',death_date,VALUES(death_date)),related_an=IF(confirmation_source='manual_import',related_an,VALUES(related_an)),source_payload=VALUES(source_payload),review_required=IF(confirmation_source='manual_import',review_required,VALUES(review_required)),verified_at=IF(confirmation_source='manual_import',verified_at,VALUES(verified_at)),updated_at=VALUES(updated_at)");
            $q->execute([$id,$p['death_date'],$p['death_an']?:null,'hosxp',json_encode($p,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$p['review_issues']?1:0,$p['review_issues']?null:$now,$now,$now]);
        }
        hd_app_snapshot($db,hash('sha256','deceased-hd-v1'),'deceased',$payload['checked_at'],$payload);
        hd_app_snapshot($db,hash('sha256','bootstrap:deaths'),'bootstrap_deaths',$payload['checked_at'],$payload);
        $db->prepare('INSERT INTO hdcc_sync_log(sync_type,attempted_at,completed_at,outcome,record_count) VALUES(?,?,?,?,?)')->execute(['deceased',$now,$now,'ok',count($payload['patients'])]);
        $db->commit();
    }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
