import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { errorMessage, fieldErrors } from '../api';
import { label } from '../utils';

/* ---------------- Toasts ---------------- */
const ToastCtx = createContext(() => {});
export const useToast = () => useContext(ToastCtx);

export function ToastProvider({ children }) {
  const [items, setItems] = useState([]);
  const push = useCallback((text, kind = 'ok') => {
    const id = Math.random().toString(36).slice(2);
    setItems((x) => [...x, { id, text, kind }]);
    setTimeout(() => setItems((x) => x.filter((i) => i.id !== id)), 4500);
  }, []);
  return (
    <ToastCtx.Provider value={push}>
      {children}
      <div className="toasts">
        {items.map((t) => (
          <div key={t.id} className={`toast ${t.kind}`}>{t.text}</div>
        ))}
      </div>
    </ToastCtx.Provider>
  );
}

/* ---------------- Small pieces ---------------- */
export function Badge({ status, children }) {
  return <span className={`badge b-${status}`}>{children || label(status)}</span>;
}

export function Card({ title, value, sub, tone }) {
  return (
    <div className={`card ${tone || ''}`}>
      <div className="card-title">{title}</div>
      <div className="card-value">{value}</div>
      {sub && <div className="card-sub">{sub}</div>}
    </div>
  );
}

export function Empty({ children }) {
  return <div className="empty">{children}</div>;
}

export function Loading() {
  return <div className="empty">Loading…</div>;
}

export function Tabs({ tabs, value, onChange }) {
  return (
    <div className="tabs" role="tablist">
      {tabs.map((t) => (
        <button key={t.value} role="tab" aria-selected={value === t.value} className={value === t.value ? 'on' : ''} onClick={() => onChange(t.value)}>
          {t.label}
          {t.count != null && <span className="count">{t.count}</span>}
        </button>
      ))}
    </div>
  );
}

export function PageHead({ title, sub, children }) {
  return (
    <div className="page-head">
      <div>
        <h1>{title}</h1>
        {sub && <p className="muted">{sub}</p>}
      </div>
      <div className="actions">{children}</div>
    </div>
  );
}

