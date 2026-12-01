import assert from 'node:assert/strict';
import { randomBytes } from 'node:crypto';
import { spawn } from 'node:child_process';
import { mkdir, readFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'node:net';

// Todo HTTP se limita ao servidor fixture/SQLite; Database::connect falha fechada.
const root=resolve(dirname(fileURLToPath(import.meta.url)),'../..');
const php=process.env.COGRAN_TEST_PHP||'C:/xampp/php/php.exe';
const edge=process.env.COGRAN_TEST_EDGE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const directory=join(tmpdir(),'cogran-m6-http-'+randomBytes(16).toString('hex'));
await mkdir(directory);
const profile=join(directory,'edge');
let browser,server,ws,checks=0;
const errors=[];
const check=(ok,label)=>{assert.ok(ok,label);checks++;};
const pause=ms=>new Promise(resolve=>setTimeout(resolve,ms));
async function until(operation){for(let n=0;n<100;n++){try{const result=await operation();if(result)return result;}catch{}await pause(100);}throw new Error('Fixture ou navegador não respondeu.');}
async function freePort(){const s=createServer();await new Promise(r=>s.listen(0,'127.0.0.1',r));const port=s.address().port;await new Promise(r=>s.close(r));return port;}
async function stop(child){if(!child||child.exitCode!==null)return;const ended=new Promise(r=>child.once('exit',r));child.kill();await Promise.race([ended,pause(3000)]);}
try{
  const port=await freePort(),origin='http://127.0.0.1:'+port,base=origin+'/cogran/public';
  server=spawn(php,['-S','127.0.0.1:'+port,'tests/integration/http_m6_isolado.php'],{cwd:root,stdio:['ignore','ignore','pipe'],windowsHide:true,env:{...process.env,COGRAN_M6_FIXTURE_DB:join(directory,'fixture.sqlite')}});
  server.stderr.on('data',chunk=>{for(const line of chunk.toString().split('\n'))if(line.includes('COGRAN M4: falha interna'))errors.push(line.trim());});
  await until(async()=>(await fetch(origin+'/__health_m6')).text().then(v=>v==='m6-isolado'));
  browser=spawn(edge,['--headless=new','--disable-gpu','--no-sandbox','--no-first-run','--no-default-browser-check','--disable-background-networking','--disable-component-update','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{cwd:directory,stdio:'ignore',windowsHide:true});
  const debugPort=await until(async()=>Number((await readFile(join(profile,'DevToolsActivePort'),'utf8')).split('\n')[0]));
  const target=await(await fetch('http://127.0.0.1:'+debugPort+'/json/new?about:blank',{method:'PUT'})).json();ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((resolve,reject)=>{ws.addEventListener('open',resolve,{once:true});ws.addEventListener('error',reject,{once:true});});
  let sequence=0;const pending=new Map();
  ws.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.id&&pending.has(m.id)){const p=pending.get(m.id);pending.delete(m.id);clearTimeout(p.timeout);if(m.error)p.reject(new Error(m.error.message));else p.resolve(m.result);}if(m.method==='Runtime.exceptionThrown')errors.push('Exceção JS');if(m.method==='Log.entryAdded'&&m.params.entry.level==='error'&&m.params.entry.source!=='network')errors.push(m.params.entry.text);});
  const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++sequence;const timeout=setTimeout(()=>{pending.delete(id);reject(new Error('CDP timeout '+method));},10000);pending.set(id,{resolve,reject,timeout});ws.send(JSON.stringify({id,method,params}));});
  const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw new Error('Avaliação de UI falhou.');return r.result.value;};
  await send('Page.enable');await send('Runtime.enable');await send('Log.enable');await send('Network.enable');
  const navigate=async path=>{const url=base+path;await send('Page.navigate',{url});await until(async()=>evaluate('location.href==='+JSON.stringify(url)+"&&document.readyState==='complete'&&!!document.querySelector('main h1')"));await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');};
  for (const [width,height] of [[1440,1000],[768,1024],[360,850]]) {
    await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
    for(const path of ['/arquivos','/arquivos/importar','/arquivos/historico',...['ESTOQUE','MOVIMENTACOES','CONSUMO','INVENTARIO','DIVERGENCIAS','PARAMETROS'].map(x=>'/arquivos/exportar?conjunto='+x)]){
      await navigate(path);
      check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Sem overflow '+path+'/'+width);
      check(await evaluate("!document.querySelector('main pre')&&!document.querySelector('main').textContent.includes('SQLSTATE')"),'Sem metadados brutos '+path+'/'+width);
      check(await evaluate("Array.from(document.querySelectorAll('main input:not([type=hidden]), main select, main textarea')).every(x=>!!document.querySelector('label[for=\"'+x.id+'\"]'))"),'Campos rotulados '+path+'/'+width);
    }
    await navigate('/arquivos/importar');
    check(await evaluate("document.querySelector('#arquivo').required&&!!document.getElementById(document.querySelector('#arquivo').getAttribute('aria-describedby'))"),'Upload obrigatório com orientação/'+width);
    const sample=await(await fetch(base+'/arquivos/modelo?tipo=MOVIMENTACAO&formato=CSV')).arrayBuffer();
    const samplePath=join(directory,'exemplo-sintetico.csv');await writeFile(samplePath,new Uint8Array(sample));
    const dom=await send('DOM.getDocument');const file=await send('DOM.querySelector',{nodeId:dom.root.nodeId,selector:'#arquivo'});
    await send('DOM.setFileInputFiles',{nodeId:file.nodeId,files:[samplePath]});await evaluate("document.querySelector('form[enctype]').requestSubmit()");
    await until(async()=>evaluate("location.pathname.endsWith('/arquivos/previa')&&document.readyState==='complete'&&document.querySelector('main h1')?.textContent==='Conferir importação'"));
    check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Prévia responsiva/'+width);
    check(await evaluate("document.querySelector('main').textContent.includes('Insumo inexistente')&&!document.querySelector('form[action$=\"/confirmar\"]')"),'Exemplo não existente gera erro e bloqueia confirmação/'+width);
    check(await evaluate("document.querySelector('.table-wrap')?.hasAttribute('tabindex')&&!!document.querySelector('form[action$=\"/cancelar\"]')"),'Prévia acessível com cancelamento/'+width);
  }
  check(errors.length===0,'Sem exceções JS/servidor');
  console.log('M6 Edge/SQLite: '+checks+' verificações aprovadas em 1440/768/360px, sem dados reais.');
}finally{
  if(ws)ws.close();await stop(browser);await stop(server);const base=resolve(tmpdir()),target=resolve(directory);
  if(dirname(target)!==base||!target.startsWith(join(base,'cogran-m6-http-')))throw new Error('Diretório temporário inesperado.');
  await rm(target,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}
