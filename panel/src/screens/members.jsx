import { useEffect, useRef, useState } from 'react';
import { ask, boot, link } from '../api.js';
import { Btn, Deck, Face, Failed, Field, Head, Icon, Pager, Pick, Seg, Sheet, Tag, Text, Tick, Wait, When, confirm2, day, go, img, many, say, to, useDo, useLoad, useUnsaved } from '../ui.jsx';
import { Lines } from './lines.jsx';

export function Members({ route, setCounts }) { const id = parseInt(route.rest[0], 10); return id ? <Person key={id} id={id} /> : <List q={route.query} setCounts={setCounts} />; }

export const Dot = ({ colour, className = '' }) => <span className={`inline-block size-3 shrink-0 rounded-[3px] ${className}`} style={{ background: colour || 'var(--edge)' }} aria-hidden="true" />;
export const State = ({ m }) => <>{m.founder && <Tag kind="sun">Founder</Tag>}{m.state === 'waiting' && <Tag kind="sun">Not confirmed</Tag>}{m.state === 'banned' && <Tag kind="red">Banned</Tag>}</>;

/* ---------- everybody ---------- */
function List({ q, setCounts }) {
  const [find, setFind] = useState(q.find ?? ''), [adding, setAdding] = useState(false), [on, setOn] = useState({}), [doing, setDoing] = useState(false), sent = useRef(q.find ?? '');
  const move = (x) => go('members', { ...q, page: '', ...x }, true);
  useEffect(() => { if ((q.find ?? '') !== sent.current) { sent.current = q.find ?? ''; setFind(sent.current); } }, [q.find]);
  useEffect(() => { if (find === sent.current) return undefined; const t = setTimeout(() => { sent.current = find; move({ find }); }, 250); return () => clearTimeout(t); }, [find]);
  const { data: d, error, loading, again } = useLoad('members', { find: q.find, state: q.state, group: q.group, sort: q.sort, page: q.page });
  useEffect(() => { if (d) setCounts((c) => ({ ...c, members: d.counts.waiting })); }, [d]);
  const groups = Object.fromEntries((d?.groups ?? []).map((g) => [g.id, g])), picked = Object.values(on), free = (d?.list ?? []).filter((m) => !m.no), every = free.length > 0 && free.every((m) => on[m.id]), cols = 'lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1.6fr)_64px_104px_104px]', plain = !q.find && !q.state && !q.group;
  const tick = (list, yes) => setOn((o) => { const n = { ...o }; for (const m of list) { if (yes) n[m.id] = m; else delete n[m.id]; } return n; });
  return <>
    <div className="flex flex-wrap items-center gap-4 text-mat-ink"><h1 className="grow basis-44 text-4xl md:text-5xl">Members</h1><Btn icon="plus" onClick={() => setAdding(true)} disabled={!d}>Add member</Btn></div>
    <div className="mt-6 mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_200px_190px]">
      <label className="relative block sm:col-span-2 xl:col-span-1"><span className="sr-only">Search by name, email, #ID or IP</span><Icon n="find" className="absolute top-1/2 left-3 size-5 -translate-y-1/2 text-soft" /><input type="search" value={find} onChange={(e) => setFind(e.target.value)} placeholder="Name, email, #ID or IP" autoComplete="off" className="in pl-10!" /></label>
      <label><span className="sr-only">Group</span><select value={q.group ?? ''} onChange={(e) => move({ group: e.target.value })} className="in"><option value="">All groups</option>{d?.groups.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</select></label>
      <label><span className="sr-only">Order</span><select value={q.sort ?? 'new'} onChange={(e) => move({ sort: e.target.value === 'new' ? '' : e.target.value })} className="in"><option value="new">Newest</option><option value="old">Oldest</option><option value="name">Name</option><option value="posts">Most posts</option><option value="seen">Last seen</option></select></label>
    </div>
    <Seg label="Show" value={q.state ?? ''} set={(state) => move({ state })} className="mb-3 text-mat-ink" options={[['', 'All', d?.counts.everybody], ['active', 'Active', d?.counts.active], ['waiting', 'Not confirmed', d?.counts.waiting], ['closed', 'Banned', d?.counts.closed]]} />
    <Deck>{error ? <Failed error={error} again={again} /> : !d ? <Wait rows={9} /> : <div className={loading ? 'opacity-60 transition-opacity delay-200' : ''}>
      {d.list.length > 0 && <div className="flex items-center border-b border-line"><label className={`grid h-11 w-12 shrink-0 cursor-pointer place-items-center self-stretch pl-2 ${free.length ? '' : 'invisible'}`} title="Select all"><input type="checkbox" checked={every} onChange={(e) => tick(free, e.target.checked)} aria-label="Select all" /></label><span className="text-sm font-semibold text-soft lg:hidden">Select all</span><div aria-hidden="true" className={`hidden min-w-0 flex-1 gap-4 py-2.5 pr-5 pl-1 text-sm font-semibold text-soft lg:grid ${cols}`}><span>Name</span><span>Group</span><span>Email</span><span className="text-right">Posts</span><span>Joined</span><span>Last seen</span></div></div>}
      <ul>{d.list.map((m) => { const g = groups[m.groups[0]]; return <li key={m.id} className={`row flex ${on[m.id] ? 'bg-paper-2 shadow-[inset_4px_0_0_var(--sun)]' : ''}`}><label className={`grid w-12 shrink-0 place-items-center pl-2 ${m.no ? '' : 'cursor-pointer'}`} title={m.no || undefined}><input type="checkbox" checked={!!on[m.id]} disabled={!!m.no} onChange={(e) => tick([m], e.target.checked)} aria-label={`Select ${m.name}`} /></label><a href={to(`members/${m.id}`)} className={`grid min-w-0 flex-1 grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-0.5 py-2 pr-5 pl-1 hover:bg-paper-2 hover:no-underline ${cols}`}>
        <span className="flex min-w-0 items-center gap-3 max-lg:row-span-2"><Face m={m} size={36} /><span className="min-w-0"><b className="flex items-center gap-2"><span className="truncate">{m.name}</span><State m={m} /></b><span className="block truncate text-sm text-soft lg:hidden">{g?.name}{m.groups.length > 1 && ` and ${m.groups.length - 1} more`}</span></span></span>
        <span className="flex min-w-0 items-center gap-2 max-lg:hidden"><Dot colour={g?.colour} /><span className="truncate">{g?.name}{m.groups.length > 1 && <span className="text-soft"> +{m.groups.length - 1}</span>}</span></span>
        <span className="truncate text-soft max-lg:hidden">{m.mail}</span>
        <span className="text-right tabular-nums"><span className="lg:hidden">{many(m.posts, 'post', 'posts')}</span><span className="max-lg:hidden">{m.posts.toLocaleString('en')}</span></span>
        <span className="text-sm text-soft max-lg:hidden">{day(m.joined, { month: 'short' })}</span>
        <span className="text-right text-sm text-soft lg:text-left"><When t={m.seen} /></span>
      </a></li>; })}</ul>
      {!d.list.length && <div className="p-6"><h2 className="text-xl">{plain ? 'No members yet' : 'Nothing found'}</h2>{!plain && <Btn kind="plain" className="mt-4" onClick={() => { sent.current = ''; setFind(''); go('members'); }}>Show all</Btn>}</div>}
      <Pager page={d.page} pages={d.pages} href={(page) => to('members', { ...q, page: page > 1 ? page : '' })} /></div>}
    </Deck>
    {picked.length > 0 && <div className="sticky bottom-0 z-10 mt-6 flex flex-wrap items-center gap-x-5 gap-y-3 bg-[#0e393a] px-5 py-3 text-white shadow-2xl ring-1 ring-white/25" role="region" aria-label="Selected members"><p className="min-w-0 flex-1 basis-40 font-semibold">{picked.length} selected</p><Btn kind="plain" onClick={() => setOn({})}>Clear</Btn><Btn onClick={() => setDoing(true)}>Actions</Btn></div>}
    {adding && <Add groups={d.groups} onClose={() => setAdding(false)} />}
    {doing && <Many who={picked} groups={d.groups} onClose={() => setDoing(false)} done={(left) => { setOn(Object.fromEntries(left.filter((m) => on[m.id]).map((m) => [m.id, on[m.id]]))); again(); }} />}
  </>;
}

const jobs = [['in', 'Add to group'], ['out', 'Remove from group'], ['close', 'Ban'], ['open', 'Unban'], ['keys', 'Confirm'], ['devices', 'Sign out on all devices']];

/** One thing for everybody who is ticked. Whoever is left out stays ticked. */
function Many({ who, groups, onClose, done }) {
  const ok = groups.filter((g) => !g.no), { busy, bad, run } = useDo(), [what, setWhat] = useState('in'), [group, setGroup] = useState(''), [days, setDays] = useState('7'), [why, setWhy] = useState(''), [not, setNot] = useState(null);
  const save = async (e) => { e.preventDefault(); const r = await run('members/many', { do: what, ids: who.map((m) => m.id), group: Number(group), days: Number(days), why }); if (r) { done(r.not); if (r.not.length) setNot(r.not); else onClose(); } };
  if (not) return <Sheet title={`${not.length} skipped`} onClose={onClose}><ul className="max-h-80 overflow-auto">{not.map((x) => <li key={x.id} className="row py-2"><b className="font-semibold">{x.name}</b><span className="block text-[15px] text-soft">{x.why}</span></li>)}</ul><Btn className="mt-5" onClick={onClose}>OK</Btn></Sheet>;
  return <Sheet title={many(who.length, 'member', 'members')} onClose={onClose}><form onSubmit={save} className="grid gap-5">
    <ul className="flex max-h-32 flex-wrap gap-2 overflow-auto">{who.map((m) => <li key={m.id} className="flex min-h-9 items-center gap-2 rounded-md bg-paper-2 py-1 pr-3 pl-1.5"><Face m={m} size={24} />{m.name}</li>)}</ul>
    <Pick label="Action" value={what} set={setWhat} bad={bad.do || bad.ids}>{jobs.map(([k, t]) => <option key={k} value={k}>{t}</option>)}</Pick>
    {(what === 'in' || what === 'out') && <Pick label="Group" value={group} set={setGroup} bad={bad.group} required><option value="">Choose a group</option>{ok.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</Pick>}
    {what === 'close' && <><Pick label="Length" value={days} set={setDays} bad={bad.days}><option value="1">1 day</option><option value="7">7 days</option><option value="30">30 days</option><option value="90">90 days</option><option value="0">Permanent</option></Pick><Text label="Reason (shown to the member)" value={why} set={setWhy} bad={bad.why} maxLength={200} /></>}
    {bad.form && <p className="font-semibold text-red">{bad.form}</p>}
    <div className="flex flex-wrap gap-3"><Btn type="submit" kind={what === 'close' ? 'red' : ''} busy={!!busy}>{what === 'close' ? 'Ban' : 'Apply'}</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn></div></form></Sheet>;
}

function Add({ groups, onClose }) {
  const ok = groups.filter((g) => !g.no), { busy, bad, run } = useDo(), [name, setName] = useState(''), [mail, setMail] = useState(''), [group, setGroup] = useState(ok.find((g) => g.slot === 'members')?.id ?? ok[0]?.id);
  const save = async (e) => { e.preventDefault(); const r = await run('members/new', { name, mail, group: Number(group) }); if (r) { onClose(); go(`members/${r.id}`); } };
  return <Sheet title="Add member" onClose={onClose}><form onSubmit={save} className="grid gap-5"><p className="text-soft">They get an email with a link to set a password.</p>
    <Text label="Name" value={name} set={setName} bad={bad.name} autoFocus required maxLength={60} /><Text label="Email" type="email" value={mail} set={setMail} bad={bad.mail} required maxLength={200} />
    <Pick label="Group" value={group} set={setGroup} bad={bad.group}>{ok.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}</Pick>
    {bad.form && <p className="font-semibold text-red">{bad.form}{boot.can['admin.settings'] && <> <a className="underline" href={to('settings/mail')}>Email settings</a></>}</p>}
    <div className="mt-1 flex gap-3"><Btn type="submit" busy={!!busy}>Add</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn></div></form></Sheet>;
}

/* ---------- one person ---------- */
function Person({ id }) {
  const { data: d, error, again } = useLoad(`member/${id}`), act = useDo(), [sheet, setSheet] = useState(''), [work, setWork] = useState(null);
  const back = <a href={to('members')} className="mb-4 inline-flex items-center gap-1.5 py-1 font-semibold text-mat-ink"><Icon n="left" className="size-4" />All members</a>;
  if (error && !d) return <>{back}<Deck><Failed error={error} again={again} /></Deck></>;
  if (!d) return <>{back}<Deck className="mt-52"><Wait /></Deck></>;
  const m = d.member, no = d.no, closed = m.state === 'banned', waiting = m.state === 'waiting', dark = document.documentElement.dataset.theme === 'night';
  const run = async (what, data = {}, o) => { const r = await act.run(`member/${id}/${what}`, data, { name: what, ...o }); if (r) { setSheet(''); again(); } return r; };
  // step by step, so a busy member does not hold up the whole town
  const steps = async (how, batch) => {
    let r = { batch, left: 1 }, all = how === 'sweep' ? d.left + d.shares : 0;
    setWork({ how, done: 0, all });
    while (r?.left) { try { r = await ask('POST', `member/${id}/${how}`, r.batch ? { batch: r.batch } : {}); } catch (e) { say(e.message, true); break; } all = Math.max(all, r.left); setWork({ how, done: all - r.left, all }); }
    if (r?.left === 0) say(how === 'sweep' ? `Everything by ${m.name} was removed.` : `Everything by ${m.name} was restored.`);
    setWork(null); again();
  };
  const sweep = async () => { if (await confirm2({ title: `Remove everything by ${m.name}?`, text: 'All topics, posts, resources, reviews, albums and comments. You can restore them later.', yes: 'Remove everything', kind: 'red' })) steps('sweep'); };
  const sure = async (what, title, text, yes, data) => { if (await confirm2({ title, text, yes })) run(what, data); };
  return <>{back}
    <Deck stand={<div className="pointer-events-none relative z-10 mx-5 -mb-3 flex h-56 items-end md:mx-8" aria-hidden="true"><img src={img(`h-${m.house}-${m.floors}${dark ? '-n' : ''}`)} alt="" className="h-[270px] w-auto" /><img src={img(`p-${m.figure}`)} alt="" className="-ml-2 h-28 w-auto" /></div>}>
      <div className="flex flex-wrap items-start gap-x-5 gap-y-4 px-5 pt-5 pb-5 md:px-8"><Face m={m} size={72} /><div className="min-w-0 flex-1 basis-60"><h1 className="flex flex-wrap items-center gap-x-3 gap-y-1 text-3xl md:text-4xl">{m.name}<State m={m} /></h1>
        <p className="mt-2 text-soft">ID {m.id}, joined {day(m.joined)}, {many(m.posts, 'post', 'posts')}, last seen <When t={m.seen} /></p></div>
        {m.path && <a className="btn plain" href={link(m.path)}>View profile</a>}</div>
      {no && <p className="flex items-center gap-3 border-t border-line bg-paper-2 px-5 py-3 md:px-8"><Icon n="lock" />{no}</p>}
      {closed && <div className="flex flex-wrap items-center gap-x-6 gap-y-3 border-t border-line bg-paper-2 px-5 py-4 md:px-8"><p className="flex-1 basis-64"><b>{m.until ? `Banned until ${day(m.until, { hour: '2-digit', minute: '2-digit' })}.` : 'Banned permanently.'}</b> {m.why || 'No reason given.'}</p>{!no && <Btn busy={act.busy === 'open'} onClick={() => run('open')}>Unban</Btn>}</div>}
      {waiting && <div className="flex flex-wrap items-center gap-x-6 gap-y-3 border-t border-line bg-paper-2 px-5 py-4 md:px-8"><p className="flex-1 basis-64"><b>Email not confirmed.</b></p>{!no && <Btn icon="key" busy={act.busy === 'keys'} onClick={() => run('keys')}>Confirm</Btn>}</div>}
      <div className="border-t border-line lg:grid lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)]">
        <div className="min-w-0 divide-y divide-line lg:border-r lg:border-line">
          <Name key={`${m.name} ${m.mail}`} m={m} no={no} run={run} act={act} />
          <Belongs key={JSON.stringify([d.in, d.main])} d={d} run={run} act={act} />
          <Wrote d={d} work={work} sweep={sweep} bring={(b) => steps('bring', b)} />
          <Shows d={d} act={act} clear={(what) => sure('clear', what === 'photo' ? 'Remove the avatar?' : 'Remove the profile texts?', what === 'photo' ? '' : 'Short bio, location, website, about and signature.', 'Remove', { what })} />
        </div>
        <div className="min-w-0 divide-y divide-line max-lg:border-t max-lg:border-line">
          <Devices d={d} act={act} out={() => sure('devices', `Sign ${m.name} out on all devices?`, '', 'Sign out')} />
          {!no && <section className="p-5 md:px-8"><h2 className="mb-4 text-xl">Account</h2><div className="grid justify-items-start gap-3.5">
            {!closed && <><Btn kind="plain" icon="mail" busy={act.busy === 'link'} disabled={!d.mail_works} onClick={() => sure('link', 'Send a password link?', `To ${m.mail}. The link works for two days.`, 'Send')}>Send password link</Btn>{!d.mail_works && <p className="-mt-1 text-[15px] text-soft">Email not tested.</p>}</>}
            {!closed && <Btn kind="plain" icon="stop" onClick={() => setSheet('close')}>Ban</Btn>}
            {d.hand && <Btn kind="plain" icon="key" onClick={() => setSheet('hand')}>Make founder</Btn>}
            <Btn kind="red" icon="bin" onClick={() => setSheet('erase')}>Delete account</Btn></div></section>}
          {d.log.length > 0 && <section className="pt-4 pb-3"><h2 className="px-5 pb-3 text-xl md:px-8">Staff log</h2><Lines list={d.log} /></section>}
        </div>
      </div>
    </Deck>
    {sheet === 'close' && <Close m={m} act={act} run={run} onClose={() => setSheet('')} />}
    {sheet === 'hand' && <Hand m={m} act={act} onClose={() => setSheet('')} again={again} />}
    {sheet === 'erase' && <Erase m={m} left={d.left + d.shares + d.hangs + d.waits} act={act} onClose={() => setSheet('')} />}
  </>;
}

const Part = ({ title, children }) => <section className="p-5 md:px-8 md:py-6"><h2 className="mb-4 text-xl">{title}</h2>{children}</section>;

function Name({ m, no, run, act }) {
  const [name, setName] = useState(m.name), [mail, setMail] = useState(m.mail), dirty = name !== m.name || mail !== m.mail; useUnsaved(dirty);
  return <Part title="Name and email"><form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); run('save', { name, mail }); }}><Text label="Name" value={name} set={setName} bad={act.bad.name} disabled={!!no} maxLength={60} /><Text label="Email" type="email" value={mail} set={setMail} bad={act.bad.mail} disabled={!!no} maxLength={200} />
    {!no && <div className="flex gap-3"><Btn type="submit" disabled={!dirty} busy={act.busy === 'save'}>Save</Btn>{dirty && <Btn kind="plain" onClick={() => { setName(m.name); setMail(m.mail); }}>Discard</Btn>}</div>}</form></Part>;
}

