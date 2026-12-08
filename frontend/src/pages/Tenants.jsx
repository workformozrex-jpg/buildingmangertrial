import { useState } from 'react';
import api from '../api';
import { useAuth } from '../auth';
import TenantForm from '../components/TenantForm';
import { Loading, Modal, PageHead, useLoad } from '../components/ui';
import { TenantList } from './BuildingDetail';

export default function Tenants() {
  const { can } = useAuth();
  const [filters, setFilters] = useState({ building_id: '', status: 'active', search: '' });
  const [pendingOnly, setPendingOnly] = useState(false);
  const [adding, setAdding] = useState(false);
  const [pickBuilding, setPickBuilding] = useState('');
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  const { data, loading, reload } = useLoad(() => api.get('/tenants', { params: filters }).then((r) => r.data), [JSON.stringify(filters)]);
  const setF = (k, v) => setFilters((f) => ({ ...f, [k]: v }));

  return (
    <>
      <PageHead title="Tenants" sub="All tenants across your buildings.">
        {can.property && <button className="btn primary" onClick={() => setAdding(true)}>+ Add tenant</button>}
      </PageHead>
      <div className="filters">
        <select value={filters.building_id} onChange={(e) => setF('building_id', e.target.value)} aria-label="Building">
          <option value="">All buildings</option>
          {(buildings || []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
        </select>
        <select value={filters.status} onChange={(e) => setF('status', e.target.value)} aria-label="Status">
          <option value="">All statuses</option>
          <option value="active">Active</option>
          <option value="notice">Notice period</option>
          <option value="vacated">Vacated</option>
        </select>
        <input placeholder="Search name or phone…" value={filters.search} onChange={(e) => setF('search', e.target.value)} />
        <label className="check small"><input type="checkbox" checked={pendingOnly} onChange={(e) => setPendingOnly(e.target.checked)} /> Rent agreement not uploaded{data ? ` (${data.filter((t) => t.status !== 'vacated' && !t.agreement_uploaded).length})` : ''}</label>
      </div>
      {loading && !data ? <Loading /> : <TenantList rows={pendingOnly ? data.filter((t) => t.status !== 'vacated' && !t.agreement_uploaded) : data} showBuilding />}

      {adding && !pickBuilding && (
        <Modal title="Which building?" onClose={() => setAdding(false)}>
          <div className="pick-list">
            {(buildings || []).map((b) => <button key={b.id} className="btn block" onClick={() => setPickBuilding(String(b.id))}>{b.name}</button>)}
          </div>
        </Modal>
      )}
      {adding && pickBuilding && (
        <TenantForm buildingId={Number(pickBuilding)} onClose={() => { setAdding(false); setPickBuilding(''); }} onSaved={reload} />
      )}
    </>
  );
}
