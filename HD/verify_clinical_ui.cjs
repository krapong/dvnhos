const fs=require('node:fs');
const vm=require('node:vm');
const assert=require('node:assert/strict');
const path=require('node:path');
const privateDir='C:/Users/Lenovo/.codex/visualizations/2026/12/09/01a25a98-28b4-7731-852f-7b32f9605c57';
const audit=JSON.parse(fs.readFileSync(path.join(privateDir,'HD_identification_sources_2026-12-10.json'),'utf8'));
const comparison=JSON.parse(fs.readFileSync(path.join(privateDir,'HD_registry_comparison_2026-12-10.json'),'utf8'));
const script=fs.readFileSync('clinical-navigation.js','utf8');
const admissions=JSON.parse(fs.readFileSync(path.join(privateDir,'HD_admissions_snapshot.json'),'utf8'));
const context=vm.createContext({assert,audit,comparison,admissions,deathSnapshot:null,window:{hdRegistryProfiles:JSON.parse(fs.readFileSync(path.join(privateDir,'HD_registry_profiles.json'),'utf8'))},dialog:{dataset:{}},document:{dispatchEvent:()=>{}},CustomEvent:class{},periodData:undefined,rangeStart:'',rangeEnd:'',currentHD:()=>audit.patients,currentLookup:()=>audit.patients,people:audit.patients,lookupPeople:audit.patients,cohort:'excel',stamp:'10/12/2569',search:'',sourceNames:{},page:'overview',configs:{overview:[],anemia:['','','Hct']},selectedLab:'Hct',labs:{Hct:{desc:'Hematocrit',unit:'%',n:[7,7],avg:[34.43,31.99]}},months:['ต.ค.','พ.ย.'],indices:()=>[0,1],mean:(k,i)=>[34.43,31.99][i],fmt:n=>n??'—',day:s=>s||'—',e:value=>String(value??'—').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),openDetail:(title,subtitle,body)=>{context.lastDetail={title,subtitle,body};},empty:()=>{},card:()=>{}});
for(const [name,next] of [['fact','actionCard'],['admissionState','patientRows'],['patientRows','selectedPeople'],['selectedPeople','listDetail'],['patientDetail','evidenceDetail'],['labDetail','sourceDetail'],['inferCard','decorate']]) {
  const start=script.indexOf('  function '+name+'(');
  const end=script.indexOf('  function '+next+'(',start);
  assert(start>=0 && end>start);
  vm.runInContext(script.slice(start,end),context);
}
const routeFor=title=>context.inferCard({querySelector:()=>({childNodes:[{textContent:title}]})});
assert.deepEqual(Array.from(routeFor('ผู้ติดเชื้อ CRBSI')),['infection','CRBSI']);
assert.deepEqual(Array.from(routeFor('ผู้ติดเชื้อ ESI')),['infection','ESI']);
assert.deepEqual(Array.from(routeFor('ทะเบียนผู้ป่วยในไฟล์')),['list','excel']);
assert.deepEqual(Array.from(routeFor('Hct ค่าเฉลี่ย')),['lab','Hct']);
assert.deepEqual(Array.from(routeFor('ผู้ป่วย HD ที่รักษาต่อเนื่อง')),['pending','สถานะผู้รักษาต่อเนื่อง']);
assert.equal(context.selectedPeople('excel').length,22);
assert.equal(context.selectedPeople('all').length,51);
assert.equal(context.selectedPeople('recent').length,27);
const html=context.patientRows(context.selectedPeople('excel'));
assert.equal((html.match(/data-action="patient"/g)||[]).length,22);
for(const person of audit.patients) {
  context.patientDetail(person.hn_key);
  assert(context.lastDetail.subtitle.includes(person.patient.hn));
  assert(context.lastDetail.body.includes('data-action="evidence"'));
}
const hostile=structuredClone(audit.patients[0]);
hostile.patient.name='<img src=x onerror=alert(1)>';
assert(!context.patientRows([hostile]).includes('<img'));
assert(context.patientRows([hostile]).includes('&lt;img'));
context.labDetail('Hct');
assert.equal((context.lastDetail.body.match(/data-action="lab-month"/g)||[]).length,2);
context.labDetail('Hct','1');
assert(context.lastDetail.body.includes('31.99'));
assert(!context.lastDetail.body.includes('34.43'));
for(const file of ['HD_Command_Center_offline.html',path.join(privateDir,'HD_Command_Center_private.html')]) {
  const content=fs.readFileSync(file,'utf8');
  assert.equal((content.match(/id="clinical-navigation"/g)||[]).length,1);
  assert.equal((content.match(/id="clinical-theme"/g)||[]).length,1);
  for(const match of content.matchAll(/<script(?:\s[^>]*)?>([\s\S]*?)<\/script>/g)) new vm.Script(match[1]);
  if(file==='HD_Command_Center_offline.html') assert(!content.includes('window.hdAuditSnapshot='));
  else assert(content.indexOf('window.hdAuditSnapshot=')<content.indexOf('id="clinical-navigation"'));
}
console.log('Passed: card routes, cohorts 22/51/27, 51 patient detail views, 22 patient links, Lab month drill-down, HTML escaping, both bundled viewers.');

