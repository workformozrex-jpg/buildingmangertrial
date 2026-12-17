import { useState } from 'react';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import DocumentsPanel from './DocumentsPanel';
import { expenseFields } from './forms';
import { defaultSource, splitSource, useMoneySources } from './money';
import PhotoPicker, { uploadFiles } from './PhotoPicker';
import { PaidSummary } from './PaymentHistory';
import { BillPaymentsModal, BillPayModal, paidByText } from './BillPayments';
import { Badge, Confirm, Empty, FormModal, Loading, Modal, useLoad, useToast } from './ui';
import { fmtDate, inr, today } from '../utils';

/** Maintenance expenses with tags: filter, totals by tag, add / edit, attach bills. */
export default function ExpensesPanel({ buildingId, buildings }) {
  const { can } = useAuth();
  const toast = useToast();
  const [filters, setFilters] = useState({ tag_id: '', from: '', to: '', payment_status: '', approval_status: '', search: '' });
  const [rejecting, setRejecting] = useState(null);
  const [editing, setEditing] = useState(null);
  const [deleting, setDeleting] = useState(null);
  const [bills, setBills] = useState(null);
  const [paying, setPaying] = useState(null);
  const [payments, setPayments] = useState(null);

  const params = { ...filters, building_id: buildingId || filters.building_id || undefined };
  const { data, loading, reload } = useLoad(() => api.get('/expenses', { params }).then((r) => r.data), [JSON.stringify(params)]);
  const { data: tags } = useLoad(() => api.get('/tags').then((r) => r.data), []);
  const { data: vendors } = useLoad(() => api.get('/contacts', { params: { type: 'vendor', status: 'active' } }).then((r) => r.data), []);
  const formBuilding = editing?.building_id || buildingId;
  const [pickedBuilding, setPickedBuilding] = useState(null);
  const srcBuilding = pickedBuilding || formBuilding;
  const { data: offices } = useLoad(() => (formBuilding ? api.get(`/buildings/${formBuilding}/offices`).then((r) => r.data) : Promise.resolve([])), [formBuilding]);
  const { data: sources } = useMoneySources(srcBuilding);

  const setF = (k, v) => setFilters((f) => ({ ...f, [k]: v }));
  async function approve(e) {
    try { await api.post(`/expenses/${e.id}/approve`); toast(e.pending_payment ? 'Approved, and the payment made when it was lodged is recorded.' : 'Expense approved.'); reload(); } catch (err) { toast(errorMessage(err), 'bad'); }
  }
  const maxTag = Math.max(1, ...(data?.by_tag || []).map((t) => Number(t.total)));

  return (
    <div>
      <div className="filters">
        {!buildingId && (
          <select value={filters.building_id || ''} onChange={(e) => setF('building_id', e.target.value)} aria-label="Building">
            <option value="">All buildings</option>
            {(buildings || []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
          </select>
        )}
        <select value={filters.tag_id} onChange={(e) => setF('tag_id', e.target.value)} aria-label="Tag">
          <option value="">All tags</option>
          {(tags || []).map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
        </select>
        <select value={filters.payment_status} onChange={(e) => setF('payment_status', e.target.value)} aria-label="Payment">
          <option value="">Paid + unpaid</option>
          <option value="paid">Paid</option>
          <option value="partly_paid">Partly paid</option>
          <option value="unpaid">Unpaid</option>
        </select>
        <select value={filters.approval_status} onChange={(e) => setF('approval_status', e.target.value)} aria-label="Approval">
          <option value="">Approved + waiting</option>
          <option value="pending">Waiting for approval</option>
          <option value="approved">Approved</option>
          <option value="rejected">Rejected</option>
        </select>
        <label className="small">From <input type="date" value={filters.from} onChange={(e) => setF('from', e.target.value)} /></label>
        <label className="small">To <input type="date" value={filters.to} onChange={(e) => setF('to', e.target.value)} /></label>
        <input placeholder="Search…" value={filters.search} onChange={(e) => setF('search', e.target.value)} />
        {can.money && <button className="btn primary" onClick={() => setEditing({ building_id: buildingId, expense_date: today(), payment_status: 'paid', tag_ids: [] })}>+ Add expense</button>}
      </div>

      {loading && !data ? <Loading /> : data && (
        <>
          {data.totals.pending > 0 && filters.approval_status !== 'pending' && (
            <div className="notice">
              <span><strong>{data.totals.pending} expense{data.totals.pending > 1 ? 's' : ''} waiting for an admin to approve.</strong> {can.admin ? 'They are not counted or payable until you approve them.' : 'They are not counted or payable until approved.'}</span>
              <button className="btn small" onClick={() => setF('approval_status', 'pending')}>Show them</button>
            </div>
          )}
          <div className="exp-summary">
            <div className="card"><div className="card-title">Total</div><div className="card-value">{inr(data.totals.amount)}</div><div className="card-sub">{data.totals.count} bills · GST {inr(data.totals.gst)}</div></div>
            <div className={`card ${data.totals.due > 0 ? 'bad' : ''}`}><div className="card-title">Still to pay vendors</div><div className="card-value">{inr(data.totals.due)}</div><div className="card-sub">unpaid + part-paid bills</div></div>
            <div className="hbars">
              {data.by_tag.map((t) => (
                <button key={t.id} className="hbar as-btn" onClick={() => setF('tag_id', String(t.id))} title="Filter by this tag">
                  <span className="hb-label">{t.name}</span>
                  <span className="hb-track"><span style={{ width: `${(Number(t.total) / maxTag) * 100}%`, background: t.color }} /></span>
                  <span className="num">{inr(t.total)}</span>
                </button>
              ))}
            </div>
          </div>

          {data.data.length === 0 ? <Empty>No expenses match.</Empty> : (
            <div className="scroll">
              <table className="table stack">
                <thead>
                  <tr><th>Date</th><th>Description</th>{!buildingId && <th>Building</th>}<th>Tags</th><th>Vendor</th><th className="num">Bill total</th><th className="num">Due</th><th>Approval</th><th>Payment</th><th>Paid by</th><th /></tr>
                </thead>
                <tbody>
                  {data.data.map((e) => (
                    <tr key={e.id} className={e.approval_status === 'pending' ? 'row-warn' : e.approval_status === 'rejected' ? 'row-muted' : ''}>
                      <td className="nowrap">{fmtDate(e.expense_date)}</td>
                      <td>{e.description}{e.office && <span className="muted small"> · {e.office.unit_no}</span>}
                        <div className="small muted">Lodged by {e.creator?.name || '—'} · {stamp(e.created_at)}</div></td>
                      {!buildingId && <td>{e.building?.name}</td>}
                      <td>{e.tags.map((t) => <span key={t.id} className="tag" style={{ background: t.color }}>{t.name}</span>)}</td>
                      <td>{e.vendor?.name || '—'}</td>
                      <td className="num">{inr(e.total)}</td>
                      <td className={`num ${e.approval_status === 'approved' && Number(e.balance) > 0 ? 'bad' : ''}`}>{e.approval_status === 'approved' && Number(e.balance) > 0 ? inr(e.balance) : '—'}</td>
                      <td className="small"><Approval e={e} /></td>
                      <td>{e.approval_status !== 'approved' ? <span className="muted small">{e.pending_payment ? `${inr(e.pending_payment.amount)} paid — recorded on approval` : '—'}</span> : <><button className="as-link" onClick={() => setPayments(e)} title="See payments"><Badge status={e.payment_status} /></button><PaidSummary paid={e.amount_paid} count={(e.payments || []).length} last={(e.payments || []).map((p) => p.paid_on).sort().at(-1)} onClick={() => setPayments(e)} /></>}</td>
                      <td className="small">{paidByText(e)}</td>
                      <td className="row-actions">
                        {can.admin && e.approval_status === 'pending' && <button className="btn small primary" onClick={() => approve(e)}>Approve</button>}
                        {can.admin && e.approval_status === 'pending' && <button className="btn small ghost danger-text" onClick={() => setRejecting(e)}>Reject</button>}
                        {can.money && e.approval_status === 'approved' && Number(e.balance) > 0 && <button className="btn small primary" onClick={() => setPaying(e)}>{Number(e.amount_paid) > 0 ? 'Pay rest' : 'Pay'}</button>}
                        <button className="btn small ghost" onClick={() => setBills(e)}>Photos ({e.documents?.length || 0})</button>
                        {can.money && (can.admin || e.approval_status !== 'approved') && <button className="btn small ghost" onClick={() => setEditing({ ...e, expense_date: e.expense_date.slice(0, 10), tag_ids: e.tags.map((t) => t.id) })}>Edit</button>}
                        {can.money && (can.admin || e.approval_status !== 'approved') && <button className="btn small ghost danger-text" onClick={() => setDeleting(e)}>Delete</button>}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </>
      )}

      {editing && tags && vendors && offices && sources && (
        <FormModal title={editing.id ? 'Edit bill' : 'Add maintenance bill'} wide
          fields={(v) => {
            const b = v.building_id || buildingId;
            if (String(b || '') !== String(srcBuilding || '')) setTimeout(() => setPickedBuilding(b), 0);
            return expenseFields({ buildings: buildingId ? [{ id: buildingId, name: '' }] : (buildings || []), tags, vendors, offices, sources, values: v, isEdit: !!editing.id });
          }}
          initial={editing.id || !formBuilding ? editing : { ...editing, source: defaultSource(sources), payment_mode: 'bank' }}
          onSubmit={async (v) => {
            const { photos = [], ...rest } = v;
            const payload = { ...splitSource(rest), building_id: v.building_id || buildingId };
            const { data: saved } = editing.id ? await api.put(`/expenses/${editing.id}`, payload) : await api.post('/expenses', payload);
            const failed = photos.length ? await uploadFiles('expense', saved.id || editing.id, photos) : 0;
            const sentFor = saved.approval_status === 'pending' ? ' Sent to an admin for approval.' : '';
            toast(failed ? `Bill saved, but ${failed} photo${failed > 1 ? 's' : ''} could not be uploaded. Try again from "Bills".` : (photos.length ? `Bill saved with ${photos.length} photo${photos.length > 1 ? 's' : ''}.` : 'Bill saved.') + sentFor, failed ? 'bad' : undefined);
            reload();
          }}
          onClose={() => { setEditing(null); setPickedBuilding(null); }}>
          {(v, setV) => <PhotoPicker files={v.photos || []} onChange={(photos) => setV((o) => ({ ...o, photos }))} label={editing.id ? 'Add more photos of the bill' : 'Photos of the bill'} />}
        </FormModal>
      )}
      {paying && <BillPayModal bill={paying} onClose={() => setPaying(null)} onSaved={reload} />}
      {payments && <BillPaymentsModal bill={payments} onClose={() => setPayments(null)} onChanged={reload} onPay={setPaying} />}
      {rejecting && (
        <FormModal title={`Reject — ${rejecting.description}`} submitText="Reject expense"
          fields={[{ name: 'reason', label: 'Reason (shown to the person who lodged it)', type: 'textarea', required: true, rows: 3 }]}
          initial={{ reason: '' }} onClose={() => setRejecting(null)}
          onSubmit={async (v) => { await api.post(`/expenses/${rejecting.id}/reject`, v); toast('Expense rejected.'); reload(); }} />
      )}
      {deleting && <Confirm text={`Delete "${deleting.description}"?`} onClose={() => setDeleting(null)} onYes={async () => { await api.delete(`/expenses/${deleting.id}`); toast('Expense deleted.'); reload(); }} />}
      {bills && (
        <Modal title={`Bills — ${bills.description}`} onClose={() => setBills(null)}>
          <DocumentsPanel ownerType="expense" ownerId={bills.id} documents={bills.documents}
            docTypes={[{ value: 'bill', label: 'Bill / invoice' }, { value: 'receipt', label: 'Payment receipt' }, { value: 'photo', label: 'Photo' }]}
            onChanged={async () => { setBills(null); reload(); }} />
        </Modal>
      )}
    </div>
  );
}

const stamp = (iso) => { if (!iso) return ''; const d = new Date(iso); return Number.isNaN(d.getTime()) ? '' : `${fmtDate(iso)} ${d.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' })}`; };

/** Approved by whom and when, waiting, or rejected with the reason. */
export function Approval({ e }) {
  if (e.approval_status === 'approved') return <><span className="badge b-paid">Approved</span><div className="muted">{e.approver?.name || 'Admin'}{e.approved_at && ` · ${stamp(e.approved_at)}`}</div></>;
  if (e.approval_status === 'rejected') return <><span className="badge b-overdue">Rejected</span><div className="muted">{e.approver?.name || 'Admin'}{e.approved_at && ` · ${stamp(e.approved_at)}`}</div>{e.rejection_reason && <div>“{e.rejection_reason}”</div>}</>;
  return <span className="badge b-draft">Waiting for admin</span>;
}
