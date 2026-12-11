import json,os,tempfile
from compare_hd_registry import OUT,query
data=json.loads((OUT/'HD_registry_comparison_2026-12-10.json').read_text(encoding='utf-8'))
hns=[r['database_matches'][0]['hn'] for r in data['patients']]
assert len(hns)==22 and all(h.isdigit() for h in hns)
values=','.join("'"+h+"'" for h in hns)
fd,config=tempfile.mkstemp(prefix='hd-labs-',suffix='.cnf')
try:
    with os.fdopen(fd,'w') as f:
        f.write('[client]\nhost=10.0.11.2\nport=3306\ndatabase=maechaem\nuser=user\npassword='+os.environ['HD_DB_PASSWORD']+'\nconnect-timeout=10\ndefault-character-set=utf8mb4\n')
    summary=query("SELECT HEX(CONVERT(JSON_OBJECT('orders',COUNT(*),'first_order',MIN(order_date),'last_order',MAX(order_date),'orders_since_2024',SUM(order_date>='2024-10-01'),'current_fy_orders',SUM(order_date>='2026-10-01')) USING utf8mb4)) FROM lab_head WHERE hn IN ("+values+")",config)
    items=query("""SELECT HEX(CONVERT(JSON_OBJECT('code',i.lab_items_code,'name',i.lab_items_name,'unit',i.lab_items_unit,'specimen_code',i.specimen_code,'active',i.active_status) USING utf8mb4)) FROM lab_items i WHERE lab_items_name REGEXP '(^|[^a-z])(Hct|Hb|TSAT|Ferritin|Calcium|Phosphorus|iPTH|Albumin|Hematocrit|Hemoglobin|PTH)([^a-z]|$)' ORDER BY i.lab_items_code""",config)
    flags=query("SELECT HEX(CONVERT(JSON_OBJECT('head_confirm',h.confirm_report,'item_confirm',o.confirm,'result_status',o.lab_result_status,'rows',COUNT(*),'nonempty',SUM(COALESCE(TRIM(o.lab_order_result),'')<>'')) USING utf8mb4)) FROM lab_head h JOIN lab_order o ON o.lab_order_number=h.lab_order_number WHERE h.hn IN ("+values+") AND h.order_date>='2026-10-01' GROUP BY h.confirm_report,o.confirm,o.lab_result_status",config)
finally: os.unlink(config)
(OUT/'HD_lab_discovery.json').write_text(json.dumps({'summary':summary,'items':items,'flags':flags},ensure_ascii=False,indent=2),encoding='utf-8')
print(json.dumps({'summary':summary,'items':items,'flags':flags},ensure_ascii=True))
