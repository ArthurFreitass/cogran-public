// RF007: módulo real em contexto isolado; nenhum segredo ou armazenamento real.
import { readFile } from 'node:fs/promises';
import vm from 'node:vm';
const source=(await readFile(new URL('../../public/assets/js/modules/senha-provisoria.js',import.meta.url),'utf8')).replace('export function','function');
let checks=0;
const check=(ok,label)=>{if(!ok)throw new Error(label);checks++;};
function page(navigation='navigate') {
  const events={},field={type:'password',value:'valor-ficticio',defaultValue:'valor-ficticio',attribute:true,disabled:false,removeAttribute(name){if(name==='value')this.attribute=false;}};
  const button={disabled:false,pressed:'true',setAttribute(name,value){if(name==='aria-pressed')this.pressed=value;}};
  const status={textContent:'Aviso inicial'};
  const container={querySelectorAll:s=>s.includes('value')?[field]:[button],querySelector:()=>status};
  const forbidden=()=>{throw new Error('Não deve acessar armazenamento nem rede');};
  const context={document:{querySelectorAll:()=>[container]},addEventListener:(e,f)=>{events[e]=f;},performance:{getEntriesByType:()=>[{type:navigation}]},localStorage:new Proxy({},{get:forbidden}),sessionStorage:new Proxy({},{get:forbidden}),fetch:forbidden};
  vm.runInNewContext(source+'\niniciarSenhaProvisoria();',context);
  return {events,field,button,status};
}
const cleared=p=>!p.field.value&&!p.field.defaultValue&&!p.field.attribute&&p.field.disabled&&p.field.type==='password'&&p.button.disabled&&p.button.pressed==='false';
const first=page();first.events.pageshow({persisted:false});
check(first.field.value==='valor-ficticio'&&!first.field.disabled,'Resposta inicial disponível');
first.field.type='text';first.events.pagehide();
check(cleared(first),'Sair apaga valor, default, atributo e desativa revelação');
check(first.status.textContent.includes('não está mais disponível'),'Aviso acessível após descarte');
const back=page();back.events.pageshow({persisted:true});check(cleared(back),'BFCache/restauração não revela');
const reload=page('reload');reload.events.pageshow({persisted:false});check(cleared(reload),'Recarregar não mantém segredo no DOM');
reload.events.pagehide();reload.events.pageshow({persisted:true});check(cleared(reload),'Limpeza repetida idempotente');
const other=page();check(other.field.value==='valor-ficticio'&&cleared(first),'Contextos independentes sem compartilhar segredo');
console.log(`RF007 JavaScript: ${checks} verificações aprovadas; sem banco ou credenciais reais.`);
