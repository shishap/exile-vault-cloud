const $ = s => document.querySelector(s);
const el = (tag, props = {}, ...kids) => { const e = Object.assign(document.createElement(tag), props); e.append(...kids.filter(k => k !== null)); return e; };
let item = null, rows = [], seen = 0, busy = false;

async function api(action, body) {
  const r = await fetch('api.php?action=' + action, {method: body ? 'POST' : 'GET', headers: {'X-App': 'poe2', 'Content-Type': 'application/json'}, body: body ? JSON.stringify(body) : undefined});
  const j = await r.json();
  if (!r.ok) throw new Error(j.error || 'Error ' + r.status);
  return j;
}
const fail = e => { $('#msg').textContent = e.message; };

async function read(blob) {
  if (busy) return;
  busy = true;
  $('#msg').textContent = '';
  $('#result').hidden = false;
  $('#title').textContent = 'Reading…';
  $('#sub').textContent = ''; $('#stats').replaceChildren(); $('#price').replaceChildren(); $('#unknown').textContent = '';
  try {
    const image = await new Promise(done => { const f = new FileReader(); f.onload = () => done(f.result.split(',')[1]); f.readAsDataURL(blob); });
    const scan = await api('read', {image});
    seen = scan.id;
    show(scan.item);
  } catch (e) { $('#result').hidden = true; fail(e); }
  busy = false;
}

const minimum = value => {
  const factor = +$('#strict').value;
  const v = value * factor;
  return Math.abs(value) < 10 ? Math.floor(Math.abs(v)) * Math.sign(v) : Math.round(v);
};

function show(found, ready) {
  item = found;
  $('#result').hidden = false;
  $('#msg').textContent = '';
  $('#price').replaceChildren();
  $('#check').disabled = false;
  $('#title').textContent = [item.name, item.base || 'Unknown base'].filter(Boolean).join(' · ');
  $('#sub').textContent = [item.unique ? 'Unique – searched by its name; tick mods to require a roll' : '', item.ilvl ? 'Item level ' + item.ilvl : '', item.pdps ? 'Physical DPS ' + item.pdps : ''].filter(Boolean).join(' · ');
  // A unique is found by its name, its mods are only extra conditions
  const list = item.stats.map(s => ({...s, on: !s.rune && !item.unique && !(s.value === null && s.text.includes('#')),
    label: s.text + (s.rune ? '  (from a rune)' : '') + (s.value === null && s.text.includes('#') ? '  – number not read, type it and tick' : '')}));
  // Weapons are priced mostly by their damage
  if (item.pdps) list.unshift({pdps: true, value: item.pdps, on: false, label: 'Physical DPS'});
  rows = list;
  drawStats();
  $('#unknown').textContent = item.unknown.length ? 'Not recognised: ' + item.unknown.join(' | ') : '';
  // Price it right away; without a single stat or a unique name the result would mean nothing
  asked++;
  if (ready === null) $('#price').replaceChildren(el('div', {className: 'dim', textContent: 'Checking the price…'}));
  else if (ready) render(ready);
  else if (item.unique || rows.some(r => r.on)) price(true);
}

function drawStats() {
  $('#stats').replaceChildren(...rows.map(row => {
    row.min = row.value === null ? null : minimum(row.value);
    return el('label', {className: 'scan' + (row.on ? '' : ' off')},
      el('input', {type: 'checkbox', checked: row.on, onchange: e => { row.on = e.target.checked; e.target.parentElement.classList.toggle('off', !row.on); }}),
      el('span', {textContent: row.label}),
      el('b', {textContent: row.value === null ? '' : row.value}),
      el('input', {type: 'number', step: 'any', value: row.min ?? '', ariaLabel: `${row.label} limit`, oninput: e => row.min = e.target.value === '' ? null : +e.target.value}));
  }));
}

function search(spareWanted = +$('#match').value) {
  const stats = rows.filter(r => r.on && !r.pdps).map(r => ({id: r.id, text: r.text, off: false,
    // A negative roll ("reduced") is better the lower it is
    min: r.value === null || r.value >= 0 ? r.min : null, max: r.value < 0 ? r.min : null}));
  // Damage and other defining mods stay required when the match is loosened
  const isKey = s => /^Adds |to Level of|increased .*Damage|as Extra |Movement Speed|to Spirit/i.test(s.text);
  const must = stats.filter(isKey), rest = stats.filter(s => !isKey(s));
  const spare = Math.min(spareWanted, Math.max(0, rest.length - (must.length ? 0 : 1)));
  const filters = {};
  if (item.category) filters.type_filters = {category: {option: item.category}};
  const dps = rows.find(r => r.pdps && r.on);
  if (dps && dps.min) filters.equipment_filters = {pdps: {min: dps.min}};
  return {title: [item.name || item.base, 'scan'].filter(Boolean).join(' · '), league: $('#league').value, status: 'securable', name: item.unique ? item.name : '', type: item.unique ? item.base : '', filters,
    groups: !spare ? (stats.length ? [{type: 'and', stats}] : [])
      : [must.length ? {type: 'and', stats: must} : null, rest.length > spare ? {type: 'count', min: rest.length - spare, stats: rest} : null].filter(Boolean)};
}

