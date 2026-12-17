import { Link } from 'react-router-dom';
import OfficeCard from './OfficeCard';
import { AMENITIES, FEATURES, GENERATOR_URL, SITE, WHY_US, mapsEmbed, mapsLink } from './siteConfig';
import { usePublicOffices } from './usePublicOffices';

export default function Home() {
  const { data, loading } = usePublicOffices();
  const offices = data?.offices || [];
  const photos = offices.flatMap((o) => o.photos.slice(0, 1).map((p) => ({ ...p, o }))).slice(0, 3);
  const seats = offices.reduce((s, o) => s + (o.seats || 0), 0);

  return (
    <>
      <section className="s-hero">
        <div className="s-wrap s-hero-in">
          <div className="s-hero-text">
            <p className="s-eyebrow">Furnished offices in Noida</p>
            <h1>Discover your perfect workspace</h1>
            <p className="s-lead">Private offices, cabins, meeting rooms and coworking seats, ready for you to move in with nothing but a laptop. Comfortable, well-run spaces that help your team do its best work.</p>
            <div className="s-actions">
              <Link className="s-btn big" to="/offices">See offices available now</Link>
              <Link className="s-btn big ghost-light" to="/contact">Book a visit</Link>
              <a className="s-btn big gold" href={GENERATOR_URL}>Rent agreement generator</a>
            </div>
            <ul className="s-hero-stats">
              <li><b>{loading ? '…' : offices.length}</b><span>offices available now</span></li>
              <li><b>{SITE.locations.length}</b><span>locations in Noida</span></li>
              <li><b>24×7</b><span>access & security</span></li>
              {seats > 0 && <li><b>{seats}</b><span>seats ready to move in</span></li>}
            </ul>
          </div>
          <div className={`s-hero-pics n${photos.length}`}>
            {photos.length ? photos.map((p) => (
              <Link key={p.url} to={`/offices/${p.o.id}`} className="s-hero-pic">
                <img src={p.url} alt={p.caption || `Office ${p.o.unit_no}, ${p.o.building.name}`} />
                <span>Office {p.o.unit_no} · {p.o.building.name}</span>
              </Link>
            )) : (
              <div className="s-hero-emblem"><img src="/logo.jpg" alt={`${SITE.name} — ${SITE.tagline}`} /></div>
            )}
          </div>
        </div>
      </section>

      <section className="s-band s-gen">
        <div className="s-wrap s-gen-in">
          <div>
            <p className="s-eyebrow">Moving in?</p>
            <h2 className="s-h2">Prepare your rent agreement online</h2>
            <p>Fill in the company, rent, deposit and lease dates, list what is handed over with the office, and download a ready Word agreement in our standard format — amounts in words, lease end date and deposit balance worked out for you.</p>
          </div>
          <a className="s-btn big gold" href={GENERATOR_URL}>Open the rent agreement generator →</a>
        </div>
      </section>

      <section className="s-band s-locs">
        <div className="s-wrap">
          <h2 className="s-h2">Our locations</h2>
          <ul className="s-loc-list">
            {SITE.locations.map((l) => (
              <li key={l}><a href={mapsLink(l)} target="_blank" rel="noopener noreferrer">{l}</a></li>
            ))}
          </ul>
        </div>
      </section>

      <section className="s-band">
        <div className="s-wrap">
          <div className="s-sec-head">
            <h2 className="s-h2">Available right now</h2>
            <Link to="/offices" className="s-more">All available offices →</Link>
          </div>
          {loading ? <p className="s-muted">Loading offices…</p> : offices.length ? (
            <div className="s-grid">{offices.slice(0, 3).map((o) => <OfficeCard key={o.id} o={o} />)}</div>
          ) : (
            <div className="s-empty">Every office is taken at the moment. <Link to="/contact">Tell us what you need</Link> and we'll call you when one opens up.</div>
          )}
        </div>
      </section>

      <section className="s-band s-dark">
        <div className="s-wrap s-split">
          <div>
            <h2 className="s-h2">Work environments that balance comfort and productivity</h2>
            <p>Led by {SITE.founder}, The Corporate Canvas looks after multinational companies, growing Indian businesses and independent professionals. We run every space on trust and honest dealing, so you can focus on your work.</p>
            <Link className="s-btn ghost-light" to="/about">About us</Link>
          </div>
          <ul className="s-amenities" aria-label="Amenities">
            {AMENITIES.map((a) => <li key={a}>{a}</li>)}
          </ul>
        </div>
      </section>

      <section className="s-band">
        <div className="s-wrap">
          <h2 className="s-h2">What you get</h2>
          <div className="s-features">
            {FEATURES.map(([t, d]) => (
              <div key={t} className="s-feature"><h3>{t}</h3><p>{d}</p></div>
            ))}
          </div>
        </div>
      </section>

      <section className="s-band s-soft">
        <div className="s-wrap">
          <h2 className="s-h2">Why choose us</h2>
          <ol className="s-why">
            {WHY_US.map(([t, d], i) => (
              <li key={t}><span className="s-num">{String(i + 1).padStart(2, '0')}</span><div><h3>{t}</h3><p>{d}</p></div></li>
            ))}
          </ol>
        </div>
      </section>

      <section className="s-band">
        <div className="s-wrap s-split s-visit">
          <div>
            <h2 className="s-h2">Visit us</h2>
            <p className="s-big">{SITE.address}</p>
            <p className="s-muted">{SITE.addressNote}</p>
            <div className="s-actions">
              <a className="s-btn" href={mapsLink()} target="_blank" rel="noopener noreferrer">Open in Maps</a>
              <a className="s-btn ghost" href={SITE.phoneHref}>{SITE.phone}</a>
            </div>
          </div>
          <iframe className="s-map" title={`Map of ${SITE.address}`} src={mapsEmbed()} loading="lazy" referrerPolicy="no-referrer-when-downgrade" />
        </div>
      </section>

      <section className="s-cta">
        <div className="s-wrap">
          <h2>Ready to move into a workspace that works for you?</h2>
          <p>Tell us your team size and preferred location — we usually send a shortlist the same day.</p>
          <div className="s-actions center">
            <Link className="s-btn big gold" to="/offices">See available offices</Link>
            <a className="s-btn big ghost-light" href={SITE.phoneHref}>Call {SITE.phone}</a>
          </div>
        </div>
      </section>
    </>
  );
}
