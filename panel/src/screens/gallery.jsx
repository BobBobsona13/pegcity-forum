import { useEffect, useRef, useState } from 'react';
import { boot, link } from '../api.js';
import { Btn, Deck, Failed, Head, Icon, Pager, Seg, Sheet, Square, Tag, Text, Tick, Wait, When, confirm2, go, img, many, size, to, useDo, useLoad, useUnsaved } from '../ui.jsx';

const night = () => (document.documentElement.dataset.theme === 'night' ? '-night' : '');

export function Gallery({ route }) {
  const q = route.query, { data: d, error, loading, again } = useLoad('gallery', { find: q.find, state: q.state, sort: q.sort, page: q.page });
  if (error && !d) return <Deck><Failed error={error} again={again} /></Deck>;
  const s = d?.store;
  return <>
    <h1 className="text-4xl text-mat-ink md:text-5xl">Gallery</h1>
    <p className="mt-3 max-w-[66ch] text-lg text-mat-soft">{s ? [`${many(s.pictures, 'picture', 'pictures')}, ${size(s.size)}`, s.links && many(s.links, 'linked picture', 'linked pictures'), s.clips && `${size(s.clips_size)} in post attachments`, s.free !== null && `${size(s.free)} free on the server`].filter(Boolean).join(', ') : ' '}</p>
    <div className="grid grid-cols-[minmax(0,1fr)] gap-y-12">
      <List d={d} q={q} error={error} loading={loading} again={again} />
      {d && <Limits d={d} again={again} />}
    </div>
  </>;
}

/** A picture that may be gone: links lead to other sites, and those change. */
function Shot({ src, far, lost = null, ...p }) {
  const [gone, setGone] = useState('');
  return src && gone !== src ? <img src={src} alt="" referrerPolicy={far ? 'no-referrer' : undefined} onError={() => setGone(src)} {...p} /> : lost;
}
const Blank = ({ gone, shut }) => <span title={gone ? 'The linked picture is gone' : shut ? 'Private' : undefined} className="grid h-16 w-22 shrink-0 place-items-center rounded bg-paper-2 text-soft"><Icon n={gone ? 'warn' : shut ? 'lock' : 'image'} /></span>;

/** The newest pictures stand on the deck, next to the camera. The list has them too, so keys and readers go there. */
function Newest({ list }) {
  return <div className="pointer-events-none relative z-10 mx-4 -mb-5 flex h-32 flex-wrap items-end gap-x-3 overflow-hidden pb-1 sm:h-40 sm:gap-x-4" aria-hidden="true">
    <img src={img(`b-camera${night()}`)} alt="" className="pointer-events-none h-28 w-auto sm:h-36" />
    {list.map((p) => { const r = p.w && p.h ? Math.min(1.9, Math.max(.6, p.w / p.h)) : 1.3; return <a key={p.id} href={link(`/picture/${p.id}`)} tabIndex={-1} title={p.title} className="pointer-events-auto flex h-32 items-end sm:h-40"><Shot src={p.src} far={p.far} className="h-20 border-[5px] border-white bg-white object-cover shadow-[0_3px_0_rgb(60_40_20/.35)] transition-transform hover:-translate-y-1 sm:h-24" style={{ aspectRatio: r }} /></a>; })}
  </div>;
}

