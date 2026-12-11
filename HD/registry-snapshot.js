// Used by the private local viewer. Patient data stays outside the web directory.
(() => {
  const snapshot = window.hdRegistrySnapshot;
  if (!snapshot || !Array.isArray(snapshot.patients)) return;
  const escape = value => String(value ?? '—').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const date = value => value ? new Date(value + 'T00:00:00+07:00').toLocaleDateString('th-TH', {timeZone:'Asia/Bangkok'}) : '—';
  const extracted = new Date(snapshot.extracted_at).toLocaleString('th-TH', {timeZone:'Asia/Bangkok'});
  const originalRender = render;
  const originalNotice = document.querySelector('.notice').textContent;
  const originalSubtitle = document.querySelector('.heading p').textContent;
  render = function () {
    originalRender();
    const isRegistry = page === 'registry';
    document.querySelector('.notice').textContent = isRegistry
      ? 'ยอดทะเบียน: Excel 22 คน · รายชื่อด้านล่าง: เฉพาะผู้พบประวัติบริการใน maechaem ผ่าน CKD 028 · ดึงเมื่อ ' + extracted + ' · ไม่ใช่ข้อมูลสด'
      : originalNotice;
    document.querySelector('.heading p').textContent = isRegistry ? 'ประวัติบริการทั้งหมดที่พบในฐาน ไม่กรองตามปีงบประมาณหรือเดือน' : originalSubtitle;
    document.querySelectorAll('.controls select').forEach(control => control.disabled = isRegistry);
    document.querySelector('.status').textContent = isRegistry ? '● รายชื่อจากฐานจริง · สำเนาข้อมูล' : '● Lab ต้นแบบ · รายชื่อมีสำเนาฐานจริง';
    if (!isRegistry) return;
    const patients = snapshot.patients;
    const total = patients.reduce((sum, patient) => sum + Number(patient.hd_service_count || 0), 0);
    document.querySelector('#view').innerHTML = `<div class="cards">${card('ผู้ป่วย HD ทั้งหมด', 22, 'คน', 'อ้างอิงทะเบียนในไฟล์ Excel')}${card('บริการ HD ที่พบ', total, 'ครั้ง', 'จาก clinic_hd_service')}${card('พบประวัติบริการในฐานจริง', patients.length, 'คน', 'เป็นข้อมูลบางส่วน ไม่ใช่ยอดทะเบียนทั้งหมด')}${card('ผู้รักษาต่อเนื่องปัจจุบัน', '—', '', 'ยังไม่ยืนยันสถานะ')}</div>` + panel('รายชื่อที่พบประวัติบริการ HD ในฐานจริง', 'แสดง 4 คนจากประวัติบริการ · ยังไม่มีรายชื่อ Excel ครบ 22 คนในโปรเจกต์', `<div class="tablewrap"><table><thead><tr><th>HN</th><th>ชื่อ–นามสกุล</th><th>เพศ</th><th>อายุ ณ วันที่ดึง (ปี)</th><th>บริการ (ครั้ง)</th><th>บริการครั้งแรกที่พบ</th><th>บริการล่าสุดที่พบ</th></tr></thead><tbody>${patients.map(p => `<tr><td>${escape(p.hn)}</td><td>${escape(p.full_name)}</td><td>${escape(p.sex_code === '1' ? 'ชาย' : p.sex_code === '2' ? 'หญิง' : 'ไม่ระบุ')}</td><td>${escape(p.age_years_at_extraction)}</td><td>${escape(p.hd_service_count)}</td><td>${escape(date(p.first_hd_service_date))}</td><td>${escape(date(p.last_hd_service_date))}</td></tr>`).join('')}</tbody></table></div><p style="margin-top:16px">วันที่บริการครั้งแรกที่พบไม่ใช่วันที่เริ่ม HD และประวัติบริการไม่ยืนยันสถานะรักษาต่อเนื่องปัจจุบัน</p>`);
  };
  document.querySelector('.bottom').textContent = 'หน่วยไตเทียม • สำเนารายชื่อจากฐานจริง / Lab ต้นแบบ';
  page = 'registry';
  render();
})();

