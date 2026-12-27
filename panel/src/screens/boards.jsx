import { useState } from 'react';
import { boot } from '../api.js';
import { useOrder } from '../drag.js';
import { Btn, Deck, Failed, Icon, Pick, Sheet, Square, Tag, Text, Tick, Wait, confirm2, go, img, many, to, useDo, useLoad } from '../ui.jsx';

const night = () => (document.documentElement.dataset.theme === 'night' ? '-night' : '');
const Building = ({ mark, ...p }) => <img src={img(`b-${mark}${night()}`)} alt="" {...p} />;

export function Boards({ route }) {
  const { data: d, error, again, set } = useLoad('boards'), { busy, bad, run, setBad } = useDo(), [word, setWord] = useState(''), [name, setName] = useState(null);
  const boards = Object.fromEntries((d?.sections ?? []).flatMap((s) => s.boards.map((b) => [b.id, { ...b, section: s.id }]))), plan = (d?.sections ?? []).map((s) => ({ id: s.id, name: s.name, items: s.boards.map((b) => b.id) }));
  const keep = async (list) => { const r = await run('boards/order', { sections: list.map((s) => ({ id: s.id, boards: s.items })) }, { quietly: true }); if (r) set((o) => ({ ...o, sections: list.map((l) => ({ ...o.sections.find((s) => s.id === l.id), boards: l.items.map((id) => boards[id]) })) })); else again(); };
  const o = useOrder(plan, keep, setWord), shift = (i, by) => { const l = [...plan], [x] = l.splice(i, 1); l.splice(i + by, 0, x); keep(l); };
  if (error && !d) return <Deck><Failed error={error} again={again} /></Deck>;
  const close = () => go('boards', {}, true), id = parseInt(route.rest[0], 10), fresh = route.rest[0] === 'new';
  const saveSection = async (e) => { e.preventDefault(); if (await run(name.id ? `section/${name.id}/save` : 'sections/new', { name: name.name })) { setName(null); again(); } };
  const dropSection = async (s) => { if (await confirm2({ title: `Delete the section ${s.name}?`, yes: 'Delete', kind: 'red' }) && await run(`section/${s.id}/remove`)) again(); };
  return <>
    <div className="flex flex-wrap items-center gap-3 text-mat-ink"><h1 className="grow basis-44 text-4xl md:text-5xl">Boards</h1><Btn kind="plain" icon="plus" onClick={() => { setBad({}); setName({ id: 0, name: '' }); }} disabled={!d}>New section</Btn></div>
    <p className="mt-3 max-w-[62ch] text-lg text-mat-soft">Drag boards to reorder them.</p>
    <p className="sr-only" role="status" aria-live="assertive">{word}</p>
    <div ref={o.box} className={`mt-2 [overflow-anchor:none] ${o.moving ? 'cursor-grabbing select-none' : ''}`}>{!d ? <Deck className="mt-36"><Wait /></Deck> : o.list.map((l, i) => { const s = d.sections.find((x) => x.id === l.id), marks = l.items.filter((b) => boards[b]?.landmark); return <Deck key={l.id} className="mb-12" stand={<div className="pointer-events-none relative z-10 mx-4 -mb-5 flex h-28 items-end gap-1 sm:h-36 sm:gap-3" aria-hidden="true">{marks.map((b) => <span key={b} data-flip={b} className="flex max-w-36 min-w-0 flex-1 items-end"><Building mark={boards[b].landmark} className={`h-auto w-full transition-transform ${o.held === b ? '-translate-y-2' : ''}`} /></span>)}</div>}>
      <div className="flex flex-wrap items-center gap-x-1 px-5 pt-3 pb-2"><h2 className="mr-auto text-xl">{l.name}</h2><Square icon="edit" label={`Rename ${l.name}`} onClick={() => { setBad({}); setName({ id: l.id, name: l.name }); }} />{!l.items.length && <Square icon="bin" label={`Delete ${l.name}`} onClick={() => dropSection(l)} />}<Square icon="up" label={`Move ${l.name} up`} disabled={!i} onClick={() => shift(i, -1)} /><Square icon="down" label={`Move ${l.name} down`} disabled={i === o.list.length - 1} onClick={() => shift(i, 1)} /></div>
      <ul data-list={l.id} className="min-h-12 border-t border-line">{l.items.map((x) => { const b = boards[x]; return <li key={x} data-row={x} className={`row relative flex items-center gap-2 bg-paper py-2 pr-3 pl-1 sm:gap-3 ${o.held === x ? 'z-20 shadow-[0_10px_24px_-6px_rgb(0_0_0/.45)] ring-2 ring-sun' : ''}`}>
        <button type="button" {...o.grip(x, b.name)} aria-label={`Move ${b.name}`} title="Drag to move" className={`grid h-11 w-10 shrink-0 place-items-center rounded text-soft hover:bg-paper-2 ${o.held === x ? 'cursor-grabbing' : 'cursor-grab'}`}><Icon n="grip" /></button>
        <a href={to(`boards/${x}`)} draggable={false} className="min-w-0 flex-1 hover:no-underline"><b className="flex flex-wrap items-center gap-x-2">{b.name}{b.label && b.label !== b.name && <Tag>{b.label}</Tag>}{d.news === x && <Tag kind="sun">News</Tag>}</b><span className="line-clamp-2 text-[15px] text-soft">{b.about}</span></a>
        <span className="w-36 shrink-0 text-[15px] text-soft max-md:hidden">{b.who === 'everybody' ? 'Everyone' : b.who === 'members' ? 'Members only' : <span className="inline-flex items-center gap-1.5"><Icon n="lock" className="size-4" />Some groups</span>}</span>
        <span className="w-24 shrink-0 text-right text-[15px] text-soft tabular-nums max-md:hidden">{many(b.topics, 'topic', 'topics')}</span>
        <a href={to(`boards/${x}`)} aria-label={`Edit ${b.name}`} title="Edit" className="grid size-10 shrink-0 place-items-center rounded-md hover:bg-paper-2"><Icon n="edit" /></a></li>; })}{!l.items.length && <li className="px-5 py-4 text-soft">No boards yet.</li>}</ul>
      <div className="border-t border-line px-5 py-3"><a href={to('boards/new', { in: l.id })} aria-label={`Add board to ${l.name}`} className="inline-flex items-center gap-2 py-1 font-semibold"><Icon n="plus" className="size-[18px]" />Add board</a></div>
    </Deck>; })}</div>
    {d && boards[id] && <Board key={id} b={boards[id]} d={d} boards={boards} onClose={close} again={again} />}
    {d && fresh && <Board key="new" b={{ id: 0, name: '', about: '', label: '', landmark: '', section: Number(route.query.in) || d.sections[0]?.id }} d={d} boards={boards} onClose={close} again={again} />}
    {name && <Sheet title={name.id ? 'Rename section' : 'New section'} onClose={() => setName(null)}><form onSubmit={saveSection} className="grid gap-5"><Text label="Name" value={name.name} set={(x) => setName({ ...name, name: x })} bad={bad.name} autoFocus required maxLength={60} /><div className="flex gap-3"><Btn type="submit" busy={!!busy}>Save</Btn><Btn kind="plain" onClick={() => setName(null)}>Cancel</Btn></div></form></Sheet>}
  </>;
}

