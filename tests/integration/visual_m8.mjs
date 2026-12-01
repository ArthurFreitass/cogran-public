import assert from 'node:assert/strict';
import {randomBytes} from 'node:crypto';
import {spawn} from 'node:child_process';
import {mkdir,readFile,writeFile,rm} from 'node:fs/promises';
import {tmpdir} from 'node:os';
import {dirname,join,resolve} from 'node:path';
import {fileURLToPath} from 'node:url';
import {createServer} from 'node:net';
const root=resolve(dirname(fileURLToPath(import.meta.url)),'../..');
const php=process.env.COGRAN_TEST_PHP||'C:/xampp/php/php.exe';
const edge=process.env.COGRAN_TEST_EDGE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const directory=join(tmpdir(),'cogran-m8-http-'+randomBytes(16).toString('hex'));await mkdir(directory);
let server,browser,ws,checks=0;const errors=[];
const check=(ok,label)=>{assert.ok(ok,label);checks++;},pause=ms=>new Promise(r=>setTimeout(r,ms));
async function until(f){for(let i=0;i<120;i++){try{const r=await f();if(r)return r;}catch{}await pause(100);}throw new Error('Fixture/navegador M8 indisponível');}
async function port(){const s=createServer();await new Promise(r=>s.listen(0,'127.0.0.1',r));const p=s.address().port;await new Promise(r=>s.close(r));return p;}
async function stop(p){if(!p||p.exitCode!==null)return;const ended=new Promise(r=>p.once('exit',r));p.kill();await Promise.race([ended,pause(3000)]);}
try{
 const p=await port(),base='http://127.0.0.1:'+p+'/cogran/public';
 server=spawn(php,['-S','127.0.0.1:'+p,'tests/integration/http_m8_isolado.php'],{cwd:root,stdio:['ignore','ignore','pipe'],windowsHide:true,env:{...process.env,COGRAN_M8_FIXTURE_DB:join(directory,'fixture.sqlite')}});
 server.stderr.on('data',b=>{for(const line of b.toString().split('\n'))if(/COGRAN M8: falha|PHP (Fatal|Warning|Parse)/.test(line))errors.push(line);});
 await until(async()=>(await fetch('http://127.0.0.1:'+p+'/__health_m8')).text().then(x=>x==='m8-isolado'));
 const profile=join(directory,'edge');browser=spawn(edge,['--headless=new','--disable-gpu','--no-sandbox','--no-first-run','--no-default-browser-check','--disable-background-networking','--disable-component-update','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{cwd:directory,stdio:'ignore',windowsHide:true});
 const debug=await until(async()=>Number((await readFile(join(profile,'DevToolsActivePort'),'utf8')).split('\n')[0]));const target=await(await fetch('http://127.0.0.1:'+debug+'/json/new?about:blank',{method:'PUT'})).json();
 ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((r,j)=>{ws.addEventListener('open',r,{once:true});ws.addEventListener('error',j,{once:true});});
 let seq=0;const pending=new Map();ws.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.id&&pending.has(m.id)){const a=pending.get(m.id);pending.delete(m.id);clearTimeout(a.timeout);m.error?a.reject(new Error(m.error.message)):a.resolve(m.result);}if(m.method==='Runtime.exceptionThrown')errors.push('ExceçãoJS');});
 const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq,timeout=setTimeout(()=>{pending.delete(id);reject(new Error('CDP timeout '+method));},15000);pending.set(id,{resolve,reject,timeout});ws.send(JSON.stringify({id,method,params}));});
 const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw new Error('Avaliação UI M8 falhou');return r.result.value;};
 await send('Page.enable');await send('Runtime.enable');
 const navigate=async action=>{const token=String(Math.random());await evaluate('window.m8NavigationToken='+JSON.stringify(token));await action();await until(async()=>evaluate(`window.m8NavigationToken!==${JSON.stringify(token)}&&document.readyState==='complete'&&!!document.querySelector('h1')`));};
 const go=path=>navigate(()=>send('Page.navigate',{url:base+path}));
 const screenshot=async name=>{if(!process.env.COGRAN_M8_CAPTURAS)return;await evaluate("Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))");await evaluate("document.fonts.ready");await evaluate("document.activeElement?.blur();window.scrollTo({top:0,left:0,behavior:'instant'});new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))");const size=(await send('Page.getLayoutMetrics')).cssContentSize;const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip:{x:0,y:0,width:size.width,height:Math.min(8000,Math.ceil(size.height)),scale:1}});await writeFile(join(process.env.COGRAN_M8_CAPTURAS,name+'.png'),Buffer.from(shot.data,'base64'));};
 const common=async tag=>{
  await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');
  check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Sem overflow global '+tag);
  check(await evaluate("!document.body.textContent.includes('SQLSTATE')&&!document.querySelector('pre')"),'Sem detalhes técnicos '+tag);
  check(await evaluate("Array.from(document.querySelectorAll('main input:not([type=hidden]),main select')).every(x=>!!document.querySelector('label[for=\"'+x.id+'\"]'))"),'Rótulos acessíveis '+tag);
  check(await evaluate("Array.from(document.querySelectorAll('main button')).filter(x=>!x.disabled&&x.getClientRects().length>0).every(x=>x.getBoundingClientRect().height>=40)"),'Ações utilizáveis '+tag);
 };
 for(const width of [1440,1280,768,390,360]){
  await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});
  await go('/relatorios');await common('catálogo/'+width);check(await evaluate("document.querySelectorAll('.m8-report-link').length===8&&!!document.querySelector('.m8-initial')"),'Catálogo/estado inicial '+width);await screenshot('catalogo-'+width);
  for(const type of ['ESTOQUE','MOVIMENTACOES','CONSUMO','INVENTARIOS']){
   await go('/relatorios?relatorio='+type);
   if(type==='CONSUMO')await evaluate("document.querySelector('#m8-insumo_id').value='1';document.querySelector('#m8-fonte').value='INFORMADO_DIRETO'");
   await navigate(()=>evaluate("document.querySelector('#m8-generate button[type=submit]').click()"));
   await common(type+'/'+width);
   check(await evaluate("!!document.querySelector('.m8-results')&&!document.querySelector('[role=alert]')"),'Consulta real '+type+'/'+width+' '+await evaluate("document.querySelector('main')?.textContent.slice(-500)"));
   check(await evaluate("Array.from(document.querySelectorAll('.m8-filters input[type=date]')).every(c=>document.getElementById(c.id+'-display').value===c.value.split('-').reverse().join('/'))"),'Datas brasileiras '+type+'/'+width);
   check(await evaluate("Array.from(document.querySelectorAll('.m8-panel,.m8-results')).every((e,i,a)=>i===0||e.getBoundingClientRect().top>=a[i-1].getBoundingClientRect().bottom+23)"),'Fluxo vertical sem sobreposição '+type+'/'+width);
   if(type==='ESTOQUE'){check(await evaluate("document.querySelector('.m8-results').textContent.includes('R$ 37.500,00')&&document.querySelector('.m8-table').hasAttribute('tabindex')"),'Moeda e tabela acessível '+width);}
   if(type==='MOVIMENTACOES'){
    check(await evaluate("document.querySelectorAll('.m8-table tbody tr').length===25"),'Pagina25 '+width);
    await navigate(()=>evaluate("Array.from(document.querySelectorAll('.m8-pagination button')).find(b=>b.textContent==='Próxima').click()"));
    check(await evaluate("document.querySelector('.m8-pagination p').textContent.includes('2 /')"),'Paginação real '+width);
    check(await evaluate("document.querySelector('.m8-table table').scrollWidth>document.querySelector('.m8-table').clientWidth&&getComputedStyle(document.querySelector('.m8-table')).overflowX==='auto'"),'Tabela longa com scroll local '+width);
    await evaluate("document.querySelector('.m8-table').focus()");await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});await pause(200);
    check(await evaluate("document.activeElement.scrollLeft>0"),'Scroll por teclado '+width);
   }
   if(type==='CONSUMO'||type==='INVENTARIOS')check(await evaluate("!!document.querySelector('.m8-empty')"),'Vazio informativo '+type+'/'+width);
   await screenshot(type.toLowerCase()+'-'+width);
   if(type==='MOVIMENTACOES'&&width===1280){
    const ids=await evaluate("Array.from(document.querySelectorAll('.m8-table tbody tr')).map(r=>r.cells[0].innerText.replace('↗','').trim())");
    await evaluate("document.querySelector('form[action$=\"/imprimir\"]').target='_self'");
    await navigate(()=>evaluate("document.querySelector('form[action$=\"/imprimir\"] button').click()"));
    check(await evaluate("document.querySelectorAll('.m8-print-record').length===25&&!document.querySelector('.sidebar')"),'Print com25 registros sem navegação');
    await evaluate("window.m8PrintCalled=0;window.print=()=>{window.m8PrintCalled++};document.querySelector('[data-m8-print]').click()");check(await evaluate('window.m8PrintCalled===1'),'Botão de impressão aciona o navegador');
    const printed=await evaluate("Array.from(document.querySelectorAll('.m8-print-record dl')).map(dl=>dl.querySelector('dd').textContent)");check(JSON.stringify(ids)===JSON.stringify(printed),'PDF usa snapshot exato da página exibida');
    await send('Emulation.setEmulatedMedia',{media:'print'});check(await evaluate("getComputedStyle(document.querySelector('.m8-print-toolbar')).display==='none'&&getComputedStyle(document.querySelector('thead')).display==='table-header-group'"),'Impressão sem controles e cabeçalho repetível');await screenshot('impressao-1280');
    const pdf=await send('Page.printToPDF',{preferCSSPageSize:true,printBackground:true});const bytes=Buffer.from(pdf.data,'base64');check(bytes.subarray(0,5).toString()==='%PDF-'&&bytes.length>10000,'PDF real gerado pelo navegador');
    const pages=(bytes.toString('latin1').match(/\/Type\s*\/Page\b/g)||[]).length;check(pages>=1,'PDF paginado');console.log('PDF M8 sintético: '+bytes.length+' bytes/'+pages+' páginas.');
    if(process.env.COGRAN_M8_CAPTURAS)await writeFile(join(process.env.COGRAN_M8_CAPTURAS,'relatorio-sintetico.pdf'),bytes);
    await send('Emulation.setEmulatedMedia',{media:''});
   }
  }
  await go('/relatorios?relatorio=ESTOQUE');await evaluate("document.querySelector('#m8-data_fim-display').value='31/02/2026';document.querySelector('#m8-data_fim-display').dispatchEvent(new Event('input',{bubbles:true}))");
  check(await evaluate("!document.querySelector('#m8-generate').checkValidity()"),'Data impossível bloqueada '+width);
  await go('/relatorios?relatorio=CONSUMO');await common('formulário/'+width);
  await evaluate("document.querySelector('.m8-report-link').focus()");await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});check(await evaluate("document.activeElement.classList.contains('m8-report-link')&&getComputedStyle(document.activeElement).outlineStyle!=='none'"),'Navegação/foco catálogo '+width);
  await go('/dashboard');await until(async()=>evaluate("document.querySelectorAll('[data-m7-charts] svg').length===2"));await common('M7 integrado/'+width);
  check(await evaluate("document.querySelectorAll('.m7-metric').length===8&&!!document.querySelector('.sidebar a[href$=\"/relatorios\"]')&&!document.querySelector('link[href*=\"m8.css\"]')"),'Dashboard e novo menu sem CSS M8 '+width);
  check(await evaluate("(()=>{const cards=Array.from(document.querySelectorAll('main h2'));const box=t=>cards.find(e=>e.textContent===t).closest('section').getBoundingClientRect();return Math.abs(box('Movimentações recentes').top-box('Alertas em acompanhamento').bottom-24)<1})()"),'Layout M7 preservado '+width);
 }
 check(errors.length===0,'Sem exceções JS/PHP');console.log(`M8 Edge/SQLite: ${checks} verificações aprovadas em1440/1280/768/390/360px, PDF real e snapshot.`);
}finally{
 if(ws)ws.close();await stop(browser);await stop(server);const owned=resolve(directory);if(dirname(owned)!==resolve(tmpdir())||!/^cogran-m8-http-[a-f0-9]{32}$/.test(owned.split(/[\\/]/).at(-1)))throw new Error('TEMP inesperado');await rm(owned,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}
