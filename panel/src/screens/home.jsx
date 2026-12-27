import { useEffect, useRef, useState } from 'react';
import { ask, link } from '../api.js';
import { useCarry, useSlide } from '../carry.js';
import { rows } from '../rows.js';
import { Area, Btn, Deck, Failed, Head, Icon, Pick, Seg, Sheet, Text, Tick, Wait, When, confirm2, img, many, to, useDo, useLoad, useUnsaved } from '../ui.jsx';

const night = () => (document.documentElement.dataset.theme === 'night' ? '-night' : '');
const STANDS = { news: 'b-lamp', topics: 's-notebook', boards: 'b-arcade', things: 'b-cabinet', albums: 'b-camera', picture: 's-heart', tall: 'b-trophy', here: 'b-meeple', words: 's-letter', folk: 'b-mug' };
const FIXED = { map: 'first', folk: 'last' };
const WIDE = { 2: 'One third', 3: 'Half', 4: 'Two thirds', 6: 'Full width' };
const WHO = { '': 'Everyone', guests: 'Guests only', members: 'Members only' };
const SORTS = {
  topics: { talk: 'Latest posts', new: 'Newest', busy: 'Most active this week' },
  things: { new: 'Newest', best: 'Best rated', picked: 'Featured' },
  albums: { new: 'Newest', best: 'Most liked' },
  picture: { liked: 'Most liked this week', new: 'Newest', one: 'Chosen picture' },
};
const OWN = { news: 'News', topics: { talk: 'Latest posts', new: 'New topics', busy: 'Busy this week' }, things: { new: 'New resources', best: 'Best resources', picked: 'Featured resources' }, albums: { new: 'New albums', best: 'Most liked albums' }, picture: { liked: 'Most liked this week', new: 'New picture', one: 'Picture' }, tall: 'Top members', here: 'Online now', words: '' };
const Stand = ({ is, ...p }) => <img src={img(`${is}${night()}`)} alt="" draggable={false} {...p} />;
const stand = (b) => (b.kind === 'words' && b.set.object) || STANDS[b.kind];
const own = (b) => OWN[b.kind]?.[b.set.sort] ?? OWN[b.kind];
const same = (a, b) => JSON.stringify(a) === JSON.stringify(b);

/** What a block shows, in a few words. */
function says(b, d) {
  const s = b.set, of = (list, id) => list.find((x) => x.id === id)?.name;
  switch (b.kind) {
    case 'map': return d.headline;
    case 'news': return many(s.n, 'news post', 'news posts');
    case 'topics': return `${many(s.n, 'topic', 'topics')}, ${SORTS.topics[s.sort].toLowerCase()}${s.board ? `, in ${of(d.boards, s.board) ?? 'a deleted board'}` : ''}`;
    case 'boards': return s.sections.length ? d.sections.filter((x) => s.sections.includes(x.id)).map((x) => x.name).join(', ') || 'Deleted sections' : 'All sections';
    case 'things': return `${many(s.n, 'resource', 'resources')}, ${SORTS.things[s.sort].toLowerCase()}${s.shelf && s.sort !== 'picked' ? `, from ${of(d.shelves, s.shelf) ?? 'a deleted category'}` : ''}`;
    case 'albums': return `${many(s.n, 'album', 'albums')}, ${SORTS.albums[s.sort].toLowerCase()}`;
    case 'picture': return s.sort === 'one' ? (s.picture ? `Picture ${s.picture}` : 'Not chosen') : SORTS.picture[s.sort];
    case 'tall': return `${many(s.n, 'member', 'members')}, last ${many(s.days, 'day', 'days')}`;
    case 'here': return `Up to ${s.n} members`;
    case 'words': return s.text.replace(/\[[^\]]*\]/g, ' ').replace(/\s+/g, ' ').trim() || 'Empty';
    default: return 'Newest members';
  }
}

export function Home() {
  const { data: d, error, again } = useLoad('home');
  return <>
    {error && !d ? <Deck><Failed error={error} again={again} /></Deck> : !d ? <><h1 className="mb-8 text-4xl text-mat-ink md:text-5xl">Front page</h1><Deck><Wait /></Deck></> : <Arrange d={d} />}
  </>;
}

