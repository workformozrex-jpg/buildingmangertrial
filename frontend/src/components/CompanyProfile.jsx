import { useEffect, useState } from 'react';
import api, { errorMessage } from '../api';
import { Confirm, FormModal, Loading, useLoad, useToast } from './ui';

export const lessorFields = (fy, buildings) => [
  { section: 'Company (printed on invoices and rent agreements)' },
  { name: 'name', label: 'Short name (shown in lists)', required: true, half: true, placeholder: 'Corporate Canvas' },
  { name: 'legal_name', label: 'Company legal name', required: true, half: true, placeholder: 'CORPORATE CANVAS PRIVATE LIMITED' },
  { name: 'address', label: 'Registered office address', placeholder: 'A-12/13 Sector 16 Noida, Uttar Pradesh' },
  { name: 'city_line', label: 'Second address line (optional)', half: true },
  { name: 'state_name', label: 'State name', half: true },
  { name: 'state_code', label: 'State code', third: true, placeholder: '09' },
  { name: 'gstin', label: 'GSTIN', third: true },
  { name: 'pan', label: 'PAN', third: true },
  { name: 'cin', label: 'CIN', half: true },
  { name: 'udyam', label: 'UDYAM no.', half: true, placeholder: 'UDYAM-UP-28-0154450 (Micro/Services)' },
  { name: 'phone', label: 'Phone', half: true },
  { name: 'email', label: 'Email', type: 'email', half: true },
  { section: 'Bank details (printed on invoices)' },
  { name: 'bank_holder', label: 'A/c holder’s name', half: true },
  { name: 'bank_name', label: 'Bank name', half: true },
  { name: 'bank_account', label: 'A/c no.', half: true },
  { name: 'bank_branch_ifsc', label: 'Branch & IFS code', half: true },
  { section: 'Invoice numbers (each company has its own series)' },
  { name: 'invoice_prefix', label: 'Prefix', third: true, placeholder: 'Inv' },
  { name: 'invoice_seq_digits', label: 'Digits in running no.', type: 'number', third: true, min: 1, max: 6 },
  { name: 'last_invoice_seq', label: `Last number used in FY ${fy}`, type: 'number', third: true, min: 0, help: 'To continue your existing series. The next invoice gets this number + 1.' },
  { section: 'Emails and rent agreement' },
  { name: 'email_sender_name', label: 'Emails signed by', half: true, placeholder: 'Mahak' },
  { name: 'email_department', label: 'Department', half: true, placeholder: 'Account Department' },
  { name: 'signatories', label: 'Authorised signatories (rent agreement)', placeholder: 'Mr. Rahul Dixit and Mr. Sanyam' },
  { name: 'agreement_place', label: 'Agreement executed at', half: true, placeholder: 'NOIDA' },
  { name: 'holdover_per_day', label: 'Holding-over charge (₹ / day)', type: 'money', half: true },
  ...(buildings?.length ? [
    { section: 'Buildings owned by this company' },
    { name: 'building_ids', label: 'Buildings', type: 'multiselect', options: buildings.map((b) => ({ value: b.id, label: b.name })), help: 'Their invoices, emails and rent agreements will be in this company’s name from now on. Invoices already issued keep the company that issued them.' },
  ] : []),
];

/** Settings → Companies (admin): our companies; each building belongs to one. */
export default function CompanyProfile() {
  const toast = useToast();
  const { data: list, setData, reload } = useLoad(() => api.get('/lessors').then((r) => r.data), []);
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  const [editing, setEditing] = useState(null);
  const [deleting, setDeleting] = useState(null);

  if (!list) return <Loading />;
  const fy = list[0]?.fy;
  const payload = (v) => {
    const keys = lessorFields(fy, buildings).filter((f) => f.name).map((f) => f.name);
    return Object.fromEntries(keys.map((k) => [k, v[k] === '' ? null : v[k] ?? null]));
  };

  return (
    <section className="panel">
      <div className="panel-head">
        <h3>Our companies</h3>
        <button className="btn small primary" onClick={() => setEditing({ state_name: 'Uttar Pradesh', state_code: '09', invoice_prefix: 'Inv', invoice_seq_digits: 3, email_department: 'Account Department', agreement_place: 'NOIDA', holdover_per_day: 3000, building_ids: [] })}>+ Add company</button>
      </div>
      <p className="muted small">Each building belongs to one company. That company’s name, GSTIN, PAN, bank, stamp and signatories go on the building’s invoices, emails and rent agreements, and it has its own invoice number series.</p>
      <div className="lessor-list">
        {list.map((c) => <LessorCard key={c.id} c={c} onEdit={() => setEditing({ ...c, building_ids: c.buildings.map((b) => b.id) })} onDelete={() => setDeleting(c)} onChanged={(d) => setData(list.map((x) => (x.id === d.id ? d : x)))} reload={reload} />)}
      </div>
      {editing && (
        <FormModal title={editing.id ? `Edit ${editing.name}` : 'Add company'} wide fields={lessorFields(fy || '', buildings)} initial={editing} onClose={() => setEditing(null)}
          onSubmit={async (v) => {
            if (editing.id) await api.put(`/lessors/${editing.id}`, payload(v)); else await api.post('/lessors', payload(v));
            toast(editing.id ? 'Company saved.' : 'Company added.');
            reload();
          }} />
      )}
      {deleting && <Confirm text={`Delete ${deleting.name}?`} onClose={() => setDeleting(null)} onYes={async () => { await api.delete(`/lessors/${deleting.id}`); toast('Company deleted.'); reload(); }} />}
    </section>
  );
}

