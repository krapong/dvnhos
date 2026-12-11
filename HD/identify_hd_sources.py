"""Audit possible dialysis evidence across HOSxP; no database writes."""
import collections
import datetime
import html
import json
import os
from pathlib import Path
import tempfile
from compare_hd_registry import query, OUT, hn_key

def main():
    fd, config = tempfile.mkstemp(prefix='hd-identify-', suffix='.cnf')
    with os.fdopen(fd, 'w', encoding='utf-8') as f:
        f.write('[client]\nhost=10.0.11.2\nport=3306\ndatabase=maechaem\nuser=user\npassword='+os.environ['HD_DB_PASSWORD']+'\nconnect-timeout=10\ndefault-character-set=utf8mb4\n')
    results = {}
    def read(label, inner):
        # Inner queries project a JSON object as `j`; only hex UTF-8 crosses the CLI.
        results[label] = query('SELECT HEX(CONVERT(j USING utf8mb4)) FROM ('+inner+') audit_rows', config)
        print(json.dumps({'completed': label, 'rows':len(results[label])}), flush=True)
    try:
        read('charge_catalog', """SELECT JSON_OBJECT('icode',icode,'name',name,'status',istatus,'icd9',icd9cm,'adp',nhso_adp_code) j
          FROM nondrugitems WHERE icode IN ('3000619','3000620','3000621','3004914','3004915','3006030','3006031','3000615','3000616','3000617','3002262','3004909','3004910','3004911')""")
        read('diagnosis_catalog', """SELECT JSON_OBJECT('code',code,'name',name,'thai_name',tname) j FROM icd101
          WHERE code IN ('Z490','Z491','Z492','Z49','Z992','N185','N186','N18','Z49.0','Z49.1','Z49.2','Z99.2')""")
        read('charge_evidence', """SELECT JSON_OBJECT('hn',hn,'icode',icode,'records',COUNT(*),'visits',COUNT(DISTINCT vn),'days',COUNT(DISTINCT vstdate),'first_date',MIN(vstdate),'last_date',MAX(vstdate),'last_90_days',SUM(vstdate>=CURRENT_DATE()-INTERVAL 90 DAY)) j
          FROM opitemrece WHERE icode IN ('3000619','3000620','3000621','3004914','3004915','3006030','3006031','3000615','3000616','3000617','3002262','3004909','3004910','3004911') AND qty>0 GROUP BY hn,icode""")
        read('opd_diagnosis', """SELECT JSON_OBJECT('hn',hn,'code',icd10,'records',COUNT(*),'first_date',MIN(vstdate),'last_date',MAX(vstdate)) j FROM ovstdiag
          WHERE icd10 IN ('Z490','Z491','Z492','Z992','Z49.0','Z49.1','Z49.2','Z99.2') GROUP BY hn,icd10""")
        read('ipd_diagnosis', """SELECT JSON_OBJECT('hn',COALESCE(NULLIF(d.hn,''),i.hn),'code',d.icd10,'records',COUNT(*),'first_date',MIN(i.regdate),'last_date',MAX(i.regdate)) j
          FROM iptdiag d LEFT JOIN ipt i ON i.an=d.an WHERE d.icd10 IN ('Z490','Z491','Z492','Z992','Z49.0','Z49.1','Z49.2','Z99.2') GROUP BY COALESCE(NULLIF(d.hn,''),i.hn),d.icd10""")
        read('opd_procedure', """SELECT JSON_OBJECT('hn',v.hn,'code',d.icd9,'records',COUNT(*),'first_date',MIN(v.vstdate),'last_date',MAX(v.vstdate)) j
          FROM doctor_operation d JOIN ovst v ON v.vn=d.vn WHERE d.icd9 IN ('3995','39.95','5498','54.98') GROUP BY v.hn,d.icd9""")
        read('ipd_procedure', """SELECT JSON_OBJECT('hn',i.hn,'code',d.icd9,'records',COUNT(*),'first_date',MIN(d.opdate),'last_date',MAX(d.opdate)) j
          FROM iptoprt d JOIN ipt i ON i.an=d.an WHERE d.icd9 IN ('3995','39.95','5498','54.98') GROUP BY i.hn,d.icd9""")
        read('clinic_registry', """SELECT JSON_OBJECT('hn',m.hn,'clinic',m.clinic,'clinic_name',c.name,'current_status',m.current_status,'status_id',m.clinic_member_status_id,'discharge',m.discharge,'registered',m.regdate,'discharged',m.dchdate) j
          FROM clinicmember m LEFT JOIN clinic c ON c.clinic=m.clinic WHERE m.clinic IN ('058','059')""")
        read('hd_services', """SELECT JSON_OBJECT('hn',m.hn,'records',COUNT(*),'first_date',MIN(s.service_date),'last_date',MAX(s.service_date)) j FROM clinic_hd_service s
          LEFT JOIN clinic_ckd_member k ON k.clinic_ckd_member_id=s.clinic_ckd_member_id LEFT JOIN clinicmember m ON m.clinicmember_id=k.clinicmember_id GROUP BY m.hn""")
        read('other_modules', """SELECT JSON_OBJECT('module','clinic_hd_asm','rows',COUNT(*),'hd_start_dates',SUM(clinic_hd_asm_hd_start IS NOT NULL),'capd_start_dates',SUM(clinic_hd_asm_capd_start IS NOT NULL)) j FROM clinic_hd_asm
          UNION ALL SELECT JSON_OBJECT('module','asm_hd','rows',COUNT(*)) FROM asm_hd
          UNION ALL SELECT JSON_OBJECT('module','clinic_hd_access','rows',COUNT(*),'patients',COUNT(DISTINCT hn)) FROM clinic_hd_access
          UNION ALL SELECT JSON_OBJECT('module','clinic_hd_appt_records','rows',COUNT(*),'patients',COUNT(DISTINCT hn)) FROM clinic_hd_appt_records
          UNION ALL SELECT JSON_OBJECT('module','clinic_hd_dmis_claim','rows',COUNT(*),'patients',COUNT(DISTINCT hn)) FROM clinic_hd_dmis_claim
          UNION ALL SELECT JSON_OBJECT('module','clinic_hd_dialyzer','rows',COUNT(*),'patients',COUNT(DISTINCT hn)) FROM clinic_hd_dialyzer
          UNION ALL SELECT JSON_OBJECT('module','kidney_items','rows',COUNT(*)) FROM kidney_items""")
    finally:
        os.unlink(config)
    report = {'checked_at':datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=7))).isoformat(),'sources':results}
    (OUT/'HD_identification_sources_2026-12-10.json').write_text(json.dumps(report,ensure_ascii=False,indent=2),encoding='utf-8')
    summarize(report)

def summarize(report):
    results=report['sources']
    excel=json.loads((OUT/'HD_registry_comparison_2026-12-10.json').read_text(encoding='utf-8'))
    excel_keys={p['hn_key'] for p in excel['patients']}
    summary={}
    for source, rows in results.items():
        if source.endswith('catalog') or source=='other_modules':
            continue
        keys={hn_key(r.get('hn')) for r in rows}-{None}
        dates=[str(r['last_date']) for r in rows if r.get('last_date')]
        summary[source]={'patients':len(keys),'excel_patients':len(keys&excel_keys),'records':sum(r.get('records',1) for r in rows),'latest':max(dates) if dates else None}
    print(json.dumps({'summary':summary,'modules':results['other_modules'],'charge_catalog':results['charge_catalog'],'diagnosis_catalog':results['diagnosis_catalog']},ensure_ascii=True))

if __name__=='__main__':
    main()
