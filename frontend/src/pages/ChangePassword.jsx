import { useState } from 'react';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import PoweredBy from '../components/PoweredBy';

/** Password change. `forced` = first sign-in with a temporary password (full-screen, no way around it). */
export default function ChangePassword({ forced, onDone }) {
  const { setUser, logout } = useAuth();
  const [v, setV] = useState({ current_password: '', password: '', password_confirmation: '' });
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const [done, setDone] = useState(false);
  const set = (k) => (e) => setV((x) => ({ ...x, [k]: e.target.value }));

  async function submit(e) {
    e.preventDefault();
    if (v.password !== v.password_confirmation) { setErr('The two new passwords do not match.'); return; }
    setBusy(true);
    setErr('');
    try {
      const { data } = await api.post('/me/password', v);
      setUser(data.user);
      setDone(true);
      setV({ current_password: '', password: '', password_confirmation: '' });
      onDone?.();
    } catch (e2) {
      setErr(errorMessage(e2));
    } finally {
      setBusy(false);
    }
  }

  const form = (
    <form className={forced ? 'login' : 'pw-form'} onSubmit={submit}>
      {forced ? (
        <>
          <h1>Choose your password</h1>
          <p className="muted">You signed in with a temporary password. Set your own to continue.</p>
        </>
      ) : <h2>Change password</h2>}
      <div className="field">
        <label htmlFor="pw-cur">{forced ? 'Temporary password' : 'Current password'}</label>
        <input id="pw-cur" type="password" autoComplete="current-password" value={v.current_password} onChange={set('current_password')} required />
      </div>
      <div className="field">
        <label htmlFor="pw-new">New password (at least 8 characters)</label>
        <input id="pw-new" type="password" autoComplete="new-password" minLength={8} value={v.password} onChange={set('password')} required />
      </div>
      <div className="field">
        <label htmlFor="pw-rep">Repeat new password</label>
        <input id="pw-rep" type="password" autoComplete="new-password" minLength={8} value={v.password_confirmation} onChange={set('password_confirmation')} required />
      </div>
      {err && <div className="form-error">{err}</div>}
      {done && !forced && <div className="form-ok">Password changed.</div>}
      <button className="btn primary block" disabled={busy}>{busy ? 'Saving…' : 'Save new password'}</button>
      {forced && <button type="button" className="btn ghost block" onClick={logout}>Log out</button>}
    </form>
  );

  return forced ? <div className="login-wrap">{form}<PoweredBy className="on-dark" /></div> : form;
}
