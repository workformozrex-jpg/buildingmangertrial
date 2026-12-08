import { useState } from 'react';
import api, { errorMessage } from '../api';
import { Loading, useLoad, useToast } from './ui';

/** Settings → Emails → Mail server: the mailbox every email is sent from (admin). */
export default function MailServer() {
  const toast = useToast();
  const { data, setData } = useLoad(() => api.get('/settings/mail-server').then((r) => r.data), []);
  const [v, setV] = useState(null);
  const [busy, setBusy] = useState('');
  const [result, setResult] = useState(null);
  const [testTo, setTestTo] = useState('');
  const [showPw, setShowPw] = useState(false);

  if (!data) return <Loading />;
  const s = data.server;
  const f = v || { ...s, password: '' };
  const set = (k) => (e) => { setResult(null); setV({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value }); };
  const pickPreset = (e) => { const p = data.presets[e.target.value]; setV({ ...f, preset: e.target.value, ...(e.target.value === 'custom' ? {} : { host: p.host, port: p.port, encryption: p.encryption }) }); };
  const body = () => ({ ...f, port: Number(f.port), password: f.password || null });

  async function save() {
    setBusy('save'); setResult(null);
    try { const { data: d } = await api.put('/settings/mail-server', body()); setData(d); setV(null); toast(d.message); } catch (e) { setResult({ ok: false, text: errorMessage(e) }); } finally { setBusy(''); }
  }
  async function test() {
    const to = testTo || f.username;
    if (!to) { setResult({ ok: false, text: 'Enter the email address first.' }); return; }
    setBusy('test'); setResult(null);
    try { const { data: d } = await api.post('/settings/mail-server/test', { ...body(), to }); setResult({ ok: true, text: d.message }); } catch (e) { setResult({ ok: false, text: errorMessage(e) }); } finally { setBusy(''); }
  }

  return (
    <section className="panel">
      <div className="panel-head">
        <h3>Mail server</h3>
        <span className={`badge ${s.enabled ? 'b-paid' : 'b-draft'}`}>{s.enabled ? `Sending from ${s.from_address || s.username}` : 'Not set up'}</span>
      </div>
      <p className="muted small">The mailbox every invoice, reminder and notice is sent from. For an address you open at <strong>secureserver.titan.email</strong> or <strong>app.titan.email</strong>, choose <strong>Titan / GoDaddy Professional Email</strong> and enter the same email address and password you use to sign in to webmail.</p>
      <div className="form">
        <div className="field half"><label htmlFor="ms-preset">Email provider</label>
          <select id="ms-preset" value={f.preset} onChange={pickPreset}>{Object.entries(data.presets).map(([k, p]) => <option key={k} value={k}>{p.label}</option>)}</select>
        </div>
        <div className="field half"><label htmlFor="ms-user">Email address (sign-in)</label><input id="ms-user" type="email" autoComplete="off" value={f.username} onChange={set('username')} placeholder="accounts@yourcompany.com" /></div>
        <div className="field half"><label htmlFor="ms-pw">Password</label>
          <div className="pw-row"><input id="ms-pw" type={showPw ? 'text' : 'password'} autoComplete="new-password" value={f.password} onChange={set('password')} placeholder={s.has_password ? 'Saved — leave empty to keep it' : 'Webmail password'} /><button type="button" className="btn small ghost" onClick={() => setShowPw(!showPw)}>{showPw ? 'Hide' : 'Show'}</button></div>
          <span className="help">Stored encrypted on your server; never shown again.</span>
        </div>
        <div className="field half"><label htmlFor="ms-name">Sender name</label><input id="ms-name" value={f.from_name} onChange={set('from_name')} placeholder="Corporate Canvas Accounts" /></div>
        <div className="field third"><label htmlFor="ms-host">SMTP server</label><input id="ms-host" value={f.host} onChange={set('host')} readOnly={f.preset !== 'custom'} /></div>
        <div className="field third"><label htmlFor="ms-port">Port</label>
          <select id="ms-port" value={f.port} onChange={(e) => setV({ ...f, port: Number(e.target.value), encryption: e.target.value === '465' ? 'ssl' : 'tls' })}>{[465, 587, 2525, 25].map((p) => <option key={p} value={p}>{p}</option>)}</select>
        </div>
        <div className="field third"><label htmlFor="ms-enc">Security</label>
          <select id="ms-enc" value={f.encryption} onChange={set('encryption')}><option value="ssl">SSL</option><option value="tls">STARTTLS</option></select>
        </div>
        <div className="field half"><label htmlFor="ms-from">Send as (optional)</label><input id="ms-from" type="email" value={f.from_address} onChange={set('from_address')} placeholder="Same as the email address" /><span className="help">Only another address if it is an alias of this mailbox.</span></div>
        <div className="field half"><label htmlFor="ms-reply">Replies go to (optional)</label><input id="ms-reply" type="email" value={f.reply_to} onChange={set('reply_to')} placeholder="Same as the email address" /></div>
        <div className="field"><label className="check"><input type="checkbox" checked={!!f.bcc_self} onChange={set('bcc_self')} /> Send me a copy of every email (emails sent by the app do not appear in webmail's Sent folder)</label></div>
        <div className="field"><label className="check"><input type="checkbox" checked={!!f.enabled} onChange={set('enabled')} /> Send the app's emails through this mailbox</label></div>
      </div>
      <div className="ms-test">
        <input type="email" aria-label="Send test email to" value={testTo} onChange={(e) => setTestTo(e.target.value)} placeholder={`Test email to ${f.username || 'your address'}`} />
        <button className="btn" disabled={!!busy} onClick={test}>{busy === 'test' ? 'Sending…' : 'Send test email'}</button>
        <button className="btn primary" disabled={!!busy} onClick={save}>{busy === 'save' ? 'Saving…' : 'Save'}</button>
      </div>
      {result && <div className={result.ok ? 'notice ok' : 'form-error'} role="status">{result.text}</div>}
      {!s.enabled && data.env.host && <p className="small muted">Until this is turned on, emails use the server in the <code>.env</code> file ({data.env.host}{data.env.host === 'mailpit' ? ' — test inbox at http://localhost:8025, nothing is delivered' : ''}).</p>}
    </section>
  );
}
