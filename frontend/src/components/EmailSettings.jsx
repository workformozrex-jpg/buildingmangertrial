import { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import { FormatEditor, renderTemplate } from './Formats';
import MailServer from './MailServer';
import { Badge, Confirm, Empty, Loading, Modal, useLoad, useToast } from './ui';
import { fmtDate } from '../utils';

const KIND = { rent_increase: 'Rent increase intimation', lease_expiry: 'Lease ending — renewal notice' };
const days = (list) => (list.length ? list.join(', ') : '—');
const plural = (n, w) => `${n} ${w}${Number(n) === 1 ? '' : 's'}`;

/** When each email goes out, in words (from the schedule). */
export function whenText(key, s) {
  if (!s) return '';
  switch (key) {
    case 'email_invoice': return s.invoice_auto_email ? `Automatically at ${s.invoice_run_time} on each lease's invoice day, with the new invoices attached.` : 'Not sent automatically — use Send / Email again on the invoice.';
    case 'email_reminder_upcoming': return s.reminders_on && s.reminder_before_days.length ? `${days(s.reminder_before_days)} days before the due date, at ${s.reminder_run_time}.` : 'Off.';
    case 'email_reminder_due_today': return s.reminders_on && s.reminder_due_today ? `On the due date, at ${s.reminder_run_time}.` : 'Off.';
    case 'email_reminder_overdue': return s.reminders_on && s.reminder_after_days.length ? `${days(s.reminder_after_days)} days after the grace period, at ${s.reminder_run_time}${s.copy_managers_after > 0 ? `; managers copied from day ${s.copy_managers_after}` : ''}.` : 'Off.';
    case 'email_rent_increase': return s.increase_on ? `${plural(s.increase_days_before, 'day')} before each rent escalation date, at ${s.notice_run_time}.` : 'Off — send it by hand from the tenant page.';
    case 'email_lease_expiry': return s.expiry_on ? `${plural(s.expiry_days_before, 'day')} before the lease ends, at ${s.notice_run_time}.` : 'Off — send it by hand from the tenant page.';
    case 'email_login': return 'When a login is created or a password is reset (if “email the details” is ticked).';
    default: return '';
  }
}

/** Settings → Emails: every email format with its timing, the schedule, notices coming up, and the email log. */
export default function EmailSettings() {
  const { can } = useAuth();
  const toast = useToast();
  const tpl = useLoad(() => api.get('/settings/templates').then((r) => r.data), []);
  const sch = useLoad(() => api.get('/settings/email-schedule').then((r) => r.data), []);
  const [open, setOpen] = useState(null);
  const [resetting, setResetting] = useState(null);
  const [editingSchedule, setEditingSchedule] = useState(false);
  const [notice, setNotice] = useState(null);

  if (!tpl.data || !sch.data) return <Loading />;
  const s = sch.data.schedule;
  const emails = tpl.data.templates.filter((t) => t.key.startsWith('email_'));

  return (
    <>
      {can.admin && <MailServer />}
      <section className="panel">
        <div className="panel-head">
          <h3>Schedule</h3>
          {can.admin && <button className="btn small" onClick={() => setEditingSchedule(true)}>Change timings</button>}
        </div>
        <table className="kv">
          <tbody>
            <tr><th>Invoices</th><td>Created at <strong>{s.invoice_run_time}</strong> on each lease's invoice day · {s.invoice_auto_email ? 'emailed straight away' : 'not emailed automatically'}</td></tr>
            <tr><th>Rent reminders</th><td>{s.reminders_on ? <>At <strong>{s.reminder_run_time}</strong>: {days(s.reminder_before_days)} days before due{s.reminder_due_today ? ', on the due date' : ''}, and {days(s.reminder_after_days)} days after the grace period{s.copy_managers_after > 0 ? ` (managers copied from day ${s.copy_managers_after})` : ''}</> : 'Off'}</td></tr>
            <tr><th>Rent increase intimation</th><td>{s.increase_on ? <><strong>{plural(s.increase_days_before, 'day')}</strong> before each escalation date, at {s.notice_run_time}</> : 'Off'}</td></tr>
            <tr><th>Lease ending / renewal</th><td>{s.expiry_on ? <><strong>{plural(s.expiry_days_before, 'day')}</strong> before the lease ends, at {s.notice_run_time} · renewal increase {s.renewal_increase_pct}% when the lease has no escalation %</> : 'Off'}</td></tr>
          </tbody>
        </table>
      </section>

      <section className="panel formats">
        <div className="panel-head"><h3>Email formats</h3></div>
        <p className="muted small">The wording of every email. Click <strong>View / edit</strong> to change it; the preview fills in sample details.</p>
        <div className="fmt-list">
          {emails.map((t) => (
            <div key={t.key} className="fmt-item">
              <div>
                <strong>{t.label}</strong> {t.customised && <span className="badge small">Edited</span>}
                <div className="small fmt-when">⏱ {whenText(t.key, s)}</div>
                <div className="small fmt-subject">Subject: {renderTemplate(t.values.subject, tpl.data.sample)}</div>
              </div>
              <button className="btn small" onClick={() => setOpen(t)}>{can.admin ? 'View / edit' : 'View'}</button>
            </div>
          ))}
        </div>
      </section>

      <section className="panel">
        <div className="panel-head"><h3>Rent increase and renewal notices coming up</h3></div>
        {sch.data.upcoming.length === 0 ? <Empty>No rent escalation or lease end in the next 6 months.</Empty> : (
          <div className="scroll">
            <table className="table stack">
              <thead><tr><th>Tenant</th><th>Notice</th><th>Date</th><th className="num">Rent now → new</th><th>Email</th><th /></tr></thead>
              <tbody>
                {sch.data.upcoming.map((u) => (
                  <tr key={u.kind + u.tenant_id}>
                    <td><Link to={`/tenants/${u.tenant_id}`}>{u.tenant}</Link><div className="small muted">{u.building}</div></td>
                    <td>{KIND[u.kind]}</td>
                    <td className="nowrap">{u.kind === 'rent_increase' ? 'From ' : 'Ends '}{fmtDate(u.date)}</td>
                    <td className="num nowrap">₹{u.current} → ₹{u.new}<div className="small muted">+{u.pct}%</div></td>
                    <td>{u.sent_at ? <Badge status="paid">Sent {fmtDate(u.sent_at)}</Badge> : u.send_on ? <span className="small">Goes on {fmtDate(u.send_on)}</span> : <span className="small muted">Automatic sending off</span>}</td>
                    <td className="row-actions">{can.money && <button className="btn small" onClick={() => setNotice({ tenantId: u.tenant_id, kind: u.kind, name: u.tenant })}>{u.sent_at ? 'Send again' : 'Preview & send now'}</button>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </section>

      <EmailLog />

      {open && <FormatEditor t={open} sample={tpl.data.sample} canEdit={can.admin} onClose={() => setOpen(null)}
        onSaved={(d) => { tpl.setData(d); setOpen(null); }} onReset={() => { setResetting(open.key); setOpen(null); }} />}
      {resetting && (
        <Confirm text="Go back to the original wording for this email?" yes="Use original" onClose={() => setResetting(null)}
          onYes={async () => { const { data } = await api.delete(`/settings/templates/${resetting}`); tpl.setData(data); toast('Original wording restored.'); }} />
      )}
      {editingSchedule && <ScheduleForm schedule={s} defaults={sch.data.defaults} onClose={() => setEditingSchedule(false)} onSaved={(d) => { sch.setData(d); setEditingSchedule(false); }} />}
      {notice && <NoticeModal {...notice} onClose={() => setNotice(null)} onSent={() => sch.reload()} />}
    </>
  );
}

const toList = (txt) => [...new Set(String(txt).split(/[\s,]+/).filter(Boolean).map(Number))];

function ScheduleForm({ schedule, defaults, onClose, onSaved }) {
  const toast = useToast();
  const [v, setV] = useState({ ...schedule, reminder_before_days: schedule.reminder_before_days.join(', '), reminder_after_days: schedule.reminder_after_days.join(', ') });
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const set = (k) => (e) => setV({ ...v, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value });
  const num = (k, max, label) => (
    <div className="field third"><label htmlFor={`s-${k}`}>{label}</label><input id={`s-${k}`} type="number" inputMode="numeric" min="0" max={max} step="1" value={v[k]} onChange={set(k)} /></div>
  );
  const time = (k, label) => (<div className="field third"><label htmlFor={`s-${k}`}>{label}</label><input id={`s-${k}`} type="time" value={v[k]} onChange={set(k)} /></div>);
  const check = (k, label) => (<div className="field"><label className="check"><input type="checkbox" checked={!!v[k]} onChange={set(k)} /> {label}</label></div>);

  async function save(e) {
    e.preventDefault();
    const before = toList(v.reminder_before_days), after = toList(v.reminder_after_days);
    if ([...before, ...after].some((n) => !Number.isInteger(n) || n < 1)) { setErr('Reminder days must be whole numbers like 5, 1.'); return; }
    for (const k of ['increase_days_before', 'expiry_days_before', 'copy_managers_after', 'renewal_increase_pct']) {
      if (!/^\d+$/.test(String(v[k]))) { setErr('Day counts and % must be whole numbers.'); return; }
    }
    if (Number(v.increase_days_before) < 1 || Number(v.expiry_days_before) < 1) { setErr('Notices must go at least 1 day before.'); return; }
    setBusy(true); setErr('');
    try {
      const body = { ...v, reminder_before_days: before, reminder_after_days: after };
      for (const k of ['increase_days_before', 'expiry_days_before', 'copy_managers_after', 'renewal_increase_pct']) body[k] = Number(v[k]);
      const { data } = await api.put('/settings/email-schedule', body);
      toast('Schedule saved.');
      onSaved(data);
    } catch (e2) { setErr(errorMessage(e2)); } finally { setBusy(false); }
  }

  return (
    <Modal title="Email schedule" onClose={onClose} wide>
      <form className="form" onSubmit={save}>
        <h3 className="form-section">Invoices</h3>
        {time('invoice_run_time', 'Create invoices at')}
        {check('invoice_auto_email', 'Email new invoices to the tenant straight away (a building can still turn this off for itself)')}
        <h3 className="form-section">Rent reminders</h3>
        {check('reminders_on', 'Send rent reminders automatically')}
        {time('reminder_run_time', 'Send reminders at')}
        <div className="field third"><label htmlFor="s-before">Days before the due date</label><input id="s-before" value={v.reminder_before_days} onChange={set('reminder_before_days')} placeholder="5, 1" /></div>
        <div className="field third"><label htmlFor="s-after">Days after the grace period</label><input id="s-after" value={v.reminder_after_days} onChange={set('reminder_after_days')} placeholder="1, 7, 15" /></div>
        {check('reminder_due_today', 'Also remind on the due date')}
        {num('copy_managers_after', 180, 'Copy building managers from day (0 = never)')}
        <h3 className="form-section">Rent increase and lease renewal</h3>
        {time('notice_run_time', 'Send notices at')}
        {check('increase_on', 'Send the rent increase intimation automatically')}
        {num('increase_days_before', 180, 'Days before the escalation date')}
        {check('expiry_on', 'Send the lease ending / renewal notice automatically')}
        {num('expiry_days_before', 180, 'Days before the lease ends')}
        {num('renewal_increase_pct', 100, 'Renewal increase % (leases without escalation %)')}
        <p className="small muted field">Default: invoices {defaults.invoice_run_time}; reminders {defaults.reminder_before_days.join(', ')} days before and {defaults.reminder_after_days.join(', ')} days after; notices {defaults.increase_days_before} days (2 months) before.</p>
        {err && <div className="form-error field">{err}</div>}
        <div className="form-actions field">
          <button type="button" className="btn ghost" onClick={onClose}>Cancel</button>
          <button className="btn primary" disabled={busy}>{busy ? 'Saving…' : 'Save schedule'}</button>
        </div>
      </form>
    </Modal>
  );
}

/** Preview a rent increase / renewal notice for one tenant, then email it now. */
export function NoticeModal({ tenantId, kind, name, onClose, onSent }) {
  const toast = useToast();
  const { data, error } = useLoad(() => api.get(`/tenants/${tenantId}/notices/${kind}`).then((r) => r.data), [tenantId, kind]);
  const [busy, setBusy] = useState(false);
  async function send() {
    setBusy(true);
    try { const { data: r } = await api.post(`/tenants/${tenantId}/notices/${kind}`); toast(r.message, r.sent ? 'ok' : 'bad'); onSent?.(); onClose(); } catch (e) { toast(errorMessage(e), 'bad'); } finally { setBusy(false); }
  }
  return (
    <Modal title={`${KIND[kind]}${name ? ` — ${name}` : ''}`} onClose={onClose} wide>
      {error ? <div className="form-error">{error}</div> : !data ? <Loading /> : (
        <>
          <p className="small muted">To {data.to}{data.cc?.length ? `, copy to ${data.cc.join(', ')}` : ''}. {data.last_sent ? `Last sent ${fmtDate(data.last_sent)}.` : data.send_on ? `Goes automatically on ${fmtDate(data.send_on)}.` : ''}</p>
          <div className="fmt-mail">
            <div className="fmt-mail-sub"><strong>{data.subject}</strong></div>
            <div className="fmt-mail-body">{data.body}</div>
          </div>
          <div className="form-actions">
            <button className="btn ghost" onClick={onClose}>Close</button>
            <button className="btn primary" disabled={busy} onClick={send}>{busy ? 'Sending…' : 'Send email now'}</button>
          </div>
        </>
      )}
    </Modal>
  );
}

/** Every email sent, with "Send again". tenantId limits it to one tenant. */
export function EmailLog({ tenantId, title = 'Emails sent' }) {
  const { can } = useAuth();
  const toast = useToast();
  const [type, setType] = useState('');
  const { data, reload } = useLoad(() => api.get('/emails', { params: tenantId ? { tenant_id: tenantId } : {} }).then((r) => r.data), [tenantId]);
  const [busy, setBusy] = useState(null);
  const groups = { invoice: 'Invoices', reminder: 'Reminders', rent_increase: 'Rent increase', lease_expiry: 'Renewal notices' };
  const groupOf = (t) => (t === 'invoice' ? 'invoice' : t === 'rent_increase' || t === 'lease_expiry' ? t : 'reminder');
  const rows = (data || []).filter((l) => !type || groupOf(l.type) === type);

  async function resend(l) {
    setBusy(l.id);
    try { const { data: r } = await api.post(`/emails/${l.id}/resend`); toast(r.message, r.sent ? 'ok' : 'bad'); reload(); } catch (e) { toast(errorMessage(e), 'bad'); } finally { setBusy(null); }
  }

  return (
    <section className="panel">
      <div className="panel-head">
        <h3>{title}</h3>
        <select aria-label="Show" value={type} onChange={(e) => setType(e.target.value)}>
          <option value="">All emails</option>
          {Object.entries(groups).map(([k, l]) => <option key={k} value={k}>{l}</option>)}
        </select>
      </div>
      {!data ? <Loading /> : rows.length === 0 ? <Empty>No emails yet.</Empty> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Sent</th>{!tenantId && <th>Tenant</th>}<th>Email</th><th>To</th><th>By</th><th>Status</th><th /></tr></thead>
            <tbody>
              {rows.map((l) => (
                <tr key={l.id}>
                  <td className="nowrap">{fmtDate(l.at)}<div className="small muted">{String(l.at || '').slice(11, 16)}</div></td>
                  {!tenantId && <td><Link to={`/tenants/${l.tenant_id}`}>{l.tenant}</Link><div className="small muted">{l.building}</div></td>}
                  <td>{l.label}{l.invoice_no && <span className="muted"> · {l.invoice_no}</span>}{l.subject && <div className="small muted">{l.subject}</div>}</td>
                  <td className="small">{l.sent_to}</td>
                  <td className="small">{l.sent_by}</td>
                  <td>{l.status === 'sent' ? <Badge status="paid">Sent</Badge> : <Badge status="overdue">Failed</Badge>}</td>
                  <td className="row-actions">{can.money && l.resend && <button className="btn small" disabled={busy === l.id} onClick={() => resend(l)}>{busy === l.id ? 'Sending…' : 'Send again'}</button>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
}
