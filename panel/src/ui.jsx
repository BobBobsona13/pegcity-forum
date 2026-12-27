import { useCallback, useEffect, useId, useRef, useState, useSyncExternalStore } from 'react';
import { ask, boot } from './api.js';

/* ---------- small things ---------- */
const paths = {
  menu: 'M3 5.5h14M3 10h14M3 14.500h14', close: 'm5 5 10 10M15 5 5 15', moon: 'M16.500 12A7 7 0 0 1 8 3.500a7 7 0 1 0 8.500 8.500z', sun: 'M10 6.600a3.400 3.400 0 1 0 0 6.800 3.400 3.400 0 0 0 0-6.800M10 2v2M10 16v2M2 10h2M16 10h2M4.300 4.300l1.400 1.400M14.300 14.300l1.400 1.400M4.300 15.700l1.400-1.400M14.300 5.700l1.400-1.400',
  lock: 'M5.500 9h9A1.500 1.500 0 0 1 16 10.500v5a1.500 1.500 0 0 1-1.500 1.500h-9A1.500 1.500 0 0 1 4 15.500v-5A1.500 1.500 0 0 1 5.500 9M6.800 9V6.500a3.200 3.200 0 0 1 6.400 0V9', find: 'M8.500 3a5.500 5.500 0 1 0 0 11 5.500 5.500 0 0 0 0-11M12.600 12.600 17 17', check: 'm4 10.500 4 4 8-9', warn: 'M10 3 2.500 16.500h15zM10 8.500v3.500M10 14.300h.01',
  plus: 'M10 4v12M4 10h12', down: 'm5 8 5 5 5-5', left: 'm12.500 4.500-5.500 5.500 5.500 5.500', right: 'm7.500 4.500 5.500 5.500-5.500 5.500', up: 'm5 12 5-5 5 5', grip: 'M7.500 5h.01M7.500 10h.01M7.500 15h.01M12.500 5h.01M12.500 10h.01M12.500 15h.01', edit: 'm4 16 .8-3.500 8.700-8.700a1.900 1.900 0 0 1 2.700 2.700L7.500 15.200z', bin: 'M4 5.500h12M8 5.500v-2h4v2M5.500 5.500l.8 11.500h7.400l.8-11.500M8.500 8.500v5.500M11.500 8.500v5.500',
  phone: 'M7.500 2.500h5A1.500 1.500 0 0 1 14 4v12a1.500 1.500 0 0 1-1.500 1.500h-5A1.500 1.500 0 0 1 6 16V4a1.500 1.500 0 0 1 1.500-1.500M9.500 15h1', screen: 'M3.500 4h13v9h-13zM7 16.500h6M10 13v3.500', eye: 'M2 10s3-5.500 8-5.500S18 10 18 10s-3 5.500-8 5.500S2 10 2 10M10 7.700a2.300 2.300 0 1 0 0 4.600 2.300 2.300 0 0 0 0-4.600', mail: 'M4 4.500h12A1.500 1.500 0 0 1 17.500 6v8.500A1.500 1.500 0 0 1 16 16H4a1.500 1.500 0 0 1-1.500-1.500V6A1.500 1.500 0 0 1 4 4.500M3 5.500l7 5.500 7-5.500',
  key: 'M7 9.500a3.500 3.500 0 1 0 0 7 3.500 3.500 0 0 0 0-7M9.500 10.500l7-7M13.500 6.500l2.500 2.500', out: 'M8.500 4H4v12h4.500M13 6.500l3.500 3.500-3.500 3.500M16.500 10H8', house: 'M3 9.500 10 3.500l7 6M5 8.500V16.500h10V8.500M8.500 16.500v-4h3v4', stop: 'M10 3a7 7 0 1 0 0 14 7 7 0 0 0 0-14M5.200 5.200l9.600 9.600', broom: 'M12 3 9 10M5.500 10.500l7 3-2 4-8-1.500zM5.500 10.500l1.300-2 6.600 2.800-.9 2.200', back: 'M8 5 3.500 9.500 8 14M4 9.500h7.500a5 5 0 0 1 5 5V16', list: 'M8 5h9M8 10h9M8 15h9M3.500 5h.01M3.500 10h.01M3.500 15h.01', window: 'M3.500 4h13v12h-13zM10 4v12M3.500 10h13', file: 'M5 2.500h6.500L15 6v11.500H5zM11.500 2.500V6H15', image: 'M4 3.500h12A1.500 1.500 0 0 1 17.500 5v10a1.500 1.500 0 0 1-1.500 1.500H4A1.500 1.500 0 0 1 2.500 15V5A1.500 1.500 0 0 1 4 3.500zM3 15l4.500-4 3 2.500L14 10l3.500 3.500M7.200 7.500h.1', dot: 'M10 8.500a1.500 1.500 0 1 0 0 3 1.500 1.500 0 0 0 0-3', minus: 'M5 10h10', copy: 'M7 7h9v9H7zM13 7V4H4v9h3',
};
export const Icon = ({ n, className = 'size-5' }) => <svg viewBox="0 0 20 20" className={`${className} shrink-0`} fill="none" stroke="currentColor" strokeWidth={n === 'grip' ? 3 : 1.8} strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d={paths[n]} /></svg>;
export const Btn = ({ kind = '', icon, busy, className = '', children, ...p }) => <button type="button" {...p} disabled={p.disabled || busy} className={`btn ${kind} ${busy ? 'busy' : ''} ${className}`}>{icon && <Icon n={icon} className="size-[18px]" />}{children}</button>;
export const Square = ({ icon, label, className = '', ...p }) => <button type="button" aria-label={label} title={label} {...p} className={`grid size-10 shrink-0 place-items-center rounded-md hover:bg-paper-2 disabled:opacity-35 disabled:hover:bg-transparent ${className}`}><Icon n={icon} /></button>;
export const Face = ({ m, size = 32 }) => <img src={m.face} alt="" width={size} height={size} loading="lazy" className="av" style={{ width: size, height: size }} />;
export const img = (n) => `${boot.base}/assets/img/${n}.webp`;
export const many = (n, one, more) => `${n.toLocaleString('en')} ${n === 1 ? one : more}`;
export const size = (b) => { for (const [n, u] of [[2 ** 30, 'GB'], [2 ** 20, 'MB'], [1024, 'KB']]) if (b >= n) return `${(b / n).toLocaleString('en', { maximumFractionDigits: b / n < 10 ? 1 : 0 })} ${u}`; return `${b} bytes`; };
export const day = (t, more) => new Date(t * 1000).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', ...(new Date(t * 1000).getFullYear() !== new Date().getFullYear() && { year: 'numeric' }), ...more });
export const full = (t) => new Date(t * 1000).toLocaleString('en-GB', { dateStyle: 'full', timeStyle: 'short' });
export function ago(t) {
  const s = Math.max(0, Date.now() / 1000 - t);
  if (s < 60) return 'just now'; if (s < 3600) return `${Math.floor(s / 60)} min ago`; if (s < 86400) return many(Math.floor(s / 3600), 'hour ago', 'hours ago'); if (s < 86400 * 7) return many(Math.floor(s / 86400), 'day ago', 'days ago');
  return day(t);
}
export const When = ({ t, never = 'never' }) => (t ? <time dateTime={new Date(t * 1000).toISOString()} title={full(t)}>{ago(t)}</time> : never);

