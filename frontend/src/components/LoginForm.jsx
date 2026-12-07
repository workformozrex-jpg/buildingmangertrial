import { useState } from 'react';
import api, { errorMessage } from '../api';
import { ROLE_LABEL } from '../auth';
import { FormModal, Modal, useLoad, useToast } from './ui';

export const ROLE_INFO = [
  ['admin', 'Admin', 'Everything, including buildings, tags and logins.'],
  ['manager', 'Building manager (sub-admin)', 'Runs the buildings assigned to them: offices, tenants, invoices, payments, expenses, vendors.'],
  ['accountant', 'Accountant', 'All buildings: invoices, payments, deposits, expenses, cancelling invoices, reports. Cannot change offices or tenants.'],
  ['ca', 'CA (read-only)', 'Sees all accounts and downloads reports (GST summary, sales register, receipts & TDS, expenses). Cannot change anything.'],
  ['tenant', 'Tenant', 'Only their own portal: invoices (PDF), payments, electricity, deposit, lease documents.'],
];

/**
 * Create or edit a login. `initial` may preset role / tenant (e.g. from a tenant's page).
 * After saving, the new or reset password is shown once so the admin can share it.
 */
export default function LoginForm({ initial, onClose, onSaved }) {
  const toast = useToast();
  const [shown, setShown] = useState(null);
  const editing = !!initial?.id;
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  const { data: tenants } = useLoad(() => api.get('/tenants').then((r) => r.data), []);
  const { data: companies } = useLoad(() => api.get('/companies').then((r) => r.data), []);

  if (shown) return <PasswordShown {...shown} onClose={() => { setShown(null); onClose(); }} />;

  const fields = (v) => [
    { name: 'name', label: 'Name', required: true, half: true },
    { name: 'email', label: 'Email (used to sign in)', type: 'email', required: true, half: true },
    { name: 'role', label: 'Access', type: 'select', required: true, half: true, options: ROLE_INFO.map(([value, label]) => ({ value, label })), help: ROLE_INFO.find((r) => r[0] === v.role)?.[2] },
    {
      name: 'portal_scope', label: 'Portal shows', type: 'select', required: true, half: true, hidden: v.role !== 'tenant',
      options: [{ value: 'tenant', label: 'One premises (tenant record)' }, { value: 'company', label: 'Every premises of a company' }],
    },
    {
      name: 'tenant_id', label: 'Tenant record', type: 'select', required: true, half: true, hidden: v.role !== 'tenant' || v.portal_scope === 'company',
      options: (tenants || []).map((t) => ({ value: t.id, label: `${t.name} — ${t.building?.name || ''}` })),
    },
    {
      name: 'company_id', label: 'Company', type: 'select', required: true, half: true, hidden: v.role !== 'tenant' || v.portal_scope !== 'company',
      options: (companies || []).map((c) => ({ value: c.id, label: c.name })),
    },
    {
      name: 'building_ids', label: 'Buildings this manager runs', type: 'multiselect', hidden: v.role !== 'manager',
      options: (buildings || []).map((b) => ({ value: b.id, label: b.name })), emptyText: 'No buildings yet.',
    },
    { name: 'password', label: editing ? 'Set a new password (blank = keep current)' : 'Password (blank = create one automatically)', type: 'password', half: true },
    { name: 'must_change_password', type: 'checkbox', checkLabel: 'Ask them to choose their own password at first sign-in' },
    { name: 'send_email', type: 'checkbox', checkLabel: 'Email the sign-in details to them' },
    { name: 'is_active', type: 'checkbox', checkLabel: 'Login is active (untick to switch off access)' },
  ];

  return (
    <FormModal title={editing ? `Edit login — ${initial.name}` : 'New login'} fields={fields} wide
      initial={{ is_active: true, must_change_password: !editing, send_email: !editing, building_ids: [], ...initial, portal_scope: initial?.company_id ? 'company' : 'tenant', password: '' }}
      submitText={editing ? 'Save' : 'Create login'}
      onSubmit={async (v) => {
        const payload = { ...v, password: v.password || null };
        if (v.role === 'tenant') { if (v.portal_scope === 'company') payload.tenant_id = null; else payload.company_id = null; }
        const { data } = editing ? await api.put(`/users/${initial.id}`, payload) : await api.post('/users', payload);
        onSaved?.();
        if (data.password) {
          setShown({ name: v.name, email: v.email, password: data.password, emailed: data.emailed });
          return false;
        }
        toast('Login saved.');
      }}
      onClose={onClose} />
  );
}

/** Shows a password once, with a copy button. */
export function PasswordShown({ name, email, password, emailed, onClose }) {
  const toast = useToast();
  const text = `Sign-in details for ${name}\nEmail: ${email}\nPassword: ${password}\n${window.location.origin}/login`;
  return (
    <Modal title="Login ready" onClose={onClose}>
      <p>Share these details with <strong>{name}</strong>. The password is shown only now.</p>
      <div className="cred">
        <div><span>Email</span>{email}</div>
        <div><span>Password</span><code>{password}</code></div>
      </div>
      {emailed === true && <p className="good small">The details were also emailed to {email}.</p>}
      {emailed === false && <p className="bad small">The email could not be sent — check mail settings, or share the details yourself.</p>}
      <div className="form-actions">
        <button className="btn" onClick={() => navigator.clipboard.writeText(text).then(() => toast('Copied.'), (e) => toast(errorMessage(e), 'bad'))}>Copy details</button>
        <button className="btn primary" onClick={onClose}>Done</button>
      </div>
    </Modal>
  );
}

export const roleLabel = (r) => ROLE_LABEL[r] || r;
