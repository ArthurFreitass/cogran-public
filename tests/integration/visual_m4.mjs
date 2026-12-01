import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'node:net';

// Todo HTTP se limita ao servidor fixture/SQLite; Database::connect falha fechada.
const root=resolve(dirname(fileURLToPath(import.meta.url)),'../..');
const php=process.env.COGRAN_TEST_PHP||'C:/xampp/php/php.exe';
const edge=process.env.COGRAN_TEST_EDGE||'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const directory=await mkdtemp(join(tmpdir(),'cogran-m4-http-'));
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
  server=spawn(php,['-S','127.0.0.1:'+port,'tests/integration/http_m4_isolado.php'],{cwd:root,stdio:['ignore','ignore','pipe'],windowsHide:true,env:{...process.env,COGRAN_M4_FIXTURE_DB:join(directory,'fixture.sqlite')}});
  server.stderr.on('data',chunk=>{for(const line of chunk.toString().split('\n'))if(line.includes('COGRAN M4: falha interna'))errors.push(line.trim());});
  await until(async()=>(await fetch(origin+'/__health_m4')).text().then(v=>v==='m4-isolado'));
  browser=spawn(edge,['--headless=new','--disable-gpu','--no-sandbox','--no-first-run','--no-default-browser-check','--disable-background-networking','--disable-component-update','--remote-debugging-port=0','--user-data-dir='+profile,'about:blank'],{cwd:directory,stdio:'ignore',windowsHide:true});
  const debugPort=await until(async()=>Number((await readFile(join(profile,'DevToolsActivePort'),'utf8')).split('\n')[0]));
  const target=await(await fetch('http://127.0.0.1:'+debugPort+'/json/new?about:blank',{method:'PUT'})).json();ws=new WebSocket(target.webSocketDebuggerUrl);await new Promise((resolve,reject)=>{ws.addEventListener('open',resolve,{once:true});ws.addEventListener('error',reject,{once:true});});
  let sequence=0;const pending=new Map();
  ws.addEventListener('message',event=>{const m=JSON.parse(event.data);if(m.id&&pending.has(m.id)){const p=pending.get(m.id);pending.delete(m.id);clearTimeout(p.timeout);if(m.error)p.reject(new Error(m.error.message));else p.resolve(m.result);}if(m.method==='Runtime.exceptionThrown')errors.push('Exceção JS');if(m.method==='Log.entryAdded'&&m.params.entry.level==='error'&&m.params.entry.source!=='network')errors.push(m.params.entry.text);});
  const send=(method,params={})=>new Promise((resolve,reject)=>{const id=++sequence;const timeout=setTimeout(()=>{pending.delete(id);reject(new Error('CDP timeout '+method));},10000);pending.set(id,{resolve,reject,timeout});ws.send(JSON.stringify({id,method,params}));});
  const evaluate=async expression=>{const r=await send('Runtime.evaluate',{expression,returnByValue:true,awaitPromise:true});if(r.exceptionDetails)throw new Error('Avaliação de UI falhou.');return r.result.value;};
  await send('Page.enable');await send('Runtime.enable');await send('Log.enable');await send('Network.enable');
  const navigate=async path=>{const url=base+path;await send('Page.navigate',{url});await until(async()=>evaluate('location.href==='+JSON.stringify(url)+"&&document.readyState==='complete'&&!!document.querySelector('main h1')"));await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');};
  for(const [width,height] of [[1440,1000],[768,1024],[360,850]]){
    await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
    for(const path of ['/inventarios','/inventarios/novo','/inventarios/detalhes?id=1','/inventarios/contagem?id=2','/inventarios/encerrar?id=2','/inventarios/divergencias','/inventarios/divergencias/detalhes?id=1','/inventarios/historico','/ajustes','/ajustes/novo?insumo_id=1','/ajustes/detalhes?id=1']){
      await navigate(path);check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Sem overflow global '+path+'/'+width);
      check(await evaluate("!document.querySelector('main').textContent.includes('Operação não concluída')"),'Tela funcional '+path+' '+errors.join(' / '));
      check(await evaluate('window.m4Xss!==1'),'Observação escapada');
      check(await evaluate("!!document.querySelector('aside a[href$=\"/inventarios\"]')"),'Menu integrado');
      if(path==='/inventarios/novo'){
        check(await evaluate("document.querySelector('[data-escopo=LISTA]').hidden&&document.querySelector('[name=categoria_id]').disabled"),'Escopo todos oculta controles incompatíveis');
        await evaluate("document.querySelector('[name=escopo_tipo]').value='LISTA';document.querySelector('[name=escopo_tipo]').dispatchEvent(new Event('change',{bubbles:true}))");check(await evaluate("!document.querySelector('[data-escopo=LISTA]').hidden"),'Escopo lista funciona');
      }
      if(path==='/inventarios/contagem?id=2')check(await evaluate("!document.querySelector('main').innerHTML.includes('saldo_virtual_corte')&&!document.querySelector('main').textContent.includes('12.5000')"),'Contagem cega sem saldo no HTML');
    }
  }
  await send('Network.setCookie',{name:'m4_profile',value:'operador',url:origin,path:'/'});await navigate('/inventarios/contagem?id=2');check(await evaluate("!document.querySelector('main').textContent.includes('12.5000')"),'Operador cego');
  await send('Network.setCookie',{name:'m4_profile',value:'supervisor',url:origin,path:'/'});await navigate('/ajustes/detalhes?id=1');check(await evaluate("!!document.querySelector('[name=informacao]')&&!document.querySelector('[name=quantidade]')&&!document.querySelector('main').textContent.includes('12.5000')"),'Supervisor restrito com complemento');
  await send('Network.setCookie',{name:'m4_profile',value:'admin',url:origin,path:'/'});await navigate('/ajustes/detalhes?id=2');check(await evaluate("!document.querySelector('form[action*=decidir]')&&document.querySelector('main').textContent.includes('Outra pessoa')"),'Autoaprovação sem formulário');
  // Exercita POSTs reais somente na fixture persistente; resultados não imprimem tokens/formulários.
  const postForm=async(selector,changes={})=>{
    const form=await evaluate(`(()=>{const f=document.querySelector(${JSON.stringify(selector)});const data=new FormData(f);for(const [k,v] of Object.entries(${JSON.stringify(changes)}))data.set(k,v);return {url:f.action,body:new URLSearchParams(data).toString()}})()`);
    // Node fetch permite conferir o 303; o navegador devolve resposta opaca em redirect manual.
    return (await fetch(form.url,{method:'POST',body:form.body,headers:{'Content-Type':'application/x-www-form-urlencoded',Cookie:'m4_profile=admin'},redirect:'manual'})).status;
  };
  await navigate('/inventarios/contagem?id=2');check(await postForm('main form[action*=contagem]',{'contagens[2][quantidade]':'0','contagens[2][observacao]':'Fictício'})===303,'POST de contagem parcial');
  await navigate('/inventarios/encerrar?id=2');check(await postForm('main form',{'confirmar':'1'})===422,'Fechamento exige recontagem');
  await navigate('/inventarios/contagem?id=2');check(await postForm('main form[action*=contagem]',{'contagens[2][quantidade]':'0'})===303,'POST de recontagem');
  await navigate('/inventarios/encerrar?id=2');check(await postForm('main form',{'confirmar':'1'})===303,'POST de encerramento');
  await navigate('/ajustes/detalhes?id=1');check(await postForm('main form[action*=decidir]',{'confirmar':'1'})===303,'POST de aprovação com outro solicitante');
  await navigate('/ajustes/detalhes?id=1');check(await evaluate("document.querySelector('main').textContent.includes('Movimentação AJUSTE vinculada')&&!document.querySelector('form[action*=decidir]')"),'Decisão consolidada com vínculo');
  check(await(await fetch(base+'/inventarios/novo',{method:'POST',body:new URLSearchParams({_csrf:'invalido'})})).status===403,'CSRF negado por HTTP');
  check(await(await fetch(base+'/inventarios/divergencias',{headers:{Cookie:'m4_profile=supervisor'}})).status===403,'Escopo Supervisor nega divergência completa');
  check(await(await fetch(base+'/inventarios',{method:'POST'})).status===405,'Listagem não aceita POST');
  check(await(await fetch(base+'/inventarios/detalhes?id=99999')).status===404,'Inventário inexistente');
  const unavailable=await fetch(base+'/inventarios',{headers:{Cookie:'m4_profile=sem_estrutura'}});const unavailableHTML=await unavailable.text();check(unavailable.status===503&&unavailableHTML.includes('aguarda liberação')&&unavailableHTML.includes('/assets/css/app.css'),'M4 falha fechado com layout antes da migração');
  check(errors.length===0,'Sem exceções JS: '+errors.join(' / '));
  if(process.argv.includes('--capturar')){await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});await navigate('/inventarios/divergencias');const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:false});await writeFile(join(tmpdir(),'cogran-m4-revisao.png'),Buffer.from(shot.data,'base64'));}
  console.log('M4 Edge/HTTP/SQLite: '+checks+' verificações aprovadas em 1440/768/360px, POSTs isolados, RBAC, CSRF e escape.');
}finally{
  if(ws)ws.close();await stop(browser);await stop(server);const base=resolve(tmpdir()),target=resolve(directory);if(dirname(target)!==base||!target.startsWith(join(base,'cogran-m4-http-')))throw new Error('Diretório temporário inesperado.');await rm(target,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}
