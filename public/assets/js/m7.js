// A apresentação do input date depende do navegador, mesmo com lang="pt-BR".
// O campo textual fixa a apresentação; somente o calendário nativo envia o ISO.
document.querySelectorAll('.m7-filters input[type="date"]').forEach(calendar=>{
 const label=calendar.labels[0],control=document.createElement('div');
 const display=document.createElement('input'),picker=document.createElement('span');
 const pickerLabel=document.createElement('label'),hint=document.createElement('span');
 control.className='m7-date-control';picker.className='m7-date-calendar';
 display.type='text';display.id=calendar.id+'-display';display.placeholder='DD/MM/AAAA';
 display.required=calendar.required;display.maxLength=10;display.autocomplete='off';
 display.spellcheck=false;display.setAttribute('aria-describedby',calendar.id+'-format');
 hint.id=calendar.id+'-format';hint.className='sr-only';
 hint.textContent='Formato: DD/MM/AAAA. Use o calendário ao lado para selecionar uma data.';
 pickerLabel.htmlFor=calendar.id;pickerLabel.className='sr-only';
 pickerLabel.textContent='Selecionar data: '+label.textContent;
 label.htmlFor=display.id;
 picker.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4m8-4v4M4 11h16"/></svg>';
 calendar.before(control);control.append(display,picker,pickerLabel,hint);picker.append(calendar);
 let lastCalendarValue=null;
 const fromCalendar=()=>{
  // Ignora change tardio ao sair do calendário após uma edição no campo textual.
  if(calendar.value===lastCalendarValue)return;
  lastCalendarValue=calendar.value;
  display.value=calendar.value?calendar.value.split('-').reverse().join('/'):'';
  display.setCustomValidity('');
 };
 const fromDisplay=()=>{
  const match=/^(\d{2})\/(\d{2})\/(\d{4})$/.exec(display.value);
  let iso='';
  if(match){
   const [,day,month,year]=match,d=Number(day),m=Number(month),y=Number(year);
   const leap=y%4===0&&(y%100!==0||y%400===0);
   const days=[31,leap?29:28,31,30,31,30,31,31,30,31,30,31];
   if(y>0&&m>=1&&m<=12&&d>=1&&d<=days[m-1])iso=year+'-'+month+'-'+day;
  }
  calendar.value=iso;
  lastCalendarValue=calendar.value;
  display.setCustomValidity(display.value&&!iso?'Informe uma data válida no formato DD/MM/AAAA.':'');
 };
 display.addEventListener('input',fromDisplay);display.addEventListener('change',fromDisplay);
 calendar.addEventListener('input',fromCalendar);calendar.addEventListener('change',fromCalendar);
 const openPicker=event=>{
  if(typeof calendar.showPicker!=='function')return; // Mantém a interação nativa como alternativa.
  try{calendar.showPicker();event.preventDefault();}catch{/* O controle nativo continua disponível. */}
 };
 calendar.addEventListener('click',openPicker);
 calendar.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' ')openPicker(event);});
 fromCalendar();display.defaultValue=display.value;
 calendar.form.addEventListener('reset',()=>{lastCalendarValue=calendar.defaultValue;display.setCustomValidity('');});
});

// SVG local: números usados apenas para coordenadas, nunca para cálculos de domínio.
const host=document.querySelector('[data-m7-charts]');
const payload=document.getElementById('m7-series');
if(host&&payload){
 const data=JSON.parse(payload.textContent),ns='http://www.w3.org/2000/svg';
 const make=(tag,attrs={},text)=>{const e=document.createElementNS(ns,tag);for(const [k,v] of Object.entries(attrs))e.setAttribute(k,String(v));if(text!==undefined)e.textContent=text;return e;};
 const number=v=>new Intl.NumberFormat('pt-BR',{maximumFractionDigits:4}).format(v);
 const draw=()=>{host.replaceChildren();const width=Math.max(260,Math.min(900,host.clientWidth));
 if(Object.keys(data).length>12){const p=document.createElement('p');p.textContent='Selecione um insumo ou categoria para exibir até 12 unidades no gráfico.';host.append(p);}
 else for(const [unit,values] of Object.entries(data)){
  const entries=Object.entries(values).sort(([a],[b])=>a.localeCompare(b));if(!entries.length)continue;
  const svg=make('svg',{viewBox:`0 0 ${width} 250`,role:'img','aria-label':`Consumo líquido em ${unit}; valores disponíveis na tabela`});
  svg.append(make('title',{},`Consumo líquido diário · ${unit}`));
  const pts=entries.map(([d,v])=>({date:d,t:Date.parse(d+'T00:00:00Z'),n:Number(v)}));
  const min=Math.min(0,...pts.map(p=>p.n)),max=Math.max(1,...pts.map(p=>p.n));
  const first=pts[0].t,last=Math.max(first+86400000,pts.at(-1).t);
  const x=t=>60+(t-first)/(last-first)*(width-80),y=v=>190-(v-min)/(max-min)*150;
  for(let i=0;i<4;i++){const v=min+(max-min)*i/3;svg.append(make('line',{x1:60,x2:width-20,y1:y(v),y2:y(v),class:'m7-chart-grid'}),make('text',{x:50,y:y(v)+4,'text-anchor':'end',class:'m7-axis'},new Intl.NumberFormat('pt-BR',{maximumFractionDigits:1,notation:Math.abs(v)>9999?'compact':'standard'}).format(v)));}
  svg.append(make('text',{x:70,y:20,class:'m7-chart-unit'},unit));
  let path='',previous=null;for(const p of pts){path+=(previous!==null&&p.t-previous<=86400000?'L':'M')+x(p.t)+' '+y(p.n)+' ';previous=p.t;}
  svg.append(make('path',{d:path,fill:'none',class:'m7-chart-line'}));
  const tickCount=width<420?3:5;const ticks=new Set(Array.from({length:tickCount},(_,i)=>Math.round(i*(pts.length-1)/(tickCount-1))));
  pts.forEach((p,i)=>{const dot=make('circle',{cx:x(p.t),cy:y(p.n),r:pts.length>100?2:4,class:'m7-chart-point'});dot.append(make('title',{},`${p.date.split('-').reverse().join('/')}: ${number(p.n)} ${unit}`));svg.append(dot);if(ticks.has(i))svg.append(make('text',{x:x(p.t),y:222,'text-anchor':'middle',class:'m7-axis'},p.date.slice(5).split('-').reverse().join('/')));});
  host.append(svg);
 }};
 draw();let oldWidth=host.clientWidth;new ResizeObserver(()=>{if(Math.abs(host.clientWidth-oldWidth)>1){oldWidth=host.clientWidth;draw();}}).observe(host);
}