function Belongs({ d, run, act }) {
  const [on, setOn] = useState(d.in), [main, setMain] = useState(d.main), first = on.includes(main) ? main : on[0], dirty = JSON.stringify([[...on].sort(), first]) !== JSON.stringify([[...d.in].sort(), d.main]); useUnsaved(dirty);
  return <Part title="Groups"><ul>{d.groups.map((g) => { const has = on.includes(g.id), stop = d.no || g.no; return <li key={g.id} className="row flex min-h-12 flex-wrap items-center gap-x-4 gap-y-1 py-1.5"><Tick className="flex-1" label={<span className="inline-flex max-w-full items-center gap-2"><Dot colour={g.colour} /><span className="min-w-0">{g.name}</span></span>} hint={!d.no && g.no} on={has} disabled={!!stop} set={(v) => setOn(v ? [...on, g.id] : on.filter((x) => x !== g.id))} />
    {has && (first === g.id ? <Tag>Main group</Tag> : !d.no && <button type="button" className="link py-1 text-[15px]" onClick={() => setMain(g.id)}>Set as main group</button>)}</li>; })}</ul>
    {act.bad.groups && <p className="mt-2 font-semibold text-red">{act.bad.groups}</p>}
    {!d.no && <div className="mt-4 flex gap-3"><Btn disabled={!dirty || !on.length} busy={act.busy === 'groups'} onClick={() => run('groups', { groups: on, main: first })}>Save</Btn>{dirty && <Btn kind="plain" onClick={() => { setOn(d.in); setMain(d.main); }}>Discard</Btn>}</div>}</Part>;
}

