import { useState } from 'react';
import api from '../api';
import { useAuth } from '../auth';
import { InvoiceTable, NewInvoiceModal } from '../components/invoices';
import { Loading, PageHead, useLoad } from '../components/ui';
import { StatusFilter } from './BuildingDetail';

export default function Invoices() {
  const { can } = useAuth();
  const [filters, setFilters] = useState({ status: 'all', building_id: '', company_id: '', from: '', to: '', search: '', page: 1 });
  const { data: companies } = useLoad(() => api.get('/companies').then((r) => r.data), []);
  const [creating, setCreating] = useState(false);
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  const { data: tenants } = useLoad(() => api.get('/tenants', { params: { status: 'active' } }).then((r) => r.data), []);
  const { data, loading, reload } = useLoad(() => api.get('/invoices', { params: filters }).then((r) => r.data), [JSON.stringify(filters)]);
  const setF = (k, v) => setFilters((f) => ({ ...f, [k]: v, page: k === 'page' ? v : 1 }));

  return (
    <>
      <PageHead title="Invoices" sub="Rent invoices are created automatically on each lease's invoice day.">
        {can.money && <button className="btn" onClick={() => setCreating(true)}>+ One-off invoice</button>}
      </PageHead>
      <div className="filters">
        <StatusFilter value={filters.status} onChange={(v) => setF('status', v)} />
      </div>
      <div className="filters">
        <select value={filters.building_id} onChange={(e) => setF('building_id', e.target.value)} aria-label="Building">
          <option value="">All buildings</option>
          {(buildings || []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
        </select>
        <select value={filters.company_id} onChange={(e) => setF('company_id', e.target.value)} aria-label="Company">
          <option value="">All companies</option>
          {(companies || []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
        <label className="small">From <input type="date" value={filters.from} onChange={(e) => setF('from', e.target.value)} /></label>
        <label className="small">To <input type="date" value={filters.to} onChange={(e) => setF('to', e.target.value)} /></label>
        <input placeholder="Invoice no. or tenant…" value={filters.search} onChange={(e) => setF('search', e.target.value)} />
      </div>
      {loading && !data ? <Loading /> : data && (
        <>
          <InvoiceTable rows={data.data} onChanged={reload} />
          {data.last_page > 1 && (
            <div className="pager">
              <button className="btn small ghost" disabled={data.current_page <= 1} onClick={() => setF('page', data.current_page - 1)}>← Previous</button>
              <span>Page {data.current_page} of {data.last_page} · {data.total} invoices</span>
              <button className="btn small ghost" disabled={data.current_page >= data.last_page} onClick={() => setF('page', data.current_page + 1)}>Next →</button>
            </div>
          )}
        </>
      )}
      {creating && tenants && <NewInvoiceModal tenants={tenants} onClose={() => setCreating(false)} onSaved={reload} />}
    </>
  );
}
