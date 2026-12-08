document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', e => { if (!confirm(form.dataset.confirm)) e.preventDefault(); }));
document.querySelectorAll('[data-dialog]').forEach(b => b.addEventListener('click', () => document.getElementById(b.dataset.dialog).showModal()));
document.querySelectorAll('[data-close-dialog]').forEach(b => b.addEventListener('click', () => b.closest('dialog').close()));
const svg = document.getElementById('measurement-chart');
if (svg) {
    const rows = JSON.parse(svg.dataset.rows), goals = JSON.parse(svg.dataset.goals);
    const checks = [...document.querySelectorAll('[data-chart-series]')], goalCheck = document.getElementById('show-goals');
    const ns = 'http://www.w3.org/2000/svg';
    function draw() {
        svg.replaceChildren();
        const values = rows.flatMap(r => r.values).concat(Object.values(goals));
        const lo = Math.min(40, Math.floor(Math.min(...values)/20)*20), hi = Math.max(160, Math.ceil(Math.max(...values)/20)*20);
        const x = i => 45 + (rows.length === 1 ? 135 : i*270/(rows.length-1)), y = v => 245-(v-lo)*205/(hi-lo);
        function el(tag, attrs, text) { const n=document.createElementNS(ns,tag); Object.entries(attrs).forEach(([k,v])=>n.setAttribute(k,v)); if(text!==undefined)n.textContent=text; svg.append(n); return n; }
        for(let i=0;i<=5;i++){ const v=lo+(hi-lo)*i/5; el('line',{class:'grid',x1:45,x2:315,y1:y(v),y2:y(v)}); el('text',{class:'axis',x:8,y:y(v)+4},Math.round(v)); }
        el('text',{class:'axis',x:10,y:20},svg.dataset.kind==='tetno'?'ud./min':'mmHg');
        if(goalCheck.checked) Object.values(goals).forEach(v=>el('line',{class:'goal',x1:45,x2:315,y1:y(v),y2:y(v)}));
        checks.forEach((c,j)=>{ if(!c.checked)return; const cls=svg.dataset.kind==='tetno'?'pulse':j===0?'systolic':'diastolic'; el('polyline',{class:'series '+cls,points:rows.map((r,i)=>`${x(i)},${y(r.values[j])}`).join(' ')}); rows.forEach((r,i)=>{const dot=el('circle',{class:cls,cx:x(i),cy:y(r.values[j]),r:3,fill:'white'}); const t=document.createElementNS(ns,'title');t.textContent=r.date+': '+r.values[j];dot.append(t);}); });
        rows.forEach((r,i)=>{if(i%Math.max(1,Math.ceil(rows.length/4))===0)el('text',{class:'axis',x:x(i),y:270,'text-anchor':'middle'},r.date.slice(0,5));});
    }
    [...checks,goalCheck].forEach(c=>c.addEventListener('change',draw)); draw();
}
