const $ = s => document.querySelector(s);
const form = $('#form');
let items = [], stats = [], groups = [], filterGroups = [], catalog = {bases: {}, pools: {}}, uniques = [];

const el = (tag, props = {}, ...kids) => {
  const e = Object.assign(document.createElement(tag), props);
  e.append(...kids.filter(k => k !== null));
  return e;
};

async function api(action, body) {
  const r = await fetch('api.php?action=' + action, {
    method: body ? 'POST' : 'GET',
    headers: {'X-App': 'poe2', 'Content-Type': 'application/json'},
    body: body ? JSON.stringify(body) : undefined
  });
  const j = await r.json();
  if (!r.ok) throw new Error(j.error || 'Error ' + r.status);
  return j;
}
const fail = e => { $('#msg').textContent = e.message; };

const ago = t => {
  const m = Math.round((Date.now() / 1000 - t) / 60);
  return m < 1 ? 'just now' : m < 60 ? `${m} min ago` : m < 1440 ? `${Math.round(m / 60)} h ago` : `${Math.round(m / 1440)} days ago`;
};

function priceBlock(it) {
  const h = it.history || [];
  if (!h.length) return el('div', {className: 'dim', textContent: 'Price not checked yet.'});
  const last = h[h.length - 1];
  const prev = h.length > 1 ? h[h.length - 2] : null;
  return el('div', {},
    el('div', {className: 'price', textContent: last.offers.length ? 'from ' + last.offers[0] : 'no offers'}),
    el('div', {className: 'dim', textContent: `${last.total} offers · ${ago(last.time)}` + (prev?.offers.length ? ` · before: from ${prev.offers[0]}` : '')}),
    last.offers.length > 1 ? el('div', {className: 'dim', textContent: 'Cheapest: ' + last.offers.slice(0, 5).join(', ')}) : null);
}

// A plain link works even where the browser blocks windows opened by scripts
const tradeUrl = it => it.history?.at(-1)?.url;
async function copyLink(url, button) {
  try { await navigator.clipboard.writeText(url); button.textContent = 'Copied'; }
  catch { prompt('Copy the link (Ctrl+C):', url); }
}

/* ---------- chart and alert on a favorite ---------- */
function history(it) {
  const points = (it.history || []).filter(h => h.typical != null);
  if (!points.length) return null;
  const last = points.at(-1);
  const show = ex => last.divine && ex >= last.divine ? `${+(ex / last.divine).toPrecision(3)} divine` : `${+ex.toPrecision(3)} exalted`;
  if (points.length < 2) return el('div', {className: 'dim small', textContent: `Typical cheap price: ${show(last.typical)}. The chart appears after the next check.`});
  const values = points.map(p => p.typical);
  return el('div', {},
    poe.spark(values, {width: 260, height: 48, label: `${it.title} price history`}),
    el('div', {className: 'dim small', textContent: `Typical cheap price ${show(values.at(-1))} · range ${show(Math.min(...values))} – ${show(Math.max(...values))} · ${points.length} checks`}));
}

function alertRow(it) {
  const amount = el('input', {type: 'number', step: 'any', min: 0, placeholder: 'alert below', value: it.alert?.amount ?? '', ariaLabel: `${it.title} alert below`});
  const currency = el('select', {ariaLabel: 'Alert currency'}, ...['exalted', 'chaos', 'divine'].map(c => el('option', {value: c, textContent: c, selected: c === (it.alert?.currency || 'exalted')})));
  const save = async () => {
    poe.askNotify();
    try {
      const {item} = await api('alert', {id: it.id, amount: amount.value, currency: currency.value});
      it.alert = item.alert;
      localStorage.removeItem(`hit-${it.id}-${amount.value}${currency.value}`);
      poe.checkSoon();
      render();
    } catch (e) { fail(e); }
  };
  amount.onchange = save;
  currency.onchange = () => { if (amount.value) save(); };
  return el('div', {className: 'limits' + (it.alert ? ' armed' : '')}, el('span', {textContent: '🔔'}), amount, currency);
}

document.addEventListener('price-checked', e => {
  const it = items.find(x => x.id === e.detail.id);
  if (it) { (it.history ||= []).push(e.detail.check); if (!document.activeElement?.closest('#list')) render(); }
});