function Wrote({ d, work, sweep, bring }) {
  const m = d.member;
  return <Part title="Content">{work ? <div role="status"><p className="mb-2 font-semibold">{work.how === 'sweep' ? 'Removing' : 'Restoring'}, {work.done} of {work.all}. Stay on this page.</p><div className="h-3 overflow-hidden rounded bg-paper-2"><div className="h-full bg-teal transition-[width]" style={{ width: `${work.all ? (work.done / work.all) * 100 : 5}%` }} /></div></div> : <>
    <p className="text-soft">{[d.left > 0 && `${many(m.posts, 'post', 'posts')} in ${many(d.left, 'topic', 'topics')}`, d.shares > 0 && many(d.shares, 'resource or review', 'resources and reviews'), d.hangs > 0 && many(d.hangs, 'album or comment', 'albums and comments'), d.waits > 0 && `${d.waits} waiting for approval`].filter(Boolean).join(', ') || 'Nothing yet.'}</p>
    {!d.no && d.left + d.shares + d.hangs + d.waits > 0 && <Btn kind="plain" icon="broom" className="mt-4" onClick={sweep}>Remove everything</Btn>}
    {d.sweeps.map((s) => <div key={s.id} className="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2"><p className="flex-1 basis-56">Removed <When t={s.at} />.</p>{!d.no && <Btn kind="plain" icon="back" onClick={() => bring(s.id)}>Restore</Btn>}</div>)}</>}</Part>;
}

