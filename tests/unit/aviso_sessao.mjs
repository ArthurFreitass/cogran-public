// RF002: módulo real em contextos isolados; sem navegador, rede ou MariaDB.
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';
const source=(await readFile(new URL('../../public/assets/js/modules/sessao.js',import.meta.url),'utf8')).replace('export function','function');
let checks=0;
const check=(ok,label)=>{if(!ok)throw new Error(label);checks++;};
function tab() {
  const t={now:1000000,calls:[],events:{},remaining:90,reply:90,status:200,hidden:false,channelClosed:false};
  const message={textContent:'Salve seu trabalho.'},button={disabled:false,addEventListener:(_e,f)=>{t.click=f;}};
  const dialog={dataset:{remaining:'90',loginUrl:'/login',renewUrl:'/renovar',statusUrl:'/estado'},open:false,querySelector:s=>s.includes('message')?message:button,showModal(){this.open=true;},close(){this.open=false;}};
  const context={
    Date:{now:()=>t.now},Number,Promise,URLSearchParams,Error,AbortController,
    setTimeout:f=>{t.timeout=f;return 1;},clearTimeout:()=>{},
    document:{hidden:false,querySelector:s=>s.includes('session-warning')?dialog:{value:'csrf-fixture'},addEventListener:(e,f)=>{t.events[e]=f;},documentElement:{classList:{add:()=>{t.hidden=true;}}}},
    location:{replace:u=>{t.destination=u;},reload:()=>{t.reloaded=true;}},
    addEventListener:(e,f)=>{t.events[e]=f;},setInterval:f=>{t.tick=f;return 1;},clearInterval:()=>{t.cleared=true;},
    BroadcastChannel:class{constructor(){t.channel=this;}addEventListener(_e,f){this.receive=f;}postMessage(data){t.sent=data;}close(){t.channelClosed=true;}},
    fetch:async(url,options)=>{t.calls.push({url,options});if(t.hang)return new Promise((_resolve,reject)=>options.signal.addEventListener('abort',()=>reject(new Error('timeout'))));if(t.networkError)throw new Error('rede');return{ok:t.status===200,status:t.status,json:async()=>({sucesso:true,segundosRestantes:t.reply})};}
  };
  vm.runInNewContext(source+'\niniciarAvisoSessao();',context);
  return Object.assign(t,{dialog,message,button,context});
}
const settle=()=>new Promise(r=>setImmediate(r));
const a=tab();
check(!a.dialog.open&&a.calls.length===0,'Sem polling que renove');
a.now+=31000;a.reply=59;await a.tick();
check(a.dialog.open&&a.calls[0].url==='/estado'&&!a.calls[0].options.method,'Aviso consulta sem POST');
a.reply=1800;await a.click();
check(!a.dialog.open&&!a.button.disabled&&a.calls.at(-1).options.method==='POST'&&a.calls.at(-1).options.body.has('_csrf'),'Renovação POST/CSRF');
check(JSON.stringify(a.sent)==='{"tipo":"conferir"}','Broadcast sem segredo ou prazo autoritativo');
a.status=403;await a.click();
check(a.message.textContent.includes('Não foi possível renovar')&&!a.button.disabled,'Renovação inválida não concede tempo');
a.now+=1800000;a.status=401;await a.tick();
check(a.destination==='/login'&&a.hidden,'Expiração confirmada oculta/redireciona');
const b=tab();b.now+=90001;b.reply=1200;await b.tick();
check(!b.destination&&!b.dialog.open,'Outra aba renovou: prazo velho não causa logout');
check(b.calls.length===1&&!b.calls[0].options.method,'Verificação de outra aba não renova');
b.reply=50;b.channel.receive({data:{tipo:'conferir'}});await settle();
check(b.dialog.open,'Mensagem de outra aba confere com servidor');
check(b.calls.at(-1).url==='/estado','Mensagem não substitui autorização do servidor');
b.reply=900;b.events.visibilitychange();await settle();
check(!b.dialog.open,'Retorno à aba sincroniza validade');
b.status=401;b.events.visibilitychange();await settle();
check(b.destination==='/login','Logout/revogação em outra aba reconhecido ao retornar');
const c=tab();c.now+=90001;c.networkError=true;await c.tick();
check(c.destination==='/login'&&c.hidden,'Falha de banco/rede no prazo não concede acesso');
const d=tab();d.status=500;d.events.visibilitychange();await settle();
check(!d.destination&&d.message.textContent.includes('Não foi possível verificar'),'Falha transitória não inventa renovação');
d.now+=90001;await d.tick();check(d.destination==='/login','Prazo não prorrogado pela falha');
const e=tab();e.status=401;await e.click();check(e.destination==='/login','Renovação de sessão expirada recusada');
const f=tab();f.reply=0;f.now+=90001;await f.tick();check(f.destination==='/login','Limite absoluto/zero não aceita renovação');
f.events.pagehide();check(f.cleared&&f.hidden&&f.channelClosed,'Histórico oculto e canal encerrado');
f.events.pageshow({persisted:true});check(f.reloaded,'BFCache revalida no servidor');
const g=tab();g.now+=90001;g.hang=true;const pending=g.tick();g.timeout();await pending;
check(g.destination==='/login'&&g.hidden,'Rede sem resposta tem timeout e não mantém tela vencida');
console.log('RF002: '+checks+' verificações do aviso de sessão aprovadas.');
