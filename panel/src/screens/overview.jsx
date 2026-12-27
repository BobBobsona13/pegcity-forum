import { useEffect, useRef, useState } from 'react';
import { boot, link } from '../api.js';
import { Deck, Face, Failed, Head, Wait, When, day, img, many, to, useLoad, useWide } from '../ui.jsx';
import { Lines } from './lines.jsx';

const steps = [1, 2, 5, 10, 20, 50, 100, 200, 500, 1000, 2000, 5000, 10000];

/** Thirty days of posts. Every day is a house, and every few posts add a floor. */
function Towers({ days: all }) {
  const wide = useWide(560), days = wide ? all : all.slice(-14), most = Math.max(...days.map((d) => d.posts)), per = steps.find((s) => most / s <= 8) ?? steps.at(-1), [at, setAt] = useState(-1), [table, setTable] = useState(false), list = useRef(null), total = days.reduce((n, d) => n + d.posts, 0);
  const label = (d, i) => (i === days.length - 1 ? 'Today' : new Date(`${d.date}T12:00`).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }));
  const key = (e) => { const n = { ArrowLeft: -1, ArrowRight: 1 }[e.key]; if (!n) return; e.preventDefault(); const k = Math.max(0, Math.min(days.length - 1, (at < 0 ? days.length - 1 : at) + n)); setAt(k); list.current.children[k].focus(); };
  const joined = days.reduce((n, d) => n + d.joined, 0);
  return <Deck className="@container mt-3" stand={<ol ref={list} style={{ '--w': `min(26px, calc((100cqw - 32px) / ${days.length}))` }} onKeyDown={key} onPointerLeave={() => setAt(-1)} aria-label={`Posts on each of the last ${days.length} days`} className="towers relative z-10 -mb-3 flex h-44 items-end px-4 md:h-56">
    {days.map((d, i) => <li key={d.date} tabIndex={i === (at < 0 ? days.length - 1 : at) ? 0 : -1} onFocus={() => setAt(i)} onBlur={() => setAt(-1)} onPointerEnter={() => setAt(i)} aria-label={`${label(d, i)}: ${many(d.posts, 'post', 'posts')}, ${many(d.joined, 'new member', 'new members')}`} className="relative flex h-full flex-1 items-end justify-center focus-visible:outline-0">
      {d.posts > 0 ? <i className={`tower ${at === i ? 'outline-3 outline-sun' : ''}`} style={{ '--f': Math.ceil(d.posts / per), animationDelay: `${i * 12}ms` }} /> : <i className={`mb-1 size-1.5 rounded-xs ${at === i ? 'bg-sun' : 'bg-[#a06f3f]/70'}`} />}
      {at === i && <span className={`pointer-events-none absolute bottom-full z-20 mb-1 w-max bg-[#0e393a] px-3 py-2 text-sm text-white shadow-lg ring-1 ring-white/20 ${i < 6 ? 'left-0' : i > days.length - 7 ? 'right-0' : ''}`}><b className="block text-base">{many(d.posts, 'post', 'posts')}</b>{label(d, i)}{d.joined > 0 && <span className="block">{many(d.joined, 'new member', 'new members')}</span>}</span>}
    </li>)}
  </ol>}>
    <div className="flex justify-between border-b border-line px-5 py-2 text-sm text-soft tabular-nums" aria-hidden="true">{(wide ? [0, 7, 14, 21, 29] : [0, 6, 13]).map((i) => <span key={i}>{i === days.length - 1 ? 'Today' : day(new Date(`${days[i].date}T12:00`).getTime() / 1000, { month: 'short' })}</span>)}</div>
    <div className="flex flex-wrap items-center gap-x-6 gap-y-1 px-5 pt-3 pb-4"><p className="flex-1 basis-64"><b>{many(total, 'post', 'posts')} in {wide ? '30 days' : '14 days'}</b>{joined > 0 && `, ${many(joined, 'new member', 'new members')}`}. <span className="text-soft">{per === 1 ? 'One floor is one post.' : `One floor is ${per.toLocaleString('en')} posts.`}</span></p><button type="button" className="link py-1" aria-expanded={table} onClick={() => setTable(!table)}>{table ? 'Hide table' : 'Show table'}</button></div>
    {table && <div className="max-h-80 overflow-auto border-t border-line"><table className="w-full text-left tabular-nums"><thead className="sticky top-0 bg-paper-2"><tr><th className="px-5 py-2">Day</th><th className="px-5 py-2 text-right">Posts</th><th className="px-5 py-2 text-right">New members</th></tr></thead><tbody>{days.toReversed().map((d, i) => <tr key={d.date} className="border-t border-line"><td className="px-5 py-1.5">{label(d, days.length - 1 - i)}</td><td className="px-5 py-1.5 text-right">{d.posts.toLocaleString('en')}</td><td className="px-5 py-1.5 text-right">{d.joined}</td></tr>)}</tbody></table></div>}
  </Deck>;
}

