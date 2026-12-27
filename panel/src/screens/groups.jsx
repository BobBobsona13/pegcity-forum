import { useEffect, useMemo, useState } from 'react';
import { ask, boot } from '../api.js';
import { Btn, Deck, Face, Failed, Head, Icon, Pick, Sheet, Square, Tag, Text, Tick, Wait, confirm2, go, many, to, useDo, useLoad, useUnsaved } from '../ui.jsx';
import { Dot } from './members.jsx';

const paints = ['#c9382a', '#f08a6c', '#f7c244', '#7fb069', '#3f8f6b', '#5fbfae', '#8cc8ec', '#235f95', '#7a5c99', '#e58aa2', '#a06f3f', '#4b666b'];
const words = { yes: 'yes', no: 'no', never: 'never' };

export function Groups({ route }) {
  const { data: d, error, again } = useLoad('groups'), [changes, setChanges] = useState({}), [adding, setAdding] = useState(false), eyes = route.rest[0] === 'eyes', id = parseInt(route.rest[0], 10), g = d?.groups.find((x) => x.id === id), n = Object.keys(changes).length;
  useUnsaved(n > 0, 'groups');
  useEffect(() => { if (d && !eyes && !g && matchMedia('(min-width: 1080px)').matches) go(`groups/${d.groups.find((x) => x.slot === 'members')?.id ?? d.groups[0].id}`, route.query, true); }, [d, eyes, !g]);
  if (error && !d) return <Deck><Failed error={error} again={again} /></Deck>;
  const inside = eyes || g;
  return <>
    <div className={`flex flex-wrap items-center gap-3 text-mat-ink ${inside ? 'max-lg:hidden' : ''}`}><h1 className="grow basis-80 text-4xl md:text-5xl">Groups and permissions</h1><div className="flex flex-wrap gap-3"><a className="btn plain" href={to('groups/eyes')}><Icon n="eye" className="size-[18px]" />Check a member</a><Btn icon="plus" onClick={() => setAdding(true)} disabled={!d}>New group</Btn></div></div>
    {inside && <a href={to('groups')} className="mb-4 inline-flex items-center gap-1.5 py-1 font-semibold text-mat-ink lg:hidden"><Icon n="left" className="size-4" />All groups</a>}
    <div className="mt-6 grid grid-cols-[minmax(0,1fr)] items-start gap-x-8 gap-y-10 max-lg:mt-4 lg:grid-cols-[216px_minmax(0,1fr)] lg:gap-x-6 xl:grid-cols-[290px_minmax(0,1fr)] xl:gap-x-8">
      <Deck className={inside ? 'max-lg:hidden' : ''}>{d ? <Side d={d} id={id} again={again} changes={changes} place={route.query.place} /> : <Wait />}</Deck>
      <div className={`min-w-0 ${inside ? '' : 'max-lg:hidden'}`}>{!d ? <Deck><Wait rows={10} /></Deck> : eyes ? <Eyes q={route.query} d={d} /> : g && <><About key={JSON.stringify([g.id, g.name, g.title, g.colour, g.staff])} g={g} again={again} /><Rights key={g.id} g={g} d={d} changes={changes} set={setChanges} place={route.query.place ?? 'all:0'} /></>}</div>
    </div>
    {n > 0 && d && <Bar d={d} changes={changes} set={setChanges} again={again} />}
    {adding && <Add d={d} onClose={() => setAdding(false)} again={again} />}
  </>;
}

