<?php
declare(strict_types=1);
require_once __DIR__.'/lab-sync.php';

function hd_valid_death_date(?string $value): ?string {
    if (!$value || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m)) return null;
    $today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Bangkok')))->format('Y-m-d');
    return checkdate((int)$m[2],(int)$m[3],(int)$m[1]) && $value>='1900-01-01' && $value<=$today ? $value : null;
}
function hd_classify_death(array $patient,array $deathRows,array $ipdRows,array $hd): ?array {
    $flag=strtoupper(trim((string)($patient['death_flag']??'')));
    $patientDate=hd_valid_death_date($patient['death_date']??null);
    $registered=array_values(array_filter($deathRows,fn($r)=>hd_valid_death_date($r['death_date']??null)!==null));
    $inpatient=array_values(array_filter($ipdRows,fn($r)=>hd_valid_death_date($r['death_date']??null)!==null));
    if ($flag!=='Y' && !$registered && !$inpatient) return null;
    $sources=[];if($flag==='Y')$sources[]='patient.death=Y';if($registered)$sources[]='death';if($inpatient)$sources[]='ipt: จำหน่ายเสียชีวิต';
    $date=$patientDate??($registered[0]['death_date']??($inpatient[0]['death_date']??null));
    $dateSource=$patientDate?'patient.deathday':($registered?'death.death_date':($inpatient?'ipt.dchdate':null));
    $allDates=array_values(array_unique(array_filter([$patientDate,...array_column($registered,'death_date'),...array_column($inpatient,'death_date')])));
    $issues=[];
    if($flag!=='Y')$issues[]='พบหลักฐานเสียชีวิต แต่สถานะ patient ยังไม่เป็น Y';
    if(count($allDates)>1)$issues[]='วันที่เสียชีวิตจากแต่ละแหล่งไม่ตรงกัน';
    if(!$date)$issues[]='ยังไม่มีวันที่เสียชีวิตที่ใช้กรองได้';
    $first=[];$last=[];
    foreach(['hd_charge','opd_hd_procedure','ipd_hd_procedure','hd_services'] as $source) foreach($hd['evidence'][$source]??[] as $row){if(!empty($row['first_date']))$first[]=$row['first_date'];if(!empty($row['last_date']))$last[]=$row['last_date'];}
    if(!$first)return null; // Never identify dialysis patients from diagnosis/CKD alone.
    if($date&&min($first)>$date)$issues[]='หลักฐาน HD ที่พบเริ่มหลังวันที่เสียชีวิต ต้องตรวจสอบ';
    if($date&&$last&&max($last)>$date)$issues[]='พบประวัติ HD หลังวันที่เสียชีวิต ต้องตรวจสอบ';
    $ans=[];foreach([...$registered,...$inpatient] as $row)if($row['death_date']===$date&&!empty($row['an']))$ans[]=(string)$row['an'];
    return ['hn'=>(string)$patient['hn'],'hn_key'=>ltrim((string)$patient['hn'],'0')?:'0','name'=>$patient['name'],
        'death_flag'=>$flag,'death_date'=>$date,'death_date_source'=>$dateSource,'death_an'=>implode(', ',array_unique($ans)),
        'in_excel'=>$hd['in_excel'],'sources'=>$sources,'source_dates'=>$allDates,'review_issues'=>$issues,
        'first_hd_date'=>min($first),'last_hd_date'=>$last?max($last):null,
        'hd_sources'=>array_values(array_intersect(['hd_charge','opd_hd_procedure','ipd_hd_procedure','hd_services'],array_keys($hd['evidence']))),
    ];
}
function hd_fetch_deceased(): array {
    $audit=hd_json_file('HD_identification_sources_2026-12-10.json');
    $cohort=[];foreach($audit['patients'] as $row)if($row['has_hd_procedure_or_charge_or_service'])$cohort[(string)$row['patient']['hn']]=$row;
    $markers=implode(',',array_fill(0,count($cohort),'?'));
    $db=hd_mysql();
    $p=$db->prepare("SELECT hn,CONVERT(CONCAT_WS('',pname,fname,CONCAT(' ',lname)) USING utf8mb4) name,death death_flag,deathday death_date FROM patient WHERE hn IN ($markers)");$p->execute(array_keys($cohort));$patients=$p->fetchAll();
    $d=$db->prepare("SELECT hn,an,death_date FROM death WHERE hn IN ($markers) ORDER BY death_date DESC,death_id DESC");$d->execute(array_keys($cohort));$registered=[];foreach($d as $row)$registered[$row['hn']][]=$row;
    // Verified against this hospital's dchtype/dchstts dictionaries: 08/09 death types; status 09 Dead.
    $i=$db->prepare("SELECT hn,an,dchdate death_date,dchtype,dchstts FROM ipt WHERE hn IN ($markers) AND (dchtype IN ('08','09') OR dchstts='09') ORDER BY dchdate DESC,an DESC");$i->execute(array_keys($cohort));$ipd=[];foreach($i as $row)$ipd[$row['hn']][]=$row;
    $rows=[];foreach($patients as $patient){$row=hd_classify_death($patient,$registered[$patient['hn']]??[],$ipd[$patient['hn']]??[],$cohort[$patient['hn']]);if($row)$rows[]=$row;}
    usort($rows,fn($a,$b)=>strcmp($b['death_date']??'',$a['death_date']??'')?:strcmp($a['hn'],$b['hn']));
    return ['sync_state'=>'ok','checked_at'=>(new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok')))->format(DATE_ATOM),
        'cohort_count'=>count($cohort),'cohort_checked_at'=>$audit['checked_at'],'patients'=>$rows,
        'definition'=>'ผู้มีหลักฐานบริการ/ค่าบริการ/หัตถการ HD ในกลุ่มที่สำรวจ และพบสถานะหรือทะเบียนหรือการจำหน่ายเสียชีวิต ไม่ได้ระบุว่าเสียชีวิตจากการฟอกไต'];
}
function hd_sync_deceased(bool $force=false): array {
    $cache=hd_lab_cache();$key='deceased-hd-v1';$previous=hd_read_cache($cache,$key);
    if($previous&&time()-strtotime($previous['checked_at'])<($force?5:60))return $previous;
    try {
        $payload=hd_fetch_deceased();
        hd_app_store_deceased($payload);
        $cache->prepare('INSERT INTO snapshots(cache_key,synced_at,payload) VALUES(?,?,?) ON CONFLICT(cache_key) DO UPDATE SET synced_at=excluded.synced_at,payload=excluded.payload')->execute([$key,$payload['checked_at'],json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)]);
        return $payload;
    } catch(Throwable $e){return array_merge($previous?:['patients'=>[],'checked_at'=>null],['sync_state'=>'error','message'=>'ตรวจทะเบียนผู้เสียชีวิตจาก HOSxP ไม่สำเร็จ แสดงข้อมูลครั้งก่อนถ้ามี']);}
}
