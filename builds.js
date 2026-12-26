const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const STORE = 'poe2cmp';

function addOther(value = '') {
  const n = $('#others').children.length + 1;
  const d = document.createElement('div');
  d.innerHTML = `<label>Build to compare ${n}</label><textarea class="other" placeholder="PoB code"></textarea>`;
  d.querySelector('textarea').value = value;
  $('#others').append(d);
}

async function decode(input) {
  let s = input.trim();
  if (s.startsWith('<')) return s;
  const link = s.match(/^https?:\/\/pobb\.in\/([\w-]+)/);
  if (link) {
    try {
      const r = await fetch(`https://pobb.in/${link[1]}/raw`);
      if (!r.ok) throw 0;
      s = (await r.text()).trim();
    } catch { throw new Error('Could not download from pobb.in. Paste the PoB code instead of the link.'); }
  }
  const b64 = s.replace(/\s/g, '').replace(/-/g, '+').replace(/_/g, '/');
  const bytes = Uint8Array.from(atob(b64), c => c.charCodeAt(0));
  const stream = new Blob([bytes]).stream().pipeThrough(new DecompressionStream('deflate'));
  return await new Response(stream).text();
}

function parseItem(text) {
  const lines = text.split('\n').map(l => l.trim()).filter(Boolean);
  const rarity = (lines[0] || '').replace('Rarity: ', '');
  const name = lines[1] || '';
  const base = lines[2] && !lines[2].includes(':') ? lines[2] : '';
  const variant = (text.match(/Selected Variant: (\d+)/) || [])[1];
  let start = lines.findIndex(l => l.startsWith('Implicits:'));
  start = start < 0 ? 3 : start + 1;
  const mods = [], anoints = [];
  for (const raw of lines.slice(start)) {
    const v = raw.match(/\{variant:([\d,]+)\}/);
    if (v && variant && !v[1].split(',').includes(variant)) continue;
    const line = raw.replace(/\{[^}]*\}/g, '').trim();
    if (!line || line === 'Corrupted' || line.startsWith('Bonded:') || /^[A-Za-z ]+:/.test(line)) continue;
    const a = line.match(/^Allocates (.+)/);
    if (a) anoints.push(a[1]); else mods.push(line);
  }
  return {rarity, name, base, mods, anoints};
}

function parseBuild(xml, label) {
  const doc = new DOMParser().parseFromString(xml, 'text/xml');
  const root = doc.documentElement;
  if (!root.nodeName.startsWith('PathOfBuilding')) throw new Error(label + ': this does not look like a Path of Building code.');
  if (root.nodeName !== 'PathOfBuilding2') throw new Error(label + ': this is a PoE 1 build, and the app supports PoE 2.');
  const q = (el, s) => [...el.querySelectorAll(s)];
  const build = root.querySelector('Build');
  const stats = {};
  q(build, 'PlayerStat').forEach(e => stats[e.getAttribute('stat')] = +e.getAttribute('value'));

  const skillsEl = root.querySelector('Skills');
  const sets = q(skillsEl, 'SkillSet');
  const set = sets.find(s => s.getAttribute('id') === skillsEl.getAttribute('activeSkillSet')) || sets[0] || skillsEl;
  const groups = q(set, 'Skill').map(s => ({
    enabled: s.getAttribute('enabled') !== 'false',
    gems: q(s, 'Gem').filter(g => g.getAttribute('enabled') !== 'false').map(g => g.getAttribute('nameSpec')).filter(Boolean)
  }));
  const main = groups[(+build.getAttribute('mainSocketGroup') || 1) - 1];

  const itemsEl = root.querySelector('Items');
  const byId = {};
  q(itemsEl, 'Item').forEach(i => byId[i.getAttribute('id')] = parseItem([...i.childNodes].filter(n => n.nodeType === 3).map(n => n.textContent).join('\n')));
  const itemSets = q(itemsEl, 'ItemSet');
  const itemSet = itemSets.find(s => s.getAttribute('id') === itemsEl.getAttribute('activeItemSet')) || itemSets[0];
  const slots = {};
  if (itemSet) q(itemSet, 'Slot').forEach(s => { const it = byId[s.getAttribute('itemId')]; if (it) slots[s.getAttribute('name')] = it; });

  const treeEl = root.querySelector('Tree');
  const specs = q(treeEl, 'Spec');
  const spec = specs[(+treeEl.getAttribute('activeSpec') || 1) - 1] || specs[0];
  const ids = a => new Set((a || '').split(',').filter(Boolean));
  const nodes = ids(spec.getAttribute('nodes'));
  const weaponNodes = new Set();
  q(spec, 'WeaponSet1, WeaponSet2').forEach(w => ids(w.getAttribute('nodes')).forEach(i => weaponNodes.add(i)));
  const jewels = q(spec, 'Socket').map(s => byId[s.getAttribute('itemId')]).filter(Boolean);

  const unticked = q(root, 'Config Input').filter(i => i.getAttribute('name').startsWith('quest') && i.getAttribute('boolean') === 'false').length;

  return {label, stats, groups, main, slots, jewels, nodes, weaponNodes, unticked,
    cls: build.getAttribute('className'), asc: build.getAttribute('ascendClassName'),
    level: build.getAttribute('level'), treeVersion: spec.getAttribute('treeVersion')};
}

