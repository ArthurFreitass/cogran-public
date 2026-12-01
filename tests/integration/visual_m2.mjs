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
const profile = await mkdtemp(join(tmpdir(), 'cogran-m2-visual-'));
const errors = [];
let checks = 0, browser, server, ws;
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
  server = spawn(php, ['-S', '127.0.0.1:' + port, rf016 ? 'tests/integration/http_entradas_isolado.php' : 'tests/integration/http_m2_parte2_isolado.php'],
    { cwd: root, stdio: 'ignore', windowsHide: true });
  await until(async () => (await fetch(origin + (rf016 ? '/__health_m3' : '/__health'))).text().then(v => v === (rf016 ? 'm3-isolado' : 'm2-parte2-isolado')));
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
    if (msg.method === 'Log.entryAdded' && msg.params.entry.level === 'error') errors.push(msg.params.entry.text);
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
  await send('Page.enable'); await send('Runtime.enable'); await send('Log.enable');
  const widths = [[1440, 1000], [768, 1024], [360, 850]];
  if (rf016) {
    for (const [width,height] of widths) {
      await send('Emulation.setDeviceMetricsOverride',{width,height,deviceScaleFactor:1,mobile:false});
      for (const path of ['/movimentacoes','/movimentacoes/entrada?insumo_id=1','/movimentacoes/detalhes?id=2&cenario=registrada']) {
        await send('Page.navigate',{url:origin+'/cogran/public'+path});
        await until(async()=>await evaluate("document.readyState==='complete'&&!!document.querySelector('main h1')&&location.href==="+JSON.stringify(origin+'/cogran/public'+path)));
        await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');
        check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'RF016 sem overflow global');
        check(await evaluate("document.querySelector('aside a[aria-current=page]')?.getAttribute('href')==='/cogran/public/movimentacoes'"),'Menu RF016 ativo');
        if(path.includes('entrada?')) {
          for(const field of ['quantidade','documento','ocorrencia','fornecedor','custo_unitario'])
            check(await evaluate("!!document.querySelector('label[for="+field+"]')&&!!document.getElementById('"+field+"')"),'Campo rotulado '+field);
          check(await evaluate("document.getElementById('saldo-entrada').readOnly&&document.getElementById('unidade-entrada').readOnly"),'Saldo/unidade protegidos');
          check(await evaluate("document.querySelector('main form[method=post] button[type=submit]').getBoundingClientRect().height>=44"),'Botão acessível');
          check(await evaluate("!!document.querySelector('input#confirmar[required]')"),'Confirmação obrigatória');
        }
        if(path.includes('detalhes')) {
          for(const text of ['Quantidade','Documento','Operador (ID)','Saldo anterior','Saldo posterior','Ocorrência (Brasília)','Registro do servidor (Brasília)','Saldo atual derivado'])
            check(await evaluate("[...document.querySelectorAll('main dt')].some(x=>x.textContent==="+JSON.stringify(text)+")"),'Detalhe: '+text);
          check(await evaluate("document.querySelector('main [role=status]')?.textContent.includes('Base de cálculo ausente')"),'RF015 sem consumo fabricado');
        }
        if(width===360&&path.includes('entrada?')&&process.env.COGRAN_VISUAL_SCREENSHOT) {
          const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});
          await writeFile(process.env.COGRAN_VISUAL_SCREENSHOT,Buffer.from(shot.data,'base64'));
        }
      }
    }
    check(errors.length===0,'RF016 sem erros JS/HTTP na fixture: '+errors.join(' / '));
    console.log('RF016 visual: '+checks+' verificações aprovadas; Edge/SQLite isolado em 1440/768/360px.');
  } else {
  const pages = ['/insumos', '/insumos/consulta', '/insumos/detalhes?id=2', '/insumos/situacao?id=2'];
  const samples = [];
  for (const [width, height] of widths) {
    await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false });
    for (const inactive of [false, true]) for (const path of pages) {
      const route = path + (inactive ? (path.includes('?') ? '&' : '?') + 'cenario=inativo' : '');
      await send('Page.navigate', { url: origin + '/cogran/public' + route });
      await until(async () => await evaluate("document.readyState==='complete' && !!document.querySelector('main h1') && location.href===" + JSON.stringify(origin + '/cogran/public' + route)));
      // Aguarda as animações existentes antes de medir.
      await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');
      const result = await evaluate(`(() => {
        const labels=[];
        const walker=document.createTreeWalker(document.querySelector('main'),NodeFilter.SHOW_TEXT);
        while(walker.nextNode()) {
          const node=walker.currentNode;
          if(!node.parentElement.closest('td,.page-heading p'))continue;
          const pattern=/\\b(Ativo|Inativo)\\b/g; let match;
          while((match=pattern.exec(node.textContent))) {
            const range=document.createRange();range.setStart(node,match.index);range.setEnd(node,match.index+match[0].length);
            const rects=[...range.getClientRects()].filter(r=>r.width>0);
            labels.push({text:match[0],lines:new Set(rects.map(r=>Math.round(r.top))).size,
              width:range.getBoundingClientRect().width,clipped:node.parentElement.scrollWidth>node.parentElement.clientWidth+1});
          }
        }
        return {labels,overflow:document.documentElement.scrollWidth>innerWidth+1,
          title:document.querySelector('main h1').textContent,
          styles:!!document.querySelector('link[rel=stylesheet]')&&getComputedStyle(document.body).backgroundColor!=='rgba(0, 0, 0, 0)'};
      })()`);
      check(!result.overflow, 'Sem overflow global: ' + route + '/' + width);
      check(result.styles, 'CSS carregado');
      if (path.includes('/situacao')) {
        check(result.title === (inactive ? 'Reativar insumo' : 'Desativar insumo'), 'Situação corresponde ao estado');
      } else {
        check(result.labels.some(label => label.text === (inactive ? 'Inativo' : 'Ativo')), 'Estado esperado visível na tela');
      }
      for (const label of result.labels) {
        if (!diagnostic) check(label.lines === 1 && !label.clipped, 'Estado íntegro: ' + label.text + '/' + route + '/' + width);
      }
      samples.push({width,inactive,path,...result});
      if (width === 360 && inactive && path === '/insumos/consulta') {
        await evaluate("document.querySelector('.table-wrap').scrollLeft=document.querySelector('.table-wrap').scrollWidth");
        const shot = await send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: true });
        const output = process.env.COGRAN_VISUAL_SCREENSHOT;
        if (output) await writeFile(output, Buffer.from(shot.data, 'base64'));
      }
    }
  }
  if (diagnostic) console.log(JSON.stringify(samples));
  else {
    const observed = samples.flatMap(x=>x.labels.map(y=>y.text));
    check(observed.includes('Ativo') && observed.includes('Inativo'), 'Ambos os estados exercitados');
    check(errors.length === 0, 'Sem erros no console da fixture: ' + errors.join(' / '));
  }
  // Os cinco níveis usam a View real do badge; cenário adicional apenas SQLite.
  if (!diagnostic) {
    for (const [width,height] of widths) {
      await send('Emulation.setDeviceMetricsOverride', { width,height,deviceScaleFactor:1,mobile:false });
      await send('Page.navigate', { url: origin + '/cogran/public/insumos/consulta?cenario=rf015_visual' });
      await until(async () => await evaluate("document.readyState==='complete' && location.search==='?cenario=rf015_visual' && document.querySelectorAll('.badge[role=status]').length===5"));
      await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');
      const badges = await evaluate(`[...document.querySelectorAll('.badge[role=status]')].map(b=>({
        text:b.textContent.trim(),icon:b.querySelector('[aria-hidden=true]')?.textContent,
        color:getComputedStyle(b).color,background:getComputedStyle(b).backgroundColor,
        nowrap:getComputedStyle(b).whiteSpace==='nowrap',clipped:b.scrollWidth>b.clientWidth+1
      }))`);
      const luminance = color => {
        const values = color.match(/[\d.]+/g).slice(0,3).map(Number).map(v=>v/255).map(v=>v<=0.04045?v/12.92:((v+0.055)/1.055)**2.4);
        return values[0]*0.2126+values[1]*0.7152+values[2]*0.0722;
      };
      for (const label of ['Normal','Reposição','Crítico','Zerado / ruptura','Base de cálculo ausente']) {
        const badge=badges.find(b=>b.text.endsWith(label));
        check(!!badge,'Texto: '+label);check(!!badge.icon,'Ícone: '+label);
        check(badge.nowrap&&!badge.clipped,'Badge íntegro: '+label);
        const text=luminance(badge.color), background=luminance(badge.background);
        check((Math.max(text,background)+0.05)/(Math.min(text,background)+0.05)>=4.5,'Contraste textual do badge: '+label);
      }
      check(await evaluate('document.documentElement.scrollWidth<=innerWidth+1'),'RF015 sem overflow global');
    }
    check(errors.length===0,'Sem erros JS/HTTP ao apresentar RF015');
    console.log('Total visual M2/RF015: ' + checks + ' verificações aprovadas; sem dados reais.');
  }
  }
} finally {
  if (ws) ws.close();
  await stop(browser); await stop(server);
  // Apaga apenas o perfil temporário exclusivo criado por este teste.
  const base=resolve(tmpdir()), target=resolve(profile);
  if(dirname(target)!==base||!target.startsWith(join(base,'cogran-m2-visual-')))throw new Error('Perfil temporário fora do diretório esperado.');
  await rm(target,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}
