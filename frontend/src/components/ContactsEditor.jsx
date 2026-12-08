/** More contact persons for a tenant: name, designation, phone, email, and whether they get invoice copies. */
export default function ContactsEditor({ rows, onChange }) {
  const set = (i, k, val) => onChange(rows.map((r, j) => (j === i ? { ...r, [k]: val } : r)));
  return (
    <div className="contacts-editor">
      <label>Other contact persons</label>
      {rows.map((r, i) => (
        <div className="contact-row" key={i}>
          <input placeholder="Name *" aria-label={`Contact ${i + 2} name`} value={r.name || ''} required onChange={(e) => set(i, 'name', e.target.value)} />
          <input placeholder="Designation (e.g. Accounts)" aria-label={`Contact ${i + 2} designation`} value={r.designation || ''} onChange={(e) => set(i, 'designation', e.target.value)} />
          <input type="tel" placeholder="Phone" aria-label={`Contact ${i + 2} phone`} value={r.phone || ''} onChange={(e) => set(i, 'phone', e.target.value)} />
          <input type="email" placeholder="Email" aria-label={`Contact ${i + 2} email`} value={r.email || ''} onChange={(e) => set(i, 'email', e.target.value)} />
          <label className="check small" title="Send this person a copy of invoices and reminders">
            <input type="checkbox" checked={!!r.cc_invoices} disabled={!r.email} onChange={(e) => set(i, 'cc_invoices', e.target.checked)} /> Copy on invoices
          </label>
          <button type="button" className="icon-btn" aria-label={`Remove contact ${i + 2}`} onClick={() => onChange(rows.filter((_, j) => j !== i))}>×</button>
        </div>
      ))}
      <button type="button" className="btn small ghost" onClick={() => onChange([...rows, { name: '', designation: '', phone: '', email: '', cc_invoices: false }])}>+ Add contact person</button>
    </div>
  );
}
