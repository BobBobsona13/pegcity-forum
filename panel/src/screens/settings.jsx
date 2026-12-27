import { useEffect, useState } from 'react';
import { Area, Btn, Deck, Failed, Field, Head, Icon, Pick, Text, Wait, to, useDo, useLoad, useUnsaved } from '../ui.jsx';

const parts = [['', 'General'], ['joining', 'Registration'], ['mail', 'Email'], ['texts', 'Rules and privacy'], ['closed', 'Maintenance'], ['proxies', 'Proxies']];
const where = { name: '', headline: '', join: 'joining', check_first: 'joining', rules: 'texts', privacy: 'texts', closed: 'closed', proxies: 'proxies' };

export function Settings({ route }) {
  const { data: d, error, again, set: load } = useLoad('settings'), [v, set] = useState({}), act = useDo(), tab = parts.find((p) => p[0] === (route.rest[0] ?? '')) ?? parts[0], n = Object.keys(v).length;
  useUnsaved(n > 0, 'settings');
  if (error && !d) return <Deck><Failed error={error} again={again} /></Deck>;
  const get = (k) => v[k] ?? d?.values[k] ?? '', put = (k, x) => { const c = { ...v }; if (x === (d.values[k] ?? '')) delete c[k]; else c[k] = x; set(c); };
  const f = (k) => ({ value: get(k), set: (x) => put(k, x), bad: act.bad[k] });
  const save = async (more = {}) => { const r = await act.run('settings', { ...v, ...more, ...(v.join !== undefined && { setup: true }) }, { name: 'save' }); if (r) { set({}); load(r); } };
  const dirty = (p) => Object.keys(v).some((k) => (where[k] ?? 'mail') === p), badAt = (p) => Object.keys(act.bad).some((k) => k !== 'form' && k !== 'code' && act.bad[k] && (where[k] ?? 'mail') === p);
  return <><h1 className="text-4xl text-mat-ink md:text-5xl">Settings</h1>
    <div className="mt-6 grid items-start grid-cols-[minmax(0,1fr)] gap-x-8 gap-y-8 lg:grid-cols-[216px_minmax(0,1fr)] lg:gap-x-6 xl:grid-cols-[290px_minmax(0,1fr)] xl:gap-x-8">
      <Deck className="min-w-0"><nav aria-label="Settings" className="py-2 max-lg:flex max-lg:flex-wrap max-lg:px-2">{parts.map(([p, name]) => <a key={p} href={to(`settings${p && `/${p}`}`)} aria-current={p === tab[0] ? 'page' : undefined} className="flex items-center gap-3 px-5 py-2.5 whitespace-nowrap hover:bg-paper-2 hover:no-underline aria-[current]:bg-paper-2 aria-[current]:shadow-[inset_4px_0_0_var(--sun)] max-lg:rounded-md max-lg:px-3 max-lg:aria-[current]:shadow-none"><b className="flex-1 font-semibold">{name}</b>{badAt(p) ? <Icon n="warn" className="size-5 text-red" /> : dirty(p) && <span className="size-2.5 rounded-full bg-sun" title="Not saved" />}</a>)}</nav></Deck>
      <form onSubmit={(e) => { e.preventDefault(); if (n) save(); }} className="min-w-0"><Deck>{!d ? <Wait /> : <><Head title={tab[1]} /><div className="@container border-t border-line p-5 md:p-7"><div className="grid gap-6">
        {tab[0] === '' && <><Text label="Forum name" {...f('name')} maxLength={40} required /><Text label="Headline" {...f('headline')} maxLength={90} /></>}
        {tab[0] === 'joining' && <><Joining d={d} f={f('join')} keep={() => save({ setup: true })} busy={act.busy} /><Text label="Posts that need approval for new members" type="number" min="0" max="100" inputMode="numeric" className="max-w-sm" hint="0 is off." {...f('check_first')} /></>}
        {tab[0] === 'mail' && <Mail d={d} f={f} get={get} act={act} dirty={dirty('mail')} again={again} v={v} put={(x) => set({ ...v, smtp_password: x })} />}
        {tab[0] === 'texts' && <><Area label="Rules" rows={12} {...f('rules')} /><Area label="Privacy" rows={12} {...f('privacy')} /></>}
        {tab[0] === 'closed' && <Closing f={f('closed')} />}
        {tab[0] === 'proxies' && <Proxies d={d} f={f('proxies')} get={get} put={put} />}
      </div></div></>}</Deck>
        {n > 0 && <div className="sticky bottom-0 z-10 mt-8 flex flex-wrap items-center gap-3 bg-[#0e393a] px-5 py-3 text-white shadow-2xl ring-1 ring-white/25"><b className="flex-1 font-semibold">{n === 1 ? '1 unsaved change' : `${n} unsaved changes`}</b><Btn kind="plain" onClick={() => { set({}); act.setBad({}); }}>Discard</Btn><Btn type="submit" busy={act.busy === 'save'}>Save</Btn></div>}</form>
    </div></>;
}

