import { useState } from 'react';
import { Navigate, NavLink, Route, Routes, useLocation } from 'react-router-dom';
import { ROLE_LABEL, useAuth } from './auth';
import Login from './pages/Login';
import ChangePassword from './pages/ChangePassword';
import Dashboard from './pages/Dashboard';
import Buildings from './pages/Buildings';
import BuildingDetail from './pages/BuildingDetail';
import Tenants from './pages/Tenants';
import TenantDetail from './pages/TenantDetail';
import Invoices from './pages/Invoices';
import Expenses from './pages/Expenses';
import Contacts from './pages/Contacts';
import Reports from './pages/Reports';
import Settings from './pages/Settings';
import Portal from './pages/Portal';
import Companies from './pages/Companies';
import CompanyDetail from './pages/CompanyDetail';
import Partners from './pages/Partners';
import VendorDetail from './pages/VendorDetail';
import PartnerDetail from './pages/PartnerDetail';
import PoweredBy from './components/PoweredBy';
import SiteLayout from './site/SiteLayout';
import Home from './site/Home';
import Offices from './site/Offices';
import OfficeDetail from './site/OfficeDetail';
import About from './site/About';
import Contact from './site/Contact';

/** [path, label, roles that see it] */
const NAV = [
  ['/dashboard', 'Dashboard', ['admin', 'manager', 'accountant', 'ca']],
  ['/buildings', 'Buildings', ['admin', 'manager', 'accountant', 'ca']],
  ['/tenants', 'Tenants', ['admin', 'manager', 'accountant', 'ca']],
  ['/companies', 'Companies', ['admin', 'manager', 'accountant', 'ca']],
  ['/invoices', 'Invoices', ['admin', 'manager', 'accountant', 'ca']],
  ['/partners', 'Partners', ['admin', 'accountant', 'ca']],
  ['/expenses', 'Maintenance', ['admin', 'manager', 'accountant', 'ca']],
  ['/reports', 'Reports', ['admin', 'manager', 'accountant', 'ca']],
  ['/vendors', 'Vendors', ['admin', 'manager', 'accountant', 'ca']],
  ['/employees', 'Employees', ['admin', 'manager', 'accountant', 'ca']],
  ['/settings', 'Settings', ['admin', 'manager', 'accountant', 'ca']],
];

/**
 * Public website: /, /offices, /offices/:id, /about, /contact — open to everyone.
 * Sign-in: /login. Everything else is the app and needs a login.
 */
export default function App() {
  return (
    <Routes>
      <Route element={<SiteLayout />}>
        <Route path="/" element={<Home />} />
        <Route path="/offices" element={<Offices />} />
        <Route path="/offices/:id" element={<OfficeDetail />} />
        <Route path="/about" element={<About />} />
        <Route path="/contact" element={<Contact />} />
      </Route>
      <Route path="/login" element={<LoginRoute />} />
      <Route path="*" element={<AppArea />} />
    </Routes>
  );
}

const home = (user) => (user.role === 'tenant' ? '/portal' : '/dashboard');

function LoginRoute() {
  const { user, ready } = useAuth();
  if (!ready) return <div className="empty">Loading…</div>;
  return user ? <Navigate to={home(user)} replace /> : <Login />;
}

function AppArea() {
  const { user, ready, logout } = useAuth();
  const [open, setOpen] = useState(false);
  const loc = useLocation();

  if (!ready) return <div className="empty">Loading…</div>;
  if (!user) return <Navigate to="/login" replace state={{ from: loc.pathname }} />;

  // First sign-in with a temporary password: choose a new one before anything else.
  if (user.must_change_password) return <ChangePassword forced />;

  // Tenants only ever see their own portal.
  if (user.role === 'tenant') {
    return (
      <Routes>
        <Route path="/portal" element={<Portal />} />
        <Route path="/settings" element={<Portal tab="password" />} />
        <Route path="*" element={<Navigate to="/portal" replace />} />
      </Routes>
    );
  }

  return (
    <div className={`shell ${open ? 'nav-open' : ''}`}>
      <aside className="sidebar" onClick={() => setOpen(false)}>
        <div className="brand"><img src="/logo.jpg" alt="" width="44" height="44" /><span>The Corporate Canvas<small>Your Perfect Workspace</small></span></div>
        <nav>
          {NAV.filter(([, , roles]) => roles.includes(user.role)).map(([to, text]) => (
            <NavLink key={to} to={to}>{text}</NavLink>
          ))}
          <a href="/" target="_blank" rel="noopener" className="site-link">View website ↗</a>
        </nav>
        <div className="me">
          <div>{user.name}</div>
          <div className="muted small">{ROLE_LABEL[user.role] || user.role}</div>
          <button className="btn ghost small" onClick={logout}>Log out</button>
        </div>
      </aside>
      <header className="topbar">
        <button className="icon-btn" aria-label="Menu" onClick={() => setOpen((o) => !o)}>☰</button>
        <img src="/logo.jpg" alt="" width="28" height="28" className="top-logo" />
        <span>The Corporate Canvas</span>
      </header>
      <main className="main">
        {user.role === 'ca' && <div className="readonly-note">You have read-only access as CA. Download accounts from <NavLink to="/reports">Reports</NavLink>.</div>}
        <Routes>
          <Route path="/dashboard" element={<Dashboard />} />
          <Route path="/buildings" element={<Buildings />} />
          <Route path="/buildings/:id" element={<BuildingDetail />} />
          <Route path="/tenants" element={<Tenants />} />
          <Route path="/tenants/:id" element={<TenantDetail />} />
          <Route path="/companies" element={<Companies />} />
          <Route path="/companies/:id" element={<CompanyDetail />} />
          <Route path="/partners" element={<Partners />} />
          <Route path="/partners/:id" element={<PartnerDetail />} />
          <Route path="/invoices" element={<Invoices />} />
          <Route path="/expenses" element={<Expenses />} />
          <Route path="/reports" element={<Reports />} />
          <Route path="/vendors" element={<Contacts type="vendor" />} />
          <Route path="/vendors/:id" element={<VendorDetail />} />
          <Route path="/employees" element={<Contacts type="employee" />} />
          <Route path="/settings" element={<Settings />} />
          <Route path="/portal" element={<Navigate to="/dashboard" replace />} />
          <Route path="*" element={<div className="empty">Page not found. <NavLink to="/dashboard">Go to the dashboard</NavLink></div>} />
        </Routes>
        <PoweredBy />
      </main>
    </div>
  );
}
