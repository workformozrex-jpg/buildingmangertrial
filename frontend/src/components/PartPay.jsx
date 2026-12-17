import { useState } from 'react';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import { defaultSource, sourceField, splitSource, useMoneySources, viaText } from './money';
import { FormModal, Modal, useToast } from './ui';
import PaymentHistory from './PaymentHistory';
import { fmtDate, inr, PAYMENT_MODES, today } from '../utils';

/**
 * Record a full or part payment (electricity bill, deposit instalment...).
 * withSource: ask which bank account or partner got the money.
 */
export function PartPayModal({ title, due, total, url, buildingId, withSource, dateField = 'paid_on', onClose, onSaved, verb = 'paid' }) {
  const toast = useToast();
  const { data: sources } = useMoneySources(withSource ? buildingId : null);
  if (withSource && !sources) return null;
  return (
    <FormModal title={title} submitText="Save"
      fields={[
        { name: 'amount', label: `Amount ${verb} now (₹)`, type: 'money', required: true, half: true, min: 1, max: due,
          help: `Still due ${inr(due)} of ${inr(total)}. Less than this is a part payment; pay the rest later.` },
        { name: dateField, label: 'Date', type: 'date', required: true, half: true },
        { name: 'mode', label: 'Mode', type: 'select', half: true, options: PAYMENT_MODES },
        { name: 'reference', label: 'Reference (UTR / cheque no.)', half: true },
        ...(withSource ? [{ ...sourceField(sources, { label: 'Received into' }), help: "Blank = the building's default bank account. Pick a partner if they took the money personally." }] : []),
      ]}
      initial={{ amount: due, [dateField]: today(), mode: 'bank', source: withSource ? defaultSource(sources) : undefined }}
      onClose={onClose}
      onSubmit={async (v) => {
        await api.post(url, withSource ? splitSource(v) : v);
        toast(Number(v.amount) < due ? `Part payment saved. ${inr(due - Number(v.amount))} still due.` : 'Fully paid.');
        onSaved?.();
      }} />
  );
}

/** List of part payments with totals; delete is for admin / accountant. */
export function PaymentsList({ title, total, paid, rows, dateKey = 'paid_on', deleteUrl, showSource, onChanged, onClose, onPay, payLabel = 'Pay the rest' }) {
  const { can } = useAuth();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const due = Math.max(Number(total) - Number(paid), 0);
  async function remove(r) {
    setBusy(true);
    try { await api.delete(deleteUrl(r)); toast('Payment deleted.'); onChanged?.(); onClose(); } catch (e) { toast(errorMessage(e), 'bad'); } finally { setBusy(false); }
  }
  return (
    <Modal title={title} onClose={onClose} wide>
      <div className="calc">
        <div><span>Total</span><span>{inr(total)}</span></div>
        <div><span>Paid so far</span><span>{inr(paid)}</span></div>
        <div className="total"><span>Still due</span><span className={due > 0 ? 'bad' : ''}>{inr(due)}</span></div>
      </div>
      <PaymentHistory total={total} rows={rows} dateKey={dateKey} showSource={showSource} sourceLabel="Received into" canDelete={can.correct && !!deleteUrl} onDelete={busy ? undefined : remove} />
      <div className="form-actions">
        {can.money && due > 0 && onPay && <button className="btn primary" onClick={() => { onClose(); onPay(); }}>{Number(paid) > 0 ? payLabel : 'Pay'}</button>}
      </div>
    </Modal>
  );
}