const Choice = ({ name, value, set, options, disabled }) => <div className="grid gap-2">{options.map(([v, title, text, no]) => <label key={v} className={`flex items-start gap-3 rounded-md px-4 py-3 ring-1 ring-line has-checked:bg-paper-2 has-checked:ring-2 has-checked:ring-teal ${disabled || no ? 'opacity-60' : 'cursor-pointer'}`}><input type="radio" name={name} checked={value === v} disabled={disabled || !!no} onChange={() => set(v)} className="mt-0.5" /><span><b className="block font-semibold">{title}</b>{(no || text) && <span className="text-[15px] text-soft">{no || text}</span>}</span></label>)}</div>;

function Joining({ d, f, keep, busy }) {
  return <fieldset><legend className="mb-3 font-semibold">Registration</legend><Choice name="join" value={f.value} set={f.set} options={[
    ['open', 'Open'], ['mail', 'Email confirmation required', '', d.mail_works || f.value === 'mail' ? '' : 'Test email first.'], ['closed', 'Closed']]} />
    {f.bad && <p className="mt-3 font-semibold text-red">{f.bad}</p>}{!d.setup && f.value === d.values.join && <Btn className="mt-5" busy={busy === 'save'} onClick={keep}>Keep this setting</Btn>}</fieldset>;
}

function Closing({ f }) {
  return <><fieldset><legend className="mb-3 font-semibold">Forum status</legend><Choice name="closed" value={f.value === '' ? 'open' : 'closed'} set={(x) => f.set(x === 'open' ? '' : 'Down for maintenance. Back soon.')} options={[
    ['open', 'Open'], ['closed', 'Closed', 'Only admins can enter.']]} /></fieldset>
    {f.value !== '' && <Area label="Message" rows={4} maxLength={400} {...f} />}</>;
}

