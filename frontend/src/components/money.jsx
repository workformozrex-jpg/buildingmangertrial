import api from '../api';
import { FormModal, useLoad, useToast } from './ui';
import { inr, PAYMENT_MODES, today } from '../utils';

/** Company bank accounts and partners of a building, for "Received into" / "Paid from". */
export function useMoneySources(buildingId) {
  return useLoad(() => (buildingId ? api.get(`/buildings/${buildingId}/money-sources`).then((r) => r.data) : Promise.resolve({ accounts: [], partners: [] })), [buildingId]);
}

/** One select that offers both: "b:<account id>" or "p:<partner id>". */
export function sourceField(sources, { name = 'source', label, required } = {}) {
  const accounts = sources?.accounts || [];
  const partners = sources?.partners || [];
  return {
    name, label, type: 'select', required,
    hidden: !accounts.length && !partners.length,
    options: [
      ...accounts.map((a) => ({ value: `b:${a.id}`, label: `Bank · ${a.name}` })),
      ...partners.map((p) => ({ value: `p:${p.id}`, label: `Partner · ${p.name} (own pocket)` })),
    ],
    help: 'Blank = the building\'s default bank account. Pick a partner if they handled the money personally; it goes on their ledger.',
  };
}

export function defaultSource(sources) {
  const a = (sources?.accounts || []).find((x) => x.is_default) || sources?.accounts?.[0];
  return a ? `b:${a.id}` : null;
}

export function toSource(row) {
  if (row.bank_account_id) return `b:${row.bank_account_id}`;
  if (row.partner_id) return `p:${row.partner_id}`;
  return null;
}

/** Turns the select value back into bank_account_id / partner_id for the API. */
export function splitSource(values, name = 'source') {
  const v = values[name] || '';
  const { [name]: _drop, ...rest } = values;
  return { ...rest, bank_account_id: v.startsWith('b:') ? Number(v.slice(2)) : null, partner_id: v.startsWith('p:') ? Number(v.slice(2)) : null };
}

/** How a payment or expense was handled, for tables. */
export function viaText(row) {
  if (row.bank_account) return row.bank_account.name;
  if (row.partner) return `${row.partner.name} (own pocket)`;
  return '—';
}

export const ENTRY_LABEL = {
  paid_in: 'Partner paid in',
  payout: 'Payout to partner',
  profit_share: 'Profit share',
  adjustment: 'Adjustment',
  rent_taken: 'Took rent',
  expense_paid: 'Paid expense',
  rent: 'Rent received',
  expense: 'Expense',
};

/** Record money between a partner and the building: paid in, payout or adjustment. */
export function PartnerEntryModal({ building, partners, accounts, initial, onClose, onSaved }) {
  const toast = useToast();
  const fields = (v) => [
    { name: 'type', label: 'What happened', type: 'select', required: true, options: [
      { value: 'payout', label: 'Building paid the partner (payout / drawing)' },
      { value: 'paid_in', label: 'Partner put money into the building account' },
      { value: 'adjustment', label: 'Adjustment (correction, no money moved)' },
    ] },
    { name: 'partner_id', label: 'Partner', type: 'select', required: true, half: true, options: partners.map((p) => ({ value: p.id, label: p.name })) },
    { name: 'entry_date', label: 'Date', type: 'date', required: true, half: true },
    { name: 'direction', label: 'Adjustment is', type: 'select', required: true, half: true, hidden: v.type !== 'adjustment', options: [
      { value: 'credit', label: 'In the partner\'s favour (building owes more)' },
      { value: 'debit', label: 'Against the partner (partner owes more)' },
    ] },
    { name: 'amount', label: 'Amount (₹)', type: 'money', required: true, half: true, min: 1 },
    { name: 'bank_account_id', label: v.type === 'payout' ? 'Paid from account' : 'Paid into account', type: 'select', half: true, hidden: v.type === 'adjustment' || !accounts.length,
      options: accounts.map((a) => ({ value: a.id, label: a.name })), help: 'Leave blank for cash.' },
    { name: 'mode', label: 'Mode', type: 'select', half: true, options: PAYMENT_MODES, hidden: v.type === 'adjustment' },
    { name: 'reference', label: 'Reference (UTR / cheque no.)', half: true, hidden: v.type === 'adjustment' },
    { name: 'description', label: v.type === 'adjustment' ? 'Reason' : 'Note', required: v.type === 'adjustment' },
  ];
  const def = accounts.find((a) => a.is_default) || accounts[0];
  return (
    <FormModal title={`Partner money — ${building.name}`} fields={fields}
      initial={{ type: 'payout', direction: 'credit', entry_date: today(), mode: 'bank', bank_account_id: def?.id ?? null, ...initial }}
      onClose={onClose}
      onSubmit={async (v) => {
        await api.post(`/buildings/${building.id}/partner-entries`, { ...v, bank_account_id: v.type === 'adjustment' ? null : v.bank_account_id });
        toast('Saved to the partner ledger.');
        onSaved?.();
      }} />
  );
}

/** "Building owes ₹x" / "Owes building ₹x" / "Settled". */
export function BalanceText({ value }) {
  const v = Number(value || 0);
  if (Math.abs(v) < 0.5) return <span className="muted">Settled</span>;
  return v > 0
    ? <span className="good">Building owes {inr(v)}</span>
    : <span className="bad">Owes building {inr(-v)}</span>;
}
