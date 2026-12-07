import { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import { BalanceText, ENTRY_LABEL, PartnerEntryModal } from './money';
import { Card, Confirm, Empty, FormModal, Loading, Modal, useLoad, useToast } from './ui';
import { fmtDate, inr, today } from '../utils';

const accountFields = [
  { name: 'name', label: 'Account name', required: true, placeholder: 'e.g. Sky Tower current a/c' },
  { name: 'bank_name', label: 'Bank', half: true },
  { name: 'account_no', label: 'Account no.', half: true },
  { name: 'ifsc', label: 'IFSC', half: true },
  { name: 'opening_balance', label: 'Opening balance (₹)', type: 'number', half: true },
  { name: 'opening_date', label: 'Opening balance as on', type: 'date', half: true },
  { name: 'is_default', type: 'checkbox', checkLabel: 'Default account (rent goes here unless you pick otherwise)' },
];

/** A building's partners and shares, bank accounts, cash ledger and profit splits. */
export default function BuildingLedger({ building }) {
  const { can } = useAuth();
  const toast = useToast();
  const [range, setRange] = useState({ from: '', to: '' });
  const [modal, setModal] = useState(null); // shares | account | entry | profit
  const [deleting, setDeleting] = useState(null);
  const { data, loading, error, reload } = useLoad(
    () => api.get(`/buildings/${building.id}/ledger`, { params: { from: range.from || undefined, to: range.to || undefined } }).then((r) => r.data),
    [building.id, range.from, range.to],
  );
  const { data: allPartners } = useLoad(() => (can.admin ? api.get('/partners').then((r) => r.data) : Promise.resolve([])), [can.admin]);
  const edit = can.correct; // admin + accountant record money

  if (loading && !data) return <Loading />;
  if (error) return <div className="form-error">{error}</div>;

  const shareTotal = data.partners.reduce((s, p) => s + p.share_pct, 0);
  const bankTotal = data.accounts.reduce((s, a) => s + a.balance, 0);
  const undistributed = data.all_time.income - data.all_time.expenses - data.all_time.distributed;
  const p = data.period;

  async function del() {
    try {
      if (deleting.kind === 'account') await api.delete(`/bank-accounts/${deleting.id}`);
      if (deleting.kind === 'entry') await api.delete(`/partner-entries/${deleting.id}`);
      if (deleting.kind === 'run') await api.delete(`/profit-runs/${deleting.id}`);
      toast('Deleted.');
      reload();
    } catch (e) { toast(errorMessage(e), 'bad'); }
  }

  return (
    <div className="ledger">
      <div className="cards">
        <Card title="Rent received" value={inr(p.income)} sub={range.from || range.to ? 'in the period' : 'all time'} />
        <Card title="Expenses paid" value={inr(p.expenses)} sub="incl. GST on bills" />
        <Card title="Net profit" value={inr(p.net)} tone={p.net < 0 ? 'bad' : 'good'} />
        <Card title="Not yet split" value={inr(undistributed)} sub={data.last_profit_run_to ? `split up to ${fmtDate(data.last_profit_run_to)}` : 'no profit split yet'} />
        <Card title="In bank accounts" value={inr(bankTotal)} sub={`${data.accounts.length} account${data.accounts.length === 1 ? '' : 's'}`} />
      </div>

      <div className="grid-2">
        <section className="panel">
          <div className="panel-head">
            <h3>Partners</h3>
            {can.admin && <button className="btn small" onClick={() => setModal('shares')}>Edit partners & shares</button>}
          </div>
          {data.partners.length === 0 ? <Empty>No partners yet.{can.admin ? ' Add the partners and their shares.' : ''}</Empty> : (
            <div className="scroll"><table className="table">
              <thead><tr><th>Partner</th><th className="num">Share</th><th className="num">Took rent</th><th className="num">Paid expenses</th><th>Balance</th></tr></thead>
              <tbody>
                {data.partners.map((x) => (
                  <tr key={x.id}>
                    <td><Link to={`/partners/${x.id}?building=${building.id}`}><strong>{x.name}</strong></Link></td>
                    <td className="num">{x.share_pct}%</td>
                    <td className="num">{inr(x.rent_taken)}</td>
                    <td className="num">{inr(x.expenses_paid)}</td>
                    <td><BalanceText value={x.balance} /></td>
                  </tr>
                ))}
              </tbody>
            </table></div>
          )}
          {data.partners.length > 0 && Math.abs(shareTotal - 100) > 0.001 && <div className="form-error">Shares add up to {shareTotal}%. Make them add up to 100% before splitting profit.</div>}
        </section>

        <section className="panel">
          <div className="panel-head">
            <h3>Company bank accounts</h3>
            {can.admin && <button className="btn small" onClick={() => setModal({ account: {} })}>+ Add account</button>}
          </div>
          {data.accounts.length === 0 ? <Empty>No bank account yet. Rent that a partner does not take goes into the building's account.</Empty> : (
            <table className="table">
              <thead><tr><th>Account</th><th className="num">Balance</th><th /></tr></thead>
              <tbody>
                {data.accounts.map((a) => (
                  <tr key={a.id}>
                    <td><strong>{a.name}</strong>{a.is_default && <span className="badge small">Default</span>}
                      <div className="muted small">{[a.bank_name, a.account_no, a.ifsc].filter(Boolean).join(' · ')}</div></td>
                    <td className="num">{inr(a.balance)}</td>
                    <td className="row-actions">
                      {can.admin && <button className="btn small ghost" onClick={() => setModal({ account: a })}>Edit</button>}
                      {can.admin && <button className="btn small ghost danger-text" onClick={() => setDeleting({ kind: 'account', id: a.id, text: `Delete account "${a.name}"?` })}>Delete</button>}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
          {Math.abs(data.unassigned) >= 1 && <p className="muted small">{inr(data.unassigned)} of older rent and expenses has no account or partner set.</p>}
        </section>
      </div>

      <div className="filters">
        <strong>Building ledger</strong>
        <label className="small">From <input type="date" value={range.from} onChange={(e) => setRange((r) => ({ ...r, from: e.target.value }))} /></label>
        <label className="small">To <input type="date" value={range.to} onChange={(e) => setRange((r) => ({ ...r, to: e.target.value }))} /></label>
        {(range.from || range.to) && <button className="btn small ghost" onClick={() => setRange({ from: '', to: '' })}>All dates</button>}
        <span className="spacer" />
        {edit && data.partners.length > 0 && <button className="btn" onClick={() => setModal('entry')}>+ Partner payout / paid in</button>}
        {edit && data.partners.length > 0 && <button className="btn primary" onClick={() => setModal('profit')}>Split profit</button>}
      </div>

      {data.rows.length === 0 ? <Empty>Nothing recorded {range.from || range.to ? 'in these dates' : 'yet'}.</Empty> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Date</th><th>Type</th><th>Details</th><th>Bank / partner</th><th className="num">Money in</th><th className="num">Money out</th><th /></tr></thead>
            <tbody>
              {data.rows.map((r) => (
                <tr key={`${r.ref_type}-${r.ref_id}`}>
                  <td className="nowrap">{fmtDate(r.date)}</td>
                  <td><span className={`kind kind-${r.kind}`}>{ENTRY_LABEL[r.kind]}</span></td>
                  <td>{r.description}</td>
                  <td>{r.via}</td>
                  <td className="num good">{r.in ? inr(r.in) : ''}</td>
                  <td className="num bad">{r.out ? inr(r.out) : ''}</td>
                  <td className="row-actions">
                    {edit && r.ref_type === 'entry' && <button className="btn small ghost danger-text" onClick={() => setDeleting({ kind: 'entry', id: r.ref_id, text: 'Delete this partner entry?' })}>Delete</button>}
                  </td>
                </tr>
              ))}
            </tbody>
            <tfoot><tr><td colSpan={4}><strong>Total</strong></td><td className="num"><strong>{inr(data.rows.reduce((s, r) => s + r.in, 0))}</strong></td><td className="num"><strong>{inr(data.rows.reduce((s, r) => s + r.out, 0))}</strong></td><td /></tr></tfoot>
          </table>
        </div>
      )}

      <h3 className="mt">Profit splits</h3>
      {data.profit_runs.length === 0 ? <Empty>No profit split yet. Use "Split profit" at the end of a month, quarter or year.</Empty> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Period</th><th className="num">Rent received</th><th className="num">Expenses</th><th className="num">Profit split</th><th>Partners</th><th /></tr></thead>
            <tbody>
              {data.profit_runs.map((r) => (
                <tr key={r.id}>
                  <td className="nowrap">{fmtDate(r.period_from)} → {fmtDate(r.period_to)}{r.notes && <div className="muted small">{r.notes}</div>}</td>
                  <td className="num">{inr(r.income)}</td>
                  <td className="num">{inr(r.expenses)}</td>
                  <td className={`num ${Number(r.profit) < 0 ? 'bad' : ''}`}><strong>{inr(r.profit)}</strong></td>
                  <td>{r.entries.map((e) => <div key={e.id} className="small">{e.partner?.name}: {inr(e.amount)}</div>)}</td>
                  <td className="row-actions">{edit && <button className="btn small ghost danger-text" onClick={() => setDeleting({ kind: 'run', id: r.id, text: `Delete the profit split for ${fmtDate(r.period_from)} – ${fmtDate(r.period_to)}? The partner shares come off their ledgers.` })}>Delete</button>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {modal === 'shares' && allPartners && <SharesModal building={building} current={data.partners} allPartners={allPartners} onClose={() => setModal(null)} onSaved={reload} />}
      {modal?.account && (
        <FormModal title={modal.account.id ? 'Edit bank account' : 'Add bank account'} fields={accountFields}
          initial={{ opening_balance: 0, is_default: data.accounts.length === 0, ...modal.account }}
          onClose={() => setModal(null)}
          onSubmit={async (v) => {
            const body = { name: v.name, bank_name: v.bank_name, account_no: v.account_no, ifsc: v.ifsc, opening_balance: v.opening_balance || 0, opening_date: v.opening_date || null, is_default: !!v.is_default };
            if (modal.account.id) await api.put(`/bank-accounts/${modal.account.id}`, body); else await api.post(`/buildings/${building.id}/bank-accounts`, body);
            toast('Bank account saved.');
            reload();
          }} />
      )}
      {modal === 'entry' && <PartnerEntryModal building={building} partners={data.partners} accounts={data.accounts} onClose={() => setModal(null)} onSaved={reload} />}
      {modal === 'profit' && <ProfitModal building={building} lastTo={data.last_profit_run_to} onClose={() => setModal(null)} onSaved={reload} />}
      {deleting && <Confirm text={deleting.text} onClose={() => setDeleting(null)} onYes={del} />}
    </div>
  );
}

/** Choose the partners of a building and their shares (must total 100%). */
function SharesModal({ building, current, allPartners, onClose, onSaved }) {
  const toast = useToast();
  const [rows, setRows] = useState(current.length ? current.map((p) => ({ partner_id: p.id, share_pct: p.share_pct })) : [{ partner_id: '', share_pct: '' }]);
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const total = rows.reduce((s, r) => s + Number(r.share_pct || 0), 0);
  const setRow = (i, k, v) => setRows((rs) => rs.map((r, j) => (j === i ? { ...r, [k]: v } : r)));

  async function save(e) {
    e.preventDefault();
    setBusy(true);
    setErr('');
    try {
      const partners = rows.filter((r) => r.partner_id).map((r) => ({ partner_id: Number(r.partner_id), share_pct: Number(r.share_pct) }));
      await api.put(`/buildings/${building.id}/partners`, { partners });
      toast('Partners saved.');
      onSaved();
      onClose();
    } catch (ex) { setErr(errorMessage(ex)); } finally { setBusy(false); }
  }

  return (
    <Modal title={`Partners of ${building.name}`} onClose={onClose}>
      <form className="form" onSubmit={save}>
        {allPartners.length === 0 && <p className="muted">No partner profiles yet. <Link to="/partners">Add partners first</Link>.</p>}
        {rows.map((r, i) => (
          <div key={i} className="share-row">
            <select value={r.partner_id} onChange={(e) => setRow(i, 'partner_id', e.target.value)} aria-label="Partner" required>
              <option value="">Choose partner…</option>
              {allPartners.map((p) => <option key={p.id} value={p.id} disabled={rows.some((x, j) => j !== i && String(x.partner_id) === String(p.id))}>{p.name}</option>)}
            </select>
            <input type="number" step="any" min="0.001" max="100" value={r.share_pct} onChange={(e) => setRow(i, 'share_pct', e.target.value)} aria-label="Share %" required placeholder="Share" />
            <span>%</span>
            <button type="button" className="btn small ghost danger-text" onClick={() => setRows((rs) => rs.filter((_, j) => j !== i))}>Remove</button>
          </div>
        ))}
        <button type="button" className="btn small" onClick={() => setRows((rs) => [...rs, { partner_id: '', share_pct: '' }])}>+ Add partner</button>
        <p className={Math.abs(total - 100) > 0.001 && rows.length ? 'bad' : 'good'}>Total: {Math.round(total * 1000) / 1000}% {Math.abs(total - 100) > 0.001 && rows.length ? '— must be 100%' : ''}</p>
        {err && <div className="form-error">{err}</div>}
        <div className="form-actions">
          <button type="button" className="btn ghost" onClick={onClose}>Cancel</button>
          <button className="btn primary" disabled={busy}>{busy ? 'Saving…' : 'Save partners'}</button>
        </div>
      </form>
    </Modal>
  );
}

/** Work out a period's profit and split it between the partners by share. */
function ProfitModal({ building, lastTo, onClose, onSaved }) {
  const toast = useToast();
  const startDefault = lastTo ? addDay(lastTo) : `${today().slice(0, 7)}-01`;
  const [v, setV] = useState({ period_from: startDefault, period_to: today(), profit: '', notes: '' });
  const [edited, setEdited] = useState(false);
  const [err, setErr] = useState('');
  const [busy, setBusy] = useState(false);
  const ok = v.period_from && v.period_to && v.period_from <= v.period_to;
  const { data: pv } = useLoad(
    () => (ok ? api.get(`/buildings/${building.id}/profit-preview`, { params: { from: v.period_from, to: v.period_to } }).then((r) => r.data) : Promise.resolve(null)),
    [v.period_from, v.period_to],
  );
  const amount = edited ? Number(v.profit || 0) : pv?.profit ?? 0;
  const split = pv ? splitBy(pv.split, amount) : [];

  async function save(e) {
    e.preventDefault();
    setBusy(true);
    setErr('');
    try {
      await api.post(`/buildings/${building.id}/profit-runs`, { period_from: v.period_from, period_to: v.period_to, profit: amount, notes: v.notes || null });
      toast('Profit split and added to the partner ledgers.');
      onSaved();
      onClose();
    } catch (ex) { setErr(errorMessage(ex)); } finally { setBusy(false); }
  }

  return (
    <Modal title={`Split profit — ${building.name}`} onClose={onClose}>
      <form className="form" onSubmit={save}>
        <div className="field half"><label htmlFor="pf">From</label><input id="pf" type="date" required value={v.period_from} onChange={(e) => setV({ ...v, period_from: e.target.value })} /></div>
        <div className="field half"><label htmlFor="pt">To</label><input id="pt" type="date" required value={v.period_to} onChange={(e) => setV({ ...v, period_to: e.target.value })} /></div>
        {pv && (
          <div className="calc">
            <div><span>Rent received</span><span>{inr(pv.income)}</span></div>
            <div><span>Expenses paid</span><span>− {inr(pv.expenses)}</span></div>
            <div className="total"><span>Profit</span><span>{inr(pv.profit)}</span></div>
            <p className="muted small">Rent received includes the GST you collected. If GST or other costs are not entered as expenses yet, change the amount below.</p>
          </div>
        )}
        <div className="field">
          <label htmlFor="pa">Amount to split (₹)<span className="req"> *</span></label>
          <input id="pa" type="number" step="any" required value={edited ? v.profit : (pv?.profit ?? '')} onChange={(e) => { setEdited(true); setV({ ...v, profit: e.target.value }); }} />
          <div className="help">A minus amount splits a loss.</div>
        </div>
        {split.length > 0 && (
          <table className="table">
            <thead><tr><th>Partner</th><th className="num">Share</th><th className="num">Gets</th></tr></thead>
            <tbody>{split.map((s) => <tr key={s.partner_id}><td>{s.name}</td><td className="num">{s.share_pct}%</td><td className="num">{inr(s.amount, 2)}</td></tr>)}</tbody>
          </table>
        )}
        <div className="field"><label htmlFor="pn">Note</label><input id="pn" value={v.notes} onChange={(e) => setV({ ...v, notes: e.target.value })} placeholder="e.g. Q3 FY 2026-27" /></div>
        {pv?.overlap && <div className="form-error">Profit for {fmtDate(pv.overlap.from)} – {fmtDate(pv.overlap.to)} is already split. Choose dates after that.</div>}
        {pv && Math.abs(pv.shares_total - 100) > 0.001 && <div className="form-error">Partner shares add up to {pv.shares_total}%. Fix the shares first.</div>}
        {err && <div className="form-error">{err}</div>}
        <div className="form-actions">
          <button type="button" className="btn ghost" onClick={onClose}>Cancel</button>
          <button className="btn primary" disabled={busy || !pv || pv.overlap || Math.abs(pv.shares_total - 100) > 0.001}>{busy ? 'Saving…' : 'Split and post to ledgers'}</button>
        </div>
      </form>
    </Modal>
  );
}

function addDay(d) {
  const x = new Date(`${d}T00:00:00`);
  x.setDate(x.getDate() + 1);
  return `${x.getFullYear()}-${String(x.getMonth() + 1).padStart(2, '0')}-${String(x.getDate()).padStart(2, '0')}`;
}

/** Same rule as the server: shares rounded to paise, last partner gets the remainder. */
function splitBy(parts, amount) {
  let left = Math.round(amount * 100) / 100;
  return parts.map((p, i) => {
    const a = i === parts.length - 1 ? left : Math.round(amount * p.share_pct) / 100;
    left = Math.round((left - a) * 100) / 100;
    return { ...p, amount: a };
  });
}