function render() {
  const list = $('#list');
  list.replaceChildren();
  if (!items.length) list.append(el('div', {className: 'dim', textContent: 'Nothing here yet. Pick an item below and click ★ Save.'}));
  for (const it of items) {
    const stat = s => el('li', {textContent: s.text + (s.min !== null ? ` · min ${s.min}` : '') + (s.max !== null ? ` · max ${s.max}` : '')});
    list.append(el('div', {className: 'card'},
      el('div', {className: 'cardhead'}, icon(iconFor(it.type, it.filters?.type_filters?.category?.option)),
        el('div', {}, el('b', {textContent: it.title}),
          el('div', {className: 'dim small', textContent: [it.name, it.type || tileName(it.filters?.type_filters?.category?.option || ''), it.league].filter(Boolean).join(' · ')}))),
      el('ul', {}, ...it.groups.flatMap(g => g.stats.filter(s => !s.off).map(s => stat(g.type === 'not' ? {...s, text: 'NOT: ' + s.text} : s)))),
      priceBlock(it),
      history(it),
      alertRow(it),
      it.paid ? el('div', {textContent: 'Paid: ' + it.paid}) : null,
      el('div', {className: 'row'},
        tradeUrl(it)
          ? el('a', {className: 'btn', href: tradeUrl(it), target: '_blank', rel: 'noopener', textContent: 'Open on trade ↗'})
          : el('button', {textContent: 'Open on trade', onclick: () => openTrade(it)}),
        tradeUrl(it) ? el('button', {className: 'sec', textContent: 'Copy link', onclick: e => copyLink(tradeUrl(it), e.target)}) : null,
        el('button', {className: 'sec', textContent: 'Price', onclick: e => price(it, e.target)}),
        el('button', {className: 'sec', textContent: 'Edit', onclick: () => fill(it)}),
        el('button', {className: 'sec', textContent: 'Delete', onclick: () => remove(it)}))));
  }
}

async function openTrade(it) {
  // The tab must be opened inside the click, before the request finishes
  const tab = window.open('about:blank', '_blank');
  $('#msg').textContent = '';
  try {
    const {url} = await api('open', {id: it.id});
    if (tab) { tab.opener = null; tab.location = url; } else location.href = url;
  } catch (e) { tab?.close(); fail(e); }
}

async function price(it, button) {
  if (button) { button.disabled = true; button.textContent = 'Checking…'; }
  $('#msg').textContent = '';
  try {
    const {check} = await api('price', {id: it.id});
    (it.history ||= []).push(check);
    render();
    return true;
  } catch (e) { fail(e); render(); return false; }
}

async function remove(it) {
  if (!confirm(`Remove "${it.title}" from favorites?`)) return;
  try { await api('delete', {id: it.id}); items = items.filter(x => x.id !== it.id); render(); } catch (e) { fail(e); }
}

$('#checkAll').onclick = async e => {
  e.target.disabled = true;
  for (const it of [...items]) {
    if (!await price(it)) break;
    await new Promise(r => setTimeout(r, 2500));
  }
  e.target.disabled = false;
};

/* ---------- dropdowns you can type into ---------- */
// The native select stays (hidden) as the value holder, so reading and filling the form do not change
function combo(select) {
  const searchable = select.options.length > 5;
  const input = el('input', {type: 'text', className: 'combo-in', autocomplete: 'off', readOnly: !searchable});
  input.setAttribute('aria-label', select.getAttribute('aria-label') || select.name || 'Select');
  input.setAttribute('role', 'combobox');
  const list = el('div', {className: 'combo-list', hidden: true});
  const wrap = el('div', {className: 'combo'}, input, list);
  let active = 0;
  const label = () => select.selectedOptions[0]?.textContent ?? '';
  const sync = () => { if (document.activeElement !== input) input.value = label(); };
  const close = () => { list.hidden = true; };
  const mark = () => [...list.children].forEach((b, i) => { b.classList.toggle('active', i === active); if (i === active) b.scrollIntoView({block: 'nearest'}); });
  const pick = option => {
    select.value = option.value;
    close(); input.blur(); input.value = label();
    select.dispatchEvent(new Event('change', {bubbles: true}));
  };
  const open = query => {
    const words = query.toLowerCase().split(/\s+/).filter(Boolean);
    const found = [...select.options].filter(o => words.every(w => o.textContent.toLowerCase().includes(w)));
    list.replaceChildren(...found.map(o => {
      const b = el('button', {type: 'button', tabIndex: -1, className: o.selected ? 'chosen' : '', textContent: o.textContent,
        onmousedown: e => e.preventDefault(), onclick: e => { e.preventDefault(); pick(o); }});
      b.option = o;
      return b;
    }));
    if (!found.length) list.append(el('div', {className: 'dim none', textContent: 'No match'}));
    active = words.length ? 0 : Math.max(0, found.findIndex(o => o.selected));
    list.hidden = false;
    mark();
  };
  input.onfocus = () => { if (searchable) { input.placeholder = label(); input.value = ''; } open(''); };
  input.onclick = () => { if (list.hidden) open(''); };
  input.oninput = e => { e.stopPropagation(); open(input.value); };
  input.onchange = e => e.stopPropagation();
  input.onblur = () => { close(); input.value = label(); };
  input.onkeydown = e => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (list.hidden) return open('');
      active = Math.max(0, Math.min(list.children.length - 1, active + (e.key === 'ArrowDown' ? 1 : -1)));
      mark();
    } else if (e.key === 'Enter') {
      e.preventDefault();
      const option = list.hidden ? null : list.children[active]?.option;
      if (option) pick(option);
    } else if (e.key === 'Escape') { close(); input.blur(); }
  };
  select.hidden = true;
  select.after(wrap);
  select.sync = sync;
  sync();
}
const syncCombos = () => form.querySelectorAll('select').forEach(s => s.sync?.());

/* ---------- filters like on trade2 ---------- */
const HIDDEN = ['status_filters'];
const field = (g, k, part) => form.querySelector(`[data-g="${g}"][data-k="${k}"][data-part="${part}"]`);
const categoryName = id => filterGroups.find(g => g.id === 'type_filters')?.filters.find(f => f.id === 'category')?.option.options.find(o => o.id === id)?.text || '';