function LessorCard({ c, onEdit, onDelete, onChanged, reload }) {
  const toast = useToast();
  const [urls, setUrls] = useState({});
  useEffect(() => {
    const made = [];
    Promise.all(['signature', 'logo'].map((k) => (c[`${k}_url`] ? api.get(`/lessors/${c.id}/image/${k}`, { responseType: 'blob' }).then((r) => { const u = URL.createObjectURL(r.data); made.push(u); return [k, u]; }).catch(() => [k, null]) : [k, null])))
      .then((pairs) => setUrls(Object.fromEntries(pairs)));
    return () => made.forEach((u) => URL.revokeObjectURL(u));
  }, [c.id, c.signature_url, c.logo_url]);

  async function upload(kind, file) {
    const fd = new FormData();
    fd.append('file', file);
    try { const { data } = await api.post(`/lessors/${c.id}/image/${kind}`, fd); onChanged(data); toast(kind === 'logo' ? 'Logo saved.' : 'Stamp / signature saved.'); } catch (e) { toast(errorMessage(e), 'bad'); }
  }
  async function remove(kind) {
    try { const { data } = await api.delete(`/lessors/${c.id}/image/${kind}`); onChanged(data); toast('Removed.'); } catch (e) { toast(errorMessage(e), 'bad'); }
  }
  async function makeDefault() {
    try { await api.post(`/lessors/${c.id}/default`); toast(`${c.name} is now the default company.`); reload(); } catch (e) { toast(errorMessage(e), 'bad'); }
  }
  const row = (k, v) => <div><span>{k}</span>{v || <em className="muted">not set</em>}</div>;
  return (
    <div className="lessor-card">
      <div className="panel-head">
        <div><strong>{c.name}</strong> {c.is_default && <span className="badge small">Default</span>}<div className="small muted">{c.buildings.length ? c.buildings.map((b) => b.name).join(', ') : 'No buildings yet'}</div></div>
        <div className="row-actions">
          {!c.is_default && <button className="btn small ghost" onClick={makeDefault} title="New buildings get the default company">Make default</button>}
          <button className="btn small" onClick={onEdit}>Edit</button>
          {!c.is_default && !c.buildings.length && !c.invoices_count && <button className="btn small ghost danger-text" onClick={onDelete}>Delete</button>}
        </div>
      </div>
      <div className="kv-grid">
        {row('Legal name', c.legal_name)}
        {row('Address', [c.address, c.city_line].filter(Boolean).join(', '))}
        {row('GSTIN · State', [c.gstin, c.state_name && `${c.state_name} (${c.state_code})`].filter(Boolean).join(' · '))}
        {row('PAN · CIN', [c.pan, c.cin].filter(Boolean).join(' · '))}
        {row('Bank', [c.bank_name, c.bank_account, c.bank_branch_ifsc].filter(Boolean).join(' · '))}
        {row('Next invoice no.', <strong>{c.next_invoice_no}</strong>)}
        {row('Emails signed by', [c.email_sender_name, c.email_department && `(${c.email_department})`].filter(Boolean).join(' '))}
        {row('Agreement signatories', c.signatories)}
      </div>
      {[['signature', 'Stamp / signature on invoices', 'printed above “Authorised Signatory”'], ['logo', 'Logo on invoices', 'blank = the app logo']].map(([k, t, h]) => (
        <div className="sig-row" key={k}>
          <div><strong>{t}</strong><div className="muted small">PNG or JPG, {h}.</div></div>
          {urls[k] && <img src={urls[k]} alt={t} className="sig-preview" />}
          <label className="btn small">{c[`${k}_url`] ? 'Replace' : 'Upload'}<input type="file" accept="image/png,image/jpeg" hidden onChange={(e) => e.target.files[0] && upload(k, e.target.files[0])} /></label>
          {c[`${k}_url`] && <button className="btn small ghost danger-text" onClick={() => remove(k)}>Remove</button>}
        </div>
      ))}
    </div>
  );
}
