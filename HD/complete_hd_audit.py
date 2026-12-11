import collections
import datetime
import html
import json
import os
import tempfile
from compare_hd_registry import OUT, query, hn_key

path=OUT/'HD_identification_sources_2026-12-10.json'
report=json.loads(path.read_text(encoding='utf-8'))
sources=report['sources']
fd,config=tempfile.mkstemp(prefix='hd-final-',suffix='.cnf')
try:
    with os.fdopen(fd,'w',encoding='utf-8') as f:
        f.write('[client]\nhost=10.0.11.2\nport=3306\ndatabase=maechaem\nuser=user\npassword='+os.environ['HD_DB_PASSWORD']+'\nconnect-timeout=10\ndefault-character-set=utf8mb4\n')
    sources['hd_assessments']=query("""SELECT HEX(CONVERT(JSON_OBJECT('hn',COALESCE(v.hn,i.hn,v2.hn,i2.hn),'records',COUNT(*),'first_date',MIN(a.asm_date),'last_date',MAX(a.asm_date)) USING utf8mb4))
        FROM asm_hd a LEFT JOIN ovst v ON v.vn=a.vn LEFT JOIN ipt i ON i.an=a.an
        LEFT JOIN ovst v2 ON v2.vn=a.vnan LEFT JOIN ipt i2 ON i2.an=a.vnan
        GROUP BY COALESCE(v.hn,i.hn,v2.hn,i2.hn)""",config)
    sources['kidney_item_catalog']=query("""SELECT HEX(CONVERT(JSON_OBJECT('icode',k.icode,'name',n.name,'status',n.istatus) USING utf8mb4)) FROM kidney_items k LEFT JOIN nondrugitems n ON n.icode=k.icode""",config)
    keys={hn_key(row.get('hn')) for rows in sources.values() for row in rows if isinstance(row,dict)}-{None}
    assert all(k.isdigit() for k in keys)
    in_list=','.join("'"+k.zfill(7)+"'" for k in sorted(keys))
    # Use all original HNs as well, preserving the database's actual padding.
    actual={str(row['hn']) for rows in sources.values() for row in rows if row.get('hn')}
    assert all(h.isdigit() for h in actual)
    in_list=','.join("'"+h+"'" for h in sorted(actual))
    sources['patient_names']=query("SELECT HEX(CONVERT(JSON_OBJECT('hn',hn,'name',CONCAT_WS('',pname,fname,CONCAT(' ',lname)),'death_flag',death) USING utf8mb4)) FROM patient WHERE hn IN ("+in_list+")",config)
finally:
    os.unlink(config)

HD_CODES={'3000619','3000620','3000621','3004914','3004915','3006030','3006031'}
CURRENT_CHRONIC_CODES={'3004915','3006030','3006031'}
PD_CODES={'3000615','3000616','3000617','3002262','3004909','3004910','3004911'}
groups={
    'hd_charge':[r for r in sources['charge_evidence'] if r['icode'] in HD_CODES],
    'chronic_hd_charge':[r for r in sources['charge_evidence'] if r['icode'] in CURRENT_CHRONIC_CODES],
    'pd_charge':[r for r in sources['charge_evidence'] if r['icode'] in PD_CODES],
    'opd_hd_procedure':[r for r in sources['opd_procedure'] if r['code'].replace('.','')=='3995'],
    'ipd_hd_procedure':[r for r in sources['ipd_procedure'] if r['code'].replace('.','')=='3995'],
    'opd_pd_procedure':[r for r in sources['opd_procedure'] if r['code'].replace('.','')=='5498'],
    'ipd_pd_procedure':[r for r in sources['ipd_procedure'] if r['code'].replace('.','')=='5498'],
    'hd_services':sources['hd_services'], 'hd_assessments':sources['hd_assessments'],
    'hd_registry':[r for r in sources['clinic_registry'] if r['clinic']=='058'],
    'pd_registry':[r for r in sources['clinic_registry'] if r['clinic']=='059'],
}
excel=json.loads((OUT/'HD_registry_comparison_2026-12-10.json').read_text(encoding='utf-8'))
excel_keys={p['hn_key'] for p in excel['patients']}
keysets={k:{hn_key(r.get('hn')) for r in rows}-{None} for k,rows in groups.items()}
summary={}
for label,rows in groups.items():
    dates=[r['last_date'] for r in rows if r.get('last_date')]
    summary[label]={'patients':len(keysets[label]),'excel_patients':len(keysets[label]&excel_keys),
                    'records':sum(r.get('records',1) for r in rows),'last_date':max(dates) if dates else None,
                    'unlinked_records':sum(r.get('records',1) for r in rows if hn_key(r.get('hn')) is None)}
