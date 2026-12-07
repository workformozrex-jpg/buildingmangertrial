import { useState } from 'react';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import { Empty, Loading, Modal, useLoad, useToast } from './ui';

/** Upload and arrange an office's photos. The first photo is the cover on the website's offices page. */
export default function OfficePhotos({ office, onClose, onChanged }) {
  const { can } = useAuth();
  const toast = useToast();
  const [busy, setBusy] = useState(false);
  const { data: photos, setData } = useLoad(() => api.get(`/offices/${office.id}/photos`).then((r) => r.data), [office.id]);

  async function upload(e) {
    const files = [...e.target.files];
    e.target.value = '';
    if (!files.length) return;
    const tooBig = files.find((f) => f.size > 8 * 1024 * 1024);
    if (tooBig) { toast(`${tooBig.name} is over 8 MB. Please use a smaller photo.`, 'bad'); return; }
    const fd = new FormData();
    files.slice(0, 10).forEach((f) => fd.append('photos[]', f));
    setBusy(true);
    try {
      const { data } = await api.post(`/offices/${office.id}/photos`, fd);
      setData(data);
      onChanged?.();
      toast(`${files.length} photo${files.length > 1 ? 's' : ''} uploaded.`);
    } catch (err) {
      toast(errorMessage(err), 'bad');
    } finally {
      setBusy(false);
    }
  }

  async function act(fn, ok) {
    try {
      const { data } = await fn();
      setData(data);
      onChanged?.();
      if (ok) toast(ok);
    } catch (err) {
      toast(errorMessage(err), 'bad');
    }
  }

  return (
    <Modal title={`Photos — Office ${office.unit_no}`} onClose={onClose} wide>
      <p className="muted small">
        {office.show_on_website === false
          ? 'This office is hidden from the website. Turn on "Show on website" in Edit office to list it.'
          : 'The first photo is the cover on the website. Photos appear on the website while the office is Available.'}
      </p>
      {!photos ? <Loading /> : photos.length === 0 ? <Empty>No photos yet. Add a few bright photos of the office, cabins and shared areas.</Empty> : (
        <div className="photo-grid">
          {photos.map((p, i) => (
            <figure key={p.id} className={i === 0 ? 'cover' : ''}>
              <img src={p.url} alt={p.caption || `Office ${office.unit_no} photo ${i + 1}`} loading="lazy" />
              {i === 0 && <span className="cover-tag">Cover</span>}
              <figcaption>
                {can.property ? (
                  <input defaultValue={p.caption || ''} placeholder="Caption (optional)" aria-label="Caption"
                    onBlur={(e) => e.target.value !== (p.caption || '') && act(() => api.put(`/office-photos/${p.id}`, { caption: e.target.value }), 'Caption saved.')} />
                ) : <span>{p.caption}</span>}
                {can.property && (
                  <div className="row-actions">
                    {i > 0 && <button className="btn small ghost" onClick={() => act(() => api.put(`/office-photos/${p.id}`, { make_cover: true }), 'Cover photo changed.')}>Make cover</button>}
                    <button className="btn small ghost danger-text" onClick={() => act(() => api.delete(`/office-photos/${p.id}`), 'Photo deleted.')}>Delete</button>
                  </div>
                )}
              </figcaption>
            </figure>
          ))}
        </div>
      )}
      {can.property && (
        <label className={`btn primary upload-btn ${busy ? 'disabled' : ''}`}>
          {busy ? 'Uploading…' : '+ Add photos'}
          <input type="file" accept="image/jpeg,image/png,image/webp" multiple onChange={upload} disabled={busy} hidden />
        </label>
      )}
      <p className="muted small">JPG, PNG or WebP, up to 8 MB each, 10 at a time, 20 per office.</p>
    </Modal>
  );
}
