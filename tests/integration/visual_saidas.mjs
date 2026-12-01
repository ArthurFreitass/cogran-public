import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { mkdtemp, readFile, writeFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { createServer } from 'node:net';

// Somente Edge headless + servidor PHP fixture/SQLite. Nunca aponta para Apache/MariaDB.
const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const php = process.env.COGRAN_TEST_PHP || 'C:/xampp/php/php.exe';
const edge = process.env.COGRAN_TEST_EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const diagnostic = process.argv.includes('--diagnostico');
const rf016 = process.argv.includes('--rf016');
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
const profile = await mkdtemp(join(tmpdir(), 'cogran-saidas-visual-'));
const errors = [];
let checks = 0, expectedWarnings = 0, browser, server, ws;
const check = (condition, label) => { assert.ok(condition, label); checks++; };
async function until(operation) {
  for (let n = 0; n < 100; n++) {
    try { const value = await operation(); if (value) return value; } catch {}
    await pause(100);
  }
  throw new Error('Fixture ou navegador não iniciou.');
}
async function freePort() {
  const socket = createServer();
  await new Promise(resolve => socket.listen(0, '127.0.0.1', resolve));
  const port = socket.address().port;
  await new Promise(resolve => socket.close(resolve));
  return port;
}
async function stop(child) {
  if (!child || child.exitCode !== null) return;
  const ended = new Promise(resolve => child.once('exit', resolve));
  child.kill();
  await Promise.race([ended, pause(3000)]);
}
try {
  const port = await freePort();
  const origin = 'http://127.0.0.1:' + port;
  server = spawn(php, ['-S', '127.0.0.1:' + port, 'tests/integration/http_saidas_isolado.php'],
    { cwd: root, stdio: 'ignore', windowsHide: true });
  await until(async () => (await fetch(origin + '/__health_m3')).text().then(v => v === 'm3-isolado'));
  browser = spawn(edge, ['--headless=new', '--no-first-run', '--no-default-browser-check',
    '--disable-background-networking', '--disable-component-update', '--remote-debugging-port=0',
    '--user-data-dir=' + profile, 'about:blank'], { stdio: 'ignore', windowsHide: true });
  const debugPort = await until(async () => Number((await readFile(join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]));
  const target = await (await fetch('http://127.0.0.1:' + debugPort + '/json/new?about:blank', { method: 'PUT' })).json();
  ws = new WebSocket(target.webSocketDebuggerUrl);
  await new Promise((resolve, reject) => { ws.addEventListener('open', resolve, { once: true }); ws.addEventListener('error', reject, { once: true }); });
  let sequence = 0;
  const pending = new Map();
  ws.addEventListener('message', event => {
    const msg = JSON.parse(event.data);
    if (msg.id && pending.has(msg.id)) {
      const entry = pending.get(msg.id); pending.delete(msg.id); clearTimeout(entry.timeout);
      if (msg.error) entry.reject(new Error(msg.error.message)); else entry.resolve(msg.result);
    }
    if (msg.method === 'Runtime.exceptionThrown') errors.push('Exceção JS da fixture');
    if (msg.method === 'Log.entryAdded' && msg.params.entry.level === 'error' && msg.params.entry.source !== 'network') errors.push(msg.params.entry.text);
    if(msg.method==='Network.responseReceived'&&msg.params.response.status>=400){
      const response=msg.params.response;
      if(response.status===422&&response.url===origin+'/cogran/public/movimentacoes/saida?cenario=similar')expectedWarnings++;
      else errors.push('HTTP inesperado '+response.status+' '+response.url);
    }
  });
  const send = (method, params = {}) => new Promise((resolve, reject) => {
    const id = ++sequence;
    const timeout = setTimeout(() => { pending.delete(id); reject(new Error('CDP timeout: ' + method)); }, 10000);
    pending.set(id, { resolve, reject, timeout }); ws.send(JSON.stringify({ id, method, params }));
  });
  const evaluate = async expression => {
    const r = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
    if (r.exceptionDetails) throw new Error('Falha na avaliação visual.');
    return r.result.value;
  };
  await send('Page.enable'); await send('Runtime.enable'); await send('Log.enable'); await send('Network.enable');

  for(const [width,height] of [[1440,1000],[768,1024],[360,850]]) {
    await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
    for(const path of ['/movimentacoes/saida','/movimentacoes/saida?insumo_id=1','/movimentacoes/saida?insumo_id=1&cenario=sem_motivos','/movimentacoes/saida/detalhes?id=2&cenario=registrada','/movimentacoes/saida/detalhes?id=2&cenario=critica','/movimentacoes/saida/detalhes?id=2&cenario=zerada']) {
      const url=origin+'/cogran/public'+path;await send('Page.navigate',{url});
      await until(async()=>await evaluate("location.href==="+JSON.stringify(url)+"&&document.readyState==='complete'&&!!document.querySelector('main h1')"));
      await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');
      check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'RF017 sem overflow global '+width);
      check(await evaluate("document.querySelector('aside a[aria-current=page]')?.getAttribute('href')==='/cogran/public/movimentacoes/saida'"),'Menu SAIDA ativo');
      check(await evaluate("document.querySelector('.brand-symbol img').complete&&document.querySelector('.brand-symbol img').naturalWidth>0"),'Logo preservada');
      if(path.includes('?insumo_id=')) {
        for(const field of ['quantidade','motivo_movimentacao_id','documento','ocorrencia'])check(await evaluate("!!document.querySelector('label[for="+field+"]')&&document.getElementById('"+field+"').required"),'Campo obrigatório rotulado '+field);
        check(await evaluate("document.querySelector('#saldo-saida').readOnly&&!document.querySelector('#saldo-saida').name&&document.querySelector('#unidade-saida').readOnly"),'Saldo e unidade readonly');
        check(await evaluate("document.querySelector('main form[method=post]').action.endsWith('/movimentacoes/saida')"),'Formulário da saída');
        check(await evaluate("document.querySelector('main form[method=post] button[type=submit]').getBoundingClientRect().height>=44"),'Botão acessível');
        if(path.includes('sem_motivos'))check(await evaluate("document.querySelector('main form[method=post] button').disabled&&document.querySelector('main').innerText.includes('Não há motivos ativos de SAÍDA')"),'Catálogo ausente explícito');
        if(width===360&&!path.includes('sem_motivos')&&process.env.COGRAN_VISUAL_SCREENSHOT){const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});await writeFile(process.env.COGRAN_VISUAL_SCREENSHOT,Buffer.from(shot.data,'base64'));}
      }
      if(path.includes('/detalhes')) {
        for(const label of ['Tipo','Motivo','Documento','Quantidade','Saldo anterior','Saldo posterior','Operador (ID)'])check(await evaluate("[...document.querySelectorAll('main dt')].some(e=>e.textContent==="+JSON.stringify(label)+")"),'Detalhe rotulado '+label);
        check(await evaluate("document.querySelector('main h1').textContent==='Saída #2'"),'Título do lançamento');
        if(path.includes('critica'))check(await evaluate("document.querySelector('main [role=status]').textContent.includes('Crítico')"),'RF015 crítico após saída');
        if(path.includes('zerada'))check(await evaluate("document.querySelector('main [role=status]').textContent.includes('Zerado / ruptura')"),'RF015 ruptura após saldo exato');
      }
    }
    const url=origin+'/cogran/public/movimentacoes/saida?insumo_id=1&cenario=similar';await send('Page.navigate',{url});
    await until(async()=>await evaluate("location.href==="+JSON.stringify(url)+"&&document.readyState==='complete'&&!!document.querySelector('form[method=post]')"));
    await evaluate("(()=>{const f=document.querySelector('main form[method=post]');f.action+='?cenario=similar';f.querySelector('[name=quantidade]').value='1';f.querySelector('[name=motivo_movimentacao_id]').value='2';f.querySelector('[name=documento]').value='VISUAL-INTENCIONAL';f.querySelector('#confirmar').checked=true;f.requestSubmit();})()");
    await until(async()=>await evaluate("document.readyState==='complete'&&!!document.querySelector('[name=_duplicidade]')"));
    await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');
    check(await evaluate("document.querySelector('[role=alert]').textContent.includes('Possível saída duplicada')"),'Aviso visível');
    check(await evaluate("document.querySelector('#confirmar_semelhante').required&&document.querySelector('#justificativa_duplicidade').required"),'Confirmação e justificativa separadas');
    check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'Aviso responsivo');
  }
  check(expectedWarnings===3,'Três respostas 422 esperadas do aviso, uma por resolução');
  check(errors.length===0,'Sem erros JS/HTTP inesperados da fixture: '+errors.join(' / '));
  console.log('RF017 visual: '+checks+' verificações aprovadas; Edge/SQLite 1440/768/360px, sem banco principal.');
} finally {
  if (ws) ws.close();
  await stop(browser); await stop(server);
  // Apaga apenas o perfil temporário exclusivo criado por este teste.
  const base=resolve(tmpdir()), target=resolve(profile);
  if(dirname(target)!==base||!target.startsWith(join(base,'cogran-saidas-visual-')))throw new Error('Perfil temporário fora do diretório esperado.');
  await rm(target,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}
