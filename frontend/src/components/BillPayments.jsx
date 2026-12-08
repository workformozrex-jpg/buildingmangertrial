import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import { defaultSource, sourceField, splitSource, useMoneySources, viaText } from './money';
import { Badge, FormModal, Modal, useToast } from './ui';
import { fmtDate, inr, PAYMENT_MODES, today } from '../utils';

/** Pay a maintenance bill in full or in part, from a bank account or a partner's pocket. */
export function BillPayModal({ bill, onClose, onSaved }) {
  const toast = useToast();
  const { data: sources } = useMoneySources(bill.building_id);
  if (!sources) return null;
  const due = Number(bill.balance);
  return (
    <FormModal title={`Pay bill — ${bill.description}`} submitText="Save payment"
      fields={[
        { name: 'amount', label: 'Amount paid now (₹)', type: 'money', required: true, half: true, min: 1, max: Number(bill.balance), help: `Due ${inr(due)} of ${inr(bill.total)}. Less than this is a part payment.` },
        { name: 'paid_on', label: 'Date', type: 'date', required: true, half: true },
        { name: 'mode', label: 'Mode', type: 'select', half: true, options: PAYMENT_MODES },
        { name: 'reference', label: 'Reference (UTR / cheque no.)', half: true },
        { ...sourceField(sources, { label: 'Paid from' }), help: "The building's bank account, or a partner who paid the vendor from their own pocket (it goes on their ledger)." },
        { name: 'notes', label: 'Note', type: 'textarea', rows: 2 },
      ]}
      initial={{ amount: due, paid_on: today(), mode: 'bank', source: defaultSource(sources) }}
      onClose={onClose}
      onSubmit={async (v) => {
        await api.post(`/expenses/${bill.id}/payments`, splitSource(v));
        toast(Number(v.amount) < due - 0.5 ? 'Part payment saved.' : 'Bill paid.');
        onSaved?.();
      }} />
  );
}

/** Payments made against one bill. */
export function BillPaymentsModal({ bill, onClose, onChanged, onPay }) {
  const { can } = useAuth();
  const toast = useToast();
  async function remove(p) {
    try { await api.delete(`/expense-payments/${p.id}`); toast('Payment deleted.'); onChanged?.(); onClose(); } catch (e) { toast(errorMessage(e), 'bad'); }
  }
  return (
    <Modal title={`Payments — ${bill.description}`} onClose={onClose}>
      <div className="calc">
        <div><span>Bill total</span><span>{inr(bill.total)}</span></div>
        <div><span>Paid</span><span>{inr(bill.amount_paid)}</span></div>
        <div className="total"><span>Still due</span><span className={Number(bill.balance) > 0 ? 'bad' : ''}>{inr(bill.balance)}</span></div>
      </div>
      {!bill.payments?.length ? <p className="muted">No payments yet.</p> : (
        <table className="table">
          <thead><tr><th>Date</th><th>Paid from</th><th>Mode</th><th className="num">Amount</th><th /></tr></thead>
          <tbody>
            {bill.payments.map((p) => (
              <tr key={p.id}>
                <td>{fmtDate(p.paid_on)}</td><td>{viaText(p)}</td><td>{p.mode || '—'}{p.reference ? ` · ${p.reference}` : ''}</td>
                <td className="num">{inr(p.amount)}</td>
                <td>{can.correct && <button className="btn small ghost danger-text" onClick={() => remove(p)}>Delete</button>}</td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      <div className="form-actions">
        <Badge status={bill.payment_status} />
        {can.money && Number(bill.balance) > 0 && <button className="btn primary" onClick={() => { onClose(); onPay(bill); }}>Pay {Number(bill.amount_paid) > 0 ? 'the rest' : ''}</button>}
      </div>
    </Modal>
  );
}

/** "Rajesh (own pocket), HDFC" — who paid a bill. */
export function paidByText(bill) {
  const names = [...new Set((bill.payments || []).map(viaText))];
  return names.length ? names.join(', ') : '—';
}
