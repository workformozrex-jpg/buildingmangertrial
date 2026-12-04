import { createContext, useContext, useEffect, useState } from 'react';
import api from './api';

const AuthCtx = createContext(null);
export const useAuth = () => useContext(AuthCtx);

export const ROLE_LABEL = {
  admin: 'Admin',
  manager: 'Building manager',
  accountant: 'Accountant',
  ca: 'CA (read-only)',
  tenant: 'Tenant',
};

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [ready, setReady] = useState(false);

  useEffect(() => {
    if (!localStorage.getItem('bm_token')) { setReady(true); return; }
    api.get('/me').then((r) => setUser(r.data)).catch(() => localStorage.removeItem('bm_token')).finally(() => setReady(true));
  }, []);

  async function login(email, password) {
    const { data } = await api.post('/login', { email, password });
    localStorage.setItem('bm_token', data.token);
    setUser(data.user);
  }

  async function logout() {
    try { await api.post('/logout'); } catch { /* token may already be gone */ }
    localStorage.removeItem('bm_token');
    setUser(null);
  }

  const role = user?.role;
  // The server enforces every rule below; these flags only decide which buttons to show.
  const can = {
    property: ['admin', 'manager'].includes(role),             // offices, tenants, vendors
    money: ['admin', 'manager', 'accountant'].includes(role),  // invoices, payments, expenses
    correct: ['admin', 'accountant'].includes(role),           // cancel invoices, delete payments
    reports: ['admin', 'manager', 'accountant', 'ca'].includes(role),
    sensitive: ['admin', 'accountant', 'ca'].includes(role),  // salaries, bank details
    admin: role === 'admin',
    readOnly: role === 'ca',
    tenant: role === 'tenant',
  };

  return <AuthCtx.Provider value={{ user, setUser, ready, login, logout, can }}>{children}</AuthCtx.Provider>;
}