/** Is the window at least this wide? */
export const useWide = (px) => { const q = matchMedia(`(min-width: ${px}px)`); return useSyncExternalStore((f) => { q.addEventListener('change', f); return () => q.removeEventListener('change', f); }, () => q.matches); };

/* ---------- where we are: #members/5?tab=log ---------- */
const read = () => window.location.hash;
export function useRoute() {
  const h = useSyncExternalStore((f) => { addEventListener('hashchange', f); return () => removeEventListener('hashchange', f); }, read).slice(1), [p, q] = h.split('?');
  const parts = p.split('/').filter(Boolean);
  return { screen: parts[0] || 'overview', rest: parts.slice(1), query: Object.fromEntries(new URLSearchParams(q ?? '')) };
}
export const to = (path, query) => { const q = new URLSearchParams(Object.entries(query ?? {}).filter(([, v]) => v !== '' && v != null)).toString(); return `#${path}${q ? `?${q}` : ''}`; };
export const go = (path, query, replace) => { const h = to(path, query); if (replace) { history.replaceState(null, '', h); dispatchEvent(new HashChangeEvent('hashchange')); } else location.hash = h; };

/* ---------- things that are not saved yet ---------- */
const unsaved = new Map(), page = (h) => h.slice(1).split('?')[0];
/** Asks before somebody leaves with changes that are not saved. "within" is the part of the town hall they stay alive in. */
export function useUnsaved(on, within) {
  useEffect(() => { if (!on) return undefined; const me = {}, stop = (e) => { e.preventDefault(); }; unsaved.set(me, within ?? page(location.hash)); addEventListener('beforeunload', stop); return () => { unsaved.delete(me); removeEventListener('beforeunload', stop); }; }, [on, within]);
}
const loses = () => { const p = page(location.hash); return [...unsaved.values()].some((w) => p !== w && !p.startsWith(`${w}/`)); };
let last = location.hash;
addEventListener('hashchange', (e) => {
  if (loses()) {
    const want = location.hash; e.stopImmediatePropagation(); history.replaceState(null, '', last || '#');
    confirm2({ title: 'Leave without saving?', text: 'Your changes will be lost.', yes: 'Leave', kind: 'red', no: 'Stay' }).then((y) => { if (y) { unsaved.clear(); last = want; history.replaceState(null, '', want); dispatchEvent(new HashChangeEvent('hashchange')); } });
  } else last = location.hash;
}, true);

