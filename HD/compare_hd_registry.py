"""Read-only Excel/HOSxP reconciliation; personal output stays outside web root."""
import collections
import datetime
import hashlib
import html
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import openpyxl

SOURCE = Path(__file__).with_name('สรุป Hct ผู้ป่วยปีงบ 70.xlsx')
OUT = Path(r'C:\Users\Lenovo\.codex\visualizations\2026\12\09\01a25a98-28b4-7731-852f-7b32f9605c57')
MYSQL = r'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe'

def hn_key(value):
    if isinstance(value, bool) or value is None:
        return None
    if isinstance(value, float):
        if not value.is_integer():
            return None
        value = int(value)
    text = str(value).strip()
    return text.lstrip('0') or '0' if re.fullmatch(r'\d+', text) else None

def name_key(value):
    text = re.sub(r'[\s.\u200b\ufeff]+', '', str(value or '')).casefold()
    return re.sub(r'^(นางสาว|นาง|นาย|นส|ดช|ดญ)', '', text)

def read_source():
    workbook = openpyxl.load_workbook(SOURCE, read_only=True, data_only=True)
    people = {}
    sheets = []
    for sheet in workbook:
        rows = list(sheet.iter_rows())
        header = next(((i, j) for i, row in enumerate(rows[:8]) for j, cell in enumerate(row)
                       if str(cell.value or '').strip().upper() == 'HN'), None)
        if header is None:
            sheets.append({'sheet': sheet.title, 'has_hn': False})
            continue
        header_row, col = header
        count = 0
        per_sheet = collections.Counter()
        invalid = []
        for row in rows[header_row + 1:]:
            cell = row[col]
            name = row[col + 1].value
            key = hn_key(cell.value)
            if key is None:
                if name and isinstance(name, str) and name_key(name) and cell.value not in (None, ''):
                    invalid.append(cell.coordinate)
                continue
            if not isinstance(name, str) or not name.strip():
                continue
            count += 1
            per_sheet[key] += 1
            person = people.setdefault(key, {'hn_key': key, 'excel_hn_values': [], 'excel_names': [], 'sources': []})
            raw = str(cell.value)
            if raw not in person['excel_hn_values']:
                person['excel_hn_values'].append(raw)
            if name.strip() not in person['excel_names']:
                person['excel_names'].append(name.strip())
            person['sources'].append({'sheet': sheet.title, 'hn_cell': cell.coordinate, 'name_cell': row[col+1].coordinate})
        sheets.append({'sheet': sheet.title, 'has_hn': True, 'rows': count, 'unique_hn': len(per_sheet),
                       'duplicate_hn_count': sum(n-1 for n in per_sheet.values()), 'invalid_hn_cells': invalid})
    workbook.close()
    return people, sheets

def query(sql, config):
    result = subprocess.run([MYSQL, '--defaults-extra-file='+config, '--batch', '--skip-column-names',
                             '--execute='+sql], capture_output=True, timeout=30)
    if result.returncode:
        raise RuntimeError(result.stderr.decode('utf-8', errors='replace'))
    return [json.loads(bytes.fromhex(line.decode('ascii')).decode('utf-8'))
            for line in result.stdout.splitlines() if line.strip()]