/* ---------- albums and pictures ---------- */
const empty = { '': 'No albums yet', pictures: 'No pictures yet', removed: 'No removed albums', taken: 'No removed pictures' };
function List({ d, q, error, loading, again }) {
  const [find, setFind] = useState(q.find ?? ''), sent = useRef(q.find ?? ''), act = useDo(), [hide, setHide] = useState(null), move = (x) => go('gallery', { ...q, page: '', ...x }, true);
  useEffect(() => { if ((q.find ?? '') !== sent.current) { sent.current = q.find ?? ''; setFind(sent.current); } }, [q.find]);
  useEffect(() => { if (find === sent.current) return undefined; const t = setTimeout(() => { sent.current = find; move({ find }); }, 250); return () => clearTimeout(t); }, [find]);
  const one = d?.state === 'pictures' || d?.state === 'taken', kind = one ? 'picture' : 'album', what = (x) => (one ? (x.named ? x.title : `a picture in ${x.album}`) : x.title), run = async (x, how, data) => { if (await act.run(`${kind}/${x.id}/${how}`, data)) again(); };
  const burn = async (x) => { if (await confirm2({ title: `Delete ${what(x)}?`, text: `${one || x.n + x.away === 1 ? 'The picture' : `All ${x.n + x.away} pictures`} and the comments will be deleted permanently.`, yes: 'Delete', kind: 'red' })) run(x, 'burn'); };
  const none = empty[q.state ?? ''] ?? empty[''];
  return <section className="mt-6 min-w-0" aria-label="Albums and pictures">
    <div className="mb-3 grid gap-3 text-ink sm:grid-cols-[minmax(0,1fr)_200px]">
      <label className="relative block"><span className="sr-only">Search by title or owner</span><Icon n="find" className="absolute top-1/2 left-3 size-5 -translate-y-1/2 text-soft" /><input type="search" value={find} onChange={(e) => setFind(e.target.value)} placeholder="Title or owner" autoComplete="off" className="in pl-10!" /></label>
      <label><span className="sr-only">Order</span><select value={q.sort ?? 'new'} onChange={(e) => move({ sort: e.target.value === 'new' ? '' : e.target.value })} className="in"><option value="new">Newest</option><option value="liked">Most liked</option><option value="big">Largest</option><option value="name">Name</option></select></label>
    </div>
    <Seg label="Show" value={q.state ?? ''} set={(state) => move({ state })} className="mb-3 text-mat-ink" options={[['', 'Albums', d?.counts.albums], ['pictures', 'Pictures', d?.counts.pictures], ['removed', 'Removed albums', d?.counts.removed], ['taken', 'Removed pictures', d?.counts.taken]]} />
    <Deck className={d?.stand.length ? '-mt-2 sm:-mt-6' : ''} stand={d?.stand.length > 0 && <Newest list={d.stand} />}>{error ? <Failed error={error} again={again} /> : !d ? <Wait rows={8} /> : <div className={loading ? 'opacity-60 transition-opacity delay-200' : ''}>
      <ul>{d.list.map((x) => <li key={x.id} className="row flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
        <Shot src={x.pic} far={x.far} loading="lazy" className="h-16 w-22 shrink-0 rounded bg-paper-2 object-cover" lost={<Blank gone={!!x.pic} shut={x.who !== 'all'} />} />
        <div className="min-w-0 flex-1 basis-48 [overflow-wrap:anywhere]"><p className="flex flex-wrap items-center gap-x-2 leading-snug"><a href={link(x.path)} className={x.named ? 'font-bold' : 'text-soft'}>{x.title}</a>{x.link && <Tag>Link</Tag>}{x.who !== 'all' && <Tag>{x.who === 'me' ? 'Private' : 'Chosen members'}</Tag>}</p>
          <p className="text-[15px] text-soft">{x.member && boot.can['admin.members'] ? <a href={to(`members/${x.member}`)}>{x.by}</a> : x.by}{one && <>, in <a href={link(`/album/${x.album_id}`)}>{x.album}</a></>}</p>
          {x.hidden && <p className="text-[15px]">Removed by {x.own ? 'the owner' : x.hidden_by} <When t={x.hidden_at} />{x.hidden_why && `: ${x.hidden_why}`}</p>}</div>
        <p className="w-32 text-[15px] text-soft tabular-nums max-md:hidden">{one ? (x.link ? 'Link' : size(x.size)) : <>{many(x.n, 'picture', 'pictures')}{x.away > 0 && <span className="block">{x.away} removed</span>}</>}</p>
        <p className="w-28 text-[15px] text-soft tabular-nums max-md:hidden">{!one && x.size > 0 && <span className="block">{size(x.size)}</span>}{many(x.likes, 'like', 'likes')}</p>
        <p className="flex-1 text-[15px] text-soft md:hidden">{one ? (x.link ? 'Link' : size(x.size)) : many(x.n, 'picture', 'pictures')}, {many(x.likes, 'like', 'likes')}</p>
        {d.tools && <div className="flex gap-1 max-md:-mr-2">{x.hidden ? <><Square icon="back" label={`Restore ${what(x)}`} disabled={!!act.busy} onClick={() => run(x, 'restore')} /><Square icon="bin" label={`Delete ${what(x)}`} disabled={!!act.busy} onClick={() => burn(x)} className="text-red" /></>
          : <Square icon="bin" label={`Remove ${what(x)}`} disabled={!!act.busy} onClick={() => setHide(x)} />}</div>}
      </li>)}</ul>
      {!d.list.length && <div className="p-6"><h2 className="text-xl">{q.find ? 'Nothing found' : none}</h2>{(q.find || q.state) && <Btn kind="plain" className="mt-5" onClick={() => { sent.current = ''; setFind(''); go('gallery', {}, true); }}>Show all albums</Btn>}</div>}
      <Pager page={d.page} pages={d.pages} href={(page) => to('gallery', { ...q, page: page > 1 ? page : '' })} /></div>}</Deck>
    {hide && <Hide x={hide} one={one} name={what(hide)} onClose={() => setHide(null)} again={again} />}
  </section>;
}

