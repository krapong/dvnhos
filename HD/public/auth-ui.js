(() => {
  document.querySelectorAll('[data-show-password]').forEach(toggle=>toggle.addEventListener('change',()=>toggle.closest('form').querySelectorAll('input[autocomplete$="password"]').forEach(input=>input.type=toggle.checked?'text':'password')));
  if(!window.hdAuth)return;
  const originalFetch=window.fetch.bind(window);
  window.fetch=async(...args)=>{const response=await originalFetch(...args);const url=new URL(typeof args[0]==='string'?args[0]:args[0].url,location.href);if(url.origin===location.origin&&url.pathname.startsWith('/api/')){if(response.status===401)location.assign('/login');if(response.status===428)location.assign('/change-password');}return response;};
  const box=document.createElement('div');box.className='auth-identity';
  const name=document.createElement('strong');name.textContent=hdAuth.user.display_name;
  const role=document.createElement('span');role.textContent=hdAuth.role==='admin'?'🛡️ ผู้ดูแลระบบ (admin)':'🧑‍⚕️ เจ้าหน้าที่ (staff)';
  const change=document.createElement('a');change.href='/change-password';change.textContent='เปลี่ยนรหัสผ่าน';
  const form=document.createElement('form');form.method='post';form.action='/logout';
  const csrf=document.createElement('input');csrf.type='hidden';csrf.name='csrf';csrf.value=hdAuth.csrf;
  const out=document.createElement('button');out.type='submit';out.textContent='ออกจากระบบ';form.append(csrf,out);box.append(name,role,change,form);
  document.querySelector('aside .bottom')?.before(box);
  let lastTouch=0;
  const touch=()=>{if(Date.now()-lastTouch<60000)return;lastTouch=Date.now();fetch('/api/auth/touch',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':hdAuth.csrf},body:JSON.stringify({touch:true})}).catch(()=>{});};
  document.addEventListener('pointerdown',touch,{passive:true});document.addEventListener('keydown',touch,{passive:true});
})();