/* ---------- the list, which can be put in another order ---------- */
function Side({ d, id, again, changes, place }) {
  const [order, setOrder] = useState(null), { busy, run } = useDo(), list = order ? order.map((x) => d.groups.find((g) => g.id === x)).filter(Boolean) : d.groups;
  const move = (i, by) => { const o = list.map((g) => g.id), [x] = o.splice(i, 1); o.splice(i + by, 0, x); setOrder(o); };
  const save = async () => { if (await run('groups/order', { ids: list.map((g) => g.id) })) again(); setOrder(null); };
  return <><ul className="py-2">{list.map((g, i) => { const n = Object.keys(changes).filter((k) => k.startsWith(`${g.id}|`)).length, inner = <><Dot colour={g.colour} className="mt-1 size-4!" /><span className="min-w-0 flex-1"><b className="block truncate font-semibold">{g.name}</b><span className="text-sm text-soft">{g.slot === 'guests' ? 'Not signed in' : many(g.n, 'member', 'members')}</span></span></>;
    return <li key={g.id}>{order ? <div className="flex items-center gap-3 py-1 pr-2 pl-5">{inner}<Square icon="up" label={`Move ${g.name} up`} disabled={i === 0} onClick={() => move(i, -1)} /><Square icon="down" label={`Move ${g.name} down`} disabled={i === list.length - 1} onClick={() => move(i, 1)} className="-ml-3" /></div>
      : <a href={to(`groups/${g.id}`, { place })} aria-current={g.id === id ? 'page' : undefined} className="flex gap-3 px-5 py-2.5 hover:bg-paper-2 hover:no-underline aria-[current]:bg-paper-2 aria-[current]:shadow-[inset_4px_0_0_var(--sun)]">{inner}{n > 0 && <Tag kind="sun">{n}</Tag>}</a>}</li>; })}</ul>
  <div className="flex gap-3 border-t border-line px-5 py-3">{order ? <><Btn onClick={save} busy={!!busy}>Save</Btn><Btn kind="plain" onClick={() => setOrder(null)}>Discard</Btn></> : <button type="button" className="link py-1" onClick={() => setOrder(d.groups.map((g) => g.id))}>Reorder</button>}</div></>;
}

/* ---------- name and colour ---------- */
function Look({ v, set, bad, disabled }) {
  return <><div className="@container"><div className="grid gap-4 @md:grid-cols-2"><Text label="Name" value={v.name} set={(name) => set({ ...v, name })} bad={bad.name} disabled={disabled} maxLength={40} required /><Text label="Title" value={v.title} set={(title) => set({ ...v, title })} bad={bad.title} disabled={disabled} maxLength={40} /></div></div>
    <fieldset disabled={disabled}><legend className="mb-1.5 font-semibold">Colour</legend><div className="flex flex-wrap items-center gap-2">{['', ...paints].map((c) => <button key={c} type="button" aria-label={c || 'No colour'} title={c || 'No colour'} aria-pressed={v.colour === c} onClick={() => set({ ...v, colour: c })} className="grid size-9 place-items-center rounded-md ring-offset-2 ring-offset-paper aria-pressed:ring-3 aria-pressed:ring-ink" style={{ background: c || 'var(--paper-2)' }}>{!c && <Icon n="stop" className="size-4 text-soft" />}</button>)}
      <label className="relative grid size-9 cursor-pointer place-items-center overflow-hidden rounded-md border-2 border-dashed border-edge has-focus-visible:outline-3 has-focus-visible:outline-sun" title="Another colour" style={{ background: v.colour && !paints.includes(v.colour) ? v.colour : undefined }}><span className="sr-only">Another colour</span><Icon n="plus" className="size-4" /><input type="color" value={v.colour || '#5fbfae'} onChange={(e) => set({ ...v, colour: e.target.value })} className="absolute inset-0 cursor-pointer opacity-0" /></label></div>{bad.colour && <p className="mt-1 font-semibold text-red">{bad.colour}</p>}</fieldset>
    <Tick label="Staff" hint="Listed on the staff page and marked on posts." on={v.staff} set={(staff) => set({ ...v, staff })} disabled={disabled} /></>;
}

function About({ g, again }) {
  const old = { name: g.name, title: g.title, colour: g.colour, staff: g.staff }, [v, set] = useState(old), { busy, bad, run } = useDo(), dirty = JSON.stringify(v) !== JSON.stringify(old); useUnsaved(dirty);
  const save = async (e) => { e.preventDefault(); if (await run(`group/${g.id}/save`, v)) again(); };
  const drop = async () => { if (await confirm2({ title: `Delete the group ${g.name}?`, text: g.n ? `${many(g.n, 'member', 'members')} will lose its permissions.` : '', yes: 'Delete', kind: 'red' }) && await run(`group/${g.id}/remove`, {}, { name: 'remove' })) { go('groups', {}, true); again(); } };
  return <Deck className="mb-10"><Head title={g.name}>{g.faces.length > 0 && <a href={to('members', { group: g.id })} className="flex items-center gap-3"><span className="flex">{g.faces.map((m, i) => <span key={m.id} className={i ? '-ml-2' : ''}><Face m={m} size={30} /></span>)}</span>{many(g.n, 'member', 'members')}</a>}</Head>
    {g.no && <p className="flex items-center gap-3 border-t border-line bg-paper-2 px-5 py-3"><Icon n="lock" />{g.no}</p>}
    <form onSubmit={save} className="grid gap-5 border-t border-line p-5"><Look v={v} set={set} bad={bad} disabled={!!g.no} />
      {!g.no && <div className="flex flex-wrap items-center gap-3"><Btn type="submit" disabled={!dirty} busy={busy === `group/${g.id}/save`}>Save</Btn>{dirty && <Btn kind="plain" onClick={() => set(old)}>Discard</Btn>}{g.slot === '' && <button type="button" className="link ml-auto py-1" onClick={drop}>Delete group</button>}</div>}</form></Deck>;
}

