import { useEffect, useRef, useState } from 'react';
import { ask } from '../api.js';
import { Btn, Deck, Failed, Head, Icon, Wait, When, confirm2, many, say, size, useDo, useLoad } from '../ui.jsx';

export function Server({ setCounts }) {
  const { data: d, error, again } = useLoad('server'), { busy, run } = useDo(), [open, setOpen] = useState('');
  useEffect(() => { if (d) setCounts((c) => ({ ...c, server: d.errors.filter((e) => e.at > Date.now() / 1000 - 604800).length })); }, [d]);
  if (error && !d) return <Deck><Failed error={error} again={again} /></Deck>;
  const off = d?.parts.filter((p) => !p.on) ?? [], drift = d ? Math.abs(Date.now() / 1000 - d.time) : 0;
  const clear = async () => { if (await confirm2({ title: 'Clear the error log?', yes: 'Clear' }) && await run('server/errors')) again(); };
  const copy = async (e) => { try { await navigator.clipboard.writeText(`${e.id} ${new Date(e.at * 1000).toISOString()} ${e.where}\n${e.what}\n${e.trace}`); say('Copied.'); } catch { say('Copying failed.', true); } };
  const facts = d && [['Engine', d.version], ...(d.updated ? [['Last update', <When key="t" t={d.updated} />]] : []), ['PHP', d.php], ['Database', d.database], ['Database size', size(d.size)], ['Free space', d.free === null ? 'Unknown' : size(d.free)], ['Maximum upload', size(d.upload)], ['Memory limit', d.memory > 0 ? size(d.memory) : 'No limit'], ['Address', d.address]];
  const worries = d && [!d.https && ['No HTTPS', 'Passwords are sent unencrypted. Install a certificate.'], d.inside && ['The data folder is public', 'Move it outside the web root and update config.php.'], d.free !== null && d.free < 2 ** 28 && ['The disk is almost full', ''], drift > 120 && ['Wrong server time', `Off by ${many(Math.round(drift / 60), 'minute', 'minutes')}.`], ...off.map((p) => [`PHP extension ${p.name} is missing`, `Needed for: ${p.for.toLowerCase()}.`])].filter(Boolean);
  return <><h1 className="text-4xl text-mat-ink md:text-5xl">Server</h1>
    <div className="mt-6 grid grid-cols-[minmax(0,1fr)] items-start gap-x-8 gap-y-10 xl:grid-cols-[minmax(0,1fr)_380px]">
      <Deck className="min-w-0"><Head title="Error log">{d?.errors.length > 0 && <Btn kind="plain" icon="bin" busy={!!busy} onClick={clear}>Clear log</Btn>}</Head>{!d ? <Wait /> : !d.errors.length ? <p className="flex items-center gap-3 border-t border-line px-5 py-6"><Icon n="check" className="size-6 text-good" />No errors.</p>
        : <ul className="border-t border-line">{d.errors.map((e, i) => { const k = `${e.id}${i}`; return <li key={k} className="row"><button type="button" aria-expanded={open === k} onClick={() => setOpen(open === k ? '' : k)} className="flex w-full items-start gap-3 px-5 py-3 text-left hover:bg-paper-2"><Icon n="down" className={`mt-0.5 size-5 text-soft ${open === k ? '' : '-rotate-90'}`} /><span className="min-w-0 flex-1"><b className="block font-semibold [overflow-wrap:anywhere]">{e.what}</b><span className="text-sm text-soft">Number {e.id}, {e.where || 'background task'}</span></span><span className="shrink-0 text-sm text-soft"><When t={e.at} /></span></button>
          {open === k && <div className="px-5 pb-4 sm:pl-13"><pre className="max-h-80 overflow-auto bg-paper-2 p-4 text-[13px] leading-relaxed" tabIndex={0}>{e.trace || 'No details.'}</pre><Btn kind="plain" icon="copy" className="mt-3" onClick={() => copy(e)}>Copy</Btn></div>}</li>; })}</ul>}</Deck>
      <div className="grid gap-10"><Deck><Head title="Server info" />{!d ? <Wait /> : <>{worries.map(([t, x]) => <div key={t} className="flex gap-3 border-t border-line bg-[#f9d978] px-5 py-3 text-dark"><Icon n="warn" className="mt-0.5 size-5" /><p><b className="block font-semibold">{t}</b>{x}</p></div>)}<dl className="border-t border-line py-2">{facts.map(([k, v]) => <div key={k} className="flex justify-between gap-5 px-5 py-1.5"><dt className="text-soft">{k}</dt><dd className="min-w-0 text-right font-semibold [overflow-wrap:anywhere]">{v}</dd></div>)}</dl></>}</Deck>{d && <Count />}{d?.files && <Files d={d} />}</div>
    </div></>;
}

/** Counts everything anew, step by step, so nobody in the town has to wait for it. */
function Count() {
  const [work, setWork] = useState(null), [found, setFound] = useState(null), live = useRef(true); useEffect(() => { live.current = true; return () => { live.current = false; }; }, []);
  const start = async () => {
    let at = { part: '', after: 0 }, seen = 0, wrong = 0, all = 0; setFound(null); setWork({ seen, all });
    do {
      try { at = await ask('POST', 'server/count', { part: at.part, after: at.after }); } catch (e) { if (live.current) { say(e.message, true); setWork(null); } return; }
      all = at.all ?? all; seen += at.seen; wrong += at.wrong; if (!live.current) return; setWork({ seen, all: Math.max(all, seen) });
    } while (at.part);
    setWork(null); setFound(wrong);
  };
  return <Deck><Head title="Recount" /><div className="border-t border-line px-5 py-4">{work ? <div role="status"><p className="mb-2 font-semibold">Counting. Leaving this page stops it.</p><div className="h-3 overflow-hidden rounded bg-paper-2"><div className="h-full bg-teal transition-[width]" style={{ width: `${work.all ? (work.seen / work.all) * 100 : 3}%` }} /></div></div>
    : <><p className="text-soft">Rebuilds post, like and rating counts and the search index.</p>{found !== null && <p role="status" className="mt-3 flex items-center gap-3 font-semibold"><Icon n="check" className="size-5 text-good" />{found ? `${many(found, 'count', 'counts')} corrected.` : 'All counts are correct.'}</p>}<Btn kind="plain" icon="list" className="mt-4" onClick={start}>Recount</Btn></>}</div></Deck>;
}

const kinds = { missing: ['Missing', 'Upload them again.'], changed: ['Modified', 'If you did not change these, upload them again and change your passwords.'], strange: ['Unknown', 'Not part of PegCity. Delete them if you did not add them.'] };
/** Are the files of the engine what they were? */
function Files({ d }) {
  const { all, list } = d.files, n = (k) => list.filter((x) => x[0] === k);
  return <Deck><Head title="PegCity files" />{!list.length ? <p className="flex items-start gap-3 border-t border-line px-5 py-5"><Icon n="check" className="mt-0.5 size-5 text-good" />All {all} files are unmodified.</p>
    : Object.entries(kinds).filter(([k]) => n(k).length).map(([k, [title, text]]) => <section key={k} className="border-t border-line px-5 py-4"><h3 className="font-semibold">{title}</h3><p className="text-[15px] text-soft">{text}</p><ul className="mt-2 max-h-60 overflow-auto text-[15px]">{n(k).map(([, f]) => <li key={f} className="[overflow-wrap:anywhere]">{f}</li>)}</ul></section>)}</Deck>;
}
