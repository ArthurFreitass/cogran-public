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
const directory=join(tmpdir(),'cogran-m5-http-'+randomBytes(16).toString('hex'));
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
  server=spawn(php,['-S','127.0.0.1:'+port,'tests/integration/http_m5_isolado.php'],{cwd:root,stdio:['ignore','ignore','pipe'],windowsHide:true,env:{...process.env,COGRAN_M5_FIXTURE_DB:join(directory,'fixture.sqlite')}});
  server.stderr.on('data',chunk=>{for(const line of chunk.toString().split('\n'))if(line.includes('COGRAN M4: falha interna'))errors.push(line.trim());});
  await until(async()=>(await fetch(origin+'/__health_m5')).text().then(v=>v==='m5-isolado'));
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
    for (const path of ['/consumo','/consumo/producao/nova','/consumo/producao?id=1','/consumo/producao?id=2','/consumo/producao?id=3','/consumo/parametros?id=1','/consumo/parametros/historico?id=1','/consumo/efetivo','/consumo/comparar','/consumo/comparar?insumo_id=1&fonte=INFORMADO_DIRETO&data_inicio=2026-11-20&data_fim=2026-11-20','/consumo/revisao']) {
      await navigate(path);
      check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Sem overflow '+path+'/'+width);
      check(await evaluate("!document.querySelector('main').textContent.includes('Operação não concluída')"),'View funcional '+path);
      check(await evaluate("!document.querySelector('main pre')&&window.m5Xss!==1"),'Sem JSON bruto/XSS '+path);
    }
    await navigate('/consumo');
    check(await evaluate("document.querySelector('main').textContent.includes('Últimos 200 registros, incluindo versões e propostas de correção.')"),'Whitespace real no texto/'+width);
    const parameterLinks = await evaluate(`(()=>{
      const a=document.querySelector('a[href$="/consumo/parametros?id=1"]');
      const b=document.querySelector('a[href$="/consumo/parametros/historico?id=1"]');
      if(!a||!b)return null;
      const x=a.getBoundingClientRect(),y=b.getBoundingClientRect(),s=getComputedStyle(a.parentElement);
      return {code:a.parentElement.querySelector('strong')?.textContent,
        href:a.getAttribute('href'),history:b.getAttribute('href'),wrap:s.flexWrap,
        gap:Math.abs(x.top-y.top)<1?y.left-x.right:y.top-x.bottom};
    })()`);
    check(parameterLinks?.gap>=8&&parameterLinks.wrap==='wrap','Links separados e com quebra responsiva/'+width);
    check(parameterLinks.code.includes(' · ')&&parameterLinks.href==='/cogran/public/consumo/parametros?id=1'&&parameterLinks.history==='/cogran/public/consumo/parametros/historico?id=1','Identificação e destinos preservados/'+width);
    await navigate('/consumo/producao?id=1');
    check(await evaluate("!!document.querySelector('form[action*=\"/confirmar?\"] input[type=checkbox][required]')"),'REGISTRADO oferece confirmação/'+width);
    await navigate('/consumo/producao?id=2');
    check(await evaluate("!document.querySelector('form[action*=\"/confirmar?\"]')&&!document.querySelector('form[action*=\"/reanalisar?\"]')"),'CONFIRMADO completo sem reconfirmação/'+width);
    const annul = await evaluate(`(()=>{
      const form=document.querySelector('form[action*="/anular?"]');form.closest('details').open=true;
      const t=form.querySelector('textarea'),r=t.getBoundingClientRect(),f=form.getBoundingClientRect(),s=getComputedStyle(t);
      const valid=t.reportValidity();t.focus();const focus=getComputedStyle(t);
      return {required:t.required,rows:t.rows,border:parseFloat(s.borderTopWidth),radius:parseFloat(s.borderTopLeftRadius),
        padding:parseFloat(s.paddingLeft),font:parseFloat(s.fontSize),height:r.height,width:r.width,
        fits:r.width<=f.width+1&&r.right<=innerWidth+1,focus:parseFloat(focus.outlineWidth),
        invalid:!valid&&t.matches(':invalid'),label:!!document.querySelector('label[for="'+t.id+'"]'),
        help:!!document.getElementById(t.getAttribute('aria-describedby'))};
    })()`);
    check(annul.required&&annul.rows>=5,'Justificativa obrigatória e tamanho de edição/'+width);
    check(annul.border>=1&&annul.radius>=4,'Borda e arredondamento/'+width);
    check(annul.padding>=10&&annul.font>=14,'Espaçamento e tipografia/'+width);
    check(annul.height>=80&&annul.width>200&&annul.fits,'Dimensões responsivas/'+width);
    check(annul.focus>=2&&annul.invalid,'Foco visível e validação/'+width);
    check(annul.label&&annul.help,'Label e orientação acessíveis/'+width);
    await navigate('/consumo/producao?id=3');
    check(await evaluate("!document.querySelector('form[action*=\"/confirmar?\"]')&&!!document.querySelector('form[action*=\"/reanalisar?\"]')"),'Pendência oferece reanálise separada/'+width);
    await navigate('/consumo/parametros?id=1');
    check(await evaluate("document.querySelector('#fator').parentElement.querySelector('small').textContent==='Até 6 casas decimais. Modelo C usa os fatores das faixas.'"),'Texto de ajuda exato/'+width);
    check(await evaluate("Array.from(document.querySelectorAll('select[name=base_quantidade_fixa] option:disabled')).length===2"),'DIA/EVENTO indisponíveis');
    await evaluate("document.querySelector('[data-m5-add-range]').click()");
    check(await evaluate("document.querySelectorAll('[data-m5-range]').length===4"),'Adicionar faixa sem IDs duplicados');
  }
  check(errors.length===0,'Sem exceções JS/servidor');
  console.log('M5 Edge/SQLite: '+checks+' verificações aprovadas em 1440/768/360px, sem dados reais.');
}finally{
  if(ws)ws.close();await stop(browser);await stop(server);const base=resolve(tmpdir()),target=resolve(directory);if(dirname(target)!==base||!target.startsWith(join(base,'cogran-m5-http-')))throw new Error('Diretório temporário inesperado.');await rm(target,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}
