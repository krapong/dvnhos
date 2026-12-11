const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync('public/live-lab-sync.js','utf8');
const escape=value=>String(value??'—').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const ctx=vm.createContext({esc:escape,inSyncRange:()=>true,dateLabel:s=>s,states:{confirmed:'ยืนยันแล้ว',pending:'รอผล'},window:{hdAdmissionDisplay:()=>({an:'0000099',label:'แอดมิต',tone:'admitted'})},payload:{last_success_at:'2026-12-10'}});
vm.runInContext(source.slice(source.indexOf('  function groupedPatients('),source.indexOf('  function openHistory(')),ctx);
vm.runInContext(source.slice(source.indexOf('  function exportMatrix('),source.indexOf('  async function sync(')),ctx);
const sample=(hn,code,date,value,number)=>({hn,patient_name:'Test <img>',lab_items_code:code,item_name:code===53?'Hct':'Hb',order_date:date,order_time:'08:00:00',lab_order_number:number,key:number+':'+code,result:value,unit:'%',state:value===null?'pending':'confirmed'});
const rows=[sample('000001',53,'2026-12-01','31',1),sample('000001',53,'2026-12-02',null,2),sample('000001',52,'2026-12-02','0',2),sample('000002',53,'2026-12-02','34',3)];
const groups=ctx.groupedPatients(rows);
assert.equal(groups.length,2);
assert.equal(groups[0].labs.get('53').length,2);
assert.equal(groups[0].labs.get('53')[0].result,null); // latest pending must not fall back to an older confirmed value
assert.equal(rows[0].result,'31'); // input order/results preserved
const html=ctx.table(rows,40);
assert.equal((html.match(/data-lab-patient=/g)||[]).length,2);
assert.equal((html.match(/data-live-history=/g)||[]).length,3);
assert(html.includes('<strong>0</strong>'));
assert(html.includes('0000099'));
assert(!html.includes('<img>'));
assert(html.includes('Test &lt;img&gt;'));
assert(html.indexOf('Hct<br>')<html.indexOf('Hb<br>'));
assert.equal((ctx.table(rows,1).match(/data-lab-patient=/g)||[]).length,1);
const csv=ctx.exportMatrix(rows);
assert.equal(csv.length,3); // header plus exactly one row per HN
assert.equal(csv[1][0],'000001');
assert.equal(csv[1][1],'0000099');
assert.equal(csv[1][4],null);
assert.equal(csv[1][8],'0');
console.log('Passed: one row per HN, ordered Lab columns, full history retained, latest pending, zero result, admission, escaping and matching CSV rows.');
