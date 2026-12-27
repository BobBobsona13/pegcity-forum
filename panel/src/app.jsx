import { useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { ask, boot, link, lock, setLight, state, watch } from './api.js';
import { Clock } from './clock.jsx';
import { Door } from './door.jsx';
import { Btn, Confirm, Face, Icon, Said, img, go, to, useRoute } from './ui.jsx';
import { Overview } from './screens/overview.jsx';
import { Members } from './screens/members.jsx';
import { Groups } from './screens/groups.jsx';
import { Boards } from './screens/boards.jsx';
import { Home } from './screens/home.jsx';
import { Things } from './screens/things.jsx';
import { Gallery } from './screens/gallery.jsx';
import { Settings } from './screens/settings.jsx';
import { Log } from './screens/log.jsx';
import { Server } from './screens/server.jsx';

export const screens = [
  { id: 'overview', name: 'Overview', is: Overview },
  { id: 'members', name: 'Members', job: 'admin.members', is: Members },
  { id: 'groups', name: 'Groups', job: 'admin.groups', is: Groups },
  { id: 'boards', name: 'Boards', job: 'admin.boards', is: Boards },
  { id: 'home', name: 'Front page', job: 'admin.home', is: Home },
  { id: 'things', name: 'Resources', job: 'admin.things', is: Things },
  { id: 'gallery', name: 'Gallery', job: 'admin.gallery', is: Gallery },
  { id: 'settings', name: 'Settings', job: 'admin.settings', is: Settings },
  { id: 'log', name: 'Log', job: 'admin.log', is: Log },
  { id: 'server', name: 'Server', job: 'admin.settings', is: Server },
];
const may = (s) => !s.job || boot.can[s.job];
const night = () => document.documentElement.dataset.theme === 'night';

function useLight() {
  const [on, set] = useState(night);
  return [on, () => { setLight(!on); set(!on); }];
}

/** The menu: ten drawers. The one you are in is pulled out. */
function Chest({ here, dark, counts, onPick }) {
  const i = screens.findIndex((s) => s.id === here), n = dark ? '-night' : '';
  return <nav aria-label="Admin panel" className="chest">
    {i >= 0 && <img key={here + n} className="pulled" style={{ top: 81 + 60.1 * i - 12 }} src={img(`chest-${i + 1}${n}`)} alt="" />}
    {screens.map((s, k) => {
      const at = { top: 81 + 60.1 * k }, c = counts?.[s.id];
      return may(s) ? <a key={s.id} href={to(s.id === 'overview' ? '' : s.id)} onClick={onPick} aria-current={s.id === here ? 'page' : undefined} className="drawer" style={at}><span>{s.name}{c > 0 && <b><span className="sr-only">, waiting: </span>{c > 99 ? '99+' : c}</b>}</span></a>
        : <div key={s.id} className="drawer" style={at} title="No access"><span className="opacity-60">{s.name}<Icon n="lock" className="ml-auto size-4" /></span></div>;
    })}
  </nav>;
}

/** Finds people, boards, shared things, albums and screens by name. Ctrl K gets here from everywhere. */
function Jump() {
  const [q, set] = useState(''), [got, setGot] = useState({ members: [], boards: [], things: [], albums: [] }), [at, setAt] = useState(0), [open, setOpen] = useState(false), box = useRef(null);
  useEffect(() => { const f = (e) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); box.current?.focus(); box.current?.select(); } }; addEventListener('keydown', f); return () => removeEventListener('keydown', f); }, []);
  useEffect(() => { if (q.trim().length < 2) { setGot({ members: [], boards: [], things: [], albums: [] }); return undefined; } let live = true; const t = setTimeout(() => ask('GET', 'jump', { q }).then((r) => { if (live) setGot(r); }, () => {}), 160); return () => { live = false; clearTimeout(t); }; }, [q]);
  const s = q.trim().toLowerCase(), list = s ? [...screens.filter((x) => may(x) && x.name.toLowerCase().includes(s)).map((x) => ({ k: x.id, href: to(x.id === 'overview' ? '' : x.id), text: x.name, side: 'Page', icon: 'list' })), ...(boot.can['admin.members'] ? got.members : []).map((m) => ({ k: `m${m.id}`, href: to(`members/${m.id}`), text: m.name, side: { banned: 'Banned', waiting: 'Not confirmed' }[m.state] ?? 'Member', m })), ...got.boards.map((b) => ({ k: `b${b.id}`, href: to(`boards/${b.id}`), text: b.name, side: b.section, icon: 'house' })), ...got.things.map((t) => ({ k: `t${t.id}`, href: to('things', { find: t.title }), text: t.title, side: t.shelf, icon: 'file' })), ...got.albums.map((a) => ({ k: `a${a.id}`, href: to('gallery', { find: a.title }), text: a.title, side: `Album by ${a.maker}`, icon: 'image' }))] : [];
  const pick = (x) => { if (!x) return; location.hash = x.href; set(''); setOpen(false); box.current?.blur(); };
  const key = (e) => { if (e.key === 'ArrowDown') { e.preventDefault(); setAt((n) => Math.min(n + 1, list.length - 1)); } else if (e.key === 'ArrowUp') { e.preventDefault(); setAt((n) => Math.max(n - 1, 0)); } else if (e.key === 'Enter') { e.preventDefault(); pick(list[at]); } else if (e.key === 'Escape') { setOpen(false); set(''); } };
  return <div className="relative w-full sm:w-72" onBlur={(e) => { if (!e.currentTarget.contains(e.relatedTarget)) setOpen(false); }}>
    <Icon n="find" className="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-mat-soft" />
    <input ref={box} value={q} onChange={(e) => { set(e.target.value); setAt(0); setOpen(true); }} onFocus={() => setOpen(true)} onKeyDown={key} role="combobox" aria-expanded={open && s !== ''} aria-controls="jump" aria-activedescendant={open && list[at] ? `j-${list[at].k}` : undefined} aria-label="Search" placeholder="Search" autoComplete="off" className="h-11 w-full rounded-md bg-mat-3 pr-3 pl-10 text-mat-ink ring-1 ring-white/15 placeholder:text-mat-soft focus:outline-3 focus:outline-sun" />
    {open && s && <ul id="jump" role="listbox" className="absolute inset-x-0 top-full z-30 mt-2 max-h-96 overflow-auto bg-paper py-2 text-ink shadow-2xl">
      {list.map((x, i) => <li key={x.k} id={`j-${x.k}`} role="option" aria-selected={i === at} onPointerDown={(e) => { e.preventDefault(); pick(x); }} onPointerMove={() => setAt(i)} className="flex min-h-11 cursor-pointer items-center gap-3 px-3 py-1.5 aria-selected:bg-paper-2">{x.m ? <Face m={x.m} size={28} /> : <Icon n={x.icon} className="mx-1 size-5 text-soft" />}<span className="min-w-0 flex-1 truncate font-semibold">{x.text}</span><span className="text-sm text-soft">{x.side}</span></li>)}
      {!list.length && <li className="px-4 py-2 text-soft">Nothing found.</li>}
    </ul>}
  </div>;
}

