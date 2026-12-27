import { useEffect, useRef, useState } from 'react';
import { boot, link } from '../api.js';
import { useOrder } from '../drag.js';
import { Area, Btn, Deck, Failed, Head, Icon, Pager, Pick, Seg, Sheet, Square, Tag, Text, Wait, When, confirm2, go, img, many, size, to, useDo, useLoad, useUnsaved } from '../ui.jsx';

const night = () => (document.documentElement.dataset.theme === 'night' ? '-night' : '');
const Thing = ({ is, ...p }) => <img src={img(`s-${is}${night()}`)} alt="" {...p} />;
const megas = (n) => (n >= 1024 ? `${+(n / 1024).toFixed(1)} GB` : `${n} MB`);

export function Things({ route }) {
  const q = route.query, { data: d, error, loading, again, set } = useLoad('things', { find: q.find, shelf: q.shelf, state: q.state, sort: q.sort, page: q.page });
  if (error && !d) return <Deck><Failed error={error} again={again} /></Deck>;
  const s = d?.store;
  return <>
    <div className="flex flex-wrap items-center gap-3 text-mat-ink"><h1 className="grow basis-44 text-4xl md:text-5xl">Resources</h1><Btn icon="plus" onClick={() => go('things/new', q)} disabled={!d}>New category</Btn></div>
    <p className="mt-3 max-w-[62ch] text-lg text-mat-soft">{s ? `${many(s.files, 'file', 'files')}, ${size(s.size)}${s.free !== null ? `, ${size(s.free)} free on the server` : ''}` : ' '}</p>
    {!d ? <Deck className="mt-36"><Wait /></Deck> : <Shelves d={d} set={set} again={again} q={q} />}
    <div className="grid grid-cols-[minmax(0,1fr)] gap-y-12">
      <List d={d} q={q} error={error} loading={loading} again={again} />
      {d && <Limits d={d} again={again} />}
    </div>
    {d && <Open d={d} route={route} again={again} />}
  </>;
}

/* ---------- shelves ---------- */
function Shelves({ d, set, again, q }) {
  const { run } = useDo(), [word, setWord] = useState(''), of = Object.fromEntries(d.shelves.map((s) => [s.id, s]));
  const keep = async ([l]) => { const r = await run('shelves/order', { shelves: l.items }, { quietly: true }); if (r) set((o) => ({ ...o, shelves: l.items.map((id) => of[id]) })); else again(); };
  const o = useOrder([{ id: 1, items: d.shelves.map((s) => s.id) }], keep, setWord), list = o.list[0].items;
  return <div ref={o.box} className={`mt-2 mb-12 [overflow-anchor:none] ${o.moving ? 'cursor-grabbing select-none' : ''}`}>
    <p className="sr-only" role="status" aria-live="assertive">{word}</p>
    <Deck stand={<div className="pointer-events-none relative z-10 mx-4 -mb-5 flex h-28 items-end gap-1 sm:h-36 sm:gap-3" aria-hidden="true">{list.map((id) => <span key={id} data-flip={id} className="flex max-w-36 min-w-0 flex-1 items-end"><Thing is={of[id].object} className={`h-auto w-full transition-transform ${o.held === id ? '-translate-y-2' : ''}`} /></span>)}</div>}>
      <Head title="Categories" />
      <ul data-list={1} className="border-t border-line">{list.map((id) => { const s = of[id]; return <li key={id} data-row={id} className={`row relative flex items-center gap-2 bg-paper py-2 pr-3 pl-1 sm:gap-3 ${o.held === id ? 'z-20 shadow-[0_10px_24px_-6px_rgb(0_0_0/.45)] ring-2 ring-sun' : ''}`}>
        <button type="button" {...o.grip(id, s.name)} aria-label={`Move ${s.name}`} title="Drag to move" className={`grid h-11 w-10 shrink-0 place-items-center rounded text-soft hover:bg-paper-2 ${o.held === id ? 'cursor-grabbing' : 'cursor-grab'}`}><Icon n="grip" /></button>
        <a href={to(`things/${id}`, q)} draggable={false} className="min-w-0 flex-1 hover:no-underline"><b className="block">{s.name}</b><span className="line-clamp-2 text-[15px] text-soft">{s.about}</span></a>
        <a href={to('things', { shelf: id })} className="w-24 shrink-0 text-right text-[15px] text-soft tabular-nums max-sm:hidden">{many(s.n, 'resource', 'resources')}</a>
        <a href={to(`things/${id}`, q)} aria-label={`Edit ${s.name}`} title="Edit" className="grid size-10 shrink-0 place-items-center rounded-md hover:bg-paper-2"><Icon n="edit" /></a></li>; })}</ul>
    </Deck></div>;
}

