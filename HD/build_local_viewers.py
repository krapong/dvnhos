"""Bundle local UI assets; keep medical snapshots outside the web directory."""
import json
from pathlib import Path
import re

ROOT=Path(__file__).parent
PRIVATE=Path(r'C:\Users\Lenovo\.codex\visualizations\2026\12\09\01a25a98-28b4-7731-852f-7b32f9605c57')
base=ROOT/'HD_Command_Center_offline.html'
text=base.read_text(encoding='utf-8-sig')
text=re.sub(r'<style id="clinical-theme">.*?</style>','',text,flags=re.S)
text=re.sub(r'<script id="clinical-navigation">.*?</script>','',text,flags=re.S)
text=re.sub(r'<script id="local-live-launch">.*?</script>','',text,flags=re.S)
header_css=(ROOT/'table-headers.css').read_text(encoding='utf-8')
text=text.replace('</head>','<style id="clinical-theme">'+(ROOT/'clinical-theme.css').read_text(encoding='utf-8')+'\n'+header_css+'</style></head>')
navigation='<script id="clinical-navigation">'+(ROOT/'clinical-navigation.js').read_text(encoding='utf-8')+'</script>'
navigation+='<script id="local-live-launch">if(location.protocol==="file:"){const note=document.createElement("section");note.className="lab-sync-bar";note.innerHTML=`<div><strong>🧪 เปิดโหมดเชื่อม HOSxP เพื่อซิงก์ Lab อัตโนมัติ</strong><p>ไฟล์นี้แสดงข้อมูลสำเนา การซิงก์ต้องเปิดผ่านระบบภายในเครื่อง</p></div><a class="btn primary" href="http://127.0.0.1:8097/">เปิดระบบซิงก์ Lab</a>`;document.querySelector(".period-toolbar").after(note);}</script>'
base.write_text(text.replace('</body>',navigation+'</body>'),encoding='utf-8')
def safe_json(value):
    return json.dumps(value,ensure_ascii=False,separators=(',',':')).replace('<','\\u003c').replace('>','\\u003e').replace('&','\\u0026')
audit=json.loads((PRIVATE/'HD_identification_sources_2026-12-10.json').read_text(encoding='utf-8'))
comparison=json.loads((PRIVATE/'HD_registry_comparison_2026-12-10.json').read_text(encoding='utf-8'))
payload='<script id="private-clinical-data">window.hdAuditSnapshot='+safe_json(audit)+';window.hdComparisonSnapshot='+safe_json(comparison)+';</script>'
admissions_path=PRIVATE/'HD_admissions_snapshot.json'
if admissions_path.exists():
    payload=payload.replace('</script>','window.hdAdmissionsSnapshot='+safe_json(json.loads(admissions_path.read_text(encoding='utf-8')))+';</script>')
period_path=PRIVATE/'HD_period_snapshot.json'
deaths_path=PRIVATE/'HD_deceased_snapshot.json'
profiles_path=PRIVATE/'HD_registry_profiles.json'
if profiles_path.exists():
    payload=payload.replace('</script>','window.hdRegistryProfiles='+safe_json(json.loads(profiles_path.read_text(encoding='utf-8')))+';</script>')
if deaths_path.exists():
    payload=payload.replace('</script>','window.hdDeathSnapshot='+safe_json(json.loads(deaths_path.read_text(encoding='utf-8')))+';</script>')
if period_path.exists():
    payload=payload.replace('</script>','window.hdPeriodSnapshot='+safe_json(json.loads(period_path.read_text(encoding='utf-8')))+';</script>')
private=text.replace('</body>',payload+navigation+'<script>page="registry";render();</script></body>')
(PRIVATE/'HD_Command_Center_private.html').write_text(private,encoding='utf-8')
for report_name in ['HD_registry_comparison_2026-12-10.html','HD_identification_sources_2026-12-10.html']:
    report_path=PRIVATE/report_name
    if report_path.exists():
        report_text=report_path.read_text(encoding='utf-8')
        report_text=re.sub(r'<style id="hd-table-headers">.*?</style>','',report_text,flags=re.S)
        report_text=report_text.replace('<h1>','<style id="hd-table-headers">'+header_css+'</style><h1>',1)
        report_path.write_text(report_text,encoding='utf-8')
print('Bundled theme and navigation in both viewers; private registry contains '+str(sum(p['in_excel'] for p in audit['patients']))+' Excel patients.')
