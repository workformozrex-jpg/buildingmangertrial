import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { FURNISHING_LABEL, SITE, SPACE_LABEL, mapsEmbed, mapsLink, sqft, waLink } from './siteConfig';
import { usePublicOffice } from './usePublicOffices';

export default function OfficeDetail() {
  const { id } = useParams();
  const { data: o, loading, error } = usePublicOffice(id);
  const [shown, setShown] = useState(0);

  if (loading) return <div className="s-wrap s-band"><p className="s-muted">Loading…</p></div>;
  if (error || !o) {
    return (
      <div className="s-wrap s-band">
        <div className="s-empty">
          <h3>{error === 'gone' ? 'This office has just been let.' : "We couldn't load this office."}</h3>
          <p>Have a look at the other offices available right now.</p>
          <Link className="s-btn" to="/offices">See available offices</Link>
        </div>
      </div>
    );
  }

  const title = `Office ${o.unit_no} · ${o.building.name}`;
  const enquiry = `Hello, I'm interested in Office ${o.unit_no} (${sqft(o.carpet_area)}) at ${o.building.name}, ${o.building.address}. Can I come and see it?`;
  const main = o.photos[shown] || o.photos[0];
  const specs = [
    ['Type', SPACE_LABEL[o.space_type] || 'Office'],
    ['Carpet area', sqft(o.carpet_area)],
    o.super_area ? ['Super built-up area', sqft(o.super_area)] : null,
    o.seats ? ['Seats', `${o.seats} workstations`] : null,
    ['Floor', /^\d+$/.test(String(o.floor)) ? `Floor ${o.floor}` : o.floor],
    o.furnishing ? ['Furnishing', FURNISHING_LABEL[o.furnishing] || o.furnishing] : null,
    o.parking_slots ? ['Parking', `${o.parking_slots} slot${o.parking_slots > 1 ? 's' : ''}`] : null,
    ['Rent', o.rent ? `₹${Number(o.rent).toLocaleString('en-IN')} / month + GST` : 'Price on request'],
    ['Availability', o.status === 'in_process' ? 'Available soon' : 'Available now'],
  ].filter(Boolean);

  return (
    <>
      <section className="s-page-head slim">
        <div className="s-wrap">
          <p className="s-crumb"><Link to="/offices">Available offices</Link> / Office {o.unit_no}</p>
          <h1>{title}</h1>
          <p className="s-lead">{o.building.address}</p>
        </div>
      </section>
      <section className="s-band">
        <div className="s-wrap s-detail">
          <div>
            <div className="s-gallery-main">
              {main ? <img src={main.url} alt={main.caption || title} /> : <div className="s-noimg big"><img src="/logo.jpg" alt="" /><span>Photos coming soon</span></div>}
              {main?.caption && <p className="s-caption">{main.caption}</p>}
            </div>
            {o.photos.length > 1 && (
              <div className="s-thumbs">
                {o.photos.map((p, i) => (
                  <button key={p.url} className={i === shown ? 'on' : ''} onClick={() => setShown(i)} aria-label={`Show photo ${i + 1}`}>
                    <img src={p.url} alt="" loading="lazy" />
                  </button>
                ))}
              </div>
            )}
            {o.description && <><h2 className="s-h3">About this office</h2><p className="s-desc">{o.description}</p></>}
            {o.amenities.length > 0 && <><h2 className="s-h3">Included</h2><ul className="s-amenities light">{o.amenities.map((a) => <li key={a}>{a}</li>)}</ul></>}
          </div>
          <aside className="s-side">
            <table className="s-spec-table"><tbody>{specs.map(([k, v]) => <tr key={k}><th>{k}</th><td>{v}</td></tr>)}</tbody></table>
            <a className="s-btn big block" href={waLink(enquiry)} target="_blank" rel="noopener noreferrer">Enquire on WhatsApp</a>
            <a className="s-btn big ghost block" href={SITE.phoneHref}>Call {SITE.phone}</a>
            <a className="s-btn ghost block" href={`mailto:${SITE.email}?subject=${encodeURIComponent(`Enquiry: ${title}`)}&body=${encodeURIComponent(enquiry)}`}>Email us</a>
            <p className="s-muted small">Phone and email: {SITE.phone} · {SITE.email}</p>
            <iframe className="s-map small" title={`Map of ${o.building.address}`} src={mapsEmbed(o.building.address)} loading="lazy" referrerPolicy="no-referrer-when-downgrade" />
            <a className="s-more" href={mapsLink(o.building.address)} target="_blank" rel="noopener noreferrer">Open in Maps →</a>
          </aside>
        </div>
      </section>
    </>
  );
}