function Shelf({ s, d, onClose, again }) {
  const [v, set] = useState({ name: s.name, about: s.about, object: s.object }), { busy, bad, run } = useDo(), [drop, setDrop] = useState(false), [into, setInto] = useState(''), f = (k) => ({ value: v[k], set: (x) => set({ ...v, [k]: x }), bad: bad[k] });
  const save = async (e) => { e.preventDefault(); if (await run(s.id ? `shelf/${s.id}/save` : 'shelves/new', v)) { again(); onClose(); } };
  const remove = async (e) => { e.preventDefault(); if (await run(`shelf/${s.id}/remove`, { to: Number(into) }, { name: 'remove' })) { again(); onClose(); } };
  if (drop) return <Sheet title={`Delete ${s.name}`} onClose={onClose}><form onSubmit={remove} className="grid gap-5">{s.all > 0 && <Pick label={`Move ${many(s.all, 'resource', 'resources')} to`} value={into} set={setInto} bad={bad.to} required hint={s.all > s.n ? `Including ${s.all - s.n} removed.` : ''}><option value="">Choose a category</option>{d.shelves.filter((x) => x.id !== s.id).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</Pick>}{bad.form && <p className="font-semibold text-red">{bad.form}</p>}<div className="flex flex-wrap gap-3"><Btn type="submit" kind="red" busy={!!busy}>Delete category</Btn><Btn kind="plain" onClick={() => setDrop(false)}>Cancel</Btn></div></form></Sheet>;
  return <Sheet title={s.id ? s.name : 'New category'} onClose={onClose} wide={620}><form onSubmit={save} className="grid gap-5">
    <Text label="Name" {...f('name')} required maxLength={60} autoFocus={!s.id} /><Text label="Description" {...f('about')} maxLength={200} />
    <fieldset><legend className="mb-1.5 font-semibold">Icon</legend><div className="grid grid-cols-5 gap-2">{Object.entries(d.objects).map(([k, name]) => <label key={k} title={name} className="relative grid aspect-square cursor-pointer place-items-center rounded-md bg-paper-2 p-1 has-checked:ring-3 has-checked:ring-sun has-focus-visible:outline-3 has-focus-visible:outline-ink"><input type="radio" name="object" checked={v.object === k} onChange={() => set({ ...v, object: k })} className="absolute inset-0 size-full cursor-pointer opacity-0" /><Thing is={k} /><span className="sr-only">{name}</span></label>)}</div>{bad.object && <p className="mt-2 font-semibold text-red">{bad.object}</p>}</fieldset>
    {bad.form && <p className="font-semibold text-red">{bad.form}</p>}
    {s.id > 0 && d.rights && <a className="link justify-self-start" href={to('groups', { place: `shelf:${s.id}` })}>Permissions</a>}
    <div className="flex flex-wrap items-center gap-3"><Btn type="submit" busy={!!busy}>{s.id ? 'Save' : 'Add category'}</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn>{s.id > 0 && d.shelves.length > 1 && <button type="button" className="link ml-auto py-1" onClick={() => setDrop(true)}>Delete category</button>}</div></form></Sheet>;
}

/** The sheet that belongs to the address: #things/3 is a shelf, #things/new is a new one. */
function Open({ d, route, again }) {
  const at = route.rest[0], s = at === 'new' ? { id: 0, name: '', about: '', object: Object.keys(d.objects).find((k) => !d.shelves.some((x) => x.object === k)) ?? 'parcel' } : d.shelves.find((x) => String(x.id) === at);
  return s ? <Shelf key={at} s={s} d={d} again={again} onClose={() => go('things', route.query, true)} /> : null;
}

/* ---------- everything that is shared ---------- */
const kinds = { pack: 'bg-[#8a5426]', sound: 'bg-[#215f98]', art: 'bg-[#a63a5b]', model: 'bg-[#3d6b32]', link: 'bg-[#2c7a55]' };
function List({ d, q, error, loading, again }) {
  const [find, setFind] = useState(q.find ?? ''), sent = useRef(q.find ?? ''), act = useDo(), [hide, setHide] = useState(null), move = (x) => go('things', { ...q, page: '', ...x }, true);
  useEffect(() => { if ((q.find ?? '') !== sent.current) { sent.current = q.find ?? ''; setFind(sent.current); } }, [q.find]);
  useEffect(() => { if (find === sent.current) return undefined; const t = setTimeout(() => { sent.current = find; move({ find }); }, 250); return () => clearTimeout(t); }, [find]);
  const run = async (t, what, data) => { if (await act.run(`thing/${t.id}/${what}`, data)) again(); }, plain = !q.find && !q.shelf && !q.state;
  const burn = async (t) => { if (await confirm2({ title: `Delete ${t.title}?`, text: `${t.versions > 1 ? `All ${t.versions} versions` : 'The file'}, the pictures and the reviews will be deleted permanently.`, yes: 'Delete', kind: 'red' })) run(t, 'burn'); };
  return <section className="min-w-0" aria-label="All resources">
    <div className="mb-3 grid gap-3 text-ink sm:grid-cols-[minmax(0,1fr)_200px_180px]">
      <label className="relative block"><span className="sr-only">Search by title or owner</span><Icon n="find" className="absolute top-1/2 left-3 size-5 -translate-y-1/2 text-soft" /><input type="search" value={find} onChange={(e) => setFind(e.target.value)} placeholder="Title or owner" autoComplete="off" className="in pl-10!" /></label>
      <label><span className="sr-only">Category</span><select value={q.shelf ?? ''} onChange={(e) => move({ shelf: e.target.value })} className="in"><option value="">All categories</option>{d?.shelves.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</select></label>
      <label><span className="sr-only">Order</span><select value={q.sort ?? 'new'} onChange={(e) => move({ sort: e.target.value === 'new' ? '' : e.target.value })} className="in"><option value="new">Newest</option><option value="got">Most downloaded</option><option value="big">Largest</option><option value="name">Name</option></select></label>
    </div>
    <Seg label="Show" value={q.state ?? ''} set={(state) => move({ state })} className="mb-3 text-mat-ink" options={[['', 'Published', d?.counts.here], ['window', 'Featured', d?.counts.shown], ['removed', 'Removed', d?.counts.removed]]} />
    <Deck>{error ? <Failed error={error} again={again} /> : !d ? <Wait rows={8} /> : <div className={loading ? 'opacity-60 transition-opacity delay-200' : ''}>
      <ul>{d.list.map((t) => <li key={t.id} className="row flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
        {t.pic ? <img src={t.pic} alt="" loading="lazy" className="h-12 w-16 shrink-0 rounded object-cover" /> : <span className={`grid h-12 w-16 shrink-0 place-items-center rounded text-sm font-bold text-white ${kinds[t.kind[1]] ?? 'bg-[#4a5a66]'}`}>{t.kind[0]}</span>}
        <div className="min-w-0 flex-1 basis-56 [overflow-wrap:anywhere]"><p className="flex flex-wrap items-center gap-x-2 leading-snug"><a href={link(t.path)} className="font-bold">{t.title}</a><span className="text-sm text-soft">{t.number}</span>{t.picked && !t.hidden && <Tag kind="sun">Featured</Tag>}</p>
          <p className="text-[15px] text-soft">{t.member && boot.can['admin.members'] ? <a href={to(`members/${t.member}`)}>{t.by}</a> : t.by}, in {t.shelf_name}</p>
          {t.hidden && <p className="text-[15px]">Removed by {t.own ? 'the owner' : t.hidden_by} <When t={t.hidden_at} />{t.hidden_why && `: ${t.hidden_why}`}</p>}</div>
        <p className="w-32 text-[15px] text-soft tabular-nums max-md:hidden">{t.size ? size(t.size) : 'Link'}{t.versions > 1 && <span className="block">{t.versions} versions</span>}</p>
        <p className="w-28 text-[15px] text-soft tabular-nums max-md:hidden">{many(t.got, t.size ? 'download' : 'visit', t.size ? 'downloads' : 'visits')}{t.rated > 0 && <span className="block">{t.mean.toFixed(1)} of 5</span>}</p>
        <p className="flex-1 text-[15px] text-soft md:hidden">{t.size ? size(t.size) : 'Link'}, {many(t.got, t.size ? 'download' : 'visit', t.size ? 'downloads' : 'visits')}</p>
        {d.tools && <div className="flex gap-1 max-md:-mr-2">{t.hidden ? <><Square icon="back" label={`Restore ${t.title}`} disabled={!!act.busy} onClick={() => run(t, 'restore')} /><Square icon="bin" label={`Delete ${t.title}`} disabled={!!act.busy} onClick={() => burn(t)} className="text-red" /></>
          : <><Square icon="window" label={t.picked ? `Unfeature ${t.title}` : `Feature ${t.title}`} aria-pressed={t.picked} disabled={!!act.busy} onClick={() => run(t, 'pick', { on: !t.picked })} className="aria-pressed:bg-sun aria-pressed:text-dark" /><Square icon="bin" label={`Remove ${t.title}`} disabled={!!act.busy} onClick={() => setHide(t)} /></>}</div>}
      </li>)}</ul>
      {!d.list.length && <div className="p-6"><h2 className="text-xl">{plain ? 'No resources yet' : 'Nothing found'}</h2>{!plain && <Btn kind="plain" className="mt-5" onClick={() => { sent.current = ''; setFind(''); go('things', {}, true); }}>Show all</Btn>}</div>}
      <Pager page={d.page} pages={d.pages} href={(page) => to('things', { ...q, page: page > 1 ? page : '' })} /></div>}</Deck>
    {hide && <Hide t={hide} onClose={() => setHide(null)} again={again} />}
  </section>;
}

function Hide({ t, onClose, again }) {
  const [why, setWhy] = useState(''), { busy, bad, run } = useDo(), save = async (e) => { e.preventDefault(); if (await run(`thing/${t.id}/remove`, { why })) { again(); onClose(); } };
  return <Sheet title={`Remove ${t.title}`} onClose={onClose}><form onSubmit={save} className="grid gap-5"><Text label="Reason (staff only)" value={why} set={setWhy} bad={bad.why} maxLength={200} autoFocus /><div className="flex flex-wrap gap-3"><Btn type="submit" kind="red" busy={!!busy}>Remove</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn></div></form></Sheet>;
}

/* ---------- how much, and what ---------- */
function Limits({ d, again }) {
  const l = d.limits, [v, set] = useState({}), { busy, bad, run, setBad } = useDo(), get = (k) => String(v[k] ?? l[k]), n = Object.keys(v).length;
  useUnsaved(n > 0, 'things');
  const put = (k) => (x) => { const c = { ...v }; if (x === String(l[k])) delete c[k]; else c[k] = x; set(c); }, f = (k) => ({ value: get(k), set: put(k), bad: bad[k] });
  const words = get('files_kinds').toLowerCase().split(/[\s,;]+/).map((x) => x.replace(/^\.+/, '')).filter(Boolean), risky = words.filter((x) => l.programs.includes(x)), each = Number(get('files_each')), most = Number(get('files_most'));
  const save = async (e) => { e.preventDefault(); if (await run('things/limits', { files_most: get('files_most'), files_each: get('files_each'), files_kinds: get('files_kinds') })) { set({}); again(); } };
  return <Deck className="min-w-0"><form onSubmit={save}><Head title="Limits" /><div className="grid gap-5 border-t border-line p-5 sm:grid-cols-2">
    <Text label="Maximum file size, MB" inputMode="numeric" {...f('files_most')} hint={most >= 1024 ? megas(most) : ''} required maxLength={5} />
    <Text label="Storage per member, MB" inputMode="numeric" {...f('files_each')} hint={each ? `${each >= 1024 ? `${megas(each)}. ` : ''}0 is no limit.` : 'No limit.'} required maxLength={8} />
    <div className="sm:col-span-2"><Area label="Allowed file types" rows={6} {...f('files_kinds')} spellCheck={false} />
      {risky.length > 0 && <p className="mt-2 flex gap-2 text-[15px] font-semibold text-red"><Icon n="warn" className="mt-px size-5" />{risky.join(', ')} can contain malware.</p>}
      {words.join(' ') !== l.usual && <button type="button" className="link mt-2 py-1 text-[15px]" onClick={() => put('files_kinds')(l.usual)}>Reset to default</button>}</div>
    {bad.form && <p className="font-semibold text-red">{bad.form}</p>}
    <div className="flex flex-wrap items-center gap-3 sm:col-span-2"><Btn type="submit" busy={!!busy} disabled={!n}>Save</Btn>{n > 0 && <Btn kind="plain" onClick={() => { set({}); setBad({}); }}>Discard</Btn>}{d.rights && <a className="link py-1" href={to('groups')}>Permissions</a>}</div>
  </div></form></Deck>;
}
