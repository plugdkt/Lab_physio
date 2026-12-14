// SSP_UP: stands in for the artifact runtime's window.claude.use('db') so index.html runs unchanged,
// but reads and writes the SSP_UP database on SQL Server through /api/docs.
// Other people's changes arrive by polling every few seconds (304 when nothing changed).
(() => {
  const API = 'api/docs', POLL_MS = 4000;
  let cache = {};          // "col/id" -> JSON string as the server has it
  let ver = null, loaded = false, pending = 0, epoch = 0, timer = 0;
  const subs = {};         // col -> [{cb, err, init}]
  const enc = p => p.split('/').map(encodeURIComponent).join('/');
  const colOf = p => p.slice(0, p.indexOf('/')), idOf = p => p.slice(p.indexOf('/') + 1);
  const change = (type, p, s) => ({ type, doc: { id: idOf(p), data: () => JSON.parse(s) } });
  const snap = list => ({ docChanges: () => list, metadata: { fromCache: false, hasPendingWrites: pending > 0 } });

  function deliverInit(c, sub) {
    const list = [];
    for (const p in cache) if (colOf(p) === c) list.push(change('added', p, cache[p]));
    sub.init = true;
    try { sub.cb(snap(list)); } catch (e) { console.error(e); }
  }

  async function poll() {
    const e0 = epoch;
    try {
      const r = await fetch(API, { cache: 'no-store', headers: ver !== null ? { 'If-None-Match': '"' + ver + '"' } : {} });
      if (r.status === 304) return;
      if (r.status === 401) { if (window.SSP_AUTH && SSP_AUTH.me) location.reload(); return; }   // session ended: back to the login screen
      if (!r.ok) throw new Error('HTTP ' + r.status);
      const j = await r.json();
      if (pending || e0 !== epoch) return;           // a save ran meanwhile: take the next poll instead
      const next = {};
      for (const p in j.docs) next[p] = JSON.stringify(j.docs[p]);
      const byCol = {};
      const add = (c, x) => (byCol[c] || (byCol[c] = [])).push(x);
      for (const p in next) if (cache[p] !== next[p]) add(colOf(p), change(p in cache ? 'modified' : 'added', p, next[p]));
      for (const p in cache) if (!(p in next)) add(colOf(p), change('removed', p, cache[p]));
      cache = next; ver = j.v;
      const first = !loaded; loaded = true;
      for (const c in subs) for (const s of subs[c]) {
        if (!s.init) deliverInit(c, s);
        else if (!first && byCol[c]) { try { s.cb(snap(byCol[c])); } catch (e) { console.error(e); } }
      }
    } catch (e) {
      if (!loaded) for (const c in subs) for (const s of subs[c]) if (s.err) s.err(e);
      console.warn('SSP_UP db poll failed', e);
    }
  }

  async function write(path, method, body) {
    pending++; epoch++;
    try {
      const r = await fetch(API + '/' + enc(path), { method, headers: body ? { 'Content-Type': 'application/json' } : {}, body });
      if (!r.ok) { const e = new Error('HTTP ' + r.status); e.code = 'http-' + r.status; throw e; }
      if (method === 'PUT') cache[path] = body; else delete cache[path];
    } finally { pending--; epoch++; }
  }

  const db = {
    collection: c => ({
      onSnapshot(cb, err) {
        const s = { cb, err, init: false };
        (subs[c] || (subs[c] = [])).push(s);
        if (loaded) queueMicrotask(() => { if (!s.init) deliverInit(c, s); });
        return () => { subs[c] = subs[c].filter(x => x !== s); };
      }
    }),
    doc: path => ({
      set: d => write(path, 'PUT', JSON.stringify(d)),
      delete: () => write(path, 'DELETE')
    })
  };

  function start() { if (timer) return; poll(); timer = setInterval(() => { if (!document.hidden) poll(); }, POLL_MS); }
  document.addEventListener('visibilitychange', () => { if (!document.hidden && timer) poll(); });
  window.claude = window.claude || {};
  // not signed in while login is required: no data is fetched; the page shows its login screen
  const locked = () => !!(window.SSP_AUTH && SSP_AUTH.required && !SSP_AUTH.me);
  window.claude.use = async name => { if (name === 'db' && !locked()) { start(); return db; } return null; };
})();
