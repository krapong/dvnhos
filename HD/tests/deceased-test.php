<?php
declare(strict_types=1);
require dirname(__DIR__).'/server/deceased.php';
function verify(bool $value,string $message):void{if(!$value)throw new RuntimeException($message);}
$hd=['in_excel'=>false,'evidence'=>['hd_charge'=>[['first_date'=>'2024-01-01','last_date'=>'2025-01-01']]]];
$patient=['hn'=>'000001','name'=>'Test','death_flag'=>'N','death_date'=>null];
verify(hd_classify_death($patient,[],[],$hd)===null,'Living HD patient must not enter deceased registry');
$patient['death_flag']='Y';$patient['death_date']='2025-02-01';
$confirmed=hd_classify_death($patient,[],[],$hd);
verify($confirmed['death_date']==='2025-02-01'&&!$confirmed['review_issues'],'Confirmed death with prior HD');
$noHD=['in_excel'=>true,'evidence'=>[]];
verify(hd_classify_death($patient,[],[],$noHD)===null,'Death/Excel/CKD without HD evidence must not qualify');
$patient['death_flag']='N';$patient['death_date']=null;
$inpatient=hd_classify_death($patient,[],[['death_date'=>'2025-02-01','an'=>'0000099']],$hd);
verify($inpatient['death_an']==='0000099'&&count($inpatient['review_issues'])===1,'IPD death preserves AN and flags stale patient status');
$patient['death_flag']='Y';$patient['death_date']='2025-02-01';
$conflict=hd_classify_death($patient,[['death_date'=>'2025-02-02','an'=>'0000088']],[],$hd);
verify(count($conflict['review_issues'])===1&&$conflict['death_an']==='','Conflicting dates must not attach unrelated AN');
$patient['death_date']='0000-00-00';
$unknown=hd_classify_death($patient,[],[],$hd);
verify($unknown['death_date']===null&&!empty($unknown['review_issues']),'Unknown death date is explicit');
verify(hd_valid_death_date('2099-01-01')===null&&hd_valid_death_date('2025-02-30')===null,'Invalid/future dates');
echo "Passed: living exclusion, HD requirement, death sources, date conflicts, AN, unknown and invalid dates.\n";
