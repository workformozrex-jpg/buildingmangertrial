import { useState } from 'react';
import { Navigate, NavLink, Route, Routes, useLocation } from 'react-router-dom';
import { useAuth } from './auth';
import Login from './pages/Login';
import Dashboard from './pages/Dashboard';
import Buildings from './pages/Buildings';
import BuildingDetail from './pages/BuildingDetail';
import Tenants from './pages/Tenants';
import TenantDetail from './pages/TenantDetail';
import Invoices from './pages/Invoices';
import Expenses from './pages/Expenses';
import Contacts from './pages/Contacts';
import Settings from './pages/Settings';

const NAV = [
  ['/', 'Dashboard'],
  ['/buildings', 'Buildings'],
  ['/tenants', 'Tenants'],
  ['/invoices', 'Invoices'],
  ['/expenses', 'Maintenance'],
  ['/vendors', 'Vendors'],
  ['/employees', 'Employees'],
  ['/settings', 'Settings'],
];

export default function App() {
  const { user, ready, logout } = useAuth();
  const [open, setOpen] = useState(false);
  const loc = useLocation();

  if (!ready) return <div className="empty">Loading…</div>;
  if (!user) {
    return (
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="*" element={<Navigate to="/login" replace state={{ from: loc.pathname }} />} />
      </Routes>
    );
  }

  return (
    <div className={`shell ${open ? 'nav-open' : ''}`}>
      <aside className="sidebar" onClick={() => setOpen(false)}>
        <div className="brand">Building<br />Manager</div>
        <nav>
          {NAV.map(([to, text]) => (
            <NavLink key={to} to={to} end={to === '/'}>{text}</NavLink>
          ))}
        </nav>
        <div className="me">
          <div>{user.name}</div>
          <div className="muted small">{user.role}</div>
          <button className="btn ghost small" onClick={logout}>Log out</button>
        </div>
      </aside>
      <header className="topbar">
        <button className="icon-btn" aria-label="Menu" onClick={() => setOpen((o) => !o)}>☰</button>
        <span>Building Manager</span>
      </header>
      <main className="main">
        <Routes>
          <Route path="/" element={<Dashboard />} />
          <Route path="/buildings" element={<Buildings />} />
          <Route path="/buildings/:id" element={<BuildingDetail />} />
          <Route path="/tenants" element={<Tenants />} />
          <Route path="/tenants/:id" element={<TenantDetail />} />
          <Route path="/invoices" element={<Invoices />} />
          <Route path="/expenses" element={<Expenses />} />
          <Route path="/vendors" element={<Contacts type="vendor" />} />
          <Route path="/employees" element={<Contacts type="employee" />} />
          <Route path="/settings" element={<Settings />} />
          <Route path="/login" element={<Navigate to="/" replace />} />
          <Route path="*" element={<div className="empty">Page not found.</div>} />
        </Routes>
      </main>
    </div>
  );
}
