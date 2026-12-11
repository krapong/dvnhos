<?php
declare(strict_types=1);
require dirname(__DIR__).'/server/lab-sync.php';
date_default_timezone_set('Asia/Bangkok');
function check(bool $condition,string $label): void { if(!$condition)throw new RuntimeException('Failed: '.$label); }
check(hd_numeric_value('0')===0.0,'zero preserved');
check(hd_numeric_value(' -1.25 ')===-1.25,'signed result');
foreach(['','<5','>1000','1-3','Positive','12 mg/dl','1,234','1e999'] as $value) check(hd_numeric_value($value)===null,'non-scalar is not coerced');
check(hd_result_state(['result'=>'0','head_confirm'=>'Y','item_confirm'=>'Y'])==='confirmed','confirmed zero');
check(hd_result_state(['result'=>'','head_confirm'=>'Y','item_confirm'=>'Y'])==='pending','empty result');
check(hd_result_state(['result'=>'7','head_confirm'=>'Y','item_confirm'=>'N'])==='unconfirmed','item confirmation required');
check(hd_result_state(['result'=>'7','head_confirm'=>'Y','item_confirm'=>'Y','reject_type'=>2])==='rejected','rejected head');
foreach([['2026-02-30','2026-03-01'],['2026-12-01','2026-11-01']] as $range) {
    $failed=false;try{hd_date_range(...$range);}catch(InvalidArgumentException $e){$failed=true;}check($failed,'invalid range');
}
$original=getenv('HD_PRIVATE_DIR');
$dir=sys_get_temp_dir().'/hd-lab-test-'.bin2hex(random_bytes(6));mkdir($dir,0700);
file_put_contents($dir.'/HD_registry_comparison_2026-12-10.json',json_encode(['patients'=>[
    ['database_matches'=>[['hn'=>'0000123','full_name'=>'Test Patient']]],
]]));
putenv('HD_PRIVATE_DIR='.$dir);
try {
    $row=['key'=>'1:53','hn'=>'0000123','state'=>'confirmed','result'=>'33'];
    $one=hd_sync_labs('2026-10-01','2026-10-31',true,fn()=>[$row]);
    check(count($one['results'])===1&&$one['sync_state']==='ok','initial sync');
    $cached=hd_sync_labs('2026-10-01','2026-10-31',false,fn()=>throw new RuntimeException('should not fetch'));
    check(($cached['cache_hit']??false)===true,'poll TTL');
    $age=function() {
        $db=hd_lab_cache();foreach($db->query('SELECT cache_key,payload FROM snapshots')->fetchAll(PDO::FETCH_ASSOC) as $r){$p=json_decode($r['payload'],true);$p['last_success_at']='2000-01-01T00:00:00+07:00';$db->prepare('UPDATE snapshots SET payload=? WHERE cache_key=?')->execute([json_encode($p),$r['cache_key']]);}
    };
    $age();$row['result']='35';
    $corrected=hd_sync_labs('2026-10-01','2026-10-31',true,fn()=>[$row]);
    check(count($corrected['results'])===1&&$corrected['results'][0]['result']==='35','correction replaces result');
    $age();
    $failed=hd_sync_labs('2026-10-01','2026-10-31',true,fn()=>throw new RuntimeException('secret-credential'));
    check($failed['sync_state']==='error'&&$failed['results'][0]['result']==='35','stale cache retained on failure');
    check(!str_contains(json_encode($failed),'secret-credential'),'error does not leak source detail');
    $age();$removed=hd_sync_labs('2026-10-01','2026-10-31',true,fn()=>[]);
    check(count($removed['results'])===0,'source removal reconciled');
    check((int)hd_lab_cache()->query('SELECT COUNT(*) FROM snapshots')->fetchColumn()===1,'idempotent cache key');
}finally{if($original===false)putenv('HD_PRIVATE_DIR');else putenv('HD_PRIVATE_DIR='.$original);}
echo "Passed: typed results, confirmation, dates, TTL, corrected/deleted results, idempotency, failure cache and error redaction.\n";