function Hide({ x, one, name, onClose, again }) {
  const [why, setWhy] = useState(''), { busy, bad, run } = useDo(), save = async (e) => { e.preventDefault(); if (await run(`${one ? 'picture' : 'album'}/${x.id}/remove`, { why })) { again(); onClose(); } };
  return <Sheet title={`Remove ${name}`} onClose={onClose}><form onSubmit={save} className="grid gap-5">
    <div className="flex items-center gap-4"><Shot src={x.pic} far={x.far} className="max-h-28 max-w-40 rounded" />{one && x.last && <p className="text-soft">This is the last picture. The album will be hidden too.</p>}</div>
    <Text label="Reason (staff only)" value={why} set={setWhy} bad={bad.why} maxLength={200} autoFocus /><div className="flex flex-wrap gap-3"><Btn type="submit" kind="red" busy={!!busy}>Remove</Btn><Btn kind="plain" onClick={onClose}>Cancel</Btn></div></form></Sheet>;
}

/* ---------- how much ---------- */
function Limits({ d, again }) {
  const l = d.limits, [v, set] = useState({}), { busy, bad, run, setBad } = useDo(), get = (k) => v[k] ?? l[k], n = Object.keys(v).length;
  useUnsaved(n > 0, 'gallery');
  const put = (k) => (x) => { const c = { ...v }; if (String(x) === String(l[k])) delete c[k]; else c[k] = x; set(c); }, f = (k) => ({ value: String(get(k)), set: put(k), bad: bad[k] });
  const save = async (e) => { e.preventDefault(); if (await run('gallery/limits', { gallery_each: get('gallery_each'), gallery_most: get('gallery_most'), gallery_links: get('gallery_links') })) { set({}); again(); } };
  return <Deck className="min-w-0"><form onSubmit={save}><Head title="Limits" /><div className="grid gap-5 border-t border-line p-5 sm:grid-cols-2">
    <Text label="Pictures per album" inputMode="numeric" {...f('gallery_each')} hint="300 at most." required maxLength={3} />
    <Text label="Maximum picture size, MB" inputMode="numeric" {...f('gallery_most')} required maxLength={3} />
    <Tick label="Allow linked pictures from other sites" on={!!get('gallery_links')} set={put('gallery_links')} className="sm:col-span-2" />
    <p className="text-[15px] text-soft sm:col-span-2">Storage per member: {l.room ? size(l.room * 2 ** 20) : 'no limit'}.{d.shelves && <> <a className="link" href={to('things')}>Change</a></>}</p>
    {bad.form && <p className="font-semibold text-red">{bad.form}</p>}
    <div className="flex flex-wrap items-center gap-3 sm:col-span-2"><Btn type="submit" busy={!!busy} disabled={!n}>Save</Btn>{n > 0 && <Btn kind="plain" onClick={() => { set({}); setBad({}); }}>Discard</Btn>}{d.rights && <a className="link py-1" href={to('groups')}>Permissions</a>}</div>
  </div></form></Deck>;
}
