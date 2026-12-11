<?php
declare(strict_types=1);
function hd_auth_escape(string $value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function hd_auth_page(string $mode,string $error='',string $username=''):void{
    $change=$mode==='password';$title=$change?'ตั้งรหัสผ่านใหม่':'เข้าสู่ระบบ';$csrf=hd_auth_escape($_SESSION['csrf']);
    $year=(new DateTimeImmutable('now',new DateTimeZone('Asia/Bangkok')))->format('Y');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$title.' · HD Care Connect</title><link rel="stylesheet" href="/auth-ui.css"></head><body class="auth-page"><main class="auth-layout"><section class="auth-brand"><div class="auth-mark" aria-hidden="true">HC<span>✚</span></div><p class="auth-eyebrow">CONNECTED RENAL CARE</p><h1>HD Care Connect</h1><p class="auth-thai-name">ระบบเชื่อมโยงข้อมูลการดูแลผู้ป่วยฟอกไต</p><div class="auth-brand-note">เชื่อมข้อมูล ดูแลต่อเนื่อง<br><span>ทะเบียนผู้ป่วย · ผลตรวจ Lab · ข้อมูลหน่วยไตเทียม</span></div></section><section class="auth-card"><div class="auth-card-heading"><p class="auth-eyebrow">'.($change?'ACCOUNT SECURITY':'WELCOME BACK').'</p><h2>'.$title.'</h2><p>'.($change?'กรุณาตั้งรหัสผ่านส่วนตัวก่อนเข้าใช้งานระบบ':'ใช้บัญชีที่ผู้ดูแลระบบกำหนดให้เพื่อเข้าใช้งาน').'</p></div>';
    if($error!=='')echo '<div class="auth-error" role="alert">'.hd_auth_escape($error).'</div>';
    echo '<form method="post" action="'.($change?'/change-password':'/login').'" class="auth-form"><input type="hidden" name="csrf" value="'.$csrf.'">';
    if($change){
        echo '<label>รหัสผ่านปัจจุบัน<input type="password" name="current_password" required autocomplete="current-password" maxlength="72"></label><label>รหัสผ่านใหม่<input type="password" name="new_password" required autocomplete="new-password" minlength="12" maxlength="72"></label><label>ยืนยันรหัสผ่านใหม่<input type="password" name="confirm_password" required autocomplete="new-password" minlength="12" maxlength="72"></label><p class="auth-password-hint">อย่างน้อย 12 ตัว และไม่เกิน 72 ไบต์ รหัสใหม่ต้องต่างจากรหัสเดิม</p>';
    }else{
        echo '<label>ชื่อผู้ใช้<input name="username" required autocomplete="username" autofocus maxlength="50" value="'.hd_auth_escape($username).'"></label><label>รหัสผ่าน<input type="password" name="password" required autocomplete="current-password" maxlength="72"></label>';
    }
    echo '<label class="auth-show-password"><input type="checkbox" data-show-password> แสดงรหัสผ่าน</label><button class="auth-submit" type="submit">'.($change?'บันทึกรหัสผ่านและเข้าใช้งาน':'เข้าสู่ระบบ').' <span aria-hidden="true">→</span></button></form>';
    if($change)echo '<form method="post" action="/logout" class="auth-secondary"><input type="hidden" name="csrf" value="'.$csrf.'"><button type="submit">ออกจากระบบ</button></form>';
    echo '<p class="auth-support">'.($change?'บัญชีเริ่มต้นและบัญชีที่รีเซ็ตรหัสผ่านต้องตั้งรหัสใหม่ก่อนใช้งาน':'หากเข้าใช้งานไม่ได้ กรุณาติดต่อผู้ดูแลระบบ').'</p></section></main><footer class="auth-footer">พัฒนาโดย <strong>นายศุภชัย นะที</strong><span>Copyright © '.$year.' HD Care Connect. All rights reserved. · สงวนลิขสิทธิ์</span></footer><script src="/auth-ui.js"></script></body></html>';
}