function Add({ d, onClose, again }) {
  const [v, set] = useState({ name: '', title: '', colour: '', staff: false }), can = d.groups.filter((g) => g.slot !== 'guests' && (d.founder || g.rank < 2)), [like, setLike] = useState(can.find((g) => g.slot === 'members')?.id ?? ''), { busy, bad, run } = useDo();
  const save = async (e) => { e.preventDefault(); const r = await run('groups/new', { ...v, like: Number(like) }); if (r) { await again(); onClose(); go(`groups/${r.id}`); } };
  return <Sheet title="New group" onClose={onClose} wide={620}><form onSubmit={save} className="grid gap-5"><Look v={v} set={set} bad={bad} /><Pick label="Copy permissions from" value={like} set={setLike}><option value="">None</option>{can.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</Pick>{bad.form && <p className="font-semibold text-red">{bad.form}</p>}<div className="flex gap-3"><Btn type="submit" busy={!!busy}>Create group</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn></div></form></Sheet>;
}

/* ---------- rights ---------- */
const saidOf = (d) => { const m = {}; for (const [g, r, s, t, a] of d.said) m[`${g}|${r}|${s}:${t}`] = a; return m; };
const nameOf = (d, place) => { const [s, t] = place.split(':'); if (s === 'all') return 'everywhere'; if (s === 'shelf') return d.shelves.find((x) => x.id === +t)?.name ?? ''; for (const x of d.places) { if (s === 'section' && x.id === +t) return x.name; const b = x.boards.find((y) => y.id === +t); if (s === 'board' && b) return b.name; } return ''; };

function Answer({ name, value, options, set, disabled }) {
  const look = { yes: 'has-checked:bg-teal has-checked:text-paper', never: 'has-checked:bg-[#c9382a] has-checked:text-white', no: 'has-checked:bg-ink has-checked:text-paper', inherit: 'has-checked:bg-ink has-checked:text-paper' };
  return <fieldset disabled={disabled} className="flex shrink-0 rounded-md bg-paper-2 p-0.5 disabled:opacity-60"><legend className="sr-only">{name}</legend>{options.map(([v, text]) => <label key={v} className={`relative grid min-h-9 cursor-pointer place-items-center rounded px-3 py-1 text-[15px] font-semibold whitespace-nowrap has-disabled:cursor-default has-focus-visible:outline-3 has-focus-visible:outline-sun ${look[v]}`}><input type="radio" name={name} checked={value === v} onChange={() => set(v)} className="absolute inset-0 cursor-[inherit] opacity-0" />{text}</label>)}</fieldset>;
}

function Rights({ g, d, changes, set, place }) {
  const said = useMemo(() => saidOf(d), [d]), all = place === 'all:0', [scope, target] = place.split(':'), guests = g.slot === 'guests', mine = new Set(d.mine);
  const key = (r, p) => `${g.id}|${r}|${p}`, now = (r, p) => changes[key(r, p)] ?? said[key(r, p)] ?? 'inherit';
  const pick = (r, v) => { const k = key(r, place), was = said[k] ?? 'inherit', same = v === was || (all && v === 'inherit' && was === 'no'); const c = { ...changes }; if (same) delete c[k]; else c[k] = v; set(c); };
  const above = (r) => { if (scope === 'board') { const s = d.places.find((x) => x.boards.some((b) => b.id === +target)), v = s && now(r, `section:${s.id}`); if (v && v !== 'inherit') return [v, s.name]; } const v = now(r, 'all:0'); return [v === 'inherit' ? 'no' : v, 'everywhere']; };
  const fits = (r, s) => (s === 'shelf' ? r.shelf : r.board), own = (p) => d.rights.filter((r) => fits(r, p.split(':')[0]) && now(r.id, p) !== 'inherit').length, list = d.rights.filter((r) => (all || fits(r, scope)) && !(guests && r.account)), parts = [...new Set(list.map((r) => r.part))];
  const why = (r) => { if (d.founder) return ''; if (g.no) return g.no; if (r.weight >= 2) return 'Only the founder can give admin access.'; return mine.has(r.id) ? '' : 'You can only change permissions you have.'; };
  const option = (p, name, pad = '') => { const n = own(p); return <option key={p} value={p}>{pad}{name}{n ? ` (${n} set)` : ''}</option>; };
  return <Deck><Head title={`Permissions for ${g.name}`} className="pb-0!" />
    <div className="@container px-5 pb-5"><div className="grid items-end gap-x-6 gap-y-3 @lg:grid-cols-[minmax(0,330px)_1fr]"><Pick label="Where" value={place} set={(p) => go(`groups/${g.id}`, { place: p === 'all:0' ? '' : p }, true)}><option value="all:0">Everywhere</option>{d.places.map((s) => <optgroup key={s.id} label={s.name}>{option(`section:${s.id}`, `All of ${s.name}`)}{s.boards.map((b) => option(`board:${b.id}`, b.name))}</optgroup>)}{d.shelves.length > 0 && <optgroup label="Resource categories">{d.shelves.map((s) => option(`shelf:${s.id}`, s.name))}</optgroup>}</Pick>
      {all && <p className="text-[15px] text-soft">Never overrides Yes from other groups.</p>}</div></div>
    {parts.map((part) => <section key={part} className="border-t border-line pt-4 pb-1"><h3 className="px-5 pb-1 text-lg">{part}</h3><ul>{list.filter((r) => r.part === part).map((r) => { const v = now(r.id, place), [up, from] = above(r.id), no = why(r), changed = changes[key(r.id, place)] !== undefined;
      return <li key={r.id} className={`row flex flex-wrap items-center justify-between gap-x-5 gap-y-1.5 px-5 py-2 ${changed ? 'bg-paper-2 shadow-[inset_4px_0_0_var(--sun)]' : ''}`}><span className="flex-1 basis-56">{r.name}{no && !g.no && <span className="block text-sm text-soft">{no}</span>}</span>
        <Answer name={`${r.name}, ${nameOf(d, place)}`} value={all && v === 'no' ? 'inherit' : v} disabled={!!no} set={(x) => pick(r.id, x)} options={all ? [['inherit', 'No'], ['yes', 'Yes'], ['never', 'Never']] : [['inherit', `Default: ${words[up]}`], ['yes', 'Yes'], ['no', 'No'], ['never', 'Never']]} /></li>; })}</ul></section>)}
  </Deck>;
}

/** Everything that was changed, in every group and board, is saved at once. */
function Bar({ d, changes, set, again }) {
  const { busy, run } = useDo(), [see, setSee] = useState(false), said = useMemo(() => saidOf(d), [d]), list = Object.entries(changes).map(([k, now]) => { const [g, right, place] = k.split('|'), [scope, target] = place.split(':'); return { k, group: +g, right, scope, target: +target, was: said[k] ?? 'inherit', now, place }; });
  const save = async () => { const r = await run('rights', { changes: list.map(({ group, right, scope, target, was, now }) => ({ group, right, scope, target, was, now })) }); if (r) { set({}); again(); } };
  const say = (v, x) => (v === 'inherit' ? (x.scope === 'all' ? 'no' : 'default') : v);
  return <div className="sticky bottom-0 z-10 mt-8 bg-[#0e393a] text-white shadow-2xl ring-1 ring-white/25 lg:ml-60 xl:ml-[322px]" role="region" aria-label="Unsaved changes">
    {see && <ul className="max-h-60 overflow-auto border-b border-white/20 px-5 py-3 text-[15px]">{list.map((x) => <li key={x.k} className="flex items-center gap-3 py-1"><span className="flex-1"><b className="font-semibold">{d.groups.find((g) => g.id === x.group)?.name}</b>, {d.rights.find((r) => r.id === x.right)?.name.toLowerCase()}{x.scope !== 'all' && `, in ${nameOf(d, x.place)}`}: {say(x.was, x)}, now <b className="font-semibold">{say(x.now, x)}</b></span><button type="button" className="p-2" aria-label="Undo" onClick={() => { const c = { ...changes }; delete c[x.k]; set(c); }}><Icon n="close" className="size-4" /></button></li>)}</ul>}
    <div className="flex flex-wrap items-center gap-x-5 gap-y-3 px-5 py-3"><button type="button" aria-expanded={see} onClick={() => setSee(!see)} className="flex flex-1 items-center gap-2 py-1 font-semibold">{many(list.length, 'unsaved change', 'unsaved changes')}<Icon n="down" className={`size-4 ${see ? '' : 'rotate-180'}`} /></button><Btn kind="plain" onClick={() => set({})}>Discard</Btn><Btn onClick={save} busy={!!busy}>Save</Btn></div></div>;
}

/* ---------- through the eyes of somebody ---------- */
function Eyes({ q, d }) {
  const { data: e, error, again } = useLoad('eyes', { member: q.member, board: q.board, shelf: q.shelf }), [find, setFind] = useState(''), [got, setGot] = useState([]);
  useEffect(() => { if (find.trim().length < 2) { setGot([]); return undefined; } let live = true; const t = setTimeout(() => ask('GET', 'jump', { q: find }).then((r) => { if (live) setGot(r.members); }, () => {}), 160); return () => { live = false; clearTimeout(t); }; }, [find]);
  const move = (x) => go('groups/eyes', { ...q, ...x }, true), place = q.shelf ? `shelf:${q.shelf}` : q.board ? `board:${q.board}` : '';
  const why = (r) => r.why === 'closed' ? 'Banned.' : r.why === 'founder' ? 'Founder.' : r.why === 'account' ? 'Members only.' : r.said.filter((s) => s[2]).map(([g, a, s]) => `${g}: ${words[a] ?? a}${s === 'board' ? ' (board)' : s === 'section' ? ' (section)' : s === 'shelf' ? ' (category)' : ''}`).join(', ') || 'Not set.';
  return <Deck><Head title={e ? `Permissions of ${e.who ? e.who.name : 'guests'}` : 'Permissions'} />
    <div className="grid gap-4 border-b border-line px-5 pb-5 sm:grid-cols-2"><div className="relative"><Text label="Member" value={find} set={setFind} placeholder={e?.who ? e.who.name : 'Guest'} hint={q.member ? <button type="button" className="link" onClick={() => { setFind(''); move({ member: '' }); }}>Show guests</button> : ''} />
      {got.length > 0 && <ul className="absolute inset-x-0 top-[74px] z-10 bg-paper py-1 shadow-2xl ring-1 ring-line">{got.map((m) => <li key={m.id}><button type="button" className="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-paper-2" onClick={() => { move({ member: m.id }); setFind(''); }}><Face m={m} size={28} />{m.name}</button></li>)}</ul>}</div>
      <Pick label="Where" value={place} set={(p) => { const [s, t] = p.split(':'); move({ board: s === 'board' ? t : '', shelf: s === 'shelf' ? t : '' }); }}><option value="">Everywhere</option>{d.places.map((s) => <optgroup key={s.id} label={s.name}>{s.boards.map((b) => <option key={b.id} value={`board:${b.id}`}>{b.name}</option>)}</optgroup>)}{d.shelves.length > 0 && <optgroup label="Resource categories">{d.shelves.map((s) => <option key={s.id} value={`shelf:${s.id}`}>{s.name}</option>)}</optgroup>}</Pick></div>
    {error ? <Failed error={error} again={again} /> : !e ? <Wait /> : <>{e.who && <p className="px-5 pt-4 text-soft">Groups: {e.groups.join(', ') || 'none'}</p>}
      <ul className="pt-2 pb-2">{e.list.map((r) => <li key={r.id} className="row flex items-center gap-3 px-5 py-2"><span className={`grid size-7 shrink-0 place-items-center rounded-full ${r.yes ? 'bg-teal text-paper' : 'bg-paper-2 text-soft'}`}><Icon n={r.yes ? 'check' : 'close'} className="size-4" /></span><span className="min-w-0 flex-1 sm:flex sm:items-baseline sm:gap-4"><span className="block flex-1 basis-1/2"><span className="sr-only">{r.yes ? 'Yes: ' : 'No: '}</span>{r.name}</span><span className="block flex-1 basis-1/2 text-[15px] text-soft">{why(r)}</span></span></li>)}</ul></>}
  </Deck>;
}
