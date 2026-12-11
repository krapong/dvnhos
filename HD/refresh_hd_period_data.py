"""Extract daily counts and admission intervals for local date filtering."""
import datetime
import json
import os
import tempfile
from compare_hd_registry import OUT, query

audit=json.loads((OUT/'HD_identification_sources_2026-12-10.json').read_text(encoding='utf-8'))
hns=sorted({p['hn'] for p in audit['sources']['patient_names']})
assert all(h.isdigit() for h in hns)
values=','.join("'"+h+"'" for h in hns)
fd,config=tempfile.mkstemp(prefix='hd-period-',suffix='.cnf')
try:
    with os.fdopen(fd,'w',encoding='utf-8') as f:
        f.write('[client]\nhost=10.0.11.2\nport=3306\ndatabase=maechaem\nuser=user\npassword='+os.environ['HD_DB_PASSWORD']+'\nconnect-timeout=10\ndefault-character-set=utf8mb4\n')
    def daily(inner):
        return query("SELECT HEX(CONVERT(JSON_OBJECT('hn',hn,'source',source,'code',code,'date',dt,'records',COUNT(*)) USING utf8mb4)) FROM ("+inner+") events GROUP BY hn,source,code,dt",config)
    rows=daily("SELECT hn,'charge' source,icode code,vstdate dt FROM opitemrece WHERE hn IN ("+values+") AND icode IN ('3000619','3000620','3000621','3004914','3004915','3006030','3006031','3000615','3000616','3000617','3002262','3004909','3004910','3004911') AND qty>0")
    rows+=daily("SELECT v.hn,'opd' source,d.icd9 code,v.vstdate dt FROM doctor_operation d JOIN ovst v ON v.vn=d.vn WHERE v.hn IN ("+values+") AND d.icd9 IN ('3995','39.95','5498','54.98')")
    rows+=daily("SELECT i.hn,'ipd' source,d.icd9 code,d.opdate dt FROM iptoprt d JOIN ipt i ON i.an=d.an WHERE i.hn IN ("+values+") AND d.icd9 IN ('3995','39.95','5498','54.98')")
    rows+=daily("SELECT m.hn,'service' source,'' code,s.service_date dt FROM clinic_hd_service s JOIN clinic_ckd_member k ON k.clinic_ckd_member_id=s.clinic_ckd_member_id JOIN clinicmember m ON m.clinicmember_id=k.clinicmember_id WHERE m.hn IN ("+values+")")
    rows+=daily("SELECT COALESCE(v.hn,i.hn,v2.hn,i2.hn) hn,'assessment' source,'' code,a.asm_date dt FROM asm_hd a LEFT JOIN ovst v ON v.vn=a.vn LEFT JOIN ipt i ON i.an=a.an LEFT JOIN ovst v2 ON v2.vn=a.vnan LEFT JOIN ipt i2 ON i2.an=a.vnan WHERE COALESCE(v.hn,i.hn,v2.hn,i2.hn) IN ("+values+")")
    admissions=query("SELECT HEX(CONVERT(JSON_OBJECT('hn',hn,'an',an,'admitted_date',regdate,'discharge_date',dchdate) USING utf8mb4)) FROM ipt WHERE hn IN ("+values+") AND regdate<=CURRENT_DATE() ORDER BY hn,regdate DESC,an DESC",config)
finally:
    os.unlink(config)
snapshot={'checked_at':datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=7))).isoformat(),
          'daily_counts':rows,'admission_history':admissions,'checked_hns':hns}
(OUT/'HD_period_snapshot.json').write_text(json.dumps(snapshot,ensure_ascii=False,separators=(',',':')),encoding='utf-8')
print(json.dumps({'daily_groups':len(rows),'records':sum(r['records'] for r in rows),'admission_intervals':len(admissions)}))