function Shows({ d, act, clear }) {
  const m = d.member, rows = [['Short bio', m.motto], ['Location', m.place], ['Website', m.site], ['About', m.about], ['Signature', m.sign]].filter(([, v]) => v), can = d.care && !d.no;
  return <Part title="Profile">{rows.length ? <dl className="grid gap-2">{rows.map(([k, v]) => <div key={k} className="grid grid-cols-[80px_minmax(0,1fr)] gap-3"><dt className="text-soft">{k}</dt><dd className="[overflow-wrap:anywhere] whitespace-pre-line">{v}</dd></div>)}</dl> : <p className="text-soft">Empty.</p>}
    {can && (m.photo || rows.length > 0) && <div className="mt-4 flex flex-wrap gap-3">{m.photo && <Btn kind="plain" busy={act.busy === 'clear'} onClick={() => clear('photo')}>Remove avatar</Btn>}{rows.length > 0 && <Btn kind="plain" busy={act.busy === 'clear'} onClick={() => clear('texts')}>Remove texts</Btn>}</div>}</Part>;
}

function Devices({ d, act, out }) {
  return <section className="p-5 md:px-8 md:py-6"><h2 className="mb-2 text-xl">Devices</h2>{d.devices.length ? <ul>{d.devices.map((x) => <li key={x.id} className="row flex items-center gap-3 py-2.5"><Icon n={x.phone ? 'phone' : 'screen'} className="size-6 text-soft" /><span className="min-w-0 flex-1"><b className="font-semibold">{x.name}</b><a href={to('members', { find: x.ip })} className="block truncate text-sm text-soft">{x.ip}</a></span><span className="text-sm text-soft"><When t={x.seen} /></span></li>)}</ul> : <p className="text-soft">Not signed in.</p>}
    {!d.no && d.devices.length > 0 && <Btn kind="plain" icon="out" className="mt-3" busy={act.busy === 'devices'} onClick={out}>Sign out on all devices</Btn>}
    {d.near.length > 0 && <><h3 className="mt-6 mb-2 font-semibold">Same IP address</h3><ul className="flex flex-wrap gap-2">{d.near.map((m) => <li key={m.id}><a href={to(`members/${m.id}`)} className="flex min-h-10 items-center gap-2 rounded-md bg-paper-2 py-1 pr-3 pl-1.5"><Face m={m} size={28} />{m.name}</a></li>)}</ul></>}</section>;
}

