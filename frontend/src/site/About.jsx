import { Link } from 'react-router-dom';
import { SITE, WHY_US } from './siteConfig';

export default function About() {
  return (
    <>
      <section className="s-page-head">
        <div className="s-wrap">
          <p className="s-eyebrow">About us</p>
          <h1>Workspaces built on trust</h1>
          <p className="s-lead">We create offices that balance comfort and productivity, so the people inside them can do their best work.</p>
        </div>
      </section>
      <section className="s-band">
        <div className="s-wrap s-split">
          <div className="s-prose">
            <p>The Corporate Canvas provides fully furnished offices, private cabins, meeting rooms and coworking spaces across {SITE.locations.length} locations in Noida. Our clients range from multinational companies and fast-growing Indian businesses to independent professionals and high-net-worth individuals.</p>
            <p>Under the leadership of {SITE.founder}, we have built our name on integrity and fair dealing. We keep our spaces clean, secure and well maintained, and we make moving in simple: bring your laptop, and everything else is ready.</p>
            <p>Whether you need two seats or a full floor, we'll help you find the right fit — and give you the room to grow, or scale down, as your business changes.</p>
            <div className="s-actions">
              <Link className="s-btn" to="/offices">See available offices</Link>
              <Link className="s-btn ghost" to="/contact">Contact us</Link>
            </div>
          </div>
          <div className="s-about-emblem"><img src="/logo-full.jpg" alt={`${SITE.name} — ${SITE.tagline}`} /></div>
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
    </>
  );
}
