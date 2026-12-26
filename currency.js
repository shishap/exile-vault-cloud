const $ = s => document.querySelector(s);
const el = (tag, props = {}, ...kids) => { const e = Object.assign(document.createElement(tag), props); e.append(...kids.filter(k => k !== null)); return e; };
let watch = [], types = {}, type = 'Currency', data = {};

async function api(url, body) {
  const r = await fetch('api.php?action=' + url, {method: body ? 'POST' : 'GET', headers: {'X-App': 'poe2', 'Content-Type': 'application/json'}, body: body ? JSON.stringify(body) : undefined});
  const j = await r.json();
  if (!r.ok) throw new Error(j.error || 'Error ' + r.status);
  return j;
}
const fail = e => { $('#msg').textContent = e.message; };
const league = () => $('#league').value;
const fmt = v => v >= 1000 ? Math.round(v).toLocaleString('en') : String(+v.toPrecision(3));
const price = (line, r, unit) => line.ex / r.units[unit];
const save = () => api('currency', {list: watch}).then(() => poe.checkSoon()).catch(fail);

async function load(t) {
  const r = await api(`rates&league=${encodeURIComponent(league())}&type=${t}`);
  data[t] = r;
  return r;
}

const change = line => el('span', {className: line.change >= 0 ? 'ok' : 'bad', textContent: line.change === null ? '' : `${line.change >= 0 ? '+' : ''}${Math.round(line.change)}%`});
// poe.ninja gives % change against a week ago; 100 + change draws the shape of the price
const chart = line => poe.spark(line.spark.filter(v => v !== null).map(v => 100 + v), {label: `${line.name}, last 7 days`});
const picture = line => el('img', {src: line.image, alt: '', loading: 'lazy', className: 'coin'});

function toggle(line, t) {
  const i = watch.findIndex(c => c.id === line.id && c.type === t);
  if (i >= 0) watch.splice(i, 1); else watch.push({type: t, id: line.id, below: null, above: null, unit: $('#unit').value});
  save(); drawFavs(); drawRows();
}

function drawFavs() {
  const cards = watch.map(c => {
    const r = data[c.type], line = r?.lines.find(l => l.id === c.id);
    if (!line) return el('div', {className: 'card dim', textContent: c.id + ': no rate in this league'});
    const limit = key => el('input', {type: 'number', step: 'any', min: 0, placeholder: 'alert ' + key, value: c[key] ?? '', ariaLabel: `${line.name} alert ${key}`,
      onchange: e => { c[key] = +e.target.value > 0 ? +e.target.value : null; poe.askNotify(); localStorage.removeItem(`hit-${c.id}-${key}-${c[key]}`); save(); }});
    const unit = el('select', {ariaLabel: 'Alert unit', onchange: e => { c.unit = e.target.value; save(); drawFavs(); }},
      ...['exalted', 'chaos', 'divine'].map(u => el('option', {value: u, textContent: u, selected: u === c.unit})));
    return el('div', {className: 'card'},
      el('div', {className: 'cardhead'}, picture(line), el('div', {}, el('b', {textContent: line.name}), el('div', {}, change(line))),
        el('button', {type: 'button', className: 'star on', title: 'Remove from my currencies', textContent: '★', onclick: () => toggle(line, c.type)})),
      el('div', {className: 'price', textContent: `${fmt(price(line, r, c.unit))} ${c.unit}`}),
      chart(line),
      el('div', {className: 'limits'}, limit('below'), limit('above'), unit));
  });
  $('#favs').replaceChildren(...(cards.length ? cards : [el('div', {className: 'dim', textContent: 'Click ☆ next to a currency below to pin it here.'})]));
}

function drawRows() {
  const r = data[type], unit = $('#unit').value;
  if (!r) return;
  const q = $('#find').value.toLowerCase();
  $('#rows').replaceChildren(...r.lines.filter(l => l.name.toLowerCase().includes(q)).sort((a, b) => b.ex - a.ex).map(line => {
    const on = watch.some(c => c.id === line.id && c.type === type);
    return el('tr', {},
      el('td', {}, el('button', {type: 'button', className: 'star' + (on ? ' on' : ''), title: on ? 'Remove from my currencies' : 'Add to my currencies', textContent: on ? '★' : '☆', onclick: () => toggle(line, type)})),
      el('td', {}, el('div', {className: 'cardhead'}, picture(line), el('span', {textContent: line.name}))),
      el('td', {className: 'num', textContent: `${fmt(price(line, r, unit))} ${unit}`}),
      el('td', {}, el('div', {className: 'trend'}, chart(line), change(line))));
  }));
  const ago = Math.round((Date.now() / 1000 - r.updated) / 60);
  $('#updated').textContent = `Updated ${ago < 1 ? 'just now' : ago + ' min ago'}` + (r.stale ? ' (poe.ninja did not answer, showing older rates)' : '');
}

async function refresh() {
  $('#msg').textContent = '';
  try {
    // Only the categories on screen: the open tab and those with a pinned currency
    for (const t of new Set([type, ...watch.map(c => c.type)])) await load(t);
    drawFavs(); drawRows();
  } catch (e) { fail(e); }
}

function drawTypes() {
  $('#types').replaceChildren(...Object.entries(types).map(([id, name]) => el('button', {type: 'button', className: id === type ? 'on' : '', textContent: name,
    onclick: async () => { type = id; drawTypes(); $('#rows').replaceChildren(); try { await load(id); drawRows(); } catch (e) { fail(e); } }})));
}

$('#find').oninput = drawRows;
$('#unit').onchange = e => { localStorage.setItem('unit', e.target.value); drawRows(); };
$('#league').onchange = () => { localStorage.setItem('league', league()); data = {}; refresh(); };

(async () => {
  try {
    const w = await api('watch');
    watch = w.currency; types = w.types;
    $('#league').replaceChildren(...w.leagues.map(l => el('option', {textContent: l})));
    if (w.leagues.includes(localStorage.getItem('league'))) $('#league').value = localStorage.getItem('league');
    $('#unit').value = localStorage.getItem('unit') || 'exalted';
    drawTypes();
    await refresh();
    // The server decides when rates are old enough to ask again
    setInterval(() => { if (!document.activeElement?.closest('#favs')) refresh(); }, 60000);
  } catch (e) { fail(e); }
})();
