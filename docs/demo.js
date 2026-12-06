const el = id => document.getElementById(id);
const events = [];
const alarmDays = [0,1,0,0,1,0,0,0];
let mode = 'open', countdown;
function add(day, hour, minute, type) { events.push({day,hour,minute,type}); }
for (const day of [5,6]) {
  for (let hour=9;hour<=13;hour++) {
    const entries = (hour===10 ? 10 : hour-7) + (day===5 ? 2 : 0);
    for(let i=0;i<entries;i++) add(day,hour,i*2,'IN');
    for(let i=0;i<entries-2;i++) add(day,hour,30+i,'OUT');
  }
}
function totals(list) {
  const ins = list.filter(e=>e.type==='IN').length;
  return [ins,list.length-ins];
}
function period(title,date,counts) {
  const bars = ['Entries','Exits'].map((label,i)=>'<div class="period-bar"><span>'+label+'</span><span class="track"><i class="'+(i?'departures':'arrivals')+'" style="width:'+100*counts[i]/Math.max(1,...counts)+'%"></i></span><strong>'+counts[i]+'</strong></div>').join('');
  return '<div><dt>Busiest '+title+'</dt><dd><strong>'+date+'</strong>'+bars+'</dd></div>';
}
function render() {
  const d=Number(el('day').value);
  const list=events.slice().sort((a,b)=>a.day-b.day || a.hour-b.hour || a.minute-b.minute);
  let inside=0;
  for(const e of list) {inside=Math.max(0,inside+(e.type==='IN'?1:-1)); e.inside=inside;}
  const filtered=list.filter(e=>e.day===d), counts=totals(filtered);
  const hours=Array.from(new Set(filtered.map(e=>e.hour)));
  const pairs=hours.map(h=>totals(filtered.filter(e=>e.hour===h)));
  const peak=Math.max(...pairs.map(p=>p[0])), peakIndex=pairs.findIndex(p=>p[0]===peak);
  const hour=h=>(h%12||12)+(h<12?' AM':' PM');
  el('stats').innerHTML=[['Total entries',counts[0],'Selected date'],['Total exits',counts[1],'Selected date'],['Currently inside',inside,'Latest recorded count'],['Peak hour',hour(hours[peakIndex])+' – '+hour(hours[peakIndex]+1),peak+' entries']].map(([name,value,note],i)=>'<div><dt>'+name+'</dt><dd class="'+(i===3?'peak-time':'')+'">'+value+'<small>'+note+'</small></dd></div>').join('');
  const days=[5,6].map(day=>totals(list.filter(e=>e.day===day)));
  const best=days[0][0]>days[1][0]?0:1;
  el('periods').innerHTML=period('day','Dec '+(best+5)+', 2026',days[best])+period('week','Nov 30 – Dec 6, 2026',totals(list))+period('month','December 2026',totals(list));
  const max=Math.max(...pairs.flat());
  el('bars').innerHTML=pairs.map((pair,i)=>'<div class="group">'+(i===peakIndex?'<b class="flag">Peak hour</b>':'')+pair.map((v,k)=>'<div class="bar '+(k?'EXIT':'ENTRY')+'" style="height:'+100*v/max+'%"><span>'+v+'</span></div>').join('')+'<small>'+hour(hours[i])+'</small></div>').join('');
  el('rows').innerHTML=filtered.slice(-8).reverse().map(e=>'<tr><td>'+String(e.hour).padStart(2,'0')+':'+String(e.minute).padStart(2,'0')+'</td><td>'+e.type+'</td><td>'+e.inside+'</td></tr>').join('');
  const start=d-6, daysShown=Array.from({length:7},(_,i)=>start+i);
  const hits=daysShown.map(n=>alarmDays[n+1]||0);
  el('week').innerHTML=daysShown.map((n,i)=>'<div class="alarm-day"><strong>'+hits[i]+'</strong><span class="alarm-track"><i style="height:'+100*hits[i]/Math.max(1,...hits)+'%"></i></span><time>'+(n<=0?'Nov '+(30+n):'Dec '+n)+'</time></div>').join('');
  el('alarm-count').textContent=hits.reduce((a,b)=>a+b,0)+' triggered in the seven days ending Dec '+d+'.';
}
for(const [id,type] of [['enter','IN'],['exit','OUT']]) el(id).onclick=()=>{
  const d=Number(el('day').value), minute=events.filter(e=>e.day===d && e.hour===14).length;
  add(d,14,Math.min(minute,59),type);render();
};
el('day').onchange=render;
el('arm').onclick=()=>{
  clearInterval(countdown);
  if(mode!=='open'){
    mode='open';el('arm').textContent='Arm demo';el('motion').disabled=true;
    el('mode').textContent='Disarmed · store open';
  } else {
    mode='arming';let left=30;el('arm').textContent='Disarm demo';el('mode').textContent='Exit countdown · 30 s';
    countdown=setInterval(()=>{left--;el('mode').textContent='Exit countdown · '+left+' s';
      if(left===0){clearInterval(countdown);mode='armed';el('motion').disabled=false;el('mode').textContent='Armed';}},1000);
  }
  for(const id of ['enter','exit']) el(id).disabled=mode!=='open';
};
el('motion').onclick=()=>{
  mode='alarm';alarmDays[Number(el('day').value)+1]++;el('mode').textContent='After-hours motion detected';el('motion').disabled=true;render();
};
render();
