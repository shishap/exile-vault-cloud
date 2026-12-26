// Loaded on every page: draws small charts and price alerts. The trade site is never asked on a timer.
(() => {
  const headers = {'X-App': 'poe2', 'Content-Type': 'application/json'};
  const get = async url => { const r = await fetch(url, {headers}); const j = await r.json(); if (!r.ok) throw new Error(j.error); return j; };
  const sleep = ms => new Promise(r => setTimeout(r, ms));
  const between = (a, b) => a + Math.random() * (b - a);

  function spark(values, {width = 120, height = 34, label = 'Price history'} = {}) {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', `0 0 ${width} ${height}`);
    svg.setAttribute('class', 'spark ' + (values.at(-1) >= values[0] ? 'up' : 'down'));
    svg.setAttribute('role', 'img');
    svg.setAttribute('aria-label', label);
    if (values.length < 2) return svg;
    const min = Math.min(...values), span = Math.max(...values) - min || 1;
    const line = document.createElementNS(ns, 'polyline');
    line.setAttribute('points', values.map((v, i) => `${(i / (values.length - 1) * (width - 4) + 2).toFixed(1)},${(height - 3 - (v - min) / span * (height - 6)).toFixed(1)}`).join(' '));
    svg.append(line);
    return svg;
  }

  function show(text, link) {
    let box = document.querySelector('#alerts');
    if (!box) { box = Object.assign(document.createElement('div'), {id: 'alerts'}); box.setAttribute('role', 'alert'); document.body.append(box); }
    const note = document.createElement('div');
    note.append(Object.assign(document.createElement('a'), {textContent: '🔔 ' + text, href: link, target: link.startsWith('http') ? '_blank' : '', rel: 'noopener'}),
      Object.assign(document.createElement('button'), {type: 'button', textContent: '✕', onclick: () => note.remove()}));
    box.append(note);
    document.title = '🔔 ' + document.title.replace(/^🔔 /, '');
    if ('Notification' in window && Notification.permission === 'granted') new Notification('Exile Vault Cloud price alert', {body: text});
  }

  // The same hit is reported again only after an hour
  function once(key, text, link) {
    const last = +localStorage.getItem('hit-' + key) || 0;
    if (Date.now() - last < 3600e3) return;
    localStorage.setItem('hit-' + key, Date.now());
    show(text, link);
  }

  async function checkCurrency(watch) {
    const wanted = watch.currency.filter(c => c.below || c.above);
    if (!wanted.length) return;
    const saved = localStorage.getItem('league');
    const league = watch.leagues.includes(saved) ? saved : watch.leagues[0];
    for (const type of new Set(wanted.map(c => c.type))) {
      const r = await get(`api.php?action=rates&league=${encodeURIComponent(league)}&type=${type}`);
      for (const c of wanted.filter(x => x.type === type)) {
        const line = r.lines.find(l => l.id === c.id);
        if (!line) continue;
        const price = line.ex / r.units[c.unit];
        const shown = `${line.name}: ${+price.toPrecision(4)} ${c.unit}`;
        if (c.below && price <= c.below) once(`${c.id}-below-${c.below}`, `${shown} (at or below ${c.below})`, 'currency.php');
        if (c.above && price >= c.above) once(`${c.id}-above-${c.above}`, `${shown} (at or above ${c.above})`, 'currency.php');
      }
      await sleep(between(1500, 4000));
    }
  }

  // A favorite is priced only when you click, so its alert is judged right after that check
  async function itemAlert(item, check) {
    if (!item.alert || check.low === null) return;
    const rates = await get(`api.php?action=rates&league=${encodeURIComponent(item.league)}&type=Currency`);
    if (check.low <= item.alert.amount * rates.units[item.alert.currency])
      once(`${item.id}-${item.alert.amount}${item.alert.currency}`, `${item.title}: listed at or below ${item.alert.amount} ${item.alert.currency}`, check.url);
  }

  // Never on an exact beat. The time of the next round is shared between open tabs.
  const due = key => Date.now() >= (+localStorage.getItem(key) || 0);
  const plan = (key, minutes) => localStorage.setItem(key, Date.now() + minutes * between(0.9, 1.15) * 60e3);

  let running = false;
  async function tick() {
    if (!running && due('next-check')) {
      running = true;
      plan('next-check', 15); // poe.ninja, not the trade site
      try { await checkCurrency(await get('api.php?action=watch')); }
      catch (e) { console.warn('Currency alert check failed:', e.message); }
      running = false;
    }
    setTimeout(tick, 15000);
  }
  setTimeout(tick, 8000);
  window.poe = {
    spark,
    // Browsers allow asking for notifications only after a click
    askNotify: () => { if ('Notification' in window && Notification.permission === 'default') Notification.requestPermission(); },
    checkSoon: () => localStorage.setItem('next-check', Date.now() + 10000),
    itemAlert
  };
})();
