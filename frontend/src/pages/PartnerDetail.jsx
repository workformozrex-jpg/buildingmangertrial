import { useState } from 'react';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import { BalanceText, ENTRY_LABEL, PartnerEntryModal } from '../components/money';
import { Card, Confirm, Empty, FormModal, Loading, PageHead, useLoad, useToast } from '../components/ui';
import { fmtDate, inr } from '../utils';
import { partnerFields } from './Partners';

/** One partner: profile, share in each building, and their ledger with a running balance. */
export default function PartnerDetail() {
  const { id } = useParams();
  const [sp, setSp] = useSearchParams();
  const building = sp.get('building') || '';
  const { can } = useAuth();
  const toast = useToast();
  const nav = useNavigate();
  const [editing, setEditing] = useState(false);
  const [deleting, setDeleting] = useState(null);
  const [entry, setEntry] = useState(null);
  const { data: p, loading, error, reload } = useLoad(() => api.get(`/partners/${id}`, { params: { building_id: building || undefined } }).then((r) => r.data), [id, building]);
  const entryBuilding = entry ? p.buildings.find((b) => String(b.id) === String(entry)) : null;
  const { data: sources } = useLoad(() => (entryBuilding ? api.get(`/buildings/${entryBuilding.id}/money-sources`).then((r) => r.data) : Promise.resolve(null)), [entryBuilding?.id]);

  if (loading && !p) return <Loading />;
  if (error) return <div className="form-error">{error}</div>;

  const t = building ? p.buildings.find((b) => String(b.id) === building) || p.totals : p.totals;

  async function del() {
    try {
      if (deleting === 'partner') { await api.delete(`/partners/${p.id}`); toast('Partner deleted.'); nav('/partners'); return; }
      await api.delete(`/partner-entries/${deleting}`);
      toast('Entry deleted.');
      reload();
    } catch (e) { toast(errorMessage(e), 'bad'); }
  }

  return (
    <>
      <div className="crumbs"><Link to="/partners">Partners</Link> / {p.name}</div>
      <PageHead title={p.name} sub={[p.phone, p.email, p.pan && `PAN ${p.pan}`].filter(Boolean).join(' · ') || 'Partner'}>
        {can.correct && (building || p.buildings.length === 1) && <button className="btn primary" onClick={() => setEntry(building || p.buildings[0].id)}>+ Payout / paid in</button>}
        {can.admin && <button className="btn" onClick={() => setEditing(true)}>Edit profile</button>}
        {can.admin && <button className="btn ghost danger-text" onClick={() => setDeleting('partner')}>Delete</button>}
      </PageHead>

      <div className="cards">
        <Card title={building ? 'Balance in this building' : 'Overall balance'} value={<BalanceText value={t.balance} />} />
        <Card title="Rent they took" value={inr(t.rent_taken)} />
        <Card title="Expenses they paid" value={inr(t.expenses_paid)} />
        <Card title="Profit share" value={inr(t.profit_share)} />
        <Card title="Payouts received" value={inr(t.payouts)} sub={t.paid_in ? `Paid in ${inr(t.paid_in)}` : ''} />
      </div>

      <section className="panel">
        <div className="panel-head"><h3>Share in buildings</h3></div>
        {p.buildings.length === 0 ? <Empty>Not a partner in any building yet. Set shares on a building's Partners & ledger tab.</Empty> : (
          <table className="table stack">
            <thead><tr><th>Building</th><th className="num">Share</th><th className="num">Took rent</th><th className="num">Paid expenses</th><th className="num">Profit share</th><th className="num">Payouts</th><th>Balance</th><th /></tr></thead>
            <tbody>
              {p.buildings.map((b) => (
                <tr key={b.id}>
                  <td><Link to={`/buildings/${b.id}?tab=ledger`}><strong>{b.name}</strong></Link></td>
                  <td className="num">{b.share_pct}%</td>
                  <td className="num">{inr(b.rent_taken)}</td>
                  <td className="num">{inr(b.expenses_paid)}</td>
                  <td className="num">{inr(b.profit_share)}</td>
                  <td className="num">{inr(b.payouts)}</td>
                  <td><BalanceText value={b.balance} /></td>
                  <td className="row-actions">{can.correct && <button className="btn small ghost" onClick={() => setEntry(b.id)}>Payout / paid in</button>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </section>

      <div className="filters">
        <strong>Ledger</strong>
        <select value={building} onChange={(e) => setSp(e.target.value ? { building: e.target.value } : {})} aria-label="Building">
          <option value="">All buildings</option>
          {p.buildings.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
        </select>
        <span className="muted small">Credit = the building owes the partner more. Debit = the partner holds building money.</span>
      </div>
      {p.ledger.length === 0 ? <Empty>No entries yet.</Empty> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Date</th>{!building && <th>Building</th>}<th>Type</th><th>Details</th><th className="num">Debit</th><th className="num">Credit</th><th className="num">Balance</th><th /></tr></thead>
            <tbody>
              {[...p.ledger].reverse().map((r) => (
                <tr key={`${r.ref_type}-${r.ref_id}`}>
                  <td className="nowrap">{fmtDate(r.date)}</td>
                  {!building && <td>{r.building}</td>}
                  <td><span className={`kind kind-${r.kind}`}>{ENTRY_LABEL[r.kind]}</span></td>
                  <td>{r.description}</td>
                  <td className="num">{r.debit ? inr(r.debit, 2) : ''}</td>
                  <td className="num">{r.credit ? inr(r.credit, 2) : ''}</td>
                  <td className={`num ${r.balance < 0 ? 'bad' : ''}`}>{inr(r.balance, 2)}</td>
                  <td className="row-actions">{can.correct && r.deletable && <button className="btn small ghost danger-text" onClick={() => setDeleting(r.ref_id)}>Delete</button>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {editing && (
        <FormModal title="Edit partner" fields={partnerFields} initial={p} wide onClose={() => setEditing(false)}
          onSubmit={async (v) => {
            await api.put(`/partners/${p.id}`, Object.fromEntries(partnerFields.filter((f) => f.name).map((f) => [f.name, v[f.name] ?? null])));
            toast('Partner saved.');
            reload();
          }} />
      )}
      {entry && sources && (
        <PartnerEntryModal building={entryBuilding} partners={[{ id: p.id, name: p.name }]} accounts={sources.accounts}
          initial={{ partner_id: p.id }} onClose={() => setEntry(null)} onSaved={reload} />
      )}
      {deleting && <Confirm text={deleting === 'partner' ? `Delete partner ${p.name}?` : 'Delete this entry?'} onClose={() => setDeleting(null)} onYes={del} />}
    </>
  );
}
