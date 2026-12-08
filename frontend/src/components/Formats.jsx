import { useRef, useState } from 'react';
import api, { downloadFile, errorMessage } from '../api';
import { useAuth } from '../auth';
import { Confirm, Loading, Modal, useLoad, useToast } from './ui';

const LABELS = { subject: 'Subject', body: 'Message', title: 'Title (rent and other invoices)', electricity_title: 'Title (electricity invoice)', declaration: 'Declaration', terms: 'Terms printed under the declaration (optional)', footer: 'Footer line' };

/** Fill {{placeholders}} like the server does (lines that are only empty placeholders disappear). */
export function renderTemplate(text, vars) {
  const one = (t) => t.replace(/\{\{\s*([a-z_]+)\s*\}\}/g, (m, k) => (k in vars ? String(vars[k] ?? '') : m));
  return String(text || '').split('\n').filter((line) => {
    if (!/\{\{/.test(line)) return true;
    const bare = line.replace(/\{\{\s*[a-z_]+\s*\}\}/g, '').replace(/[\s()\-,:]/g, '');
    return !(bare === '' && one(line).replace(/[\s()\-,:]/g, '') === '');
  }).map(one).join('\n');
}

/** Settings → Formats: every email, the invoice texts and the rent agreement template. */
export default function Formats() {
  const { can } = useAuth();
  const toast = useToast();
  const { data, setData } = useLoad(() => api.get('/settings/templates').then((r) => r.data), []);
  const [open, setOpen] = useState(null);
  const [resetting, setResetting] = useState(null);
  const fileRef = useRef(null);

  if (!data) return <Loading />;
  const emails = data.templates.filter((t) => t.key.startsWith('email_'));
  const invoice = data.templates.find((t) => t.key === 'invoice');
  const ag = data.agreement;

  async function uploadAgreement(file) {
    const fd = new FormData();
    fd.append('file', file);
    try { const { data: d } = await api.post('/settings/agreement-template', fd); setData(d); toast(d.message || 'Template saved.'); } catch (e) { toast(errorMessage(e), 'bad'); }
    if (fileRef.current) fileRef.current.value = '';
  }

  return (
    <section className="panel formats">
      <div className="panel-head"><h3>Formats</h3></div>
      <p className="muted small">The wording of every email the app sends, the texts printed on invoices, and the rent agreement. Company details, bank and stamp come from the company profile.</p>

      <h4>Emails</h4>
      <div className="fmt-list">
        {emails.map((t) => (
          <div key={t.key} className="fmt-item">
            <div>
              <strong>{t.label}</strong> {t.customised && <span className="badge small">Edited</span>}
              <div className="muted small">{t.help}</div>
              <div className="small fmt-subject">Subject: {renderTemplate(t.values.subject, data.sample)}</div>
            </div>
            <button className="btn small" onClick={() => setOpen(t)}>{can.admin ? 'View / edit' : 'View'}</button>
          </div>
        ))}
      </div>

      <h4>Invoice</h4>
      <div className="fmt-list">
        <div className="fmt-item">
          <div>
            <strong>{invoice.label}</strong> {invoice.customised && <span className="badge small">Edited</span>}
            <div className="muted small">{invoice.help}</div>
          </div>
          <div className="acts">
            <button className="btn small" onClick={() => downloadFile('/settings/invoice-preview', 'Invoice-format-sample.pdf', true).catch((e) => toast(errorMessage(e), 'bad'))}>See sample PDF</button>
            <button className="btn small" onClick={() => setOpen(invoice)}>{can.admin ? 'Edit texts' : 'View texts'}</button>
          </div>
        </div>
      </div>

      <h4>Rent agreement</h4>
      <div className="fmt-list">
        <div className="fmt-item">
          <div>
            <strong>Rent agreement (Word)</strong> <span className="badge small">{ag.custom ? `Your template · ${ag.updated_at}` : 'Original template'}</span>
            <div className="muted small">Download the template, change the wording in Word, and upload it again. Keep the <code>{'${PLACEHOLDERS}'}</code> — they are filled with each tenant's details.</div>
          </div>
          <div className="acts">
            <button className="btn small" onClick={() => downloadFile('/settings/agreement-template', 'Rent agreement template.docx').catch((e) => toast(errorMessage(e), 'bad'))}>Download template</button>
            {can.admin && <label className="btn small">Upload new template<input ref={fileRef} type="file" accept=".docx" hidden onChange={(e) => e.target.files[0] && uploadAgreement(e.target.files[0])} /></label>}
            {can.admin && ag.custom && <button className="btn small ghost" onClick={() => setResetting('agreement')}>Use original</button>}
          </div>
        </div>
        <details className="small">
          <summary>Placeholders you can use ({Object.keys(ag.placeholders).length})</summary>
          <table className="table">
            <tbody>
              {Object.entries(ag.placeholders).map(([k, d]) => (
                <tr key={k}><td><code>{`\${${k}}`}</code></td><td>{d}</td><td className="muted">{ag.found.includes(k) ? 'used' : 'not in template'}</td></tr>
              ))}
            </tbody>
          </table>
        </details>
      </div>

      {open && <FormatEditor t={open} sample={data.sample} canEdit={can.admin} onClose={() => setOpen(null)}
        onSaved={(d) => { setData(d); setOpen(null); }} onReset={() => { setResetting(open.key); setOpen(null); }} />}
      {resetting && (
        <Confirm text={resetting === 'agreement' ? 'Go back to the original rent agreement template?' : 'Go back to the original wording for this format?'} yes="Use original"
          onClose={() => setResetting(null)}
          onYes={async () => {
            const { data: d } = resetting === 'agreement' ? await api.delete('/settings/agreement-template') : await api.delete(`/settings/templates/${resetting}`);
            setData(d);
            toast('Original format restored.');
          }} />
      )}
    </section>
  );
}

function FormatEditor({ t, sample, canEdit, onClose, onSaved, onReset }) {
  const toast = useToast();
  const [v, setV] = useState({ ...t.values });
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const [focus, setFocus] = useState(Object.keys(t.values).includes('body') ? 'body' : Object.keys(t.values)[0]);
  const refs = useRef({});
  const isEmail = t.key.startsWith('email_');

  function insert(name) {
    const el = refs.current[focus];
    const tag = `{{${name}}}`;
    if (!el) return;
    const s = el.selectionStart ?? el.value.length, e = el.selectionEnd ?? el.value.length;
    setV((o) => ({ ...o, [focus]: o[focus].slice(0, s) + tag + o[focus].slice(e) }));
    requestAnimationFrame(() => { el.focus(); el.setSelectionRange(s + tag.length, s + tag.length); });
  }

  async function save() {
    setBusy(true);
    setErr('');
    try { const { data } = await api.put(`/settings/templates/${t.key}`, v); toast('Format saved.'); onSaved(data); } catch (e) { setErr(errorMessage(e)); } finally { setBusy(false); }
  }

  return (
    <Modal title={t.label} onClose={onClose} wide>
      <p className="muted small">{t.help}</p>
      <div className={isEmail ? 'fmt-edit' : ''}>
        <div>
          {Object.keys(t.values).map((f) => (
            <div className="field" key={f}>
              <label htmlFor={`fmt-${f}`}>{LABELS[f] || f}</label>
              {f === 'body' || f === 'declaration' || f === 'terms'
                ? <textarea id={`fmt-${f}`} ref={(el) => { refs.current[f] = el; }} rows={f === 'body' ? 16 : 3} value={v[f]} readOnly={!canEdit} onFocus={() => setFocus(f)} onChange={(e) => setV({ ...v, [f]: e.target.value })} />
                : <input id={`fmt-${f}`} ref={(el) => { refs.current[f] = el; }} value={v[f]} readOnly={!canEdit} onFocus={() => setFocus(f)} onChange={(e) => setV({ ...v, [f]: e.target.value })} />}
            </div>
          ))}
          {Object.keys(t.placeholders).length > 0 && (
            <div className="field">
              <label>Placeholders {canEdit && <span className="muted small">— click to insert where the cursor is</span>}</label>
              <div className="ph-list">
                {Object.entries(t.placeholders).map(([k, d]) => (
                  <button type="button" key={k} className="chip" title={d} disabled={!canEdit} onClick={() => insert(k)}>{`{{${k}}}`}</button>
                ))}
              </div>
            </div>
          )}
        </div>
        {isEmail && (
          <div className="fmt-preview">
            <div className="muted small">Preview with sample details</div>
            <div className="fmt-mail">
              <div className="fmt-mail-sub"><strong>{renderTemplate(v.subject, sample)}</strong></div>
              <div className="fmt-mail-body">{renderTemplate(v.body, sample)}</div>
            </div>
          </div>
        )}
      </div>
      {err && <div className="form-error">{err}</div>}
      <div className="form-actions">
        {canEdit && t.customised && <button className="btn ghost" onClick={onReset}>Use original wording</button>}
        <button className="btn ghost" onClick={onClose}>{canEdit ? 'Cancel' : 'Close'}</button>
        {canEdit && <button className="btn primary" disabled={busy} onClick={save}>{busy ? 'Saving…' : 'Save format'}</button>}
      </div>
    </Modal>
  );
}
