import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import api, { downloadFile, errorMessage } from '../api';
import { useAuth } from '../auth';
import DocumentsPanel, { LEASE_DOC_TYPES } from '../components/DocumentsPanel';
import { InvoiceTable, NewInvoiceModal } from '../components/invoices';
import TenantForm from '../components/TenantForm';
import LoginForm from '../components/LoginForm';
import MoveTenant from '../components/MoveTenant';
import { PartPayModal, PaymentsList } from '../components/PartPay';
import { viaText } from '../components/money';
import PaymentHistory, { PaidSummary } from '../components/PaymentHistory';
import { EmailLog, NoticeModal } from '../components/EmailSettings';
import HandoverInventory from '../components/HandoverInventory';
import { Badge, Card, Confirm, Empty, FormModal, Loading, PageHead, Tabs, useLoad, useToast } from '../components/ui';
import { daysFromToday, fmtDate, fmtMonth, inr, label, opts, PAYMENT_MODES } from '../utils';

export default function TenantDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const toast = useToast();
  const [tab, setTab] = useState('rent');
  const [editing, setEditing] = useState(false);
  const [invoicing, setInvoicing] = useState(false);
  const [moving, setMoving] = useState(false);
  const { data: t, loading, error, reload } = useLoad(() => api.get(`/tenants/${id}`).then((r) => r.data), [id]);

  if (loading && !t) return <Loading />;
  if (error) return <div className="form-error">{error}</div>;

  const lease = t.lease;
  const due = t.next_due;
  const dueIn = due ? daysFromToday(due.date) : null;

  async function getAgreement() {
    try { await downloadFile(`/tenants/${t.id}/agreement`, `Rent Agreement - ${t.name.replace(/[^A-Za-z0-9 ._-]/g, '')}.docx`); } catch (e) { toast(errorMessage(e), 'bad'); }
  }

  async function remind() {
    try {
      const { data } = await api.post(`/invoices/${due.invoice_id}/remind`);
      toast(data.message, data.sent ? 'ok' : 'bad');
    } catch (e) {
      toast(errorMessage(e), 'bad');
    }
  }

  return (
    <>
      <div className="crumbs"><Link to="/buildings">Buildings</Link> / <Link to={`/buildings/${t.building_id}`}>{t.building?.name}</Link> / {t.name}</div>
      <PageHead title={t.name} sub={`${t.contact_person} · ${t.phone} · ${t.email}`}>
        <Badge status={t.status} />
        {can.money && <button className="btn" onClick={() => setInvoicing(true)}>+ One-off invoice</button>}
        {lease && <button className="btn" onClick={getAgreement}>Rent agreement (Word)</button>}
        {can.property && <button className="btn" onClick={() => setEditing(true)}>Edit tenant & lease</button>}
        {can.property && t.status !== 'vacated' && <button className="btn" onClick={() => setMoving(true)}>Move to another building</button>}
      </PageHead>
      {t.contacts?.length > 0 && (
        <div className="link-strip">
          <span>Other contacts:</span>
          {t.contacts.map((c, i) => (
            <span key={i}><strong>{c.name}</strong>{c.designation && ` (${c.designation})`}{c.phone && ` · ${c.phone}`}{c.email && ` · ${c.email}`}{c.cc_invoices && <span className="muted small"> · gets invoice copies</span>}</span>
          ))}
        </div>
      )}
      {(t.company || t.moved_from || t.moved_to) && (
        <div className="link-strip">
          {t.company && <span>Company: <Link to={`/companies/${t.company.id}`}>{t.company.name}</Link></span>}
          {t.moved_from && <span>Moved here from <Link to={`/tenants/${t.moved_from.id}`}>{t.moved_from.building?.name}</Link></span>}
          {t.moved_to && <span>Moved to <Link to={`/tenants/${t.moved_to.id}`}>{t.moved_to.building?.name}</Link></span>}
        </div>
      )}

      <div className="cards">
        <Card title="Next rent due" value={due ? fmtDate(due.date) : '—'}
          sub={due ? `${inr(due.amount)} · ${dueIn < 0 ? `${-dueIn} days late` : dueIn === 0 ? 'due today' : `in ${dueIn} days`}` : 'No active lease'}
          tone={dueIn != null && dueIn < 0 ? 'bad' : dueIn != null && dueIn <= 5 ? 'warn' : ''} />
        <Card title="Outstanding" value={inr(t.outstanding)} tone={t.outstanding > 0 ? 'bad' : ''} />
        <Card title="Current rent" value={t.current_rent != null ? inr(t.current_rent) : '—'} sub={lease ? `+ CAM ${inr(lease.cam_charge)} + GST ${Number(lease.gst_rate)}%` : ''} />
        <Card title="Security deposit" value={t.deposit ? inr(t.deposit.amount) : '—'} sub={t.deposit ? (Number(t.deposit.balance_due) > 0 ? `${inr(t.deposit.balance_due)} still to receive` : label(t.deposit.status)) : 'Not recorded'} tone={t.deposit && Number(t.deposit.balance_due) > 0 ? 'warn' : ''} />
        <Card title="Lease" value={lease ? `${fmtDate(lease.start_date)} → ${fmtDate(lease.end_date)}` : '—'} sub={lease?.offices?.map((o) => `Office ${o.unit_no}`).join(', ')} />
      </div>
      {t.status !== 'vacated' && !t.agreement_uploaded && (
        <div className="notice warn">
          <strong>Rent agreement not uploaded yet.</strong> Download it filled with this tenant's details, get it signed and notarised, then upload the scanned copy as <em>Signed / notarised rent agreement</em>.
          <button className="btn small" onClick={getAgreement}>Download agreement</button>
          <button className="btn small" onClick={() => setTab('documents')}>Upload signed copy</button>
        </div>
      )}
      {due?.invoice_id && can.money && dueIn <= 5 && (
        <div className="notice">
          Rent of {inr(due.amount)} is {dueIn < 0 ? `${-dueIn} days overdue` : dueIn === 0 ? 'due today' : `due in ${dueIn} days`}.
          <button className="btn small" onClick={remind}>Send reminder email</button>
        </div>
      )}

      <Tabs value={tab} onChange={setTab} tabs={[
        { value: 'rent', label: 'Rent records', count: t.invoices.length },
        { value: 'electricity', label: 'Electricity bills', count: t.electricity_bills.length },
        { value: 'deposit', label: 'Security deposit' },
        { value: 'documents', label: t.agreement_uploaded ? 'Lease documents' : 'Lease documents ⚠', count: t.documents.length },
        { value: 'lease', label: 'Lease terms' },
        { value: 'access', label: 'Portal login', count: (t.logins || []).length },
        { value: 'handover', label: 'Handover inventory', count: (t.handover_items || []).length },
        ...(can.money ? [{ value: 'emails', label: 'Emails' }] : []),
      ]} />

      <div className="tab-body">
        {tab === 'rent' && <RentLedger tenant={t} reload={reload} />}
        {tab === 'electricity' && <Electricity tenant={t} reload={reload} />}
        {tab === 'deposit' && <Deposit tenant={t} reload={reload} />}
        {tab === 'documents' && <DocumentsPanel ownerType="tenant" ownerId={t.id} documents={t.documents} docTypes={LEASE_DOC_TYPES} onChanged={reload} />}
        {tab === 'lease' && <LeaseTerms tenant={t} />}
        {tab === 'access' && <PortalAccess tenant={t} reload={reload} />}
        {tab === 'emails' && <TenantEmails tenant={t} reload={reload} />}
        {tab === 'handover' && <HandoverInventory key={t.id} tenant={t} canEdit={can.property || can.admin} reload={reload} />}
      </div>

      {editing && <TenantForm buildingId={t.building_id} tenant={t} onClose={() => setEditing(false)} onSaved={reload} />}
      {moving && <MoveTenant tenant={t} onClose={() => setMoving(false)} />}
      {invoicing && <NewInvoiceModal tenants={[t]} tenantId={t.id} onClose={() => setInvoicing(false)} onSaved={reload} />}
    </>
  );
}

