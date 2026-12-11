<?php
declare(strict_types=1);
require dirname(__DIR__).'/server/workflow.php';require dirname(__DIR__).'/server/lab-sync.php';
function ok(bool $v,string $m):void{if(!$v)throw new RuntimeException($m);}
function fail(callable $fn,int $code):void{try{$fn();}catch(HdAuthError $e){ok($e->status===$code,'Wrong rejection: '.$e->getMessage());return;}throw new RuntimeException('Expected rejection '.$code);}
$db=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec("CREATE TABLE hdcc_patients(patient_id INTEGER PRIMARY KEY,hn TEXT,full_name TEXT,source_system TEXT);CREATE TABLE hdcc_deceased_registry(patient_id INTEGER,death_date TEXT,confirmation_source TEXT);CREATE TABLE hdcc_status_events(event_id INTEGER PRIMARY KEY AUTOINCREMENT,patient_id INTEGER,status_code TEXT,effective_date TEXT,note_text TEXT,actor_identifier TEXT,created_at TEXT);CREATE TABLE hdcc_dialysis_sessions(session_id INTEGER PRIMARY KEY AUTOINCREMENT,patient_id INTEGER,session_date TEXT,shift_code TEXT,outcome_code TEXT,payload TEXT,version_no INTEGER DEFAULT 1,is_void INTEGER DEFAULT 0,actor_identifier TEXT,created_at TEXT,updated_at TEXT,UNIQUE(patient_id,session_date,shift_code));CREATE TABLE hdcc_lab_plans(plan_id INTEGER PRIMARY KEY AUTOINCREMENT,patient_id INTEGER,lab_items_code TEXT,first_due_date TEXT,interval_days INTEGER,is_active INTEGER DEFAULT 1,version_no INTEGER DEFAULT 1,note_text TEXT,actor_identifier TEXT,created_at TEXT,updated_at TEXT,UNIQUE(patient_id,lab_items_code));CREATE TABLE hdcc_lab_results(patient_id INTEGER,lab_items_code TEXT,item_name TEXT,result_raw TEXT,result_state TEXT,order_date TEXT,lab_order_number INTEGER,synced_at TEXT);CREATE TABLE hdcc_audit_log(actor_identifier TEXT,action_code TEXT,entity_type TEXT,entity_identifier TEXT,change_payload TEXT,created_at TEXT)");
$db->exec("INSERT INTO hdcc_patients VALUES(1,'00001','Synthetic Patient','hosxp:maechaem'),(2,'00002','Synthetic Deceased','hosxp:maechaem');INSERT INTO hdcc_deceased_registry VALUES(2,'2026-11-15','test');INSERT INTO hdcc_lab_results VALUES(1,'53','Hct','0','confirmed','2026-11-01',1,'2026-11-01 12:00:00'),(1,'53','Hct','','pending','2026-11-03',2,'2026-11-03 12:00:00')");
$staff=['username'=>'test-staff','role'=>'staff','must_change_password'=>false];$admin=['username'=>'test-admin','role'=>'admin','must_change_password'=>false];
ok(hd_wf_registry($db,'2026-12-01')[0]['status']==='unconfirmed','History must not auto-assign Active');
$event=hd_wf_status_save($db,$staff,['patient_id'=>1,'status_code'=>'active','effective_date'=>'2026-11-01','note_text'=>'Confirmed synthetic plan','revision'=>0]);
ok(hd_wf_latest($db,1,'2026-10-31')===null,'Historical status leak');ok(hd_wf_registry($db,'2026-12-01')[0]['counted_active'],'Active missing');
fail(fn()=>hd_wf_status_save($db,$staff,['patient_id'=>1,'status_code'=>'paused','effective_date'=>'2026-11-02','note_text'=>'x','revision'=>0]),409);
fail(fn()=>hd_wf_status_save($db,$staff,['patient_id'=>2,'status_code'=>'active','effective_date'=>'2026-11-16','note_text'=>'x','revision'=>0]),422);
fail(fn()=>hd_wf_date('2026-02-30'),422);fail(fn()=>hd_wf_date('2099-01-01',true),422);
$session=['patient_id'=>1,'session_date'=>'2026-11-01','shift_code'=>'morning','outcome_code'=>'completed','access_type'=>'AVF','planned_minutes'=>240,'actual_minutes'=>240,'weight_pre'=>60,'weight_post'=>58,'sbp_pre'=>120,'dbp_pre'=>70];
$id=hd_wf_session_save($db,$staff,$session)['session_id'];fail(fn()=>hd_wf_session_save($db,$staff,$session),409);
fail(fn()=>hd_wf_session_save($db,$staff,array_merge($session,['actual_minutes'=>100])),422);
fail(fn()=>hd_wf_session_save($db,$staff,array_merge($session,['sbp_pre'=>20,'dbp_pre'=>100])),422);
$edit=array_merge($session,['session_id'=>$id,'version_no'=>1,'change_reason'=>'Corrected recorded duration','actual_minutes'=>200,'outcome_code'=>'shortened','note_text'=>'Interrupted']);hd_wf_session_save($db,$admin,$edit);fail(fn()=>hd_wf_session_save($db,$admin,$edit),409);
hd_wf_void($db,$staff,['session_id'=>$id,'version_no'=>2,'change_reason'=>'Duplicate external worksheet']);
fail(fn()=>hd_wf_session_save($db,$staff,array_merge($session,['patient_id'=>2,'session_date'=>'2026-11-16'])),422);
fail(fn()=>hd_wf_session_save($db,$staff,array_merge($session,['outcome_code'=>'missed','note_text'=>'Absent'])),422);
$plan=['patient_id'=>1,'lab_items_code'=>'53','first_due_date'=>'2026-11-01','interval_days'=>30,'note_text'=>'Synthetic approved plan'];hd_wf_plan_save($db,$staff,$plan);fail(fn()=>hd_wf_plan_save($db,$staff,$plan),409);
fail(fn()=>hd_wf_plan_save($db,$staff,array_merge($plan,['lab_items_code'=>'999999'])),422);
$d=hd_wf_data($db,'2026-11-01','2026-11-30');ok($d['summary']['sessions']===0&&$d['summary']['shortened']===0,'Voided sessions counted');ok($d['plans'][0]['next_due_date']==='2026-12-01','Pending result erased confirmed anchor');ok($d['plans'][0]['awaiting_result'],'Pending flag missing');
$p=['first_due_date'=>'2026-11-01','interval_days'=>30,'is_active'=>true];
$confirmed=['order_date'=>'2026-11-01','result_state'=>'confirmed','result_raw'=>'0'];$pending=['order_date'=>'2026-11-02','result_state'=>'pending','result_raw'=>''];
ok(hd_wf_due($p,$confirmed,'2026-11-10',true)['next_due_date']==='2026-12-01','Zero result treated as absent');
ok(hd_wf_due($p,$pending,'2026-12-02',true,$confirmed)['state']==='overdue','Pending hid overdue');
ok(hd_wf_due($p,$confirmed,'2026-12-01',true)['state']==='due_today','Due today boundary');
ok(hd_wf_due($p,$confirmed,'2026-11-25',true)['state']==='due_soon','7 day window');
ok(hd_wf_due($p,$confirmed,'2026-12-02',false)['state']==='inactive_patient','Inactive patient alerted');
ok(hd_wf_due($p,['order_date'=>'2026-10-01','result_state'=>'confirmed','result_raw'=>'30'],'2026-11-02',true)['next_due_date']==='2026-11-01','Old result shifted due date');
fail(fn()=>hd_wf_dispatch($db,['role'=>'staff','must_change_password'=>true],'','GET',[]),428);
$audits=$db->query('SELECT * FROM hdcc_audit_log')->fetchAll();ok(count($audits)>=5,'Missing audit records');ok(str_contains(json_encode($audits),'before'),'Correction lacks original data');
echo "Passed: explicit Active/historical status, optimistic conflicts, death guards, session duplicate/correction/void, validation, per-person plans, confirmed zero results, pending/overdue boundaries, audit and forced-password gate.\n";
