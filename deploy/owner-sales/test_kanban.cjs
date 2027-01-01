const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, 'list.js'), 'utf8');
const translations = JSON.parse(fs.readFileSync(path.join(__dirname, 'copy.json'), 'utf8')).translations;

function renderer(language) {
  const element = () => ({children:[], append(...items){this.children.push(...items)},
    appendChild(item){this.children.push(item)}, setAttribute(){}});
  let button, selected;
  const frappe = {kanban_v2:{settings:{}}, provide(){},scrub:s=>s.toLowerCase(),ui:{button:options=>{button=options;return [element()]}}};
  vm.runInNewContext(source,{frappe,document:{createElement:element},__:key=>language==='de'?(translations[key]||key):key});
  const settings=frappe.kanban_v2.settings['ClubUnio Sales Case'];
  settings.callbacks={onAddCard:id=>{selected=id}};
  const root=element();
  const column={id:'New enquiry',title:'New enquiry',total:2,color:'Blue'};
  settings.renderColumnHeader(column,root);
  return {root,column,button,selected:()=>selected};
}

test('DE and EN render translated titles while add actions keep invariant stage IDs',()=>{
  for(const language of ['de','en']) {
    const r=renderer(language);
    assert.equal(r.root.children[0].children[1].textContent,language==='de'?'Neue Anfrage':'New enquiry');
    assert.equal(r.button.tooltip,language==='de'?'Vertriebsvorgang hinzufügen':'Add sales case');
    r.button.onclick();assert.equal(r.selected(),'New enquiry');
    assert.equal(r.column.id,'New enquiry');assert.equal(r.column.title,'New enquiry');
  }
});
