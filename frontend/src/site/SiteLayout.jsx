import { useEffect, useState } from 'react';
import { Link, NavLink, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../auth';
import { SITE, GENERATOR_URL } from './siteConfig';
import PoweredBy from '../components/PoweredBy';
import './site.css';

/** Header, footer and page frame for the public website. */
export default function SiteLayout() {
  const { user } = useAuth();
  const [open, setOpen] = useState(false);
  const loc = useLocation();

  useEffect(() => { setOpen(false); window.scrollTo(0, 0); }, [loc.pathname]);

  const appHref = user ? (user.role === 'tenant' ? '/portal' : '/dashboard') : '/login';

  return (
    <div className="site">
      <header className="s-head">
        <div className="s-wrap s-head-in">
          <Link to="/" className="s-brand" aria-label={`${SITE.name} home`}>
            <img src="/logo.jpg" alt="" width="52" height="52" />
            <span>
              <b>{SITE.name}</b>
              <small>{SITE.tagline}</small>
            </span>
          </Link>
          <button className="s-burger" aria-label="Menu" aria-expanded={open} onClick={() => setOpen((o) => !o)}>
            <span /><span /><span />
          </button>
          <nav className={`s-nav ${open ? 'open' : ''}`} aria-label="Main">
            <NavLink to="/" end>Home</NavLink>
            <NavLink to="/offices">Available offices</NavLink>
            <NavLink to="/about">About us</NavLink>
            <a href={GENERATOR_URL}>Rent agreement</a>
            <NavLink to="/contact">Contact</NavLink>
            <a className="s-call" href={SITE.phoneHref}>Call 24×7</a>
            <Link className="s-login" to={appHref}>{user ? 'Open app' : 'Login'}</Link>
          </nav>
        </div>
      </header>

      <main><Outlet /></main>

      <footer className="s-foot">
        <div className="s-wrap s-foot-grid">
          <div>
            <div className="s-brand s-brand-foot">
              <img src="/logo.jpg" alt="" width="44" height="44" />
              <span><b>{SITE.name}</b><small>{SITE.tagline}</small></span>
            </div>
            <p>Fully furnished offices, private cabins, meeting rooms and coworking spaces across Noida.</p>
          </div>
          <div>
            <h4>Explore</h4>
            <Link to="/offices">Available offices</Link>
            <Link to="/about">About us</Link>
            <Link to="/contact">Contact</Link>
            <a href={GENERATOR_URL}>Rent agreement generator</a>
            <Link to="/login">Tenant & staff login</Link>
          </div>
          <div>
            <h4>Get in touch</h4>
            <a href={SITE.phoneHref}>{SITE.phone}</a>
            <a href={`mailto:${SITE.email}`}>{SITE.email}</a>
            <span>{SITE.address}</span>
            <span className="s-muted">Available 24×7</span>
          </div>
        </div>
        <div className="s-wrap s-copy">
          <span>© {new Date().getFullYear()} {SITE.name}. All rights reserved.</span>
          <PoweredBy className="on-dark" />
        </div>
      </footer>
    </div>
  );
}
