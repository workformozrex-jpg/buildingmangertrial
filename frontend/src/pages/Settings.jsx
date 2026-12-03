import { useState } from 'react';
import api from '../api';
import { useAuth } from '../auth';
import { Badge, Confirm, FormModal, Loading, PageHead, useLoad, useToast } from '../components/ui';
import { opts } from '../utils';

export default function Settings() {
  const { can } = useAuth();
  const [changingPw, setChangingPw] = useState(false);
  const toast = useToast();

  return (
    <>
      <PageHead title="Settings">
        <button className="btn" onClick={() => setChangingPw(true)}>Change my password</button>
      </PageHead>
      {can.admin && <Tags />}
      {can.admin && <Users />}
      {!can.admin && <p className="muted">Only admins can manage expense tags and users.</p>}
      {changingPw && (
        <FormModal title="Change password" onClose={() => setChangingPw(false)}
          fields={[
            { name: 'current_password', label: 'Current password', type: 'password', required: true },
            { name: 'password', label: 'New password (min 8 characters)', type: 'password', required: true },
            { name: 'password_confirmation', label: 'Repeat new password', type: 'password', required: true },
          ]}
          onSubmit={async (v) => { await api.post('/me/password', v); toast('Password changed.'); }} />
      )}
    </>
  );
}

function Tags() {
  const toast = useToast();
  const [editing, setEditing] = useState(null);
  const [deleting, setDeleting] = useState(null);
  const { data, reload } = useLoad(() => api.get('/tags').then((r) => r.data), []);
  return (
    <section className="panel">
      <div className="panel-head">
        <h2>Maintenance expense tags</h2>
        <button className="btn small primary" onClick={() => setEditing({ color: '#64748b' })}>+ Add tag</button>
      </div>
      {!data ? <Loading /> : (
        <div className="tag-admin">
          {data.map((t) => (
            <div key={t.id} className="tag-row">
              <span className="tag" style={{ background: t.color }}>{t.name}</span>
              <span className="muted small">{t.expenses_count} expenses</span>
              <button className="btn small ghost" onClick={() => setEditing(t)}>Edit</button>
              <button className="btn small ghost danger-text" onClick={() => setDeleting(t)}>Delete</button>
            </div>
          ))}
        </div>
      )}
      {editing && (
        <FormModal title={editing.id ? 'Edit tag' : 'Add tag'} initial={editing} onClose={() => setEditing(null)}
          fields={[{ name: 'name', label: 'Name', required: true, half: true }, { name: 'color', label: 'Colour', type: 'color', required: true, half: true }]}
          onSubmit={async (v) => { if (editing.id) await api.put(`/tags/${editing.id}`, v); else await api.post('/tags', v); toast('Tag saved.'); reload(); }} />
      )}
      {deleting && <Confirm text={`Delete tag "${deleting.name}"? It will be removed from ${deleting.expenses_count} expenses.`} onClose={() => setDeleting(null)} onYes={async () => { await api.delete(`/tags/${deleting.id}`); reload(); }} />}
    </section>
  );
}

function Users() {
  const toast = useToast();
  const { user: me } = useAuth();
  const [editing, setEditing] = useState(null);
  const { data: users, reload } = useLoad(() => api.get('/users').then((r) => r.data), []);
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);

  const fields = (v) => [
    { name: 'name', label: 'Name', required: true, half: true },
    { name: 'email', label: 'Email', type: 'email', required: true, half: true },
    { name: 'role', label: 'Role', type: 'select', required: true, half: true, options: opts([
      { value: 'admin', label: 'Admin — everything' },
      { value: 'manager', label: 'Manager — assigned buildings' },
      { value: 'accountant', label: 'Accountant — invoices & payments' },
      { value: 'viewer', label: 'Viewer — read only' },
    ]) },
    { name: 'password', label: editing?.id ? 'New password (blank = keep)' : 'Password', type: 'password', required: !editing?.id, half: true },
    { name: 'building_ids', label: 'Buildings this manager can see', type: 'multiselect', options: (buildings || []).map((b) => ({ value: b.id, label: b.name })), hidden: v.role !== 'manager' },
    { name: 'is_active', type: 'checkbox', checkLabel: 'Active (can log in)' },
  ];

  return (
    <section className="panel">
      <div className="panel-head">
        <h2>Users</h2>
        <button className="btn small primary" onClick={() => setEditing({ role: 'manager', is_active: true, building_ids: [] })}>+ Add user</button>
      </div>
      {!users ? <Loading /> : (
        <table className="table stack">
          <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Buildings</th><th>Status</th><th /></tr></thead>
          <tbody>
            {users.map((u) => (
              <tr key={u.id}>
                <td>{u.name}</td><td>{u.email}</td><td>{u.role}</td>
                <td>{u.role === 'manager' ? (u.buildings.map((b) => b.name).join(', ') || 'None') : 'All'}</td>
                <td><Badge status={u.is_active ? 'active' : 'inactive'} /></td>
                <td className="row-actions">
                  <button className="btn small ghost" onClick={() => setEditing({ ...u, password: '', building_ids: u.buildings.map((b) => b.id) })}>Edit</button>
                  {u.id !== me.id && <button className="btn small ghost danger-text" onClick={async () => { await api.delete(`/users/${u.id}`); toast('User deleted.'); reload(); }}>Delete</button>}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      {editing && (
        <FormModal title={editing.id ? `Edit ${editing.name}` : 'Add user'} initial={editing} fields={fields} onClose={() => setEditing(null)}
          onSubmit={async (v) => { if (editing.id) await api.put(`/users/${editing.id}`, v); else await api.post('/users', v); toast('User saved.'); reload(); }} />
      )}
    </section>
  );
}
