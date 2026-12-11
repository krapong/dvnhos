// Clinical drill-down UI. This module never fetches or transmits patient data.
(() => {
  const audit = window.hdAuditSnapshot;
  const comparison = window.hdComparisonSnapshot;
  const admissions = window.hdAdmissionsSnapshot;
  const periodData = window.hdPeriodSnapshot;
  let deathSnapshot=window.hdDeathSnapshot||null,deathMode='all',deathSearch='';
  configs.deceased=['ทะเบียนผู้เสียชีวิต','DECEASED HD REGISTRY'];
  placeholders.deceased=['ผู้เสียชีวิตที่มีประวัติ HD','อยู่ใน Excel','อยู่นอก Excel','ข้อมูลรอตรวจสอบ'];
  const menuGroups=[
    {key:'overview',title:'ภาพรวมหน่วยไตเทียม',icon:'overview',section:'งานบริการ',pages:[['overview','ภาพรวม']]},
    {key:'patients',title:'ทะเบียนผู้ป่วย',icon:'registry',section:'งานบริการ',pages:[['registry','ทะเบียน HD'],['deceased','ผู้เสียชีวิต']]},
    {key:'dialysis',title:'การฟอกเลือด',icon:'service',section:'งานบริการ',pages:[['service','บริการและหลักฐาน'],['adequacy','ความเพียงพอ Kt/V · URR']]},
    {key:'laboratory',title:'ผลตรวจ Lab',icon:'labs',section:'ติดตามการรักษา',pages:[['anemia','โลหิตจาง'],['iron','ธาตุเหล็ก'],['mbd','แร่ธาตุและกระดูก'],['nutrition','โภชนาการ']]},
    {key:'vascular',title:'เส้นฟอกเลือดและภาวะแทรกซ้อน',icon:'access',section:'ติดตามการรักษา',pages:[['access','เส้นฟอกเลือด · AVF / AVG / Catheter'],['complications','ภาวะแทรกซ้อน · CRBSI / ESI']]},
    {key:'reports',title:'รายงานและตัวชี้วัด',icon:'reports',section:'จัดการระบบ',pages:[['reports','รายงาน']]},
    {key:'settings',title:'ตั้งค่าระบบ',icon:'settings',section:'จัดการระบบ',pages:[['settings','ตั้งค่า']]},
  ];
  const menuLastPage={};
  if(window.hdAuth){
    for(const [id,title] of [['activeRegistry','สถานะทะเบียน Active'],['sessions','บันทึกการฟอกไต'],['labFollowup','ติดตาม Lab ครบกำหนด']]){configs[id]=[title,'CLINICAL WORKFLOW'];placeholders[id]=[];}
    menuGroups.find(g=>g.key==='patients').pages.push(['activeRegistry','สถานะ Active']);
    menuGroups.find(g=>g.key==='dialysis').pages.push(['sessions','บันทึกรายครั้ง']);
    menuGroups.find(g=>g.key==='laboratory').pages.push(['labFollowup','ติดตามครบกำหนด']);
  }
  if(window.hdAuth?.role==='staff')menuGroups.splice(menuGroups.findIndex(g=>g.key==='settings'),1);
  if(window.hdAuth?.role==='admin'){
    configs.users=['จัดการผู้ใช้','USER MANAGEMENT'];placeholders.users=[];
    menuGroups.push({key:'users',title:'จัดการผู้ใช้',icon:'registry',section:'จัดการระบบ',pages:[['users','บัญชีและสิทธิ์']]});
  }
  function menuGroupFor(pageId){return menuGroups.find(g=>g.pages.some(([id])=>id===pageId));}
  window.hdOpenWorkflow=id=>{if(!window.hdAuth||!['activeRegistry','sessions','labFollowup'].includes(id))return;page=id;render();window.scrollTo(0,0);};
  const sidebar=document.querySelector('aside'),sidebarBottom=sidebar.querySelector('.bottom');
  sidebar.querySelectorAll('.section,.nav').forEach(node=>node.remove());
  let previousSection='';
  for(const group of menuGroups){
    if(previousSection!==group.section){const section=document.createElement('div');section.className='section';section.textContent=group.section;sidebarBottom.before(section);previousSection=group.section;}
    const button=document.createElement('button');button.className='nav';button.dataset.page=group.pages[0][0];button.dataset.menuGroup=group.key;button.dataset.iconKey=group.icon;
    button.innerHTML='<span></span><span class="nav-label">'+group.title+'</span>';
    button.onclick=()=>{page=menuLastPage[group.key]||group.pages[0][0];render();sidebar.classList.remove('open');window.scrollTo(0,0);};
    sidebarBottom.before(button);
  }
  const people = audit?.patients || [];
  const e = value => String(value ?? '—').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const sourceNames = {hd_charge:'ค่าบริการ HD',chronic_hd_charge:'ค่าบริการ Chronic HD',opd_hd_procedure:'หัตถการ HD ผู้ป่วยนอก',ipd_hd_procedure:'หัตถการ HD ผู้ป่วยใน',hd_services:'โมดูลบริการ HD',hd_assessments:'แบบประเมิน HD',hd_registry:'ทะเบียนคลินิก HD',pd_registry:'ทะเบียนคลินิก PD',pd_charge:'ค่าบริการ PD',opd_pd_procedure:'หัตถการ PD ผู้ป่วยนอก',ipd_pd_procedure:'หัตถการ PD ผู้ป่วยใน'};
  const auxiliaryPeople = (audit?.sources.patient_names || []).filter(n=>!people.some(p=>p.hn_key===(n.hn.replace(/^0+/,'')||'0'))).map(n=>{
    const key=n.hn.replace(/^0+/,'')||'0';
    const evidence={};
    const mappings={pd_charge:['charge_evidence',r=>['3000615','3000616','3000617','3002262','3004909','3004910','3004911'].includes(r.icode)],opd_pd_procedure:['opd_procedure',r=>r.code.replace('.','')==='5498'],ipd_pd_procedure:['ipd_procedure',r=>r.code.replace('.','')==='5498'],pd_registry:['clinic_registry',r=>r.clinic==='059']};
    for(const [source,[table,filter]] of Object.entries(mappings)) {
      const rows=(audit.sources[table]||[]).filter(r=>r.hn===n.hn && filter(r));
      if(rows.length) evidence[source]=rows;
    }
    const dates=Object.values(evidence).flat().map(r=>r.last_date).filter(Boolean).sort();
    return {hn_key:key,patient:{hn:n.hn,name:n.name},in_excel:false,has_recent_hd_evidence_90_days:false,latest_evidence:dates.at(-1)||null,evidence};
  });
  const lookupPeople=[...people,...auxiliaryPeople];
  const originalGroups=audit?structuredClone(audit.group_summary):{};
  const originalOverall=audit?structuredClone(audit.overall):{};
  let rangeStart='',rangeEnd='',periodPeople=null;
  const currentLookup=()=>periodPeople||lookupPeople;
  const currentHD=()=>periodPeople?periodPeople.filter(p=>people.some(original=>original.hn_key===p.hn_key)&&['hd_charge','opd_hd_procedure','ipd_hd_procedure','hd_services','hd_assessments'].some(k=>p.evidence[k])):people;
  const day = value => value ? new Date(value+'T00:00:00+07:00').toLocaleDateString('th-TH',{timeZone:'Asia/Bangkok'}) : '—';
  const stamp = audit ? new Date(audit.checked_at).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'}) : '';
  const baseRender = render;
  const originalNotice = document.querySelector('.notice').textContent;
  const originalSubtitle = document.querySelector('.heading p').textContent;
  let cohort = 'excel';
  let search = '';
  let dialogTrigger = null;
  const dialog = document.createElement('dialog');
  dialog.className = 'hd-detail';
  dialog.setAttribute('aria-labelledby','hd-detail-title');
  dialog.innerHTML = '<div class="detail-header"><div><div class="eyebrow">HD / รายละเอียดข้อมูล</div><h2 id="hd-detail-title"></h2><p id="hd-detail-subtitle"></p></div><button class="detail-close" type="button" data-close-detail aria-label="ปิดรายละเอียด">×</button></div><div class="detail-body"></div><div class="detail-footer"><button type="button" class="btn" data-close-detail>ปิดรายละเอียด</button></div>';
  document.body.append(dialog);
  function openDetail(title, subtitle, body) {
    delete dialog.dataset.patientHn;
    dialogTrigger = dialog.open ? dialogTrigger : document.activeElement;
    dialog.querySelector('h2').textContent = title;
    dialog.querySelector('#hd-detail-subtitle').textContent = subtitle;
    dialog.querySelector('.detail-body').innerHTML = body;
    decorate(dialog);
    if (!dialog.open) dialog.showModal();
    dialog.querySelector('.detail-body').scrollTop = 0;
    dialog.querySelector('[data-close-detail]').focus();
  }
  function closeDetail() { dialog.close(); if(dialogTrigger?.isConnected) dialogTrigger.focus(); }
  dialog.addEventListener('click', event => { if(event.target.closest('[data-close-detail]')) closeDetail(); });
  dialog.addEventListener('cancel', event => { event.preventDefault(); closeDetail(); });
  function empty(title, detail) { openDetail(title,'สถานะข้อมูล',`<div class="empty-detail">${e(detail)}</div><p class="evidence-caption">เครื่องหมาย — หมายถึงยังไม่มีข้อมูลยืนยัน จึงยังสรุปเป็น 0 ไม่ได้</p>`); }
  function fact(label,value) { return `<div class="detail-fact"><b>${e(label)}</b><span>${e(value)}</span></div>`; }
  function actionCard(title,value,unit,note,action,arg='') {
    return card(title,e(value),unit,e(note)).replace('class="card"',`class="card" data-action="${action}" data-arg="${e(arg)}"`);
  }
  function admissionState(person) {
    const hn=person.patient?.hn;
    if(periodData && rangeEnd && hn && periodData.checked_hns.includes(hn)) {
      const records=periodData.admission_history.filter(r=>r.hn===hn && r.admitted_date<=rangeEnd && (!r.discharge_date||r.discharge_date==='0000-00-00'||r.discharge_date>rangeEnd));
      return {an:records.length?records.map(r=>r.an).join(', '):'—',label:records.length?'แอดมิต ณ วันสิ้นสุด':'ไม่พบแอดมิต ณ วันสิ้นสุด',tone:records.length?'admitted':'gray',records};
    }
    if(!admissions || !hn || !admissions.checked_hns.includes(hn)) return {an:'—',label:'รอตรวจสอบแอดมิต',tone:'gray',records:[]};
    const records=admissions.open_admissions.filter(r=>r.hn===hn);
    return {an:records.length?records.map(r=>r.an).join(', '):'—',label:records.length?'แอดมิต · ยังไม่มีวันจำหน่าย':'ไม่พบแอดมิตค้าง',tone:records.length?'admitted':'gray',records};
  }
  function registryRowFacts(person) {
    const hn=person.patient?.hn,profile=window.hdRegistryProfiles?.patients.find(p=>p.hn===hn);
    const match=comparison?.patients.find(p=>p.hn_key===person.hn_key);
    const death=deathSnapshot?.patients.find(p=>p.hn_key===person.hn_key);
    let state=admissionState(person);
    if(death&&(!rangeEnd||!death.death_date||death.death_date<=rangeEnd))state={...state,label:death.death_date?'เสียชีวิต':'เสียชีวิต · ไม่ทราบวันที่',tone:'deceased-status'};
    const sources=['hd_charge','opd_hd_procedure','ipd_hd_procedure','hd_services'].filter(k=>person.evidence?.[k]?.length);
    const records=sources.flatMap(k=>person.evidence[k]);
    const firstDates=records.map(r=>r.first_date).filter(d=>d&&d!=='0000-00-00').sort();
    const lastDates=records.map(r=>r.last_date).filter(d=>d&&d!=='0000-00-00').sort();
    return {profile,state,sources,first:firstDates[0]||null,last:lastDates.at(-1)||null,nameReview:match?.status==='name_review'};
  }
  function patientRows(list) {
    if (!list.length) return '<div class="empty">ไม่พบรายชื่อในเงื่อนไขที่เลือก</div>';
    const scope=rangeStart||rangeEnd?'ในช่วงวันที่เลือก':'ประวัติที่ตรวจพบทั้งหมด';
    return `<div class="tablewrap registry-table-wrap"><table class="patient-table"><thead><tr><th>HN / AN</th><th>ชื่อ–สกุล</th><th>อายุ / เพศ</th><th>สิทธิตามทะเบียน HOSxP</th><th>กลุ่มทะเบียน</th><th>สถานะผู้ป่วย</th><th>HD ครั้งแรกที่พบ<br><small>${scope}</small></th><th>HD ล่าสุดที่พบ<br><small>${scope}</small></th><th>หลักฐาน HD</th></tr></thead><tbody>${list.map(p=>{const f=registryRowFacts(p),profile=f.profile,state=f.state;const age=profile?.age_years,sex=String(profile?.sex_code)==='1'?'ชาย':String(profile?.sex_code)==='2'?'หญิง':'ไม่ระบุเพศ';return `<tr data-action="patient" data-arg="${e(p.hn_key)}"><td class="patient-identifiers"><span class="identifier-hn row-link"><small>HN</small> ${e(p.patient?.hn||p.hn_key)}</span><span class="identifier-an"><small>AN</small> ${e(state.an)}</span></td><td class="registry-name">${e(p.patient?.name)}${f.nameReview?'<br><span class="pill lab-state-pending">ชื่อใน Excel ต้องตรวจสอบ</span>':''}</td><td>${age!==null&&age!==undefined?e(age)+' ปี':'—'} / ${e(sex)}<br><small class="muted">${profile?.age_basis==='at_death'?'อายุเมื่อเสียชีวิต':profile?'ณ '+e(day(profile.age_reference_date)):'ยังไม่มีข้อมูลอายุ'}</small></td><td class="registry-coverage">${e(profile?.coverage_name)}<br><small class="muted">รหัส ${e(profile?.coverage_code)}</small></td><td><span class="pill ${p.in_excel?'':'gray'}">${p.in_excel?'ทะเบียน Excel':'นอก Excel'}</span></td><td><span class="pill ${e(state.tone)}">${e(state.label)}</span></td><td>${e(day(f.first))}</td><td>${e(day(f.last))}</td><td class="registry-evidence">${f.sources.map(k=>`<span class="badge-source">${e(sourceNames[k]||k)}</span>`).join('')||'—'}</td></tr>`;}).join('')}</tbody></table></div>`;
  }
  function selectedPeople(mode=cohort) { return currentHD().filter(p=>mode==='all'||(mode==='recent'?p.has_recent_hd_evidence_90_days:mode==='outside'?!p.in_excel:p.in_excel)); }
  function listDetail(mode) {
    if(!audit) return empty('ทะเบียนผู้ป่วย','หน้านี้เป็นต้นแบบข้อมูลสรุป เปิดหน้าระบบส่วนตัวเพื่อดูรายชื่อจากฐานจริง');
    const labels={excel:'ทะเบียน HD ตาม Excel',all:'ผู้มีประวัติ HD ทั้งหมดที่พบ',recent:'ผู้มีหลักฐาน HD ใน 90 วัน',outside:'ผู้มีประวัติ HD นอก Excel'};
    const list=selectedPeople(mode);
    openDetail(labels[mode]||labels.excel,`${list.length} คน · สำเนาฐานจริง ${stamp}`,patientRows(list)+'<p class="evidence-caption">จำนวนผู้มีประวัติหรือมีหลักฐานล่าสุด ไม่ใช่ทะเบียน Active ที่ยืนยันแล้ว · คลิกแถวเพื่อดูหลักฐานรายบุคคล</p>');
  }
  function patientDetail(key) {
    const person=currentLookup().find(p=>p.hn_key===key)||lookupPeople.find(p=>p.hn_key===key);
    if(!person) return empty('รายละเอียดผู้ป่วย','ยังไม่มีข้อมูลรายบุคคลในสำเนานี้');
    const matched=comparison?.patients.find(p=>p.hn_key===key);
    const state=admissionState(person);
    const mortality=deathSnapshot?.patients.find(p=>p.hn_key===key);
    const mortalityFacts=mortality?`<div class="death-summary"><h3>🕊️ ผู้ป่วย HD เสียชีวิต</h3><div class="detail-facts">${fact('วันที่เสียชีวิต',day(mortality.death_date))}${fact('AN ที่สัมพันธ์กับการเสียชีวิต',mortality.death_an||'—')}${fact('วันที่ฟอก HD ล่าสุดที่พบ',day(mortality.last_hd_date))}${fact('แหล่งยืนยัน',mortality.sources.join(' / '))}</div>${mortality.review_issues.length?`<p>${e(mortality.review_issues.join(' · '))}</p>`:''}<p class="evidence-caption">เป็นทะเบียนผู้มีประวัติ HD ที่เสียชีวิต ไม่ได้ระบุว่าเสียชีวิตจากการฟอกไต · ตรวจสถานะเมื่อ ${e(new Date(deathSnapshot.checked_at).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'}))}</p></div>`:'';
    const admissionFacts=`<h3 class="detail-heading">สถานะแอดมิต</h3><div class="detail-facts">${fact('AN (กรณีแอดมิต)',state.an)}${fact('สถานะ',state.label)}${state.records.map(r=>fact('วันที่แอดมิต AN '+r.an,day(r.admitted_date))).join('')}</div><p class="evidence-caption">ตรวจสถานะจาก ipt ณ ${e(admissions?new Date(admissions.checked_at).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'}):'ยังไม่มีข้อมูล')} โดยดูรายการที่ไม่มีวันจำหน่าย ไม่ใช่สถานะการรักษา HD ต่อเนื่อง</p>`;
    const rows=Object.entries(person.evidence).flatMap(([source,entries])=>entries.map(r=>`<tr data-action="evidence" data-arg="${e(key+'|'+source)}"><td class="row-link">${e(sourceNames[source]||source)}</td><td>${e(r.icode||r.code||r.clinic||'—')}</td><td>${e(r.records??1)}</td><td>${e(day(r.first_date||r.registered))}</td><td>${e(day(r.last_date))}</td></tr>`)).join('');
    openDetail(person.patient?.name||'ผู้ป่วย HD',`HN ${person.patient?.hn||key} · ดึงข้อมูล ${stamp}`,`${mortalityFacts}${admissionFacts}<div class="detail-facts">${fact('ทะเบียนอ้างอิง',person.in_excel?'อยู่ใน Excel':'อยู่นอก Excel')}${fact('หลักฐาน HD ใน 90 วัน',person.has_recent_hd_evidence_90_days?'พบประวัติในช่วงที่ตรวจ':'ไม่พบในช่วงที่ตรวจ')}${fact('วันที่หลักฐานล่าสุด',day(person.latest_evidence))}${fact('ตรวจชื่อกับ Excel',matched?matched.status==='matched'?'ชื่อตรงกันหลังจัดรูปแบบ':'พบ HN · ชื่อต้องตรวจสอบ':'ไม่มีรายชื่อใน Excel')}</div>${matched?.status==='name_review'?`<div class="empty-detail">ชื่อใน Excel: ${e(matched.excel_names.join(' / '))}<br>ชื่อในฐาน: ${e(person.patient?.name)}<br>ยังไม่ได้แก้ไขชื่อในแหล่งใด</div>`:''}<h3 class="detail-heading">หลักฐานรายบุคคล</h3><div class="tablewrap"><table><thead><tr><th>แหล่งข้อมูล</th><th>รหัส</th><th>รายการ/แถว</th><th>ครั้งแรกที่พบ</th><th>ล่าสุด</th></tr></thead><tbody>${rows}</tbody></table></div><p class="evidence-caption">รายการจากหลายแหล่งอาจเป็นเหตุการณ์เดียวกัน ไม่ให้นำมาบวกเป็นจำนวนครั้งฟอกเลือด · สถานะรักษาต่อเนื่องยังไม่ยืนยัน</p>`);
    dialog.dataset.patientHn=person.patient?.hn||'';
    document.dispatchEvent(new CustomEvent('hd:patient-open'));
  }
  function evidenceDetail(arg) {
    const [key,source]=arg.split('|');
    const p=currentLookup().find(x=>x.hn_key===key);
    const records=p?.evidence[source]||[];
    const catalog=audit?.sources.charge_catalog||[];
    openDetail(sourceNames[source]||source,p?.patient?.name||'รายละเอียดแหล่งข้อมูล',records.map(r=>{const code=r.icode||r.code||r.clinic; const item=catalog.find(x=>x.icode===code); return `<div class="detail-facts">${fact('รหัส',code||'—')}${fact('จำนวนรายการ/แถว',r.records??1)}${fact('ครั้งแรกที่พบ',day(r.first_date||r.registered))}${fact('ล่าสุด',day(r.last_date))}</div>${item?`<p class="evidence-caption">${e(item.name)}</p>`:''}`;}).join('')+'<p class="evidence-caption">ข้อมูลรวมต่อคนและรหัสจากสำเนาฐานจริง ไม่ใช่รายการฟอกเลือดแต่ละครั้ง</p>');
  }
  function labDetail(k,index) {
    if(!labs[k]) return;
    const list=index===undefined?indices():[Number(index)];
    openDetail('ผลตรวจ '+k,labs[k].desc+' · ข้อมูลสรุป Excel ปีงบประมาณ 2570',`<div class="tablewrap"><table><thead><tr><th>เดือน</th><th>จำนวนผู้มีผลในไฟล์</th><th>ค่าเฉลี่ย (${e(labs[k].unit)})</th></tr></thead><tbody>${list.map(i=>`<tr data-action="lab-month" data-arg="${k}|${i}"><td class="row-link">${months[i]}</td><td>${labs[k].n[i]??'—'}</td><td>${fmt(mean(k,i))}</td></tr>`).join('')}</tbody></table></div><p class="evidence-caption">ค่าเฉลี่ยเฉพาะผลที่มีตัวเลข ไม่มีผลไม่เท่ากับ 0 · ยังไม่มีผลรายบุคคลที่ผ่านการจับคู่ในหน้าระบบนี้</p>`);
  }
  function sourceDetail(source) {
    if(!audit) return empty('ข้อมูลบริการ HD','เปิดหน้าระบบส่วนตัวเพื่อดูหลักฐานบริการจากฐานจริง');
    const list=(['hd_registry','pd_registry'].includes(source)?lookupPeople:currentLookup()).filter(p=>p.evidence[source]); const s=audit.group_summary[source];
    openDetail(sourceNames[source]||source,'ข้อมูลทุกช่วงเวลาที่ตรวจ · '+stamp,`<div class="detail-facts">${fact('ผู้ป่วยไม่ซ้ำ',s?.patients??list.length)}${fact('จำนวนรายการ/แถว',s?.records??'—')}${fact('ตรงกับ Excel',s?.excel_patients??'—')}${fact('ข้อมูลล่าสุด',day(s?.last_date))}</div>`+patientRows(list)+'<p class="evidence-caption">ค่าบริการและหัตถการอาจซ้ำเหตุการณ์เดียวกัน ไม่รวมรายการเหล่านี้เป็นจำนวน session</p>');
  }
  function infectionDetail(kind) {
    empty('ผู้ติดเชื้อ '+kind,'ยังไม่มีข้อมูลการติดเชื้อ '+kind+' ที่ยืนยันและเชื่อมกับผู้ป่วยในสำเนานี้ ต้องมีประเภทการติดเชื้อ วันที่เกิดเหตุ HN และสถานะยืนยันก่อนแสดงจำนวนหรือรายชื่อ');
  }
  function fallback(node) {
    const title=node.querySelector('.cardtop')?.childNodes[0]?.textContent.trim()||node.querySelector('b')?.textContent||node.cells?.[0]?.textContent||node.textContent.trim();
    const note=node.querySelector('.muted,small')?.textContent;
    if(page==='settings') return empty(title,'การตั้งค่านี้ยังไม่มีระบบบันทึก กรุณายืนยันข้อมูลกับผู้ดูแลก่อนเชื่อมใช้งานจริง');
    empty(title,note||'ยังไม่มีข้อมูลรายละเอียดที่ยืนยันสำหรับหัวข้อนี้');
  }
  function inferCard(node) {
    const title=node.querySelector('.cardtop')?.childNodes[0]?.textContent.trim()||'';
    if(/CRBSI|ESI/.test(title)) return ['infection',title.includes('CRBSI')?'CRBSI':'ESI'];
    if(/ทะเบียน|ทั้งหมด/.test(title)) return ['list','excel'];
    if(/รักษาต่อเนื่อง|Active/.test(title)) return ['pending','สถานะผู้รักษาต่อเนื่อง'];
    const k=Object.keys(labs).find(x=>title.startsWith(x));
    if(k) return ['lab',k];
    if(configs[page]?.[2] && /ผลตรวจ/.test(title)) return ['lab',selectedLab];
    if(/ครั้งฟอกเลือด|บริการ HD/.test(title)) return ['source','hd_services'];
    return ['pending',title];
  }
    function colorCardIcon(node) {
    const icon=node.querySelector('.metricicon');
    if(!icon) return;
    const title=node.querySelector('.cardtop')?.childNodes[0]?.textContent||'';
    let tone='blue',symbol='👥';
    if(/เสียชีวิต/.test(title)) {tone='violet';symbol='🕊️';}
    else if(/ESI/.test(title)) {tone='rose';symbol='🩹';}
    else if(/CRBSI|ติดเชื้อ|ภาวะแทรกซ้อน/.test(title)) {tone='amber';symbol='🦠';}
    else if(/Hct|Hb|โลหิต/.test(title)) {tone='rose';symbol='🩸';}
    else if(/Ferritin|TSAT|Calcium|Phosphorus|iPTH|Albumin|ผลตรวจ|ค่าเฉลี่ย/.test(title)) {tone='rose';symbol='🧪';}
    else if(/90 วัน|นัด|รายวัน|รายใหม่/.test(title)) {tone='violet';symbol='📅';}
    else if(/บริการ|ฟอกเลือด|หัตถการ|Kt\/V|URR|AVF|AVG|Catheter|เส้นฟอก/.test(title)) {tone='cyan';symbol='🩺';}
    else if(/ประเมิน|รักษาต่อเนื่อง|ผลลัพธ์/.test(title)) {tone='violet';symbol='📋';}
    else if(/ค่าใช้จ่าย/.test(title)) {tone='amber';symbol='💰';}
    else if(/เสียชีวิต|ย้ายออก/.test(title)) {tone='violet';symbol='🏥';}
    node.dataset.iconTone=tone;
    icon.classList.add('color-emoji-icon');
    icon.setAttribute('aria-hidden','true');
    icon.textContent=symbol;
  }
const systemIcons={
    labs:['rose','<path d="M9 3h6m-5 0v6l-5 9a2 2 0 0 0 1.7 3h10.6a2 2 0 0 0 1.7-3l-5-9V3M8 14h8"/><circle cx="10" cy="17" r=".6"/><circle cx="14" cy="18" r=".6"/>'],
    deceased:['slate','<path d="M4 19h16M8 19V9a4 4 0 0 1 8 0v10M12 8v7m-3-4h6"/>'],
    overview:['blue','<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>'],
    registry:['blue','<circle cx="9" cy="7" r="4"/><path d="M2 21v-2a6 6 0 0 1 12 0v2m3-17a4 4 0 0 1 0 8m0 3a5 5 0 0 1 5 5v1"/>'],
    service:['cyan','<path d="M2 12h5l3-8 4 16 3-8h5"/>'],
    anemia:['rose','<path d="M12 2S5 10 5 15a7 7 0 0 0 14 0c0-5-7-13-7-13Z"/><path d="M9 15a3 3 0 0 0 3 3"/>'],
    iron:['amber','<path d="m12 2 9 5v10l-9 5-9-5V7zM3 7l9 5 9-5m-9 5v10"/>'],
    mbd:['violet','<path d="m8 3 8 0 6 9-10 10L2 12Z M2 12h20M8 3l-2 9 6 10 6-10-2-9"/>'],
    nutrition:['green','<path d="M20 3C10 2 3 6 4 13c1 8 15 9 16-10Z M4 21 16 9"/>'],
    adequacy:['cyan','<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 6-6"/>'],
    access:['violet','<path d="M4 3v5a4 4 0 0 0 4 4h8a4 4 0 0 1 4 4v5M20 3v5a4 4 0 0 1-4 4H8a4 4 0 0 0-4 4v5"/>'],
    complications:['amber','<path d="m12 3 10 18H2Z M12 9v5m0 3h.01"/>'],
    reports:['blue','<path d="M14 2H5v20h14V7Z M14 2v5h5M8 17v-3m4 3v-6m4 6v-4"/>'],
    settings:['slate','<path d="m9 3 1-1h4l1 3 3 1 3-1 2 4-2 2v3l2 2-2 4-3-1-3 1-1 3h-4l-1-3-3-1-3 1-2-4 2-2v-3L1 9l2-4 3 1z"/><circle cx="12" cy="12" r="3"/>'],
    calendar:['violet','<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M8 2v6m8-6v6M3 11h18m-13 5h2m4 0h2"/>'],
    export:['green','<path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>'],
    menu:['blue','<path d="M3 6h18M3 12h18M3 18h18"/>'],
    info:['blue','<circle cx="12" cy="12" r="9"/><path d="M12 11v6m0-10h.01"/>'],
    close:['slate','<path d="m6 6 12 12M6 18 18 6"/>']
  };
  function iconMarkup(key,extra='') {
    const [tone,paths]=systemIcons[key]||systemIcons.info;
    return `<span class="system-icon icon-${tone} ${extra}" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false">${paths}</svg></span>`;
  }
  function sectionIcon(title) {
    if(/Hct|Hb|โลหิต|Lab|ผลตรวจ/.test(title)) return 'anemia';
    if(/CRBSI|ESI|ติดเชื้อ|ติดตาม|แทรกซ้อน/.test(title)) return 'complications';
    if(/Kt\/V|URR|เพียงพอ|ประสิทธิภาพ/.test(title)) return 'adequacy';
    if(/ทะเบียน|รายชื่อ|ผู้ป่วย/.test(title)) return 'registry';
    if(/บริการ|ฟอกเลือด/.test(title)) return 'service';
    if(/ตั้งค่า|เชื่อมต่อ/.test(title)) return 'settings';
    return page in systemIcons?page:'info';
  }
  function decorateSystemIcons(root=document) {
    root.querySelectorAll('.nav[data-page]').forEach(n=>{const holder=n.querySelector('span');if(holder)holder.outerHTML=iconMarkup(n.dataset.iconKey||n.dataset.page,'nav-icon');});
    root.querySelectorAll('.ptitle h2').forEach(n=>{if(!n.querySelector('.system-icon'))n.insertAdjacentHTML('afterbegin',iconMarkup(sectionIcon(n.textContent)));});
    root.querySelectorAll('.labtile').forEach(n=>{if(!n.querySelector('.system-icon'))n.insertAdjacentHTML('afterbegin',iconMarkup('anemia','lab-icon'));});
    root.querySelectorAll('.alerticon').forEach((n,i)=>{n.innerHTML=iconMarkup(['complications','calendar','service'][i%3]);});
    root.querySelectorAll('[data-close-detail]').forEach(n=>{if(n.classList.contains('detail-close'))n.innerHTML=iconMarkup('close');});
    const exportButton=root.querySelector('#export');
    if(exportButton)exportButton.innerHTML=iconMarkup('export')+'<span>ส่งออกรายงาน</span>';
    const menu=root.querySelector('.menuToggle');
    if(menu){menu.innerHTML=iconMarkup('menu');menu.setAttribute('aria-label','เปิดหรือปิดเมนู');}
    const logo=root.querySelector('.logo');
    if(logo)logo.innerHTML=iconMarkup('service');
  }
  function decorate(root=document.querySelector('#view')) {
    root.querySelectorAll('.card,tbody tr,.lineitem,.alertrow').forEach(node=>{
      if(!node.dataset.action) {
        let route;
        if(node.classList.contains('card')) route=inferCard(node);
        else if(node.matches('tbody tr') && labs[node.cells?.[0]?.querySelector('b')?.textContent]) route=['lab',node.cells[0].querySelector('b').textContent];
        else if(configs[page]?.[2] && node.classList.contains('lineitem')) route=['lab',selectedLab];
        else route=['fallback',''];
        node.dataset.action=route[0]; node.dataset.arg=route[1];
      }
      node.tabIndex=0; node.setAttribute('role','button');
      const title=node.querySelector('.cardtop')?.childNodes[0]?.textContent||node.cells?.[0]?.textContent||node.textContent;
      node.setAttribute('aria-label','ดูรายละเอียด '+title.trim().slice(0,100));
      node.title='กดเพื่อดูรายละเอียด';
      if(node.dataset.action==='infection') node.classList.add('infection');
      if(node.classList.contains('card')) colorCardIcon(node);
    });
    decorateSystemIcons(root);
  }
  function activate(node) {
    const {action,arg}=node.dataset;
    if(action==='patient') patientDetail(arg);
    else if(action==='storage-info'){const s=window.hdAppStorage;openDetail('ฐานข้อมูลจัดเก็บระบบ HD','ข้อมูลการเชื่อมต่อของระบบนี้',`<div class="detail-facts">${fact('เซิร์ฟเวอร์',s.host+':'+s.port)}${fact('ฐานข้อมูล',s.database)}${fact('ตารางของ HD',s.prefix+'*')}${fact('HOSxP ต้นทาง','10.0.11.2 / maechaem · อ่านข้อมูลเท่านั้น')}</div><p class="evidence-caption">ข้อมูลระบบนี้บันทึกในตาราง hdcc_ ที่สร้างใหม่ แยกจากตารางของระบบอื่น · ไม่แสดงรหัสผ่านในหน้าเว็บ</p>`);}
    else if(action==='deceased-filter'){deathMode=arg;render();document.querySelector('#deceased-list')?.scrollIntoView({block:'start',behavior:'smooth'});}
    else if(action==='evidence') evidenceDetail(arg);
    else if(action==='list') listDetail(arg);
    else if(action==='source') sourceDetail(arg);
    else if(action==='lab') labDetail(arg);
    else if(action==='lab-month') {const [k,i]=arg.split('|');labDetail(k,i);}
    else if(action==='infection') infectionDetail(arg);
    else fallback(node);
  }
  document.addEventListener('click',event=>{const node=event.target.closest('[data-action]');if(node) activate(node);});
  document.addEventListener('keydown',event=>{const node=event.target.closest('[data-action]');if(node && event.target===node && (event.key==='Enter'||event.key===' ')){event.preventDefault();activate(node);}});
  const originalIndices=indices;
  indices=function() {
    if(!rangeStart&&!rangeEnd) return originalIndices();
    return months.map((_,i)=>i).filter(i=>{const year=i<3?2026:2027,monthIndex=(i+9)%12;const start=`${year}-${String(monthIndex+1).padStart(2,'0')}-01`;const end=new Date(Date.UTC(year,monthIndex+1,0)).toISOString().slice(0,10);return (!rangeStart||end>=rangeStart)&&(!rangeEnd||start<=rangeEnd);});
  };
  function applyDateRange(start,end) {
    if(start&&end&&start>end) return false;
    rangeStart=start;rangeEnd=end;
    if(audit && periodData) {
      audit.group_summary=structuredClone(originalGroups);audit.overall=structuredClone(originalOverall);
      if(!start&&!end) periodPeople=null;
      else {
        const grouped=new Map();
        for(const r of periodData.daily_counts) {
          if(!r.date||(start&&r.date<start)||(end&&r.date>end)) continue;
          const code=r.code?.replace('.','');let source;
          if(r.source==='charge')source=['3000615','3000616','3000617','3002262','3004909','3004910','3004911'].includes(code)?'pd_charge':'hd_charge';
          else if(r.source==='opd'||r.source==='ipd')source=r.source+'_'+(code==='3995'?'hd':'pd')+'_procedure';
          else source=r.source==='service'?'hd_services':'hd_assessments';
          const key=r.hn.replace(/^0+/,'')||'0';
          for(const label of source==='hd_charge'&&['3004915','3006030','3006031'].includes(code)?[source,'chronic_hd_charge']:[source]) {
            const id=key+'|'+label+'|'+(r.code||'');
            const entry=grouped.get(id)||{key,source:label,code:r.code,icode:r.source==='charge'?r.code:undefined,records:0,first_date:r.date,last_date:r.date};
            entry.records+=r.records;entry.first_date=entry.first_date<r.date?entry.first_date:r.date;entry.last_date=entry.last_date>r.date?entry.last_date:r.date;grouped.set(id,entry);
          }
        }
        const evidence=new Map();
        for(const r of grouped.values()) {if(!evidence.has(r.key))evidence.set(r.key,{});const sources=evidence.get(r.key);(sources[r.source]||=[]).push(r);}
        const cutoff=new Date((end||periodData.checked_at.slice(0,10))+'T00:00:00Z');cutoff.setUTCDate(cutoff.getUTCDate()-90);const cutoffText=cutoff.toISOString().slice(0,10);
        periodPeople=lookupPeople.filter(p=>evidence.has(p.hn_key)).map(p=>{const sources=evidence.get(p.hn_key);const dates=Object.values(sources).flat().map(r=>r.last_date).sort();const recent=['hd_charge','opd_hd_procedure','ipd_hd_procedure','hd_services'].some(k=>sources[k]?.some(r=>r.last_date>=cutoffText));return {...p,evidence:sources,latest_evidence:dates.at(-1),has_recent_hd_evidence_90_days:recent};});
        for(const key of Object.keys(audit.group_summary)) {
          if(['hd_registry','pd_registry'].includes(key))continue;
          const rows=[...grouped.values()].filter(r=>r.source===key);const keys=new Set(rows.map(r=>r.key));const dates=rows.map(r=>r.last_date).sort();
          audit.group_summary[key]={patients:keys.size,excel_patients:people.filter(p=>p.in_excel&&keys.has(p.hn_key)).length,records:rows.reduce((s,r)=>s+r.records,0),last_date:dates.at(-1)||null};
        }
        audit.overall.historical_hd_evidence_patients=currentHD().length;
        audit.overall.historical_hd_outside_excel=currentHD().filter(p=>!p.in_excel).length;
        audit.overall.recent_hd_evidence_90_days=currentHD().filter(p=>p.has_recent_hd_evidence_90_days).length;
        audit.overall.cutoff_90_days=cutoffText;
      }
    }
    month.value='all';render();return true;
  }
  const dateForm=document.createElement('form');
  dateForm.className='period-toolbar';
  let maxDate=periodData?.checked_at.slice(0,10)||'2026-12-10';
  dateForm.innerHTML='<label>ช่วงเวลา<select id="hd-period-preset" aria-label="ช่วงเวลาสำเร็จรูป"><option value="all">ทั้งหมด</option><option value="month">เดือนที่ดึงข้อมูล</option><option value="fy">ปีงบประมาณ 2570</option><option value="90">90 วันล่าสุด</option><option value="custom">กำหนดเอง</option></select></label><label>วันที่เริ่มต้น<input type="date" id="hd-date-start"></label><label>วันที่สิ้นสุด<input type="date" id="hd-date-end"></label><button class="btn primary" type="submit">ใช้ช่วงเวลา</button><button class="btn" type="button" id="hd-date-reset">ล้างช่วงเวลา</button><span id="hd-date-error" role="alert"></span>';
  document.querySelector('.heading').after(dateForm);
  // Keep existing controls and selectors, but present them as one cohesive page hero.
  const hero=document.createElement('section');hero.className='hd-hero';hero.setAttribute('aria-label','ส่วนหัวและตัวเลือกช่วงเวลา');
  const heading=document.querySelector('.heading'),pageHeader=document.querySelector('main > header'),sourceNotice=document.querySelector('.notice');
  heading.before(hero);if(pageHeader)hero.append(pageHeader);hero.append(heading,dateForm);
  const sectionTabs=document.createElement('div');sectionTabs.className='section-tabs';sectionTabs.setAttribute('role','tablist');heading.after(sectionTabs);
  const provenance=document.createElement('details');provenance.className='hero-provenance';
  provenance.innerHTML='<summary>ⓘ แหล่งข้อมูลและขอบเขต</summary>';provenance.append(sourceNotice);hero.append(provenance);
  const startInput=dateForm.querySelector('#hd-date-start'),endInput=dateForm.querySelector('#hd-date-end'),preset=dateForm.querySelector('select');
  endInput.max=maxDate;startInput.max=maxDate;
  dateForm.onsubmit=event=>{event.preventDefault();const start=startInput.value,end=endInput.value;const error=dateForm.querySelector('[role="alert"]');if(start&&end&&start>end){error.textContent='วันที่เริ่มต้นต้องไม่เกินวันที่สิ้นสุด';return;}if((start&&start>maxDate)||(end&&end>maxDate)){error.textContent='เลือกได้ถึงวันที่ดึงข้อมูล '+day(maxDate);return;}error.textContent='';applyDateRange(start,end);};
  for(const input of [startInput,endInput]) input.oninput=()=>preset.value='custom';
  preset.onchange=()=>{const value=preset.value;if(value==='custom')return;endInput.value=value==='all'?'':maxDate;startInput.value='';if(value==='month')startInput.value=maxDate.slice(0,7)+'-01';if(value==='fy')startInput.value='2026-10-01';if(value==='90'){const d=new Date(maxDate+'T00:00:00Z');d.setUTCDate(d.getUTCDate()-90);startInput.value=d.toISOString().slice(0,10);}dateForm.requestSubmit();};
  dateForm.querySelector('#hd-date-reset').onclick=()=>{preset.value='all';preset.onchange();};
  function deceasedRows(mode=deathMode,term=deathSearch) {
    return (deathSnapshot?.patients||[]).filter(p=>{
      if((rangeStart||rangeEnd)&&(!p.death_date||(rangeStart&&p.death_date<rangeStart)||(rangeEnd&&p.death_date>rangeEnd)))return false;
      if(mode==='excel'&&!p.in_excel||mode==='outside'&&p.in_excel||mode==='review'&&!p.review_issues.length)return false;
      return !term||[p.hn,p.death_an,p.name].some(v=>String(v||'').toLocaleLowerCase().includes(term.toLocaleLowerCase()));
    });
  }
  function deceasedTable(rows) {
    if(!rows.length)return '<div class="empty">ไม่พบผู้เสียชีวิตที่มีประวัติ HD ตามเงื่อนไขที่เลือก</div>';
    return `<div class="tablewrap"><table class="deceased-table"><thead><tr><th>HN / AN</th><th>ชื่อ–สกุล</th><th>วันที่เสียชีวิต</th><th>สถานะ</th><th>แหล่งยืนยัน</th><th>หลักฐาน HD</th></tr></thead><tbody>${rows.map(p=>`<tr data-action="patient" data-arg="${e(p.hn_key)}"><td class="patient-identifiers"><span class="identifier-hn row-link"><small>HN</small> ${e(p.hn)}</span><span class="identifier-an"><small>AN</small> ${e(p.death_an||'—')}</span></td><td>${e(p.name)}<br><small class="muted">${p.in_excel?'อยู่ใน Excel':'นอก Excel'}</small></td><td>${e(day(p.death_date))}<br><small class="muted">${e(p.death_date_source||'ยังไม่มีวันที่')}</small></td><td><span class="pill deceased-status">เสียชีวิต</span>${p.review_issues.length?'<br><span class="pill lab-state-pending">ข้อมูลต้องตรวจสอบ</span>':''}</td><td>${e(p.sources.join(' / '))}</td><td>${e(p.hd_sources.map(k=>sourceNames[k]||k).join(' / '))}<br><small class="muted">HD ล่าสุดที่พบ ${e(day(p.last_hd_date))}</small></td></tr>`).join('')}</tbody></table></div>`;
  }
  function deceasedView() {
    const valid=Boolean(deathSnapshot?.checked_at),all=deceasedRows('all','');
    const metric=value=>valid?value:'—';
    const unknown=(deathSnapshot?.patients||[]).filter(p=>!p.death_date).length;
    return `<div class="cards">${actionCard('ผู้เสียชีวิตที่มีประวัติ HD',metric(all.length),'คน','ตามช่วงวันที่เสียชีวิตที่เลือก','deceased-filter','all')}${actionCard('ผู้เสียชีวิตใน Excel',metric(all.filter(p=>p.in_excel).length),'คน','เทียบทะเบียน Excel 22 คน','deceased-filter','excel')}${actionCard('ผู้เสียชีวิตนอก Excel',metric(all.filter(p=>!p.in_excel).length),'คน','มีหลักฐาน HD ในฐานจริง','deceased-filter','outside')}${actionCard('ข้อมูลเสียชีวิตที่ต้องตรวจสอบ',metric(all.filter(p=>p.review_issues.length).length),'คน','วันที่หรือสถานะจากแต่ละแหล่งไม่ตรงกัน','deceased-filter','review')}</div>`+panel('ทะเบียนผู้เสียชีวิตที่มีประวัติฟอกเลือด HD','1 แถวต่อคน · กดแถวเพื่อดูข้อมูลยืนยันและหลักฐาน HD',`<div class="registry-tools"><input type="search" id="deceased-search" aria-label="ค้นหาทะเบียนผู้เสียชีวิต" placeholder="ค้นหา HN, AN หรือชื่อ" value="${e(deathSearch)}"><select id="deceased-mode" aria-label="กลุ่มผู้เสียชีวิต"><option value="all">ผู้เสียชีวิตทั้งหมด</option><option value="excel">อยู่ใน Excel</option><option value="outside">อยู่นอก Excel</option><option value="review">ข้อมูลต้องตรวจสอบ</option></select><button type="button" class="btn" id="deceased-refresh" ${location.protocol==='file:'?'disabled':''}>🔄 ตรวจข้อมูลจาก HOSxP</button></div><p class="evidence-caption" id="deceased-count" aria-live="polite">${valid?'แสดง '+deceasedRows().length+' คน · ตรวจจากกลุ่มผู้มีประวัติ HD '+deathSnapshot.cohort_count+' คน':'รอข้อมูลทะเบียนผู้เสียชีวิต'}</p>${deathSnapshot?.sync_state==='error'?`<div class="empty-detail">${e(deathSnapshot.message)}</div>`:''}<div id="deceased-list">${valid?deceasedTable(deceasedRows()):'<div class="empty">ยังไม่มีข้อมูลที่ซิงก์สำเร็จ จึงยังสรุปจำนวนไม่ได้</div>'}</div><p class="evidence-caption">ตรวจสถานะเสียชีวิตเมื่อ ${e(valid?new Date(deathSnapshot.checked_at).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'}):'—')} · หลักฐานกลุ่ม HD เป็นข้อมูลสำรวจเมื่อ ${e(deathSnapshot?.cohort_checked_at?new Date(deathSnapshot.cohort_checked_at).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'}):'—')}<br>ช่วงเวลาหน้านี้กรองตามวันที่เสียชีวิต ไม่ใช่วันที่ฟอกเลือด${unknown?' · มี '+unknown+' คนไม่มีวันที่เสียชีวิตที่ใช้กรองได้':''}<br>AN แสดงเฉพาะที่สัมพันธ์กับบันทึกเสียชีวิต · ทะเบียนนี้ไม่ใช่ข้อสรุปว่าเสียชีวิตจากการฟอกไต</p>`);
  }
  function registryView() {
    const filtered=selectedPeople().filter(p=>!search||[p.hn_key,p.patient?.hn,p.patient?.name,admissionState(p).an].some(v=>String(v||'').toLowerCase().includes(search.toLowerCase())));
    return `<div class="cards">${actionCard('ผู้ป่วย HD ตาม Excel',currentHD().filter(p=>p.in_excel).length,'คน',rangeStart||rangeEnd?'มีข้อมูลในช่วงที่เลือก':'พบหลักฐานในฐานจริงครบ','list','excel')}${actionCard('ผู้มีประวัติ HD ทั้งหมด',audit.overall.historical_hd_evidence_patients,'คน','ทุกช่วงเวลาที่ตรวจ ไม่ใช่ยอด Active','list','all')}${actionCard('มีหลักฐานใน 90 วัน',audit.overall.recent_hd_evidence_90_days,'คน','ตั้งแต่ '+day(audit.overall.cutoff_90_days),'list','recent')}${actionCard('ผู้มีประวัติ HD นอก Excel',audit.overall.historical_hd_outside_excel,'คน','ตรวจสอบก่อนเพิ่มเข้าทะเบียน','list','outside')}</div>`+panel('ทะเบียนและหลักฐานผู้ป่วย HD','อายุ/เพศ สิทธิตามทะเบียน และหลักฐาน HD · กดแถวเพื่อดูรายละเอียด',`<div class="registry-tools"><select id="hd-cohort" aria-label="กลุ่มผู้ป่วย"><option value="excel">ตาม Excel</option><option value="all">ประวัติ HD ทั้งหมด</option><option value="recent">หลักฐาน HD ใน 90 วัน</option><option value="outside">นอก Excel</option></select><input id="hd-search" type="search" aria-label="ค้นหา HN, AN หรือชื่อ" placeholder="ค้นหา HN, AN หรือชื่อผู้ป่วย" value="${e(search)}"></div><p class="evidence-caption" aria-live="polite">แสดง ${filtered.length} คน · คลิกการ์ดเพื่อดูรายชื่อในกลุ่มนั้น</p><div id="hd-patient-list">${patientRows(filtered)}</div><p class="evidence-caption">สถานะแอดมิตจาก ipt: AN เฉพาะรายการที่ยังไม่มีวันจำหน่าย · ตรวจเมื่อ ${e(admissions?new Date(admissions.checked_at).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'}):'ยังไม่มีข้อมูล')}<br>ข้อมูลสำเนา ณ ${e(stamp)} · ตัวกรองเดือนด้านบนไม่ใช้กับทะเบียนประวัติทั้งหมด · ไม่สรุปผู้รักษาต่อเนื่องจากประวัติเพียงอย่างเดียว<br>HD ครั้งแรกที่พบไม่ใช่วันที่เริ่มฟอกไต · วันที่ในตารางเป็นหลักฐานตามช่วงที่เลือก ไม่รวมแบบประเมินหรือ PD<br>อายุ/เพศและสิทธิตามทะเบียนตรวจเมื่อ ${e(window.hdRegistryProfiles?.checked_at?new Date(window.hdRegistryProfiles.checked_at).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'}):'ยังไม่มีข้อมูล')} · สิทธิที่แสดงไม่ใช่การรับรองสิทธิเรียกเก็บ</p>`);
  }
  function serviceView() {
    const keys=['hd_charge','opd_hd_procedure','hd_assessments','hd_services'];
    return `<div class="cards">${keys.map(k=>actionCard(sourceNames[k],audit.group_summary[k].patients,'คน',audit.group_summary[k].records.toLocaleString('th-TH')+' รายการ/แถว','source',k)).join('')}</div>`+panel('แหล่งหลักฐานบริการ HD','ข้อมูลทุกช่วงเวลาในสำเนาฐานจริง',`<div class="tablewrap"><table><thead><tr><th>แหล่งข้อมูล</th><th>ผู้ป่วยทั้งหมด</th><th>ตรง Excel</th><th>รายการ/แถว</th><th>วันที่ล่าสุด</th></tr></thead><tbody>${Object.entries(audit.group_summary).map(([k,s])=>`<tr data-action="source" data-arg="${e(k)}"><td class="row-link">${e(sourceNames[k]||k)}</td><td>${s.patients}</td><td>${s.excel_patients}</td><td>${s.records}</td><td>${e(day(s.last_date))}</td></tr>`).join('')}</tbody></table></div><p class="evidence-caption">แยก HD และ PD ตามแหล่งข้อมูล ไม่รวมจำนวนแถวต่างแหล่งเป็นจำนวนครั้งฟอกเลือด</p>`);
  }
  function renderGroupedNavigation(){
    const group=menuGroupFor(page);if(!group)return;
    menuLastPage[group.key]=page;
    document.querySelector('#pagetitle').textContent=group.title;
    sidebar.querySelectorAll('.nav[data-menu-group]').forEach(button=>{const active=button.dataset.menuGroup===group.key;button.classList.toggle('active',active);if(active)button.setAttribute('aria-current','page');else button.removeAttribute('aria-current');});
    const multiple=group.pages.length>1;sectionTabs.hidden=!multiple;sectionTabs.setAttribute('aria-label','หมวดข้อมูล '+group.title);
    sectionTabs.innerHTML=multiple?group.pages.map(([id,label])=>`<button type="button" role="tab" id="section-tab-${id}" aria-controls="view" aria-selected="${id===page}" tabindex="${id===page?0:-1}" data-section-page="${id}">${e(label)}</button>`).join(''):'';
    const panelElement=document.querySelector('#view');panelElement.setAttribute('role',multiple?'tabpanel':'region');panelElement.setAttribute('aria-labelledby',multiple?'section-tab-'+page:'pagetitle');
    sectionTabs.querySelectorAll('[data-section-page]').forEach(button=>button.onclick=()=>{page=button.dataset.sectionPage;render();document.querySelector('#section-tab-'+page)?.focus();});
  }
  sectionTabs.addEventListener('keydown',event=>{
    if(!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;
    const group=menuGroupFor(page);if(!group||group.pages.length<2)return;
    event.preventDefault();let i=group.pages.findIndex(([id])=>id===page);
    i=event.key==='Home'?0:event.key==='End'?group.pages.length-1:(i+(event.key==='ArrowRight'?1:-1)+group.pages.length)%group.pages.length;
    page=group.pages[i][0];render();document.querySelector('#section-tab-'+page)?.focus();
  });
  render=function() {
    document.body.dataset.page=page;
    baseRender();
    if(audit && page==='registry') document.querySelector('#view').innerHTML=registryView();
    if(audit && page==='service') document.querySelector('#view').innerHTML=serviceView();
    if(page==='deceased')document.querySelector('#view').innerHTML=deceasedView();
    if(page==='settings'&&window.hdAppStorage?.enabled){
      const storage=window.hdAppStorage;
      document.querySelector('#view').innerHTML=panel('ฐานข้อมูลจัดเก็บระบบ HD','เชื่อมต่อฐานร่วมโดยใช้ตารางใหม่แยกเฉพาะระบบ',`<div class="tablewrap"><table><thead><tr><th>รายการ</th><th>ค่าที่ใช้งาน</th><th>สถานะ</th></tr></thead><tbody>${[['เซิร์ฟเวอร์',storage.host+':'+storage.port],['ฐานข้อมูล',storage.database],['ชื่อตารางของ HD',storage.prefix+'*'],['HOSxP ต้นทาง','10.0.11.2 / maechaem']].map(([label,value])=>`<tr data-action="storage-info"><td>${e(label)}</td><td>${e(value)}</td><td><span class="pill">${label==='HOSxP ต้นทาง'?'อ่านข้อมูลเท่านั้น':'ใช้งานแล้ว'}</span></td></tr>`).join('')}</tbody></table></div><p class="evidence-caption">ตารางเดิมของระบบอื่นไม่ถูกใช้บันทึกข้อมูล HD · SQLite ในเครื่องใช้เป็นแคชสำหรับการซิงก์เท่านั้น</p>`)+panel('ส่วนที่ยังต้องพัฒนา','สถานะของระบบปัจจุบัน','<div class="empty">นำเข้าไฟล์พร้อมตรวจสอบก่อนบันทึก · เกณฑ์ KPI ที่ผ่านการอนุมัติ</div>');
    }
    const historical=audit && ['registry','service','deceased'].includes(page);
    document.querySelector('.heading p').textContent=historical?'ข้อมูลประวัติทุกช่วงเวลาที่ตรวจ · สำเนาฐานจริง ไม่ใช่ข้อมูลสด':originalSubtitle;
    document.querySelector('.notice').textContent=historical?'แหล่งข้อมูล: Excel + maechaem · ตรวจสอบเมื่อ '+stamp+' · คลิกการ์ดหรือแถวเพื่อดูรายละเอียด':originalNotice;
    document.querySelectorAll('.controls select').forEach(n=>n.disabled=Boolean(historical));
    document.querySelector('.status').textContent=audit?'● รายชื่อจากฐานจริง · Lab สรุป Excel':'● ข้อมูลสรุป Excel · โหมดต้นแบบ';
    if(page==='deceased') {
      document.querySelector('.heading p').textContent='เฉพาะผู้มีหลักฐาน HD ที่พบข้อมูลเสียชีวิต · กรองตามวันที่เสียชีวิต';
      document.querySelector('.notice').textContent='แหล่งยืนยัน: patient, ทะเบียน death และการจำหน่ายเสียชีวิตใน ipt · ไม่ใช้ CKD หรือรหัสวินิจฉัยอย่างเดียวระบุกลุ่ม HD';
      document.querySelector('.status').textContent=deathSnapshot?.sync_state==='error'?'● ทะเบียนผู้เสียชีวิต · แสดงข้อมูลครั้งก่อน':'● ทะเบียนผู้เสียชีวิต HD · ข้อมูลจากฐานจริง';
      const mode=document.querySelector('#deceased-mode');mode.value=deathMode;mode.onchange=()=>{deathMode=mode.value;render();};
      document.querySelector('#deceased-search').oninput=event=>{deathSearch=event.target.value;document.querySelector('#deceased-list').innerHTML=deceasedTable(deceasedRows());document.querySelector('#deceased-count').textContent='แสดง '+deceasedRows().length+' คน';decorate();};
      document.querySelector('#deceased-refresh').onclick=()=>document.dispatchEvent(new CustomEvent('hd:refresh-deaths'));
    }
    if(audit && page==='overview') {
      const cards=document.querySelectorAll('#view > .cards:not([aria-label]) .card');
      if(cards[1]) cards[1].querySelector('.muted').textContent='มีประวัติ HD ครบ 22 คน · สถานะ Active ยังไม่ยืนยัน';
    }
    const cohortSelect=document.querySelector('#hd-cohort');
    if(cohortSelect){cohortSelect.value=cohort;cohortSelect.onchange=()=>{cohort=cohortSelect.value;render();document.querySelector('#hd-cohort').focus();};}
    const searchBox=document.querySelector('#hd-search');
    if(searchBox) searchBox.oninput=()=>{search=searchBox.value;const filtered=selectedPeople().filter(p=>[p.hn_key,p.patient?.hn,p.patient?.name,admissionState(p).an].some(v=>String(v||'').toLowerCase().includes(search.toLowerCase())));document.querySelector('#hd-patient-list').innerHTML=patientRows(filtered);document.querySelector('[aria-live="polite"]').textContent='แสดง '+filtered.length+' คน';decorate();};
    decorate();
    decorateSystemIcons();
    renderGroupedNavigation();
    const periodText=rangeStart||rangeEnd?(page==='deceased'?'ช่วงวันที่เสียชีวิต ':'ช่วงบริการ ')+day(rangeStart)+' – '+day(rangeEnd||maxDate):'ข้อมูลทุกช่วงเวลา';
    document.querySelector('.notice').textContent+=' · '+periodText;
    if(rangeStart||rangeEnd) {document.querySelectorAll('.controls select').forEach(n=>n.disabled=true);if(!['registry','service','deceased'].includes(page))document.querySelector('.notice').textContent+=' · Lab สรุปรายเดือน แสดงเดือนที่ทับซ้อนช่วงวันที่';}
    document.dispatchEvent(new CustomEvent('hd:view-rendered'));
  };
  window.hdClinicalContext=()=>({page,rangeStart,rangeEnd,month:month.value,selectedLab});
  window.hdAdmissionDisplay=hn=>admissionState(lookupPeople.find(p=>p.patient?.hn===hn)||{patient:{hn}});
  window.hdSetLabDateLimit=date=>{maxDate=date;startInput.max=date;endInput.max=date;};
  window.hdSetDeathSnapshot=data=>{deathSnapshot=data;window.hdDeathSnapshot=data;if(page==='deceased')render();};
  const copyrightYear=new Intl.DateTimeFormat('en',{year:'numeric',timeZone:'Asia/Bangkok'}).format(new Date());
  document.querySelector('.foot').innerHTML='<span>HD Care Connect · พัฒนาโดย <span class="developer-name">นายศุภชัย นะที</span></span><span class="copyright">Copyright © '+copyrightYear+' HD Care Connect. All rights reserved. · สงวนลิขสิทธิ์</span>';
  render();
})();