/* ---------- asking the server ---------- */
/** Loads something and keeps the old answer on the screen while a new one is on its way. */
export function useLoad(path, data = {}, { every = 0 } = {}) {
  const k = `${path} ${JSON.stringify(data)}`, [s, set] = useState({ k: '', data: null, error: null }), live = useRef(k); live.current = k;
  const load = useCallback((quiet) => ask('GET', path, data, { quiet }).then((d) => { if (live.current === k) set({ k, data: d, error: null }); }, (e) => { if (live.current === k && !quiet) set((o) => ({ ...o, k, error: e })); }), [k]);
  useEffect(() => { load(false); }, [load]);
  useEffect(() => { if (!every) return undefined; const t = setInterval(() => { if (!document.hidden) load(true); }, every * 1000); return () => clearInterval(t); }, [load, every]);
  return { data: s.data, error: s.error, loading: s.k !== k, again: () => load(false), set: (f) => set((o) => ({ ...o, data: typeof f === 'function' ? f(o.data) : f })) };
}
/** Runs something that changes the town, shows what the server said, and gives back its answer or null. */
export function useDo() {
  const [busy, setBusy] = useState(''), [bad, setBad] = useState({});
  const run = async (path, data, { name = path, quietly = false } = {}) => {
    setBusy(name); setBad({});
    try { const r = await ask('POST', path, data); if (r.said && !quietly) say(r.said); return r; }
    catch (e) { setBad(Object.keys(e.fields).length ? e.fields : { form: e.message, code: e.code }); if (!Object.keys(e.fields).length || e.fields.form) say(e.fields.form ?? e.message, true); return null; }
    finally { setBusy(''); }
  };
  return { busy, bad, run, setBad };
}

