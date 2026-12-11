<?php
declare(strict_types=1);
require __DIR__.'/lab-sync.php';
date_default_timezone_set('Asia/Bangkok');
[$start,$end]=hd_date_range($argv[1]??null,$argv[2]??null);
$payload=hd_sync_labs($start,$end,true);
echo json_encode(['state'=>$payload['sync_state'],'registry_count'=>$payload['registry_count']??null,
    'patients_with_orders'=>$payload['patients_with_orders']??null,'result_count'=>count($payload['results']),
    'confirmed_count'=>$payload['confirmed_count']??null,'last_success_at'=>$payload['last_success_at']],JSON_PRETTY_PRINT).PHP_EOL;
exit($payload['sync_state']==='ok'?0:1);
