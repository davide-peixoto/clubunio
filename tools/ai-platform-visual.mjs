import {spawn} from 'node:child_process';
import {readFile,writeFile,mkdtemp,readdir} from 'node:fs/promises';
import {resolve,join} from 'node:path';
import {pathToFileURL} from 'node:url';
const [chrome,folder]=process.argv.slice(2);
const directory=resolve(folder);
const profile=await mkdtemp(join(directory,'chrome-profile-'));
const child=spawn(chrome,['--headless=new','--no-sandbox','--disable-gpu','--disable-background-networking','--disable-extensions','--no-first-run','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{windowsHide:true,stdio:['ignore','ignore','pipe']});
const endpoint=await new Promise((yes,no)=>{let buffer='';const timer=setTimeout(()=>no(Error('Chrome startup timeout')),20000);child.stderr.on('data',c=>{buffer+=c;const m=buffer.match(/DevTools listening on (ws:\/\/[^\s]+)/);if(m){clearTimeout(timer);yes(m[1]);}});child.once('error',no);child.once('exit',code=>no(Error('Chrome exited '+code)));});
let socket;
try{
 const origin=new URL(endpoint);const tabs=await(await fetch('http://'+origin.host+'/json/list')).json();const tab=tabs.find(t=>t.type==='page');if(!tab)throw Error('Missing Chrome page');
 socket=new WebSocket(tab.webSocketDebuggerUrl);await new Promise((yes,no)=>{socket.onopen=yes;socket.onerror=no;});
 let id=0;const pending=new Map();socket.onmessage=e=>{const r=JSON.parse(e.data);if(r.id){const p=pending.get(r.id);if(p){pending.delete(r.id);r.error?p.no(Error(JSON.stringify(r.error))):p.yes(r.result);}}};
 const call=(method,params={})=>new Promise((yes,no)=>{const i=++id;const timer=setTimeout(()=>{pending.delete(i);no(Error('CDP timeout '+method));},20000);pending.set(i,{yes:r=>{clearTimeout(timer);yes(r);},no});socket.send(JSON.stringify({id:i,method,params}));});
 await call('Page.enable');const pages=(await readdir(directory)).filter(p=>p.endsWith('.html')&&!p.endsWith('.visual.html'));if(pages.length<4)throw Error('Missing DE/EN exports');const proof=[];
 for(const page of pages){if(!(await readFile(join(directory,page),'utf8')).toLowerCase().includes('synthetic'))throw Error('Only synthetic fixtures allowed');for(const width of[390,1440]){
  await call('Emulation.setDeviceMetricsOverride',{width,height:1100,deviceScaleFactor:1,mobile:width===390});
  await call('Page.navigate',{url:pathToFileURL(join(directory,page)).href});
  const result=await call('Runtime.evaluate',{expression:`new Promise(resolve=>{const check=()=>setTimeout(()=>{document.documentElement.classList.add('cu-platform-enhanced');const invalid=[];for(const el of document.querySelectorAll('input:not([type=hidden]),select,textarea')){if(!el.closest('label')&&!el.getAttribute('aria-label')&&!el.labels?.length)invalid.push(el.name||el.tagName);}const table=document.querySelector('.table-scroll');resolve({width:innerWidth,sidebar:document.querySelector('.cu-platform-sidebar')?{position:getComputedStyle(document.querySelector('.cu-platform-sidebar')).position,transform:getComputedStyle(document.querySelector('.cu-platform-sidebar')).transform}:null,overflow:document.documentElement.scrollWidth>innerWidth+2,invalid,tableScrollable:!table||getComputedStyle(table).overflowX==='auto'});},100);document.readyState==='complete'?check():addEventListener('load',check,{once:true});})`,awaitPromise:true,returnByValue:true});
  const value=result.result.value;if(!value||value.width!==width||value.overflow||value.invalid.length||!value.tableScrollable)throw Error(page+' '+width+' '+JSON.stringify(value));
  const shot=await call('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});await writeFile(join(directory,page.replace('.html','-'+width+'.png')),Buffer.from(shot.data,'base64'));proof.push({page,viewport:width,actual_viewport:value.width,sidebar:value.sidebar,passed:true});
 }}await writeFile(join(directory,'visual-proof.json'),JSON.stringify(proof,null,2));console.log(JSON.stringify({responsive_checks:proof.length,passed:true}));
}finally{socket?.close();child.kill();}
