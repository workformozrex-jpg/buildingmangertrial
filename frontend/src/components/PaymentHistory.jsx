import { viaText } from './money';
import { fmtDate, inr } from '../utils';

const MODE = { bank: 'Bank transfer', upi: 'UPI', cash: 'Cash', cheque: 'Cheque' };
const stamp = (iso) => { if (!iso) return ''; const d = new Date(iso); return Number.isNaN(d.getTime()) ? '' : `${fmtDate(iso)} ${d.toLocaleTimeString('en-IN', { hour: '2-digit', minute: '2-digit' })}`; };

/**
 * Every part payment: when, how much, how (mode + reference), where the money went or came from,
 * who entered it and when, and what was still due after it.
 */
export default function PaymentHistory({ total, rows, dateKey = 'paid_on', showSource = true, sourceLabel = 'Into / from', showTds = false, onDelete, canDelete }) {
  if (!rows?.length) return <p className="muted">No payments recorded yet.</p>;
  const sorted = [...rows].sort((a, b) => (String(a[dateKey]) < String(b[dateKey]) ? -1 : String(a[dateKey]) > String(b[dateKey]) ? 1 : a.id - b.id));
  let left = Number(total);
  return (
    <div className="scroll">
      <table className="table stack pay-history">
        <thead>
          <tr><th>#</th><th>Paid on</th><th className="num">Amount</th>{showTds && <th className="num">TDS</th>}<th>How</th>{showSource && <th>{sourceLabel}</th>}<th>Entered by</th><th className="num">Still due after</th>{canDelete && <th />}</tr>
        </thead>
        <tbody>
          {sorted.map((p, i) => {
            left = Math.max(left - Number(p.amount) - Number(p.tds_amount || 0), 0);
            return (
              <tr key={p.id}>
                <td>{i + 1}</td>
                <td className="nowrap">{fmtDate(p[dateKey])}</td>
                <td className="num"><strong>{inr(p.amount)}</strong></td>
                {showTds && <td className="num">{Number(p.tds_amount) ? inr(p.tds_amount) : '—'}</td>}
                <td>{MODE[p.mode] || p.mode || '—'}{p.reference && <div className="small muted">Ref: {p.reference}</div>}{p.notes && <div className="small muted">{p.notes}</div>}</td>
                {showSource && <td>{viaText(p)}</td>}
                <td className="small">{p.recorder?.name || '—'}{p.created_at && <div className="muted">{stamp(p.created_at)}</div>}</td>
                <td className={`num ${left > 0 ? 'bad' : ''}`}>{left > 0 ? inr(left) : 'Nil'}</td>
                {canDelete && <td>{onDelete && <button className="btn small ghost danger-text" onClick={() => onDelete(p)}>Delete</button>}</td>}
              </tr>
            );
          })}
        </tbody>
      </table>
    </div>
  );
}

/** Small line under a status: "₹40,000 paid in 2 parts · last 05-12-2026". */
export function PaidSummary({ paid, count, last, onClick }) {
  if (!Number(paid) && !count) return null;
  const text = `${inr(paid)} paid${count > 1 ? ` in ${count} parts` : ''}${last ? ` · last ${fmtDate(last)}` : ''}`;
  return onClick ? <button className="as-link small paid-sum" onClick={onClick} title="See every payment">{text}</button> : <div className="small muted">{text}</div>;
}
