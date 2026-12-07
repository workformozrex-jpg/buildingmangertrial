import { useState } from 'react';
import api, { downloadFile, errorMessage } from '../api';
import { useAuth } from '../auth';
import { Badge, Card, Empty, Loading, Tabs, useLoad, useToast } from '../components/ui';
import { daysFromToday, fmtDate, fmtMonth, inr, label } from '../utils';
import ChangePassword from './ChangePassword';
import PoweredBy from '../components/PoweredBy';

/** Tenant portal: the tenant's own invoices, payments, electricity, deposit, documents and lease. Read-only. */
export default function Portal({ tab: startTab }) {
  const { user, logout } = useAuth();
  const toast = useToast();
  const [tab, setTab] = useState(startTab || 'invoices');
  const [idx, setIdx] = useState(0);
  const { data, loading, error } = useLoad(() => api.get('/portal').then((r) => r.data), []);
  // A company login sees every premises; a premises login sees one. Show one premises at a time.
  const premises = data?.tenants || [];
  const t = premises[Math.min(idx, Math.max(premises.length - 1, 0))];

  const pdf = (inv, open) => downloadFile(`/portal/invoices/${inv.id}/pdf`, `Invoice-${inv.invoice_no.replace(/\//g, '-')}.pdf`, open).catch((e) => toast(errorMessage(e), 'bad'));
  const doc = (d, open) => downloadFile(`/portal/documents/${d.id}/download`, d.original_name, open).catch((e) => toast(errorMessage(e), 'bad'));

  return (
    <div className="portal">
      <header className="portal-top">
        <div className="portal-brand">
          <img src="/logo.jpg" alt="" width="40" height="40" />
          <div>
            <div className="brand-dark">The Corporate Canvas</div>
            <div className="muted small">{data?.company ? `${data.company.name} · ` : t?.building?.name ? `${t.building.name} · ` : ''}Tenant portal</div>
          </div>
        </div>
        <div className="portal-me">
          <span className="small">{user.name}</span>
          <button className="btn ghost small" onClick={logout}>Log out</button>
        </div>
      </header>
      <main className="main portal-main">
        {loading && !data ? <Loading /> : error ? <div className="form-error">{error}</div> : !t ? <div className="empty">No premises linked to this login yet. Please contact the building office.</div> : (
          <>
            {premises.length > 1 && (
              <div className="premises-bar">
                <div>
                  <strong>{data.name}</strong>
                  <span className="muted small"> · {premises.length} premises · total balance to pay <b className={data.outstanding > 0 ? 'bad' : ''}>{inr(data.outstanding)}</b></span>
                </div>
                <div className="seg" role="tablist" aria-label="Premises">
                  {premises.map((p, i) => (
                    <button key={p.id} className={i === idx ? 'on' : ''} onClick={() => setIdx(i)}>
                      {p.building?.name}{p.status === 'vacated' ? ' (past)' : ''}
                    </button>
                  ))}
                </div>
              </div>
            )}
            <PortalBody t={t} tab={tab} setTab={setTab} pdf={pdf} doc={doc} />
          </>
        )}
        <PoweredBy />
      </main>
    </div>
  );
}

