// Everything the panel asks the server. The door opens by itself when the hall was locked meanwhile, and the question is asked again.
const at = document.getElementById('hall');
export const boot = JSON.parse(at.dataset.boot);
let key = boot.key;
const listeners = new Set();
export const state = { open: boot.open > 0, out: false, until: Date.now() + boot.open * 1000 };
export const watch = (f) => { listeners.add(f); return () => listeners.delete(f); };
const tell = () => listeners.forEach((f) => f());

export const link = (path, query) => {
  const q = new URLSearchParams(query ?? {}).toString();
  return boot.base + (boot.pretty ? path + (q ? `?${q}` : '') : path === '/' ? '/' : `/index.php?${path}${q ? `&${q}` : ''}`);
};

export class Trouble extends Error {
  constructor(status, said) { super(said.error ?? 'Unexpected response from the server. Reload the page.'); this.status = status; this.code = said.code ?? ''; this.fields = said.fields ?? {}; }
}

async function send(path, init, quiet) {
  let r;
  try { r = await fetch(path, { credentials: 'same-origin', ...init, headers: { Accept: 'application/json', 'X-Form-Key': key, ...(quiet && { 'X-Quiet': '1' }), ...init?.headers } }); }
  catch { throw new Trouble(0, { error: 'The server does not respond. Check your connection and try again.' }); }
  let said; try { said = await r.json(); } catch { said = {}; }
  if (!r.ok || !said) throw new Trouble(r.status, said ?? {});
  if (typeof said.open === 'number') { state.until = Date.now() + said.open * 1000; const open = said.open > 0; if (open !== state.open) { state.open = open; tell(); } }
  return said;
}
const form = (fields) => ({ method: 'POST', body: new URLSearchParams(fields) });
const waiting = [];

export async function ask(how, to, data = {}, { quiet = false } = {}) {
  const path = `/hall/api/${to}`, go = () => (how === 'GET' ? send(link(path, clean(data)), {}, quiet) : send(link(path), form({ data: JSON.stringify(data) }), quiet));
  for (let tries = 0; ; tries++) {
    try { return await go(); }
    catch (e) {
      if (e.code === 'signedout') { state.out = true; tell(); throw e; }
      if (e.code === 'locked') { shut(); if (quiet) throw e; await new Promise((r) => waiting.push(r)); continue; }
      if (e.code === 'stale' && !tries) { key = (await send(link('/hall/api/boot'), {}, true)).key; continue; }
      throw e;
    }
  }
}
const clean = (o) => Object.fromEntries(Object.entries(o).filter(([, v]) => v !== '' && v !== undefined && v !== null && v !== 0));

export function shut() { if (state.open) { state.open = false; tell(); } }
export async function unlock(password) {
  const go = () => send(link('/hall/open'), form({ password }));
  let said; try { said = await go(); } catch (e) { if (e.code !== 'stale') throw e; key = await fresh(); said = await go(); }
  key = said.key; state.open = true; tell(); waiting.splice(0).forEach((f) => f());
}
/** Somebody signed in again in another tab: the page itself knows the new key. */
async function fresh() { const t = await (await fetch(link('/hall'), { credentials: 'same-origin' })).text(); const d = new DOMParser().parseFromString(t, 'text/html').getElementById('hall'); if (!d) throw new Trouble(401, { error: 'You are signed out. Sign in in another tab, then try again.' }); return JSON.parse(d.dataset.boot).key; }
export async function lock() { try { await send(link('/hall/shut'), form({})); } catch {} shut(); }
export async function setLight(night) { document.documentElement.dataset.theme = night ? 'night' : 'day'; try { await send(link('/light'), form({ light: night ? 'night' : 'day' })); } catch {} }
setInterval(() => { if (state.open && Date.now() > state.until) shut(); }, 5000);
