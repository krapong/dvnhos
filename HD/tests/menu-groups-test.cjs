const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync('clinical-navigation.js','utf8');
const start=source.indexOf('  const menuGroups=['),end=source.indexOf('  const menuLastPage=',start);
const context=vm.createContext({});
vm.runInContext(source.slice(start,end)+';globalThis.groups=menuGroups;',context);
const groups=context.groups;
assert.equal(groups.length,7);
const pages=groups.flatMap(g=>g.pages.map(p=>p[0]));
assert.equal(pages.length,13);
assert.equal(new Set(pages).size,13);
for(const page of ['overview','registry','deceased','service','adequacy','anemia','iron','mbd','nutrition','access','complications','reports','settings'])assert(pages.includes(page));
const parent=page=>groups.find(g=>g.pages.some(p=>p[0]===page)).key;
assert.equal(parent('registry'),parent('deceased'));
assert.equal(parent('service'),parent('adequacy'));
assert.equal(parent('access'),parent('complications'));
assert.equal(new Set(['anemia','iron','mbd','nutrition'].map(parent)).size,1);
assert.notEqual(parent('reports'),parent('settings'));
console.log('Passed: 7 main menus retain all 13 views, with unique routes and related patient, dialysis, Lab and access groups.');
for(const role of ['admin','staff']){
  const ctx=vm.createContext({window:{hdAuth:{role}},configs:{},placeholders:{}});
  vm.runInContext(source.slice(start,source.indexOf('  function menuGroupFor',end))+';globalThis.groups=menuGroups;',ctx);
  assert.equal(ctx.groups.length,role==='admin'?8:6);
  assert.equal(ctx.groups.some(g=>g.key==='users'),role==='admin');
  assert.equal(ctx.groups.some(g=>g.key==='settings'),role==='admin');
}
console.log('Passed: admin has user management and settings; staff has neither.');
