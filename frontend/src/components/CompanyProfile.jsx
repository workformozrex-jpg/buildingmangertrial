import { useEffect, useState } from 'react';
import api, { errorMessage } from '../api';
import { FormModal, Loading, useLoad, useToast } from './ui';

export const companyFields = (fy) => [
  { section: 'Company (printed on invoices and rent agreements)' },
  { name: 'legal_name', label: 'Company legal name', required: true },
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
  { section: 'Invoice numbers' },
  { name: 'invoice_prefix', label: 'Prefix', third: true, placeholder: 'Inv' },
  { name: 'invoice_seq_digits', label: 'Digits in running no.', type: 'number', third: true, min: 1, max: 6 },
  { name: 'last_invoice_seq', label: `Last number used in FY ${fy}`, type: 'number', third: true, min: 0, help: 'To continue your existing series. The next invoice gets this number + 1.' },
  { section: 'Invoice email and rent agreement' },
  { name: 'email_sender_name', label: 'Email signed by', half: true, placeholder: 'Mahak' },
  { name: 'email_department', label: 'Department', half: true, placeholder: 'Account Department' },
  { name: 'signatories', label: 'Authorised signatories (rent agreement)', placeholder: 'Mr. Rahul Dixit and Mr. Sanyam' },
  { name: 'agreement_place', label: 'Agreement executed at', half: true, placeholder: 'NOIDA' },
  { name: 'holdover_per_day', label: 'Holding-over charge (₹ / day)', type: 'money', half: true },
];

/** Settings → Company profile (admin). */
export default function CompanyProfile() {
  const toast = useToast();
  const { data: c, reload, setData } = useLoad(() => api.get('/settings/company').then((r) => r.data), []);
  const [editing, setEditing] = useState(false);
  const [sigUrl, setSigUrl] = useState(null);

  useEffect(() => {
    let url;
    if (c?.signature_url) {
      api.get('/settings/company/signature', { responseType: 'blob' }).then((r) => { url = URL.createObjectURL(r.data); setSigUrl(url); }).catch(() => setSigUrl(null));
    } else setSigUrl(null);
    return () => url && URL.revokeObjectURL(url);
  }, [c?.signature_url]);

  if (!c) return <Loading />;

  async function uploadSig(file) {
    const fd = new FormData();
    fd.append('file', file);
    try { const { data } = await api.post('/settings/company/signature', fd); setData(data); toast('Stamp / signature saved.'); } catch (e) { toast(errorMessage(e), 'bad'); }
  }
  async function removeSig() {
    try { const { data } = await api.delete('/settings/company/signature'); setData(data); toast('Removed.'); } catch (e) { toast(errorMessage(e), 'bad'); }
  }

  const row = (k, v) => <div><span>{k}</span>{v || <em className="muted">not set</em>}</div>;
  return (
    <section className="panel">
      <div className="panel-head">
        <h3>Company profile</h3>
        <button className="btn small" onClick={() => setEditing(true)}>Edit</button>
      </div>
      <div className="kv-grid">
        {row('Company', c.legal_name)}
        {row('Address', [c.address, c.city_line].filter(Boolean).join(', '))}
        {row('GSTIN · State', [c.gstin, c.state_name && `${c.state_name} (${c.state_code})`].filter(Boolean).join(' · '))}
        {row('PAN · CIN', [c.pan, c.cin].filter(Boolean).join(' · '))}
        {row('UDYAM', c.udyam)}
        {row('Bank', [c.bank_name, c.bank_account, c.bank_branch_ifsc].filter(Boolean).join(' · '))}
        {row('Next invoice no.', <strong>{c.next_invoice_no}</strong>)}
        {row('Email signed by', [c.email_sender_name, c.email_department && `(${c.email_department})`].filter(Boolean).join(' '))}
        {row('Agreement signatories', c.signatories)}
      </div>
      <div className="sig-row">
        <div>
          <strong>Stamp / signature on invoices</strong>
          <div className="muted small">PNG or JPG, printed above “Authorised Signatory”.</div>
        </div>
        {sigUrl && <img src={sigUrl} alt="Stamp / signature" className="sig-preview" />}
        <label className="btn small">{c.signature_url ? 'Replace' : 'Upload'}<input type="file" accept="image/png,image/jpeg" hidden onChange={(e) => e.target.files[0] && uploadSig(e.target.files[0])} /></label>
        {c.signature_url && <button className="btn small ghost danger-text" onClick={removeSig}>Remove</button>}
      </div>
      {editing && (
        <FormModal title="Company profile" wide fields={companyFields(c.fy)} initial={c} onClose={() => setEditing(false)}
          onSubmit={async (v) => {
            const keys = companyFields(c.fy).filter((f) => f.name).map((f) => f.name);
            const body = Object.fromEntries(keys.map((k) => [k, v[k] === '' ? null : v[k] ?? null]));
            const { data } = await api.put('/settings/company', body);
            setData(data);
            toast('Company profile saved.');
            reload();
          }} />
      )}
    </section>
  );
}
