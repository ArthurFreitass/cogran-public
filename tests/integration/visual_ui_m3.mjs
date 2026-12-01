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
const pause = ms => new Promise(resolve => setTimeout(resolve, ms));
const profile = await mkdtemp(join(tmpdir(), 'cogran-ui-m3-visual-'));
const errors = [];
const expectedResponses=new Map();
const seenResponses=[];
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
  server = spawn(php, ['-S', '127.0.0.1:' + port, 'tests/integration/http_ui_m3_isolado.php'],
    { cwd: root, stdio: 'ignore', windowsHide: true });
  await until(async () => (await fetch(origin + '/__health_ui_m3')).text().then(v => v === 'ui-m3-isolado'));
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
      if(expectedResponses.get(response.url)===response.status)seenResponses.push(response.status);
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
  const diagnosticOnly=process.argv.includes('--antes');
  const shots=await mkdtemp(join(tmpdir(),'cogran-ui-m3-evidencias-'));
  const samples=[];
  const cases=[
    ['/movimentacoes/perda','perda-vazia'],
    ['/movimentacoes/perda?insumo_id=1&cenario=normal','perda-ativa'],
    ['/movimentacoes/perda?insumo_id=2','perda-selecionada'],
    ['/movimentacoes/devolucao','devolucao-vazia'],
    ['/movimentacoes/devolucao?origem_id=2','devolucao-origem'],
    ['/movimentacoes/estorno','estorno-vazio'],
    ['/movimentacoes/estorno?origem_id=2','estorno-origem'],
    ['/movimentacoes/estorno?origem_id=99999999','estorno-inexistente'],
    ['/movimentacoes/consumo?insumo_id=1','consumo'],
    ['/movimentacoes/historico?cenario=muitos','historico'],
    ['/movimentacoes/historico?documento=INEXISTENTE','historico-vazio'],
    ['/movimentacoes/historico/detalhes?id=2&cenario=sucesso','detalhe'],
    ['/movimentacoes/entrada','entrada-vazia'],
    ['/movimentacoes/entrada?insumo_id=1','entrada'],
    ['/movimentacoes/saida','saida-vazia'],
    ['/movimentacoes/saida?insumo_id=1&cenario=sem_motivo','saida-bloqueada'],
    ['/movimentacoes/historico?perfil=operador&usuario_id=1','historico-proprias'],
    ['/movimentacoes/saida?insumo_id=1','saida'],
    ['/usuarios/novo','m1'],
    ['/insumos/novo','m2']
  ];
  const navigate=async path=>{
    const url=origin+'/cogran/public'+path;
    if(path==='/movimentacoes/estorno?origem_id=99999999')expectedResponses.set(url,404);
    await send('Page.navigate',{url});
    await until(async()=>await evaluate("location.href==="+JSON.stringify(url)+"&&document.readyState==='complete'&&!!document.querySelector('main h1')"));
    await evaluate('Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))');
  };
  for(const width of (diagnosticOnly?[1440,360]:[1440,1024,768,390,360,320])){
    await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});
    for(const [path,name] of cases){
      await navigate(path);
      const sample=await evaluate(`(()=>{
        const rect=x=>{const r=x.getBoundingClientRect();return {x:r.x,y:r.y,width:r.width,height:r.height,right:r.right,bottom:r.bottom}};
        const card=document.querySelector('main .user-form-card'),notice=card?.querySelector(':scope>.feedback');
        const controls=[...document.querySelectorAll('main .field input:not([type=hidden]):not([type=checkbox]),main .field select,main .field textarea')].map(el=>{
          const s=getComputedStyle(el),parent=el.closest('.input-wrap'),p=parent?getComputedStyle(parent):s;
          return {id:el.id,tag:el.tagName,type:el.type,rect:rect(el),font:s.fontSize,border:p.borderTopWidth,radius:p.borderTopLeftRadius,padding:p.paddingLeft,bg:p.backgroundColor,label:!!document.querySelector('label[for="'+el.id+'"]')};
        });
        return {overflow:document.documentElement.scrollWidth>innerWidth+1,title:document.querySelector('main h1').textContent,controls,
          noticeGap:notice&&card?rect(notice).y-rect(card).y:null,
          table:[...document.querySelectorAll('main table')].map(t=>({width:t.getBoundingClientRect().width,parentWidth:t.parentElement.clientWidth,overflow:getComputedStyle(t.parentElement).overflowX}))};
      })()`);
      samples.push({name,width,...sample});
      if(!diagnosticOnly){
        check(!sample.overflow,'Sem overflow '+name+'/'+width);
        check(await evaluate('document.getElementById("sidebar").scrollWidth<=document.getElementById("sidebar").clientWidth'),'Sidebar sem corte horizontal '+name+'/'+width);
        for(const control of sample.controls){
          check(control.label,'Label '+name+'/'+control.id);
          check(control.rect.height>=44,'Altura do controle '+name+'/'+control.id);
          check(parseFloat(control.border)>=1,'Borda aplicada '+name+'/'+control.id);
          check(parseFloat(control.radius)>=8,'Raio aplicado '+name+'/'+control.id);
          check(parseFloat(control.padding)>=12,'Padding aplicado '+name+'/'+control.id);
          check(parseFloat(control.font)>=14,'Tipografia '+name+'/'+control.id);
          check(control.rect.right<=width+1,'Controle dentro da viewport '+name+'/'+control.id);
        }
        if(sample.noticeGap!==null)check(sample.noticeGap>=20,'Respiro acima do aviso '+name+'/'+width);
      }
      if([1440,360].includes(width)&&['perda-selecionada','devolucao-vazia','devolucao-origem','estorno-origem','estorno-inexistente','consumo','historico'].includes(name)){
        const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:true});
        await writeFile(join(shots,(diagnosticOnly?'antes-':'depois-')+name+'-'+width+'.png'),Buffer.from(shot.data,'base64'));
      }
    }
  }
  if(!diagnosticOnly){
    const screenshot=async (name,fullPage=true)=>{
      const shot=await send('Page.captureScreenshot',{format:'png',captureBeyondViewport:fullPage});
      await writeFile(join(shots,name+'.png'),Buffer.from(shot.data,'base64'));
    };
    // Ícones diferentes e nomes acessíveis mesmo quando os textos estão recolhidos.
    await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
    await navigate('/movimentacoes/consumo?insumo_id=1');
    const contrast=await evaluate(`(()=>{
      const rgb=color=>color.trim().startsWith('#')?color.trim().slice(1).match(/../g).map(v=>parseInt(v,16)):color.match(/[\\d.]+/g).slice(0,3).map(Number);
      const luminance=color=>rgb(color).map(v=>{const c=v/255;return c<=.04045?c/12.92:((c+.055)/1.055)**2.4}).reduce((s,c,i)=>s+c*[.2126,.7152,.0722][i],0);
      const ratio=(a,b)=>{const x=luminance(a),y=luminance(b);return (Math.max(x,y)+.05)/(Math.min(x,y)+.05)};
      const background=el=>{for(let node=el;node;node=node.parentElement){const c=getComputedStyle(node).backgroundColor;if(c!=='rgba(0, 0, 0, 0)'&&c!=='transparent')return c}return 'rgb(255,255,255)'};
      const results=[];
      for(const [selector,label] of [['label[for=quantidade]','Label'],['#quantidade','Texto do campo'],['#m3-precisao-ajuda','Ajuda'],['main button.primary','Ação primária']]){const el=document.querySelector(selector);results.push({label,ratio:ratio(getComputedStyle(el).color,background(el)),minimum:4.5})}
      const input=document.getElementById('quantidade');
      results.push({label:'Borda do controle',ratio:ratio(getComputedStyle(input).borderTopColor,background(input)),minimum:3});
      results.push({label:'Foco sobre o card',ratio:ratio(getComputedStyle(input).getPropertyValue('--focus'),background(input.closest('.card'))),minimum:3});
      return results;
    })()`);
    for(const item of contrast)check(item.ratio>=item.minimum,'Contraste '+item.label+': '+item.ratio.toFixed(2));
    await writeFile(join(shots,'contrastes.json'),JSON.stringify(contrast,null,2));
    const nav=await evaluate("(()=>{const urls=['/movimentacoes','/movimentacoes/saida','/movimentacoes/perda','/movimentacoes/devolucao','/movimentacoes/consumo','/movimentacoes/estorno','/movimentacoes/historico'];return urls.map(url=>{const a=document.querySelector('aside a[href=\"/cogran/public'+url+'\"]');const svg=a?.querySelector('svg');return {url,label:a?.getAttribute('aria-label'),icon:svg?.dataset.icon,shape:svg?.innerHTML,hidden:svg?.getAttribute('aria-hidden'),focusable:svg?.getAttribute('focusable'),stroke:svg?.getAttribute('stroke-width'),box:svg?.getAttribute('viewBox')}})})()");
    check(nav.every(n=>n.label&&n.icon),'Nomes acessíveis e SVGs M3');
    check(new Set(nav.map(n=>n.shape)).size===7,'Sete funções, sete símbolos distintos');
    check(nav.every(n=>n.hidden==='true'&&n.focusable==='false'&&n.stroke==='1.6'&&n.box==='0 0 24 24'),'Uma família de SVGs decorativos');
    check(await evaluate("document.querySelector('aside a[aria-current=page]').getAttribute('href')==='/cogran/public/movimentacoes/consumo'"),'Consumo com estado ativo');
    await evaluate("document.querySelector('[data-sidebar-toggle]').click()");
    await pause(250);
    check(await evaluate("document.body.classList.contains('nav-collapsed')&&Math.round(document.querySelector('aside').getBoundingClientRect().width)===88"),'Sidebar recolhida 88px');
    check(await evaluate("[...document.querySelectorAll('aside .nav-label,aside .brand-label,.nav-heading')].every(el=>getComputedStyle(el).display==='none')&&document.querySelector('[data-sidebar-toggle]').getAttribute('aria-expanded')==='false'"),'Sidebar recolhida oculta textos e informa o estado');
    check(await evaluate("[...document.querySelectorAll('aside a.nav-item')].every(a=>!!a.getAttribute('aria-label'))"),'Links recolhidos têm nomes acessíveis');
    check(await evaluate("document.documentElement.scrollWidth<=innerWidth+1"),'Sidebar recolhida sem overflow');
    await screenshot('depois-sidebar-recolhida-1440',false);
    check(await evaluate("document.body.classList.contains('nav-collapsed')&&Math.round(document.querySelector('aside').getBoundingClientRect().width)===88"),'Captura preserva o estado recolhido');
    await evaluate("document.querySelector('[data-sidebar-toggle]').click()");
    await pause(250);

    for(const width of [1440,390,360,320]){
      await send('Emulation.setDeviceMetricsOverride',{width,height:1000,deviceScaleFactor:1,mobile:false});
      await navigate('/movimentacoes/perda?insumo_id=2');
      const blocked=await evaluate("(()=>{const b=document.querySelector('main form[method=post] button[type=submit]');return {disabled:b.disabled,cursor:getComputedStyle(b).cursor,description:document.getElementById(b.getAttribute('aria-describedby'))?.textContent}})()");
      check(blocked.disabled&&blocked.cursor==='not-allowed'&&blocked.description?.includes('Não há causas ativas'),'Bloqueio explicado e estilizado '+width);
      await navigate('/movimentacoes/entrada?insumo_id=1');
      check(await evaluate("(()=>{const i=document.getElementById('saldo-entrada');return i.readOnly&&!i.name&&getComputedStyle(i.closest('.input-wrap')).backgroundColor==='rgb(244, 246, 245)'})()"),'Saldo readonly distinto '+width);
      // Foco real por Tab a partir do main e carregamento da origem por teclado.
      await navigate('/movimentacoes/devolucao');
      await evaluate("document.querySelector('main').focus()");
      await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
      await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
      check(await evaluate("document.activeElement.id==='origem_id'&&parseFloat(getComputedStyle(document.activeElement).outlineWidth)>=2"),'Foco visível por teclado '+width);
      await evaluate("document.getElementById('origem_id').value='2'");
      await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
      await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
      check(await evaluate("document.activeElement.type==='submit'"),'Ordem de Tab após origem '+width);
      await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Enter',code:'Enter',windowsVirtualKeyCode:13,text:'\r',unmodifiedText:'\r'});
      await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Enter',code:'Enter',windowsVirtualKeyCode:13});
      await until(async()=>await evaluate("document.readyState==='complete'&&!!document.querySelector('main form[method=post]')"));
      check(await evaluate("document.querySelector('main').textContent.includes('Saldo devolvível')"),'Consulta da origem pelo teclado '+width);

      await navigate('/movimentacoes/historico?cenario=muitos');
      const table=await evaluate("(()=>{const r=document.querySelector('main .table-wrap');return {role:r.getAttribute('role'),tab:r.tabIndex,hint:!!document.getElementById(r.getAttribute('aria-describedby')),overflow:r.scrollWidth>r.clientWidth,allHeaders:[...r.querySelectorAll('th')].every(th=>th.scope==='col'),caption:!!r.querySelector('caption'),hidden:[...r.querySelectorAll('th,td')].some(el=>getComputedStyle(el).display==='none')}})()");
      check(table.role==='region'&&table.tab===0&&table.hint&&table.allHeaders&&table.caption&&!table.hidden,'Tabela semântica, focável e sem colunas escondidas '+width);
      if(table.overflow){
        await evaluate("document.querySelector('main .table-wrap').focus()");
        await send('Input.dispatchKeyEvent',{type:'keyDown',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});
        await send('Input.dispatchKeyEvent',{type:'keyUp',key:'ArrowRight',code:'ArrowRight',windowsVirtualKeyCode:39});
        await pause(150);
        check(await evaluate("document.querySelector('main .table-wrap').scrollLeft>0"),'Rolagem da tabela por teclado '+width);
      }
      // Reflow de mensagens e formulário com erro do servidor, somente na fixture.
      await navigate('/movimentacoes/perda?insumo_id=1&cenario=normal');
      await evaluate("document.querySelector('main form[method=post]').requestSubmit()");
      check(await evaluate("document.getElementById('quantidade').validity.valueMissing&&document.getElementById('quantidade').matches(':user-invalid')"),'Estado inválido nativo sem POST '+width);
      // Ler o estilo força a atualização; aguardar a transição antes de medir a cor final.
      await evaluate("getComputedStyle(document.getElementById('quantidade')).borderTopColor;Promise.all(document.getAnimations().map(a=>a.finished.catch(()=>{})))");
      check(await evaluate("getComputedStyle(document.getElementById('quantidade')).borderTopColor==='rgb(165, 40, 40)'"),'Estado inválido tem tratamento visual '+width);
      expectedResponses.set(origin+'/cogran/public/movimentacoes/perda?cenario=normal',422);
      await evaluate("(()=>{const f=document.querySelector('main form[method=post]');f.action+='?cenario=normal';f.querySelector('[name=quantidade]').value='abc';f.querySelector('[name=motivo_movimentacao_id]').value='3';f.querySelector('[name=documento]').value='REFERENCIA-FICTICIA';f.querySelector('[name=justificativa]').value='Justificativa fictícia com <texto> escapado';f.querySelector('#confirmar').checked=true;f.requestSubmit()})()");
      await until(async()=>await evaluate("document.readyState==='complete'&&!!document.getElementById('m3-form-error')"));
      check(await evaluate("document.querySelector('main form[method=post]').getAttribute('aria-describedby')==='m3-form-error'&&document.getElementById('quantidade').value==='abc'"),'Erro do servidor associado e dados preservados '+width);
      check(await evaluate("document.documentElement.scrollWidth<=innerWidth+1"),'Erro sem overflow '+width);
      if(width===360)await screenshot('depois-erro-360');

      await navigate('/movimentacoes/perda?insumo_id=1&cenario=similar');
      expectedResponses.set(origin+'/cogran/public/movimentacoes/perda?cenario=similar',422);
      await evaluate("(()=>{const f=document.querySelector('main form[method=post]');f.action+='?cenario=similar';f.querySelector('[name=quantidade]').value='1';f.querySelector('[name=motivo_movimentacao_id]').value='3';f.querySelector('[name=justificativa]').value='Nova perda fictícia';f.querySelector('#confirmar').checked=true;f.requestSubmit()})()");
      await until(async()=>await evaluate("document.readyState==='complete'&&!!document.querySelector('[name=_duplicidade]')"));
      check(await evaluate("document.getElementById('confirmar_semelhante').required&&document.querySelector('[name=_duplicidade]').value.length===64&&document.getElementById('justificativa_duplicidade').required"),'Aviso mantém confirmação e assinatura '+width);
      check(await evaluate("document.documentElement.scrollWidth<=innerWidth+1"),'Aviso semelhante sem overflow '+width);
      if(width===360)await screenshot('depois-semelhanca-360');
      if(width<=390){
        await evaluate("document.querySelector('[data-sidebar-toggle]').click()");
        await pause(250);
        check(await evaluate("document.body.classList.contains('nav-open')&&!document.getElementById('sidebar').inert&&document.getElementById('sidebar').getBoundingClientRect().right<=innerWidth"),'Menu móvel aberto dentro da viewport '+width);
        await evaluate("(()=>{const links=[...document.querySelectorAll('aside a,aside button')];links.at(-1).focus()})()");
        await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
        await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Tab',code:'Tab',windowsVirtualKeyCode:9});
        check(await evaluate("document.activeElement===document.querySelector('aside a')"),'Ciclo de foco do menu '+width);
        await send('Input.dispatchKeyEvent',{type:'keyDown',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
        await send('Input.dispatchKeyEvent',{type:'keyUp',key:'Escape',code:'Escape',windowsVirtualKeyCode:27});
        check(await evaluate("!document.body.classList.contains('nav-open')&&document.getElementById('sidebar').inert&&document.activeElement.hasAttribute('data-sidebar-toggle')"),'Escape fecha e devolve foco '+width);
      }
    }
    // Navegação real de filtros/paginação mantém a fixture, sem mudar links do produto.
    await send('Network.setCookie',{name:'ui_dataset',value:'muitos',url:origin,path:'/cogran/public'});
    await navigate('/movimentacoes/historico?tipo=ENTRADA');
    const next=await evaluate("document.querySelector('nav[aria-label=Paginação] a').href");
    check(new URL(next).searchParams.get('tipo')==='ENTRADA','Paginação preserva filtro');
    await send('Page.navigate',{url:next});
    await until(async()=>await evaluate("document.readyState==='complete'&&document.querySelector('nav[aria-label=Paginação]').textContent.includes('Página 2 de 2')"));
    check(await evaluate("document.querySelectorAll('main tbody tr').length===6"),'Segunda página com filtro aplicado');
    await send('Network.deleteCookies',{name:'ui_dataset',url:origin,path:'/cogran/public'});
    await navigate('/movimentacoes/historico?perfil=operador&usuario_id=1');
    check(await evaluate("document.getElementById('usuario_id').readOnly&&document.getElementById('usuario_id').value==='2'&&!document.querySelector('main').textContent.includes('Custo informativo')"),'PROPRIAS e omissão monetária preservados');
    check(await evaluate("!document.querySelector('aside a[href$=\"/movimentacoes/perda\"]')&&!document.querySelector('aside a[href$=\"/movimentacoes/consumo\"]')"),'Menu não amplia permissões');
    await navigate('/movimentacoes/historico?documento=INEXISTENTE');
    check(await evaluate("!!document.querySelector('.empty-state[role=status] h3')&&!document.querySelector('main table')"),'Estado vazio legível sem tabela quebrada');
    // Área de layout disponível equivalente a 200% em desktop de 1440px.
    await send('Emulation.setDeviceMetricsOverride',{width:720,height:900,deviceScaleFactor:2,mobile:false});
    await navigate('/movimentacoes/consumo?insumo_id=1');
    check(await evaluate("document.documentElement.scrollWidth<=innerWidth+1"),'Reflow em 720 CSS px / escala2');
    check(seenResponses.filter(x=>x===422).length===8,'Oito rejeições visuais esperadas, sem sucesso indevido');
    check(errors.length===0,'Sem erros JS/HTTP inesperados: '+errors.join(' / '));
  }

  await writeFile(join(shots,'medidas.json'),JSON.stringify(samples,null,2));
  console.log(JSON.stringify({mode:diagnosticOnly?'antes':'depois',checks,shots,errors,defects:diagnosticOnly?samples.filter(s=>s.noticeGap!==null&&s.noticeGap<20||s.controls.some(c=>parseFloat(c.radius)<8||parseFloat(c.padding)<12)).map(s=>({name:s.name,width:s.width,noticeGap:s.noticeGap,controls:s.controls.filter(c=>parseFloat(c.radius)<8||parseFloat(c.padding)<12).map(c=>({id:c.id,height:c.rect.height,radius:c.radius,padding:c.padding}))})):[]}));
} finally {
  if (ws) ws.close();
  await stop(browser); await stop(server);
  // Apaga apenas o perfil temporário exclusivo criado por este teste.
  const base=resolve(tmpdir()), target=resolve(profile);
  if(dirname(target)!==base||!target.startsWith(join(base,'cogran-ui-m3-visual-')))throw new Error('Perfil temporário fora do diretório esperado.');
  await rm(target,{recursive:true,force:true,maxRetries:5,retryDelay:200});
}
