import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import api from '../api';
import { useAuth } from '../auth';
import { Empty, FormModal, Loading, PageHead, useLoad, useToast } from '../components/ui';
import { inr } from '../utils';

export const companyFields = [
  { name: 'name', label: 'Company name', required: true },
  { name: 'contact_person', label: 'Contact person', half: true },
  { name: 'phone', label: 'Phone', half: true },
  { name: 'email', label: 'Email', type: 'email', half: true },
  { name: 'gstin', label: 'GSTIN', half: true },
  { name: 'pan', label: 'PAN', half: true },
  { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 },
];

/** Client companies: each groups one company's premises (tenant records) across buildings. */
export default function Companies() {
  const { can } = useAuth();
  const toast = useToast();
  const nav = useNavigate();
  const [q, setQ] = useState('');
  const [adding, setAdding] = useState(false);
  const { data, loading } = useLoad(() => api.get('/companies').then((r) => r.data), []);
  const rows = (data || []).filter((c) => !q || c.name.toLowerCase().includes(q.toLowerCase()));

  return (
    <>
      <PageHead title="Companies" sub="Clients with offices in one or more buildings. Each building keeps its own tenant record and invoices; the company page combines them.">
        {can.property && <button className="btn primary" onClick={() => setAdding(true)}>+ Add company</button>}
      </PageHead>
      <div className="filters"><input placeholder="Search companies…" value={q} onChange={(e) => setQ(e.target.value)} /></div>
      {loading && !data ? <Loading /> : !rows.length ? <Empty>No companies yet. Add one, then link its tenant records — or use "Move to another building" on a tenant, which creates the company for you.</Empty> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Company</th><th className="num">Active premises</th><th className="num">Buildings</th><th className="num">Monthly rent</th><th className="num">Outstanding</th><th className="num">Deposits held</th></tr></thead>
            <tbody>
              {rows.map((c) => (
                <tr key={c.id}>
                  <td><Link to={`/companies/${c.id}`}><strong>{c.name}</strong></Link>{c.contact_person && <div className="muted small">{c.contact_person}{c.phone ? ` · ${c.phone}` : ''}</div>}</td>
                  <td className="num">{c.totals.active_premises}{c.totals.premises > c.totals.active_premises && <span className="muted small"> (+{c.totals.premises - c.totals.active_premises} past)</span>}</td>
                  <td className="num">{c.totals.buildings}</td>
                  <td className="num">{inr(c.totals.monthly_rent)}</td>
                  <td className={`num ${c.totals.outstanding > 0 ? 'bad' : ''}`}>{inr(c.totals.outstanding)}</td>
                  <td className="num">{inr(c.totals.deposits_held)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
      {adding && (
        <FormModal title="Add company" fields={companyFields} initial={{}} onClose={() => setAdding(false)}
          onSubmit={async (v) => { const { data: c } = await api.post('/companies', v); toast('Company added.'); nav(`/companies/${c.id}`); }} />
      )}
    </>
  );
}
