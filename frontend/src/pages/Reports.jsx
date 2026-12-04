import { useState } from 'react';
import api, { downloadFile, errorMessage } from '../api';
import { Card, Empty, Loading, PageHead, useLoad, useToast } from '../components/ui';
import { inr, today } from '../utils';

/** Current financial year: 1 April – 31 March. */
function fy(offset = 0) {
  const [y, m] = today().split('-').map(Number);
  const start = (m >= 4 ? y : y - 1) + offset;
  return { from: `${start}-04-01`, to: `${start + 1}-03-31`, label: `FY ${start}-${String(start + 1).slice(-2)}` };
}

/** GST summary and CSV downloads for the CA / accountant. */
export default function Reports() {
  const toast = useToast();
  const [f, setF] = useState({ from: fy().from, to: fy().to, building_id: '' });
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  const params = { from: f.from, to: f.to, building_id: f.building_id || undefined };
  const { data, loading, error } = useLoad(() => api.get('/reports/gst-summary', { params }).then((r) => r.data), [f.from, f.to, f.building_id]);

  async function csv(kind) {
    const q = new URLSearchParams(Object.entries(params).filter(([, v]) => v)).toString();
    try {
      await downloadFile(`/reports/${kind}.csv?${q}`, `${kind}-${f.from}-to-${f.to}.csv`);
    } catch (e) {
      toast(errorMessage(e), 'bad');
    }
  }

  const t = data?.totals;
  return (
    <>
      <PageHead title="Reports" sub="GST summary and account downloads for your CA. CSV files open in Excel and import into Tally." />
      <div className="filters">
        <div className="seg">
          {[fy(0), fy(-1)].map((x) => (
            <button key={x.label} className={f.from === x.from && f.to === x.to ? 'on' : ''} onClick={() => setF((o) => ({ ...o, from: x.from, to: x.to }))}>{x.label}</button>
          ))}
        </div>
        <label className="small">From <input type="date" value={f.from} onChange={(e) => setF((o) => ({ ...o, from: e.target.value }))} /></label>
        <label className="small">To <input type="date" value={f.to} onChange={(e) => setF((o) => ({ ...o, to: e.target.value }))} /></label>
        <select value={f.building_id} onChange={(e) => setF((o) => ({ ...o, building_id: e.target.value }))} aria-label="Building">
          <option value="">All buildings</option>
          {(buildings || []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
        </select>
      </div>

      <section className="panel">
        <h2>Download for the CA</h2>
        <div className="actions">
          <button className="btn primary" onClick={() => csv('invoices')}>Sales register (invoices) CSV</button>
          <button className="btn" onClick={() => csv('payments')}>Receipts & TDS CSV</button>
          <button className="btn" onClick={() => csv('expenses')}>Expenses CSV</button>
        </div>
      </section>

      {error && <div className="form-error">{error}</div>}
      {loading && !data ? <Loading /> : data && (
        <>
          <div className="cards">
            <Card title="Taxable value" value={inr(t.taxable)} />
            <Card title="CGST" value={inr(t.cgst)} />
            <Card title="SGST" value={inr(t.sgst)} />
            <Card title="IGST" value={inr(t.igst)} />
            <Card title="Invoiced (incl. GST)" value={inr(t.invoiced)} />
            <Card title="Collected" value={inr(t.collected)} sub={`+ TDS deducted by tenants ${inr(t.tds)}`} />
            <Card title="Expenses" value={inr(t.expenses)} sub={`GST paid on expenses ${inr(t.expense_gst)}`} />
          </div>

          <section className="panel">
            <h2>GST by month (by invoice date)</h2>
            {data.months.length === 0 ? <Empty>No invoices in this period.</Empty> : (
              <div className="scroll">
                <table className="table stack">
                  <thead><tr><th>Month</th><th className="num">Invoices</th><th className="num">Taxable</th><th className="num">Non-GST (electricity)</th><th className="num">CGST</th><th className="num">SGST</th><th className="num">IGST</th><th className="num">Total</th></tr></thead>
                  <tbody>
                    {data.months.map((m) => (
                      <tr key={m.month}><td>{m.month}</td><td className="num">{m.invoices}</td><td className="num">{inr(m.taxable, 2)}</td><td className="num">{inr(m.exempt, 2)}</td><td className="num">{inr(m.cgst, 2)}</td><td className="num">{inr(m.sgst, 2)}</td><td className="num">{inr(m.igst, 2)}</td><td className="num">{inr(m.total)}</td></tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
            <p className="muted small">Draft and cancelled invoices are left out. Check figures against your GST returns with your CA before filing.</p>
          </section>
        </>
      )}
    </>
  );
}
