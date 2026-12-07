import { Link } from 'react-router-dom';
import { FURNISHING_LABEL, SPACE_LABEL, sqft, waLink } from './siteConfig';

/** One available office: photo strip, configuration and enquiry buttons. */
export default function OfficeCard({ o }) {
  const title = `Office ${o.unit_no}`;
  const enquiry = `Hello, I'm interested in ${title} (${sqft(o.carpet_area)}) at ${o.building.name}, ${o.building.address}. Is it available for a visit?`;
  return (
    <article className="s-card">
      <div className="s-card-photos" tabIndex={0} aria-label={`Photos of ${title}`}>
        {o.photos.length ? o.photos.map((p, i) => (
          <img key={p.url} src={p.url} alt={p.caption || `${title}, photo ${i + 1}`} loading="lazy" />
        )) : (
          <div className="s-noimg"><img src="/logo.jpg" alt="" /><span>Photos coming soon</span></div>
        )}
      </div>
      {o.photos.length > 1 && <div className="s-card-count">{o.photos.length} photos · swipe</div>}
      <div className="s-card-body">
        <div className="s-card-top">
          <span className="s-type">{SPACE_LABEL[o.space_type] || 'Office'}</span>
          {o.status === 'in_process' ? <span className="s-soon">Available soon</span> : <span className="s-avail">Available now</span>}
        </div>
        <h3><Link to={`/offices/${o.id}`}>{title} · {o.building.name}</Link></h3>
        <p className="s-addr">{o.building.address}</p>
        <ul className="s-specs">
          <li><b>{sqft(o.carpet_area)}</b><span>carpet area</span></li>
          {o.seats ? <li><b>{o.seats}</b><span>seats</span></li> : null}
          <li><b>{/^\d+$/.test(String(o.floor)) ? `Floor ${o.floor}` : o.floor}</b><span>floor</span></li>
          {o.parking_slots ? <li><b>{o.parking_slots}</b><span>parking</span></li> : null}
        </ul>
        {(o.furnishing || o.amenities.length > 0) && (
          <p className="s-amen">{[FURNISHING_LABEL[o.furnishing], ...o.amenities.slice(0, 4)].filter(Boolean).join(' · ')}</p>
        )}
        <div className="s-card-foot">
          <div className="s-price">{o.rent ? <><b>₹{Number(o.rent).toLocaleString('en-IN')}</b><span>/ month + GST</span></> : <span>Price on request</span>}</div>
          <div className="s-card-btns">
            <Link className="s-btn ghost" to={`/offices/${o.id}`}>Details</Link>
            <a className="s-btn" href={waLink(enquiry)} target="_blank" rel="noopener noreferrer">Enquire</a>
          </div>
        </div>
      </div>
    </article>
  );
}
