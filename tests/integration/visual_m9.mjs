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
const directory=join(tmpdir(),'cogran-m9-http-'+randomBytes(16).toString('hex'));await mkdir(directory);
let server,browser,ws,checks=0;const errors=[];
const check=(ok,label)=>{assert.ok(ok,label);checks++;},pause=ms=>new Promise(r=>setTimeout(r,ms));
async function until(f){for(let i=0;i<120;i++){try{const r=await f();if(r)return r;}catch{}await pause(100);}throw new Error('Fixture/navegador M9 indisponível');}
async function port(){const s=createServer();await new Promise(r=>s.listen(0,'127.0.0.1',r));const p=s.address().port;await new Promise(r=>s.close(r));return p;}
async function stop(p){if(!p||p.exitCode!==null)return;const ended=new Promise(r=>p.once('exit',r));p.kill();await Promise.race([ended,pause(3000)]);}
try{
 const p=await port(),base='http://127.0.0.1:'+p+'/cogran/public';
 server=spawn(php,['-S','127.0.0.1:'+p,'tests/integration/http_m9_isolado.php'],{cwd:root,stdio:['ignore','ignore','pipe'],windowsHide:true,env:{...process.env,COGRAN_M9_FIXTURE_DB:join(directory,'fixture.sqlite')}});
 server.stderr.on('data',b=>{for(const line of b.toString().split('\n'))if(/COGRAN M9: falha|PHP (Fatal|Warning|Parse)/.test(line))errors.push(line);});
 await until(async()=>(await fetch('http://127.0.0.1:'+p+'/__health_m9')).text().then(x=>x==='m9-isolado'));
 const profile=join(directory,'edge');browser=spawn(edge,['--headless=new','--disable-gpu','--no-sandbox','--no-first-run','--no-default-browser-check','--disable-background-networking','--disable-component-update','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{cwd:directory,stdio:'ignore',windowsHide:true});
 const debug=await until(async()=>Number((await readFile(join(profile,'DevToolsActivePort'),'utf8')).split('\n')[0]));const target=await(await fetch('http://127.0.0.1:'+debug+'/json/new?about:blank',{method:'PUT'})).json();
 ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((r,j)=>{ws.addEventListener('open',r,{once:true});ws.addEventListener('error',j,{once:true});});
 let seq=0;const pending=new Map();ws.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.id&&pending.has(m.id)){const a=pending.get(m.id);pending.delete(m.id);clearTimeout(a.timeout);m.error?a.reject(new Error(m.error.message)):a.resolve(m.result);}if(m.method==='Runtime.exceptionThrown')errors.push('ExceçãoJS');});
 const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++seq,timeout=setTimeout(()=>{pending.delete(id);reject(new Error('CDP timeout '+method));},15000);pending.set(id,{resolve,reject,timeout});ws.send(JSON.stringify({id,method,params}));});
 const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw new Error('Avaliação UI M9 falhou');return r.result.value;};
 await send('Page.enable');await send('Runtime.enable');
 const navigate=async action=>{const token=String(Math.random());await evaluate('window.m9NavigationToken='+JSON.stringify(token));await action();await until(async()=>evaluate(`window.m9NavigationToken!==${JSON.stringify(token)}&&document.readyState==='complete'&&!!document.querySelector('h1')`));};
 const go=path=>navigate(()=>send('Page.navigate',{url:base+path}));
 const screenshot=async name=>{if(!process.env.COGRAN_M9_CAPTURAS)return;await evaluate("Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))");await evaluate("document.fonts.ready");await evaluate("document.activeElement?.blur();window.scrollTo({top:0,left:0,behavior:'instant'});new Promise(r=>requestAnimationFrame(()=>requestAnimationFrame(r)))");const size=(await send('Page.getLayoutMetrics')).cssContentSize;const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true,clip:{x:0,y:0,width:size.width,height:Math.min(8000,Math.ceil(size.height)),scale:1}});await writeFile(join(process.env.COGRAN_M9_CAPTURAS,name+'.png'),Buffer.from(shot.data,'base64'));};
 const common=async tag=>{
  await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');
  check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Sem overflow global '+tag);
  check(await evaluate("!document.body.textContent.includes('SQLSTATE')&&!document.querySelector('pre')"),'Sem detalhes técnicos '+tag);
  check(await evaluate("Array.from(document.querySelectorAll('main input:not([type=hidden]),main select')).every(x=>!!x.closest('label')||!!document.querySelector('label[for=\"'+x.id+'\"]'))"),'Rótulos acessíveis '+tag);
  check(await evaluate("Array.from(document.querySelectorAll('main button')).filter(x=>!x.disabled&&x.getClientRects().length>0).every(x=>x.getBoundingClientRect().height>=40)"),'Ações utilizáveis '+tag);
 };
 const chooseProfile=async value=>send('Network.setCookie',{name:'m9_profile',value,url:base});
 for(const width of [1440,1280,768,390,360]){
  await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});await chooseProfile('admin');
  await go('/administracao');await common('admin/'+width);
  check(await evaluate("document.querySelectorAll('.m9-config').length===12&&document.querySelectorAll('.m9-group').length===6"),'Catálogo agrupado '+width);
  check(await evaluate("!!document.querySelector('.sidebar a[href$=\"/administracao\"]')&&document.querySelectorAll('.m9-shortcuts a').length===3"),'Menu e gestão M1 '+width);await screenshot('administracao-'+width);
  await go('/administracao/parametro?chave=dias_seguranca');await common('parâmetro/'+width);
  check(await evaluate("document.querySelector('#m9-valor').value==='9'&&document.querySelectorAll('.m9-table tbody tr').length===1"),'Valor/histórico '+width);await screenshot('parametro-'+width);
  check(await evaluate("!window.__m9_xss&&document.querySelector('#m9-valor').getBoundingClientRect().height>=44&&document.querySelector('#m9-valor').getBoundingClientRect().width>250"),'Escape e campo utilizável '+width);
  await evaluate("document.querySelector('#m9-valor').focus()");await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});check(await evaluate("document.activeElement.id==='m9-motivo'"),'Teclado no formulário '+width);
  await go('/administracao/parametro?chave=prazo_reposicao_dias');await common('parâmetro vazio/'+width);check(await evaluate("document.querySelector('#m9-valor').value===''&&!!document.querySelector('.m9-empty')"),'Parâmetro não configurado '+width);await screenshot('parametro-vazio-'+width);
  await evaluate("document.querySelector('#m9-valor').value='-1';document.querySelector('#m9-motivo').value='Cenário sintético de erro';document.querySelector('[name=confirmar]').checked=true");await navigate(()=>evaluate("document.querySelector('#m9-setting-form button').click()"));check(await evaluate("!!document.querySelector('[role=alert]')&&!document.body.textContent.includes('SQLSTATE')"),'Erro de faixa visível '+width);await common('erro/'+width);await screenshot('erro-'+width);
  if(width===1440){await go('/administracao/parametro?chave=retroatividade_dias');await evaluate("document.querySelector('#m9-valor').value='3';document.querySelector('#m9-motivo').value='Alteração sintética somente na fixture';document.querySelector('[name=confirmar]').checked=true");await navigate(()=>evaluate("document.querySelector('#m9-setting-form button').click()"));check(await evaluate("!!document.querySelector('[role=status]')&&document.querySelector('#m9-valor').value==='3'"),'Salvamento real com confirmação e feedback');await screenshot('sucesso-1440');}
  await go('/auditoria');await common('auditoria/'+width);check(await evaluate("document.querySelectorAll('.m9-table tbody tr').length===25"),'Histórico longo paginado '+width);
  check(await evaluate("document.querySelector('#m9-data_inicio-display').value===document.querySelector('#m9-data_inicio').value.split('-').reverse().join('/')"),'Datas DD/MM/AAAA '+width);
  await navigate(()=>evaluate("Array.from(document.querySelectorAll('.m9-pagination a')).find(a=>a.textContent==='Próxima').click()"));check(await evaluate("document.querySelector('.m9-pagination').textContent.includes('2 /')"),'Segunda página '+width);
  if(width<=768){check(await evaluate("document.querySelector('.m9-table').scrollWidth>document.querySelector('.m9-table').clientWidth&&getComputedStyle(document.querySelector('.m9-table')).overflowX==='auto'"),'Scroll local '+width);await evaluate("document.querySelector('.m9-table').focus()");await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});await send('Input.dispatchKeyEvent',{type:'keyUp',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});await pause(200);check(await evaluate('document.activeElement.scrollLeft>0'),'Tabela por teclado '+width);}
  await screenshot('auditoria-'+width);
  await go('/auditoria?entidade=parametro_consumo');await navigate(()=>evaluate("document.querySelector('.m9-detail-link').click()"));await common('detalhe/'+width);check(await evaluate("document.querySelectorAll('.m9-compare section').length===2&&document.querySelectorAll('.m9-changes dd').length>=4&&!document.body.textContent.includes('segredo-sintetico-m9')&&!document.body.textContent.includes('hash-sintetico-m9')"),'Detalhe seguro anterior/posterior '+width);await screenshot('detalhe-'+width);
  await go('/auditoria?acao=EVENTO_INEXISTENTE');await common('vazio/'+width);check(await evaluate("!!document.querySelector('.m9-empty')&&!document.querySelector('.m9-table')"),'Estado sem registros '+width);await screenshot('auditoria-vazia-'+width);
  await chooseProfile('gestor');await go('/auditoria');await common('gestor/'+width);check(await evaluate("!!document.querySelector('.m9-scope')&&!document.querySelector('#m9-entidade option[value=movimentacao]')&&!document.querySelector('.sidebar a[href$=\"/administracao\"]')"),'Gestor restrito e sem gestão '+width);await screenshot('gestor-'+width);
  await go('/administracao');check(await evaluate("document.body.textContent.includes('permissão')&&!document.querySelector('.m9-form')"),'Administração negada ao Gestor '+width);await screenshot('acesso-negado-'+width);
  await chooseProfile('admin');await go('/relatorios');check(await evaluate("document.querySelectorAll('.m8-report-link').length===8&&!document.querySelector('link[href*=\"m9.css\"]')"),'M8 preservado '+width);
 }
 check(errors.length===0,'Sem exceções PHP/JS');console.log(`M9 Edge/SQLite: ${checks} verificações aprovadas em1440/1280/768/390/360px.`);
}finally{
 if(ws)ws.close();await stop(browser);await stop(server);const owned=resolve(directory);if(dirname(owned)!==resolve(tmpdir())||!/^cogran-m9-http-[a-f0-9]{32}$/.test(owned.split(/[\\/]/).at(-1)))throw new Error('TEMP inesperado');await rm(owned,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}