function Arrange({ d }) {
  const [kept, setKept] = useState(d.plan), [plan, setPlan] = useState(d.plan), [shelf, setShelf] = useState({ up: d.up, since: d.since, earlier: d.earlier });
  const { busy, bad, run, setBad } = useDo(), [hints, setHints] = useState({}), [open, setOpen] = useState(null), [spot, setSpot] = useState(null), [word, setWord] = useState(''), [lift, setLift] = useState(null), box = useRef(null);
  const dirty = !same(kept, plan), free = plan.filter((b) => !FIXED[b.kind]), of = Object.fromEntries(plan.map((b) => [b.id, b])), names = (b) => b.title || own(b) || d.kinds[b.kind].name;
  useUnsaved(dirty, 'home');
  const put = (list) => { const at = (b) => ({ map: 0, folk: 2 })[b.kind] ?? 1; setPlan([...list].sort((a, b) => at(a) - at(b))); };
  const count = (kind) => plan.filter((b) => b.kind === kind).length, full = plan.length >= d.max, may = (kind) => !full && (!d.kinds[kind].most || count(kind) < d.kinds[kind].most);

  const add = (kind, index = free.length) => {
    if (!may(kind)) return;
    const k = d.kinds[kind], id = Math.max(0, ...plan.map((b) => b.id)) + 1, set = Object.fromEntries(Object.entries(k.set).map(([n, w]) => [n, Array.isArray(w) ? (typeof w[0] === 'string' ? w[0] : w[2]) : w === 'id' ? 0 : w === 'ids' ? [] : '']));
    const b = { id, kind, width: k.widths[k.widths.length - 1], title: '', who: '', set }, list = [...free]; if (!FIXED[kind]) list.splice(index, 0, b);
    put([...plan.filter((x) => FIXED[x.kind]), ...(FIXED[kind] ? [...list, b] : list)]); setSpot({ id }); setWord(`${k.name} added.`);
    if (kind === 'words') setOpen({ id, fresh: true });
  };
  const move = (id, index) => { const list = free.filter((b) => b.id !== id); list.splice(Math.max(0, Math.min(index, list.length)), 0, of[id]); put([...plan.filter((x) => FIXED[x.kind]), ...list]); };
  const drop = (what, index) => { if (what.kind) return add(what.kind, index); const from = free.findIndex((b) => b.id === what.id), at = index > from ? index - 1 : index; if (at !== from) { move(what.id, at); setSpot({ id: what.id }); setWord(`${names(of[what.id])}, position ${at + 1} of ${free.length}.`); } return undefined; };
  const { held, grab } = useCarry(box, drop); useSlide(box);
  const off = (id) => { setWord(`${names(of[id])} removed.`); setPlan(plan.filter((b) => b.id !== id)); setOpen(null); };

  // the handle also works with the keyboard: pick up, arrows, put down
  const lastPlan = useRef(null), handle = (b) => ({
    'aria-pressed': lift === b.id,
    onKeyDown: (e) => {
      const i = free.findIndex((x) => x.id === b.id), name = names(b);
      if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); if (lift === b.id) { setLift(null); setSpot({ id: b.id }); setWord(`${name} dropped.`); } else { lastPlan.current = plan; setLift(b.id); setWord(`${name} picked up. Arrow keys move it, Enter drops it, Escape cancels.`); } return; }
      if (lift !== b.id) return;
      if (e.key === 'Escape') { e.preventDefault(); setPlan(lastPlan.current); setLift(null); setWord(`${name} moved back.`); return; }
      const by = { ArrowUp: -1, ArrowLeft: -1, ArrowDown: 1, ArrowRight: 1 }[e.key]; if (!by) return; e.preventDefault();
      if (i + by < 0 || i + by >= free.length) return; move(b.id, i + by); setWord(`${name}, position ${i + by + 1} of ${free.length}.`);
    },
    onBlur: () => setTimeout(() => { if (!document.activeElement?.closest?.(`[data-block="${b.id}"]`)) setLift((l) => (l === b.id ? null : l)); }, 60),
  });
  useEffect(() => { if (lift) box.current?.querySelector(`[data-block="${lift}"] [data-handle]`)?.focus(); }, [lift, plan]);

  const save = async () => {
    const r = await run('home/save', { plan, was: shelf.up }); if (!r) return;
    setKept(r.plan); setPlan(r.plan); setShelf({ up: r.up, since: r.since, earlier: r.earlier });
  };
  const theirs = async () => { if (!await confirm2({ title: 'Reload the page?', text: 'Your changes will be lost.', yes: 'Reload', no: 'Keep mine' })) return; const r = await ask('GET', 'home'); setBad({}); setKept(r.plan); setPlan(r.plan); setShelf({ up: r.up, since: r.since, earlier: r.earlier }); };
  const fetchOne = async (id) => { const r = await ask('GET', `home/${id}`).catch(() => null); if (r) { setPlan(r.plan); setBad({}); scrollTo({ top: 0, behavior: 'smooth' }); } };

  const wrong = (id) => Object.entries({ ...hints, ...bad }).find(([k]) => k.startsWith(`${id}.`))?.[1], cells = rows(free.map((b) => b.width)).flat(), map = plan.find((b) => b.kind === 'map'), folk = plan.find((b) => b.kind === 'folk');
  const tile = (b, span) => <Tile key={b.id} b={b} span={span} d={d} name={names(b)} wrong={wrong(b.id)} away={held?.what.id === b.id} up={lift === b.id} grab={grab({ id: b.id }, names(b))} handle={handle(b)} onOpen={() => setOpen({ id: b.id })} />;

  return <>
    <h1 className="text-4xl text-mat-ink md:text-5xl">Front page</h1>
    <p className="mt-3 max-w-[62ch] text-lg text-mat-soft">Drag blocks to arrange them.</p>
    {bad.code === 'conflict' ? <div className="mt-5 flex flex-wrap items-center gap-4 bg-[#8f2318] px-5 py-4 text-white"><Icon n="warn" /><p className="min-w-0 flex-1 basis-60 font-semibold">{bad.form}</p><Btn kind="plain" onClick={theirs}>Reload</Btn></div> : bad.plan && <p className="mt-4 text-lg font-semibold text-sun">{bad.plan}</p>}
    <p className="sr-only" role="status" aria-live="assertive">{word}</p>

    <div className="mt-7 grid grid-cols-[minmax(0,1fr)] gap-x-8 gap-y-10 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.12fr)]">
      <div className="min-w-0">
        <Deck><Head title="Add a block">{full && <span className="text-soft">{d.max} blocks at most.</span>}</Head>
          <ul className="flex flex-wrap gap-2 px-5 pb-5">{Object.entries(d.kinds).map(([kind, k]) => { const ok = may(kind); return <li key={kind}><button type="button" disabled={!ok} title={ok ? undefined : full ? 'The page is full' : 'Already added'} {...(ok && !FIXED[kind] ? grab({ kind }, k.name) : {})} onClickCapture={ok && !FIXED[kind] ? grab({ kind }, k.name).onClickCapture : undefined} onClick={() => add(kind)} className={`flex h-12 items-center gap-2 rounded-md bg-paper-2 pr-3.5 pl-2 font-semibold select-none disabled:opacity-45 ${ok ? 'hover:ring-2 hover:ring-edge' : ''} ${ok && !FIXED[kind] ? 'cursor-grab' : ''}`}>{kind === 'map' ? <img src={img(`town-phone-${night() ? 'night' : 'day'}`)} alt="" draggable={false} className="size-8 rounded object-cover" /> : <Stand is={STANDS[kind]} className="h-9 w-8 object-contain" />}{k.name}</button></li>; })}</ul></Deck>

        <section ref={box} aria-label="Blocks" className={`relative mt-9 bg-mat-2 p-3 pb-5 [overflow-anchor:none] sm:p-5 sm:pb-7 ${held ? 'cursor-grabbing select-none' : ''}`}>
          {map ? <MapTile b={map} d={d} onOpen={() => setOpen({ id: map.id })} /> : null}
          <div className="mt-5 grid grid-cols-6 gap-x-3 gap-y-6">{free.map((b, i) => tile(b, cells[i]))}{!free.length && <p className="col-span-6 py-10 text-center text-lg text-mat-soft">No blocks yet.</p>}</div>
          {folk && <div className="mt-6 grid grid-cols-6">{tile(folk, 6)}</div>}
          {held?.spot && <span className="pointer-events-none absolute z-20 rounded-full bg-sun" style={held.spot.mark} />}
        </section>
      </div>
      <Look plan={plan} spot={spot} names={names} setHints={setHints} />
      <Earlier shelf={shelf} dirty={dirty} fetchOne={fetchOne} />
    </div>
    {dirty && <div className="sticky bottom-0 z-10 mt-8 flex flex-wrap items-center gap-3 bg-[#0e393a] px-5 py-3.5 text-white shadow-2xl ring-1 ring-white/20"><p className="mr-auto font-semibold">Unsaved changes</p><Btn kind="plain" icon="back" onClick={() => { setPlan(kept); setBad({}); }}>Discard</Btn><Btn icon="check" onClick={save} busy={busy === 'home/save'}>Save</Btn></div>}

    {held && <div className="pointer-events-none fixed top-0 left-0 z-50 flex items-center gap-2 bg-paper py-2 pr-4 pl-2 font-semibold shadow-2xl ring-2 ring-sun" style={{ transform: `translate(${held.x + 12}px, ${held.y + 10}px)` }}><Stand is={held.what.kind ? STANDS[held.what.kind] : stand(of[held.what.id])} className="h-9 w-8 object-contain" />{held.name}</div>}
    {open && of[open.id] && <Block key={open.id} b={of[open.id]} d={d} bad={{ ...hints, ...bad }} fresh={open.fresh} onClose={() => { if (open.fresh) off(open.id); else setOpen(null); }} onOff={() => off(open.id)} onDone={(b) => { setPlan(plan.map((x) => (x.id === b.id ? b : x))); setBad({}); setSpot({ id: b.id }); setOpen(null); }} />}
  </>;
}

