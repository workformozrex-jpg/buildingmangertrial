import { useState } from 'react';
import api, { downloadFile, errorMessage } from '../api';
import { useAuth } from '../auth';
import { fmtDate, daysFromToday } from '../utils';
import { Confirm, Empty, useToast } from './ui';

/**
 * Upload and list files for a tenant, vendor/employee, building or expense.
 * docTypes: [{ value, label, idNumber?: true }]
 */
export default function DocumentsPanel({ ownerType, ownerId, documents, docTypes, onChanged }) {
  const { can } = useAuth();
  const toast = useToast();
  const [docType, setDocType] = useState(docTypes[0].value);
  const [idNumber, setIdNumber] = useState('');
  const [expiry, setExpiry] = useState('');
  const [file, setFile] = useState(null);
  const [busy, setBusy] = useState(false);
  const [deleting, setDeleting] = useState(null);
  const typeInfo = docTypes.find((d) => d.value === docType);

  async function upload(e) {
    e.preventDefault();
    if (!file) return;
    const fd = new FormData();
    fd.append('documentable_type', ownerType);
    fd.append('documentable_id', ownerId);
    fd.append('doc_type', docType);
    fd.append('file', file);
    if (idNumber) fd.append('id_number', idNumber);
    if (expiry) fd.append('expiry_date', expiry);
    setBusy(true);
    try {
      await api.post('/documents', fd);
      toast('File uploaded.');
      setFile(null);
      setIdNumber('');
      setExpiry('');
      e.target.reset();
      onChanged?.();
    } catch (err) {
      toast(errorMessage(err), 'bad');
    } finally {
      setBusy(false);
    }
  }

  const labelFor = (v) => docTypes.find((d) => d.value === v)?.label || v;

  return (
    <div>
      {documents?.length ? (
        <ul className="doc-list">
          {documents.map((d) => (
            <li key={d.id}>
              <div>
                <strong>{labelFor(d.doc_type)}</strong>
                <span className="muted small"> · {d.original_name} · {Math.round((d.size || 0) / 1024)} KB · {fmtDate(d.created_at)}</span>
                {d.id_number_masked && <div className="small">ID no. {d.id_number_masked}</div>}
                {d.expiry_date && (
                  <div className={`small ${daysFromToday(d.expiry_date) < 30 ? 'bad' : 'muted'}`}>Expires {fmtDate(d.expiry_date)}</div>
                )}
              </div>
              <div className="row-actions">
                <button className="btn small ghost" onClick={() => downloadFile(`/documents/${d.id}/download`, d.original_name, true).catch((e) => toast(errorMessage(e), 'bad'))}>View</button>
                <button className="btn small ghost" onClick={() => downloadFile(`/documents/${d.id}/download`, d.original_name)}>Download</button>
                {can.money && <button className="btn small ghost danger-text" onClick={() => setDeleting(d)}>Delete</button>}
              </div>
            </li>
          ))}
        </ul>
      ) : <Empty>No files uploaded yet.</Empty>}

      {can.money && (
        <form className="upload" onSubmit={upload}>
          <select value={docType} onChange={(e) => setDocType(e.target.value)} aria-label="Document type">
            {docTypes.map((d) => <option key={d.value} value={d.value}>{d.label}</option>)}
          </select>
          {typeInfo?.idNumber && <input placeholder="ID number" value={idNumber} onChange={(e) => setIdNumber(e.target.value)} />}
          <label className="small muted">Expiry <input type="date" value={expiry} onChange={(e) => setExpiry(e.target.value)} /></label>
          <input type="file" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx" onChange={(e) => setFile(e.target.files[0])} required />
          <button className="btn primary small" disabled={busy || !file}>{busy ? 'Uploading…' : 'Upload'}</button>
        </form>
      )}
      {deleting && (
        <Confirm text={`Delete ${deleting.original_name}?`} onClose={() => setDeleting(null)}
          onYes={async () => { await api.delete(`/documents/${deleting.id}`); toast('File deleted.'); onChanged?.(); }} />
      )}
    </div>
  );
}

export const LEASE_DOC_TYPES = [
  { value: 'notarised_agreement', label: 'Signed / notarised rent agreement' },
  { value: 'lease_agreement', label: 'Lease / leave & licence agreement' },
  { value: 'stamp_paper', label: 'Stamp paper / registration' },
  { value: 'police_verification', label: 'Police verification' },
  { value: 'kyc_pan', label: 'PAN card', idNumber: true },
  { value: 'kyc_gst', label: 'GST certificate', idNumber: true },
  { value: 'kyc_other', label: 'Other KYC', idNumber: true },
  { value: 'possession_letter', label: 'Possession letter' },
  { value: 'handover', label: 'Move-out handover' },
  { value: 'other', label: 'Other' },
];

export const ID_DOC_TYPES = [
  { value: 'aadhaar', label: 'Aadhaar', idNumber: true },
  { value: 'pan', label: 'PAN', idNumber: true },
  { value: 'driving_licence', label: 'Driving licence', idNumber: true },
  { value: 'voter_id', label: 'Voter ID', idNumber: true },
  { value: 'passport', label: 'Passport', idNumber: true },
  { value: 'police_verification', label: 'Police verification' },
  { value: 'agreement', label: 'Agreement / AMC contract' },
  { value: 'certificate', label: 'Certificate' },
  { value: 'other', label: 'Other' },
];
