import { useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import DocumentsPanel from '../components/DocumentsPanel';
import ExpensesPanel from '../components/ExpensesPanel';
import BuildingLedger from '../components/BuildingLedger';
import { buildingFieldsFor, officeFields } from '../components/forms';
import { InvoiceTable, NewInvoiceModal } from '../components/invoices';
import TenantForm from '../components/TenantForm';
import OfficePhotos from '../components/OfficePhotos';
import { Badge, Card, Confirm, Empty, FormModal, Loading, Modal, PageHead, Tabs, useLoad, useToast } from '../components/ui';
import { fmtDate, inr, label, opts } from '../utils';

export default function BuildingDetail() {
  const { id } = useParams();
  const { can } = useAuth();
  const toast = useToast();
  const [sp] = useSearchParams();
  const [tab, setTab] = useState(sp.get('tab') || 'offices');
  const [editing, setEditing] = useState(false);
  const { data: b, loading, error, reload } = useLoad(() => api.get(`/buildings/${id}`).then((r) => r.data), [id]);
  const { data: lessors } = useLoad(() => api.get('/lessors').then((r) => r.data).catch(() => []), []);

  if (loading && !b) return <Loading />;
  if (error) return <div className="form-error">{error}</div>;
  const s = b.summary;

  return (
    <>
      <div className="crumbs"><Link to="/buildings">Buildings</Link> / {b.name}</div>
      <PageHead title={b.name} sub={`${b.code} · ${b.address}, ${b.city}, ${b.state} ${b.pincode || ''}${b.lessor ? ` · Owned by ${b.lessor.name}` : ''}`}>
        {can.admin && <button className="btn" onClick={() => setEditing(true)}>Edit building</button>}
      </PageHead>

      <div className="cards">
        <Card title="Offices" value={s.total_offices} sub={`${Number(s.vacant_area).toLocaleString('en-IN')} sq ft vacant`} />
        <Card title="Available" value={s.available} tone="good" />
        <Card title="Occupied" value={s.occupied} sub={`${s.occupancy_pct}% occupancy`} />
        <Card title="In process" value={s.in_process} />
        <Card title="Rent roll" value={inr(s.rent_roll)} sub="per month" />
        <Card title="Outstanding" value={inr(s.outstanding)} tone={s.outstanding > 0 ? 'bad' : ''} />
        <Card title="Maintenance" value={inr(s.maintenance_month)} sub={`this month · ${inr(s.maintenance_year)} this year`} />
      </div>

      <Tabs value={tab} onChange={setTab} tabs={[
        { value: 'offices', label: 'Offices', count: s.total_offices },
        { value: 'tenants', label: 'Tenants' },
        { value: 'maintenance', label: 'Maintenance' },
        { value: 'invoices', label: 'Invoices' },
        { value: 'documents', label: 'Documents' },
        ...(can.sensitive ? [{ value: 'ledger', label: 'Partners & ledger' }] : []),
      ]} />

      <div className="tab-body">
        {tab === 'offices' && <OfficesTab buildingId={b.id} onChanged={reload} />}
        {tab === 'tenants' && <TenantsTab buildingId={b.id} onChanged={reload} />}
        {tab === 'maintenance' && <ExpensesPanel buildingId={b.id} />}
        {tab === 'invoices' && <BuildingInvoices buildingId={b.id} />}
        {tab === 'documents' && <BuildingDocs building={b} />}
        {tab === 'ledger' && can.sensitive && <BuildingLedger building={b} />}
      </div>

      {editing && (
        <FormModal title="Edit building" fields={buildingFieldsFor(lessors)} initial={b} wide
          onSubmit={async (v) => { await api.put(`/buildings/${b.id}`, v); toast('Building saved.'); reload(); }}
          onClose={() => setEditing(false)} />
      )}
    </>
  );
}

function OfficesTab({ buildingId, onChanged }) {
  const { can } = useAuth();
  const toast = useToast();
  const [view, setView] = useState('list');
  const [status, setStatus] = useState('');
  const [editing, setEditing] = useState(null);
  const [deleting, setDeleting] = useState(null);
  const [history, setHistory] = useState(null);
  const [photosFor, setPhotosFor] = useState(null);
  const { data, loading, reload } = useLoad(() => api.get(`/buildings/${buildingId}/offices`).then((r) => r.data), [buildingId]);

  const refresh = () => { reload(); onChanged(); };
  const rows = (data || []).filter((o) => !status || o.status === status);
  const floors = [...new Set(rows.map((o) => o.floor))];

  async function quickStatus(o, st) {
    try {
      await api.put(`/offices/${o.id}`, { ...o, status: st });
      toast(`Office ${o.unit_no}: ${label(st)}.`);
      refresh();
    } catch (e) {
      toast(errorMessage(e), 'bad');
    }
  }

  async function showHistory(o) {
    const { data: h } = await api.get(`/offices/${o.id}/history`);
    setHistory({ office: o, rows: h });
  }

  const totals = ['available', 'in_process', 'occupied', 'notice', 'maintenance'].map((st) => {
    const list = (data || []).filter((o) => o.status === st);
    return { st, n: list.length, area: list.reduce((a, o) => a + Number(o.carpet_area), 0) };
  });

  return (
    <>
      <div className="filters">
        <div className="seg">
          <button className={view === 'list' ? 'on' : ''} onClick={() => setView('list')}>List</button>
          <button className={view === 'floor' ? 'on' : ''} onClick={() => setView('floor')}>Floor view</button>
        </div>
        <select value={status} onChange={(e) => setStatus(e.target.value)} aria-label="Status filter">
          <option value="">All statuses</option>
          {opts(['available', 'in_process', 'occupied', 'notice', 'maintenance']).map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
        </select>
        {can.property && <button className="btn primary" onClick={() => setEditing({ status: 'available', cam_charge: 0, parking_slots: 0 })}>+ Add office</button>}
      </div>

      <div className="totals-bar">
        {totals.filter((t) => t.n).map((t) => <span key={t.st}><Badge status={t.st} /> {t.n} · {t.area.toLocaleString('en-IN')} sq ft</span>)}
      </div>

      {loading && !data ? <Loading /> : !rows.length ? <Empty>No offices{status ? ' with this status' : ''}. Add the building's offices to track occupancy.</Empty> : view === 'list' ? (
        <div className="scroll">
          <table className="table stack">
            <thead>
              <tr><th>Office</th><th>Floor</th><th className="num">Area (sq ft)</th><th className="num">Rent / month</th><th className="num">₹ / sq ft</th><th>Status</th><th>Tenant</th><th /></tr>
            </thead>
            <tbody>
              {rows.map((o) => (
                <tr key={o.id}>
                  <td>
                    <div className="office-cell">
                      {o.photos?.[0] ? <img src={o.photos[0].url} alt="" className="thumb" /> : <span className="thumb empty" aria-hidden="true" />}
                      <div><strong>{o.unit_no}</strong>{o.show_on_website === false && <div className="small muted">Hidden from website</div>}</div>
                    </div>
                  </td>
                  <td>{o.floor}</td>
                  <td className="num">{Number(o.carpet_area).toLocaleString('en-IN')}</td>
                  <td className="num">{inr(o.asking_rent)}</td>
                  <td className="num">{o.rate_per_sqft ?? '—'}</td>
                  <td>
                    {can.property ? (
                      <select className={`status-select b-${o.status}`} value={o.status} onChange={(e) => quickStatus(o, e.target.value)} aria-label={`Status of ${o.unit_no}`}>
                        {opts(['available', 'in_process', 'occupied', 'notice', 'maintenance']).map((x) => <option key={x.value} value={x.value}>{x.label}</option>)}
                      </select>
                    ) : <Badge status={o.status} />}
                  </td>
                  <td>{o.current_tenant ? <Link to={`/tenants/${o.current_tenant.id}`}>{o.current_tenant.name}</Link> : '—'}</td>
                  <td className="row-actions">
                    <button className="btn small ghost" onClick={() => setPhotosFor(o)}>Photos ({o.photos?.length || 0})</button>
                    <button className="btn small ghost" onClick={() => showHistory(o)}>History</button>
                    {can.property && <button className="btn small ghost" onClick={() => setEditing(o)}>Edit</button>}
                    {can.property && !o.current_tenant && <button className="btn small ghost danger-text" onClick={() => setDeleting(o)}>Delete</button>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <div className="floors">
          {floors.map((f) => (
            <div key={f} className="floor-row">
              <div className="floor-name">Floor {f}</div>
              <div className="floor-tiles">
                {rows.filter((o) => o.floor === f).map((o) => (
                  <button key={o.id} className={`tile t-${o.status}`} onClick={() => can.property && setEditing(o)}>
                    {o.photos?.[0] && <img src={o.photos[0].url} alt="" className="tile-photo" />}
                    <strong>{o.unit_no}</strong>
                    <span>{Number(o.carpet_area).toLocaleString('en-IN')} sq ft</span>
                    <span>{inr(o.asking_rent)}</span>
                    <span className="small">{o.current_tenant?.name || label(o.status)}</span>
                  </button>
                ))}
              </div>
            </div>
          ))}
        </div>
      )}

      {editing && (
        <FormModal title={editing.id ? `Edit office ${editing.unit_no}` : 'Add office'} fields={officeFields} initial={{ show_on_website: true, space_type: 'private_office', ...editing }} wide
          onSubmit={async (v) => {
            if (editing.id) await api.put(`/offices/${editing.id}`, v); else await api.post(`/buildings/${buildingId}/offices`, v);
            toast('Office saved.');
            refresh();
          }}
          onClose={() => setEditing(null)} />
      )}
      {photosFor && <OfficePhotos office={photosFor} onClose={() => setPhotosFor(null)} onChanged={reload} />}
      {deleting && <Confirm text={`Delete office ${deleting.unit_no}?`} onClose={() => setDeleting(null)} onYes={async () => { await api.delete(`/offices/${deleting.id}`); toast('Office deleted.'); refresh(); }} />}
      {history && (
        <Modal title={`Status history — ${history.office.unit_no}`} onClose={() => setHistory(null)}>
          {history.rows.length === 0 ? <Empty>No changes yet.</Empty> : (
            <ul className="simple-list">
              {history.rows.map((h) => (
                <li key={h.id}>{h.from_status ? label(h.from_status) : 'New'} → <strong>{label(h.to_status)}</strong><span className="muted small"> · {h.user?.name || 'system'}</span><span className="right">{fmtDate(h.created_at)}</span></li>
              ))}
            </ul>
          )}
        </Modal>
      )}
    </>
  );
}

function TenantsTab({ buildingId, onChanged }) {
  const { can } = useAuth();
  const [adding, setAdding] = useState(false);
  const { data, loading, reload } = useLoad(() => api.get('/tenants', { params: { building_id: buildingId } }).then((r) => r.data), [buildingId]);

  return (
    <>
      <div className="filters">
        {can.property && <button className="btn primary" onClick={() => setAdding(true)}>+ Add tenant</button>}
      </div>
      {loading && !data ? <Loading /> : <TenantList rows={data} />}
      {adding && <TenantForm buildingId={buildingId} onClose={() => setAdding(false)} onSaved={() => { reload(); onChanged(); }} />}
    </>
  );
}

export function TenantList({ rows, showBuilding }) {
  if (!rows?.length) return <Empty>No tenants yet.</Empty>;
  return (
    <div className="scroll">
      <table className="table stack">
        <thead>
          <tr><th>Tenant</th>{showBuilding && <th>Building</th>}<th>Offices</th><th className="num">Rent</th><th>Next due</th><th className="num">Outstanding</th><th>Lease ends</th><th>Status</th></tr>
        </thead>
        <tbody>
          {rows.map((t) => (
            <tr key={t.id}>
              <td><Link to={`/tenants/${t.id}`}><strong>{t.name}</strong></Link><div className="muted small">{t.contact_person} · {t.phone}</div>{t.company && <div className="small"><Link to={`/companies/${t.company.id}`}>{t.company.name}</Link></div>}{t.status !== 'vacated' && t.agreement_uploaded === false && <div><span className="flag" title="The signed / notarised rent agreement is not uploaded yet">Agreement pending</span></div>}</td>
              {showBuilding && <td>{t.building?.name}</td>}
              <td>{t.lease?.offices?.map((o) => o.unit_no).join(', ') || '—'}</td>
              <td className="num">{t.lease ? inr(t.lease.monthly_rent) : '—'}</td>
              <td className="nowrap">{t.next_due ? <>{fmtDate(t.next_due.date)}<div className="small muted">{inr(t.next_due.amount)}</div></> : '—'}</td>
              <td className={`num ${t.outstanding > 0 ? 'bad' : ''}`}>{inr(t.outstanding)}</td>
              <td className="nowrap">{t.lease ? fmtDate(t.lease.end_date) : '—'}</td>
              <td><Badge status={t.status} /></td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function BuildingInvoices({ buildingId }) {
  const { can } = useAuth();
  const [status, setStatus] = useState('all');
  const [creating, setCreating] = useState(false);
  const { data, reload } = useLoad(() => api.get('/invoices', { params: { building_id: buildingId, status } }).then((r) => r.data), [buildingId, status]);
  const { data: tenants } = useLoad(() => api.get('/tenants', { params: { building_id: buildingId } }).then((r) => r.data), [buildingId]);
  return (
    <>
      <div className="filters">
        <StatusFilter value={status} onChange={setStatus} />
        {can.money && <button className="btn" onClick={() => setCreating(true)}>+ One-off invoice</button>}
      </div>
      {!data ? <Loading /> : <InvoiceTable rows={data.data} onChanged={reload} showBuilding={false} />}
      {creating && tenants && <NewInvoiceModal tenants={tenants} onClose={() => setCreating(false)} onSaved={reload} />}
    </>
  );
}

export function StatusFilter({ value, onChange }) {
  const items = [['all', 'All'], ['draft', 'Draft'], ['sent', 'Issued'], ['overdue', 'Overdue'], ['partly_paid', 'Partly paid'], ['paid', 'Paid'], ['this_month', 'This month'], ['cancelled', 'Cancelled']];
  return (
    <div className="seg">
      {items.map(([v, t]) => <button key={v} className={value === v ? 'on' : ''} onClick={() => onChange(v)}>{t}</button>)}
    </div>
  );
}

function BuildingDocs({ building }) {
  const { data, reload } = useLoad(() => api.get(`/buildings/${building.id}/documents`).then((r) => r.data), [building.id]);
  if (!data) return <Loading />;
  return (
    <DocumentsPanel ownerType="building" ownerId={building.id} documents={data} onChanged={reload}
      docTypes={[
        { value: 'property_tax', label: 'Property tax receipt' },
        { value: 'insurance', label: 'Insurance policy' },
        { value: 'occupancy_certificate', label: 'Occupancy certificate' },
        { value: 'fire_noc', label: 'Fire NOC' },
        { value: 'title_deed', label: 'Title deed / ownership' },
        { value: 'other', label: 'Other' },
      ]} />
  );
}
