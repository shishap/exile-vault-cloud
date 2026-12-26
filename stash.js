const $ = s => document.querySelector(s);
const el = (tag, props = {}, ...kids) => { const e = Object.assign(document.createElement(tag), props); e.append(...kids.filter(k => k !== null)); return e; };
let tabs = {}, history_ = {}, current = null, busy = false;
current = localStorage.getItem('stashTab');

async function api(action, body) {
  const r = await fetch('api.php?action=' + action, {method: body ? 'POST' : 'GET', headers: {'X-App': 'poe2', 'Content-Type': 'application/json'}, body: body ? JSON.stringify(body) : undefined});
  const j = await r.json();
  if (!r.ok) throw new Error(j.error || 'Error ' + r.status);
  return j;
}
const fail = e => { $('#msg').textContent = e.message; };

const round = v => Math.abs(v) >= 100 ? Math.round(v) : Math.round(v * 10) / 10;
const ex = scan => scan.rows.reduce((s, r) => s + r.total, 0);
// Divines at the rate of that day
const div = scan => scan.divine ? ex(scan) / scan.divine : 0;
const money = (value, divine) => divine && Math.abs(value) >= divine ? round(value / divine) + ' divine' : round(value) + ' ex';
const signed = (v, text) => el('span', {className: v > 0 ? 'good' : v < 0 ? 'bad' : 'dim', textContent: (v > 0 ? '+' : '') + text});
const when = t => new Date(t * 1000).toLocaleString('en-GB', {day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit'});
const scans = key => history_[key] || [];
const last = key => scans(key)[scans(key).length - 1];

function drawTiles() {
  let all = 0, before = 0;
  $('#tiles').replaceChildren(...Object.entries(tabs).map(([key, t]) => {
    const now = last(key), prev = scans(key)[scans(key).length - 2];
    if (now) { all += div(now); before += div(prev || now); }
    return el('button', {type: 'button', className: 'tab' + (key === current ? ' on' : ''), onclick: () => choose(key)},
      el('b', {textContent: t.name}),
      el('span', {textContent: now ? round(div(now)) + ' divine' : 'not added yet'}),
      prev ? signed(div(now) - div(prev), round(div(now) - div(prev))) : null);
  }));
  $('#total').replaceChildren(`Your stash: ${round(all)} divine `, Math.abs(all - before) >= 0.05 ? signed(all - before, round(all - before) + ' divine') : '');
}

function table(head, rows) {
  return el('table', {className: 'stash'}, el('tr', {}, ...head.map(t => el('th', {textContent: t}))),
    ...rows.map(cells => el('tr', {}, ...cells.map(c => el('td', {}, c)))));
}
const picture = r => r.crop ? el('img', {src: 'data:image/png;base64,' + r.crop, alt: ''}) : '';
const sumByItem = scan => scan.rows.reduce((map, r) => {
  const had = map.get(r.id) || {name: r.name, count: 0, total: 0, crop: r.crop};
  had.count += r.count; had.total += r.total;
  return map.set(r.id, had);
}, new Map());

function draw() {
  drawTiles();
  $('#panel').hidden = !current;
  const now = current && last(current), prev = current && scans(current)[scans(current).length - 2];
  $('#items').hidden = !now; $('#historybox').hidden = !now; $('#changes').hidden = !prev;
  if (!current) return;
  $('#tabname').textContent = tabs[current].name;
  if ($('#example').getAttribute('src') !== tabs[current].example) $('#example').src = tabs[current].example;
  $('#worth').textContent = now ? `${round(div(now))} divine (${Math.round(ex(now))} ex)` : '';
  if (!now) return;

  const row = r => [picture(r), r.name + (r.unsure ? ' ?' : ''), String(r.count), money(r.each, now.divine), el('b', {textContent: money(r.total, now.divine)}),
    r.change === null ? '–' : signed(r.change, Math.round(r.change) + '%')];
  const head = ['', 'Item', 'Count', 'Each', 'Together', '7 days'];
  $('#top').replaceChildren(table(head, [...now.rows].sort((a, b) => b.total - a.total).slice(0, 25).map(row)));
  $('#fast').replaceChildren(table(head, now.rows.filter(r => r.total >= 1 && r.volume).sort((a, b) => b.volume * b.each - a.volume * a.each).slice(0, 10).map(row)));

  if (prev) {
    const a = sumByItem(prev), b = sumByItem(now);
    const changed = [...new Set([...a.keys(), ...b.keys()])].map(id => {
      const was = a.get(id), is = b.get(id);
      return {item: is || was, was: was ? was.count : 0, is: is ? is.count : 0, value: (is ? is.total : 0) - (was ? was.total : 0)};
    }).filter(c => c.was !== c.is).sort((x, y) => Math.abs(y.value) - Math.abs(x.value));
    $('#diff').replaceChildren(
      el('p', {}, `${when(prev.time)}: ${round(div(prev))} divine → ${when(now.time)}: ${round(div(now))} divine  `, signed(div(now) - div(prev), round(div(now) - div(prev)) + ' divine')),
      changed.length ? table(['', 'Item', 'Before', 'Now', 'Count', 'Value'], changed.map(c => [picture(c.item), c.item.name, String(c.was), String(c.is),
        signed(c.is - c.was, String(c.is - c.was)), signed(c.value, money(c.value, now.divine))]))
        : el('p', {className: 'dim', textContent: 'The same stacks as before – only prices can differ.'}));
  }

  const list = scans(current);
  $('#history').replaceChildren(table(['When', 'Stacks', 'Divine', 'Change', ''], list.map((s, i) => [when(s.time), String(s.rows.length), round(div(s)) + '',
    i ? signed(div(s) - div(list[i - 1]), String(round(div(s) - div(list[i - 1])))) : '–',
    el('button', {type: 'button', className: 'sec', textContent: 'Delete', onclick: () => remove(s.time)})]).reverse()));
}

function choose(key) {
  current = key;
  localStorage.setItem('stashTab', key);
  $('#msg').textContent = '';
  draw();
}

async function add(file) {
  if (busy) return;
  busy = true;
  const tab = ''; // the server recognises it
  $('#msg').textContent = '';
  $('#done').textContent = '';
  $('#zone').textContent = 'Counting… about 10 seconds';
  try {
    const image = await new Promise(done => { const f = new FileReader(); f.onload = () => done(f.result.split(',')[1]); f.readAsDataURL(file); });
    const answer = await api('stash', {image, tab, league: $('#league').value});
    history_ = answer.history;
    current = answer.tab;
    localStorage.setItem('stashTab', current);
    draw();
    $('#done').textContent = `Saved under ${tabs[answer.tab].name}.`;
  } catch (e) { fail(e); }
  $('#zone').textContent = 'Ctrl+V — paste a screenshot of any stash tab';
  busy = false;
}

async function remove(time) {
  if (!confirm('Delete this screenshot from the history?')) return;
  try { history_ = (await api('stashdelete', {tab: current, time})).history; draw(); } catch (e) { fail(e); }
}

document.addEventListener('paste', e => {
  const item = [...e.clipboardData.items].find(i => i.type.startsWith('image/'));
  if (!item) return;
  e.preventDefault();
  add(item.getAsFile());
});
$('#file').onchange = async e => {
  const files = [...e.target.files];
  e.target.value = '';
  for (const f of files) await add(f);
};
$('#league').onchange = e => localStorage.setItem('league', e.target.value);

// Tabs added in the game with Num 1 show up without reloading
const newest = history => Math.max(0, ...Object.values(history).map(list => list.at(-1)?.time || 0));
setInterval(async () => {
  if (document.hidden || busy || !Object.keys(tabs).length) return;
  try {
    const d = await api('stashdata');
    if (newest(d.history) > newest(history_)) { history_ = d.history; draw(); }
  } catch { /* the server is off: try again later */ }
}, 5000);

(async () => {
  try {
    const d = await api('stashdata');
    tabs = d.tabs; history_ = d.history;
    if (!tabs[current]) current = null;
    $('#league').replaceChildren(...d.leagues.map(l => el('option', {textContent: l})));
    if (d.leagues.includes(localStorage.getItem('league'))) $('#league').value = localStorage.getItem('league');
    draw();
  } catch (e) { fail(e); }
})();