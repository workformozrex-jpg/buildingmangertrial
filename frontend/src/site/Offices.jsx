import { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import OfficeCard from './OfficeCard';
import { SITE, SPACE_LABEL, waLink } from './siteConfig';
import { usePublicOffices } from './usePublicOffices';

const SIZES = [
  ['', 'Any size'],
  ['small', 'Up to 10 seats'],
  ['medium', '11–30 seats'],
  ['large', 'More than 30 seats'],
];
const bySize = (o, s) => {
  if (!s) return true;
  const n = o.seats || Math.round(o.carpet_area / 60); // about 60 sq ft per seat when seats aren't given
  return s === 'small' ? n <= 10 : s === 'medium' ? n > 10 && n <= 30 : n > 30;
};

/** Offices available right now, live from the app. */
export default function Offices() {
  const { data, loading, error } = usePublicOffices();
  const [f, setF] = useState({ building: '', type: '', size: '', sort: 'area-asc' });
  const set = (k) => (e) => setF((x) => ({ ...x, [k]: e.target.value }));

  const list = useMemo(() => {
    const rows = (data?.offices || []).filter((o) => (!f.building || String(o.building.id) === f.building) && (!f.type || o.space_type === f.type) && bySize(o, f.size));
    const key = { 'area-asc': (a, b) => a.carpet_area - b.carpet_area, 'area-desc': (a, b) => b.carpet_area - a.carpet_area, 'rent-asc': (a, b) => (a.rent || 0) - (b.rent || 0) }[f.sort];
    return [...rows].sort(key);
  }, [data, f]);

  const types = [...new Set((data?.offices || []).map((o) => o.space_type))];

  return (
    <>
      <section className="s-page-head">
        <div className="s-wrap">
          <p className="s-eyebrow">Live availability</p>
          <h1>Offices available now</h1>
          <p className="s-lead">{loading ? 'Checking what is free…' : `${data?.offices.length || 0} office${data?.offices.length === 1 ? '' : 's'} ready to move in across ${data?.buildings.length || 0} location${data?.buildings.length === 1 ? '' : 's'}. This list updates as soon as an office is let or becomes free.`}</p>
        </div>
      </section>

      <section className="s-band">
        <div className="s-wrap">
          <div className="s-filters" role="search">
            <label>Location
              <select value={f.building} onChange={set('building')}>
                <option value="">All locations</option>
                {(data?.buildings || []).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
              </select>
            </label>
            <label>Type
              <select value={f.type} onChange={set('type')}>
                <option value="">All types</option>
                {types.map((t) => <option key={t} value={t}>{SPACE_LABEL[t] || t}</option>)}
              </select>
            </label>
            <label>Team size
              <select value={f.size} onChange={set('size')}>
                {SIZES.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
              </select>
            </label>
            <label>Sort
              <select value={f.sort} onChange={set('sort')}>
                <option value="area-asc">Smallest first</option>
                <option value="area-desc">Largest first</option>
                {data?.show_rent && <option value="rent-asc">Lowest rent first</option>}
              </select>
            </label>
          </div>

          {error && <div className="s-empty">We couldn't load the offices just now. Please call {SITE.phone} or try again shortly.</div>}
          {loading ? <p className="s-muted">Loading offices…</p> : !error && (list.length ? (
            <div className="s-grid">{list.map((o) => <OfficeCard key={o.id} o={o} />)}</div>
          ) : (
            <div className="s-empty">
              <h3>{data?.offices.length ? 'No office matches these filters.' : 'All our offices are taken right now.'}</h3>
              <p>Tell us your team size and preferred location and we'll call you as soon as something suitable opens up.</p>
              <div className="s-actions center">
                <a className="s-btn" href={waLink('Hello, I am looking for an office. Team size: , preferred location: ')} target="_blank" rel="noopener noreferrer">Message us on WhatsApp</a>
                <a className="s-btn ghost" href={SITE.phoneHref}>Call {SITE.phone}</a>
              </div>
            </div>
          ))}
          <p className="s-muted s-note">Don't see the right fit? We have more spaces coming up — <Link to="/contact">get in touch</Link>.</p>
        </div>
      </section>
    </>
  );
}
