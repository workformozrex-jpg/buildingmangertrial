import { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { downloadFile, errorMessage } from '../api';
import { useAuth } from '../auth';
import { fmtDate, fmtMonth, inr, PAYMENT_MODES, today, daysFromToday } from '../utils';
import PaymentHistory, { PaidSummary } from './PaymentHistory';
import { Badge, Confirm, Empty, FormModal, Modal, useLoad, useToast } from './ui';
import { defaultSource, sourceField, splitSource, useMoneySources, viaText } from './money';

const pdfName = (inv) => `Invoice-${inv.invoice_no.replace(/\//g, '-')}.pdf`;

/** Invoice list with row actions: view, PDF, send, remind, record payment, cancel. */
export function InvoiceTable({ rows, onChanged, showBuilding = true, showTenant = true }) {
  const { can } = useAuth();
  const toast = useToast();
  const [paying, setPaying] = useState(null);
  const [viewing, setViewing] = useState(null);
  const [cancelling, setCancelling] = useState(null);

  async function act(fn, okText) {
    try {
      const r = await fn();
      toast(r?.data?.message || okText, r?.data?.sent === false ? 'bad' : undefined);
      onChanged?.();
    } catch (e) {
      toast(errorMessage(e), 'bad');
    }
  }

  if (!rows?.length) return <Empty>No invoices yet.</Empty>;

  return (
    <>
      <div className="scroll">
        <table className="table stack">
          <thead>
            <tr>
              <th>Invoice no.</th>
              {showTenant && <th>Tenant</th>}
              {showBuilding && <th>Building</th>}
              <th>Period</th>
              <th className="num">Amount</th>
              <th>Due</th>
              <th className="num">Balance</th>
              <th>Status</th>
              <th />
            </tr>
          </thead>
          <tbody>
            {rows.map((inv) => {
              const late = ['sent', 'partly_paid', 'overdue'].includes(inv.status) && daysFromToday(inv.due_date) < 0;
              return (
                <tr key={inv.id} className={inv.status === 'overdue' ? 'row-bad' : ''}>
                  <td><button className="link" onClick={() => setViewing(inv.id)}>{inv.invoice_no}</button>{inv.kind && inv.kind !== 'other' && <div className="small muted">{inv.kind === 'electricity' ? 'Electricity' : 'Rent'}</div>}</td>
                  {showTenant && <td>{inv.tenant ? <Link to={`/tenants/${inv.tenant_id}`}>{inv.tenant.name}</Link> : '—'}</td>}
                  {showBuilding && <td>{inv.building?.name}</td>}
                  <td>{inv.period_start ? fmtMonth(inv.period_start) : 'One-off'}</td>
                  <td className="num">{inr(inv.total)}</td>
                  <td className="nowrap">{fmtDate(inv.due_date)}{late && <div className="small bad">{-daysFromToday(inv.due_date)} days late</div>}</td>
                  <td className="num">{inr(inv.balance)}</td>
                  <td><Badge status={inv.status} /><EmailState inv={inv} /><PaidSummary paid={inv.amount_paid} count={inv.payments_count} last={inv.payments_max_paid_on} onClick={() => setViewing(inv.id)} /></td>
                  <td className="row-actions">
                    <button className="btn small ghost" onClick={() => downloadFile(`/invoices/${inv.id}/pdf`, pdfName(inv), true).catch((e) => toast(errorMessage(e), 'bad'))}>PDF</button>
                    {can.money && inv.status === 'draft' && (
                      <button className="btn small" onClick={() => act(() => api.post(`/invoices/${inv.id}/send`), 'Invoice sent.')}>Send</button>
                    )}
                    {can.money && ['sent', 'partly_paid', 'overdue'].includes(inv.status) && (
                      <>
                        <button className="btn small primary" onClick={() => setPaying(inv)}>Record payment</button>
                        <button className="btn small ghost" onClick={() => act(() => api.post(`/invoices/${inv.id}/remind`), 'Reminder sent.')}>Remind</button>
                      </>
                    )}
                    {can.money && ['sent', 'partly_paid', 'overdue', 'paid'].includes(inv.status) && (
                      <button className={`btn small ${inv.email_status === 'failed' ? 'primary' : 'ghost'}`} title="Email this invoice to the tenant again" onClick={() => act(() => api.post(`/invoices/${inv.id}/send`), 'Invoice emailed again.')}>{inv.email_status === 'failed' ? 'Retry email' : inv.email_status ? 'Email again' : 'Email'}</button>
                    )}
                    {can.correct && !['cancelled', 'paid'].includes(inv.status) && Number(inv.amount_paid) === 0 && (
                      <button className="btn small ghost danger-text" onClick={() => setCancelling(inv)}>Cancel</button>
                    )}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      {paying && <PaymentModal invoice={paying} onClose={() => setPaying(null)} onSaved={onChanged} />}
      {viewing && <InvoiceView id={viewing} onClose={() => setViewing(null)} onChanged={onChanged} />}
      {cancelling && (
        <Confirm text={`Cancel invoice ${cancelling.invoice_no}? Its number will not be reused.`} yes="Cancel invoice"
          onClose={() => setCancelling(null)} onYes={() => act(() => api.post(`/invoices/${cancelling.id}/cancel`), 'Invoice cancelled.')} />
      )}
    </>
  );
}

export function PaymentModal({ invoice, onClose, onSaved }) {
  const toast = useToast();
  const { data: sources } = useMoneySources(invoice.building_id);
  const tdsPct = Number(invoice.lease?.tds_pct ?? 10);
  const taxable = Number(invoice.subtotal || 0);
  const fields = [
    { name: 'amount', label: 'Amount received (₹)', type: 'money', required: true, half: true, help: `Balance ${inr(invoice.balance)}. Less than this is a part payment; the rest stays due.` },
    { name: 'tds_amount', label: 'TDS deducted (₹)', type: 'money', half: true, help: `${tdsPct}% of rent before GST ≈ ${inr(taxable * tdsPct / 100)}` },
    { name: 'paid_on', label: 'Payment date', type: 'date', required: true, half: true },
    { name: 'mode', label: 'Mode', type: 'select', options: PAYMENT_MODES, required: true, half: true },
    sourceField(sources, { label: 'Received into' }),
    { name: 'reference', label: 'Reference (UTR / cheque no.)' },
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 },
  ];
  if (!sources) return null;
  return (
    <FormModal title={`Record payment — ${invoice.invoice_no}`} fields={fields}
      initial={{ amount: invoice.balance, tds_amount: 0, paid_on: today(), mode: 'bank', source: defaultSource(sources) }}
      onSubmit={async (v) => { await api.post(`/invoices/${invoice.id}/payments`, splitSource(v)); toast(Number(v.amount) + Number(v.tds_amount || 0) < Number(invoice.balance) - 0.5 ? 'Part payment recorded. The rest stays due.' : 'Payment recorded.'); onSaved?.(); }}
      onClose={onClose} submitText="Save payment" />
  );
}

export function InvoiceView({ id, onClose, onChanged }) {
  const { can } = useAuth();
  const toast = useToast();
  const { data: inv, reload } = useLoad(() => api.get(`/invoices/${id}`).then((r) => r.data), [id]);

  async function deletePayment(p) {
    try {
      await api.delete(`/payments/${p.id}`);
      toast('Payment deleted.');
      reload();
      onChanged?.();
    } catch (e) {
      toast(errorMessage(e), 'bad');
    }
  }

  return (
    <Modal title={inv ? `Invoice ${inv.invoice_no}` : 'Invoice'} onClose={onClose} wide>
      {!inv ? <Empty>Loading…</Empty> : (
        <>
          <div className="kv-grid">
            <div><span>Tenant</span>{inv.tenant?.name}</div>
            <div><span>Building</span>{inv.building?.name}</div>
            <div><span>Issued</span>{fmtDate(inv.issue_date)}</div>
            <div><span>Due</span>{fmtDate(inv.due_date)}</div>
            <div><span>Status</span><Badge status={inv.status} /></div>
            <div><span>Period</span>{inv.period_start ? fmtMonth(inv.period_start) : 'One-off'}</div>
          </div>
          <table className="table">
            <thead><tr><th>Description</th><th className="num">Amount</th><th className="num">GST</th></tr></thead>
            <tbody>
              {inv.lines.map((l) => (
                <tr key={l.id}><td>{l.description}</td><td className="num">{inr(l.amount, 2)}</td><td className="num">{inr(l.gst_amount, 2)} <span className="muted small">({Number(l.gst_rate)}%)</span></td></tr>
              ))}
            </tbody>
            <tfoot>
              <tr><td>Total (rounded)</td><td className="num" colSpan={2}><strong>{inr(inv.total)}</strong></td></tr>
              <tr><td>Received incl. TDS</td><td className="num" colSpan={2}>{inr(inv.amount_paid, 2)}</td></tr>
              <tr><td>Balance</td><td className="num" colSpan={2}><strong>{inr(inv.balance, 2)}</strong></td></tr>
            </tfoot>
          </table>
          <h3>Payments {inv.payments.length > 1 && <span className="muted small">— paid in {inv.payments.length} parts</span>}</h3>
          <PaymentHistory total={inv.total} rows={inv.payments} showTds sourceLabel="Received into" canDelete={can.correct} onDelete={deletePayment} />
          <div className="form-actions">
            <button className="btn ghost" onClick={() => downloadFile(`/invoices/${inv.id}/pdf`, pdfName(inv))}>Download PDF</button>
            <button className="btn" onClick={() => downloadFile(`/invoices/${inv.id}/pdf`, pdfName(inv), true)}>Open PDF</button>
          </div>
        </>
      )}
    </Modal>
  );
}

/** One-off invoice (e.g. a repair charge) for a tenant. */
export function NewInvoiceModal({ tenants, tenantId, onClose, onSaved }) {
  const toast = useToast();
  const [lines, setLines] = useState([{ type: 'other', description: '', amount: '', gst_rate: 18 }]);
  const fields = [
    { name: 'tenant_id', label: 'Tenant', type: 'select', required: true, options: tenants.map((t) => ({ value: t.id, label: t.name })), hidden: !!tenantId },
    { name: 'issue_date', label: 'Invoice date', type: 'date', half: true },
    { name: 'due_date', label: 'Due date', type: 'date', required: true, half: true },
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 },
  ];
  const upd = (i, k, v) => setLines((ls) => ls.map((l, j) => (j === i ? { ...l, [k]: v } : l)));
  return (
    <FormModal title="New invoice" fields={fields} wide initial={{ tenant_id: tenantId, issue_date: today(), due_date: today() }}
      onSubmit={async (v) => { await api.post('/invoices', { ...v, lines }); toast('Invoice created as draft.'); onSaved?.(); }}
      onClose={onClose} submitText="Create invoice">
      {() => (
        <div className="field">
          <label>Lines</label>
          {lines.map((l, i) => (
            <div className="line-row" key={i}>
              <select value={l.type} onChange={(e) => upd(i, 'type', e.target.value)} aria-label="Type">
                {['rent', 'cam', 'electricity', 'late_fee', 'other'].map((t) => <option key={t} value={t}>{t.replace('_', ' ')}</option>)}
              </select>
              <input placeholder="Description" value={l.description} onChange={(e) => upd(i, 'description', e.target.value)} required />
              <input type="number" step="any" placeholder="Amount ₹" value={l.amount} onChange={(e) => upd(i, 'amount', e.target.value)} required />
              <input type="number" step="any" placeholder="GST %" value={l.gst_rate} onChange={(e) => upd(i, 'gst_rate', e.target.value)} aria-label="GST %" />
              <button type="button" className="icon-btn" aria-label="Remove line" onClick={() => setLines((ls) => ls.filter((_, j) => j !== i))} disabled={lines.length === 1}>×</button>
            </div>
          ))}
          <button type="button" className="btn small ghost" onClick={() => setLines((ls) => [...ls, { type: 'other', description: '', amount: '', gst_rate: 18 }])}>+ Add line</button>
        </div>
      )}
    </FormModal>
  );
}

/** Whether the invoice email went out: issued and emailed are separate. */
export function EmailState({ inv }) {
  if (inv.status === 'draft' || inv.status === 'cancelled') return null;
  if (inv.email_status === 'failed') return <div className="small bad" title="The invoice is issued but the email did not go. Check the mail server, then Retry email.">Email failed</div>;
  if (inv.email_status === 'sent') return <div className="small muted">Emailed {fmtDate(inv.emailed_at)}</div>;
  return <div className="small muted">Not emailed</div>;
}
