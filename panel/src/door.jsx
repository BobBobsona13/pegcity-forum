import { useEffect, useRef, useState } from 'react';
import { boot, link, unlock } from './api.js';
import { Clock } from './clock.jsx';
import { Field, Icon } from './ui.jsx';

/** Lies over everything while the hall is locked. What was typed underneath stays. */
export function Door({ out, first }) {
  const at = useRef(null), [password, set] = useState(''), [bad, setBad] = useState(''), [busy, setBusy] = useState(false), [see, setSee] = useState(false);
  useEffect(() => { const d = at.current; d.showModal(); return () => d.close(); }, []);
  const open = async (e) => {
    e.preventDefault(); setBusy(true); setBad('');
    try { await unlock(password); } catch (x) { setBad(x.message); setBusy(false); at.current?.querySelector('input')?.select(); }
  };
  return <dialog ref={at} onCancel={(e) => e.preventDefault()} aria-labelledby="door" className="fixed inset-0 m-0 h-dvh max-h-none w-screen max-w-none mat overflow-auto text-mat-ink backdrop:bg-mat">
    <div className="mx-auto grid min-h-full max-w-5xl content-center items-center gap-x-10 gap-y-2 px-6 py-8 md:grid-cols-[minmax(0,480px)_minmax(0,1fr)]">
      <Clock className="mx-auto w-44 md:w-full" />
      <div className="min-w-0">
        <h1 id="door" className="text-4xl md:text-6xl">{out ? 'You are signed out' : first ? 'Admin panel' : 'Locked'}</h1>
        {out ? <><p className="mt-4 mb-6 text-lg text-mat-soft">Unsaved changes will be lost.</p><a className="btn" href={link('/signin', { to: '/hall' })}>Sign in</a></>
          : <form onSubmit={open} className="mt-4 max-w-sm">
            <p className="mb-6 text-lg text-mat-soft">Enter your password to continue.</p>
            <input type="text" name="username" autoComplete="username" value={boot.me.name} readOnly hidden />
            <Field label="Password" bad={bad && <span className="text-[#ffb3a0]">{bad}</span>}>{(x) => <span className="relative block"><input {...x} type={see ? 'text' : 'password'} name="password" autoComplete="current-password" required autoFocus value={password} onChange={(e) => set(e.target.value)} className="in pr-12!" /><button type="button" onClick={() => setSee(!see)} aria-pressed={see} aria-label="Show password" className="absolute inset-y-1 right-1 grid w-10 place-items-center rounded text-soft aria-pressed:text-ink"><Icon n="eye" /></button></span>}</Field>
            <div className="mt-6 flex flex-wrap items-center gap-x-6 gap-y-4"><button className={`btn ${busy ? 'busy' : ''}`} disabled={busy}><Icon n="key" className="size-[18px]" />Continue</button><a className="py-2 font-semibold" href={link('/')}>Back to forum</a></div>
          </form>}
      </div>
    </div>
  </dialog>;
}