assert(html.includes('<th>HN / AN</th><th>ชื่อ–สกุล</th><th>อายุ / เพศ</th>'));
assert(html.includes('สิทธิตามทะเบียน HOSxP')&&html.includes('HD ครั้งแรกที่พบ')&&html.includes('หลักฐาน HD'));
assert.equal((html.match(/<th>/g)||[]).length,9);
const sample=audit.patients.find(p=>admissions.checked_hns.includes(p.patient.hn));
assert.equal(context.admissionState(sample).an,'—');
context.admissions={checked_at:'2026-12-10T10:00:00+07:00',checked_hns:[sample.patient.hn],open_admissions:[{hn:sample.patient.hn,an:'000012345',admitted_date:'2026-12-10'}]};
assert.equal(context.admissionState(sample).an,'000012345');
assert(context.patientRows([sample]).includes('000012345'));
context.admissions=undefined;
assert.equal(context.admissionState(sample).label,'รอตรวจสอบแอดมิต');
console.log('Passed: combined two-line HN/AN column, AN leading zeros, open admission and unknown admission states.');


const dailySnapshot=JSON.parse(fs.readFileSync(path.join(privateDir,'HD_period_snapshot.json'),'utf8'));
const datedAudit=structuredClone(audit);
const timeContext=vm.createContext({audit:datedAudit,periodData:dailySnapshot,people:datedAudit.patients,lookupPeople:datedAudit.patients,originalGroups:structuredClone(audit.group_summary),originalOverall:structuredClone(audit.overall),rangeStart:'',rangeEnd:'',periodPeople:null,structuredClone,month:{value:'all'},render:()=>{}});
timeContext.currentHD=()=>timeContext.periodPeople?timeContext.periodPeople.filter(p=>['hd_charge','opd_hd_procedure','ipd_hd_procedure','hd_services','hd_assessments'].some(k=>p.evidence[k])):datedAudit.patients;
vm.runInContext(script.slice(script.indexOf('  function applyDateRange('),script.indexOf('  const dateForm=')),timeContext);
assert.equal(timeContext.applyDateRange('2026-12-09','2026-12-01'),false);
assert.equal(timeContext.rangeStart,'');
assert.equal(timeContext.applyDateRange('2026-12-01','2026-12-09'),true);
for(const p of timeContext.periodPeople) for(const rows of Object.values(p.evidence)) for(const r of rows) {
  assert(r.first_date>='2026-12-01'&&r.last_date<='2026-12-09');
}
const allowedHD=new Set(['3000619','3000620','3000621','3004914','3004915','3006030','3006031']);
const independentCount=dailySnapshot.daily_counts.filter(r=>r.source==='charge'&&allowedHD.has(r.code)&&r.date>='2026-12-01'&&r.date<='2026-12-09').reduce((s,r)=>s+r.records,0);
assert.equal(timeContext.audit.group_summary.hd_charge.records,independentCount);
assert.equal(timeContext.applyDateRange('1900-01-01','1900-01-31'),true);
assert.equal(timeContext.currentHD().length,0);
assert.equal(timeContext.audit.group_summary.hd_charge.records,0);
assert.equal(timeContext.applyDateRange('',''),true);
assert.equal(timeContext.currentHD().length,51);
assert.equal(timeContext.audit.group_summary.hd_charge.records,audit.group_summary.hd_charge.records);
const samplePerson=audit.patients[0];
context.periodData={checked_hns:[samplePerson.patient.hn],admission_history:[{hn:samplePerson.patient.hn,an:'000111222',admitted_date:'2026-11-28',discharge_date:'2026-12-05'}]};
context.rangeEnd='2026-12-03';
assert.equal(context.admissionState(samplePerson).an,'000111222');
context.rangeEnd='2026-12-05';
assert.equal(context.admissionState(samplePerson).an,'—');
console.log('Passed: date range validation, exact daily aggregation, empty range, reset, historical admission and discharge boundary.');




const clinicalSample=structuredClone(audit.patients[0]);
clinicalSample.evidence={hd_charge:[{first_date:'2024-02-01',last_date:'2026-01-01'}],opd_hd_procedure:[{first_date:'2024-01-01',last_date:'2026-02-01'}],pd_charge:[{first_date:'2020-01-01',last_date:'2030-01-01'}],hd_assessments:[{first_date:'2019-01-01',last_date:'2031-01-01'}]};
let facts=context.registryRowFacts(clinicalSample);
assert.equal(facts.first,'2024-01-01');
assert.equal(facts.last,'2026-02-01');
assert.equal(facts.sources.length,2);
context.deathSnapshot={patients:[{hn_key:clinicalSample.hn_key,death_date:'2026-03-01'}]};
context.rangeEnd='2026-02-28';
assert.notEqual(context.registryRowFacts(clinicalSample).state.label,'เสียชีวิต');
context.rangeEnd='2026-03-01';
assert.equal(context.registryRowFacts(clinicalSample).state.label,'เสียชีวิต');
const personProfile=context.window.hdRegistryProfiles.patients.find(p=>p.hn===clinicalSample.patient.hn);
const previousAge=personProfile.age_years;personProfile.age_years=0;
assert(context.patientRows([clinicalSample]).includes('0 ปี'));personProfile.age_years=previousAge;
console.log('Passed: nine registry columns, real profiles, zero age, HD-only evidence dates and deceased status as of selected date.');