let asked = 0; // a newer scan or click makes the older answer worthless
let waiting = 0; // hotkey scan whose price is still on its way

const money = m => el('span', {className: 'money', title: m.name}, m.amount + ' ', m.icon ? el('img', {src: m.icon, alt: m.name}) : m.name);

function render(check, loose) {
  if (check.error) { $('#price').replaceChildren(el('div', {className: 'bad', textContent: check.error})); return; }
  const shown = check.shown || [];
  $('#price').replaceChildren(...[
    shown.length ? el('div', {className: 'price'}, 'from ', money(shown[0]), ' ' + shown[0].name) : el('div', {className: 'price', textContent: 'no offers like this'}),
    check.usual ? el('div', {}, 'usually about ', money(check.usual)) : null,
    shown.length ? el('div', {className: 'dim'}, `${check.total} offers · cheapest: `, ...shown.map(money)) : el('div', {className: 'dim', textContent: 'Untick a stat or lower a limit.'}),
    loose || check.note ? el('div', {className: 'dim', textContent: loose || check.note}) : null,
    el('a', {className: 'btn', href: check.url, target: '_blank', rel: 'noopener', textContent: 'Open on trade ↗'})].filter(Boolean));
}

/** Prices the ticked stats. After a scan it also loosens the match until something is for sale. */
async function price(loosen) {
  const mine = ++asked;
  $('#check').disabled = true;
  $('#price').replaceChildren(el('div', {className: 'dim', textContent: 'Checking the price…'}));
  try {
    const count = rows.filter(r => r.on && !r.pdps).length;
    let spare = Math.min(+$('#match').value, Math.max(0, count - 1)), check;
    const first = spare;
    for (;;) {
      ({check} = await api('quick', search(spare)));
      if (mine !== asked) return;
      if (check.offers.length || !loosen || spare >= Math.min(2, count - 1)) break;
      spare = Math.max(0, Math.min(2, count - 1)); // straight to the loosest, to save searches
    }
    render(check, spare > first && check.offers.length ? 'Nothing has all ticked stats. Damage mods are kept, some of the others may be missing – only a rough figure.' : '');
  } catch (err) {
    if (mine !== asked) return;
    $('#price').replaceChildren(); fail(err);
  }
  $('#check').disabled = false;
}
$('#check').onclick = () => price(false);
$('#save').onclick = async e => {
  try { await api('save', search()); e.target.textContent = '✓ Saved in Shop'; setTimeout(() => e.target.textContent = '★ Save to Shop', 2500); }
  catch (err) { fail(err); }
};
$('#strict').onchange = drawStats;
// The hotkey prices in the same league as this page
const saveLeague = () => api('league', {league: $('#league').value}).catch(fail);
$('#league').onchange = e => { localStorage.setItem('league', e.target.value); saveLeague(); };

document.addEventListener('paste', e => {
  const picture = [...e.clipboardData.items].find(i => i.type.startsWith('image/'));
  if (picture) { e.preventDefault(); read(picture.getAsFile()); }
});
$('#file').onchange = e => { if (e.target.files[0]) read(e.target.files[0]); e.target.value = ''; };

$('#capture').onclick = async () => {
  try {
    const stream = await navigator.mediaDevices.getDisplayMedia({video: true, audio: false});
    const video = $('#video');
    video.srcObject = stream;
    await video.play();
    video.hidden = false; $('#grab').hidden = false;
    stream.getVideoTracks()[0].onended = () => { video.hidden = true; $('#grab').hidden = true; };
  } catch (e) { fail(new Error('The window was not shared.')); }
};
$('#grab').onclick = () => {
  const video = $('#video');
  const canvas = el('canvas', {width: video.videoWidth, height: video.videoHeight});
  canvas.getContext('2d').drawImage(video, 0, 0);
  canvas.toBlob(read, 'image/png');
};

// Results of the Alt+G hotkey appear by themselves
async function poll() {
  try {
    const scan = await api('scan');
    if (scan.id && scan.id !== seen && !busy) {
      const fresh = seen !== 0 || Date.now() / 1000 - scan.time < 30;
      seen = scan.id;
      if (fresh) { waiting = scan.hot && !scan.check ? scan.id : 0; show(scan.item, scan.hot ? scan.check || null : undefined); }
    } else if (scan.id === waiting && scan.check) {
      waiting = 0;
      render(scan.check);
    }
  } catch (e) { /* the server may be restarting */ }
  setTimeout(poll, 500);
}

(async () => {
  try {
    const w = await api('watch');
    $('#league').replaceChildren(...w.leagues.map(l => el('option', {textContent: l})));
    if (w.leagues.includes(localStorage.getItem('league'))) $('#league').value = localStorage.getItem('league');
    saveLeague();
    poll();
  } catch (e) { fail(e); }
})();