const treeCache = {};
async function loadTree(ver) {
  if (!/^\d+_\d+$/.test(ver)) throw new Error('Unknown tree version: ' + ver);
  if (treeCache[ver]) return treeCache[ver];
  const r = await fetch(`https://raw.githubusercontent.com/PathOfBuildingCommunity/PathOfBuilding-PoE2/dev/src/TreeData/${ver}/tree.json`);
  if (!r.ok) throw new Error('No tree data for ' + ver);
  const nodes = (await r.json()).nodes;
  const adj = {};
  const link = (a, b) => (adj[a] ||= new Set()).add(b);
  for (const [id, n] of Object.entries(nodes))
    for (const c of n.connections || []) { link(id, String(c.id)); link(String(c.id), id); }
  return treeCache[ver] = {nodes, adj};
}

const blocked = n => !n || n.ascendancyName || n.classesStart;
function pathsFrom(tree, mine) {
  const dist = new Map(), prev = new Map(), queue = [];
  mine.forEach(i => { if (tree.nodes[i] && !tree.nodes[i].ascendancyName) { dist.set(i, 0); queue.push(i); } });
  for (let h = 0; h < queue.length; h++) {
    const u = queue[h];
    for (const v of tree.adj[u] || []) {
      if (dist.has(v) || blocked(tree.nodes[v])) continue;
      dist.set(v, dist.get(u) + 1); prev.set(v, u); queue.push(v);
    }
  }
  return {dist, prev};
}

