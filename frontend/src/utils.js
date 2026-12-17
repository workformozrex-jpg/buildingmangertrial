/** ₹1,25,000 (Indian digit grouping). */
export function inr(value, decimals = 0) {
  const n = Number(value || 0);
  return (n < 0 ? '−₹' : '₹') + Math.abs(n).toLocaleString('en-IN', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
}

/** 2026-12-04 → 04-12-2026 */
export function fmtDate(value) {
  if (!value) return '—';
  const s = String(value).slice(0, 10);
  const [y, m, d] = s.split('-');
  return d && m && y ? `${d}-${m}-${y}` : s;
}

/** 2026-12-01 → Dec 2026 */
export function fmtMonth(value) {
  if (!value) return '—';
  const [y, m] = String(value).slice(0, 7).split('-');
  const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
  return `${months[Number(m) - 1]} ${y}`;
}

/** Local date as YYYY-MM-DD (not UTC). */
export function today() {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export function daysFromToday(dateStr) {
  const [y, m, d] = String(dateStr).slice(0, 10).split('-').map(Number);
  const target = new Date(y, m - 1, d);
  const now = new Date();
  const base = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  return Math.round((target - base) / 86400000);
}

export const STATUS_LABEL = {
  available: 'Available',
  in_process: 'In process',
  occupied: 'Occupied',
  notice: 'Notice period',
  maintenance: 'Under maintenance',
  draft: 'Draft',
  sent: 'Issued',
  partly_paid: 'Partly paid',
  paid: 'Paid',
  overdue: 'Overdue',
  cancelled: 'Cancelled',
  active: 'Active',
  inactive: 'Inactive',
  vacated: 'Vacated',
  held: 'Held',
  partly_refunded: 'Partly refunded',
  refunded: 'Refunded',
  adjusted: 'Adjusted',
  unpaid: 'Unpaid',
  invoiced: 'On invoice',
  not_invoiced: 'Not invoiced yet',
  ended: 'Ended',
};

export const label = (s) => STATUS_LABEL[s] || s;

export const opts = (arr) => arr.map((v) => (typeof v === 'object' ? v : { value: v, label: label(v) }));

export const PAYMENT_MODES = [
  { value: 'bank', label: 'Bank transfer' },
  { value: 'upi', label: 'UPI' },
  { value: 'cheque', label: 'Cheque' },
  { value: 'cash', label: 'Cash' },
];