function Close({ m, act, run, onClose }) {
  const [days, setDays] = useState('7'), [other, setOther] = useState('60'), [why, setWhy] = useState('');
  return <Sheet title={`Ban ${m.name}`} onClose={onClose}><form className="grid gap-5" onSubmit={(e) => { e.preventDefault(); run('close', { days: Number(days === 'other' ? other : days), why }); }}><Pick label="Length" value={days} set={setDays} bad={days !== 'other' && act.bad.days}><option value="1">1 day</option><option value="3">3 days</option><option value="7">7 days</option><option value="14">14 days</option><option value="30">30 days</option><option value="90">90 days</option><option value="other">Custom</option><option value="0">Permanent</option></Pick>
    {days === 'other' && <Text label="Days" type="number" min="1" max="3650" required value={other} set={setOther} bad={act.bad.days} />}
    <Text label="Reason (shown to the member)" value={why} set={setWhy} bad={act.bad.why} maxLength={200} />
    <div className="flex flex-wrap gap-3"><Btn type="submit" kind="red" busy={act.busy === 'close'}>Ban</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn></div></form></Sheet>;
}

/** The founder makes somebody else the founder. */
function Hand({ m, act, onClose, again }) {
  const [name, setName] = useState(''), [password, setPassword] = useState('');
  const save = async (e) => { e.preventDefault(); const r = await act.run(`member/${m.id}/founder`, { name, password }, { name: 'hand' }); if (r) { onClose(); again(); } };
  return <Sheet title={`Make ${m.name} the founder`} onClose={onClose}><form className="grid gap-5" onSubmit={save}><p className="text-soft">They get full control of the forum. You stay an admin, and only they can undo this.</p>
    <Text label={`Enter ${m.name} to confirm`} value={name} set={setName} bad={act.bad.name} /><Text label="Your password" type="password" autoComplete="current-password" value={password} set={setPassword} bad={act.bad.password} />
    {act.bad.form && <p className="font-semibold text-red">{act.bad.form}</p>}
    <div className="flex flex-wrap gap-3"><Btn type="submit" kind="red" busy={act.busy === 'hand'} disabled={!password || name.trim().toLowerCase() !== m.name.toLowerCase()}>Make founder</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn></div></form></Sheet>;
}

function Erase({ m, left, act, onClose }) {
  const [name, setName] = useState(''), [keep, setKeep] = useState(false);
  const save = async (e) => { e.preventDefault(); const r = await act.run(`member/${m.id}/erase`, { name, keep }, { name: 'erase' }); if (r) { onClose(); go('members', {}, true); } };
  return <Sheet title={`Delete ${m.name}`} onClose={onClose}><form className="grid gap-5" onSubmit={save}><p className="text-soft">This cannot be undone.{left > 0 && ' Posts, resources and pictures stay. To remove them too, use "Remove everything" first.'}</p>
    <Tick label="Keep the name on posts" hint={'Otherwise "Former member".'} on={keep} set={setKeep} />
    <Text label={`Enter ${m.name} to confirm`} value={name} set={setName} bad={act.bad.name} />
    <div className="flex flex-wrap gap-3"><Btn type="submit" kind="red" busy={act.busy === 'erase'} disabled={name.trim().toLowerCase() !== m.name.toLowerCase()}>Delete account</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn></div></form></Sheet>;
}