function Board({ b, d, boards, onClose, again }) {
  const [v, set] = useState({ name: b.name, about: b.about, label: b.label, landmark: b.landmark, news: d.news === b.id && b.id > 0, who: 'everybody', section: b.section }), { busy, bad, run } = useDo(), [drop, setDrop] = useState(false), [into, setInto] = useState('');
  const others = Object.fromEntries(Object.values(boards).filter((x) => x.landmark && x.id !== b.id).map((x) => [x.landmark, x.name])), f = (k) => ({ value: v[k], set: (x) => set({ ...v, [k]: x }), bad: bad[k] });
  const save = async (e) => { e.preventDefault(); if (await run(b.id ? `board/${b.id}/save` : 'boards/new', v)) { again(); onClose(); } };
  const remove = async (e) => { e.preventDefault(); if (await run(`board/${b.id}/remove`, { to: Number(into) }, { name: 'remove' })) { again(); onClose(); } };
  if (drop) return <Sheet title={`Delete ${b.name}`} onClose={onClose}><form onSubmit={remove} className="grid gap-5">{b.topics > 0 && <Pick label={`Move ${many(b.topics, 'topic', 'topics')} to`} value={into} set={setInto} bad={bad.to} required><option value="">Choose a board</option>{d.sections.map((s) => <optgroup key={s.id} label={s.name}>{s.boards.filter((x) => x.id !== b.id).map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}</optgroup>)}</Pick>}<div className="flex flex-wrap gap-3"><Btn type="submit" kind="red" busy={!!busy}>Delete board</Btn><Btn kind="plain" onClick={() => setDrop(false)}>Cancel</Btn></div></form></Sheet>;
  return <Sheet title={b.id ? b.name : 'New board'} onClose={onClose} wide={680}><form onSubmit={save} className="grid gap-5">
    <div className="grid gap-5 sm:grid-cols-[minmax(0,1fr)_200px]"><Text label="Name" {...f('name')} required maxLength={60} autoFocus={!b.id} /><Text label="Short name" hint="For the map." {...f('label')} maxLength={20} /></div>
    <Text label="Description" {...f('about')} maxLength={200} />
    <fieldset><legend className="mb-1.5 font-semibold">Building</legend><div className="grid grid-cols-4 gap-2 sm:grid-cols-7">{['', ...d.marks].map((m) => <label key={m} title={m ? `${boot.marks[m]}${others[m] ? `, used by ${others[m]}` : ''}` : 'No building'} className="relative grid aspect-square cursor-pointer place-items-center rounded-md bg-paper-2 p-1 text-center text-sm has-checked:ring-3 has-checked:ring-sun has-focus-visible:outline-3 has-focus-visible:outline-ink"><input type="radio" name="mark" checked={v.landmark === m} onChange={() => set({ ...v, landmark: m })} className="absolute inset-0 size-full cursor-pointer opacity-0" />{m ? <><Building mark={m} className={others[m] && v.landmark !== m ? 'opacity-45' : ''} /><span className="sr-only">{boot.marks[m]}</span></> : 'None'}</label>)}</div>
      <p className="mt-2 min-h-6 text-[15px] text-soft">{v.landmark ? `${boot.marks[v.landmark]}${others[v.landmark] ? `, used by ${others[v.landmark]}. The two will swap.` : ''}` : 'Not shown on the map.'}</p>{bad.landmark && <p className="font-semibold text-red">{bad.landmark}</p>}</fieldset>
    {b.id ? <><Tick label="Use as news board" on={v.news} set={(news) => set({ ...v, news })} />{d.rights && <a className="link justify-self-start" href={to('groups', { place: `board:${b.id}` })}>Permissions</a>}</>
      : <div className="grid gap-5 sm:grid-cols-2"><Pick label="Section" value={v.section} set={(x) => set({ ...v, section: Number(x) })}>{d.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Pick><Pick label="Visible to" value={v.who} set={(who) => set({ ...v, who })}><option value="everybody">Everyone</option><option value="members">Members only</option><option value="team">Staff only</option></Pick></div>}
    {bad.form && <p className="font-semibold text-red">{bad.form}</p>}
    <div className="flex flex-wrap items-center gap-3"><Btn type="submit" busy={!!busy}>{b.id ? 'Save' : 'Add board'}</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn>{b.id > 0 && <button type="button" className="link ml-auto py-1" onClick={() => setDrop(true)}>Delete board</button>}</div></form></Sheet>;
}
