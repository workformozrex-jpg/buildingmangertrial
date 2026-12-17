import { useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import api from '../api';
import { inr, today } from '../utils';
import { FormModal, useLoad, useToast } from './ui';

/**
 * Move a tenant to another building (or to other offices): ends the old lease the day before the move,
 * starts a new tenant record on the move date, carries the deposit and portal logins across.
 */
export default function MoveTenant({ tenant, onClose }) {
  const toast = useToast();
  const nav = useNavigate();
  const { data: buildings } = useLoad(() => api.get('/buildings').then((r) => r.data), []);
  const lease = tenant.lease || {};
  const dep = tenant.deposit;
  const held = dep ? Number(dep.amount_received || 0) - Number(dep.refund_amount || 0) - Number(dep.total_deductions || 0) : 0;

  // Offices of the chosen building, fetched once per building when it is picked.
  const [officeMap, setOfficeMap] = useState({});
  const asked = useRef(new Set());
  function loadOffices(bid) {
    if (!bid || asked.current.has(bid)) return;
    asked.current.add(bid);
    api.get(`/buildings/${bid}/offices`).then(({ data }) => setOfficeMap((m) => ({ ...m, [bid]: data })));
  }

  const fields = (v) => {
    if (v.building_id) queueMicrotask(() => loadOffices(v.building_id));
    const offices = (officeMap[v.building_id] || []).filter((o) => !o.current_tenant || o.current_tenant.id === tenant.id)
      .filter((o) => ['available', 'in_process'].includes(o.status) || o.current_tenant?.id === tenant.id);
    const picked = offices.filter((o) => (v.office_ids || []).includes(o.id));
    const asking = picked.reduce((s, o) => s + Number(o.asking_rent), 0);
    const deductions = (v.deductions || []).reduce((s, d) => s + Number(d.amount || 0), 0);
    return [
      { section: 'Where to' },
      { name: 'building_id', label: 'New building', type: 'select', required: true, options: (buildings || []).map((b) => ({ value: b.id, label: b.name + (b.id === tenant.building_id ? ' (same building, other offices)' : '') })) },
      {
        name: 'office_ids', label: 'New offices', type: 'multiselect', required: true, hidden: !v.building_id,
        options: offices.map((o) => ({ value: o.id, label: `${o.unit_no} · Floor ${o.floor} · ${Number(o.carpet_area)} sq ft` })),
        emptyText: officeMap[v.building_id] ? 'No free offices in this building.' : 'Loading offices…',
      },
      { name: 'move_date', label: 'Move date (first day in the new office)', type: 'date', required: true, half: true, help: 'The old lease ends the day before.' },
      { name: 'end_date', label: 'New lease end', type: 'date', required: true, half: true },
      { name: 'monthly_rent', label: 'New monthly rent (₹)', type: 'money', required: true, half: true, help: asking ? `Asking rent of chosen offices: ${inr(asking)}` : '' },
      { name: 'cam_charge', label: 'New CAM (₹ / month)', type: 'money', half: true },
      { section: 'Security deposit' },
      {
        name: 'deposit_action', label: dep ? `Current deposit held: ${inr(held)}` : 'No deposit recorded on the old tenancy', type: 'select', required: true,
        options: dep ? [
          { value: 'transfer', label: 'Transfer it to the new office' },
          { value: 'refund', label: 'Refund it (and take a new deposit)' },
          { value: 'keep', label: 'Leave it on the old record for now' },
        ] : [{ value: 'keep', label: 'Record a new deposit below (optional)' }],
      },
      {
        name: 'deposit_amount', label: v.deposit_action === 'transfer' ? 'New deposit amount (₹, blank = carry over)' : 'New deposit amount (₹)', type: 'money', half: true,
        help: v.deposit_action === 'transfer' ? `Carried over: ${inr(Math.max(held - deductions, 0))}` : '',
      },
      { section: 'Portal' },
      { name: 'move_logins', type: 'checkbox', checkLabel: "Move this tenant's portal login to the new office" },
    ];
  };

  return (
    <FormModal title={`Move ${tenant.name} to another building`} wide submitText="Move tenant"
      fields={fields}
      initial={{
        building_id: null, office_ids: [], move_date: today(), end_date: lease.end_date?.slice(0, 10),
        monthly_rent: lease.monthly_rent, cam_charge: lease.cam_charge, deposit_action: dep ? 'transfer' : 'keep', move_logins: true, deductions: [],
      }}
      onSubmit={async (v) => {
        const { data } = await api.post(`/tenants/${tenant.id}/move`, { ...v, office_ids: (v.office_ids || []).map(Number), deposit_amount: v.deposit_amount || null });
        toast(data.message);
        if (data.warning) toast(data.warning, 'bad');
        nav(`/tenants/${data.tenant_id}`);
      }}
      onClose={onClose}>
      {(v, setV) => (
        <div className="field">
          <label>Deposit deductions before moving (damage, repainting…)</label>
          {(v.deductions || []).map((d, i) => (
            <div className="line-row" key={i} style={{ gridTemplateColumns: 'minmax(0,1fr) 140px 40px' }}>
              <input placeholder="Reason" value={d.reason} required onChange={(e) => setV((x) => ({ ...x, deductions: x.deductions.map((y, j) => (j === i ? { ...y, reason: e.target.value } : y)) }))} />
              <input type="number" step="any" placeholder="Amount ₹" value={d.amount} required onChange={(e) => setV((x) => ({ ...x, deductions: x.deductions.map((y, j) => (j === i ? { ...y, amount: e.target.value } : y)) }))} />
              <button type="button" className="icon-btn" aria-label="Remove" onClick={() => setV((x) => ({ ...x, deductions: x.deductions.filter((_, j) => j !== i) }))}>×</button>
            </div>
          ))}
          <button type="button" className="btn small ghost" onClick={() => setV((x) => ({ ...x, deductions: [...(x.deductions || []), { reason: '', amount: '' }] }))} disabled={!dep}>+ Add deduction</button>
          <p className="muted small">The old tenancy keeps its invoices and payment history; unpaid invoices there can still be collected. Both records are grouped under the same company.</p>
        </div>
      )}
    </FormModal>
  );
}
