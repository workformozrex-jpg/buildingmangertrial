import { useState } from 'react';
import { SITE, mapsEmbed, mapsLink, waLink } from './siteConfig';

/** Contact page. The enquiry form opens WhatsApp with the details filled in (nothing is stored on the website). */
export default function Contact() {
  const [v, setV] = useState({ name: '', phone: '', team: '', location: '', note: '' });
  const set = (k) => (e) => setV((x) => ({ ...x, [k]: e.target.value }));
  const message = `Hello, I'm ${v.name || '…'}${v.phone ? ` (${v.phone})` : ''}. I'm looking for an office${v.team ? ` for ${v.team} people` : ''}${v.location ? ` near ${v.location}` : ''}.${v.note ? ` ${v.note}` : ''}`;

  return (
    <>
      <section className="s-page-head">
        <div className="s-wrap">
          <p className="s-eyebrow">Contact</p>
          <h1>Let's find your workspace</h1>
          <p className="s-lead">Tell us your team size and preferred location — we usually send a shortlist the same day. We're available 24×7.</p>
        </div>
      </section>
      <section className="s-band">
        <div className="s-wrap s-split">
          <form className="s-form" onSubmit={(e) => { e.preventDefault(); window.open(waLink(message), '_blank', 'noopener'); }}>
            <h2 className="s-h3">Send an enquiry</h2>
            <label>Your name<input value={v.name} onChange={set('name')} required autoComplete="name" /></label>
            <label>Phone<input value={v.phone} onChange={set('phone')} type="tel" autoComplete="tel" /></label>
            <div className="s-form-row">
              <label>Team size<input value={v.team} onChange={set('team')} inputMode="numeric" placeholder="e.g. 8" /></label>
              <label>Preferred location
                <select value={v.location} onChange={set('location')}>
                  <option value="">Any</option>
                  {SITE.locations.map((l) => <option key={l} value={l}>{l}</option>)}
                </select>
              </label>
            </div>
            <label>Anything else?<textarea rows={3} value={v.note} onChange={set('note')} placeholder="Move-in date, cabins needed, budget…" /></label>
            <button className="s-btn big block">Send on WhatsApp</button>
            <p className="s-muted small">This opens WhatsApp with your message ready to send. Prefer email? Write to <a href={`mailto:${SITE.email}?body=${encodeURIComponent(message)}`}>{SITE.email}</a>.</p>
          </form>
          <div className="s-contact-side">
            <div className="s-contact-item"><span>Call 24×7</span><a href={SITE.phoneHref}>{SITE.phone}</a></div>
            <div className="s-contact-item"><span>Email</span><a href={`mailto:${SITE.email}`}>{SITE.email}</a></div>
            <div className="s-contact-item"><span>Head office</span><p>{SITE.address}<br /><small className="s-muted">{SITE.addressNote}</small></p></div>
            <div className="s-contact-item"><span>Our locations</span>
              <ul className="s-loc-list compact">{SITE.locations.map((l) => <li key={l}><a href={mapsLink(l)} target="_blank" rel="noopener noreferrer">{l}</a></li>)}</ul>
            </div>
            <iframe className="s-map" title={`Map of ${SITE.address}`} src={mapsEmbed()} loading="lazy" referrerPolicy="no-referrer-when-downgrade" />
          </div>
        </div>
      </section>
    </>
  );
}