/* ---------- short messages at the bottom ---------- */
let said = []; const hear = new Set(); let count = 0;
export function say(text, bad = false) { const id = ++count; said = [...said.filter((x) => x.bad && x.text !== text).slice(-1), { id, text, bad }]; hear.forEach((f) => f()); setTimeout(() => hush(id), bad ? 9000 : 4500); }
const hush = (id) => { said = said.filter((x) => x.id !== id); hear.forEach((f) => f()); };
export function Said() {
  const list = useSyncExternalStore((f) => { hear.add(f); return () => hear.delete(f); }, () => said), at = useRef(null);
  useEffect(() => { const p = at.current; if (!p?.showPopover) return; try { p.hidePopover(); } catch {} if (list.length) p.showPopover(); }, [list]);   // above an open dialog too
  return <div ref={at} popover="manual" role="status" className="fixed inset-x-4 top-[72px] bottom-auto m-auto w-auto lg:top-4 max-w-lg space-y-2 bg-transparent pointer-events-none">{list.map((s) => <p key={s.id} className={`flex items-center gap-3 px-4 py-3 font-semibold shadow-lg ${s.bad ? 'bg-[#8f2318] text-white' : 'bg-[#0e393a] text-white ring-1 ring-white/20'}`}><Icon n={s.bad ? 'warn' : 'check'} /><span className="flex-1">{s.text}</span><button type="button" aria-label="Close" onClick={() => hush(s.id)} className="pointer-events-auto -m-2 p-2"><Icon n="close" className="size-4" /></button></p>)}</div>;
}

/* ---------- dialogs ---------- */
export function Sheet({ title, onClose, children, wide }) {
  const at = useRef(null), id = useId(), touched = useRef(false);
  useEffect(() => { const d = at.current, before = document.activeElement; d.showModal(); return () => { d.close(); before?.focus?.(); }; }, []);
  return <dialog ref={at} className="sheet" style={wide && { '--wide': `${wide}px` }} aria-labelledby={id} onCancel={(e) => { e.preventDefault(); onClose(); }} onInput={() => { touched.current = true; }} onPointerDown={(e) => { if (e.target === at.current && !touched.current) { const r = at.current.getBoundingClientRect(); if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) onClose(); } }}>
    <div className="mb-4 flex items-start gap-4"><h2 id={id} className="flex-1 pt-1 text-2xl">{title}</h2><Square icon="close" label="Close" onClick={onClose} className="-mt-1 -mr-2" /></div>{children}
  </dialog>;
}
let showConfirm = null;
/** A question with two answers. @returns {Promise<boolean>} */
export const confirm2 = (o) => new Promise((done) => { showConfirm ? showConfirm({ ...o, done }) : done(false); });
export function Confirm() {
  const [o, set] = useState(null); useEffect(() => { showConfirm = set; return () => { showConfirm = null; }; }, []);
  if (!o) return null; const end = (y) => { set(null); o.done(y); };
  return <Sheet title={o.title} onClose={() => end(false)}>{o.text && <p className="mb-6 text-soft">{o.text}</p>}<div className="flex flex-wrap gap-3"><Btn kind={o.kind} onClick={() => end(true)}>{o.yes}</Btn><Btn kind="plain" onClick={() => end(false)}>{o.no ?? 'Cancel'}</Btn></div></Sheet>;
}