hd_keys=set.union(*(keysets[k] for k in ['hd_charge','opd_hd_procedure','ipd_hd_procedure','hd_services']))
support_keys=keysets['hd_assessments']-hd_keys
today=datetime.date(2026,12,10)
cutoff=(today-datetime.timedelta(days=90)).isoformat()
recent={hn_key(r['hn']) for label in ['hd_charge','opd_hd_procedure','ipd_hd_procedure','hd_services'] for r in groups[label] if r.get('last_date') and r['last_date']>=cutoff}-{None}
names={hn_key(r['hn']):r for r in sources['patient_names']}
patient_detail=[]
for key in sorted(hd_keys|support_keys,key=int):
    evidence={label:[r for r in rows if hn_key(r.get('hn'))==key] for label,rows in groups.items() if key in keysets[label]}
    dates=[r['last_date'] for rows in evidence.values() for r in rows if r.get('last_date')]
    patient_detail.append({'hn_key':key,'patient':names.get(key),'in_excel':key in excel_keys,
                           'has_hd_procedure_or_charge_or_service':key in hd_keys,
                           'has_recent_hd_evidence_90_days':key in recent,'latest_evidence':max(dates) if dates else None,'evidence':evidence})
report['group_summary']=summary
report['patients']=patient_detail
report['overall']={'historical_hd_evidence_patients':len(hd_keys),'excel_with_hd_evidence':len(hd_keys&excel_keys),
                   'historical_hd_outside_excel':len(hd_keys-excel_keys),'recent_hd_evidence_90_days':len(recent),
                   'recent_hd_excel_90_days':len(recent&excel_keys),'assessment_only_patients':len(support_keys),
                   'cutoff_90_days':cutoff,'confirmed_active_cohort':None}