/* ---------- the model of the page ---------- */
const For = ({ who }) => who !== '' && <span className="mt-1.5 inline-block rounded bg-sun px-1.5 text-sm font-semibold text-dark">{WHO[who]}</span>;

function Tile({ b, span, d, name, wrong, away, up, grab, handle, onOpen }) {
  const fixed = FIXED[b.kind], open = <button type="button" onClick={onOpen} className="block w-full text-left after:absolute after:inset-0 focus-visible:outline-0 focus-visible:after:outline-3 focus-visible:after:outline-offset-2 focus-visible:after:outline-sun"><b className="line-clamp-2 leading-tight [overflow-wrap:anywhere]">{name}</b><span className="sr-only">, edit</span></button>;
  return <article data-block={b.id} data-fixed={fixed} data-slide={b.id} style={{ gridColumn: `span ${span}` }} {...(fixed ? {} : grab)} className={`group relative flex min-w-0 flex-col select-none ${fixed ? '' : 'cursor-grab'} ${away ? 'opacity-35' : ''}`}>
    <div className="relative z-10 -mb-1.5 flex h-14 items-end justify-between px-2.5"><Stand is={stand(b)} className="h-14 w-auto max-w-[70%] object-contain object-bottom" />
      {!fixed && <button type="button" data-handle {...handle} aria-label={`Move ${name}`} title="Drag to move" style={{ touchAction: 'none' }} className={`mb-2.5 grid h-10 w-9 cursor-grab place-items-center rounded-md max-sm:-mr-1.5 ${up ? 'bg-sun text-dark' : 'text-mat-soft hover:bg-white/10 hover:text-mat-ink'}`}><Icon n="grip" /></button>}</div>
    <div className={`slab flex flex-1 flex-col ${up ? 'ring-3 ring-sun' : wrong ? 'ring-3 ring-[#ff8a70]' : ''}`}><div className="face flex-1 px-3 pt-2 pb-2.5 group-hover:bg-paper-2">{open}<p className={`mt-1 line-clamp-2 text-[15px] leading-snug [overflow-wrap:anywhere] ${wrong ? 'font-semibold text-red' : 'text-soft'}`}>{wrong ?? says(b, d)}</p><For who={b.who} /></div></div>
  </article>;
}

