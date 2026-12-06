const root = document.getElementById('wykres');
const rows = JSON.parse(root.dataset.rows);
const checked = key => root.querySelector(`[data-series="${key}"]`).checked;
const ns = 'http://www.w3.org/2000/svg';

function draw(id, data, series, unit) {
    const svg = document.getElementById(id);
    const active = series.filter(s => checked(s.key));

    svg.hidden = !active.length;
    svg.style.display = active.length ? 'block' : 'none';
    svg.replaceChildren();

    if (!active.length) return;

    function el(tag, attrs, text) {
        const node = document.createElementNS(ns, tag);

        Object.entries(attrs).forEach(([k,v]) => node.setAttribute(k,v));

        if (text !== undefined) node.textContent = text;

        svg.append(node);
        return node;
    }

    el('text',{x:45,y:16,fill:'currentColor'},unit);

    if (!data.length) {
        el('text',{x:45,y:100,fill:'currentColor'},'Brak pomiarów');
        return;
    }

    const sorted = [...data].sort((a,b)=>a.time-b.time);

    const first = sorted[0].time,
        last = sorted.at(-1).time;

    const max = Math.max(
        100,
        ...active.flatMap(s=>[
            ...sorted.map(r=>r[s.key]),
            ...(checked('normy')?s.refs:[])
        ])
    );

    const top = Math.ceil(max/20)*20;

    const x = t => first===last
        ? 330
        : 45+(t-first)/(last-first)*570;

    const y = v => 210-v/top*180;

    for(let i=0;i<=5;i++) {
        const v=top*i/5;

        el('line',{
            x1:45,
            x2:615,
            y1:y(v),
            y2:y(v),
            stroke:'currentColor',
            opacity:0.15
        });

        el('text',{
            x:40,
            y:y(v)+4,
            'text-anchor':'end',
            fill:'currentColor',
            'font-size':11
        },Math.round(v));
    }

    active.forEach(s=>{

        if(checked('normy')) s.refs.forEach(v=>{

            el('line',{
                x1:45,
                x2:615,
                y1:y(v),
                y2:y(v),
                stroke:s.color,
                'stroke-dasharray':'5 5'
            });

            el('text',{
                x:610,
                y:y(v)-4,
                'text-anchor':'end',
                fill:s.color,
                'font-size':11
            },v);
        });

        el('polyline',{
            points:sorted.map(r=>
                `${x(r.time)},${y(r[s.key])}`
            ).join(' '),
            fill:'none',
            stroke:s.color,
            'stroke-width':2
        });

        sorted.forEach(r=>{

            const dot=el('circle',{
                cx:x(r.time),
                cy:y(r[s.key]),
                r:3,
                fill:s.color
            });

            const title=document.createElementNS(ns,'title');

            title.textContent=`${r.data}: ${r[s.key]} ${unit}`;

            dot.append(title);
        });
    });

    el('text',{
        x:45,
        y:235,
        fill:'currentColor',
        'font-size':11
    },sorted[0].data);

    if(first!==last) el('text',{
        x:615,
        y:235,
        'text-anchor':'end',
        fill:'currentColor',
        'font-size':11
    },sorted.at(-1).data);
}

function render(){

    draw('chart-pressure',rows.cisnienie,[
        {
            key:'cisnienie_skurczowe',
            color:'#c43d3d',
            refs:[120]
        },
        {
            key:'cisnienie_rozkurczowe',
            color:'#3974c5',
            refs:[80]
        }
    ],'mmHg');

    draw('chart-pulse',rows.tetno,[
        {
            key:'tetno',
            color:'#16805b',
            refs:[60,100]
        }
    ],'bpm');
}

root.querySelectorAll('input').forEach(input=>
    input.addEventListener('change',render)
);

document.querySelectorAll('.delete-form').forEach(form=>
    form.addEventListener('submit',e=>{
        if(!confirm('Usunąć pomiar?')) e.preventDefault();
    })
);

render();