const GROUPS = {type_filters: ['🏷️', 'Item type'], equipment_filters: ['⚔️', 'Equipment'], req_filters: ['📜', 'Requirements'],
  map_filters: ['🗺️', 'Endgame'], misc_filters: ['✨', 'Miscellaneous'], trade_filters: ['💰', 'Price & trade']};
const YES_NO = ['', 'true', 'false'];
let tab = 'type_filters', showAll = false;

/** Does this filter make sense for the chosen kind of item? */
function relevant(g, id) {
  const c = category();
  if (!c || showAll) return true;
  const weapon = c.startsWith('weapon'), armour = c.startsWith('armour') && c !== 'armour.quiver';
  if (g === 'equipment_filters') {
    if (id === 'rune_sockets' || id === 'total_augment_sockets') return weapon || armour;
    if (['ar', 'ev', 'es', 'ward'].includes(id)) return armour;
    if (id === 'block') return ['armour.shield', 'armour.buckler', 'armour.towershield', 'armour.targe', 'armour.crestshield'].includes(c);
    if (id === 'spirit') return c === 'weapon.sceptre' || c === 'armour.chest';
    if (id === 'reload_time') return c === 'weapon.crossbow' || c === 'weapon.ranged' || c === 'weapon';
    return weapon;
  }
  if (g === 'map_filters') return c.startsWith('map.waystone') || c === 'map';
  if (g === 'req_filters') return weapon || armour || c.startsWith('accessory') || c === 'jewel';
  if (g === 'misc_filters') {
    if (['gem_level', 'gem_sockets'].includes(id)) return c.startsWith('gem');
    if (['sanctum_gold'].includes(id)) return c.startsWith('sanctum');
    if (id === 'stack_size') return c.startsWith('currency');
  }
  return true;
}

function drawFilters() {
  const input = (g, f, part, placeholder) => {
    const e = el('input', {type: part === 'input' ? 'text' : 'number', step: 'any', placeholder});
    Object.assign(e.dataset, {g, k: f.id, part});
    e.setAttribute('aria-label', `${f.text} ${placeholder}`);
    return e;
  };
  const choice = (g, f) => {
    // The option without an id is the site's default, so it has to come first
    const options = [...f.option.options].sort((a, b) => (a.id !== null) - (b.id !== null));
    const select = el('select', {}, ...options.map(o => el('option', {value: o.id ?? '', textContent: o.text})));
    Object.assign(select.dataset, {g, k: f.id, part: 'option'});
    select.setAttribute('aria-label', f.text);
    // Yes/No questions are quicker as three buttons
    if (options.length !== 3 || !options.every((o, i) => String(o.id ?? '') === YES_NO[i])) return [select];
    select.hidden = true;
    select.dataset.seg = '1';
    return [select, el('div', {className: 'seg'}, ...[['', 'Any'], ['true', 'Yes'], ['false', 'No']].map(([v, text]) => {
      const button = el('button', {type: 'button', textContent: text, onclick: () => { select.value = v; updateFilters(); }});
      button.dataset.v = v;
      return button;
    }))];
  };
  const groups = filterGroups.filter(g => !HIDDEN.includes(g.id));
  $('#filters').replaceChildren(
    el('div', {id: 'activeFilters', className: 'chips'}),
    el('div', {className: 'tabs'}, ...groups.map(g => {
      const [sign, name] = GROUPS[g.id] || ['•', g.title];
      const button = el('button', {type: 'button', onclick: () => { tab = g.id; updateFilters(); }},
        el('span', {textContent: sign + ' ' + name}), el('em'));
      button.dataset.tab = g.id;
      return button;
    })),
    ...groups.map(g => {
      const panel = el('div', {className: 'panel'}, ...g.filters.map(f => {
        const box = el('div', {className: 'fbox'},
          el('div', {className: 'flabel'}, el('b', {textContent: f.text || f.id})),
          el('div', {className: 'finputs'},
            ...(f.minMax ? [input(g.id, f, 'min', 'min'), input(g.id, f, 'max', 'max')] : []),
            ...(f.option ? choice(g.id, f) : []),
            ...(f.input ? [input(g.id, f, 'input', 'type here')] : [])));
        box.dataset.box = f.id;
        return box;
      }), el('div', {className: 'dim nofit', textContent: 'These filters do not apply to the selected item.'}));
      panel.dataset.panel = g.id;
      return panel;
    }),
    el('label', {className: 'showall'}, el('input', {type: 'checkbox', onchange: e => { showAll = e.target.checked; updateFilters(); }}),
      ' Show all filters, including ones that do not fit the item'));
  $('#filters').querySelectorAll('select:not([data-seg])').forEach(combo);
  updateFilters();
}

