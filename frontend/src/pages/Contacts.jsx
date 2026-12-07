import { useState } from 'react';
import { Link } from 'react-router-dom';
import api from '../api';
import { useAuth } from '../auth';
import DocumentsPanel, { ID_DOC_TYPES } from '../components/DocumentsPanel';
import { contactFields } from '../components/forms';
import { Badge, Confirm, Empty, FormModal, Loading, Modal, PageHead, useLoad, useToast } from '../components/ui';
import { daysFromToday, fmtDate, inr } from '../utils';

/** Vendors (carpenter, electrician, plumber…) or employees, with ID uploads. */
export default function Contacts({ type }) {
  const vendor = type === 'vendor';
  const { can } = useAuth();
  const toast = useToast();
  const sensitive = can.sensitive;
  const [filters, setFilters] = useState({ category: '', building_id: '', status: 'active', search: '' });
  const [editing, setEditing] = useState(null);
  const [docsFor, setDocsFor] = useState(null);
  const [deleting, setDeleting] = useState(null);

  const { data: meta } = useLoad(() => api.get('/contacts/meta').then((r) => r.data), []);
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  const { data, loading, reload } = useLoad(() => api.get('/contacts', { params: { ...filters, type } }).then((r) => r.data), [type, JSON.stringify(filters)]);
  const setF = (k, v) => setFilters((f) => ({ ...f, [k]: v }));
  const cats = meta ? (vendor ? meta.vendor_categories : meta.employee_roles) : [];

  async function refreshDocs() {
    const fresh = await api.get('/contacts', { params: { type } }).then((r) => r.data);
    reload();
    setDocsFor((d) => (d ? fresh.find((c) => c.id === d.id) || null : null));
  }

  return (
    <>
      <PageHead title={vendor ? 'Vendors' : 'Employees'} sub={vendor ? 'Carpenters, electricians, plumbers and other service providers.' : 'Staff working at your buildings.'}>
        {can.property && <button className="btn primary" onClick={() => setEditing({ type, status: 'active', building_ids: [], category: cats[0] })}>+ Add {vendor ? 'vendor' : 'employee'}</button>}
      </PageHead>

      <div className="filters">
        <select value={filters.category} onChange={(e) => setF('category', e.target.value)} aria-label="Category">
          <option value="">{vendor ? 'All categories' : 'All roles'}</option>
          {cats.map((c) => <option key={c} value={c}>{c}</option>)}
        </select>
        <select value={filters.building_id} onChange={(e) => setF('building_id', e.target.value)} aria-label="Building">
          <option value="">All buildings</option>
          {(buildings || []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
        </select>
        <select value={filters.status} onChange={(e) => setF('status', e.target.value)} aria-label="Status">
          <option value="">Active + inactive</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
        <input placeholder="Search name, phone…" value={filters.search} onChange={(e) => setF('search', e.target.value)} />
      </div>

      {loading && !data ? <Loading /> : !data?.length ? <Empty>No {vendor ? 'vendors' : 'employees'} yet.</Empty> : (
        <div className="contact-grid">
          {data.map((c) => {
            const hasId = c.documents?.some((d) => d.id_number_masked || ['aadhaar', 'pan', 'driving_licence', 'voter_id', 'passport'].includes(d.doc_type));
            const amcSoon = c.amc_end && daysFromToday(c.amc_end) <= 30;
            return (
              <div key={c.id} className="contact-card">
                <div className="cc-head">
                  <div>
                    <h3>{vendor ? <Link to={`/vendors/${c.id}`}>{c.name}</Link> : c.name}</h3>
                    <div className="muted small">{c.category}{c.employee_code ? ` · ${c.employee_code}` : ''}</div>
                  </div>
                  {c.status !== 'active' && <Badge status={c.status} />}
                </div>
                <div className="cc-body">
                  <a href={`tel:${c.phone}`}>{c.phone}</a>
                  {c.alt_phone && <span> · {c.alt_phone}</span>}
                  {c.email && <div className="small">{c.email}</div>}
                  {c.contact_person && <div className="small">Contact: {c.contact_person}</div>}
                  {vendor && c.rate_info && <div className="small">Rates: {c.rate_info}</div>}
                  {vendor && c.amc_end && <div className={`small ${amcSoon ? 'bad' : ''}`}>AMC till {fmtDate(c.amc_end)}{c.amc_amount ? ` · ${inr(c.amc_amount)}` : ''}</div>}
                  {!vendor && c.shift && <div className="small">Shift: {c.shift}</div>}
                  {!vendor && c.joining_date && <div className="small">Joined {fmtDate(c.joining_date)}</div>}
                  {!vendor && sensitive && c.salary && <div className="small">Salary: {inr(c.salary)}</div>}
                  {vendor && Number(c.total_billed) > 0 && <div className="small">Billed {inr(c.total_billed)}{Number(c.total_billed) - Number(c.total_paid) > 0.5 ? <span className="bad"> · due {inr(Number(c.total_billed) - Number(c.total_paid))}</span> : ' · all paid'}</div>}
                  {c.rating && <div className="small">{'★'.repeat(c.rating)}{'☆'.repeat(5 - c.rating)}</div>}
                  <div className="small muted">{c.buildings?.length ? c.buildings.map((b) => b.name).join(', ') : 'All buildings'}</div>
                </div>
                <div className="cc-foot">
                  <span className={`small ${hasId ? 'good' : 'bad'}`}>{hasId ? 'ID uploaded' : 'No ID uploaded'}</span>
                  <div className="row-actions">
                    {vendor && <Link className="btn small ghost" to={`/vendors/${c.id}`}>Bills & work</Link>}
                    <button className="btn small ghost" onClick={() => setDocsFor(c)}>ID & files ({c.documents?.length || 0})</button>
                    {can.property && <button className="btn small ghost" onClick={() => setEditing({ ...c, building_ids: c.buildings.map((b) => b.id), amc_start: c.amc_start?.slice(0, 10), amc_end: c.amc_end?.slice(0, 10), joining_date: c.joining_date?.slice(0, 10), leaving_date: c.leaving_date?.slice(0, 10) })}>Edit</button>}
                    {can.admin && <button className="btn small ghost danger-text" onClick={() => setDeleting(c)}>Delete</button>}
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      )}

      {editing && meta && buildings && (
        <FormModal title={editing.id ? `Edit ${editing.name}` : `Add ${vendor ? 'vendor' : 'employee'}`} wide
          fields={contactFields(type, meta, buildings, sensitive)} initial={editing}
          onSubmit={async (v) => {
            if (editing.id) await api.put(`/contacts/${editing.id}`, v); else await api.post('/contacts', v);
            toast('Saved.');
            reload();
          }}
          onClose={() => setEditing(null)} />
      )}
      {docsFor && (
        <Modal title={`ID proof & files — ${docsFor.name}`} onClose={() => setDocsFor(null)}>
          <DocumentsPanel ownerType="contact" ownerId={docsFor.id} documents={docsFor.documents} docTypes={ID_DOC_TYPES} onChanged={refreshDocs} />
        </Modal>
      )}
      {deleting && <Confirm text={`Delete ${deleting.name}?`} onClose={() => setDeleting(null)} onYes={async () => { await api.delete(`/contacts/${deleting.id}`); toast('Deleted.'); reload(); }} />}
    </>
  );
}
