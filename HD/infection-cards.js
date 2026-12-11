// Counts remain unknown until infection records and mappings are verified.
(() => {
  const baseRender = render;
  function infectionCards() {
    return `<div class="cards" style="grid-template-columns:repeat(2,minmax(0,1fr))" aria-label="จำนวนผู้ติดเชื้อ">${card('ผู้ติดเชื้อ CRBSI', '—', 'ราย', 'รอข้อมูลการติดเชื้อที่ยืนยันแล้ว', '⚠')}${card('ผู้ติดเชื้อ ESI', '—', 'ราย', 'รอข้อมูลการติดเชื้อที่ยืนยันแล้ว', '⚠')}</div>`;
  }
  render = function () {
    baseRender();
    const view = document.querySelector('#view');
    if (page === 'overview') view.insertAdjacentHTML('afterbegin', infectionCards());
    if (page === 'complications') {
      view.innerHTML = infectionCards() + panel('ติดตามการติดเชื้อ CRBSI / ESI', 'จำนวนผู้ป่วยแยกตามประเภทการติดเชื้อ', '<div class="empty">รอข้อมูลการติดเชื้อและการยืนยันรหัสจากฐานจริง<br><span class="muted">นับผู้ป่วยไม่ซ้ำต่อประเภทในช่วงเดือนที่เลือก ผู้ป่วยคนเดียวอาจอยู่ได้ทั้งสองประเภท · ไม่มีข้อมูลไม่เท่ากับ 0 ราย</span></div>') + view.innerHTML;
    }
  };
  render();
})();