/* ---------- forms ---------- */
export function Field({ label, hint, bad, className = '', children }) {
  const id = useId(), under = hint || bad ? `${id}-u` : undefined;
  return <div className={`grid content-start gap-1.5 ${className}`}><label htmlFor={id} className="font-semibold">{label}</label>{typeof children === 'function' ? children({ id, 'aria-describedby': under, 'aria-invalid': bad ? true : undefined }) : children}{(hint || bad) && <p id={under} className={`text-[15px] ${bad ? 'font-semibold text-red' : 'text-soft'}`}>{bad || hint}</p>}</div>;
}
export const Text = ({ label, hint, bad, className, value, set, ...p }) => <Field {...{ label, hint, bad, className }}>{(x) => <input type="text" autoComplete="off" {...p} {...x} value={value} onChange={(e) => set(e.target.value)} className="in" />}</Field>;
export const Area = ({ label, hint, bad, className, value, set, rows = 5, ...p }) => <Field {...{ label, hint, bad, className }}>{(x) => <textarea rows={rows} {...p} {...x} value={value} onChange={(e) => set(e.target.value)} className="in resize-y" />}</Field>;
export const Pick = ({ label, hint, bad, className, value, set, children, ...p }) => <Field {...{ label, hint, bad, className }}>{(x) => <select {...p} {...x} value={value} onChange={(e) => set(e.target.value)} className="in">{children}</select>}</Field>;
export const Tick = ({ label, hint, on, set, className = '', ...p }) => <label className={`flex min-w-0 items-start gap-2.5 ${p.disabled ? 'opacity-60' : 'cursor-pointer'} ${className}`}><input type="checkbox" checked={on} onChange={(e) => set(e.target.checked)} {...p} className="mt-px" /><span className="min-w-0 [overflow-wrap:anywhere]"><span className="font-semibold">{label}</span>{hint && <span className="block text-[15px] text-soft">{hint}</span>}</span></label>;
export function Seg({ label, value, set, options, className = '' }) {
  const n = useId();
  return <fieldset className={`flex flex-wrap gap-1 ${className}`}><legend className="sr-only">{label}</legend>{options.map(([v, text, count]) => <label key={v} className="cursor-pointer rounded-md px-3 py-2 font-semibold hover:bg-white/10 has-checked:bg-mat-ink has-checked:text-[#17323a] has-focus-visible:outline-3 has-focus-visible:outline-sun"><input type="radio" name={n} checked={value === v} onChange={() => set(v)} className="sr-only" />{text}{count !== undefined && <span className="ml-1.5 font-normal tabular-nums opacity-80">{count.toLocaleString('en')}</span>}</label>)}</fieldset>;
}

/* ---------- a deck with something on it ---------- */
export const Deck = ({ children, className = '', stand }) => <div className={className}>{stand}<section className="quay"><div className="face">{children}</div></section></div>;
export const Head = ({ title, children, className = '' }) => <div className={`flex min-h-14 flex-wrap items-center gap-x-4 gap-y-2 px-5 pt-4 pb-3 ${className}`}><h2 className="grow basis-44 text-xl">{title}</h2>{children}</div>;
export const Wait = ({ rows = 6 }) => <div className="space-y-3 p-5" aria-label="Loading" role="status">{Array.from({ length: rows }, (_, i) => <div key={i} className="wait h-7" style={{ width: `${92 - (i * 17) % 40}%` }} />)}</div>;
export const Failed = ({ error, again }) => <div className="p-6"><h2 className="text-xl">{error.code === 'forbidden' ? 'No access' : 'Could not load'}</h2><p className="mt-2 mb-5 text-soft">{error.message}</p>{error.code !== 'forbidden' && <Btn onClick={again}>Try again</Btn>}</div>;
export function Pager({ page, pages, href }) {
  if (pages < 2) return null; const show = [...new Set([1, page - 1, page, page + 1, pages])].filter((n) => n > 0 && n <= pages).sort((a, b) => a - b);
  return <nav aria-label="Pages" className="flex flex-wrap items-center gap-1 border-t border-line px-4 py-3">{show.map((n, i) => <span key={n} className="contents">{i > 0 && n - show[i - 1] > 1 && <span className="px-1 text-soft">…</span>}<a href={href(n)} aria-current={n === page ? 'page' : undefined} className="grid h-10 min-w-10 place-items-center rounded-md px-2 font-semibold tabular-nums hover:bg-paper-2 aria-[current]:bg-ink aria-[current]:text-paper">{n}</a></span>)}</nav>;
}
export const Tag = ({ children, kind = '' }) => <span className={`inline-flex items-center gap-1 rounded px-2 py-0.5 text-sm font-semibold whitespace-nowrap ${kind === 'red' ? 'bg-[#c9382a] text-white' : kind === 'sun' ? 'bg-sun text-dark' : 'bg-tag text-ink'}`}>{children}</span>;
