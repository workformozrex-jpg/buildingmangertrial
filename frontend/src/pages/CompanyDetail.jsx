import { useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import LoginForm from '../components/LoginForm';
import { InvoiceTable } from '../components/invoices';
import { Badge, Card, Confirm, Empty, FormModal, Loading, PageHead, Tabs, useLoad, useToast } from '../components/ui';
import { fmtDate, inr } from '../utils';
import { companyFields } from './Companies';

/** One client company: all its premises across buildings, combined figures, one statement, portal logins. */
export default function CompanyDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const toast = useToast();
  const nav = useNavigate();
  const [tab, setTab] = useState('premises');
  const [editing, setEditing] = useState(false);
  const [linking, setLinking] = useState(false);
  const [deleting, setDeleting] = useState(false);
  const [login, setLogin] = useState(null);
  const { data: c, loading, error, reload } = useLoad(() => api.get(`/companies/${id}`).then((r) => r.data), [id]);

  if (loading && !c) return <Loading />;
  if (error) return <div className="form-error">{error}</div>;

  const t = c.totals;
  const payments = c.invoices.flatMap((i) => i.payments.map((p) => ({ ...p, invoice_no: i.invoice_no, building: i.building?.name }))).sort((a, b) => (a.paid_on < b.paid_on ? 1 : -1));
  const companyLogins = c.logins.filter((u) => u.company_id === c.id);
  const tenantLogins = c.logins.filter((u) => u.tenant_id);

  async function unlink(tenantId) {
    try { await api.delete(`/companies/${c.id}/tenants/${tenantId}`); toast('Removed from company.'); reload(); } catch (e) { toast(errorMessage(e), 'bad'); }
  }

  return (
    <>
      <div className="crumbs"><Link to="/companies">Companies</Link> / {c.name}</div>
      <PageHead title={c.name} sub={[c.contact_person, c.phone, c.email].filter(Boolean).join(' · ') || 'Client company'}>
        {can.property && <button className="btn" onClick={() => setLinking(true)}>+ Link tenant record</button>}
        {can.property && <button className="btn" onClick={() => setEditing(true)}>Edit company</button>}
        {can.admin && c.tenants.length === 0 && <button className="btn ghost danger-text" onClick={() => setDeleting(true)}>Delete</button>}
      </PageHead>

      <div className="cards">
        <Card title="Active premises" value={t.active_premises} sub={`in ${t.buildings} building${t.buildings === 1 ? '' : 's'}`} />
        <Card title="Monthly rent + CAM" value={inr(t.monthly_rent)} />
        <Card title="Outstanding" value={inr(t.outstanding)} tone={t.outstanding > 0 ? 'bad' : ''} />
        <Card title="Deposits held" value={inr(t.deposits_held)} />
        {c.gstin && <Card title="GSTIN" value={c.gstin} sub={c.pan ? `PAN ${c.pan}` : ''} />}
      </div>

      <Tabs value={tab} onChange={setTab} tabs={[
        { value: 'premises', label: 'Premises', count: c.tenants.length },
        { value: 'statement', label: 'Statement', count: c.invoices.length },
        { value: 'payments', label: 'Payments', count: payments.length },
        { value: 'logins', label: 'Portal logins', count: c.logins.length },
      ]} />

      <div className="tab-body">
        {tab === 'premises' && (c.tenants.length === 0 ? <Empty>No tenant records linked yet.</Empty> : (
          <div className="scroll">
            <table className="table stack">
              <thead><tr><th>Building</th><th>Offices</th><th>Lease</th><th className="num">Rent</th><th className="num">Outstanding</th><th>Deposit</th><th>Status</th><th /></tr></thead>
              <tbody>
                {c.tenants.map((x) => (
                  <tr key={x.id}>
                    <td><Link to={`/tenants/${x.id}`}><strong>{x.building?.name}</strong></Link></td>
                    <td>{x.lease?.offices?.map((o) => o.unit_no).join(', ') || '—'}</td>
                    <td className="nowrap">{x.lease ? `${fmtDate(x.lease.start_date)} → ${fmtDate(x.lease.move_out_date || x.lease.end_date)}` : '—'}</td>
                    <td className="num">{x.current_rent != null && x.status !== 'vacated' ? inr(x.current_rent) : '—'}</td>
                    <td className={`num ${x.outstanding > 0 ? 'bad' : ''}`}>{inr(x.outstanding)}</td>
                    <td>{x.deposit ? <>{inr(x.deposit.amount)} <Badge status={x.deposit.status} /></> : '—'}</td>
                    <td><Badge status={x.status} /></td>
                    <td className="row-actions">{can.property && <button className="btn small ghost" onClick={() => unlink(x.id)}>Unlink</button>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ))}

        {tab === 'statement' && (
          <>
            <p className="muted small">Every invoice across all premises. Each building issues its own GST invoices.</p>
            <InvoiceTable rows={c.invoices.map((i) => ({ ...i, tenant: { name: i.building?.name } }))} onChanged={reload} showTenant={false} />
          </>
        )}

        {tab === 'payments' && (payments.length === 0 ? <Empty>No payments yet.</Empty> : (
          <table className="table stack">
            <thead><tr><th>Date</th><th>Building</th><th>Invoice</th><th>Mode</th><th>Reference</th><th className="num">Amount</th><th className="num">TDS</th></tr></thead>
            <tbody>
              {payments.map((p) => <tr key={p.id}><td>{fmtDate(p.paid_on)}</td><td>{p.building}</td><td>{p.invoice_no}</td><td>{p.mode}</td><td>{p.reference || '—'}</td><td className="num">{inr(p.amount)}</td><td className="num">{inr(p.tds_amount)}</td></tr>)}
            </tbody>
          </table>
        ))}

        {tab === 'logins' && (
          <>
            <p className="muted">A <strong>company login</strong> sees every premises of {c.name} in one portal. A premises login sees only that building.</p>
            {c.logins.length === 0 ? <Empty>No portal logins yet.</Empty> : (
              <table className="table stack">
                <thead><tr><th>Name</th><th>Email</th><th>Sees</th><th>Last sign-in</th><th>Status</th></tr></thead>
                <tbody>
                  {[...companyLogins, ...tenantLogins].map((u) => (
                    <tr key={u.id}>
                      <td>{u.name}</td><td>{u.email}</td>
                      <td>{u.company_id ? 'All premises' : c.tenants.find((x) => x.id === u.tenant_id)?.building?.name || 'One premises'}</td>
                      <td>{u.last_login_at ? fmtDate(u.last_login_at) : 'Never'}</td>
                      <td><Badge status={u.is_active ? 'active' : 'inactive'} /></td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
            {can.admin && <button className="btn primary" onClick={() => setLogin({ role: 'tenant', company_id: c.id, name: c.contact_person || '', email: c.email || '' })}>+ Company portal login</button>}
          </>
        )}
      </div>

      {editing && <FormModal title="Edit company" fields={companyFields} initial={c} onClose={() => setEditing(false)} onSubmit={async (v) => { await api.put(`/companies/${c.id}`, v); toast('Company saved.'); reload(); }} />}
      {linking && <LinkTenants company={c} onClose={() => setLinking(false)} onSaved={reload} />}
      {login && <LoginForm initial={login} onClose={() => setLogin(null)} onSaved={reload} />}
      {deleting && <Confirm text={`Delete ${c.name}?`} onClose={() => setDeleting(false)} onYes={async () => { await api.delete(`/companies/${c.id}`); nav('/companies'); }} />}
    </>
  );
}

function LinkTenants({ company, onClose, onSaved }) {
  const toast = useToast();
  const { data: tenants } = useLoad(() => api.get('/tenants').then((r) => r.data), []);
  const options = (tenants || []).filter((t) => t.company_id !== company.id)
    .map((t) => ({ value: t.id, label: `${t.name} — ${t.building?.name}${t.company ? ` (in ${t.company.name})` : ''}${t.status === 'vacated' ? ' · vacated' : ''}` }));
  return (
    <FormModal title={`Link tenant records to ${company.name}`} initial={{ tenant_ids: [] }}
      fields={[{ name: 'tenant_ids', label: 'Tenant records (one per building)', type: 'multiselect', required: true, options, emptyText: tenants ? 'No other tenant records.' : 'Loading…' }]}
      onClose={onClose}
      onSubmit={async (v) => {
        if (!v.tenant_ids?.length) throw new Error('Choose at least one tenant record.');
        await api.post(`/companies/${company.id}/tenants`, { tenant_ids: v.tenant_ids });
        toast('Linked.');
        onSaved();
      }} />
  );
}