/* ---------------- Modal ---------------- */
export function Modal({ title, onClose, children, wide }) {
  useEffect(() => {
    const onKey = (e) => e.key === 'Escape' && onClose();
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [onClose]);
  return (
    <div className="overlay" onMouseDown={(e) => e.target === e.currentTarget && onClose()}>
      <div className={`modal ${wide ? 'wide' : ''}`} role="dialog" aria-modal="true" aria-label={title}>
        <div className="modal-head">
          <h2>{title}</h2>
          <button className="icon-btn" onClick={onClose} aria-label="Close">×</button>
        </div>
        <div className="modal-body">{children}</div>
      </div>
    </div>
  );
}

export function Confirm({ text, onYes, onClose, yes = 'Delete' }) {
  const [busy, setBusy] = useState(false);
  return (
    <Modal title="Please confirm" onClose={onClose}>
      <p>{text}</p>
      <div className="form-actions">
        <button className="btn ghost" onClick={onClose}>Cancel</button>
        <button className="btn danger" disabled={busy} onClick={async () => { setBusy(true); try { await onYes(); onClose(); } finally { setBusy(false); } }}>
          {yes}
        </button>
      </div>
    </Modal>
  );
}

/* ---------------- Form fields ---------------- */
function get(obj, path) {
  return path.split('.').reduce((o, k) => (o == null ? undefined : o[k]), obj);
}
function set(obj, path, value) {
  const keys = path.split('.');
  const copy = { ...obj };
  let cur = copy;
  keys.slice(0, -1).forEach((k) => { cur[k] = { ...(cur[k] || {}) }; cur = cur[k]; });
  cur[keys.at(-1)] = value;
  return copy;
}

export function Field({ f, values, setValues, error }) {
  const v = get(values, f.name);
  const onChange = (val) => setValues((old) => set(old, f.name, val));
  const id = `f-${f.name.replace(/\./g, '-')}`;
  let input;
  if (f.type === 'select') {
    input = (
      <select id={id} value={v ?? ''} required={f.required} onChange={(e) => onChange(e.target.value === '' ? null : e.target.value)}>
        {!f.required && <option value="">—</option>}
        {f.required && v == null && <option value="">Select…</option>}
        {f.options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
      </select>
    );
  } else if (f.type === 'multiselect') {
    const arr = (v || []).map(String);
    input = (
      <div className="chips-select" id={id}>
        {f.options.length === 0 && <span className="muted">{f.emptyText || 'Nothing to choose.'}</span>}
        {f.options.map((o) => {
          const on = arr.includes(String(o.value));
          return (
            <button type="button" key={o.value} className={`chip ${on ? 'on' : ''}`} style={o.color && on ? { background: o.color, borderColor: o.color, color: '#fff' } : undefined}
              onClick={() => onChange(on ? arr.filter((x) => x !== String(o.value)).map(Number) : [...arr.map(Number), Number(o.value)])}>
              {o.label}
            </button>
          );
        })}
      </div>
    );
  } else if (f.type === 'textarea') {
    input = <textarea id={id} rows={f.rows || 3} value={v ?? ''} required={f.required} onChange={(e) => onChange(e.target.value)} />;
  } else if (f.type === 'checkbox') {
    input = (
      <label className="check">
        <input type="checkbox" checked={!!v} onChange={(e) => onChange(e.target.checked)} /> {f.checkLabel || f.label}
      </label>
    );
  } else if (f.type === 'money') {
    // Whole rupees only, never negative: no minus sign, decimal point or exponent.
    input = (
      <input id={id} type="number" inputMode="numeric" step="1" min={f.min ?? 0} value={wholeRupees(v) ?? ''} required={f.required} placeholder={f.placeholder}
        onKeyDown={(e) => { if (['-', '+', '.', ',', 'e', 'E'].includes(e.key)) e.preventDefault(); }}
        onPaste={(e) => { const t = e.clipboardData.getData('text').replace(/[₹,\s]/g, ''); if (!/^\d+$/.test(t)) { e.preventDefault(); } }}
        onWheel={(e) => e.currentTarget.blur()}
        onChange={(e) => onChange(e.target.value === '' ? null : e.target.value)} />
    );
  } else {
    input = (
      <input id={id} type={f.type || 'text'} value={v ?? ''} required={f.required} step={f.type === 'number' ? f.step || 'any' : undefined}
        min={f.min} max={f.max} placeholder={f.placeholder}
        onChange={(e) => onChange(f.type === 'number' ? (e.target.value === '' ? null : e.target.value) : e.target.value)} />
    );
  }
  return (
    <div className={`field ${f.half ? 'half' : ''} ${f.third ? 'third' : ''} ${error ? 'has-error' : ''}`}>
      {f.type !== 'checkbox' && <label htmlFor={id}>{f.label}{f.required && <span className="req"> *</span>}</label>}
      {input}
      {f.help && <div className="help">{f.help}</div>}
      {error && <div className="error-text">{error}</div>}
    </div>
  );
}

/**
 * Generic form in a modal.
 * fields: [{ name, label, type, options, required, half, help, section }]
 * onSubmit(values) → promise; validation errors from Laravel are shown under each field.
 */
/** "9600.00" from the server → "9600"; anything else unchanged. */
function wholeRupees(v) {
  if (v === null || v === undefined) return v;
  const s = String(v).trim();
  return /^\d+\.0+$/.test(s) ? s.replace(/\.0+$/, '') : v;
}

/** Same values with whole-rupee amounts tidied (9600.00 → 9600). */
export function tidyMoney(fields, values) {
  let out = values;
  for (const f of fields) if (f.type === 'money') { const v = get(out, f.name); const w = wholeRupees(v); if (w !== v) out = set(out, f.name, w); }
  return out;
}

/** Problems with whole-rupee amount fields, by field name. */
export function moneyErrors(fields, values) {
  const out = {};
  for (const f of fields) {
    if (f.type !== 'money') continue;
    const v = wholeRupees(get(values, f.name));
    if (v === null || v === undefined || v === '') continue;
    if (!/^\d+$/.test(String(v).trim())) out[f.name] = 'Enter a whole number of rupees (no paise, no minus).';
    else if (f.min && Number(v) < f.min) out[f.name] = `Must be at least ₹${f.min}.`;
    else if (f.max != null && Number(v) > f.max) out[f.name] = `Cannot be more than ₹${Number(f.max).toLocaleString('en-IN')}.`;
  }
  return out;
}

export function FormModal({ title, fields, initial, onSubmit, onClose, submitText = 'Save', wide, children }) {
  const [values, setValues] = useState(initial || {});
  const [errors, setErrors] = useState({});
  const [msg, setMsg] = useState('');
  const [busy, setBusy] = useState(false);
  const visible = (typeof fields === 'function' ? fields(values) : fields).filter((f) => !f.hidden);

  async function submit(e) {
    e.preventDefault();
    const bad = moneyErrors(visible, values);
    if (Object.keys(bad).length) { setErrors(bad); setMsg('Please fix the amounts marked in red.'); return; }
    const clean = tidyMoney(visible, values);
    setBusy(true);
    setErrors({});
    setMsg('');
    try {
      // onSubmit may return false to keep the form open (e.g. when it shows a follow-up screen itself).
      if ((await onSubmit(clean)) !== false) onClose();
    } catch (err) {
      setErrors(fieldErrors(err));
      setMsg(errorMessage(err));
    } finally {
      setBusy(false);
    }
  }

  return (
    <Modal title={title} onClose={onClose} wide={wide}>
      <form onSubmit={submit} className="form">
        {visible.map((f) =>
          f.section ? <h3 key={f.section} className="form-section">{f.section}</h3>
            : f.type === 'custom' ? <div key={f.name} className="field">{f.render(values, setValues)}</div>
            : <Field key={f.name} f={f} values={values} setValues={setValues} error={errors[f.name]} />,
        )}
        {children && children(values, setValues)}
        {msg && <div className="form-error">{msg}</div>}
        <div className="form-actions">
          <button type="button" className="btn ghost" onClick={onClose}>Cancel</button>
          <button className="btn primary" disabled={busy}>{busy ? 'Saving…' : submitText}</button>
        </div>
      </form>
    </Modal>
  );
}

/* ---------------- Data hook ---------------- */
export function useLoad(fn, deps = []) {
  const [data, setData] = useState(null);
  const [error, setError] = useState('');
  const [loading, setLoading] = useState(true);
  const reload = useCallback(async () => {
    setLoading(true);
    try {
      setData(await fn());
      setError('');
    } catch (e) {
      setError(errorMessage(e));
    } finally {
      setLoading(false);
    }
  }, deps);
  useEffect(() => { reload(); }, [reload]);
  return { data, error, loading, reload, setData };
}
