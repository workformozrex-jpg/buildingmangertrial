import { useState } from 'react';
import { Link } from 'react-router-dom';
import api from '../api';
import { useAuth } from '../auth';
import { buildingDefaults, buildingFieldsFor } from '../components/forms';
import { Badge, Empty, FormModal, Loading, PageHead, useLoad, useToast } from '../components/ui';
import { inr } from '../utils';

export default function Buildings() {
  const { can } = useAuth();
  const toast = useToast();
  const [adding, setAdding] = useState(false);
  const { data, loading, reload } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  const { data: lessors } = useLoad(() => api.get('/lessors').then((r) => r.data).catch(() => []), []);

  return (
    <>
      <PageHead title="Buildings" sub="Each building holds its offices, tenants, invoices and maintenance.">
        {can.admin && <button className="btn primary" onClick={() => setAdding(true)}>+ Add building</button>}
      </PageHead>

      {loading && !data ? <Loading /> : !data?.length ? <Empty>No buildings yet. Add your first building to get started.</Empty> : (
        <div className="building-grid">
          {data.map((b) => {
            const s = b.summary;
            const occ = s.total_offices ? (s.occupied / s.total_offices) * 100 : 0;
            const proc = s.total_offices ? (s.in_process / s.total_offices) * 100 : 0;
            return (
              <Link key={b.id} to={`/buildings/${b.id}`} className="building-card">
                <div className="bc-head">
                  <div>
                    <h2>{b.name}</h2>
                    <div className="muted small">{b.code} · {b.city} · {b.total_floors} floors</div>
                    {lessors?.length > 1 && b.lessor && <div className="small">{b.lessor.name}</div>}
                  </div>
                  {b.status !== 'active' && <Badge status={b.status} />}
                </div>
                <div className="occ-bar" aria-label={`${s.occupancy_pct}% occupied`}>
                  <span className="occ" style={{ width: `${occ}%` }} />
                  <span className="proc" style={{ width: `${proc}%` }} />
                </div>
                <div className="bc-stats">
                  <div><strong>{s.total_offices}</strong><span>offices</span></div>
                  <div><strong>{s.occupied}</strong><span>occupied</span></div>
                  <div><strong>{s.available}</strong><span>available</span></div>
                  <div><strong>{s.in_process}</strong><span>in process</span></div>
                </div>
                <div className="bc-money">
                  <div><span>Rent roll</span>{inr(s.rent_roll)}/mo</div>
                  <div className={s.outstanding > 0 ? 'bad' : ''}><span>Outstanding</span>{inr(s.outstanding)}</div>
                </div>
              </Link>
            );
          })}
        </div>
      )}

      {adding && (
        <FormModal title="Add building" fields={buildingFieldsFor(lessors)} initial={{ ...buildingDefaults, lessor_id: lessors?.find((l) => l.is_default)?.id }} wide
          onSubmit={async (v) => { await api.post('/buildings', v); toast('Building added.'); reload(); }}
          onClose={() => setAdding(false)} />
      )}
    </>
  );
}