/** Highlights set filters, counts them per tab and hides the ones that do not fit */
function updateFilters() {
  if (!$('#activeFilters')) return;
  const chips = [];
  document.querySelectorAll('#filters .panel').forEach(panel => {
    const g = panel.dataset.panel;
    let count = 0, visible = 0;
    panel.querySelectorAll('.fbox').forEach(box => {
      const set = [...box.querySelectorAll('[data-g]')].filter(e => e.value !== '');
      const show = set.length > 0 || relevant(g, box.dataset.box);
      box.hidden = !show;
      box.classList.toggle('set', set.length > 0);
      box.querySelectorAll('.seg button').forEach(b => b.classList.toggle('on', b.dataset.v === box.querySelector('select').value));
      if (show) visible++;
      // The category is already shown in the picker above
      if (!set.length || box.dataset.box === 'category') return;
      count++;
      const values = set.map(e => e.tagName === 'SELECT' ? e.selectedOptions[0].textContent : (e.dataset.part === 'min' || e.dataset.part === 'max' ? e.dataset.part + ' ' : '') + e.value);
      chips.push(el('button', {type: 'button', title: 'Remove filter', textContent: `${box.querySelector('.flabel b').textContent}: ${values.join(' ')}  ✕`,
        onclick: () => { set.forEach(e => e.value = ''); updateFilters(); drawGroups(); }}));
    });
    panel.querySelector('.nofit').hidden = visible > 0;
    panel.hidden = g !== tab;
    const button = document.querySelector(`.tabs [data-tab="${g}"]`);
    button.classList.toggle('on', g === tab);
    button.classList.toggle('empty', visible === 0);
    button.querySelector('em').textContent = count || '';
  });
  $('#activeFilters').replaceChildren(...chips);
  syncCombos();
}
$('#filters').addEventListener('input', updateFilters);
$('#filters').addEventListener('change', updateFilters);

function readFilters() {
  const out = {};
  form.querySelectorAll('[data-g]').forEach(e => {
    if (e.value !== '') ((out[e.dataset.g] ||= {})[e.dataset.k] ||= {})[e.dataset.part] = e.value;
  });
  return out;
}

/* ---------- which stats fit the chosen base ---------- */
const category = () => field('type_filters', 'category', 'option')?.value || '';
const COMBINED = {
  'armour.shield': ['armour.towershield', 'armour.targe', 'armour.crestshield', 'armour.buckler'],
  'weapon.ranged': ['weapon.bow', 'weapon.crossbow'],
  'weapon.onemelee': ['weapon.claw', 'weapon.dagger', 'weapon.onesword', 'weapon.oneaxe', 'weapon.onemace', 'weapon.spear', 'weapon.flail'],
  'weapon.twomelee': ['weapon.twosword', 'weapon.twoaxe', 'weapon.twomace', 'weapon.warstaff']
};
function inCategory(baseCat, cat) {
  if (COMBINED[cat]) return COMBINED[cat].includes(baseCat);
  return baseCat === cat || baseCat.startsWith(cat + '.');
}
const bareText = t => t.toLowerCase().replace(/\(local\)|\(total\)|total |\+/g, '').replace(/\s+/g, ' ').trim();

/** Returns {ids: Map id -> [lo, hi]} or {ids: null} when nothing can be narrowed down */
function allowed() {
  const base = catalog.bases[form.elements.type.value.trim()];
  const rarity = field('type_filters', 'rarity', 'option')?.value;
  const own = uniqueMods[uniqueName()];
  if (own) {
    const family = id => id.split('|')[0];
    const families = new Set(own.map(family));
    const ids = new Map(stats.filter(s => families.has(family(s[0]))).map(s => [s[0], [null, null]]));
    if (base) {
      for (const [id, range] of Object.entries(base.i || {})) ids.set(id, range);
      for (const [id, range] of Object.entries(catalog.pools[base.p] || {})) if (id.startsWith('enchant.')) ids.set(id, range);
    }
    return {ids, note: `Only bonuses ${uniqueName()} can have (its own, the base and corruption).`};
  }
  if (uniqueName() || rarity === 'unique')
    return {ids: null, note: 'Uniques have their own stats that are not in the data, so all stats are shown.'};
  const list = base ? [base] : category() ? Object.values(catalog.bases).filter(b => inCategory(b.c, category())) : [];
  if (!list.length) return {ids: null, note: 'Pick a base or category to see only the stats that can roll on it.'};
  const ids = new Map();
  for (const b of list) for (const src of [catalog.pools[b.p] || {}, b.i || {}])
    for (const [id, [lo, hi]] of Object.entries(src)) {
      const old = ids.get(id);
      ids.set(id, old ? [Math.min(old[0], lo), Math.max(old[1], hi)] : [lo, hi]);
    }
  // Pseudo totals make sense when the stat they sum up can be there
  const texts = new Set(stats.filter(s => ids.has(s[0])).map(s => bareText(s[1])));
  for (const [id, text, type] of stats) if (type === 'Pseudo' && texts.has(bareText(text))) ids.set(id, [null, null]);
  return {ids, note: 'Only stats that can roll on: ' + (base ? form.elements.type.value.trim() : categoryName(category())) + '.'};
}

