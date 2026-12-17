import { useState } from 'react';
import { Link } from 'react-router-dom';
import api, { errorMessage } from '../api';
import { useAuth } from '../auth';
import LoginForm, { PasswordShown, ROLE_INFO, roleLabel } from '../components/LoginForm';
import { Badge, Confirm, FormModal, Loading, Modal, PageHead, Tabs, useLoad, useToast } from '../components/ui';
import { fmtDate } from '../utils';
import ChangePassword from './ChangePassword';
import CompanyProfile from '../components/CompanyProfile';
import Formats from '../components/Formats';
import EmailSettings from '../components/EmailSettings';

export default function Settings() {
  const { can } = useAuth();
  const [changingPw, setChangingPw] = useState(false);
  const staffMoney = can.admin || can.money;
  const [tab, setTab] = useState(() => (new URLSearchParams(window.location.search).get('tab')) || 'general');

  return (
    <>
      <PageHead title="Settings">
        <button className="btn" onClick={() => setChangingPw(true)}>Change my password</button>
      </PageHead>
      {staffMoney && (
        <Tabs value={tab} onChange={setTab} tabs={[
          { value: 'general', label: 'General' },
          ...(can.admin ? [{ value: 'companies', label: 'Companies' }] : []),
          { value: 'emails', label: 'Emails' },
          { value: 'formats', label: 'Invoice & agreement formats' },
        ]} />
      )}
      {tab === 'general' && (
        <>
          {can.admin && <Logins />}
          {can.admin && <Tags />}
          {!can.admin && <p className="muted">Only admins can manage logins and expense tags.</p>}
        </>
      )}
      {tab === 'companies' && can.admin && <CompanyProfile />}
      {tab === 'emails' && staffMoney && <EmailSettings />}
      {tab === 'formats' && staffMoney && <Formats />}
      {changingPw && (
        <Modal title="Change my password" onClose={() => setChangingPw(false)}>
          <ChangePassword />
        </Modal>
      )}
    </>
  );
}

function Logins() {
  const toast = useToast();
  const { user: me } = useAuth();
  const [role, setRole] = useState('');
  const [editing, setEditing] = useState(null);
  const [deleting, setDeleting] = useState(null);
  const [resetting, setResetting] = useState(null);
  const [shown, setShown] = useState(null);
  const { data: users, reload } = useLoad(() => api.get('/users').then((r) => r.data), []);

  const counts = (users || []).reduce((m, u) => ({ ...m, [u.role]: (m[u.role] || 0) + 1 }), {});
  const rows = (users || []).filter((u) => !role || u.role === role);

  async function reset(u, sendEmail) {
    try {
      const { data } = await api.post(`/users/${u.id}/reset-password`, { send_email: sendEmail });
      setShown({ name: u.name, email: u.email, password: data.password, emailed: data.emailed });
      reload();
    } catch (e) {
      toast(errorMessage(e), 'bad');
    }
  }

  return (
    <section className="panel">
      <div className="panel-head">
        <h2>Logins & access</h2>
        <button className="btn small primary" onClick={() => setEditing({ role: 'accountant' })}>+ New login</button>
      </div>

      <div className="role-grid">
        {ROLE_INFO.map(([r, title, text]) => (
          <button key={r} className={`role-card ${role === r ? 'on' : ''}`} onClick={() => setRole(role === r ? '' : r)}>
            <strong>{title}</strong> <span className="count">{counts[r] || 0}</span>
            <span className="muted small">{text}</span>
          </button>
        ))}
      </div>

      {!users ? <Loading /> : (
        <div className="scroll">
          <table className="table stack">
            <thead><tr><th>Name</th><th>Email</th><th>Access</th><th>Scope</th><th>Last sign-in</th><th>Status</th><th /></tr></thead>
            <tbody>
              {rows.map((u) => (
                <tr key={u.id}>
                  <td>{u.name}{u.id === me.id && <span className="muted small"> (you)</span>}</td>
                  <td>{u.email}</td>
                  <td>{roleLabel(u.role)}</td>
                  <td>
                    {u.role === 'manager' ? (u.buildings.map((b) => b.name).join(', ') || 'No buildings yet')
                      : u.role === 'tenant' ? (u.company ? <>All premises of <Link to={`/companies/${u.company.id}`}>{u.company.name}</Link></> : u.tenant ? <Link to={`/tenants/${u.tenant.id}`}>{u.tenant.name}</Link> : 'Not linked')
                        : 'All buildings'}
                  </td>
                  <td className="nowrap">{u.last_login_at ? fmtDate(u.last_login_at) : 'Never'}{u.must_change_password && <div className="small muted">Must set password</div>}</td>
                  <td><Badge status={u.is_active ? 'active' : 'inactive'} /></td>
                  <td className="row-actions">
                    <button className="btn small ghost" onClick={() => setEditing({ ...u, building_ids: u.buildings.map((b) => b.id) })}>Edit</button>
                    {u.id !== me.id && <button className="btn small ghost" onClick={() => setResetting(u)}>Reset password</button>}
                    {u.id !== me.id && <button className="btn small ghost danger-text" onClick={() => setDeleting(u)}>Delete</button>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {editing && <LoginForm initial={editing} onClose={() => setEditing(null)} onSaved={reload} />}
      {resetting && (
        <FormModal title={`Reset password — ${resetting.name}`} submitText="Reset password" initial={{ send_email: true }}
          fields={[{ name: 'send_email', type: 'checkbox', checkLabel: `Email the new password to ${resetting.email}` }]}
          onSubmit={async (v) => { const u = resetting; await reset(u, !!v.send_email); }}
          onClose={() => setResetting(null)}>
          {() => <p className="muted small" style={{ width: '100%' }}>A new password is created, they are signed out everywhere, and they must choose their own password at next sign-in.</p>}
        </FormModal>
      )}
      {shown && <PasswordShown {...shown} onClose={() => setShown(null)} />}
      {deleting && (
        <Confirm text={`Delete the login for ${deleting.name}? They will no longer be able to sign in. Their records are not affected.`}
          onClose={() => setDeleting(null)} onYes={async () => { await api.delete(`/users/${deleting.id}`); toast('Login deleted.'); reload(); }} />
      )}
    </section>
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