/** What waits for somebody, as notes pinned on the mat. */
function Notes({ d }) {
  const w = d.wait, list = [
    d.closed && ['red', '#f6b7a8', 'Forum closed', '', boot.can['admin.settings'] ? 'Reopen' : '', to('settings/closed')],
    w.reports > 0 && ['red', '#f6b7a8', many(w.reports, 'open report', 'open reports'), '', 'View', link('/reports')],
    w.looks > 0 && ['sun', '#f9d978', `${w.looks.toLocaleString('en')} waiting for approval`, '', 'View', link('/reports#waits')],
    w.waiting > 0 && ['sky', '#bfe0ee', many(w.waiting, 'unconfirmed member', 'unconfirmed members'), '', 'View', to('members', { state: 'waiting' })],
    w.errors > 0 && ['red', '#f6b7a8', many(w.errors, 'server error this week', 'server errors this week'), '', 'View', to('server')],
    w.mail && ['sun', '#f9d978', 'Email not tested', '', 'Send test', to('settings/mail')],
    w.join && ['sky', '#bfe0ee', 'Check registration', d.join === 'closed' ? 'Registration is closed.' : 'Anyone can join.', 'Settings', to('settings/joining')],
  ].filter(Boolean);
  return <div className="grid content-start gap-9 pt-5 sm:max-lg:grid-cols-2 xl:gap-10">{list.length ? list.map(([pin, colour, title, text, act, href]) => <section key={title} className="note" style={{ '--note': colour, '--pin': `url(${img(`pin-${pin}`)})` }}><h2 className="text-xl">{title}</h2>{text && <p className="mt-1.5">{text}</p>}{act && <a href={href} className="mt-2 inline-block font-semibold underline underline-offset-3">{act}</a>}</section>)
    : <section className="note" style={{ '--note': '#c8e6cf', '--pin': `url(${img('pin-sun')})` }}><h2 className="text-xl">Nothing to do</h2></section>}</div>;
}

export function Overview({ setCounts }) {
  const { data: d, error, again } = useLoad('overview', { zone: new Date().getTimezoneOffset() }, { every: 60 });
  useEffect(() => { if (d) setCounts({ overview: d.wait.reports + d.wait.looks, members: d.wait.waiting, server: d.wait.errors }); }, [d]);
  if (error && !d) return <Deck><Failed error={error} again={again} /></Deck>;
  const c = d?.count;
  return <>
    <header className="text-mat-ink"><h1 className="text-4xl md:text-5xl">Overview</h1>
      <p className="mt-3 max-w-[68ch] text-lg text-mat-soft">{c ? [`${many(c.members, 'member', 'members')}${c.fresh ? ` (${c.fresh} new this week)` : ''}`, many(c.topics, 'topic', 'topics'), many(c.posts, 'post', 'posts'), c.things && many(c.things, 'resource', 'resources'), c.pictures && many(c.pictures, 'picture', 'pictures'), d.here && `${d.here} online`].filter(Boolean).join(', ') : ' '}</p></header>
    <div className="mt-6 grid grid-cols-[minmax(0,1fr)] gap-x-10 gap-y-12 xl:grid-cols-[minmax(0,1fr)_270px]">
      <div className="min-w-0">{d ? <Towers days={d.days} /> : <Deck className="mt-55"><Wait rows={2} /></Deck>}
        {d && (boot.can['admin.log'] || d.newest.length > 0) && <Deck className="mt-8" stand={<div className="pointer-events-none relative z-10 mx-6 -mb-4 flex h-28 items-end justify-end" aria-hidden="true">{d.team.map((m) => <img key={m.id} src={img(`p-${m.figure}`)} alt="" className="h-28 w-auto -mx-1" />)}</div>}>
          <div className="lg:grid lg:grid-cols-[minmax(0,1fr)_250px]">
            {boot.can['admin.log'] && <div className="min-w-0"><Head title="Staff log"><a href={to('log')} className="link">View all</a></Head><Lines list={d.log} /></div>}
            {d.newest.length > 0 && <div className="border-line max-lg:border-t lg:border-l"><Head title="New members" /><ul className="pb-3">{d.newest.map((m) => <li key={m.id}><a href={to(`members/${m.id}`)} className="flex items-center gap-3 px-5 py-2 hover:bg-paper-2 hover:no-underline"><Face m={m} size={36} /><span className="min-w-0"><b className="block truncate">{m.name}</b><span className="text-sm text-soft"><When t={m.joined} /></span></span></a></li>)}</ul></div>}
          </div>
        </Deck>}
      </div>
      {d && <Notes d={d} />}
    </div>
  </>;
}