/* ---------- prefix / suffix / implicit groups ---------- */
const SECTIONS = ['Unique bonuses', 'Prefixes', 'Suffixes', 'Prefix or suffix', 'Implicits', 'Other explicit', 'Desecrated', 'Fractured', 'Enchant', 'Pseudo totals'];
const AFFIX = {1: 'prefix', 2: 'suffix', 3: 'prefix or suffix'};
const SHOW = [['', 'All'], ['prefix', 'Prefixes'], ['suffix', 'Suffixes'], ['implicit', 'Implicits'], ['other', 'Other']];
let show = '';
let anywhere = null;

/** 1 prefix, 2 suffix, 3 either, 0 not known: on the chosen base, otherwise on any base */
function affixOf(id) {
  if (uniqueName()) return 0; // uniques have no prefixes or suffixes
  const merge = sigs => sigs.reduce((m, sig) => m | (catalog.affixes?.[sig]?.[id] || 0), 0);
  const base = catalog.bases[form.elements.type.value.trim()];
  const list = base ? [base] : category() ? Object.values(catalog.bases).filter(b => inCategory(b.c, category())) : [];
  const here = merge([...new Set(list.map(b => b.p))]);
  if (here) return here;
  anywhere ||= Object.values(catalog.affixes || {}).reduce((all, pool) => {
    for (const [key, bits] of Object.entries(pool)) all[key] |= bits;
    return all;
  }, {});
  return anywhere[id] || 0;
}

function sectionOf([id, , type]) {
  if (type === 'Implicit') return 'Implicits';
  if (uniqueName() && type === 'Explicit') return 'Unique bonuses';
  if (type === 'Pseudo') return 'Pseudo totals';
  if (type === 'Explicit') return ['Other explicit', 'Prefixes', 'Suffixes', 'Prefix or suffix'][affixOf(id)];
  return SECTIONS.includes(type) ? type : 'Enchant';
}

function shown(stat) {
  if (!show) return true;
  const [id, , type] = stat;
  const affix = ['Explicit', 'Desecrated', 'Fractured'].includes(type) ? affixOf(id) : 0;
  if (show === 'prefix') return (affix & 1) > 0;
  if (show === 'suffix') return (affix & 2) > 0;
  if (show === 'implicit') return type === 'Implicit';
  return type !== 'Implicit' && !affix;
}

function suggestions(query, ids) {
  if (uniqueName()) show = '';
  const words = query.toLowerCase().split(/\s+/).filter(Boolean);
  if (!words.length && !ids && !show) return [];
  return stats.filter(s => (!ids || ids.has(s[0])) && words.every(w => (s[1] + ' ' + s[2]).toLowerCase().includes(w)) && shown(s))
    .map(s => [...s, sectionOf(s)])
    .sort((a, b) => SECTIONS.indexOf(a[3]) - SECTIONS.indexOf(b[3])).slice(0, 400);
}

/* ---------- choosing the item ---------- */
const GAME = 'https://repoe-fork.github.io/poe2/';
const TILES = [
  ['map.tablet', 'Tablet', 'tablet'], ['map.waystone', 'Waystone', 'waystone mapa'], ['jewel', 'Jewel', 'jewel klejnot'],
  ['accessory.ring', 'Ring', 'pierscien ring'], ['accessory.amulet', 'Amulet', 'amulet'], ['accessory.belt', 'Belt', 'pasek pas belt'],
  ['armour.helmet', 'Helmet', 'helm helmet'], ['armour.chest', 'Body Armour', 'zbroja body armour'], ['armour.gloves', 'Gloves', 'rekawice gloves'], ['armour.boots', 'Boots', 'buty boots'],
  ['weapon.crossbow', 'Crossbow', 'kusza crossbow'], ['weapon.bow', 'Bow', 'luk bow'], ['weapon.warstaff', 'Quarterstaff', 'quarterstaff kij'],
  ['weapon.wand', 'Wand', 'wand rozdzka'], ['weapon.staff', 'Staff', 'staff kostur'], ['weapon.sceptre', 'Sceptre', 'sceptre berlo'],
  ['armour.focus', 'Focus', 'focus'], ['armour.shield', 'Shield', 'tarcza shield'], ['armour.quiver', 'Quiver', 'kolczan quiver'], ['flask.charm', 'Charm', 'charm']
];
const plain = t => t.toLowerCase().replace(/ł/g, 'l').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
const basesOf = cat => Object.entries(catalog.bases).filter(([, b]) => inCategory(b.c, cat));
const tileName = cat => TILES.find(t => t[0] === cat)?.[1] || categoryName(cat);

function icon(img) {
  if (!img) return el('span', {className: 'noicon', textContent: '◆'});
  return el('img', {src: 'img/bases/' + img, alt: '', loading: 'lazy', onerror: e => {
    if (e.target.dataset.remote) e.target.style.visibility = 'hidden';
    else { e.target.dataset.remote = '1'; e.target.src = GAME + img; }
  }});
}
const iconFor = (type, cat) => (catalog.bases[type] || (cat ? basesOf(cat)[0]?.[1] : null))?.img;

function choose(cat, type, name = '') {
  form.elements.name.value = name;
  form.elements.type.value = type;
  if (name) groups = [newGroup()];
  field('type_filters', 'category', 'option').value = cat;
  $('#itemSearch').value = '';
  $('#itemResults').replaceChildren();
  drawPicked(!!name);
  refit();
}