def main():
    people, sheets = read_source()
    if not people:
        raise RuntimeError('No usable HN rows in Excel')
    password = os.environ.get('HD_DB_PASSWORD')
    if not password:
        print(json.dumps({'unique_excel_hn': len(people), 'sheets': sheets}, ensure_ascii=True))
        return
    candidates = sorted({raw for key in people for raw in [key] + [key.zfill(n) for n in range(5, 11)]})
    # All SQL values originate from strictly validated digits, never workbook prose.
    in_list = ','.join("'"+value+"'" for value in candidates)
    fd, config = tempfile.mkstemp(prefix='hd-compare-', suffix='.cnf')
    try:
        with os.fdopen(fd, 'w', encoding='utf-8') as f:
            f.write('[client]\nhost=10.0.11.2\nport=3306\ndatabase=maechaem\nuser=user\n'
                    'password='+password+'\nconnect-timeout=10\ndefault-character-set=utf8mb4\n')
        patient_sql = """SELECT HEX(CONVERT(JSON_OBJECT(
          'hn',p.hn,'full_name',CONCAT_WS('',p.pname,p.fname,CONCAT(' ',p.lname)),
          'first_name',p.fname,'last_name',p.lname,
          'clinics',(SELECT GROUP_CONCAT(DISTINCT CONCAT(m.clinic,':',COALESCE(c.name,'')) SEPARATOR ' / ')
                     FROM clinicmember m LEFT JOIN clinic c ON c.clinic=m.clinic WHERE m.hn=p.hn),
          'hd_service_count',(SELECT COUNT(*) FROM clinic_hd_service s
                     JOIN clinic_ckd_member k ON k.clinic_ckd_member_id=s.clinic_ckd_member_id
                     JOIN clinicmember m ON m.clinicmember_id=k.clinicmember_id WHERE m.hn=p.hn)
          ) USING utf8mb4)) FROM patient p WHERE p.hn IN ("""+in_list+") ORDER BY p.hn"
        patients = query(patient_sql, config)
        services = query(SOURCE.with_name('sql').joinpath('hd_patients_from_services.sql').read_text(encoding='utf-8'), config)
    finally:
        os.unlink(config)
    indexed = collections.defaultdict(list)
    for patient in patients:
        indexed[hn_key(patient['hn'])].append(patient)
    detail = []
    for key, source in people.items():
        matches = indexed[key]
        row = dict(source, database_matches=matches)
        if not matches:
            status = 'not_found'
        elif len(matches) > 1:
            status = 'ambiguous_hn'
        else:
            name = name_key(matches[0]['first_name'] + matches[0]['last_name'])
            name_matches = [name_key(n) == name for n in source['excel_names']]
            status = 'matched' if all(name_matches) else 'name_review'
        row['status'] = status
        row['excel_name_conflict'] = len({name_key(n) for n in source['excel_names']}) > 1
        detail.append(row)
    counts = collections.Counter(row['status'] for row in detail)
    service_keys = {hn_key(p['hn']) for p in services}
    summary = {
        'excel_patients': len(people), 'found_in_patient': sum(bool(indexed[k]) for k in people),
        'name_matched': counts['matched'], 'name_review': counts['name_review'],
        'not_found': counts['not_found'], 'ambiguous_hn': counts['ambiguous_hn'],
        'excel_name_conflicts': sum(row['excel_name_conflict'] for row in detail),
        'excel_with_hd_service': len(set(people) & service_keys),
        'excel_without_hd_service': len(set(people) - service_keys),
        'hd_service_patients_outside_excel': len(service_keys-set(people)),
        'all_hd_service_patients': len(service_keys),
        'all_hd_service_records': sum(p['hd_service_count'] for p in services),
    }
    assert sum(counts.values()) == len(people)
    assert summary['excel_with_hd_service'] + summary['excel_without_hd_service'] == len(people)
    report = {'checked_at': datetime.datetime.now(datetime.timezone(datetime.timedelta(hours=7))).isoformat(),
              'source_file': str(SOURCE), 'source_sha256': hashlib.sha256(SOURCE.read_bytes()).hexdigest(),
              'database': 'maechaem', 'method': 'HN exact or zero-padding variants; names compared after stripping title, spaces and periods; no fuzzy automatic matches',
              'summary': summary, 'sheets': sheets, 'patients': detail,
              'hd_service_patients_outside_excel': [p for p in services if hn_key(p['hn']) not in people]}
    (OUT/'HD_registry_comparison_2026-12-10.json').write_text(json.dumps(report, ensure_ascii=False, indent=2), encoding='utf-8')
    labels = {'matched':'HN และชื่อตรงกัน', 'name_review':'พบ HN แต่ชื่อควรตรวจสอบ', 'not_found':'ไม่พบ HN', 'ambiguous_hn':'HN จับคู่ได้มากกว่า 1 ราย'}
    esc = lambda value: html.escape(str(value if value is not None else '—'))
    body = ''
    for row in detail:
        body += '<tr><td>'+esc(', '.join(row['excel_hn_values']))+'</td><td>'+esc(' / '.join(row['excel_names']))+'</td><td>'+esc(' / '.join(p['hn'] for p in row['database_matches']))+'</td><td>'+esc(' / '.join(p['full_name'] for p in row['database_matches']))+'</td><td>'+esc(labels[row['status']])+'</td><td>'+esc(' / '.join(str(p['hd_service_count']) for p in row['database_matches']))+'</td><td>'+esc(' / '.join(p['clinics'] or 'ไม่พบทะเบียนคลินิก' for p in row['database_matches']))+'</td></tr>'
    summary_text = f"Excel {len(people)} คน · พบ HN ในฐาน {summary['found_in_patient']} คน · ชื่อตรง {summary['name_matched']} คน · ตรวจชื่อ {summary['name_review']} คน · ไม่พบ {summary['not_found']} คน"
    page = '<!doctype html><html lang="th"><meta charset="utf-8"><title>ผลเทียบทะเบียน HD</title><style>body{font:14px Tahoma,sans-serif;margin:28px;color:#193449;background:#f2f6f8}table{border-collapse:collapse;background:white;width:100%}td,th{padding:12px;border:1px solid #dce4e8;text-align:left}th{background:#e2f1ee}p{line-height:1.8}.table{overflow:auto}</style><h1>ผลเปรียบเทียบรายชื่อผู้ป่วย HD</h1><p>'+esc(summary_text)+'</p><p>ตรวจเมื่อ '+esc(report['checked_at'])+' · แหล่งข้อมูล Excel และ maechaem<br>พบประวัติบริการ HD ในกลุ่ม Excel '+str(summary['excel_with_hd_service'])+' คน · ไม่พบประวัติในตารางบริการ HD '+str(summary['excel_without_hd_service'])+' คน (ไม่ได้แปลว่าไม่มีการรักษา)<br>เทียบ HN โดยรองรับเลขศูนย์นำหน้า ชื่อเทียบหลังตัดคำนำหน้า จุด และช่องว่าง · ไม่มีการแก้ไขฐานจริง</p><div class="table"><table><thead><tr><th>HN Excel</th><th>ชื่อ Excel</th><th>HN ฐานจริง</th><th>ชื่อฐานจริง</th><th>ผลตรวจ</th><th>บริการ HD (ครั้ง)</th><th>ทะเบียนคลินิกในฐาน</th></tr></thead><tbody>'+body+'</tbody></table></div><p>Sheet3/Sheet4 ไม่มี HN จึงไม่จับคู่จากชื่ออย่างเดียว · จำนวนครั้งจาก clinic_hd_service เท่านั้น ไม่ใช่บริการจากทุกแหล่ง</p></html>'
    (OUT/'HD_registry_comparison_2026-12-10.html').write_text(page, encoding='utf-8')
    print(json.dumps({'summary':summary,'sheets':sheets,'report_html':str(OUT/'HD_registry_comparison_2026-12-10.html')}, ensure_ascii=True))

if __name__ == '__main__':
    main()
