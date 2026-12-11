/* Local HOSxP polling. All fetches stay on this local application's origin. */
(() => {
  'use strict';
  const esc=v=>String(v??'—').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const states={confirmed:'ยืนยันแล้ว',pending:'รอผล',unconfirmed:'รอยืนยันผล',rejected:'ใบสั่งตรวจถูกปฏิเสธ'};
  const context=()=>window.hdClinicalContext?.()||{page:'overview',rangeStart:'',rangeEnd:'',month:'all'};
  const clinicalPages={anemia:['Hct','Hb'],iron:['TSAT','Ferritin'],mbd:['Calcium','Phosphorus','iPTH'],nutrition:['Albumin']};
  let payload=null,busy=false,requestId=0,controller=null,timer=null,pageSize=40,visibleRows=40,patientVisibleRows=40;
  let currentKey='',filter='',selectedState='all',showAllTests=false,requestError='';
  let previousViewPage=context().page;
  let deathBusy=false,deathUpdatedAt=0;
  const exportButton=document.querySelector('#export'),originalExport=exportButton.onclick;
  const bar=document.createElement('section');bar.className='lab-sync-bar';bar.setAttribute('aria-label','สถานะซิงก์ Lab');
  document.querySelector('.period-toolbar').after(bar);
  const detail=document.createElement('dialog');detail.className='hd-detail lab-result-dialog';detail.setAttribute('aria-labelledby','live-result-title');
  detail.innerHTML='<div class="detail-header"><div><div class="eyebrow">HOSxP / ผลตรวจต้นฉบับ</div><h2 id="live-result-title"></h2></div><button class="detail-close" aria-label="ปิดผลตรวจ">×</button></div><div class="detail-body"></div>';
  document.body.append(detail);detail.querySelector('button').onclick=()=>detail.close();
  const today=()=>{const parts=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Bangkok',year:'numeric',month:'2-digit',day:'2-digit'}).formatToParts(new Date());return ['year','month','day'].map(k=>parts.find(p=>p.type===k).value).join('-');};
  window.hdSetLabDateLimit?.(today());
  function dates() {
    const c=context(),now=today(),year=Number(now.slice(0,4));
    let start=c.rangeStart||`${year-(Number(now.slice(5,7))<10?1:0)}-10-01`,end=c.rangeEnd||now;
    if(!c.rangeStart&&!c.rangeEnd&&c.month!=='all') {const i=Number(c.month),m=(i+9)%12,y=i<3?2026:2027;start=`${y}-${String(m+1).padStart(2,'0')}-01`;end=new Date(Date.UTC(y,m+1,0)).toISOString().slice(0,10);if(end>now)end=now;}
    return {start,end};
  }
  const dateLabel=s=>s&&s!=='0000-00-00'?new Date(s+'T00:00:00+07:00').toLocaleDateString('th-TH',{timeZone:'Asia/Bangkok'}):'—';
  const timeLabel=s=>s?new Date(s).toLocaleString('th-TH',{timeZone:'Asia/Bangkok'}):'ยังไม่เคยซิงก์สำเร็จ';
  function inSyncRange(){const d=dates();return Boolean(payload?.last_success_at&&payload.start===d.start&&payload.end===d.end);}
  function allRows(){return inSyncRange()?payload.results:[];}
  function codesForPage(){return (clinicalPages[context().page]||[]).flatMap(k=>payload?.mapping?.[k]||[]).map(Number);}
  function filteredRows(hn=null) {
    let rows=allRows();
    if(hn) return rows.filter(r=>r.hn===hn);
    if(!showAllTests&&clinicalPages[context().page]) {const codes=codesForPage();rows=rows.filter(r=>codes.includes(Number(r.lab_items_code)));}
    if(selectedState!=='all')rows=rows.filter(r=>r.state===selectedState);
    if(filter){const term=filter.toLocaleLowerCase();rows=rows.filter(r=>[r.hn,r.patient_name,r.item_name,r.lab_items_code].some(v=>String(v||'').toLocaleLowerCase().includes(term)));}
    return rows;
  }
  function groupedPatients(rows) {
    const groups=new Map();
    const sorted=[...rows].sort((a,b)=>String(b.order_date||'').localeCompare(String(a.order_date||''))||String(b.order_time||'').localeCompare(String(a.order_time||''))||Number(b.lab_order_number)-Number(a.lab_order_number));
    for(const row of sorted) {
      if(!groups.has(row.hn))groups.set(row.hn,{hn:row.hn,name:row.patient_name,labs:new Map()});
      const person=groups.get(row.hn),code=String(row.lab_items_code);
      if(!person.labs.has(code))person.labs.set(code,[]);
      person.labs.get(code).push(row);
    }
    return [...groups.values()].sort((a,b)=>a.hn.localeCompare(b.hn));
  }
  function labColumns(rows) {
    const columns=new Map(),preferred=[53,52,1675,181,1617,1759,167];
    for(const row of rows)if(!columns.has(String(row.lab_items_code)))columns.set(String(row.lab_items_code),{code:String(row.lab_items_code),name:row.item_name});
    const rank=code=>preferred.includes(Number(code))?preferred.indexOf(Number(code)):preferred.length;
    return [...columns.values()].sort((a,b)=>rank(a.code)-rank(b.code)||a.name.localeCompare(b.name,'th')||Number(a.code)-Number(b.code));
  }
  const patientCount=rows=>new Set(rows.map(r=>r.hn)).size;
  const countCaption=rows=>`${patientCount(rows)} คน · ${rows.length} ผลตรวจ · 1 แถวต่อคน แสดงผลล่าสุดของแต่ละชนิดตามตัวกรอง`;
  function table(rows,limit) {
    if(!rows.length)return '<div class="empty">'+(inSyncRange()?'ไม่พบรายการตรวจตามเงื่อนไขในช่วงวันที่นี้':'กำลังรอผลซิงก์ของช่วงวันที่ที่เลือก')+'</div>';
    const columns=labColumns(rows),people=groupedPatients(rows);
    return `<div class="tablewrap lab-matrix-wrap"><table class="lab-patient-matrix"><thead><tr><th>HN / AN</th><th>ชื่อ–สกุล</th><th>สถานะ</th>${columns.map(c=>`<th>${esc(c.name)}<br><small>รหัส ${esc(c.code)}</small></th>`).join('')}</tr></thead><tbody>${people.slice(0,limit).map(p=>{const admission=window.hdAdmissionDisplay?.(p.hn)||{an:'—',label:'รอตรวจสอบแอดมิต',tone:'gray'};return `<tr data-lab-patient="${esc(p.hn)}" data-action="patient" data-arg="${esc(p.hn.replace(/^0+/,'')||'0')}" tabindex="0" role="button" aria-label="ดูรายละเอียดผู้ป่วย HN ${esc(p.hn)}"><td class="patient-identifiers"><span class="identifier-hn row-link"><small>HN</small> ${esc(p.hn)}</span><span class="identifier-an"><small>AN</small> ${esc(admission.an)}</span></td><td class="matrix-patient-name">${esc(p.name)}</td><td><span class="pill ${esc(admission.tone)}">${esc(admission.label)}</span></td>${columns.map(c=>{const results=p.labs.get(c.code);if(!results)return '<td class="matrix-no-result">—</td>';const r=results[0];return `<td><button type="button" class="lab-cell" data-live-history="${esc(p.hn+'|'+c.code)}" aria-label="ดูผล ${esc(c.name)} ทั้งหมดของ HN ${esc(p.hn)}"><strong>${r.result===null||r.result.trim()===''?'—':esc(r.result)}</strong><span class="lab-cell-unit">${esc(r.unit)}</span><small>${esc(dateLabel(r.order_date))}</small><span class="pill lab-state-${esc(r.state)}">${states[r.state]||'ไม่ระบุ'}</span><small class="lab-cell-history">${results.length} ผลตามตัวกรอง · ดูประวัติ ↗</small></button></td>`;}).join('')}</tr>`;}).join('')}</tbody></table></div><p class="evidence-caption">เลื่อนตารางแนวนอนเพื่อดู Lab ต่อกัน · ช่องว่างหมายถึงไม่พบรายการตามตัวกรอง · กดผลเพื่อดูประวัติทั้งหมดของ Lab ชนิดนั้นในช่วงวันที่เลือก</p>`;
  }
  function openHistory(key) {
    const [hn,code]=key.split('|');
    const rows=allRows().filter(r=>r.hn===hn&&String(r.lab_items_code)===code);
    if(!rows.length)return;
    delete detail.dataset.resultKey;detail.dataset.historyKey=key;
    detail.querySelector('h2').textContent=rows[0].item_name+' · ประวัติผลตรวจ';
    detail.querySelector('.detail-body').innerHTML=`<p class="evidence-caption">HN ${esc(hn)} · ${esc(rows[0].patient_name)}<br>${dateLabel(dates().start)} – ${dateLabel(dates().end)} · ${rows.length} ผล (ทุกสถานะในช่วงวันที่เลือก)</p><div class="tablewrap"><table><thead><tr><th>วันที่สั่ง</th><th>ผลตรวจ</th><th>หน่วย</th><th>สถานะ</th><th>เลขใบสั่ง</th></tr></thead><tbody>${rows.map(r=>`<tr tabindex="0" role="button" data-live-lab="${esc(r.key)}" aria-label="ดูผลต้นฉบับใบสั่ง ${esc(r.lab_order_number)}"><td>${esc(dateLabel(r.order_date))} ${esc(r.order_time||'')}</td><td class="lab-result-value">${r.result?.trim()?esc(r.result):'—'}</td><td>${esc(r.unit)}</td><td><span class="pill lab-state-${esc(r.state)}">${states[r.state]}</span></td><td class="row-link">${esc(r.lab_order_number)}</td></tr>`).join('')}</tbody></table></div>`;
    if(!detail.open)detail.showModal();
  }
  function openResult(key) {
    const row=allRows().find(r=>r.key===key);if(!row)return;
    const field=(label,value)=>`<div class="detail-fact"><b>${esc(label)}</b><span>${esc(value)}</span></div>`;
    detail.querySelector('h2').textContent=row.item_name;
    detail.dataset.resultKey=key;
    delete detail.dataset.historyKey;
    detail.querySelector('.detail-body').innerHTML=`<div class="detail-facts">${field('ผู้ป่วย',row.hn+' · '+row.patient_name)}${field('เลขใบสั่ง / รหัส Lab',row.lab_order_number+' / '+row.lab_items_code)}${field('ผลต้นฉบับ',row.result?.trim()?row.result:'รอผล')}${field('หน่วย',row.unit)}${field('ช่วงอ้างอิงที่บันทึกกับผล',row.reference_range)}${field('สถานะ',states[row.state])}${field('วันที่สั่ง',dateLabel(row.order_date)+' '+(row.order_time||''))}${field('วันที่รับ',dateLabel(row.receive_date)+' '+(row.receive_time||''))}${field('วันที่รายงาน',dateLabel(row.report_date)+' '+(row.report_time||''))}${field('วันที่อนุมัติ',dateLabel(row.approve_date)+' '+(row.approve_time||''))}${field('สถานะต้นทาง',`head=${row.head_confirm??'—'} / item=${row.item_confirm??'—'} / status=${row.lab_result_status??'—'}`)}${field('รหัสสิ่งส่งตรวจ',row.item_specimen_code||row.head_specimen_code)}</div><p class="evidence-caption">แสดงผลและหน่วยตาม HOSxP ไม่แทนค่าว่างด้วย 0 และไม่ตีความเครื่องหมาย &lt; / &gt; เป็นค่าตัวเลขสำหรับคำนวณ<br>ซิงก์ล่าสุด ${esc(timeLabel(payload.last_success_at))} · ใช้วันที่สั่งเป็นฐานกรองช่วงเวลา</p>`;
    if(!detail.open)detail.showModal();
  }
  function summaryCard(title,value,emoji,tone,state){return `<div class="card" tabindex="0" role="button" data-live-state="${state}" data-icon-tone="${tone}"><div class="cardtop">${title}<span class="metricicon color-emoji-icon" aria-hidden="true">${emoji}</span></div><div class="value">${value}<small>รายการ</small></div><div class="muted">กดดูรายการที่เกี่ยวข้อง</div></div>`;}
  function statusBar() {
    bar.hidden=context().page==='deceased';
    if(bar.hidden)return;
    const valid=inSyncRange();
    let text=busy?'กำลังซิงก์ Lab จาก HOSxP…':requestError||payload?.message||(payload?.sync_state==='ok'?'ซิงก์ Lab จาก HOSxP อัตโนมัติทุก 60 วินาทีขณะเปิดระบบ':'กำลังเตรียมการซิงก์ Lab');
    bar.classList.toggle('sync-warning',Boolean(requestError||payload?.sync_state==='error'||payload?.sync_state==='busy'));
    bar.innerHTML=`<div><strong>🧪 ${esc(text)}</strong><p><span>${valid?`ทะเบียน ${payload.registry_count} คน · ${payload.result_count} รายการ · ล่าสุด ${esc(timeLabel(payload.last_success_at))}`:'ยังไม่มีผลซิงก์ของช่วงเวลาที่เลือก'}</span><span class="sync-range">Lab ${dateLabel(dates().start)} – ${dateLabel(dates().end)} · วันที่สั่งตรวจ</span></p></div><button class="btn" id="hd-sync-now" ${busy?'disabled':''}>↻ ซิงก์ตอนนี้</button>`;
    bar.querySelector('button').onclick=()=>sync(true);
    document.querySelector('.status').textContent=requestError||payload?.sync_state==='error'?'● Lab เชื่อมต่อไม่ได้ · ตรวจเวลาซิงก์ล่าสุด':valid?'● Lab จาก HOSxP · ซิงก์อัตโนมัติ':'● กำลังซิงก์ Lab จาก HOSxP';
    document.querySelector('.bottom').textContent='หน่วยไตเทียม • Lab ซิงก์ HOSxP อัตโนมัติ / ทะเบียนและบริการเป็นข้อมูลสำเนา';
  }
  function attachPatientLabs() {
    const dialog=document.querySelector('dialog.hd-detail[data-patient-hn]');
    if(!dialog?.open)return;
    dialog.querySelector('#patient-live-labs')?.remove();
    const hn=dialog.dataset.patientHn,rows=filteredRows(hn);
    const registry=payload?.registry||[];
    const known=registry.some(p=>p.hn===hn);
    const section=document.createElement('section');section.id='patient-live-labs';
    section.innerHTML=`<h3 class="detail-heading">🧪 รายการเจาะ Lab จาก HOSxP</h3><p class="evidence-caption">${inSyncRange()&&!known?'รายนี้อยู่นอกทะเบียน Excel 22 คนที่ตั้งค่าซิงก์อัตโนมัติ':`${rows.length} รายการ · ${dateLabel(dates().start)} – ${dateLabel(dates().end)} · ซิงก์ล่าสุด ${esc(timeLabel(payload?.last_success_at))}`}</p>${known||!inSyncRange()?table(rows,patientVisibleRows):''}${patientCount(rows)>patientVisibleRows?'<button class="btn" data-more-patient-labs>แสดงเพิ่มอีก 40 คน</button>':''}`;
    dialog.querySelector('.detail-body').append(section);
    section.querySelector('[data-more-patient-labs]')?.addEventListener('click',()=>{patientVisibleRows+=pageSize;attachPatientLabs();});
  }
  function paint() {
    statusBar();
    document.querySelector('#live-lab-panel')?.remove();
    const c=context();
    const liveExport=['overview','reports',...Object.keys(clinicalPages)].includes(c.page);
    exportButton.onclick=liveExport?exportLabs:originalExport;
    if(liveExport){exportButton.disabled=!inSyncRange()||!filteredRows().length;exportButton.style.opacity=exportButton.disabled?'.45':'1';exportButton.innerHTML='📥 ส่งออก Lab HOSxP';exportButton.title='ส่งออกผล Lab จาก HOSxP ตามช่วงวันที่และเงื่อนไขที่เลือก';}
    if(clinicalPages[c.page]||c.page==='reports') {
      const view=document.querySelector('#view');
      if(!view.querySelector('#excel-baseline')) {
        const baseline=document.createElement('details');baseline.id='excel-baseline';baseline.className='excel-baseline';
        const summary=document.createElement('summary');summary.textContent='ดูสรุป Excel เดิม (แยกจากผลซิงก์ HOSxP)';baseline.append(summary);
        while(view.firstChild)baseline.append(view.firstChild);
        view.append(baseline);
      }
    }
    if(['overview','reports',...Object.keys(clinicalPages)].includes(c.page)) {
      document.querySelector('.notice').textContent='ผล Lab จาก HOSxP ของผู้ป่วยทะเบียน Excel 22 คน · กรองด้วยวันที่สั่งตรวจ · สรุป Excel เดิมแสดงแยกจากผลซิงก์';
      const rows=filteredRows(),panel=document.createElement('section');panel.className='panel live-lab-panel';panel.id='live-lab-panel';
      const scopeRows=allRows().filter(r=>!clinicalPages[c.page]||showAllTests||codesForPage().includes(Number(r.lab_items_code)));
      const metric=value=>inSyncRange()?value:'—';
      panel.innerHTML=`<div class="ptitle"><div><h2>🧪 ผล Lab จาก HOSxP</h2><small>ข้อมูลจริงแยกจากสรุป Excel · ผู้ป่วยในทะเบียน 22 คน</small></div><span class="tag">ซิงก์อัตโนมัติ</span></div><div class="cards">${summaryCard('รายการตรวจทั้งหมด',metric(scopeRows.length),'🧪','blue','all')}${summaryCard('ผลยืนยันแล้ว',metric(scopeRows.filter(r=>r.state==='confirmed').length),'✅','cyan','confirmed')}${summaryCard('รอผล',metric(scopeRows.filter(r=>r.state==='pending').length),'⏳','amber','pending')}${summaryCard('รอยืนยันผล',metric(scopeRows.filter(r=>r.state==='unconfirmed').length),'📋','violet','unconfirmed')}</div><div class="registry-tools"><input type="search" id="live-lab-search" placeholder="ค้นหา HN ชื่อ หรือรายการตรวจ" aria-label="ค้นหาผล Lab" value="${esc(filter)}"><select id="live-lab-state" aria-label="สถานะผล Lab"><option value="all">ทุกสถานะ</option>${Object.entries(states).map(([key,label])=>`<option value="${key}">${label}</option>`).join('')}</select>${clinicalPages[c.page]?`<label class="lab-all-toggle"><input id="live-lab-all" type="checkbox" ${showAllTests?'checked':''}> แสดงทุกชนิด Lab</label>`:''}</div><p class="evidence-caption" id="live-lab-count">${inSyncRange()?countCaption(rows):'กำลังรอข้อมูลของช่วงวันที่นี้'} · กดช่องผลเพื่อดูประวัติและผลต้นฉบับ</p><div id="live-lab-rows">${table(rows,visibleRows)}</div><button class="btn" id="live-lab-more" ${patientCount(rows)<=visibleRows?'hidden':''}>แสดงเพิ่มอีก 40 คน</button><p class="evidence-caption">${clinicalPages[c.page]?.includes('TSAT')?'TSAT ยังไม่พบรหัสตรงตัว จึงไม่คำนวณหรือจับคู่ให้โดยอัตโนมัติ · ':''}รายการเจาะที่ยังไม่ออกผลจะแสดงรอผล ไม่ใช่ 0 · ตรวจการแก้ไขผลใหม่ทุกครั้งที่ซิงก์ช่วงวันที่นี้</p>`;
      document.querySelector('#view').prepend(panel);
      panel.querySelector('#live-lab-state').value=selectedState;
      panel.querySelector('#live-lab-state').onchange=event=>{selectedState=event.target.value;visibleRows=40;paint();};
      panel.querySelector('#live-lab-all')?.addEventListener('change',event=>{showAllTests=event.target.checked;visibleRows=40;paint();});
      panel.querySelector('#live-lab-search').oninput=event=>{filter=event.target.value;visibleRows=40;const filtered=filteredRows();panel.querySelector('#live-lab-rows').innerHTML=table(filtered,visibleRows);panel.querySelector('#live-lab-count').textContent=countCaption(filtered);panel.querySelector('#live-lab-more').hidden=patientCount(filtered)<=visibleRows;};
      panel.querySelector('#live-lab-more').onclick=()=>{visibleRows+=40;const filtered=filteredRows();panel.querySelector('#live-lab-rows').innerHTML=table(filtered,visibleRows);panel.querySelector('#live-lab-more').hidden=patientCount(filtered)<=visibleRows;};
    }
    attachPatientLabs();
    if(detail.open&&detail.dataset.historyKey)openHistory(detail.dataset.historyKey);
    if(detail.open&&detail.dataset.resultKey){if(allRows().some(r=>r.key===detail.dataset.resultKey))openResult(detail.dataset.resultKey);else detail.querySelector('.detail-body').innerHTML='<div class="empty-detail">ไม่พบผลรายการนี้ในรอบซิงก์ล่าสุดหรือช่วงวันที่ที่เลือก</div>';}
  }
  function exportLabs() {
    if(!inSyncRange())return;
    const cell=value=>{let s=String(value??'');if(/^[\s]*[=+@\-\t\r]/.test(s))s="'"+s;return '"'+s.replace(/"/g,'""')+'"';};
    const rows=exportMatrix(filteredRows());
    const url=URL.createObjectURL(new Blob(['\ufeff'+rows.map(r=>r.map(cell).join(',')).join('\r\n')],{type:'text/csv;charset=utf-8'}));
    const link=document.createElement('a');link.href=url;link.download=`HD_HOSxP_Lab_Latest_Per_Patient_${payload.start}_${payload.end}.csv`;link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
  }
  function exportMatrix(rows) {
    const columns=labColumns(rows);
    const header=['HN','AN (admitted)','Name','Admission status',...columns.flatMap(c=>[c.name+' ['+c.code+'] latest filtered result',c.name+' unit',c.name+' order date',c.name+' result state']),'Last sync'];
    const data=groupedPatients(rows).map(p=>{const admission=window.hdAdmissionDisplay?.(p.hn)||{an:'—',label:'รอตรวจสอบแอดมิต'};return [p.hn,admission.an,p.name,admission.label,...columns.flatMap(c=>{const r=p.labs.get(c.code)?.[0];return r?[r.result,r.unit,r.order_date,states[r.state]]:['','','',''];}),payload.last_success_at];});
    return [header,...data];
  }
  async function sync(force=false) {
    if(context().page==='deceased'){syncDeaths(force);clearTimeout(timer);timer=setTimeout(()=>sync(),60000);return;}
    const range=dates(),key=range.start+'|'+range.end;
    if(range.start>range.end){controller?.abort();++requestId;busy=false;requestError='ช่วงนี้ยังไม่มีวันที่สั่งตรวจที่เกิดขึ้นแล้ว';payload=null;paint();return;}
    if(busy&&key===currentKey)return;
    if(controller)controller.abort();
    controller=new AbortController();const ownController=controller,id=++requestId;currentKey=key;busy=true;requestError='';paint();
    const timeout=setTimeout(()=>ownController.abort(),25000);
    try {
      const response=await fetch('/api/labs?'+new URLSearchParams({...range,force:force?'1':'0'}),{credentials:'same-origin',cache:'no-store',signal:ownController.signal});
      if(!response.ok)throw new Error('request failed');
      const next=await response.json();
      if(id!==requestId)return;
      payload=next;
      if(payload.sync_state!=='ok')requestError=payload.message||'ยังซิงก์ไม่สำเร็จ';
    } catch(error){if(id===requestId)requestError='ซิงก์ HOSxP ไม่สำเร็จ · แสดงข้อมูลจากครั้งก่อนถ้ามี';}
    finally {clearTimeout(timeout);if(id===requestId){busy=false;paint();clearTimeout(timer);timer=setTimeout(()=>{if(!document.hidden)sync();else timer=setTimeout(()=>sync(),60000);},60000);}}
  }
  async function syncDeaths(force=false) {
    if(deathBusy||(!force&&Date.now()-deathUpdatedAt<60000))return;
    deathBusy=true;
    try {
      const response=await fetch('/api/deceased?force='+(force?'1':'0'),{credentials:'same-origin',cache:'no-store',signal:AbortSignal.timeout(20000)});
      if(!response.ok)throw new Error('request failed');
      const data=await response.json();deathUpdatedAt=Date.now();window.hdSetDeathSnapshot?.(data);
    } catch(error) {
      deathUpdatedAt=Date.now();
      const old=window.hdDeathSnapshot||{patients:[],checked_at:null};
      window.hdSetDeathSnapshot?.({...old,sync_state:'error',message:'ตรวจทะเบียนผู้เสียชีวิตจาก HOSxP ไม่สำเร็จ แสดงข้อมูลครั้งก่อนถ้ามี'});
    } finally {deathBusy=false;}
  }
  function liveClick(event) {
    const node=event.target.closest('[data-live-lab],[data-live-state],[data-live-history]');if(!node)return;
    if(event.type==='keydown'&&!['Enter',' '].includes(event.key))return;
    event.preventDefault();event.stopImmediatePropagation();
    if(node.dataset.liveHistory)openHistory(node.dataset.liveHistory);
    else if(node.dataset.liveLab)openResult(node.dataset.liveLab);
    else {selectedState=node.dataset.liveState;visibleRows=40;paint();document.querySelector('#live-lab-rows')?.scrollIntoView({behavior:'smooth',block:'start'});}
  }
  document.addEventListener('click',liveClick,true);document.addEventListener('keydown',liveClick,true);
  document.addEventListener('hd:patient-open',()=>{patientVisibleRows=40;attachPatientLabs();});
  document.addEventListener('hd:view-rendered',()=>{const currentPage=context().page;if(currentPage!==previousViewPage&&clinicalPages[currentPage]){filter='';selectedState='all';showAllTests=false;}previousViewPage=currentPage;visibleRows=40;paint();if(currentPage==='deceased'){syncDeaths();return;}const d=dates();if(d.start+'|'+d.end!==currentKey)sync();});
  document.addEventListener('hd:refresh-deaths',()=>syncDeaths(true));
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)sync();});
  sync();
})();