/* ---------- picture and bonuses of a unique ---------- */
let shownUnique = '';
const uniqueMods = {}; // unique name -> stat ids seen on it
const uniqueName = () => form.elements.name.value.trim();
const isRandom = id => !!id && id.includes('|');
const modText = m => isRandom(m.id) ? (m.text.startsWith('Legacy of ') ? 'Legacy of Mage\'s Legacy (random)' : 'Random bonus')
  : m.text.replace(/\((-[\d.]+)-(-[\d.]+)\)/g, '($1 to $2)') + (m.range ? `  (${m.range})` : '');
function uniqueCard(name, type, addStats) {
  const card = el('div', {className: 'ucard'}, el('div', {className: 'dim', textContent: 'Loading item…'}));
  const key = shownUnique = name;
  api('unique', {name, type, league: form.elements.league.value}).then(info => {
    uniqueMods[name] = info.mods.map(m => m.id).filter(Boolean);
    if (shownUnique !== key) return;
    card.replaceChildren(...[
      el('img', {src: info.icon, alt: name}),
      el('b', {textContent: name}), el('small', {textContent: type}),
      ...info.mods.map(m => el('div', {className: 'mod ' + m.kind, textContent: modText(m)})),
      el('small', {textContent: info.local ? 'From the unique database saved in the app.' : 'Example: the cheapest listing right now. Rolls differ between copies.'})].filter(Boolean));
    if (!addStats) return drawGroups();
    const found = info.mods.filter(m => !isRandom(m.id)).map(m => stats.find(s => s[0] === m.id)).filter(Boolean);
    const random = info.mods.some(m => isRandom(m.id) || /Random [\w ]*Modifiers?\]/.test(m.text));
    if (groups.some(g => g.stats.length)) return drawGroups();
    if (!found.length) {
      if (random) $('#msg').textContent = 'The bonuses of this unique are random: pick the ones you want with "+ Add stat".';
      return drawGroups();
    }
    groups = [{...newGroup(), stats: found.map(s => ({id: s[0], text: s[1], min: null, max: null, off: true}))}];
    drawGroups();
    $('#msg').textContent = 'The bonuses of this unique were added under Stats. Tick the ones the item must have.'
      + (random ? ' The random ones are not filled in: pick the ones you want with "+ Add stat".' : '');
  }).catch(e => { card.replaceChildren(el('div', {className: 'dim', textContent: e.message})); });
  return card;
}

function drawPicked(addStats = false) {
  updateFilters();
  syncCombos();
  const type = form.elements.type.value, cat = category(), unique = form.elements.name.value.trim();
  document.querySelectorAll('.cats button').forEach(b => b.classList.toggle('on', b.dataset.cat === cat));
  $('#picked').replaceChildren(...[...(type || cat || unique ? [el('div', {className: 'picked'},
    icon(iconFor(type, cat)),
    el('div', {}, el('b', {textContent: unique || type || tileName(cat) + ' – any base'}),
      el('div', {className: 'dim', textContent: unique ? ['Unique', type].filter(Boolean).join(' · ') : type ? tileName(cat) : 'You can pick a specific base below.'})),
    el('button', {type: 'button', className: 'sec', textContent: '✕ change', onclick: () => choose('', '')})),
    unique ? uniqueCard(unique, type, addStats) : null] : [])].filter(Boolean));
  if (!unique) shownUnique = '';
  const list = cat && !type ? basesOf(cat) : [];
  $('#baseGrid').replaceChildren(...list.map(([name, b]) =>
    el('button', {type: 'button', className: 'base', onclick: () => choose(b.c, name)}, icon(b.img), el('span', {textContent: name}))));
}

function drawTiles() {
  $('#tiles').replaceChildren(...TILES.filter(([cat]) => basesOf(cat).length).map(([cat, name]) => {
    const b = el('button', {type: 'button', className: 'cat', onclick: () => choose(cat, '')}, icon(iconFor('', cat)), el('span', {textContent: name}));
    b.dataset.cat = cat;
    return b;
  }));
}

function findItems(query) {
  const words = plain(query).split(/\s+/).filter(Boolean);
  if (!words.length) return [];
  const has = text => words.every(w => plain(text).includes(w));
  const cats = TILES.filter(([cat, name, alias]) => has(name + ' ' + alias) && basesOf(cat).length);
  const out = uniques.filter(([name]) => has(name)).slice(0, 20)
    .map(([name, type]) => ({cat: '', type, name, title: name, sub: 'unique · ' + type, img: iconFor(type)}));
  out.push(...cats.map(([cat, name]) => ({cat, type: '', title: name + ' – all', sub: 'category', img: iconFor('', cat)})));
  for (const [name, b] of Object.entries(catalog.bases))
    if (has(name) || cats.some(([cat]) => inCategory(b.c, cat))) out.push({cat: b.c, type: name, title: name, sub: tileName(b.c), img: b.img});
  return out.slice(0, 60);
}