path.write_text(json.dumps(report,ensure_ascii=False,indent=2),encoding='utf-8')
e=lambda x:html.escape(str(x if x is not None else '—'))
labels={'hd_charge':'รายการค่าบริการ HD (รวมรหัสเก่า)','chronic_hd_charge':'ค่าบริการ Chronic HD รหัสปัจจุบัน','pd_charge':'ค่าบริการล้างไตทางช่องท้อง',
'opd_hd_procedure':'หัตถการ HD ผู้ป่วยนอก 3995','ipd_hd_procedure':'หัตถการ HD ผู้ป่วยใน 3995','opd_pd_procedure':'หัตถการ PD ผู้ป่วยนอก 5498','ipd_pd_procedure':'หัตถการ PD ผู้ป่วยใน 5498',
'hd_services':'โมดูล clinic_hd_service','hd_assessments':'แบบประเมิน asm_hd','hd_registry':'ทะเบียนคลินิก HD 058','pd_registry':'ทะเบียนคลินิก PD 059'}
head='<meta charset="utf-8"><title>หลักฐานระบุผู้ป่วยฟอกไต</title><style>body{font:14px Tahoma,sans-serif;margin:28px;color:#193449;background:#f2f6f8}table{border-collapse:collapse;background:white;width:100%}td,th{padding:10px;border:1px solid #dce4e8;text-align:left}th{background:#e2f1ee}p{line-height:1.8}.scroll{overflow:auto}</style>'
summary_rows=''.join('<tr><td>'+e(labels[k])+'</td><td>'+str(v['patients'])+'</td><td>'+str(v['excel_patients'])+'</td><td>'+str(v['records'])+'</td><td>'+e(v['last_date'])+'</td></tr>' for k,v in summary.items())
intro='<h1>จุดระบุผู้ป่วยฟอกไตในฐาน maechaem</h1><p>ตรวจวันที่ 10 ธ.ค. 2569 · ค้นประวัติทุกช่วงเวลาที่บันทึกในแหล่งที่ตรวจ<br>พบหลักฐาน HD จากค่าบริการ/หัตถการ/โมดูลบริการ '+str(len(hd_keys))+' คน รวม Excel ครบ '+str(len(hd_keys&excel_keys))+' คน<br>มีหลักฐานใน 90 วันล่าสุด '+str(len(recent))+' คน (ตั้งแต่ '+cutoff+') เป็นเกณฑ์ค้นเบื้องต้น ไม่ใช่สถานะ Active ที่ยืนยันแล้ว<br>จำนวนรายการจากแต่ละแหล่งอาจซ้ำเหตุการณ์เดียวกัน ห้ามรวมเป็นจำนวนครั้งฟอกไต</p>'
table='<table><thead><tr><th>แหล่งข้อมูล</th><th>คนทั้งหมด</th><th>ตรง Excel</th><th>รายการ/แถว</th><th>วันที่ล่าสุด</th></tr></thead><tbody>'+summary_rows+'</tbody></table>'
patient_rows=''
for r in patient_detail:
    p=r['patient'] or {}
    source_text=' / '.join(labels[k] for k in r['evidence'])
    patient_rows+='<tr><td>'+e(p.get('hn',r['hn_key']))+'</td><td>'+e(p.get('name'))+'</td><td>'+('อยู่ใน Excel' if r['in_excel'] else 'นอก Excel')+'</td><td>'+e(source_text)+'</td><td>'+e(r['latest_evidence'])+'</td><td>'+('พบ' if r['has_recent_hd_evidence_90_days'] else 'ไม่พบ')+'</td></tr>'
detail='<h2>รายชื่อพร้อมหลักฐานแยกรายบุคคล</h2><div class="scroll"><table><thead><tr><th>HN</th><th>ชื่อ</th><th>เทียบ Excel</th><th>หลักฐาน</th><th>วันที่หลักฐานล่าสุด</th><th>หลักฐาน HD ใน 90 วัน</th></tr></thead><tbody>'+patient_rows+'</tbody></table></div>'
catalog='<h2>รหัสค่าบริการที่ตรวจ</h2><table><tr><th>icode</th><th>ชื่อในฐาน</th><th>สถานะรหัสปัจจุบัน</th></tr>'+''.join('<tr><td>'+e(r['icode'])+'</td><td>'+e(r['name'])+'</td><td>'+e(r['status'])+'</td></tr>' for r in sources['charge_catalog'])+'</table>'
notes='<p>ทะเบียน CKD, ระยะ G5, การเตรียมเส้นฟอกไต, ยา EPO และรหัสวินิจฉัยเพียงอย่างเดียว ไม่ใช้ยืนยันว่าฟอก HD แล้ว<br>asm_hd ใช้ VN/AN เชื่อม ovst/ipt; ไม่ตีความ asm_text หรือ asm_chk จนยืนยันแบบฟอร์ม<br>แยก PD ออกจาก HD · ค่าบริการอาจเป็นการบันทึกเรียกเก็บ จึงต้องตรวจสอบร่วมกับหัตถการและหน่วย HD ก่อนใช้รายงานทางคลินิก</p>'
(OUT/'HD_identification_sources_2026-12-10.html').write_text('<!doctype html><html lang="th">'+head+intro+table+detail+catalog+notes+'</html>',encoding='utf-8')
bycode=[]
for code in sorted({r['icode'] for r in sources['charge_evidence']}):
    rows=[r for r in sources['charge_evidence'] if r['icode']==code]
    ks={hn_key(r['hn']) for r in rows}-{None}
    bycode.append({'icode':code,'patients':len(ks),'excel':len(ks&excel_keys),'records':sum(r['records'] for r in rows)})
print(json.dumps({'summary':summary,'overall':report['overall'],'charges_by_code':bycode},ensure_ascii=True))
