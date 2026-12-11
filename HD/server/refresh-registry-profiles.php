<?php
declare(strict_types=1);
require __DIR__.'/lab-sync.php';
$audit=hd_json_file('HD_identification_sources_2026-12-10.json');
$hns=array_column(array_column($audit['patients'],'patient'),'hn');
$db=hd_mysql();
$q=$db->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='pttype'");
$columns=$q->fetchAll(PDO::FETCH_COLUMN);$hasCoverage=in_array('pttype',$columns,true)&&in_array('name',$columns,true);
$reference="CASE WHEN p.death='Y' AND p.deathday BETWEEN '1900-01-01' AND CURRENT_DATE() THEN p.deathday ELSE CURRENT_DATE() END";
$sql="SELECT p.hn,p.sex sex_code,CASE WHEN p.birthday IS NOT NULL AND p.birthday>'1900-01-01' AND p.birthday<=($reference) THEN TIMESTAMPDIFF(YEAR,p.birthday,($reference)) ELSE NULL END age_years,($reference) age_reference_date,
    CASE WHEN p.death='Y' AND p.deathday BETWEEN '1900-01-01' AND CURRENT_DATE() THEN 'at_death' ELSE 'at_check' END age_basis,p.pttype coverage_code,";
$sql.=$hasCoverage?'CONVERT(t.name USING utf8mb4) coverage_name FROM patient p LEFT JOIN pttype t ON t.pttype=p.pttype':'NULL coverage_name FROM patient p';
$sql.=' WHERE p.hn IN ('.implode(',',array_fill(0,count($hns),'?')).') ORDER BY p.hn';
$q=$db->prepare($sql);$q->execute($hns);$patients=$q->fetchAll();
$payload=['checked_at'=>(new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok')))->format(DATE_ATOM),'source'=>'HOSxP patient / pttype',
    'coverage_note'=>'สิทธิตามทะเบียน patient ณ วันที่ตรวจข้อมูล ไม่ใช่การรับรองสิทธิเรียกเก็บ','patients'=>$patients];
file_put_contents(hd_private_dir().'/HD_registry_profiles.json',json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
if(hd_app_enabled())hd_app_snapshot(hd_app_owned_db(),hash('sha256','bootstrap:profiles'),'bootstrap_profiles',$payload['checked_at'],$payload);
echo json_encode(['profile_count'=>count($patients),'coverage_names'=>count(array_filter($patients,fn($p)=>trim((string)$p['coverage_name'])!=='')),
    'unknown_age'=>count(array_filter($patients,fn($p)=>$p['age_years']===null)),'stored_in_application_db'=>hd_app_enabled()]).PHP_EOL;
