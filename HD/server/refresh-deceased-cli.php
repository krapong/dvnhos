<?php
require __DIR__.'/deceased.php';
$payload=hd_sync_deceased(true);
if($payload['sync_state']!=='ok'){echo "Death registry sync failed\n";exit(1);}
file_put_contents(hd_private_dir().'/HD_deceased_snapshot.json',json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode(['cohort'=>$payload['cohort_count'],'deceased'=>count($payload['patients']),
 'in_excel'=>count(array_filter($payload['patients'],fn($p)=>$p['in_excel'])),
 'review'=>count(array_filter($payload['patients'],fn($p)=>!empty($p['review_issues']))),'checked_at'=>$payload['checked_at']],JSON_PRETTY_PRINT).PHP_EOL;