$('#itemSearch').oninput = $('#itemSearch').onfocus = () => {
  const q = $('#itemSearch').value;
  const found = findItems(q);
  $('#itemResults').replaceChildren(...found.map(r => el('button', {type: 'button', className: 'result', onmousedown: e => e.preventDefault(), onclick: () => choose(r.cat, r.type, r.name)},
    icon(r.img), el('span', {textContent: r.title}), el('small', {textContent: r.sub}))));
  if (q.trim() && !found.length) $('#itemResults').append(el('div', {className: 'dim result', textContent: 'No match.'}));
};
$('#itemSearch').onblur = () => $('#itemResults').replaceChildren();
$('#itemSearch').onkeydown = e => {
  if (e.key === 'Enter') { e.preventDefault(); $('#itemResults button')?.click(); }
  if (e.key === 'Escape') $('#itemResults').replaceChildren();
};

/* ---------- stat groups ---------- */
const newGroup = (type = 'and') => ({type, min: null, max: null, stats: []});
const numberInput = (obj, key, placeholder) => el('input', {type: 'number', step: 'any', placeholder, value: obj[key] ?? '', oninput: e => obj[key] = e.target.value === '' ? null : +e.target.value});

function drawGroups() {
  const {ids, note} = allowed();
  $('#scope').textContent = note;
  $('#groups').replaceChildren(...groups.map((g, gi) => {
    const type = el('select', {onchange: e => { g.type = e.target.value; drawGroups(); }},
      ...[['and', 'And (all of them)'], ['count', 'Count (at least X)'], ['not', 'Not (none of them)']].map(([v, t]) => el('option', {value: v, textContent: t, selected: v === g.type})));
    const rows = g.stats.map((s, i) => {
      const misfit = ids && !ids.has(s.id);
      return el('div', {className: 'stat' + (misfit ? ' misfit' : '')},
        el('input', {type: 'checkbox', checked: !s.off, title: 'Enabled', onchange: e => s.off = !e.target.checked}),
        el('span', {textContent: `${s.text} (${[stats.find(x => x[0] === s.id)?.[2], AFFIX[affixOf(s.id)]].filter(Boolean).join(' ')})` + (misfit ? ' – cannot roll on this base' : '')}),
        numberInput(s, 'min', 'min'), numberInput(s, 'max', 'max'),
        el('button', {type: 'button', className: 'sec', textContent: '✕', onclick: () => { g.stats.splice(i, 1); drawGroups(); }}));
    });
    const box = el('div', {className: 'suggest'});
    const search = el('input', {placeholder: '+ Add stat (type to search)', autocomplete: 'off'});
    const list = () => {
      let last = '';
      box.replaceChildren(...suggestions(search.value, ids).flatMap(([id, text, t, section]) => {
      const range = ids?.get(id);
      const hint = range && range[0] !== null && (text.match(/#/g) || []).length === 1 ? ` · ${range[0]}–${range[1]}` : '';
        const head = section === last ? null : el('div', {className: 'section', textContent: last = section});
        const affix = t === 'Desecrated' || t === 'Fractured' ? AFFIX[affixOf(id)] : null;
        const option = el('button', {type: 'button', className: 'option', onmousedown: e => e.preventDefault(),
          onclick: () => { g.stats.push({id, text, min: null, max: null, off: false}); drawGroups(); }},
          el('span', {textContent: text}), el('small', {textContent: t + (affix ? ' ' + affix : '') + hint}));
        return head ? [head, option] : [option];
      }));
    };
    const chips = el('div', {className: 'seg affix'}, ...SHOW.map(([v, name]) => el('button', {type: 'button', textContent: name, className: v === show ? 'on' : '',
      onmousedown: e => e.preventDefault(),
      onclick: () => {
        show = v;
        $('#groups').querySelectorAll('.affix button').forEach(b => b.classList.toggle('on', b.textContent === name));
        if (document.activeElement === search) list(); else search.focus();
      }})));
    search.oninput = search.onfocus = list;
    search.onblur = () => box.replaceChildren();
    search.onkeydown = e => { if (e.key === 'Enter') e.preventDefault(); };
    return el('div', {className: 'box'},
      el('div', {className: 'row'}, type,
        g.type === 'count' ? numberInput(g, 'min', 'min count') : null,
        g.type === 'count' ? numberInput(g, 'max', 'max count') : null,
        groups.length > 1 ? el('button', {type: 'button', className: 'sec', textContent: 'Remove group', onclick: () => { groups.splice(gi, 1); drawGroups(); }}) : null),
      ...rows, uniqueName() ? null : chips, search, box);
  }));
  $('#groups').querySelectorAll('select').forEach(combo);
}

/** After a base or category change: drop stats which cannot roll there */
function refit() {
  const {ids} = allowed();
  const dropped = [];
  if (ids) for (const g of groups) g.stats = g.stats.filter(s => ids.has(s.id) || (dropped.push(s.text), false));
  drawGroups();
  $('#msg').textContent = dropped.length ? 'Removed because they cannot roll on this base: ' + dropped.join('; ') : '';
}


form.addEventListener('change', e => {
  if (e.target.dataset.k === 'category') {
    const base = catalog.bases[form.elements.type.value.trim()];
    if (base && category() && !inCategory(base.c, category())) form.elements.type.value = '';
    drawPicked(); refit();
  } else if (e.target.name === 'name' || e.target.dataset.k === 'rarity') drawGroups();
});

function fill(it) {
  clearForm();
  for (const k of ['id', 'title', 'paid', 'name', 'type']) form.elements[k].value = it[k] ?? '';
  if (it.league) form.elements.league.value = it.league;
  form.elements.status.value = it.status || 'securable';
  for (const [g, list] of Object.entries(it.filters || {}))
    for (const [k, v] of Object.entries(list))
      for (const [part, value] of Object.entries(v)) { const e = field(g, k, part); if (e) { e.value = value; if (k !== 'category') tab = g; } }
  groups = it.groups?.length ? structuredClone(it.groups) : [newGroup()];
  drawPicked(); drawGroups();
  $('#formTitle').textContent = it.id ? 'Editing: ' + it.title : 'New search';
  form.scrollIntoView({behavior: 'smooth'});
}

function clearForm() {
  form.querySelectorAll('input:not([type=checkbox]), select').forEach(e => {
    if (e.name === 'league' || e.closest('#groups')) return;
    if (e.tagName === 'SELECT') e.selectedIndex = 0; else e.value = '';
  });
  form.elements.status.value = 'securable';
  groups = [newGroup()];
  tab = 'type_filters';
  $('#formTitle').textContent = 'New search';
}
form.onreset = e => { e.preventDefault(); clearForm(); drawPicked(); drawGroups(); };
$('#addGroup').onclick = () => { groups.push(newGroup('count')); drawGroups(); };

const byText = text => stats.find(s => s[1] === text && s[2] === 'Explicit');
const PRESETS = {
  tablet: {title: 'Tablet: map rarity', category: 'map.tablet', type: '', stats: [['#% increased Rarity of Items found in Map', null]]},
  ruby: {title: 'Ruby: ignite + fire', category: 'jewel', type: 'Ruby', stats: [['#% increased Ignite Magnitude', 10], ['#% increased Fire Damage', 10]]},
  ring: {title: 'Ring: chaos damage', category: 'accessory.ring', type: '', stats: [['#% increased Chaos Damage', 20]]}
};
document.querySelectorAll('[data-preset]').forEach(b => b.onclick = () => {
  const p = PRESETS[b.dataset.preset];
  const found = p.stats.map(([text, min]) => { const s = byText(text); return s && {id: s[0], text: s[1], min, max: null, off: false}; }).filter(Boolean);
  fill({title: p.title, type: p.type, filters: {type_filters: {category: {option: p.category}}}, groups: [{...newGroup(), stats: found}]});
});

form.onsubmit = async e => {
  e.preventDefault();
  const data = {};
  for (const k of ['id', 'title', 'paid', 'league', 'status', 'name', 'type']) data[k] = form.elements[k].value;
  data.filters = readFilters();
  data.groups = groups;
  data.title ||= data.name || data.type || tileName(category()) || 'Search';
  try {
    const {item} = await api('save', data);
    const i = items.findIndex(x => x.id === item.id);
    if (i < 0) items.push(item); else items[i] = item;
    clearForm(); drawPicked(); drawGroups();
    render();
    $('#list').scrollIntoView({behavior: 'smooth'});
    await price(item);
  } catch (err) { fail(err); }
};

/* ---------- automatic price check settings ---------- */
function drawAuto() {
  const {on, minutes} = poe.auto();
  $('#autoOn').checked = on;
  $('#autoMinutes').value = minutes;
  $('#autoMinutes').disabled = !on;
  const next = poe.nextItems();
  $('#autoInfo').textContent = !on ? 'Off – prices are checked only when you click.'
    : (next > Date.now() ? `Next check around ${new Date(next).toLocaleTimeString('en-GB', {hour: '2-digit', minute: '2-digit'})}. ` : 'Next check in a moment. ')
      + 'Up to 5 items per round, while Exile Vault Cloud is open in the browser.';
}
for (const id of ['#autoOn', '#autoMinutes']) $(id).onchange = () => { poe.setAuto($('#autoOn').checked, +$('#autoMinutes').value); drawAuto(); };
drawAuto();
setInterval(drawAuto, 15000);

(async () => {
  try {
    const d = await api('init');
    ({items, stats, catalog, uniques, filters: filterGroups} = d);
    form.elements.league.replaceChildren(...d.leagues.map(l => el('option', {textContent: l})));
    const status = filterGroups.find(g => g.id === 'status_filters').filters[0].option.options;
    form.elements.status.replaceChildren(...status.map(o => el('option', {value: o.id, textContent: o.text})));
    combo(form.elements.league); combo(form.elements.status);
    drawFilters(); drawTiles(); clearForm(); drawPicked(); drawGroups();
    render();
    // Refresh stale prices, only a few per visit to stay inside trade limits, and only when automatic checks are on
    const {on, minutes} = poe.auto();
    const stale = on ? items.filter(it => !it.history?.length || Date.now() / 1000 - it.history.at(-1).time > minutes * 60) : [];
    for (const it of stale.slice(0, 4)) {
      if (!await price(it)) break;
      await new Promise(r => setTimeout(r, 2500));
    }
  } catch (e) { fail(e); $('#list').textContent = ''; }
})();
