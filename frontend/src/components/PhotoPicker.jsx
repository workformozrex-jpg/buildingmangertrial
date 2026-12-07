import { useEffect, useMemo } from 'react';
import api from '../api';

const MAX = 20 * 1024 * 1024;

/** Pick photos (or PDFs) of a bill before saving. On a phone this offers the camera too. */
export default function PhotoPicker({ files = [], onChange, label = 'Photos of the bill' }) {
  const previews = useMemo(() => files.map((f) => (f.type.startsWith('image/') && !/hei[cf]/i.test(f.type) ? URL.createObjectURL(f) : null)), [files]);
  useEffect(() => () => previews.forEach((u) => u && URL.revokeObjectURL(u)), [previews]);

  function add(list) {
    const ok = [...list].filter((f) => f.size <= MAX);
    if (ok.length < list.length) alert('Some files are over 20 MB and were left out.');
    onChange([...files, ...ok]);
  }

  return (
    <div className="field photo-picker">
      <label>{label}</label>
      <div className="pp-grid">
        {files.map((f, i) => (
          <div key={i} className="pp-item">
            {previews[i] ? <img src={previews[i]} alt={f.name} /> : <span className="pp-file">{f.name.split('.').pop().toUpperCase()}</span>}
            <button type="button" className="pp-x" aria-label={`Remove ${f.name}`} onClick={() => onChange(files.filter((_, j) => j !== i))}>×</button>
          </div>
        ))}
        <label className="pp-add">
          <input type="file" accept="image/*,application/pdf" multiple onChange={(e) => { add(e.target.files); e.target.value = ''; }} />
          <span>+ Add photo</span>
        </label>
      </div>
      <div className="help">Take a photo or choose files (JPG, PNG, PDF, up to 20 MB each). They are saved with the bill.</div>
    </div>
  );
}

/** Upload picked files as documents of a record. Returns how many failed. */
export async function uploadFiles(ownerType, ownerId, files, docType = 'bill') {
  let failed = 0;
  for (const file of files) {
    const fd = new FormData();
    fd.append('documentable_type', ownerType);
    fd.append('documentable_id', ownerId);
    fd.append('doc_type', docType);
    fd.append('file', file);
    try { await api.post('/documents', fd); } catch { failed += 1; }
  }
  return failed;
}
