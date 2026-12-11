<?php
declare(strict_types=1);
require_once __DIR__.'/auth.php';
const HD_WF_STATUSES=['active','paused','transferred_in','transferred_out','deceased'];
function hd_wf_date(mixed $value,bool $past=false):string{
 if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))throw new HdAuthError(422,'กรุณาระบุวันที่ ค.ศ. ให้ถูกต้อง');
 $d=DateTimeImmutable::createFromFormat('!Y-m-d',$value,new DateTimeZone('Asia/Bangkok'));
 if(!$d||$d->format('Y-m-d')!==$value||$value<'1900-01-01'||($past&&$value>hd_wf_today()))throw new HdAuthError(422,'วันที่ไม่ถูกต้องหรือเป็นวันในอนาคต');return $value;
}
function hd_wf_today():string{return substr(hd_app_time(),0,10);}
function hd_wf_text(mixed $v,int $max,bool $required=false):string{
 if(!is_string($v)||mb_strlen(trim($v))>$max||($required&&trim($v)===''))throw new HdAuthError(422,'ข้อความไม่ครบหรือยาวเกินกำหนด');return trim($v);
}
function hd_wf_id(mixed $v):int{if(filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false)throw new HdAuthError(422,'รหัสรายการไม่ถูกต้อง');return (int)$v;}
function hd_wf_patient(PDO $db,int $id,bool $lock=false):array{
 $q=$db->prepare('SELECT * FROM hdcc_patients WHERE patient_id=?'.($lock&&$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));$q->execute([$id]);$p=$q->fetch();
 if(!$p||$p['source_system']!=='hosxp:maechaem')throw new HdAuthError(404,'ไม่พบผู้ป่วยในทะเบียน HD');return $p;
}
function hd_wf_audit(PDO $db,array $user,string $action,string $entity,int $id,array $change):void{
 $db->prepare('INSERT INTO hdcc_audit_log(actor_identifier,action_code,entity_type,entity_identifier,change_payload,created_at) VALUES(?,?,?,?,?,?)')->execute([$user['username'],$action,$entity,(string)$id,json_encode($change,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),hd_app_time()]);
}
function hd_wf_latest(PDO $db,int $id,string $asOf):?array{
 $q=$db->prepare('SELECT * FROM hdcc_status_events WHERE patient_id=? AND effective_date<=? ORDER BY effective_date DESC,event_id DESC LIMIT 1');$q->execute([$id,$asOf]);return $q->fetch()?:null;
}
function hd_wf_registry(PDO $db,string $asOf):array{
 $rows=$db->query("SELECT p.patient_id,p.hn,p.full_name,d.death_date,d.confirmation_source FROM hdcc_patients p LEFT JOIN hdcc_deceased_registry d ON d.patient_id=p.patient_id WHERE p.source_system='hosxp:maechaem' ORDER BY p.hn")->fetchAll();
 foreach($rows as &$p){$id=(int)$p['patient_id'];$p['patient_id']=$id;$event=hd_wf_latest($db,$id,$asOf);$p['status']=$event['status_code']??'unconfirmed';$p['effective_date']=$event['effective_date']??null;$p['confirmed_by']=$event['actor_identifier']??null;$p['note_text']=$event['note_text']??'';
 $q=$db->prepare('SELECT COALESCE(MAX(event_id),0) FROM hdcc_status_events WHERE patient_id=?');$q->execute([$id]);$p['revision']=(int)$q->fetchColumn();
 $p['death_conflict']=!empty($p['confirmation_source'])&&(!$p['death_date']||$p['death_date']<=$asOf)&&in_array($p['status'],['active','transferred_in'],true);
 $p['counted_active']=in_array($p['status'],['active','transferred_in'],true)&&!$p['death_conflict'];}
 return $rows;
}
function hd_wf_status_save(PDO $db,array $u,array $in):array{
 $id=hd_wf_id($in['patient_id']??null);$status=$in['status_code']??'';if(!in_array($status,HD_WF_STATUSES,true))throw new HdAuthError(422,'สถานะไม่ถูกต้อง');
 $date=hd_wf_date($in['effective_date']??null,true);$note=hd_wf_text($in['note_text']??'',1000,true);$revision=$in['revision']??null;if(!is_int($revision)||$revision<0)throw new HdAuthError(422,'กรุณาโหลดทะเบียนใหม่');
 $db->beginTransaction();try{hd_wf_patient($db,$id,true);
 $q=$db->prepare('SELECT COALESCE(MAX(event_id),0) FROM hdcc_status_events WHERE patient_id=?');$q->execute([$id]);if((int)$q->fetchColumn()!==$revision)throw new HdAuthError(409,'ทะเบียนถูกแก้ไขโดยผู้อื่น กรุณาโหลดใหม่');
 $q=$db->prepare('SELECT death_date FROM hdcc_deceased_registry WHERE patient_id=?');$q->execute([$id]);$death=$q->fetch();
 if($death&&in_array($status,['active','transferred_in'],true)&&(!$death['death_date']||$date>=$death['death_date']))throw new HdAuthError(422,'พบทะเบียนเสียชีวิต ไม่สามารถยืนยัน Active หลังเสียชีวิตหรือกรณีไม่ทราบวันเสียชีวิต');
 $db->prepare('INSERT INTO hdcc_status_events(patient_id,status_code,effective_date,note_text,actor_identifier,created_at) VALUES(?,?,?,?,?,?)')->execute([$id,$status,$date,$note,$u['username'],hd_app_time()]);$event=(int)$db->lastInsertId();
 hd_wf_audit($db,$u,'status_confirmed','hdcc_status_events',$event,['patient_id'=>$id,'status'=>$status,'effective_date'=>$date,'note'=>$note]);$db->commit();return ['event_id'=>$event];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function hd_wf_number(array $in,string $key,float $min,float $max):?float{
 $v=$in[$key]??null;if($v===null||$v==='')return null;if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<$min||(float)$v>$max)throw new HdAuthError(422,'ค่าตัวเลขไม่ถูกต้อง: '.$key);return (float)$v;
}
function hd_wf_session_payload(array $in):array{
 $out=[];foreach(['weight_pre'=>[1,400],'weight_post'=>[1,400],'sbp_pre'=>[20,350],'dbp_pre'=>[10,250],'sbp_post'=>[20,350],'dbp_post'=>[10,250],'planned_minutes'=>[1,1440],'actual_minutes'=>[1,1440]] as $key=>$bounds)$out[$key]=hd_wf_number($in,$key,...$bounds);
 foreach(['pre','post'] as $when)if($out['sbp_'.$when]!==null&&$out['dbp_'.$when]!==null&&$out['sbp_'.$when]<$out['dbp_'.$when])throw new HdAuthError(422,'ความดันตัวบนต้องไม่น้อยกว่าตัวล่าง');
 foreach(['start_time','end_time'] as $key){$v=$in[$key]??'';if(!is_string($v)||($v!==''&&!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$v)))throw new HdAuthError(422,'เวลาไม่ถูกต้อง');$out[$key]=$v;}
 $out['access_type']=$in['access_type']??'';if(!in_array($out['access_type'],['','AVF','AVG','tunneled_catheter','temporary_catheter'],true))throw new HdAuthError(422,'ชนิดเส้นไม่ถูกต้อง');
 $out['events']=hd_wf_text($in['events']??'',1000);$out['note_text']=hd_wf_text($in['note_text']??'',1000);return $out;
}
function hd_wf_session_save(PDO $db,array $u,array $in):array{
 $id=hd_wf_id($in['patient_id']??null);$date=hd_wf_date($in['session_date']??null,true);$shift=$in['shift_code']??'';$outcome=$in['outcome_code']??'';
 if(!in_array($shift,['morning','afternoon','evening','extra'],true)||!in_array($outcome,['completed','shortened','missed','cancelled'],true))throw new HdAuthError(422,'รอบฟอกหรือผลการรับบริการไม่ถูกต้อง');
 $payload=hd_wf_session_payload($in);if(in_array($outcome,['completed','shortened'],true)&&($payload['actual_minutes']===null||$payload['planned_minutes']===null||$payload['access_type']===''))throw new HdAuthError(422,'กรุณาระบุเส้น ระยะเวลาตามแผน และเวลาที่ได้รับจริง');
 if($outcome==='shortened'&&($payload['actual_minutes']>=$payload['planned_minutes']||$payload['note_text']===''))throw new HdAuthError(422,'ฟอกไม่ครบเวลาต้องระบุสาเหตุ และเวลาจริงน้อยกว่าแผน');
 if($outcome==='completed'&&$payload['actual_minutes']<$payload['planned_minutes'])throw new HdAuthError(422,'เวลาจริงน้อยกว่าแผน กรุณาเลือกฟอกไม่ครบเวลา');
 if(in_array($outcome,['missed','cancelled'],true)){if($payload['note_text']==='')throw new HdAuthError(422,'กรุณาระบุสาเหตุขาดนัดหรือยกเลิก');foreach(['weight_pre','weight_post','sbp_pre','dbp_pre','sbp_post','dbp_post','actual_minutes'] as $k)if($payload[$k]!==null)throw new HdAuthError(422,'รายการไม่ได้ฟอกต้องเว้นข้อมูลที่ตรวจระหว่างฟอก');if($payload['start_time']!==''||$payload['end_time']!=='')throw new HdAuthError(422,'รายการไม่ได้ฟอกต้องเว้นเวลาฟอก');}
 $sessionId=isset($in['session_id'])?hd_wf_id($in['session_id']):null;$now=hd_app_time();$db->beginTransaction();try{hd_wf_patient($db,$id,true);
 $q=$db->prepare('SELECT death_date FROM hdcc_deceased_registry WHERE patient_id=?');$q->execute([$id]);$death=$q->fetch();if($death&&$death['death_date']&&$date>$death['death_date'])throw new HdAuthError(422,'วันที่ฟอกอยู่หลังวันที่เสียชีวิต');
 if($sessionId){$q=$db->prepare('SELECT * FROM hdcc_dialysis_sessions WHERE session_id=?');$q->execute([$sessionId]);$old=$q->fetch();if(!$old||(int)$old['patient_id']!==$id)throw new HdAuthError(404,'ไม่พบรายการ');if((int)$old['version_no']!==($in['version_no']??null))throw new HdAuthError(409,'รายการถูกแก้ไข กรุณาโหลดใหม่');$reason=hd_wf_text($in['change_reason']??'',1000,true);
 $db->prepare('UPDATE hdcc_dialysis_sessions SET session_date=?,shift_code=?,outcome_code=?,payload=?,version_no=version_no+1,is_void=0,actor_identifier=?,updated_at=? WHERE session_id=?')->execute([$date,$shift,$outcome,json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$u['username'],$now,$sessionId]);
 }else{$old=null;$reason='';$db->prepare('INSERT INTO hdcc_dialysis_sessions(patient_id,session_date,shift_code,outcome_code,payload,actor_identifier,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)')->execute([$id,$date,$shift,$outcome,json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$u['username'],$now,$now]);$sessionId=(int)$db->lastInsertId();}
 hd_wf_audit($db,$u,$old?'session_corrected':'session_created','hdcc_dialysis_sessions',$sessionId,['before'=>$old,'after'=>array_merge($payload,['patient_id'=>$id,'session_date'=>$date,'shift_code'=>$shift,'outcome_code'=>$outcome]),'reason'=>$reason]);$db->commit();return ['session_id'=>$sessionId];
 }catch(PDOException $e){if($db->inTransaction())$db->rollBack();if((string)$e->getCode()==='23000')throw new HdAuthError(409,'มีบันทึกผู้ป่วยในวันและรอบนี้แล้ว กรุณาแก้ไขรายการเดิม');throw $e;}catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function hd_wf_void(PDO $db,array $u,array $in):array{
 $id=hd_wf_id($in['session_id']??null);$reason=hd_wf_text($in['change_reason']??'',1000,true);$db->beginTransaction();try{
 $lock=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';$q=$db->prepare('SELECT * FROM hdcc_dialysis_sessions WHERE session_id=?'.$lock);$q->execute([$id]);$row=$q->fetch();if(!$row)throw new HdAuthError(404,'ไม่พบรายการ');if((int)$row['version_no']!==($in['version_no']??null))throw new HdAuthError(409,'รายการถูกแก้ไข กรุณาโหลดใหม่');
 $db->prepare('UPDATE hdcc_dialysis_sessions SET is_void=1,version_no=version_no+1,actor_identifier=?,updated_at=? WHERE session_id=?')->execute([$u['username'],hd_app_time(),$id]);hd_wf_audit($db,$u,'session_voided','hdcc_dialysis_sessions',$id,['before'=>$row,'reason'=>$reason]);$db->commit();return ['ok'=>true];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function hd_wf_plan_save(PDO $db,array $u,array $in):array{
 $pid=hd_wf_id($in['patient_id']??null);$code=$in['lab_items_code']??'';if(!is_string($code)||!preg_match('/^[0-9]{1,32}$/D',$code))throw new HdAuthError(422,'รหัส Lab ไม่ถูกต้อง');$due=hd_wf_date($in['first_due_date']??null);$days=filter_var($in['interval_days']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>730]]);if($days===false)throw new HdAuthError(422,'รอบตรวจต้องอยู่ระหว่าง 1–730 วัน');
 $note=hd_wf_text($in['note_text']??'',1000,true);$active=$in['is_active']??true;if(!is_bool($active))throw new HdAuthError(422,'สถานะไม่ถูกต้อง');$db->beginTransaction();try{hd_wf_patient($db,$pid,true);
 $q=$db->prepare('SELECT COUNT(*) FROM hdcc_lab_results WHERE lab_items_code=?');$q->execute([$code]);if(!$q->fetchColumn())throw new HdAuthError(422,'รหัส Lab นี้ยังไม่พบในข้อมูลที่ซิงก์ กรุณาตรวจ mapping ก่อน');
 $q=$db->prepare('SELECT * FROM hdcc_lab_plans WHERE patient_id=? AND lab_items_code=?');$q->execute([$pid,$code]);$old=$q->fetch();$now=hd_app_time();
 if($old){if((int)$old['version_no']!==($in['version_no']??null))throw new HdAuthError(409,'มีแผนนี้แล้วหรือถูกแก้ไข กรุณาเปิดแผนเดิม');$id=(int)$old['plan_id'];$db->prepare('UPDATE hdcc_lab_plans SET first_due_date=?,interval_days=?,is_active=?,note_text=?,actor_identifier=?,version_no=version_no+1,updated_at=? WHERE plan_id=?')->execute([$due,$days,$active?1:0,$note,$u['username'],$now,$id]);}
 else{$db->prepare('INSERT INTO hdcc_lab_plans(patient_id,lab_items_code,first_due_date,interval_days,is_active,note_text,actor_identifier,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$pid,$code,$due,$days,$active?1:0,$note,$u['username'],$now,$now]);$id=(int)$db->lastInsertId();}
 hd_wf_audit($db,$u,'lab_plan_saved','hdcc_lab_plans',$id,['before'=>$old?:null,'patient_id'=>$pid,'code'=>$code,'due'=>$due,'interval_days'=>$days,'is_active'=>$active,'note'=>$note]);$db->commit();return ['plan_id'=>$id];
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
}
function hd_wf_due(array $plan,?array $last,string $today,bool $activePatient,?array $confirmedResult=null):array{
 $due=$plan['first_due_date'];$confirmed=$confirmedResult??($last&&$last['result_state']==='confirmed'?$last:null);
 if($confirmed&&trim((string)$confirmed['result_raw'])!==''&&$confirmed['order_date']>=$plan['first_due_date'])$due=(new DateTimeImmutable($confirmed['order_date']))->modify('+'.(int)$plan['interval_days'].' days')->format('Y-m-d');
 $pending=$last&&in_array($last['result_state'],['pending','unconfirmed'],true)&&$last['order_date']>=$plan['first_due_date'];
 $state=!(bool)$plan['is_active']?'disabled':(!$activePatient?'inactive_patient':($due<$today?'overdue':($due===$today?'due_today':($pending?'awaiting_result':($due<=(new DateTimeImmutable($today))->modify('+7 days')->format('Y-m-d')?'due_soon':'scheduled')))));
 return ['next_due_date'=>$due,'state'=>$state,'awaiting_result'=>(bool)$pending,'overdue_days'=>$due<$today?(int)(new DateTimeImmutable($due))->diff(new DateTimeImmutable($today))->days:0];
}
function hd_wf_data(PDO $db,string $start,string $end):array{
 $today=hd_wf_today();$patients=hd_wf_registry($db,$end);$current=hd_wf_registry($db,$today);$active=[];foreach($current as $p)$active[$p['patient_id']]=$p['counted_active'];
 $q=$db->prepare('SELECT s.*,p.hn,p.full_name FROM hdcc_dialysis_sessions s JOIN hdcc_patients p ON p.patient_id=s.patient_id WHERE session_date>=? AND session_date<=? ORDER BY session_date DESC,s.session_id DESC');$q->execute([$start,$end]);$sessions=$q->fetchAll();foreach($sessions as &$s){$s['payload']=json_decode($s['payload'],true,512,JSON_THROW_ON_ERROR);$s['session_id']=(int)$s['session_id'];$s['patient_id']=(int)$s['patient_id'];$s['version_no']=(int)$s['version_no'];$s['is_void']=(bool)$s['is_void'];}unset($s);
 $items=$db->query('SELECT lab_items_code,MAX(item_name) item_name FROM hdcc_lab_results GROUP BY lab_items_code ORDER BY item_name')->fetchAll();
 $plans=$db->query('SELECT l.*,p.hn,p.full_name FROM hdcc_lab_plans l JOIN hdcc_patients p ON p.patient_id=l.patient_id ORDER BY p.hn,l.lab_items_code')->fetchAll();
 foreach($plans as &$plan){$q=$db->prepare('SELECT item_name,result_raw,result_state,order_date,synced_at FROM hdcc_lab_results WHERE patient_id=? AND lab_items_code=? AND order_date<=? ORDER BY order_date DESC,lab_order_number DESC LIMIT 1');$q->execute([$plan['patient_id'],$plan['lab_items_code'],$today]);$last=$q->fetch()?:null;$plan['last_result']=$last;$plan['patient_id']=(int)$plan['patient_id'];$plan['plan_id']=(int)$plan['plan_id'];$plan['version_no']=(int)$plan['version_no'];$plan['interval_days']=(int)$plan['interval_days'];$plan['is_active']=(bool)$plan['is_active'];$cq=$db->prepare("SELECT result_raw,result_state,order_date FROM hdcc_lab_results WHERE patient_id=? AND lab_items_code=? AND order_date>=? AND order_date<=? AND result_state='confirmed' AND TRIM(result_raw)<>'' ORDER BY order_date DESC,lab_order_number DESC LIMIT 1");$cq->execute([$plan['patient_id'],$plan['lab_items_code'],$plan['first_due_date'],$today]);$confirmed=$cq->fetch()?:null;$plan=array_merge($plan,hd_wf_due($plan,$last,$today,$active[$plan['patient_id']]??false,$confirmed));}unset($plan);
 $summary=['active'=>count(array_filter($patients,fn($p)=>$p['counted_active'])),'unconfirmed'=>count(array_filter($patients,fn($p)=>$p['status']==='unconfirmed')),'conflicts'=>count(array_filter($patients,fn($p)=>$p['death_conflict'])),'sessions'=>count(array_filter($sessions,fn($s)=>!$s['is_void']&&in_array($s['outcome_code'],['completed','shortened'],true))),'missed'=>count(array_filter($sessions,fn($s)=>!$s['is_void']&&$s['outcome_code']==='missed')),'shortened'=>count(array_filter($sessions,fn($s)=>!$s['is_void']&&$s['outcome_code']==='shortened')),'overdue'=>count(array_filter($plans,fn($p)=>$p['state']==='overdue')),'due_today'=>count(array_filter($plans,fn($p)=>$p['state']==='due_today')),'awaiting_result'=>count(array_filter($plans,fn($p)=>$p['is_active']&&($active[$p['patient_id']]??false)&&$p['awaiting_result']))];
 $summary['active_plans']=count(array_filter($plans,fn($p)=>$p['is_active']&&($active[$p['patient_id']]??false)));$plannedIds=array_unique(array_column(array_filter($plans,fn($p)=>$p['is_active']),'patient_id'));$summary['patients_without_plan']=count(array_filter($current,fn($p)=>$p['counted_active']&&!in_array($p['patient_id'],$plannedIds,true)));
 $sync=$db->query("SELECT MAX(synced_at) FROM hdcc_lab_results")->fetchColumn();
 return ['patients'=>$patients,'sessions'=>$sessions,'plans'=>$plans,'lab_items'=>$items,'summary'=>$summary,'as_of'=>$end,'today'=>$today,'start'=>$start,'end'=>$end,'lab_data_at'=>$sync?:null,'scope'=>'Lab กำหนดนัดคำนวณจากข้อมูลที่ซิงก์แล้วเท่านั้น; ผู้ป่วยนอกกลุ่มซิงก์อาจมีผลใน HOSxP ที่ระบบยังไม่ได้รับ'];
}
function hd_wf_dispatch(PDO $db,array $u,string $path,string $method,array $input):array{
 hd_auth_require($u);if(!in_array($u['role'],HD_AUTH_ROLES,true))throw new HdAuthError(403,'ไม่มีสิทธิ์');
 if($method==='GET'){
  if($path==='/api/workflow'){[$start,$end]=hd_date_range($_GET['start']??null,$_GET['end']??null);if($end>hd_wf_today())$end=hd_wf_today();return hd_wf_data($db,$start,$end);}
  if($path==='/api/workflow/history'){$id=hd_wf_id($_GET['patient_id']??null);hd_wf_patient($db,$id);$q=$db->prepare('SELECT * FROM hdcc_status_events WHERE patient_id=? ORDER BY effective_date DESC,event_id DESC');$q->execute([$id]);return ['events'=>$q->fetchAll()];}
 }
 if($method==='POST')return match($path){'/api/workflow/status'=>hd_wf_status_save($db,$u,$input),'/api/workflow/sessions'=>hd_wf_session_save($db,$u,$input),'/api/workflow/void-session'=>hd_wf_void($db,$u,$input),'/api/workflow/plans'=>hd_wf_plan_save($db,$u,$input),default=>throw new HdAuthError(404,'ไม่พบรายการ')};
 throw new HdAuthError(405,'Method not allowed');
}
