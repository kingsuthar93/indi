(function () {
  'use strict';
  const IB = window.IB || {};
  const $ = s => document.querySelector(s);
  const $$ = s => Array.from(document.querySelectorAll(s));
  const fmt = n => (n === null || n === undefined) ? '—' : '₹' + Math.round(n).toLocaleString('en-IN');
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const store = {
    get(k, d) { try { const v = localStorage.getItem('ib_' + k); return v ? JSON.parse(v) : d; } catch (e) { return d; } },
    set(k, v) { try { localStorage.setItem('ib_' + k, JSON.stringify(v)); } catch (e) { /* storage unavailable */ } }
  };
  const reduced = matchMedia('(prefers-reduced-motion:reduce)').matches;
  const sName = k => k === 'a' ? 'Amazon' : 'Flipkart';
  const TRACK = !!IB.tracking;
  const asOf = p => (p.win === 'a' ? p.asOfA : p.asOfF) || '';

  /* A built (static) copy of the site has no server for votes or the poll. If the scheduled rebuild ever stops,
     prices older than 24 hours are hidden, as both affiliate programmes require. */
  const STATIC = !!IB.static;
  const STALE = STATIC && IB.builtAt && (Date.now() / 1000 - IB.builtAt > 86400);
  if (STALE) {
    (IB.products || []).forEach(p => { p.a = p.f = p.best = null; p.win = null; p.save = 0; p.asOfA = p.asOfF = ''; });
    $$('.sp').forEach(el => { el.textContent = 'Check price'; });
    $$('.cheaper, .asof, .asof-l, .js-price, .loot-price, .loot .was, .buybar').forEach(el => el.remove());
    document.body.classList.remove('has-buybar');
    const main = $('main');
    if (main) main.insertAdjacentHTML('afterbegin', '<div class="demo-note"><div class="wrap">These prices are more than 24 hours old, so we have hidden them. Tap a store to see today\'s price.</div></div>');
  }
  const DEMO_LINK = 'Preview only. On your live site this opens the store through your affiliate link.';
  const goAttrs = href => IB.demo ? 'href="#" data-demo="' + esc(DEMO_LINK) + '"' : 'href="' + esc(href) + '" target="_blank" rel="nofollow sponsored noopener"';

  function toast(msg) {
    const t = $('#toast'); if (!t) return;
    t.textContent = msg; t.classList.add('on');
    clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('on'), 3000);
  }

  /* Preview mode: links that need the live site explain themselves instead of breaking. */
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-demo]');
    if (a) { e.preventDefault(); toast(a.dataset.demo); }
  });

  const demoVotes = new Set();
  function demoApi(action, d) {
    const p = (IB.products || []).find(x => String(x.id) === String(d.id));
    if (action === 'vote' && p) {
      const on = !demoVotes.has(p.id); on ? demoVotes.add(p.id) : demoVotes.delete(p.id);
      return { on, count: p.up + (on ? 1 : -1) };
    }
    if (action === 'poll' && IB.poll) {
      const opts = IB.poll.options.map(o => Object.assign({}, o, { votes: o.votes + (String(o.id) === String(d.option) ? 1 : 0) }));
      return { voted: +d.option, options: opts };
    }
    if (action === 'alert') return { ok: true, message: 'Preview only. On your live site this emails ' + d.email + ' once when the price reaches ' + fmt(d.target) + '.' };
    if (action === 'check') return { found: false, message: 'Preview only. On your live site, a link to any product you track opens its price history here. Pick a product from the list below to try it.' };
    return { error: 'Not available in the preview.' };
  }
  async function api(action, data) {
    if (IB.demo) return demoApi(action, data);
    const body = new URLSearchParams(Object.assign({ action, csrf: IB.csrf }, data));
    try {
      const r = await fetch(IB.api, { method: 'POST', body, credentials: 'same-origin' });
      return await r.json();
    } catch (e) { return { error: 'Could not reach the server. Check your connection and try again.' }; }
  }

  /* ---- saved products (kept on this device) ---- */
  let bucket = store.get('bucket', {});
  function bucketCount() { const n = Object.keys(bucket).length; $$('.js-count').forEach(el => { el.textContent = n; el.dataset.n = n; }); }
  function toggleSave(id, name, url) {
    if (bucket[id]) { delete bucket[id]; toast('Removed from Saved'); }
    else { bucket[id] = { name, url }; toast('Saved. Find it under Saved.'); }
    store.set('bucket', bucket); bucketCount(); renderBucket();
    return !!bucket[id];
  }
  function renderBucket() {
    const box = $('#bucketList'); if (!box) return;
    const ids = Object.keys(bucket);
    if (!ids.length) { box.innerHTML = '<div class="empty">Nothing saved yet. Tap the bucket icon on any deal and it lands here.</div>'; return; }
    box.innerHTML = ids.map(id => {
      const b = bucket[id], p = (IB.products || []).find(x => String(x.id) === String(id));
      const line = p && p.best !== null ? fmt(p.best) + ' on ' + sName(p.win) + ', ' + asOf(p) : 'Open to see the latest price';
      return '<div class="saved" data-id="' + esc(id) + '"><div><a href="' + esc(b.url) + '"><strong>' + esc(b.name) + '</strong></a><small>' + line + '</small></div>' +
        '<div class="acts"><a class="btn btn-ghost" href="' + esc(b.url) + '">' + (TRACK ? 'Price alert' : 'Open') + '</a><button class="linkbtn" data-rm aria-label="Remove ' + esc(b.name) + '">Remove</button></div></div>';
    }).join('');
  }
  document.addEventListener('click', e => {
    const rm = e.target.closest('[data-rm]');
    if (rm) { const row = rm.closest('.saved'); delete bucket[row.dataset.id]; store.set('bucket', bucket); bucketCount(); renderBucket(); if (window.__ibGrid) window.__ibGrid(); }
  });
  bucketCount(); renderBucket();

  /* ---- streak ---- */
  (function () {
    const el = $('#streak'); if (!el) return;
    const today = new Date().toDateString(), y = new Date(Date.now() - 864e5).toDateString();
    let s = store.get('streak', { d: null, n: 0 });
    if (s.d !== today) { s = { d: today, n: s.d === y ? s.n + 1 : 1 }; store.set('streak', s); }
    el.textContent = 'Day ' + s.n + ' streak'; el.title = 'Visit daily to keep your streak'; el.hidden = false;
  })();

  /* ---- deal-of-the-day countdown ---- */
  (function () {
    const el = $('#timer'); if (!el) return;
    const pad = v => String(v).padStart(2, '0');
    const tick = () => { const n = new Date(), m = new Date(n); m.setHours(24, 0, 0, 0); const s = Math.max(0, Math.floor((m - n) / 1000)); el.textContent = pad(Math.floor(s / 3600)) + ':' + pad(Math.floor(s % 3600 / 60)) + ':' + pad(s % 60); };
    tick(); setInterval(tick, 1000);
  })();

  /* ---- tab bar follows the section on screen (home page) ---- */
  (function () {
    if (IB.page !== 'home' || !('IntersectionObserver' in window)) return;
    const map = { deals: 'deals', finder: 'find', tools: 'tools', blog: 'guides', bucket: 'saved' };
    const set = k => $$('.tabbar a').forEach(a => a.setAttribute('aria-current', String(a.dataset.tab === k)));
    const io = new IntersectionObserver(es => es.forEach(en => { if (en.isIntersecting) set(map[en.target.id]); }), { rootMargin: '-40% 0px -55% 0px' });
    Object.keys(map).forEach(id => { const s = document.getElementById(id); if (s) io.observe(s); });
  })();

  /* ---- product page: save and price alert ---- */
  (function () {
    const sb = $('#saveBtn');
    if (sb) {
      const id = sb.dataset.save, label = () => sb.textContent = bucket[id] ? 'Saved ✓' : 'Save to my bucket';
      label(); sb.addEventListener('click', () => { toggleSave(id, sb.dataset.name, sb.dataset.url); label(); });
    }
    const f = $('#alertForm'); if (!f) return;
    f.addEventListener('submit', async e => {
      e.preventDefault();
      const msg = $('#alMsg'), btn = f.querySelector('button[type=submit]');
      const email = $('#alEmail').value.trim(), target = $('#alTarget').value;
      const show = (t, ok) => { msg.textContent = t; msg.className = 'note ' + (ok ? 'ok' : 'warn'); msg.hidden = false; };
      if (!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)) return show('Enter your email address, for example you@example.com.', false);
      if (!(+target > 0)) return show('Enter a target price above zero.', false);
      btn.disabled = true;
      const r = await api('alert', { id: f.dataset.id, email, target });
      btn.disabled = false;
      show(r.error || r.message, !r.error);
    });
  })();

  /* ---- everything below is for the home page ---- */
  if (IB.page !== 'home') return;
  const ALL = IB.products || [];
  const P = ALL.filter(p => p.best !== null);
  const CATS = IB.cats || {};
  const byId = id => ALL.find(p => String(p.id) === String(id));
  const voted = new Set((IB.votes || []).map(String));
  const ICON = {
    phones: '<rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/>',
    earbuds: '<circle cx="7" cy="8" r="3"/><path d="M7 11v7M17 11v7"/><circle cx="17" cy="8" r="3"/>',
    watches: '<rect x="7" y="7" width="10" height="10" rx="3"/><path d="M9 7l1-4h4l1 4M9 17l1 4h4l1-4"/>',
    power: '<rect x="3" y="8" width="16" height="8" rx="2"/><path d="M21 11v2M11.5 9.5l-2 2.5h3l-2 2.5"/>',
    other: '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>'
  };
  const svg = c => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICON[c] || ICON.other) + '</svg>';
  const thumb = p => p.img ? '<span class="ico pic"><img src="' + esc(p.img) + '" alt="" loading="lazy" width="42" height="42"></span>' : '<span class="ico">' + svg(p.cat) + '</span>';
  const BUCKET = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9a5 5 0 0 1 10 0"/><path class="fillme" d="M4.5 9h15l-2 11h-11z"/></svg>';
  const UP = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 11v9H4v-9zM7 11l4-8a2.5 2.5 0 0 1 2.5 2.5V9h5a2 2 0 0 1 2 2.3l-1.2 7A2 2 0 0 1 17.3 20H7"/></svg>';

  const verdict = s => s === null ? ['new', 'New'] : s >= 8 ? ['buy', 'Buy now'] : s >= 5 ? ['ok', 'Okay price'] : ['wait', 'Wait'];
  const seal = p => { if (!TRACK) return ''; const v = verdict(p.score); return '<span class="seal seal-' + v[0] + '" title="' + (p.score === null ? 'We need 7 days of prices before we can judge this one' : 'Deal score ' + p.score + ' out of 10') + '">' + v[1] + '</span>'; };
  const sc = p => p.score === null ? 0 : p.score;
  const bp = p => p.best === null ? Infinity : p.best;
  const sorters = { score: (a, b) => sc(b) - sc(a) || bp(a) - bp(b), price: (a, b) => bp(a) - bp(b), save: (a, b) => b.save - a.save || bp(a) - bp(b), votes: (a, b) => b.up - a.up };
  const usedCats = Object.keys(CATS).filter(k => ALL.some(p => p.cat === k));
  const pricedCats = Object.keys(CATS).filter(k => P.some(p => p.cat === k));
  const noProducts = '<div class="empty">No deals listed yet. They appear here as soon as the first products are added.</div>';

  function meter(p, mini) {
    if (!TRACK) return '';
    const h = p.hist || [];
    if (h.length < 2) return '';
    const lo = Math.min.apply(null, h), hi = Math.max.apply(null, h);
    const pos = Math.max(3, Math.min(97, hi === lo ? 50 : (p.best - lo) / (hi - lo) * 100)).toFixed(1);
    return '<div class="meter' + (mini ? ' mini' : '') + '" role="img" aria-label="Today\'s price ' + fmt(p.best) + '. Lowest in ' + p.days + ' days ' + fmt(lo) + ', highest ' + fmt(hi) + '.">' +
      (mini ? '' : '<div class="meter-cap"><span>Today vs last ' + p.days + ' days</span><span>Left is cheaper</span></div>') +
      '<div class="meter-track"><span class="meter-dot" style="left:' + pos + '%"></span></div>' +
      '<div class="meter-ends"><span>' + (mini ? p.days + '-day low ' : 'Low ') + fmt(lo) + '</span><span>' + (mini ? 'high ' : 'High ') + fmt(hi) + '</span></div></div>';
  }
  function storeRows(p) {
    const order = p.win === 'f' ? ['f', 'a'] : ['a', 'f'];
    return '<div class="stores">' + order.map(k => {
      const price = p[k], go = k === 'a' ? p.goA : p.goF, won = p.a !== null && p.f !== null && p.win === k;
      if (price === null && !go) return '';
      const when = k === 'a' ? p.asOfA : p.asOfF;
      const cls = 'store-row' + (won ? ' win' : '') + (price === null ? ' off' : '');
      const inner = '<span class="sn"><span>' + sName(k) + (when ? ' <small class="asof">' + esc(when) + '</small>' : '') + '</span>' + (won && p.save > 0 ? '<em class="cheaper">Cheaper by ' + fmt(p.save) + '</em>' : '') + '</span>' +
        '<span class="sp">' + (price !== null ? fmt(price) : 'Check price') + '</span>';
      const label = price !== null ? 'Buy on ' + sName(k) + ' for ' + fmt(price) : 'Check the price on ' + sName(k);
      return go ? '<a class="' + cls + '" ' + goAttrs(go) + ' aria-label="' + label + '">' + inner + '</a>' : '<div class="' + cls + '">' + inner + '</div>';
    }).join('') + '</div>';
  }

  /* ---- today's deals ---- */
  let filter = 'all';
  function card(p) {
    const go = p.best !== null ? (p.win === 'a' ? p.goA : p.goF) : null;
    return '<article class="card" data-id="' + p.id + '">' +
      '<div class="card-head">' + thumb(p) + '<div><h3><a href="' + esc(p.url) + '">' + esc(p.name) + '</a></h3><small>' + esc(p.spec) + '</small></div>' + seal(p) + '</div>' +
      storeRows(p) + meter(p, true) +
      '<div class="card-foot">' + (go ? '<a class="btn btn-rani" ' + goAttrs(go) + '>Buy on ' + sName(p.win) + '</a>' : '<a class="btn btn-ghost" href="' + esc(p.url) + '">See prices</a>') +
      '<button class="ibtn" data-act="save" aria-pressed="' + !!bucket[p.id] + '" aria-label="Save ' + esc(p.name) + '">' + BUCKET + '</button>' +
      (STATIC ? '' : '<button class="ibtn" data-act="up" aria-pressed="' + voted.has(String(p.id)) + '" aria-label="Like this deal">' + UP + '<span class="num">' + p.up + '</span></button>') + '</div></article>';
  }
  let showAll = false;
  const PAGE = 6;
  function renderGrid() {
    const grid = $('#grid'); if (!grid) return;
    if (!ALL.length) { grid.innerHTML = noProducts; return; }
    const list = ALL.filter(p => filter === 'all' || p.cat === filter).sort(sorters[$('#sort').value]);
    const shown = showAll ? list : list.slice(0, PAGE);
    grid.innerHTML = shown.map(card).join('');
    const c = $('#dealCount'); if (c) c.textContent = list.length + (list.length === 1 ? ' deal' : ' deals');
    let more = $('#moreDeals');
    if (!more) { grid.insertAdjacentHTML('afterend', '<div class="more-row"><button class="btn btn-ghost" id="moreDeals" type="button"></button></div>'); more = $('#moreDeals'); more.addEventListener('click', () => { showAll = true; renderGrid(); }); }
    more.parentNode.hidden = list.length <= shown.length;
    more.textContent = 'Show all ' + list.length + ' deals';
  }
  window.__ibGrid = renderGrid;
  (function () {
    const f = $('#filters'); if (!f) return;
    f.innerHTML = [['all', 'All']].concat(usedCats.map(k => [k, CATS[k]])).map(x => '<button type="button" class="chip" data-f="' + esc(x[0]) + '" aria-pressed="' + (x[0] === 'all') + '">' + esc(x[1]) + '</button>').join('');
    f.addEventListener('click', e => { const b = e.target.closest('[data-f]'); if (!b) return; filter = b.dataset.f; showAll = false; f.querySelectorAll('.chip').forEach(c => c.setAttribute('aria-pressed', c === b)); renderGrid(); });
    $('#sort').addEventListener('change', renderGrid);
    $('#grid').addEventListener('click', async e => {
      const b = e.target.closest('[data-act]'); if (!b) return;
      const p = byId(b.closest('.card').dataset.id);
      if (b.dataset.act === 'save') { b.setAttribute('aria-pressed', toggleSave(p.id, p.name, p.url)); return; }
      b.disabled = true;
      const r = await api('vote', { id: p.id });
      b.disabled = false;
      if (r.error) return toast(r.error);
      p.up = r.count; r.on ? voted.add(String(p.id)) : voted.delete(String(p.id));
      b.setAttribute('aria-pressed', r.on); b.querySelector('.num').textContent = r.count;
    });
    renderGrid();
  })();

  /* ---- finder ---- */
  (function () {
    const form = $('#quizForm'); if (!form) return;
    if (!P.length) { form.closest('.quiz').innerHTML = noProducts; return; }
    const PRI = TRACK ? { score: 'Best deal', price: 'Lowest price', save: 'Biggest saving' } : { price: 'Lowest price', save: 'Biggest saving' };
    $('#qCat').innerHTML = pricedCats.map((k, i) => '<input type="radio" name="qcat" id="qc_' + esc(k) + '" value="' + esc(k) + '"' + (i ? '' : ' checked') + '><label for="qc_' + esc(k) + '">' + esc(CATS[k]) + '</label>').join('');
    $('#qPri').innerHTML = Object.keys(PRI).map((k, i) => '<input type="radio" name="qpri" id="qp_' + k + '" value="' + k + '"' + (i ? '' : ' checked') + '><label for="qp_' + k + '">' + PRI[k] + '</label>').join('');
    const val = n => form.querySelector('[name=' + n + ']:checked').value;
    function setRange() {
      const list = P.filter(p => p.cat === val('qcat')).map(p => p.best), hi = Math.max.apply(null, list), lo = Math.min.apply(null, list);
      const step = hi > 5000 ? 500 : 100, min = Math.max(step, Math.floor(lo * .7 / step) * step), max = Math.ceil(hi * 1.1 / step) * step, b = $('#qBudget');
      b.min = min; b.max = max; b.step = step; b.value = max;
      $('#qMin').textContent = fmt(min); $('#qMax').textContent = fmt(max);
    }
    function render() {
      const cat = val('qcat'), bud = +$('#qBudget').value;
      $('#qVal').textContent = 'Up to ' + fmt(bud);
      const all = P.filter(p => p.cat === cat), hit = all.filter(p => p.best <= bud).sort(sorters[val('qpri')]).slice(0, 3);
      if (!hit.length) { $('#matches').innerHTML = '<div class="empty">Nothing in ' + esc(CATS[cat]) + ' under ' + fmt(bud) + '. Slide the budget up to ' + fmt(Math.min.apply(null, all.map(p => p.best))) + ' to see the first match.</div>'; return; }
      $('#matches').innerHTML = '<p class="eyebrow">Your top ' + hit.length + '</p>' + hit.map((p, i) => '<a class="match" href="' + esc(p.url) + '"><span class="rank">' + (i + 1) + '</span><div><strong>' + esc(p.name) + '</strong><small>' + esc(p.spec) + '</small>' + seal(p) + '</div><div class="right"><span class="num"><strong>' + fmt(p.best) + '</strong></span><small>on ' + sName(p.win) + '</small><small>' + esc(asOf(p)) + '</small></div></a>').join('');
    }
    form.addEventListener('input', e => { if (e.target.name === 'qcat') setRange(); render(); });
    form.addEventListener('submit', e => e.preventDefault());
    setRange(); render();
  })();

  /* ---- price tools ---- */
  const optHtml = pricedCats.map(k => '<optgroup label="' + esc(CATS[k]) + '">' + P.filter(p => p.cat === k).map(p => '<option value="' + p.id + '">' + esc(p.name) + '</option>').join('') + '</optgroup>').join('');
  function chart(p) {
    if (p.hist.length < 2) return '<p class="note">The price chart appears once we have tracked this product for two days.</p>';
    const W = 400, H = 180, L = 6, R = 6, T = 22, B = 26, mn = Math.min.apply(null, p.hist), mx = Math.max.apply(null, p.hist), sp = (mx - mn) || 1, n = p.hist.length - 1;
    const X = i => L + i * (W - L - R) / n, Y = v => T + (H - T - B) * (1 - (v - mn) / sp), pts = p.hist.map((v, i) => X(i).toFixed(1) + ',' + Y(v).toFixed(1)).join(' '), ya = Y(p.avg).toFixed(1);
    return '<svg class="chart" viewBox="0 0 ' + W + ' ' + H + '" role="img" aria-label="' + p.days + '-day price history. High ' + fmt(mx) + ', low ' + fmt(mn) + ', average ' + fmt(p.avg) + ', today ' + fmt(p.best) + '.">' +
      '<polygon class="area" points="' + L + ',' + (H - B) + ' ' + pts + ' ' + (W - R) + ',' + (H - B) + '"/><line class="avg" x1="' + L + '" x2="' + (W - R) + '" y1="' + ya + '" y2="' + ya + '"/><polyline class="line" points="' + pts + '"/>' +
      '<circle cx="' + X(n) + '" cy="' + Y(p.best).toFixed(1) + '" r="4"/>' +
      '<text x="' + L + '" y="13">High ' + fmt(mx) + '</text><text x="' + (W - R) + '" y="13" text-anchor="end">Low ' + fmt(mn) + '</text>' +
      '<text x="' + L + '" y="' + (H - 6) + '">' + p.days + ' days ago</text><text x="' + (W / 2) + '" y="' + (H - 6) + '" text-anchor="middle">- - avg ' + fmt(p.avg) + '</text><text x="' + (W - R) + '" y="' + (H - 6) + '" text-anchor="end">Today</text></svg>';
  }
  function advice(p) {
    if (p.score === null) return 'We started tracking this recently. We can judge the price after 7 days.';
    const pc = Math.round(Math.abs(1 - p.best / p.avg) * 100);
    return p.score >= 8 ? "Today's price is " + pc + '% below its usual price. A good time to buy.' : p.score >= 5 ? 'About its usual price. Buy if you need it now, or set an alert if you can wait.' : "Today's price is " + pc + '% above its usual price. Set an alert and wait for a drop.';
  }
  (function () {
    const form = $('#chkForm'); if (!form) return;
    const out = $('#chkOut'), pick = $('#chkPick');
    if (!P.length) { form.closest('.panel').insertAdjacentHTML('beforeend', noProducts); form.hidden = true; return; }
    function show(p, note, warn) {
      out.innerHTML = (note ? '<p class="note' + (warn ? ' warn' : '') + '">' + esc(note) + '</p>' : '') + (p ?
        '<div class="row" style="justify-content:space-between;align-items:flex-start;margin-top:16px"><h3 style="flex:1;min-width:0"><a href="' + esc(p.url) + '">' + esc(p.name) + '</a></h3>' + seal(p) + '</div>' +
        '<p class="verdict">' + advice(p) + '</p>' + chart(p) +
        '<div class="stats"><div><small>Today on ' + sName(p.win) + '</small><strong>' + fmt(p.best) + '</strong></div><div><small>Usual price</small><strong>' + fmt(p.avg) + '</strong></div><div><small>Lowest seen</small><strong>' + fmt(p.low) + '</strong></div><div><small>Deal score</small><strong>' + (p.score === null ? 'Soon' : p.score + '/10') + '</strong></div></div>' +
        '<div class="row"><a class="btn btn-ghost" href="' + esc(p.url) + '">Get a price alert</a></div>' : '');
    }
    pick.innerHTML = optHtml;
    const first = P.slice().sort(sorters.score)[0]; pick.value = first.id; show(first);
    pick.addEventListener('change', () => show(byId(pick.value)));
    form.addEventListener('submit', async e => {
      e.preventDefault();
      const u = $('#chkUrl').value.trim();
      if (!u) return show(byId(pick.value), 'Paste a product link above, or pick a product from the list.', true);
      if (!/(amazon\.|amzn\.|flipkart\.|fkrt\.)/i.test(u)) return show(null, 'That is not an Amazon or Flipkart link. Check the link and try again.', true);
      const r = await api('check', { url: u });
      if (r.error) return show(null, r.error, true);
      if (!r.found) return show(null, r.message, true);
      const p = P.find(x => x.slug === r.slug);
      if (p) { pick.value = p.id; show(p); } else show(null, 'We track that product but have no price for it right now.', true);
    });
  })();
  (function () {
    const A = $('#cmpA'), B = $('#cmpB'), out = $('#cmpOut'); if (!A) return;
    if (P.length < 2) { out.innerHTML = '<div class="empty" style="margin-top:14px">Comparing works once at least two products are listed.</div>'; A.disabled = B.disabled = true; return; }
    function render() {
      const a = byId(A.value), b = byId(B.value);
      if (a === b) { out.innerHTML = '<div class="empty" style="margin-top:14px">Pick two different products to compare.</div>'; return; }
      const w = sc(a) !== sc(b) ? (sc(a) > sc(b) ? a : b) : (a.best <= b.best ? a : b);
      const row = (label, fa, fb, better) => '<tr><th scope="row">' + label + '</th><td class="' + (better === a ? 'better' : '') + '">' + fa + '</td><td class="' + (better === b ? 'better' : '') + '">' + fb + '</td></tr>';
      const lower = (x, y) => x === y ? null : (x < y ? a : b);
      out.innerHTML = '<div class="cmp"><table><thead><tr><td></td><th scope="col">' + esc(a.name) + '</th><th scope="col">' + esc(b.name) + '</th></tr></thead><tbody>' +
        row('Specs', esc(a.spec), esc(b.spec), null) + row('Price', fmt(a.best) + ' <small class="asof">' + esc(asOf(a)) + '</small>', fmt(b.best) + ' <small class="asof">' + esc(asOf(b)) + '</small>', lower(a.best, b.best)) + row('Cheaper on', sName(a.win), sName(b.win), null) +
        (TRACK ? row('Lowest seen', fmt(a.low), fmt(b.low), null) + row('Verdict', seal(a), seal(b), null) : '') +
        '</tbody></table></div><p class="verdict hi">Better deal today: ' + esc(w.name) + '.</p><p class="tally">This compares today\'s prices, not which product suits you better.</p><p class="price-note">Product prices and availability are accurate as of the date/time indicated and are subject to change.</p>';
    }
    A.innerHTML = optHtml; B.innerHTML = optHtml; A.value = P[0].id; B.value = P[1].id;
    A.addEventListener('change', render); B.addEventListener('change', render); render();
  })();

  /* ---- guess the price ---- */
  function rng(seed) { let t = seed; return () => { t = t + 0x6D2B79F5 | 0; let r = Math.imul(t ^ t >>> 15, 1 | t); r = r + Math.imul(r ^ r >>> 7, 61 | r) ^ r; return ((r ^ r >>> 14) >>> 0) / 4294967296; }; }
  (function () {
    const box = $('#game'); if (!box) return;
    if (!P.length) { box.innerHTML = '<h3>Guess the price</h3>' + noProducts; return; }
    let gi = new Date().getDate() % P.length, done = false, tally = store.get('tally', { n: 0, hit: 0 });
    const s = $('#gSlider');
    const showTally = () => $('#gTally').textContent = tally.n ? 'Your score: ' + tally.hit + ' of ' + tally.n + ' guesses within 15%' : '';
    function load() {
      const p = P[gi], r = rng(gi * 31 + new Date().getDate()), step = p.best > 5000 ? 100 : 10;
      const min = Math.max(step, Math.round(p.best * (.3 + r() * .3) / step) * step), max = Math.round(p.best * (1.5 + r() * .6) / step) * step;
      s.min = min; s.max = max; s.step = step; s.value = Math.round((min + (max - min) * r()) / step) * step; s.disabled = false; done = false;
      $('#gIco').outerHTML = thumb(p).replace('class="ico', 'id="gIco" class="ico');
      $('#gName').textContent = p.name; $('#gSpec').textContent = p.spec; $('#gVal').textContent = fmt(s.value);
      $('#gReveal').hidden = true; $('#gLock').disabled = false; showTally();
    }
    s.addEventListener('input', () => $('#gVal').textContent = fmt(s.value));
    $('#gLock').addEventListener('click', () => {
      if (done) return; done = true;
      const p = P[gi], g = +s.value, d = Math.abs(g - p.best), pc = d / p.best;
      const msg = pc <= .05 ? 'Ekdum sahi! Spot on.' : pc <= .15 ? 'Close! Off by ' + fmt(d) + '.' : 'Off by ' + fmt(d) + '. ' + (g > p.best ? 'It is cheaper than you think.' : 'It costs more than you guessed.');
      $('#gReveal').innerHTML = '<strong>' + msg + '</strong><p>Real price: <span class="num">' + fmt(p.best) + '</span> on ' + sName(p.win) + ', ' + esc(asOf(p)) + '. <a href="' + esc(p.url) + '">See the deal</a></p>';
      $('#gReveal').hidden = false; s.disabled = true; $('#gLock').disabled = true;
      tally.n++; if (pc <= .15) tally.hit++; store.set('tally', tally); showTally(); if (pc <= .05) confetti();
    });
    $('#gNext').addEventListener('click', () => { gi = (gi + 1) % P.length; load(); });
    load();
  })();

  /* ---- poll ---- */
  (function () {
    if (STATIC) { const pp = $('#poll'); if (pp) pp.remove(); return; }
    const box = $('#pollOpts'); if (!box || !IB.poll) return;
    const poll = IB.poll;
    function render() {
      const tot = poll.options.reduce((sum, o) => sum + o.votes, 0), has = poll.voted !== null && poll.voted !== undefined;
      box.innerHTML = poll.options.map(o => {
        const pc = tot ? Math.round(o.votes / tot * 100) : 0;
        return '<button class="opt' + (poll.voted === o.id ? ' mine' : '') + '" data-o="' + o.id + '"' + (has ? ' disabled' : '') + '><i class="bar" data-w="' + (has ? pc : 0) + '"></i><span><span>' + esc(o.label) + '</span>' + (has ? '<strong class="num">' + pc + '%</strong>' : '') + '</span></button>';
      }).join('');
      if (has) $('#pollNote').textContent = tot + (tot === 1 ? ' vote' : ' votes') + ' so far. Thanks for voting.';
      requestAnimationFrame(() => box.querySelectorAll('.bar').forEach(b => b.style.width = b.dataset.w + '%'));
    }
    box.addEventListener('click', async e => {
      const b = e.target.closest('[data-o]'); if (!b || b.disabled) return;
      const r = await api('poll', { option: b.dataset.o });
      if (r.error) return toast(r.error);
      poll.options = r.options; poll.voted = r.voted; render();
    });
    render();
  })();

  function confetti() {
    const c = $('#fx'); if (reduced || !c) return;
    const x = c.getContext('2d'); c.width = innerWidth; c.height = innerHeight;
    const col = ['#F2A900', '#C2185B', '#2452D0', '#0B7F57'];
    const bits = Array.from({ length: 90 }, () => ({ x: innerWidth / 2, y: innerHeight * .55, vx: (Math.random() - .5) * 14, vy: -Math.random() * 15 - 4, s: 4 + Math.random() * 6, c: col[Math.random() * 4 | 0] }));
    let f = 0;
    (function step() { x.clearRect(0, 0, c.width, c.height); bits.forEach(b => { b.x += b.vx; b.y += b.vy; b.vy += .45; x.fillStyle = b.c; x.fillRect(b.x, b.y, b.s, b.s * .6); }); if (++f < 110) requestAnimationFrame(step); else x.clearRect(0, 0, c.width, c.height); })();
  }
})();
