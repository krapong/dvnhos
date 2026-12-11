"""Read admission status for the audited patient names without modifying HOSxP."""
import datetime
import json
import os
import tempfile
from compare_hd_registry import OUT, query

audit=json.loads((OUT/'HD_identification_sources_2026-12-10.json').read_text(encoding='utf-8'))
hns=sorted({p['hn'] for p in audit['sources']['patient_names']})
assert hns and all(h.isdigit() for h in hns)
values=','.join("'"+h+"'" for h in hns)
fd,config=tempfile.mkstemp(prefix='hd-admissions-',suffix='.cnf')
try:
    with os.fdopen(fd,'w',encoding='utf-8') as f:
        f.write('[client]\nhost=10.0.11.2\nport=3306\ndatabase=maechaem\nuser=user\npassword='+os.environ['HD_DB_PASSWORD']+'\nconnect-timeout=10\ndefault-character-set=utf8mb4\n')
    rows=query("""SELECT HEX(CONVERT(JSON_OBJECT('hn',hn,'an',an,'admitted_date',regdate,
      'discharge_date',dchdate,'discharge_type',dchtype,'discharge_status',dchstts,
      'confirm_discharge',confirm_discharge) USING utf8mb4)) FROM ipt
      WHERE hn IN ("""+values+""" ) AND regdate<=CURRENT_DATE()
      AND (dchdate IS NULL OR dchdate='0000-00-00') ORDER BY hn,regdate DESC,an DESC""",config)
finally:
    os.unlink(config)
snapshot={'checked_at':datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=7))).isoformat(),
          'definition':'ipt records admitted by database CURRENT_DATE with NULL/zero dchdate; open admission records, not a verified bed census',
          'checked_hns':hns,'open_admissions':rows}
(OUT/'HD_admissions_snapshot.json').write_text(json.dumps(snapshot,ensure_ascii=False,indent=2),encoding='utf-8')
excel_keys={p['hn_key'] for p in audit['patients'] if p['in_excel']}
print(json.dumps({'checked_patients':len(hns),'open_admissions':len(rows),
  'patients_with_open_admission':len({r['hn'] for r in rows}),
  'excel_patients_with_open_admission':len({r['hn'].lstrip('0') for r in rows}&excel_keys),
  'open_admissions_before_last_90_days':sum(r['admitted_date']<(datetime.date.today()-datetime.timedelta(days=90)).isoformat() for r in rows)}))
