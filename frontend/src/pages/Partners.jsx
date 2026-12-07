import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import api from '../api';
import { useAuth } from '../auth';
import { BalanceText } from '../components/money';
import { Empty, FormModal, Loading, PageHead, useLoad, useToast } from '../components/ui';
import { inr } from '../utils';

export const partnerFields = [
  { name: 'name', label: 'Partner name', required: true },
  { name: 'phone', label: 'Phone', half: true },
  { name: 'email', label: 'Email', type: 'email', half: true },
  { name: 'pan', label: 'PAN', half: true },
  { name: 'address', label: 'Address' },
  { section: 'Personal bank account (for payouts)' },
  { name: 'bank_name', label: 'Bank', third: true },
  { name: 'bank_account', label: 'Account no.', third: true },
  { name: 'ifsc', label: 'IFSC', third: true },
  { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 },
];

/** Partners (co-owners) of the buildings, with their combined balance. */
export default function Partners() {
  const { can } = useAuth();
  const toast = useToast();
  const nav = useNavigate();
  const [adding, setAdding] = useState(false);
  const { data, loading } = useLoad(() => api.get('/partners').then((r) => r.data), []);

  return (
    <>
      <PageHead title="Partners" sub="Co-owners of the buildings. Each partner's ledger shows rent they took, expenses they paid, their share of profit and payouts.">
        {can.admin && <button className="btn primary" onClick={() => setAdding(true)}>+ Add partner</button>}
      </PageHead>
      {loading && !data ? <Loading /> : !data.length ? <Empty>No partners yet. Add each partner here, then set their shares on each building's Partners & ledger tab.</Empty> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Partner</th><th>Buildings (share)</th><th className="num">Took rent</th><th className="num">Paid expenses</th><th className="num">Profit share</th><th className="num">Payouts</th><th>Balance</th></tr></thead>
            <tbody>
              {data.map((p) => (
                <tr key={p.id}>
                  <td><Link to={`/partners/${p.id}`}><strong>{p.name}</strong></Link>{p.phone && <div className="muted small">{p.phone}</div>}</td>
                  <td>{p.buildings.length ? p.buildings.map((b) => `${b.name} (${Number(b.pivot.share_pct)}%)`).join(', ') : <span className="muted">—</span>}</td>
                  <td className="num">{inr(p.rent_taken)}</td>
                  <td className="num">{inr(p.expenses_paid)}</td>
                  <td className="num">{inr(p.profit_share)}</td>
                  <td className="num">{inr(p.payouts)}</td>
                  <td><BalanceText value={p.balance} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {adding && (
        <FormModal title="Add partner" fields={partnerFields} initial={{}} wide onClose={() => setAdding(false)}
          onSubmit={async (v) => { const { data: p } = await api.post('/partners', v); toast('Partner added.'); nav(`/partners/${p.id}`); }} />
      )}
    </>
  );
}