function Mail({ d, f, get, act, dirty, v, put, again }) {
  const off = !d.founder, smtp = get('mail_how') === 'smtp';
  useEffect(() => { if (d.mail_works) return undefined; const look = () => { if (!document.hidden) again(); }; document.addEventListener('visibilitychange', look); return () => document.removeEventListener('visibilitychange', look); }, [d.mail_works]);   // after opening the link in the mail
  const test = async () => { await act.run('settings/mail', {}, { name: 'mail' }); };
  return <><div className={`flex flex-wrap items-center gap-x-5 gap-y-3 p-4 ${d.mail_works ? 'bg-paper-2' : 'bg-[#f9d978] text-dark'}`}><Icon n={d.mail_works ? 'check' : 'warn'} className="size-6" /><p className="flex-1 basis-60">{d.mail_works ? <b>Email works.</b> : <><b>Email not tested.</b> Send a test and open the link in it.</>}{d.file && <span className="block">Emails are written to a file, not sent (config.php).</span>}</p><Btn icon="mail" kind={d.mail_works ? 'plain' : 'plain'} busy={act.busy === 'mail'} disabled={dirty} onClick={test}>Send test</Btn></div>
    {dirty && <p className="-mt-3 text-[15px] text-soft">Save first.</p>}{act.bad.mail && <p className="-mt-3 font-semibold text-red [overflow-wrap:anywhere]">{act.bad.mail}</p>}
    {off && <p className="flex items-center gap-3 text-soft"><Icon n="lock" />Only the founder can change this.</p>}
    <Text label="Sender address" type="email" hint="Use an address on your own domain." {...f('mail_from')} disabled={off} />
    <fieldset disabled={off}><legend className="mb-3 font-semibold">Send with</legend><Choice name="how" value={get('mail_how') || 'mail'} set={f('mail_how').set} disabled={off} options={[['mail', 'PHP mail'], ['smtp', 'SMTP', '', d.safe ? '' : 'openssl is missing on this server.']]} />{act.bad.mail_how && <p className="mt-2 font-semibold text-red">{act.bad.mail_how}</p>}</fieldset>
    {smtp && <><div className="grid gap-5 @xl:grid-cols-[minmax(0,1fr)_90px_190px]"><Text label="SMTP server" placeholder="smtp.example.com" {...f('smtp_host')} disabled={off} /><Text label="Port" inputMode="numeric" {...f('smtp_port')} disabled={off} /><Pick label="Encryption" {...f('smtp_secure')} disabled={off}><option value="tls">TLS, port 465</option><option value="starttls">STARTTLS, port 587</option><option value="none">None</option></Pick></div>
      <div className="grid gap-5 @md:grid-cols-2"><Text label="Username" {...f('smtp_user')} disabled={off} /><Text label="Password" type="password" autoComplete="new-password" value={v.smtp_password ?? ''} set={put} bad={act.bad.smtp_password} disabled={off} placeholder={d.smtp_password ? 'Saved' : ''} /></div></>}
    <fieldset className="border-t border-line pt-6"><legend className="float-left mb-3 w-full font-semibold">Email alerts</legend><div className="clear-both"><Choice name="alerts" value={get('alert_mails')} set={f('alert_mails').set} options={[['1', 'On', 'Members turn them on in their account.'], ['0', 'Off']]} />{act.bad.alert_mails && <p className="mt-2 font-semibold text-red">{act.bad.alert_mails}</p>}</div></fieldset>
    {get('alert_mails') === '1' && <><div className="max-w-xs"><Text label="Maximum per hour" inputMode="numeric" {...f('alert_mails_hour')} /></div>{d.mails_why && <p className="flex gap-3 bg-[#f9d978] p-4 text-dark [overflow-wrap:anywhere]"><Icon n="warn" className="size-6 shrink-0" /><span><b>Email alerts failed.</b> {d.mails_why}</span></p>}</>}</>;
}

function Proxies({ d, f, get, put }) {
  const off = !d.founder, list = get('proxies').split(/\s+/).filter(Boolean);
  return <><p className="text-soft">Only needed behind a CDN or reverse proxy. Only add addresses you trust.</p>
    <dl className="grid gap-1"><div className="flex gap-3"><dt className="text-soft">Your IP address</dt><dd className="font-semibold">{d.you}</dd></div></dl>
    {d.forwarded && !list.includes(d.forwarded) && <div className="flex flex-wrap items-center gap-4 bg-paper-2 p-4"><p className="flex-1 basis-60">You are connected through <b>{d.forwarded}</b>.</p>{!off && <Btn kind="plain" icon="plus" onClick={() => put('proxies', [...list, d.forwarded].join('\n'))}>Add</Btn>}</div>}
    <Area label="Trusted proxies" rows={6} hint={off ? 'Only the founder can change this.' : 'One per line, such as 10.0.0.5 or 10.0.0.0/24.'} {...f} disabled={off} /></>;
}