const key = m => m.replace(/\d+(\.\d+)?/g, '#').replace(/[+-]#/g, '#');
const firstNum = m => { const x = m.match(/\d+(\.\d+)?/); return x ? +x[0] : null; };
const median = a => { if (!a.length) return null; a = [...a].sort((x, y) => x - y); return a[Math.floor((a.length - 1) / 2)]; };
const OFFENCE = /^(?!.*(thorns|damage taken|of damage taken)).*(damage|level of all|ignite|ailment|flammab|wither|penetrat|attack speed|cast speed|critical|accuracy)/i;
const GRANTED = /^(Grants Skill|Used when|Has \d+ Charm)/;

function slotList(b) {
  const out = {};
  for (const [k, v] of Object.entries(b.slots)) if (!/Swap|Flask|Charm/.test(k)) out[k.replace(/^Ring \d/, 'Ring')] ||= [], out[k.replace(/^Ring \d/, 'Ring')].push(v);
  if (b.jewels.length) out['Jewels'] = b.jewels;
  return out;
}

// How many of the other builds have each mod in a slot
function popular(others, slot) {
  const map = new Map();
  others.forEach((o, i) => (slotList(o)[slot] || []).forEach(it => it.mods.forEach(m => {
    if (GRANTED.test(m)) return;
    const k = key(m);
    const e = map.get(k) || {builds: new Set(), values: [], text: m};
    e.builds.add(i); const n = firstNum(m); if (n !== null) e.values.push(n);
    map.set(k, e);
  })));
  return map;
}

const itemHtml = it => `<div class="box"><b>${esc(it.name)}</b> <span class="dim">${esc(it.base)}</span>
  ${it.anoints.map(a => `<div class="ok">Anoint: ${esc(a)}</div>`).join('')}
  <ul>${it.mods.map(m => `<li>${esc(m)}</li>`).join('')}</ul></div>`;

function report(mine, others, tree) {
  const n = others.length, html = [], todo = [];
  const add = (score, text) => todo.push({score, text});

  // Warnings about own build
  const s = mine.stats;
  if (mine.unticked) add(100, `Quest rewards are unticked in your PoB (${mine.unticked}). Tick the finished ones in Configuration and generate the code again.`);
  if (s.SpiritUnreserved < 0) add(95, `PoB shows Spirit ${esc(s.SpiritUnreserved)}. Check reservations (is a skill counted twice?).`);
  for (const [k, nm] of [['FireResist','Fire'],['ColdResist','Cold'],['LightningResist','Lightning']])
    if (s[k] < 75) add(90, `${nm} res ${s[k]}% – below 75%.`);

  const mismatch = others.filter(o => o.asc !== mine.asc || o.main?.gems[0] !== mine.main?.gems[0]);
  if (mismatch.length) html.push(`<section><b class="bad">Note:</b> ${mismatch.map(o => esc(o.label)).join(', ')} has a different ascendancy or main skill. The comparison may mislead.</section>`);

  // Overview
  const rows = [['Class', b => b.asc || b.cls], ['Level', b => b.level], ['Main skill', b => b.main?.gems[0] || '?'],
    ['Life', b => b.stats.Life], ['Energy Shield', b => b.stats.EnergyShield], ['EHP (PoB)', b => Math.round(b.stats.TotalEHP || 0)],
    ['DPS (PoB)', b => Math.round(b.stats.CombinedDPS || 0)], ['Fire / Cold / Light', b => `${b.stats.FireResist} / ${b.stats.ColdResist} / ${b.stats.LightningResist}`]];
  const all = [mine, ...others];
  html.push(`<section><h2>Overview</h2><div class="scroll"><table><tr><th></th>${all.map(b => `<th>${esc(b.label)}</th>`).join('')}</tr>
    ${rows.map(([t, f]) => `<tr><td class="dim">${t}</td>${all.map(b => `<td>${esc(f(b))}</td>`).join('')}</tr>`).join('')}</table></div>
    <p class="dim">PoB DPS depends on the Configuration settings and the selected skill. Do not compare it directly between builds or with in-game numbers.</p></section>`);

  // Gear
  const mySlots = slotList(mine);
  const slotNames = [...new Set([mySlots, ...others.map(slotList)].flatMap(Object.keys))];
  let gear = '';
  for (const slot of slotNames) {
    const my = mySlots[slot] || [];
    const myKeys = new Set(my.flatMap(i => i.mods.map(key)));
    const pop = [...popular(others, slot).entries()].sort((a, b) => b[1].builds.size - a[1].builds.size);
    const missing = pop.filter(([k]) => !myKeys.has(k));
    const higher = pop.filter(([k, e]) => {
      if (!myKeys.has(k)) return false;
      const mv = Math.max(...my.flatMap(i => i.mods.filter(m => key(m) === k).map(firstNum)));
      return median(e.values) > mv * 1.15;
    });
    const row = ([k, e]) => `<li>${OFFENCE.test(e.text) ? '⚔️ ' : ''}${esc(k)} <span class="dim">– ${e.builds.size}/${n}${e.values.length ? ', typically ' + median(e.values) : ''}</span></li>`;
    const theirs = others.flatMap(o => (slotList(o)[slot] || []).map(it => `<div><div class="dim">${esc(o.label)}</div>${itemHtml(it)}</div>`));
    gear += `<h3>${esc(slot)}</h3>
      ${missing.length ? `<div>Others have it, you do not:</div><ul>${missing.slice(0, 8).map(row).join('')}</ul>` : ''}
      ${higher.length ? `<div>You have it, but others roll higher (value = first number in the mod):</div><ul>${higher.map(row).join('')}</ul>` : ''}
      <details><summary>Show items side by side</summary><div class="cols"><div><div class="ok">Yours</div>${my.map(itemHtml).join('') || '<div class="dim">none</div>'}</div>${theirs.join('')}</div></details>`;
    for (const [k, e] of missing) if (OFFENCE.test(e.text) && e.builds.size >= Math.ceil(n / 2))
      add(40 + 20 * e.builds.size / n, `${esc(slot)}: consider the mod "${esc(k)}" (${e.builds.size}/${n} builds).`);
  }
  html.push(`<section><h2>Gear</h2><div class="dim">⚔️ = offensive mod. "2/3" = 2 of the 3 compared builds have it.</div>${gear}</section>`);

  // Anoint
  const anointsOf = b => Object.values(b.slots).flatMap(i => i.anoints);
  if (!anointsOf(mine).length) add(80, 'Your amulet has no anoint.' + (others.flatMap(anointsOf).length ? ` Others use: ${esc([...new Set(others.flatMap(anointsOf))].join(', '))}.` : ''));

  // Gems
  const supportsOf = b => new Set(b.groups.filter(g => g.enabled && g.gems[0] === mine.main?.gems[0]).flatMap(g => g.gems.slice(1)));
  const skillsOf = b => new Set(b.groups.filter(g => g.enabled).map(g => g.gems[0]).filter(Boolean));
  const count = (f, have) => {
    const m = new Map();
    others.forEach(o => f(o).forEach(g => { if (!have.has(g)) m.set(g, (m.get(g) || 0) + 1); }));
    return [...m].sort((a, b) => b[1] - a[1]);
  };
  const supports = count(supportsOf, supportsOf(mine)), skills = count(skillsOf, skillsOf(mine));
  const list = a => a.length ? `<ul>${a.map(([g, c]) => `<li>${esc(g)} <span class="dim">– ${c}/${n}</span></li>`).join('')}</ul>` : '<div class="dim">No differences.</div>';
  html.push(`<section><h2>Gems</h2><h3>Supports for ${esc(mine.main?.gems[0])} that you do not have</h3>${list(supports)}
    <h3>Skills you do not use</h3>${list(skills)}</section>`);
  supports.filter(([, c]) => c >= Math.ceil(n / 2)).forEach(([g, c]) => add(45, `Check the support "${esc(g)}" in ${esc(mine.main?.gems[0])} (${c}/${n}).`));

  // Tree
  if (tree) {
    const {dist, prev} = pathsFrom(tree, mine.nodes);
    const info = id => tree.nodes[id];
    const useful = id => info(id) && !info(id).ascendancyName && !info(id).classesStart && info(id).name !== 'Attribute';
    const want = new Map();
    others.forEach(o => o.nodes.forEach(id => { if (!mine.nodes.has(id) && useful(id)) want.set(id, (want.get(id) || 0) + 1); }));
    const cand = [...want].filter(([id]) => info(id).isNotable || info(id).isKeystone)
      .map(([id, c]) => ({id, c, d: dist.get(id) ?? Infinity})).sort((a, b) => b.c - a.c || a.d - b.d);
    const path = id => { const p = []; while (prev.has(id)) { p.unshift(info(id).name); id = prev.get(id); } return p.join(' → '); };
    const stat = id => esc((info(id).stats || []).join(' | '));
    const treeRows = cand.slice(0, 40).map(x => `<tr><td><b>${esc(info(x.id).name)}</b><div class="dim">${stat(x.id)}</div></td><td>${x.c}/${n}</td>
      <td>${x.d === Infinity ? '?' : x.d}<div class="dim">${esc(path(x.id))}</div></td></tr>`).join('');
    const leaves = [...mine.nodes].filter(id => useful(id) && !mine.weaponNodes.has(id) && !info(id).isKeystone && info(id).name !== 'Jewel Socket'
      && [...(tree.adj[id] || [])].filter(v => mine.nodes.has(v)).length <= 1)
      .map(id => ({id, c: others.filter(o => o.nodes.has(id)).length})).sort((a, b) => a.c - b.c);
    html.push(`<section><h2>Passive tree</h2><h3>Notables and keystones that others have</h3>
      <div class="scroll"><table><tr><th>Node</th><th>Used by</th><th>Points and path from your tree</th></tr>${treeRows}</table></div>
      <h3>Ends of your tree (can be removed without cutting off other nodes)</h3>
      <div class="dim">Remove one at a time. Weapon Set nodes are left out: they are a separate pool of points.</div>
      <ul>${leaves.map(x => `<li><b>${esc(info(x.id).name)}</b> <span class="dim">– used by ${x.c}/${n} · ${stat(x.id)}</span></li>`).join('')}</ul></section>`);
    cand.filter(x => x.d <= 3 && x.c >= Math.ceil(n / 2) && OFFENCE.test((info(x.id).stats || []).join(' ')))
      .slice(0, 6).forEach(x => add(50 - x.d * 3, `Tree: "${esc(info(x.id).name)}" for ${x.d} points (${x.c}/${n}). ${stat(x.id)}`));
  }

  todo.sort((a, b) => b.score - a.score);
  const head = `<section><h2>What to check first</h2>
    <div class="dim">These are hints from the comparison, not a calculated DPS gain. Order: problems in your build first, then what others often have. Check every change in PoB and in the game.</div>
    <ol>${todo.slice(0, 15).map(t => `<li>${t.text}</li>`).join('') || '<li>No clear differences found.</li>'}</ol></section>`;
  return head + html.join('');
}

async function run() {
  const err = $('#err'), out = $('#out');
  err.textContent = ''; out.innerHTML = '';
  const texts = [...document.querySelectorAll('.other')].map(t => t.value).filter(t => t.trim());
  save();
  if (!$('#mine').value.trim() || !texts.length) { err.textContent = 'Paste your build and at least one to compare.'; return; }
  try {
    const read = async (t, label) => {
      try { return parseBuild(await decode(t), label); }
      catch (e) { throw new Error(e.message.startsWith(label) ? e.message : `${label}: ${e.name === 'Error' ? e.message : 'the code is damaged or incomplete.'}`); }
    };
    const mine = await read($('#mine').value, 'My build');
    const others = [];
    for (let i = 0; i < texts.length; i++) others.push(await read(texts[i], 'Build ' + (i + 1)));
    let tree = null;
    try { tree = await loadTree(mine.treeVersion); }
    catch (e) { err.textContent = 'Could not download the tree data (internet needed). The rest of the comparison works.'; }
    if (tree && others.some(o => o.treeVersion !== mine.treeVersion)) err.textContent = 'Some builds use a different tree version than yours. The node comparison may be incomplete.';
    out.innerHTML = report(mine, others, tree);
  } catch (e) { err.textContent = e.message; }
}

function save() {
  try { localStorage.setItem(STORE, JSON.stringify({mine: $('#mine').value, others: [...document.querySelectorAll('.other')].map(t => t.value)})); } catch {}
}
$('#add').onclick = () => addOther();
$('#go').onclick = run;
$('#clear').onclick = () => { try { localStorage.removeItem(STORE); } catch {} $('#mine').value = ''; $('#others').innerHTML = ''; addOther(); $('#out').innerHTML = ''; $('#err').textContent = ''; };
let saved = null;
try { saved = JSON.parse(localStorage.getItem(STORE)); } catch {}
$('#mine').value = saved?.mine || '';
(saved?.others?.length ? saved.others : ['']).forEach(addOther);