function Menu({ dark, flip }) {
  const c = 'inline-flex h-11 items-center gap-2 rounded-md px-3 font-semibold hover:bg-white/10 hover:no-underline';
  return <div className="flex flex-wrap items-center gap-1 text-mat-ink">
    <a href={link('/')} className={c}><Icon n="out" />Back to forum</a>
    <button type="button" className={c} onClick={flip} aria-label={dark ? 'Light mode' : 'Dark mode'} title={dark ? 'Light mode' : 'Dark mode'}><Icon n={dark ? 'sun' : 'moon'} /></button>
    <button type="button" className={c} onClick={lock} aria-label="Lock" title="Lock"><Icon n="lock" /></button>
  </div>;
}

export function App() {
  const open = useSyncExternalStore(watch, () => state.open), out = useSyncExternalStore(watch, () => state.out), first = useRef(!boot.open), [ever, setEver] = useState(open);
  const route = useRoute(), here = screens.find((s) => s.id === route.screen) ?? screens[0], [dark, flip] = useLight(), [menu, setMenu] = useState(false), [counts, setCounts] = useState({});
  useEffect(() => { if (open) { setEver(true); } }, [open]);
  useEffect(() => { document.title = `${here.name}, ${boot.town} admin panel`; scrollTo(0, 0); }, [here, route.rest.join('/')]);
  useEffect(() => { if (!screens.some((s) => s.id === route.screen)) go('', {}, true); }, [route.screen]);
  const Is = may(here) ? here.is : null;
  return <>
    {(!open || out) && <Door out={out} first={first.current && !ever} />}
    <Said /><Confirm />
    {ever && <div className="mx-auto max-w-[1500px] overflow-x-clip lg:grid lg:grid-cols-[320px_minmax(0,1fr)] lg:gap-10 lg:pr-10 lg:pl-6">
      <a href="#main" onClick={(e) => { e.preventDefault(); document.getElementById('main').focus(); }} className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:bg-sun focus:p-3 focus:font-semibold focus:text-dark">Skip to content</a>
      <aside className="sticky top-0 hidden max-h-dvh overflow-y-auto overflow-x-hidden pt-4 pb-6 [scrollbar-width:none] lg:block">
        <Clock className="relative z-10 mx-auto w-[196px] [@media(max-height:920px)]:w-[130px] [@media(max-height:820px)]:hidden" />
        <div className="-mt-[46px] [@media(max-height:920px)]:-mt-[52px] [@media(max-height:820px)]:mt-0"><Chest here={here.id} dark={dark} counts={counts} /></div>
      </aside>
      <header className="sticky top-0 z-20 flex h-16 items-center gap-3 bg-mat-2 px-4 text-mat-ink lg:hidden"><Clock className="w-9" /><b className="flex-1 truncate text-lg">{here.name}</b><button type="button" onClick={() => setMenu(!menu)} aria-expanded={menu} aria-label={menu ? 'Close menu' : 'Open menu'} className="grid size-11 place-items-center rounded-md bg-white/10"><Icon n={menu ? 'close' : 'menu'} className="size-6" /></button></header>
      {menu && <div className="fixed inset-0 top-16 z-20 overflow-auto bg-mat px-4 pt-5 pb-10 lg:hidden"><div className="mx-auto w-80"><Chest here={here.id} dark={dark} counts={counts} onPick={() => setMenu(false)} /><div className="mt-4"><Menu dark={dark} flip={flip} /></div></div></div>}
      <main id="main" tabIndex={-1} className="min-w-0 px-4 pt-5 pb-20 outline-0 lg:px-0 lg:pt-7">
        <div className="mb-7 hidden items-center justify-between gap-4 lg:flex"><Jump /><Menu dark={dark} flip={flip} /></div>
        <div className="mb-5 lg:hidden"><Jump /></div>
        {Is ? <Is key={here.id} route={route} setCounts={setCounts} /> : <div className="max-w-lg text-mat-ink"><h1 className="text-4xl">{may(here) ? here.name : 'No access'}</h1><Btn className="mt-6" onClick={() => go('')}>Overview</Btn></div>}
      </main>
    </div>}
  </>;
}