function RentLedger({ tenant, reload }) {
  const payments = tenant.invoices.flatMap((i) => [...i.payments].sort((a, b) => (a.paid_on < b.paid_on ? -1 : a.paid_on > b.paid_on ? 1 : a.id - b.id)).map((p, k) => ({ ...p, invoice_no: i.invoice_no, part: k + 1, parts: i.payments.length })));
  const invoiced = tenant.invoices.filter((i) => i.status !== 'cancelled').reduce((s, i) => s + Number(i.total), 0);
  return (
    <>
      <div className="ledger-sum">
        <span>Invoiced <strong>{inr(invoiced)}</strong></span>
        <span>Received incl. TDS <strong>{inr(tenant.total_paid)}</strong></span>
        <span className={tenant.outstanding > 0 ? 'bad' : ''}>Outstanding <strong>{inr(tenant.outstanding)}</strong></span>
      </div>
      <InvoiceTable rows={tenant.invoices.map((i) => ({ ...i, lease: tenant.lease }))} onChanged={reload} showBuilding={false} showTenant={false} />
      <h3>Payments received</h3>
      {payments.length === 0 ? <Empty>No payments yet.</Empty> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Paid on</th><th>Invoice</th><th className="num">Amount</th><th className="num">TDS</th><th>How</th><th>Received into</th><th>Entered by</th></tr></thead>
            <tbody>
              {payments.sort((a, b) => (a.paid_on < b.paid_on ? 1 : -1)).map((p) => (
                <tr key={p.id}><td className="nowrap">{fmtDate(p.paid_on)}</td><td>{p.invoice_no}{p.parts > 1 && <div className="small muted">part {p.part} of {p.parts}</div>}</td>
                  <td className="num"><strong>{inr(p.amount)}</strong></td><td className="num">{Number(p.tds_amount) ? inr(p.tds_amount) : '—'}</td>
                  <td>{p.mode || '—'}{p.reference && <div className="small muted">Ref: {p.reference}</div>}</td><td>{viaText(p)}</td>
                  <td className="small">{p.recorder?.name || '—'}{p.created_at && <div className="muted">{fmtDate(p.created_at)}</div>}</td></tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  );
}

function Electricity({ tenant, reload }) {
  const { can } = useAuth();
  const toast = useToast();
  const [editing, setEditing] = useState(null);
  const [deleting, setDeleting] = useState(null);
  const [paying, setPaying] = useState(null);
  const [listing, setListing] = useState(null);
  const offices = tenant.lease?.offices || [];
  const last = tenant.electricity_bills[0];
  async function invoiceNow() {
    try {
      const { data } = await api.post(`/tenants/${tenant.id}/electricity-invoice`, {});
      toast(`Electricity invoice ${data.invoice.invoice_no} created as draft (with GST). Send it from the Rent records tab.`);
      reload();
    } catch (e) { toast(errorMessage(e), 'bad'); }
  }
  const rate = Number(tenant.building?.electricity_rate || 0);

  const fields = (v) => {
    const units = Math.max(Number(v.curr_reading || 0) - Number(v.prev_reading || 0), 0);
    const calc = units * Number(v.rate || 0) + Number(v.fixed_charges || 0);
    return [
      { name: 'billing_month', label: 'Billing month', type: 'month', required: true, half: true },
      { name: 'office_id', label: 'Office / meter', type: 'select', half: true, options: offices.map((o) => ({ value: o.id, label: `${o.unit_no}${o.meter_no ? ` · ${o.meter_no}` : ''}` })) },
      { name: 'prev_reading', label: 'Previous reading', type: 'number', third: true },
      { name: 'curr_reading', label: 'Current reading', type: 'number', third: true, help: `${units} units` },
      { name: 'rate', label: 'Rate (₹ / unit)', type: 'number', third: true },
      { name: 'fixed_charges', label: 'Fixed / DG charges (₹)', type: 'money', half: true },
      { name: 'amount', label: 'Amount (₹)', type: 'money', half: true, help: `Calculated: ${inr(Math.round(calc))} — leave blank to use it (bills are in whole rupees)` },
    ];
  };

  return (
    <>
      <div className="filters">
        <span className="muted small">Bills can be paid in parts. Whatever is still due goes on a separate electricity tax invoice (with GST) in the monthly invoice run, or now with "Raise electricity invoice now".</span>
        {can.money && tenant.electricity_bills.some((b) => !b.invoice_id && Number(b.balance) > 0) && <button className="btn" onClick={invoiceNow}>Raise electricity invoice now</button>}
        {can.property && <button className="btn primary" onClick={() => setEditing({ prev_reading: last?.curr_reading ?? 0, rate, fixed_charges: 0, office_id: offices[0]?.id })}>+ Add electricity bill</button>}
      </div>
      {tenant.electricity_bills.length === 0 ? <Empty>No electricity bills yet.</Empty> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Month</th><th>Office</th><th className="num">Readings</th><th className="num">Units</th><th className="num">Rate</th><th className="num">Amount</th><th className="num">Due</th><th>Status</th><th /></tr></thead>
            <tbody>
              {tenant.electricity_bills.map((b) => (
                <tr key={b.id}>
                  <td>{fmtMonth(b.billing_month)}</td>
                  <td>{b.office?.unit_no || '—'}</td>
                  <td className="num">{Number(b.prev_reading)} → {Number(b.curr_reading)}</td>
                  <td className="num">{Number(b.units)}</td>
                  <td className="num">₹{Number(b.rate)}</td>
                  <td className="num">{inr(b.amount)}{Number(b.amount_paid) > 0 && b.status !== 'paid' && !b.invoice_id && <div className="small muted">paid {inr(b.amount_paid)}</div>}</td>
                  <td className={`num ${Number(b.balance) > 0 ? 'bad' : ''}`}>{Number(b.balance) > 0 ? inr(b.balance) : '—'}</td>
                  <td>
                    <button className="as-link" title="See payments" onClick={() => setListing(b)}><Badge status={b.status} /></button>
                    {!b.invoice_id && <PaidSummary paid={b.amount_paid} count={(b.payments || []).length} last={(b.payments || []).map((p) => p.paid_on).sort().at(-1)} onClick={() => setListing(b)} />}
                    {b.status === 'paid' && b.paid_on && <div className="small muted">{fmtDate(b.paid_on)}</div>}
                    {b.invoice_id && <div className="small muted">on rent invoice</div>}
                  </td>
                  <td className="row-actions">
                    {can.money && !b.invoice_id && Number(b.balance) > 0 && <button className="btn small primary" onClick={() => setPaying(b)}>{Number(b.amount_paid) > 0 ? 'Pay rest' : 'Pay'}</button>}
                    {can.property && !b.invoice_id && b.status !== 'paid' && <button className="btn small ghost" onClick={() => setEditing({ ...b, billing_month: b.billing_month.slice(0, 7) })}>Edit</button>}
                    {can.property && !b.invoice_id && !(b.payments || []).length && <button className="btn small ghost danger-text" onClick={() => setDeleting(b)}>Delete</button>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {editing && (
        <FormModal title={editing.id ? 'Edit electricity bill' : 'Add electricity bill'} fields={fields} initial={editing}
          onSubmit={async (v) => {
            const payload = { ...v, billing_month: `${String(v.billing_month).slice(0, 7)}-01`, amount: v.amount || null };
            if (editing.id) await api.put(`/electricity-bills/${editing.id}`, payload); else await api.post(`/tenants/${tenant.id}/electricity-bills`, payload);
            toast('Electricity bill saved.');
            reload();
          }}
          onClose={() => setEditing(null)} />
      )}
      {deleting && <Confirm text="Delete this electricity bill?" onClose={() => setDeleting(null)} onYes={async () => { await api.delete(`/electricity-bills/${deleting.id}`); reload(); }} />}
      {paying && <PartPayModal title={`Electricity ${fmtMonth(paying.billing_month)} — payment`} due={Number(paying.balance)} total={Number(paying.amount)}
        url={`/electricity-bills/${paying.id}/payments`} buildingId={tenant.building_id} withSource onClose={() => setPaying(null)} onSaved={reload} />}
      {listing && <PaymentsList title={`Electricity ${fmtMonth(listing.billing_month)} — payments`} total={listing.amount} paid={listing.amount_paid}
        rows={listing.payments || []} showSource deleteUrl={listing.invoice_id ? null : (r) => `/electricity-payments/${r.id}`} onChanged={reload}
        onClose={() => setListing(null)} onPay={listing.invoice_id ? null : () => setPaying(listing)} />}
    </>
  );
}

function Deposit({ tenant, reload }) {
  const { can } = useAuth();
  const toast = useToast();
  const d = tenant.deposit;
  const [editing, setEditing] = useState(false);
  const [receiving, setReceiving] = useState(false);
  const [deductions, setDeductions] = useState(d?.deductions || []);
  const [dedErr, setDedErr] = useState('');

  const fields = [
    { name: 'amount', label: 'Agreed deposit (₹)', type: 'money', required: true, half: true, min: d ? Number(d.amount_received) : 0,
      help: d && Number(d.amount_received) > 0 ? `${inr(d.amount_received)} already received` : '' },
    { name: 'status', label: 'Status', type: 'select', required: true, half: true, options: opts(['held', 'partly_refunded', 'refunded', 'adjusted']) },
    { section: d ? null : 'Received so far', hidden: !!d },
    { name: 'received_now', label: 'Received now (₹)', type: 'money', half: true, hidden: !!d, help: 'Leave blank if nothing is received yet. Record the rest later with "Receive instalment".' },
    { name: 'received_on', label: 'Received on', type: 'date', half: true, hidden: !!d },
    { name: 'mode', label: 'Mode', type: 'select', half: true, options: PAYMENT_MODES, hidden: !!d },
    { name: 'reference', label: 'Reference', half: true, hidden: !!d },
    { section: 'At move-out' },
    { name: 'refund_amount', label: 'Refund amount (₹)', type: 'money', half: true },
    { name: 'refunded_on', label: 'Refunded on', type: 'date', half: true },
  ];

  const totalDed = deductions.reduce((s, x) => s + Number(x.amount || 0), 0);
  const held = d ? Number(d.amount_received) - Number(d.refund_amount) - Number(d.total_deductions) : 0;
  const receipts = d?.receipts || [];

  return (
    <>
      {!d ? <Empty>No security deposit recorded.</Empty> : (
        <>
          <div className="kv-grid">
            <div><span>Agreed deposit</span>{inr(d.amount)}</div>
            <div><span>Received</span>{inr(d.amount_received)} {receipts.length > 1 && <span className="muted small">in {receipts.length} instalments</span>}</div>
            <div><span>Still to receive</span><strong className={Number(d.balance_due) > 0 ? 'bad' : ''}>{inr(d.balance_due)}</strong></div>
            <div><span>Status</span><Badge status={d.status} /></div>
            <div><span>Deductions</span>{inr(d.total_deductions)}</div>
            <div><span>Refunded</span>{inr(d.refund_amount)} {d.refunded_on && `on ${fmtDate(d.refunded_on)}`}</div>
            <div><span>Held now</span><strong>{inr(held)}</strong></div>
          </div>
          <h3>Instalments received</h3>
          <PaymentHistory total={d.amount} rows={receipts} dateKey="received_on" showSource={false} canDelete={can.correct}
            onDelete={async (r) => { try { await api.delete(`/deposit-receipts/${r.id}`); toast('Instalment deleted.'); reload(); } catch (e) { toast(errorMessage(e), 'bad'); } }} />
        </>
      )}
      {d?.deductions?.length > 0 && (
        <table className="table">
          <thead><tr><th>Deduction</th><th className="num">Amount</th></tr></thead>
          <tbody>{d.deductions.map((x, i) => <tr key={i}><td>{x.reason}</td><td className="num">{inr(x.amount)}</td></tr>)}</tbody>
        </table>
      )}
      <div className="filters">
        {can.money && d && Number(d.balance_due) > 0 && <button className="btn primary" onClick={() => setReceiving(true)}>Receive instalment</button>}
        {can.money && <button className={`btn ${d ? '' : 'primary'}`} onClick={() => { setDeductions(d?.deductions || []); setDedErr(''); setEditing(true); }}>{d ? 'Update deposit' : 'Record deposit'}</button>}
      </div>
      {receiving && <PartPayModal title="Security deposit — instalment" verb="received" due={Number(d.balance_due)} total={Number(d.amount)} dateField="received_on"
        url={`/tenants/${tenant.id}/deposit/receipts`} onClose={() => setReceiving(false)} onSaved={reload} />}
      {editing && (
        <FormModal title="Security deposit" fields={fields} initial={d ? { ...d, refunded_on: d.refunded_on?.slice(0, 10) } : { status: 'held' }}
          onSubmit={async (v) => {
            if (deductions.some((x) => !/^\d+$/.test(String(x.amount ?? '')))) { setDedErr('Deduction amounts must be whole rupees (no paise, no minus).'); throw new Error('Check the deduction amounts.'); }
            const { receipts: _r, ...rest } = v;
            await api.put(`/tenants/${tenant.id}/deposit`, { ...rest, deductions });
            toast('Deposit saved.');
            reload();
          }}
          onClose={() => setEditing(false)}>
          {() => (
            <div className="field">
              <label>Deductions (damage, unpaid dues…) — total {inr(totalDed)}</label>
              {deductions.map((x, i) => (
                <div className="line-row" key={i}>
                  <input placeholder="Reason" value={x.reason} required onChange={(e) => setDeductions((ds) => ds.map((y, j) => (j === i ? { ...y, reason: e.target.value } : y)))} />
                  <input type="number" inputMode="numeric" step="1" min="0" placeholder="Amount ₹" value={x.amount} required
                    onKeyDown={(e) => { if (['-', '+', '.', 'e', 'E'].includes(e.key)) e.preventDefault(); }}
                    onChange={(e) => setDeductions((ds) => ds.map((y, j) => (j === i ? { ...y, amount: e.target.value } : y)))} />
                  <button type="button" className="icon-btn" aria-label="Remove" onClick={() => setDeductions((ds) => ds.filter((_, j) => j !== i))}>×</button>
                </div>
              ))}
              <button type="button" className="btn small ghost" onClick={() => setDeductions((ds) => [...ds, { reason: '', amount: '' }])}>+ Add deduction</button>
              {dedErr && <div className="error-text">{dedErr}</div>}
            </div>
          )}
        </FormModal>
      )}
    </>
  );
}

function LeaseTerms({ tenant }) {
  const l = tenant.lease;
  if (!l) return <Empty>No active lease.</Empty>;
  const rows = [
    ['Offices', l.offices.map((o) => `${o.unit_no} (floor ${o.floor}, ${Number(o.carpet_area)} sq ft)`).join(', ')],
    ['Lease period', `${fmtDate(l.start_date)} to ${fmtDate(l.end_date)}`],
    ...(firstMonth(l) ? [['First month (pro-rata)', firstMonth(l)]] : []),
    ['Lock-in', `${l.lock_in_months} months`],
    ['Monthly rent (base)', inr(l.monthly_rent)],
    ['Rent today (after escalation)', inr(tenant.current_rent)],
    ['CAM charge', inr(l.cam_charge)],
    ['GST', `${Number(l.gst_rate)}%${tenant.is_interstate ? ' (IGST)' : ' (CGST + SGST)'}`],
    ['Rent due day', `${l.rent_due_day} of every month`],
    ['Invoice day', l.invoice_day ? `${l.invoice_day} of every month` : 'Building default'],
    ['Grace period', `${l.grace_days} days`],
    ['Late fee', l.late_fee_type === 'none' ? 'None' : l.late_fee_type === 'flat' ? `${inr(l.late_fee_value)} per month` : `${Number(l.late_fee_value)}% per month`],
    ['Escalation', Number(l.escalation_pct) ? `${Number(l.escalation_pct)}% every ${l.escalation_every_months} months` : 'None'],
    ['TDS by tenant', `${Number(l.tds_pct)}%`],
    ['Notice period', `${l.notice_months} months`],
    ['Move-out date', fmtDate(l.move_out_date)],
    ['Lease status', label(l.status)],
    ['GSTIN / PAN', `${tenant.gstin || '—'} / ${tenant.pan || '—'}`],
    ['Billing address', tenant.billing_address],
  ];
  return (
    <table className="table kv">
      <tbody>{rows.map(([k, v]) => <tr key={k}><th>{k}</th><td>{v}</td></tr>)}</tbody>
    </table>
  );
}

function PortalAccess({ tenant, reload }) {
  const { can } = useAuth();
  const [editing, setEditing] = useState(null);
  const logins = tenant.logins || [];
  return (
    <>
      <p className="muted">A portal login lets the tenant see only their own invoices (and download PDFs), payments, electricity bills, deposit and lease documents. They cannot see other tenants or change anything.</p>
      {logins.length === 0 ? <Empty>This tenant has no portal login yet.</Empty> : (
        <table className="table stack">
          <thead><tr><th>Name</th><th>Email</th><th>Last sign-in</th><th>Status</th><th /></tr></thead>
          <tbody>
            {logins.map((u) => (
              <tr key={u.id}>
                <td>{u.name}</td><td>{u.email}</td><td>{u.last_login_at ? fmtDate(u.last_login_at) : 'Never'}</td>
                <td><Badge status={u.is_active ? 'active' : 'inactive'} /></td>
                <td className="row-actions">{can.admin && <button className="btn small ghost" onClick={() => setEditing({ ...u, role: 'tenant', tenant_id: tenant.id })}>Edit / reset password</button>}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {can.admin ? (
        <button className="btn primary" onClick={() => setEditing({ role: 'tenant', tenant_id: tenant.id, name: tenant.contact_person, email: tenant.email })}>+ Give portal access</button>
      ) : <p className="muted small">Ask an admin to create or change portal logins.</p>}
      {editing && <LoginForm initial={editing} onClose={() => setEditing(null)} onSaved={reload} />}
    </>
  );
}

/** Send any email to this tenant again, or the rent increase / renewal notice now. */
function TenantEmails({ tenant, reload }) {
  const toast = useToast();
  const [notice, setNotice] = useState(null);
  const [key, setKey] = useState(0);
  const lease = tenant.lease;
  const live = tenant.invoices.filter((i) => i.status !== 'cancelled' && i.status !== 'draft');
  const latestIssue = live.map((i) => i.issue_date).sort().at(-1);
  const latest = live.filter((i) => i.issue_date === latestIssue);
  const open = live.filter((i) => Number(i.balance) > 0).sort((a, b) => (a.due_date < b.due_date ? -1 : 1));
  async function act(fn) {
    try { const { data } = await fn(); toast(data.message, data.sent === false ? 'bad' : 'ok'); setKey((k) => k + 1); reload(); } catch (e) { toast(errorMessage(e), 'bad'); }
  }
  return (
    <>
      <div className="email-actions">
        <button className="btn" disabled={!latest.length || !tenant.email} onClick={() => act(() => api.post(`/invoices/${latest[0].id}/send`))}>
          Email latest invoice again{latest[0] ? ` (${latest[0].invoice_no})` : ''}
        </button>
        <button className="btn" disabled={!open.length || !tenant.email} onClick={() => act(() => api.post(`/invoices/${open[0].id}/remind`))}>
          Send rent reminder{open[0] ? ` (${open[0].invoice_no})` : ''}
        </button>
        <button className="btn" disabled={!lease || !tenant.email} onClick={() => setNotice('rent_increase')}>Rent increase intimation…</button>
        <button className="btn" disabled={!lease || !tenant.email} onClick={() => setNotice('lease_expiry')}>Lease renewal notice…</button>
      </div>
      {!tenant.email && <p className="small bad">Add the tenant's email address to send emails.</p>}
      <p className="small muted">Each invoice row under Rent records also has <strong>Email again</strong>. Timings of the automatic emails are in Settings → Emails.</p>
      <EmailLog key={key} tenantId={tenant.id} title="Emails sent to this tenant" />
      {notice && <NoticeModal tenantId={tenant.id} kind={notice} onClose={() => setNotice(null)} onSent={() => setKey((k) => k + 1)} />}
    </>
  );
}

/** Rent for the first part month: monthly rent ÷ days in that month × days occupied. */
function firstMonth(l) {
  const start = String(l.start_date || '').slice(0, 10);
  if (!start || start.slice(8) === '01') return '';
  const [y, m, d] = start.split('-').map(Number);
  const days = new Date(y, m, 0).getDate(), used = days - d + 1, rent = Number(l.monthly_rent);
  const next = new Date(y, m, 1);
  return `Rs. ${Math.round(rent).toLocaleString('en-IN')} ÷ ${days} days = Rs. ${(rent / days).toFixed(2)} a day × ${used} days = ${inr(Math.round((rent / days) * used))} for ${fmtDate(start)} to ${fmtDate(`${y}-${String(m).padStart(2, '0')}-${days}`)}; full rent from ${fmtDate(`${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}-01`)}.`;
}
