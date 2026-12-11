import json,os,tempfile
from compare_hd_registry import OUT,query
audit=json.loads((OUT/'HD_identification_sources_2026-12-10.json').read_text(encoding='utf-8'))
hns=[p['patient']['hn'] for p in audit['patients'] if p['has_hd_procedure_or_charge_or_service']]
assert all(h.isdigit() for h in hns)
values=','.join("'"+h+"'" for h in hns)
fd,config=tempfile.mkstemp(prefix='hd-deaths-',suffix='.cnf')
try:
    with os.fdopen(fd,'w') as f:
        f.write('[client]\nhost=10.0.11.2\nport=3306\ndatabase=maechaem\nuser=user\npassword='+os.environ['HD_DB_PASSWORD']+'\nconnect-timeout=10\ndefault-character-set=utf8mb4\n')
    flags=query("SELECT HEX(CONVERT(JSON_OBJECT('death_flag',death,'patients',COUNT(*),'with_death_date',SUM(deathday IS NOT NULL AND deathday>'1900-01-01')) USING utf8mb4)) FROM patient WHERE hn IN ("+values+") GROUP BY death",config)
    columns=query("SELECT HEX(CONVERT(JSON_OBJECT('table',TABLE_NAME,'column',COLUMN_NAME) USING utf8mb4)) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('dchstts','dchtype','death','patient_death')",config)
    types=query("SELECT HEX(CONVERT(JSON_OBJECT('type',dchtype,'name',name) USING utf8mb4)) FROM dchtype",config)
    statuses=query("SELECT HEX(CONVERT(JSON_OBJECT('status',dchstts,'name',name) USING utf8mb4)) FROM dchstts",config)
finally:os.unlink(config)
print(json.dumps({'cohort':len(hns),'flags':flags,'schema':columns,'discharge_types':types,'discharge_statuses':statuses},ensure_ascii=True))
