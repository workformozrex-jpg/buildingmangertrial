import { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import { Badge, Card, Empty, Loading, PageHead, useLoad, useToast } from '../components/ui';
import { InvoiceTable } from '../components/invoices';
import { fmtDate, inr } from '../utils';

const GROUPS = [
  ['overdue', 'Overdue'],
  ['today', 'Due today'],
  ['next_7', 'Next 7 days'],
  ['next_30', 'Next 30 days'],
];

export default function Dashboard() {
  const { can } = useAuth();
  const toast = useToast();
  const [buildingId, setBuildingId] = useState('');
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  const { data, loading, error, reload } = useLoad(
    () => api.get('/dashboard', { params: { building_id: buildingId || undefined } }).then((r) => r.data),
    [buildingId],
  );

  async function runInvoices() {
    try {
      const { data: r } = await api.post('/invoices/generate');
      toast(`Invoices created: ${r.created.length}. Already invoiced: ${r.skipped}.${r.failed.length ? ` Failed: ${r.failed.length}` : ''}`, r.failed.length ? 'bad' : 'ok');
      reload();
    } catch (e) {
      toast(errorMessage(e), 'bad');
    }
  }

  async function remind(invoiceId) {
    try {
      const { data: r } = await api.post(`/invoices/${invoiceId}/remind`);
      toast(r.message, r.sent ? 'ok' : 'bad');
    } catch (e) {
      toast(errorMessage(e), 'bad');
    }
  }

  const c = data?.cards;
  const maxTrend = Math.max(1, ...(data?.collection_trend || []).map((t) => Math.max(t.invoiced, t.collected)));
  const maxTag = Math.max(1, ...(data?.maintenance_by_tag || []).map((t) => Number(t.total)));

  return (
    <>
      <PageHead title="Dashboard" sub="Unpaid invoices and the rent falling due next.">
        <select value={buildingId} onChange={(e) => setBuildingId(e.target.value)} aria-label="Building">
          <option value="">All buildings</option>
          {(buildings || []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
        </select>
        {can.correct && <button className="btn" onClick={runInvoices}>Run invoice generation now</button>}
      </PageHead>

      {error && <div className="form-error">{error}</div>}
      {loading && !data ? <Loading /> : data && (
        <>
          <div className="cards">
            <Card title="Outstanding" value={inr(c.outstanding)} sub={`${c.overdue_count} overdue · ${inr(c.overdue_amount)}`} tone={c.overdue_count ? 'bad' : ''} />
            <Card title="Due in next 7 days" value={inr(c.due_7_amount)} sub={`${c.due_7_count} tenants`} />
            <Card title="Collected this month" value={inr(c.collected_month)} sub={`of ${inr(c.invoiced_month)} invoiced${c.collection_pct != null ? ` · ${c.collection_pct}%` : ''}`} />
            <Card title="Occupancy" value={`${c.occupancy_pct}%`} sub={`${c.offices_occupied} occupied · ${c.offices_available} available · ${c.offices_in_process} in process`} />
            <Card title="Maintenance this month" value={inr(c.maintenance_month)} />
            <Card title="Security deposits held" value={inr(c.deposits_held)} />
            {c.agreements_pending > 0 && <Link to="/tenants" className="card-link"><Card title="Rent agreements pending" value={c.agreements_pending} sub="signed copy not uploaded" tone="warn" /></Link>}
            {c.expenses_pending > 0 && <Link to="/expenses" className="card-link"><Card title="Expenses to approve" value={c.expenses_pending} sub={can.admin ? "waiting for your approval" : "waiting for an admin"} tone="warn" /></Link>}
          </div>

          <div className="grid-2">
            <section className="panel">
              <h2>Upcoming rent dates</h2>
              {GROUPS.every(([k]) => !data.upcoming_rent[k].length) && <Empty>No rent due in the next 30 days.</Empty>}
              {GROUPS.map(([key, title]) => data.upcoming_rent[key].length > 0 && (
                <div key={key} className={`due-group g-${key}`}>
                  <h3>{title} <span className="count">{data.upcoming_rent[key].length}</span></h3>
                  <ul className="due-list">
                    {data.upcoming_rent[key].map((r, i) => (
                      <li key={`${r.tenant_id}-${r.due_date}-${i}`}>
                        <div>
                          <Link to={`/tenants/${r.tenant_id}`}><strong>{r.tenant}</strong></Link>
                          <div className="muted small">{r.building}{r.offices ? ` · ${r.offices}` : ''} · {r.phone}</div>
                        </div>
                        <div className="right">
                          <div className="num"><strong>{inr(r.amount)}</strong></div>
                          <div className="small">{fmtDate(r.due_date)} {r.days < 0 ? <span className="bad">({-r.days}d late)</span> : r.days > 0 ? <span className="muted">(in {r.days}d)</span> : null}</div>
                          <div className="small"><Badge status={r.invoice_status} /></div>
                        </div>
                        {can.money && r.invoice_id && r.invoice_status !== 'draft' && (
                          <button className="btn small ghost" onClick={() => remind(r.invoice_id)}>Send reminder</button>
                        )}
                      </li>
                    ))}
                  </ul>
                </div>
              ))}
            </section>

            <section className="panel">
              <h2>Collections, last 12 months</h2>
              <div className="legend"><span className="sw inv" /> Invoiced <span className="sw col" /> Collected</div>
              <div className="trend">
                {data.collection_trend.map((t) => (
                  <div key={t.month} className="trend-col" title={`${t.month}: invoiced ${inr(t.invoiced)}, collected ${inr(t.collected)}`}>
                    <div className="bars">
                      <div className="bar inv" style={{ height: `${(t.invoiced / maxTrend) * 100}%` }} />
                      <div className="bar col" style={{ height: `${(t.collected / maxTrend) * 100}%` }} />
                    </div>
                    <div className="tick">{t.month.split(' ')[0]}</div>
                  </div>
                ))}
              </div>

              <h2 className="mt">Maintenance by tag, {new Date().getFullYear()}</h2>
              {data.maintenance_by_tag.length === 0 ? <Empty>No expenses this year.</Empty> : (
                <div className="hbars">
                  {data.maintenance_by_tag.map((t) => (
                    <div key={t.name} className="hbar">
                      <span className="hb-label">{t.name}</span>
                      <span className="hb-track"><span style={{ width: `${(Number(t.total) / maxTag) * 100}%`, background: t.color }} /></span>
                      <span className="num">{inr(t.total)}</span>
                    </div>
                  ))}
                </div>
              )}
            </section>
          </div>

          <section className="panel">
            <div className="panel-head">
              <h2>Invoices</h2>
              <Link to="/invoices" className="btn small ghost">All invoices →</Link>
            </div>
            <InvoiceTable rows={data.recent_invoices} onChanged={reload} />
          </section>

          <div className="grid-2">
            <section className="panel">
              <h2>Leases ending in 90 days</h2>
              {data.leases_expiring.length === 0 ? <Empty>None.</Empty> : (
                <ul className="simple-list">
                  {data.leases_expiring.map((l) => (
                    <li key={l.id}>
                      <Link to={`/tenants/${l.tenant_id}`}>{l.tenant?.name}</Link>
                      <span className="muted small"> · {l.tenant?.building?.name} · {l.offices.map((o) => o.unit_no).join(', ')}</span>
                      <span className="right">{fmtDate(l.end_date)}</span>
                    </li>
                  ))}
                </ul>
              )}
            </section>
            <section className="panel">
              <h2>Expiring in 30 days</h2>
              {data.amc_expiring.length + data.documents_expiring.length === 0 ? <Empty>Nothing expiring.</Empty> : (
                <ul className="simple-list">
                  {data.amc_expiring.map((v) => (
                    <li key={`amc${v.id}`}>AMC · <Link to="/vendors">{v.name}</Link> <span className="muted small">({v.category})</span><span className="right">{fmtDate(v.amc_end)}</span></li>
                  ))}
                  {data.documents_expiring.map((d) => (
                    <li key={`doc${d.id}`}>Document · {d.original_name} <span className="muted small">({d.doc_type})</span><span className="right">{fmtDate(d.expiry_date)}</span></li>
                  ))}
                </ul>
              )}
            </section>
          </div>
        </>
      )}
    </>
  );
}