const MapTile = ({ b, d, onOpen }) => <article data-block={b.id} data-fixed="first" className="group relative flex items-end overflow-hidden"><img src={img(`town-wide-${night() ? 'night' : 'day'}`)} alt="" draggable={false} className="h-32 w-full object-cover object-[50%_62%]" /><div className="absolute bottom-0 left-0 max-w-[88%] bg-paper px-3 pt-1.5 pb-2 group-hover:bg-paper-2"><button type="button" onClick={onOpen} className="text-left font-bold after:absolute after:-inset-60">Board map<span className="sr-only">, edit</span></button><p className="truncate text-[15px] text-soft">{says(b, d)}</p><For who={b.who} /></div></article>;

/* ---------- what one block can be told ---------- */
function Block({ b, d, bad, fresh, onClose, onOff, onDone }) {
  const [v, set] = useState(b), s = v.set, k = d.kinds[b.kind], put = (n, x) => set({ ...v, set: { ...s, [n]: x } }), f = (n) => ({ value: s[n], set: (x) => put(n, x), bad: same(b.set[n], s[n]) && !fresh ? bad[`${b.id}.${n}`] : undefined });
  const num = (n, label, hint) => { const [from, most] = k.set[n]; return <Text label={label} type="number" inputMode="numeric" min={from} max={most} required value={String(s[n])} set={(x) => put(n, x)} hint={hint ?? `${from} to ${most}`} className="max-w-40" />; };
  const done = (e) => { e.preventDefault(); e.stopPropagation(); const out = { ...v, title: v.title.trim(), set: { ...s } }; for (const n of ['n', 'days']) if (n in s) out.set[n] = Math.round(Number(s[n])); if (b.kind === 'picture') out.set.picture = Number(String(s.picture).match(/(\d+)\D*$/)?.[1] ?? 0); onDone(out); };
  const sort = (label) => <Pick label={label} value={s.sort} set={(x) => put('sort', x)}>{Object.entries(SORTS[b.kind]).map(([x, name]) => <option key={x} value={x}>{name}</option>)}</Pick>;
  const parts = {
    map: () => <p className="text-soft">Edit the <a className="link" href={to('settings')}>headline</a> or the <a className="link" href={to('boards')}>boards</a>.</p>,
    folk: () => null,
    news: () => num('n', 'How many'),
    topics: () => <><div className="grid gap-5 sm:grid-cols-2">{sort('Show')}<Pick label="Board" value={s.board} set={(x) => put('board', Number(x))}><option value={0}>All boards</option>{d.sections.map((x) => <optgroup key={x.id} label={x.name}>{d.boards.filter((o) => o.section === x.id).map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}</optgroup>)}</Pick></div>{num('n', 'How many')}</>,
    boards: () => <fieldset><legend className="mb-2 font-semibold">Sections</legend><div className="grid gap-2.5"><Tick label="All sections" on={!s.sections.length} set={(on) => put('sections', on ? [] : d.sections.map((x) => x.id))} />{s.sections.length > 0 && d.sections.map((x) => <Tick key={x.id} label={x.name} on={s.sections.includes(x.id)} set={(on) => put('sections', d.sections.map((o) => o.id).filter((o) => (o === x.id ? on : s.sections.includes(o))))} />)}</div></fieldset>,
    things: () => <><div className="grid gap-5 sm:grid-cols-2">{sort('Show')}{s.sort !== 'picked' && <Pick label="Category" value={s.shelf} set={(x) => put('shelf', Number(x))}><option value={0}>All categories</option>{d.shelves.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</Pick>}</div>{num('n', 'How many')}</>,
    albums: () => <>{sort('Show')}{num('n', 'How many')}</>,
    picture: () => <>{sort('Show')}{s.sort === 'one' && <Text label="Picture link or number" {...f('picture')} value={s.picture ? String(s.picture) : ''} maxLength={300} />}</>,
    tall: () => <div className="grid gap-5 sm:grid-cols-2">{num('n', 'How many')}{num('days', 'Days')}</div>,
    here: () => num('n', 'Maximum members'),
    words: () => <><Area label="Text" {...f('text')} rows={7} maxLength={4000} autoFocus={fresh} hint="[b]bold[/b], [i]italic[/i], [list][*]one[*]two[/list], [url=/boards]a link[/url]" />
      <div className="grid gap-5 sm:grid-cols-2"><Text label="Button label" {...f('button')} maxLength={40} /><Text label="Button link" {...f('to')} maxLength={400} hint="/resources or https://example.com" /></div>
      <fieldset><legend className="mb-1.5 font-semibold">Object</legend><div className="grid grid-cols-5 gap-2 sm:grid-cols-8">{[{ id: '', name: 'None' }, ...d.things].map((x) => <label key={x.id} title={x.name} className="relative grid aspect-square cursor-pointer place-items-center rounded-md bg-paper-2 p-1 text-sm has-checked:ring-3 has-checked:ring-sun has-focus-visible:outline-3 has-focus-visible:outline-ink"><input type="radio" name="object" checked={s.object === x.id} onChange={() => put('object', x.id)} className="absolute inset-0 size-full cursor-pointer opacity-0" />{x.id ? <Stand is={x.id} className="max-h-full object-contain" /> : 'None'}{x.id && <span className="sr-only">{x.name}</span>}</label>)}</div></fieldset></>,
  };
  return <Sheet title={k.name} onClose={onClose} wide={640}><form onSubmit={done} className="grid gap-5">
    {!d.bare.includes(b.kind) && <Text label="Title" value={v.title} set={(title) => set({ ...v, title })} maxLength={60} placeholder={own(v)} />}
    {parts[b.kind]()}
    <div className="grid gap-5 sm:grid-cols-2">{k.widths.length > 1 && <Pick label="Width" value={v.width} set={(x) => set({ ...v, width: Number(x) })}>{k.widths.map((w) => <option key={w} value={w}>{WIDE[w]}</option>)}</Pick>}
      <Pick label="Visible to" value={v.who} set={(who) => set({ ...v, who })}>{Object.entries(WHO).map(([x, name]) => <option key={x} value={x}>{name}</option>)}</Pick></div>
    <div className="flex flex-wrap items-center gap-3"><Btn type="submit">{fresh ? 'Add' : 'Done'}</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn>{!fresh && <button type="button" className="link ml-auto py-1" onClick={onOff}>Remove block</button>}</div></form></Sheet>;
}

/* ---------- the real page, before anybody else sees it ---------- */
function Look({ plan, spot, names, setHints }) {
  const [as, setAs] = useState(''), [phone, setPhone] = useState(() => innerWidth < 560), [list, setList] = useState([]), [wide, setWide] = useState(0), [gone, setGone] = useState([]), [trouble, setTrouble] = useState('');
  const box = useRef(null), at = useRef({ n: 0, line: Promise.resolve(), frames: {} }), dark = night(), want = JSON.stringify(plan);
  useEffect(() => { const o = new ResizeObserver(([e]) => setWide(e.contentRect.width)); o.observe(box.current); return () => o.disconnect(); }, []);
  useEffect(() => {
    // one after the other, and only the last one counts
    const n = ++at.current.n, t = setTimeout(() => { at.current.line = at.current.line.then(async () => {
      if (n !== at.current.n) return;
      try { const r = await ask('POST', 'home/try', { plan }); if (n !== at.current.n) return; setTrouble(''); setHints(r.bad ?? {}); setList((l) => [...l.filter((x) => x.ready).slice(-1), { k: n, src: link('/trial', as ? { as } : {}), ready: false }]); } catch (e) { if (n === at.current.n) setTrouble(e.message); }
    }); }, at.current.n > 1 ? 450 : 0);
    return () => clearTimeout(t);
  }, [want, as, dark]);
  const seen = (k) => {
    const f = at.current.frames, w = f[k]?.contentWindow, d = w?.document; if (!d) return;
    const before = list.find((x) => x.ready), y = before && f[before.k]?.contentWindow?.scrollY; if (y) w.scrollTo({ top: y, behavior: 'instant' });
    setGone(plan.filter((b) => !d.querySelector(`[data-block="${b.id}"]`))); setList((l) => l.filter((x) => x.k >= k).map((x) => (x.k === k ? { ...x, ready: true } : x)));
    if (spot && at.current.spot !== spot) { at.current.spot = spot; const e = d.querySelector(`[data-block="${spot.id}"]`); if (e) { const r = e.getBoundingClientRect(); w.scrollTo({ top: w.scrollY + r.top - Math.max(20, (w.innerHeight - r.height) / 2), behavior: 'smooth' });   // scrollIntoView would move the panel too
      e.animate([{ outline: '5px solid #f7c244', outlineOffset: '8px' }, { outline: '5px solid #f7c24400', outlineOffset: '8px' }], { duration: 1900, easing: 'ease-in' }); } }
  };
  const width = phone ? 390 : 1280, scale = wide ? Math.min(1, wide / width) : 0, tall = phone ? 720 : 640;
  return <section aria-label="Preview" className="min-w-0 xl:sticky xl:top-6 xl:row-span-2 xl:self-start">
    <div className="mb-3 flex flex-wrap items-center gap-x-5 gap-y-1 text-mat-ink"><h2 className="mr-auto text-xl">Preview</h2><Seg label="Size" value={phone ? 'phone' : 'wide'} set={(v) => setPhone(v === 'phone')} options={[['wide', 'Wide'], ['phone', 'Phone']]} /></div>
    <div ref={box} className="relative overflow-hidden bg-mat-2" style={{ height: tall }}>
      {scale > 0 && list.map((x) => <iframe key={x.k} ref={(e) => { if (e) at.current.frames[x.k] = e; else delete at.current.frames[x.k]; }} src={x.src} onLoad={() => seen(x.k)} title="Preview" tabIndex={-1} className={`absolute top-0 border-0 bg-mat ${x.ready ? '' : 'opacity-0'}`} style={{ width, height: tall / scale, transform: `scale(${scale})`, transformOrigin: '0 0', left: Math.max(0, (wide - width * scale) / 2) }} />)}
      {!list.some((x) => x.ready) && <p className="absolute inset-0 grid place-items-center text-mat-soft">{trouble || 'Loading'}</p>}
    </div>
    <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2 text-mat-ink"><Seg label="View as" value={as} set={setAs} options={[['', 'You'], ['member', 'Member'], ['guest', 'Guest']]} /><a href={link('/trial', as ? { as } : {})} target="_blank" rel="noopener" className="ml-auto inline-flex min-h-10 items-center gap-2 font-semibold"><Icon n="window" className="size-[18px]" />Full size</a></div>
    {trouble && list.length > 0 && <p className="mt-2 font-semibold text-sun">{trouble}</p>}
    {gone.length > 0 && <p className="mt-2 text-mat-soft">Hidden or empty: {gone.map(names).map((n) => n || 'Text').join(', ')}</p>}
  </section>;
}

/* ---------- pages from before ---------- */
function Earlier({ shelf, dirty, fetchOne }) {
  const take = async (id) => { if (dirty && !await confirm2({ title: 'Load this version?', text: 'Your unsaved changes will be lost.', yes: 'Load' })) return; fetchOne(id); };
  const Line = ({ id, children }) => <li className="row flex items-center gap-3 px-5 py-2.5"><p className="min-w-0 flex-1 [overflow-wrap:anywhere]">{children}</p><button type="button" className="link shrink-0 py-1.5" onClick={() => take(id)}>Load</button></li>;
  return <Deck className="self-start"><Head title="Earlier versions">{shelf.since && <span className="text-soft">Current: {shelf.since.name || 'Former member'}, <When t={shelf.since.made} /></span>}</Head>
    <ul className="border-t border-line pb-1">{shelf.earlier.map((e) => <Line key={e.id} id={e.id}><b>{e.name || 'Former member'}</b>, <When t={e.made} /> <span className="text-soft">{many(e.n, 'block', 'blocks')}</span></Line>)}<Line id={0}><b>Default</b></Line></ul></Deck>;
}
