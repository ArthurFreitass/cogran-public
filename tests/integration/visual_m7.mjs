import assert from 'node:assert/strict';
import {randomBytes} from 'node:crypto';
import {spawn} from 'node:child_process';
import {mkdir,readFile,writeFile,rm} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {dirname,join,resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {createServer} from 'node:net';
const root=resolve(dirname(fileURLToPath(import.meta.url)),'../..');
const before=process.argv.includes('--antes');
const php=process.env.COGRAN_TEST_PHP||'C:/xampp/php/php.exe';
const edge=process.env.COGRAN_TEST_EDGE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const directory=join(tmpdir(),'cogran-m7-http-'+randomBytes(16).toString('hex'));await mkdir(directory);
let server,browser,ws,checks=0;const errors=[];const check=(ok,label)=>{assert.ok(ok,label);checks++;};
const pause=ms=>new Promise(r=>setTimeout(r,ms));
async function until(f){for(let i=0;i<120;i++){try{const r=await f();if(r)return r;}catch{}await pause(100);}throw new Error('Fixture/navegador M7 indisponível');}
async function port(){const s=createServer();await new Promise(r=>s.listen(0,'127.0.0.1',r));const p=s.address().port;await new Promise(r=>s.close(r));return p;}
async function stop(p){if(!p||p.exitCode!==null)return;const ended=new Promise(r=>p.once('exit',r));p.kill();await Promise.race([ended,pause(3000)]);}
try{
 const p=await port(),base='http://127.0.0.1:'+p+'/cogran/public';
 server=spawn(php,['-S','127.0.0.1:'+p,'tests/integration/http_m7_isolado.php'],{cwd:root,stdio:['ignore','ignore','pipe'],windowsHide:true,env:{...process.env,COGRAN_M7_FIXTURE_DB:join(directory,'fixture.sqlite')}});
 server.stderr.on('data',b=>{for(const line of b.toString().split('\n'))if(/COGRAN M7: falha|PHP (Fatal|Warning|Parse)/.test(line))errors.push(line);});
 await until(async()=>(await fetch('http://127.0.0.1:'+p+'/__health_m7')).text().then(x=>x==='m7-isolado'));
 const profile=join(directory,'edge');browser=spawn(edge,['--headless=new','--disable-gpu','--no-sandbox','--no-first-run','--no-default-browser-check','--disable-background-networking','--disable-component-update','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{cwd:directory,stdio:'ignore',windowsHide:true});
 const debug=await until(async()=>Number((await readFile(join(profile,'DevToolsActivePort'),'utf8')).split('\n')[0]));const target=await(await fetch('http://127.0.0.1:'+debug+'/json/new?about:blank',{method:'PUT'})).json();
 ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((r,j)=>{ws.addEventListener('open',r,{once:true});ws.addEventListener('error',j,{once:true});});
 let seq=0;const pending=new Map();ws.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.id&&pending.has(m.id)){const a=pending.get(m.id);pending.delete(m.id);clearTimeout(a.timeout);m.error?a.reject(new Error(m.error.message)):a.resolve(m.result);}if(m.method==='Runtime.exceptionThrown')errors.push('ExceçãoJS');if(m.method==='Log.entryAdded'&&m.params.entry.level==='error'&&m.params.entry.source!=='network')errors.push(m.params.entry.text);});
 const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq,timeout=setTimeout(()=>{pending.delete(id);reject(new Error('CDP timeout '+method));},10000);pending.set(id,{resolve,reject,timeout});ws.send(JSON.stringify({id,method,params}));});
 const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw new Error('Avaliação UI M7 falhou');return r.result.value;};
 await send('Page.enable');await send('Runtime.enable');await send('Log.enable');await send('Network.enable');
 const paths=['/dashboard','/alertas','/cronograma','/dashboard?scenario=empty','/dashboard?scenario=error','/dashboard?scenario=sparse','/dashboard?scenario=few'];
 for(const width of (process.argv.includes('--datas')?[]:[1440,1280,768,390,360])){
  await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});
  for(const [idx,path] of paths.entries()){
   const url=base+path;await send('Page.navigate',{url});await until(async()=>evaluate(`location.href===${JSON.stringify(url)}&&document.readyState==='complete'&&!!document.querySelector('main h1')`));
   await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');
   if(path==='/dashboard')await until(async()=>evaluate("document.querySelectorAll('[data-m7-charts] svg').length===2"));
   check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Sem overflow '+path+'/'+width);
   check(await evaluate("!document.querySelector('main').textContent.includes('SQLSTATE')&&!document.querySelector('main pre')"),'Sem dados técnicos '+path+'/'+width);
   check(await evaluate("Array.from(document.querySelectorAll('main input:not([type=hidden]),main select')).every(x=>!!document.querySelector('label[for=\"'+x.id+'\"]'))"),'Campos rotulados '+path+'/'+width);
   check(await evaluate("Array.from(document.querySelectorAll('main button')).filter(x=>x.getClientRects().length>0).every(x=>x.getBoundingClientRect().height>=40)"),'Ações visíveis utilizáveis '+path+'/'+width);
   if(path==='/dashboard'){
    check(await evaluate("document.querySelectorAll('.m7-metric').length===8"),'Oito indicadores, sem vazamento financeiro na fixture admin/'+width);
    check(await evaluate("Array.from(document.querySelectorAll('[data-m7-charts] svg')).every(x=>x.getAttribute('aria-label')&&x.querySelector('title')&&x.querySelectorAll('circle').length>0)"),'Gráficos reais acessíveis/'+width);
    check(await evaluate("Array.from(document.querySelectorAll('.m7-axis')).every(t=>{const r=t.getBoundingClientRect();return r.height>=8})"),'Legibilidade dos eixos/'+width);
    check(await evaluate("Array.from(document.querySelectorAll('.m7-count-level')).every(x=>{const range=document.createRange();range.selectNodeContents(x.children[0]);const a=range.getBoundingClientRect(),b=x.children[1].getBoundingClientRect();return a.right+6<=b.left})"),'Texto e contagens sem sobreposição/'+width);
    check(await evaluate("document.querySelector('.m7-metrics').textContent.includes('R$ 98.750,00')"),'Moeda brasileira legível/'+width);
    await evaluate("document.querySelector('.m7-data').open=true");check(await evaluate("document.querySelector('.m7-data table tbody tr').children.length===3"),'Alternativa tabular do gráfico/'+width);
    await evaluate("document.querySelector('.m7-data').open=false");
    await evaluate("document.querySelector('.m7-tabs a').focus()");await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
    check(await evaluate("document.activeElement===document.querySelectorAll('.m7-tabs a')[1]"),'Navegação por teclado/'+width);
    check(await evaluate("getComputedStyle(document.activeElement).outlineStyle!=='none'"),'Foco visível/'+width);
    if(width<=800){await evaluate("document.querySelector('[data-sidebar-toggle]').click()");check(await evaluate("document.body.classList.contains('nav-open')&&!document.querySelector('#sidebar').inert"),'Menu móvel acessível/'+width);await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});check(await evaluate("!document.body.classList.contains('nav-open')&&document.activeElement.hasAttribute('data-sidebar-toggle')"),'Escape devolve foco/'+width);}
   }
   if(path.includes('empty'))check(await evaluate("!document.querySelector('[data-m7-charts] svg')&&document.querySelector('main').textContent.includes('Sem base de consumo')"),'Vazio sem gráfico artificial/'+width);
   if(path.includes('error'))check(await evaluate("!!document.querySelector('[role=alert]')"),'Erro compreensível/'+width);
   if(path.includes('few')){await until(async()=>evaluate("document.querySelectorAll('[data-m7-charts] svg').length===1"));check(await evaluate("document.querySelectorAll('[data-m7-charts] circle').length===1"),'Gráfico com um ponto/'+width);}
   if(path==='/cronograma')check(await evaluate("!!document.querySelector('.m7-timeline li')&&document.querySelector('.m7-table').hasAttribute('tabindex')"),'Cronograma e overflow local/'+width);
   check(await evaluate("Array.from(document.querySelectorAll('.m7-tabs a')).every(x=>{const r=x.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth})"),'Navegação visível/'+path+'/'+width);
   if(process.env.COGRAN_M7_CAPTURAS){
    await evaluate("document.activeElement?.blur();window.scrollTo({top:0,left:0,behavior:'instant'});new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))");
    const size=(await send('Page.getLayoutMetrics')).cssContentSize;const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip:{x:0,y:0,width,height:Math.min(8000,Math.ceil(size.height)),scale:1}});
    await writeFile(join(process.env.COGRAN_M7_CAPTURAS,`m7-${idx}-${width}.png`),Buffer.from(shot.data,'base64'));
   }

   if(path.startsWith('/dashboard')&&!path.includes('error')){
    const layout=await evaluate(`(()=>{const card=t=>Array.from(document.querySelectorAll('main h2')).find(x=>x.textContent===t)?.closest('section');const box=t=>{const e=card(t);if(!e)return null;const r=e.getBoundingClientRect();return {top:r.top,bottom:r.bottom,height:r.height,left:r.left,right:r.right}};return {chart:box('Evolução no período'),alerts:box('Alertas em acompanhamento'),recent:box('Movimentações recentes'),stock:box('Situação dos insumos'),units:box('Consumo por unidade'),counts:box('Movimentações por tipo')};})()`);
    const gap1=layout.alerts.top-layout.chart.bottom;const gap2=layout.recent?layout.recent.top-layout.alerts.bottom:null;
    console.log(JSON.stringify({width,path,grafico_alertas:gap1,alertas_recentes:gap2}));
    if(!before){check(Math.abs(gap1-24)<=1,'Gap gráfico/alertas24px '+path+'/'+width);if(gap2!==null)check(Math.abs(gap2-24)<=1,'Gap DIRETO alertas/recentes24px '+path+'/'+width);check(layout.alerts.height<600,'Alerta sem altura artificial '+path+'/'+width);
     check(await evaluate("Array.from(document.querySelectorAll('.m7-main,.m7-dashboard-columns>.m7-side')).every(c=>Array.from(c.children).every((e,i,a)=>i===0||Math.abs(e.getBoundingClientRect().top-a[i-1].getBoundingClientRect().bottom-24)<1))"),'Cards adjacentes24px sem sobreposição '+path+'/'+width);
     check(await evaluate("(()=>{const c=document.querySelector('.m7-dashboard-columns'),a=c.firstElementChild,b=c.lastElementChild;if(a===b)return true;const x=a.getBoundingClientRect(),y=b.getBoundingClientRect();return innerWidth>1050?x.right+23<=y.left:x.bottom+23<=y.top})()"),'Colunas e ordem móvel sem sobreposição '+path+'/'+width);
    }
    if(layout.recent){check(await evaluate("(()=>{const s=Array.from(document.querySelectorAll('main h2')).find(e=>e.textContent==='Movimentações recentes').closest('section'),w=s.querySelector('.m7-table'),t=w.querySelector('table');return t.querySelectorAll('thead th').length===4&&Array.from(t.querySelectorAll('tbody tr')).every(r=>r.children.length===4&&Array.from(r.children).every(c=>getComputedStyle(c).display!=='none'))&&t.getBoundingClientRect().width>=620&&getComputedStyle(w).overflowX==='auto'&&w.hasAttribute('tabindex')})()"),'Quatro colunas legíveis e overflow local/'+width);
     const overflow=await evaluate("(()=>{const w=Array.from(document.querySelectorAll('main h2')).find(e=>e.textContent==='Movimentações recentes').closest('section').querySelector('.m7-table');w.focus();return w.scrollWidth>w.clientWidth+1})()");
     if(overflow){await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});await pause(200);check(await evaluate("document.activeElement.scrollLeft>0"),'Tabela rolável por teclado/'+width);await evaluate('document.activeElement.scrollLeft=0');}
    }
   }
  }
 }
 // Datas brasileiras independem da localização do navegador; apenas ISO segue no GET.
 const key=async(name,code)=>{await send('Input.dispatchKeyEvent',{type:'keyDown',key:name,code:name,windowsVirtualKeyCode:code});await send('Input.dispatchKeyEvent',{type:'keyUp',key:name,code:name,windowsVirtualKeyCode:code});};
 const navigateDates=async action=>{
  const token=String(Math.random());await evaluate('window.m7NavigationToken='+JSON.stringify(token));await action();
  await until(async()=>evaluate(`window.m7NavigationToken!==${JSON.stringify(token)}&&document.readyState==='complete'&&!!document.querySelector('main h1')`));
 };
 for(const locale of ['en-US','pt-BR'])for(const width of [1280,390]){
  const tag=locale+'/'+width;await send('Emulation.setLocaleOverride',{locale});
  await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:width===390});
  await send('Emulation.setTouchEmulationEnabled',{enabled:width===390});
  const url=base+'/cronograma?data_inicio=2026-10-24&data_fim=2026-11-22&categoria_id=1&insumo_id=1&horizonte=45';
  await navigateDates(()=>send('Page.navigate',{url}));
  check(await evaluate("document.querySelector('#m7-inicio-display').value==='24/10/2026'&&document.querySelector('#m7-fim-display').value==='22/11/2026'"),'Datas DD/MM/AAAA '+tag);
  check(await evaluate("(()=>{const f=new FormData(document.querySelector('.m7-filters'));return f.getAll('data_inicio').length===1&&f.get('data_inicio')==='2026-10-24'&&f.getAll('data_fim').length===1&&f.get('data_fim')==='2026-11-22'&&f.get('categoria_id')==='1'&&f.get('insumo_id')==='1'&&f.get('horizonte')==='45'})()"),'ISO e demais filtros preservados '+tag);
  check(await evaluate("Array.from(document.querySelectorAll('.m7-date-calendar')).every(e=>{const r=e.getBoundingClientRect();return r.width===44&&r.height===44&&r.right<=innerWidth})&&document.documentElement.scrollWidth<=innerWidth+1"),'Calendário utilizável sem overflow '+tag);
  await evaluate("document.querySelector('#m7-inicio-display').focus()");await key('Tab',9);
  check(await evaluate("document.activeElement.id==='m7-inicio'&&getComputedStyle(document.activeElement.parentElement).outlineStyle!=='none'"),'Calendário acessível por Tab com foco visível '+tag);
  await evaluate("window.m7PickerCalls=0;const c=document.querySelector('#m7-inicio'),show=c.showPicker.bind(c);c.showPicker=()=>{window.m7PickerCalls++;show()}");
  await key('Enter',13);await key('ArrowRight',39);await key('Enter',13);
  check(await evaluate("window.m7PickerCalls===1&&document.querySelector('#m7-inicio').value==='2026-10-25'&&document.querySelector('#m7-inicio-display').value==='25/10/2026'"),'Seleção real pelo calendário sincronizada '+tag);
  const enter=async(id,value)=>evaluate(`(()=>{const e=document.getElementById(${JSON.stringify(id)});e.value=${JSON.stringify(value)};e.dispatchEvent(new Event('input',{bubbles:true}));})()`);
  for(const bad of ['31/02/2026','29/02/2026','10/24/2026','2026-10-24','24/13/2026','00/11/2026','01/01/0000','']){
   await enter('m7-inicio-display',bad);
   check(await evaluate("!document.querySelector('#m7-inicio-display').checkValidity()&&document.querySelector('#m7-inicio').value===''"),'Data inválida bloqueada '+bad+'/'+tag);
  }
  await enter('m7-inicio-display','31/02/2026');await evaluate("document.querySelector('.m7-filters button[type=submit]').click()");await pause(100);
  check(await evaluate("location.href==="+JSON.stringify(url)+"&&document.activeElement.id==='m7-inicio-display'&&document.querySelector('#m7-inicio-display').value==='31/02/2026'"),'Envio inválido bloqueado com foco no campo '+tag);
  await evaluate("document.querySelector('#m7-inicio').dispatchEvent(new Event('change',{bubbles:true}))");
  check(await evaluate("document.querySelector('#m7-inicio-display').value==='31/02/2026'&&!document.querySelector('#m7-inicio-display').checkValidity()"),'Change tardio não apaga edição/erro '+tag);
  await enter('m7-inicio-display','29/02/2024');check(await evaluate("document.querySelector('#m7-inicio').value==='2024-02-29'&&document.querySelector('.m7-filters').checkValidity()"),'Ano bissexto válido '+tag);
  await evaluate("document.querySelector('#m7-inicio-display').focus();document.querySelector('#m7-inicio-display').select()");await send('Input.insertText',{text:'24/10/2026'});
  await navigateDates(()=>evaluate("document.querySelector('.m7-filters button[type=submit]').click()"));
  check(await evaluate("new URLSearchParams(location.search).get('data_fim')==='2026-11-22'&&new URLSearchParams(location.search).get('horizonte')==='45'&&!!document.querySelector('.m7-timeline')"),'Aplicação real dos filtros ISO '+tag);
  await navigateDates(()=>send('Page.reload'));check(await evaluate("document.querySelector('#m7-fim-display').value==='22/11/2026'"),'Recarga mantém apresentação '+tag);
  // Alternativa nativa sem showPicker, por clique/toque real no ícone.
  const point=await evaluate("(async()=>{const c=document.querySelector('#m7-inicio');c.showPicker=undefined;c.scrollIntoView({block:'center',behavior:'instant'});await new Promise(r=>requestAnimationFrame(r));const r=c.getBoundingClientRect();return {x:r.x+r.width/2,y:r.y+r.height/2}})()");
  if(width===390){await send('Emulation.setTouchEmulationEnabled',{enabled:true});await send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[point]});await send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});}
  else{await send('Input.dispatchMouseEvent',{type:'mouseMoved',...point});await send('Input.dispatchMouseEvent',{type:'mousePressed',...point,button:'left',clickCount:1});await send('Input.dispatchMouseEvent',{type:'mouseReleased',...point,button:'left',clickCount:1});}
  await key('ArrowRight',39);await key('Enter',13);
  check(await evaluate("document.querySelector('#m7-inicio').value==='2026-10-25'&&document.querySelector('#m7-inicio-display').value==='25/10/2026'"),'Calendário nativo sem showPicker por clique/toque '+tag);
  await enter('m7-inicio-display','24/10/2026');
  if(process.env.COGRAN_M7_CAPTURAS){
   await evaluate("document.activeElement?.blur();window.scrollTo({top:0,left:0,behavior:'instant'})");const shot=await send('Page.captureScreenshot',{format:'png'});
   await writeFile(join(process.env.COGRAN_M7_CAPTURAS,`datas-${locale}-${width}.png`),Buffer.from(shot.data,'base64'));
  }
  await enter('m7-inicio-display','23/11/2026');
  check(await evaluate("document.querySelector('#m7-inicio').value==='2026-11-23'&&document.querySelector('.m7-filters').checkValidity()"),'Intervalo invertido preserva validação no servidor '+tag);
  await navigateDates(()=>evaluate("document.querySelector('.m7-filters button[type=submit]').click()"));
  check(await evaluate("document.querySelector('[role=alert]').textContent.includes('Confira o período')"),'Intervalo inválido rejeitado pelo backend '+tag);
  await navigateDates(()=>send('Page.navigate',{url}));
  await navigateDates(()=>evaluate("document.querySelector('.m7-reset').click()"));
  check(await evaluate("location.search===''&&document.querySelector('#m7-categoria').value===''&&document.querySelector('#m7-insumo').value===''"),'Limpar filtros remove recortes '+tag);
  check(await evaluate("['inicio','fim'].every(id=>{const iso=document.getElementById('m7-'+id).value;return /^\\d{4}-\\d{2}-\\d{2}$/.test(iso)&&document.getElementById('m7-'+id+'-display').value===iso.split('-').reverse().join('/')})"),'Limpeza restaura datas padrão sem inversão '+tag);
 }
 check(errors.length===0,'Sem exceçõesJS/PHP');console.log(`M7 Edge/SQLite: ${checks} verificações aprovadas; ${process.argv.includes('--datas')?'somente datas':'1440/1280/768/390/360px + datas'} em en-US/pt-BR (desktop/móvel).`);
}finally{
 if(ws)ws.close();await stop(browser);await stop(server);const base=resolve(tmpdir()),owned=resolve(directory);if(dirname(owned)!==base||!/^cogran-m7-http-[a-f0-9]{32}$/.test(owned.split(/[\\/]/).at(-1)))throw new Error('TEMP inesperado');await rm(owned,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}