function PortalBody({ t, tab, setTab, pdf, doc }) {
  const lease = t.lease;
  const due = t.next_due;
  const dueIn = due ? daysFromToday(due.date) : null;
  const payments = t.invoices.flatMap((i) => i.payments.map((p) => ({ ...p, invoice_no: i.invoice_no }))).sort((a, b) => (a.paid_on < b.paid_on ? 1 : -1));
  const d = t.deposit;

  return (
    <>
      <div className="page-head">
        <div>
          <h1>{t.name}</h1>
          <p className="muted">{lease?.offices?.map((o) => `Office ${o.unit_no}`).join(', ')} · {t.building?.name}{t.building?.address ? `, ${t.building.address}` : ''}</p>
        </div>
      </div>

      <div className="cards">
        <Card title="Next rent due" value={due ? fmtDate(due.date) : '—'}
          sub={due ? `${inr(due.amount)} · ${dueIn < 0 ? `${-dueIn} days late` : dueIn === 0 ? 'due today' : `in ${dueIn} days`}` : 'No rent due'}
          tone={dueIn != null && dueIn < 0 ? 'bad' : ''} />
        <Card title="Balance to pay" value={inr(t.outstanding)} tone={t.outstanding > 0 ? 'bad' : ''} />
        <Card title="Monthly rent" value={t.current_rent != null ? inr(t.current_rent) : '—'} sub={lease ? `+ CAM ${inr(lease.cam_charge)} + GST ${Number(lease.gst_rate)}%` : ''} />
        <Card title="Security deposit" value={d ? inr(d.amount) : '—'} sub={d ? label(d.status) : ''} />
        <Card title="Lease ends" value={lease ? fmtDate(lease.end_date) : '—'} />
      </div>

      {t.outstanding > 0 && t.building?.bank_details && (
        <div className="panel pay-box">
          <h2>How to pay</h2>
          <p className="pre">{t.building.bank_details}</p>
          <p className="muted small">Please share the payment reference (UTR / cheque no.) with the building office.</p>
        </div>
      )}

      <Tabs value={tab} onChange={setTab} tabs={[
        { value: 'invoices', label: 'Invoices', count: t.invoices.length },
        { value: 'payments', label: 'Payments', count: payments.length },
        { value: 'electricity', label: 'Electricity', count: t.electricity_bills.length },
        { value: 'deposit', label: 'Deposit' },
        { value: 'documents', label: 'Documents', count: t.documents.length },
        { value: 'lease', label: 'Lease' },
        { value: 'password', label: 'Password' },
      ]} />

      <div className="tab-body">
        {tab === 'invoices' && (t.invoices.length === 0 ? <Empty>No invoices yet.</Empty> : (
          <div className="scroll">
            <table className="table stack">
              <thead><tr><th>Invoice no.</th><th>Period</th><th className="num">Amount</th><th>Due</th><th className="num">Balance</th><th>Status</th><th /></tr></thead>
              <tbody>
                {t.invoices.map((i) => (
                  <tr key={i.id} className={i.status === 'overdue' ? 'row-bad' : ''}>
                    <td><strong>{i.invoice_no}</strong></td>
                    <td>{i.period_start ? fmtMonth(i.period_start) : 'One-off'}</td>
                    <td className="num">{inr(i.total)}</td>
                    <td className="nowrap">{fmtDate(i.due_date)}</td>
                    <td className="num">{inr(i.balance)}</td>
                    <td><Badge status={i.status} /></td>
                    <td className="row-actions">
                      <button className="btn small ghost" onClick={() => pdf(i, true)}>View</button>
                      <button className="btn small ghost" onClick={() => pdf(i, false)}>Download PDF</button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ))}

        {tab === 'payments' && (payments.length === 0 ? <Empty>No payments recorded yet.</Empty> : (
          <table className="table stack">
            <thead><tr><th>Date</th><th>Invoice</th><th>Mode</th><th>Reference</th><th className="num">Amount</th><th className="num">TDS</th></tr></thead>
            <tbody>
              {payments.map((p) => (
                <tr key={p.id}><td>{fmtDate(p.paid_on)}</td><td>{p.invoice_no}</td><td>{p.mode}</td><td>{p.reference || '—'}</td><td className="num">{inr(p.amount)}</td><td className="num">{inr(p.tds_amount)}</td></tr>
              ))}
            </tbody>
          </table>
        ))}

        {tab === 'electricity' && (t.electricity_bills.length === 0 ? <Empty>No electricity bills.</Empty> : (
          <table className="table stack">
            <thead><tr><th>Month</th><th>Office</th><th className="num">Readings</th><th className="num">Units</th><th className="num">Amount</th><th>Status</th></tr></thead>
            <tbody>
              {t.electricity_bills.map((b) => (
                <tr key={b.id}><td>{fmtMonth(b.billing_month)}</td><td>{b.office?.unit_no || '—'}</td><td className="num">{Number(b.prev_reading)} → {Number(b.curr_reading)}</td><td className="num">{Number(b.units)}</td><td className="num">{inr(b.amount, 2)}</td><td><Badge status={b.status} /></td></tr>
              ))}
            </tbody>
          </table>
        ))}

        {tab === 'deposit' && (!d ? <Empty>No security deposit recorded.</Empty> : (
          <table className="table kv">
            <tbody>
              <tr><th>Amount</th><td>{inr(d.amount)}</td></tr>
              <tr><th>Received on</th><td>{fmtDate(d.received_on)}</td></tr>
              <tr><th>Status</th><td><Badge status={d.status} /></td></tr>
              {(d.deductions || []).map((x, i) => <tr key={i}><th>Deduction: {x.reason}</th><td>{inr(x.amount)}</td></tr>)}
              <tr><th>Refunded</th><td>{inr(d.refund_amount)} {d.refunded_on ? `on ${fmtDate(d.refunded_on)}` : ''}</td></tr>
            </tbody>
          </table>
        ))}

        {tab === 'documents' && (t.documents.length === 0 ? <Empty>No documents shared yet.</Empty> : (
          <ul className="doc-list">
            {t.documents.map((x) => (
              <li key={x.id}>
                <div><strong>{x.doc_type.replace(/_/g, ' ')}</strong><span className="muted small"> · {x.original_name} · {fmtDate(x.created_at)}</span></div>
                <div className="row-actions">
                  <button className="btn small ghost" onClick={() => doc(x, true)}>View</button>
                  <button className="btn small ghost" onClick={() => doc(x, false)}>Download</button>
                </div>
              </li>
            ))}
          </ul>
        ))}

        {tab === 'lease' && (!lease ? <Empty>No active lease.</Empty> : (
          <table className="table kv">
            <tbody>
              <tr><th>Offices</th><td>{lease.offices.map((o) => `${o.unit_no} (floor ${o.floor}, ${Number(o.carpet_area)} sq ft)`).join(', ')}</td></tr>
              <tr><th>Lease period</th><td>{fmtDate(lease.start_date)} to {fmtDate(lease.end_date)}</td></tr>
              <tr><th>Rent this month</th><td>{inr(t.current_rent)}</td></tr>
              <tr><th>CAM charge</th><td>{inr(lease.cam_charge)}</td></tr>
              <tr><th>GST</th><td>{Number(lease.gst_rate)}%</td></tr>
              <tr><th>Rent due</th><td>{lease.rent_due_day} of every month ({lease.grace_days} days' grace)</td></tr>
              <tr><th>Escalation</th><td>{Number(lease.escalation_pct) ? `${Number(lease.escalation_pct)}% every ${lease.escalation_every_months} months` : 'None'}</td></tr>
              <tr><th>Lock-in</th><td>{lease.lock_in_months} months</td></tr>
              <tr><th>Notice period</th><td>{lease.notice_months} months</td></tr>
            </tbody>
          </table>
        ))}

        {tab === 'password' && <ChangePassword />}
      </div>
    </>
  );
}
