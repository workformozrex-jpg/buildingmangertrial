import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import api from '../api';
import { useAuth } from '../auth';
import { PaidSummary } from '../components/PaymentHistory';
import { Approval } from '../components/ExpensesPanel';
import { BillPaymentsModal, BillPayModal, paidByText } from '../components/BillPayments';
import { Badge, Card, Empty, Loading, PageHead, useLoad } from '../components/ui';
import { fmtDate, inr } from '../utils';

/** Vendor profile: details, and every bill (work done) across all buildings, with what is paid and due. */
export default function VendorDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const [building, setBuilding] = useState('');
  const [status, setStatus] = useState('');
  const [paying, setPaying] = useState(null);
  const [payments, setPayments] = useState(null);
  const { data: v, loading, error, reload } = useLoad(() => api.get(`/contacts/${id}`).then((r) => r.data), [id]);

  if (loading && !v) return <Loading />;
  if (error) return <div className="form-error">{error}</div>;
  const t = v.bill_totals || { count: 0, billed: 0, paid: 0, due: 0 };
  const bills = (v.bills || []).filter((b) => (!building || String(b.building_id) === building) && (!status || b.payment_status === status));

  return (
    <>
      <div className="crumbs"><Link to="/vendors">Vendors</Link> / {v.name}</div>
      <PageHead title={v.name} sub={[v.category, v.contact_person, v.phone, v.email].filter(Boolean).join(' · ')} />
      <div className="cards">
        <Card title="Jobs / bills" value={t.count} sub={t.last_job ? `last on ${fmtDate(t.last_job)}` : 'no work recorded yet'} />
        <Card title="Total billed" value={inr(t.billed)} sub="incl. GST" />
        <Card title="Paid" value={inr(t.paid)} />
        <Card title="Still to pay" value={inr(t.due)} tone={t.due > 0 ? 'bad' : ''} />
        {(v.gstin || v.pan) && <Card title="GSTIN" value={v.gstin || '—'} sub={v.pan ? `PAN ${v.pan}` : ''} />}
      </div>
      {(v.rate_info || v.amc_end || v.address) && (
        <p className="muted small">{[v.rate_info && `Rates: ${v.rate_info}`, v.amc_end && `AMC ${fmtDate(v.amc_start)} – ${fmtDate(v.amc_end)}${v.amc_amount ? ` · ${inr(v.amc_amount)}` : ''}`, v.address].filter(Boolean).join(' · ')}</p>
      )}

      {v.by_building?.length > 0 && (
        <section className="panel">
          <div className="panel-head"><h3>Work by building</h3></div>
          <table className="table stack">
            <thead><tr><th>Building</th><th className="num">Jobs</th><th className="num">Billed</th><th className="num">Paid</th><th className="num">Due</th></tr></thead>
            <tbody>
              {v.by_building.map((b) => (
                <tr key={b.building_id}>
                  <td><Link to={`/buildings/${b.building_id}`}><strong>{b.building}</strong></Link></td>
                  <td className="num">{b.count}</td><td className="num">{inr(b.billed)}</td><td className="num">{inr(b.paid)}</td>
                  <td className={`num ${b.due > 0 ? 'bad' : ''}`}>{inr(b.due)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      )}

      <div className="filters">
        <strong>Bills & work done</strong>
        <select value={building} onChange={(e) => setBuilding(e.target.value)} aria-label="Building">
          <option value="">All buildings</option>
          {(v.by_building || []).map((b) => <option key={b.building_id} value={b.building_id}>{b.building}</option>)}
        </select>
        <select value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Payment">
          <option value="">Paid + due</option>
          <option value="unpaid">Unpaid</option>
          <option value="partly_paid">Partly paid</option>
          <option value="paid">Paid</option>
        </select>
      </div>
      {!bills.length ? <Empty>No bills{building || status ? ' match' : ' yet. Choose this vendor when you add a maintenance expense'}.</Empty> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Date</th><th>Building</th><th>Work done</th><th>Tags</th><th className="num">Bill total</th><th className="num">Paid</th><th className="num">Due</th><th>Status</th><th>Paid by</th><th /></tr></thead>
            <tbody>
              {bills.map((b) => (
                <tr key={b.id}>
                  <td className="nowrap">{fmtDate(b.expense_date)}</td>
                  <td>{b.building?.name}{b.office && <span className="muted small"> · {b.office.unit_no}</span>}</td>
                  <td>{b.description}{b.approval_status !== 'approved' && <div className="small"><Approval e={b} /></div>}</td>
                  <td>{b.tags.map((x) => <span key={x.id} className="tag" style={{ background: x.color }}>{x.name}</span>)}</td>
                  <td className="num">{inr(b.total)}</td>
                  <td className="num">{inr(b.amount_paid)}</td>
                  <td className={`num ${Number(b.balance) > 0 ? 'bad' : ''}`}>{Number(b.balance) > 0 ? inr(b.balance) : '—'}</td>
                  <td><button className="as-link" onClick={() => setPayments(b)}><Badge status={b.payment_status} /></button><PaidSummary paid={b.amount_paid} count={(b.payments || []).length} last={(b.payments || []).map((p) => p.paid_on).sort().at(-1)} onClick={() => setPayments(b)} /></td>
                  <td className="small">{paidByText(b)}</td>
                  <td className="row-actions">{can.money && b.approval_status === 'approved' && Number(b.balance) > 0 && <button className="btn small primary" onClick={() => setPaying(b)}>{Number(b.amount_paid) > 0 ? 'Pay rest' : 'Pay'}</button>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {paying && <BillPayModal bill={paying} onClose={() => setPaying(null)} onSaved={reload} />}
      {payments && <BillPaymentsModal bill={payments} onClose={() => setPayments(null)} onChanged={reload} onPay={setPaying} />}
    </>
  );
}
