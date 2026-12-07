import api from '../api';
import { tenantDefaults, tenantFields } from './forms';
import { FormModal, Loading, Modal, useLoad, useToast } from './ui';

/** Add or edit a tenant + lease. Office choices: free offices in the building plus the tenant's own. */
export default function TenantForm({ buildingId, tenant, onClose, onSaved }) {
  const toast = useToast();
  const { data: offices } = useLoad(() => api.get(`/buildings/${buildingId}/offices`).then((r) => r.data), [buildingId]);
  const { data: companies } = useLoad(() => api.get('/companies').then((r) => r.data), []);

  if (!offices) return <Modal title="Tenant" onClose={onClose}><Loading /></Modal>;

  const mine = new Set((tenant?.lease?.offices || []).map((o) => o.id));
  const choices = offices.filter((o) => mine.has(o.id) || (!o.current_tenant && ['available', 'in_process'].includes(o.status)));

  const initial = tenant
    ? {
      ...tenant,
      office_ids: [...mine],
      lease: { ...tenantDefaults.lease, ...(tenant.lease || {}), start_date: tenant.lease?.start_date?.slice(0, 10), end_date: tenant.lease?.end_date?.slice(0, 10), move_out_date: tenant.lease?.move_out_date?.slice(0, 10) },
    }
    : { ...tenantDefaults, lease: { ...tenantDefaults.lease }, deposit: {}, office_ids: [], building_id: buildingId };

  // Show the asking rent of the chosen offices as a hint; it is used if rent is left blank.
  const asking = (ids) => {
    const picked = offices.filter((o) => (ids || []).includes(o.id));
    return {
      rent: picked.reduce((s, o) => s + Number(o.asking_rent), 0),
      cam: picked.reduce((s, o) => s + Number(o.cam_charge || 0), 0),
    };
  };
  const fields = (v) => tenantFields(choices, !!tenant, companies || []).map((f) => {
    const a = asking(v.office_ids);
    if (f.name === 'lease.monthly_rent' && a.rent) return { ...f, required: false, help: `Asking rent of chosen offices: ₹${a.rent.toLocaleString('en-IN')} (used if left blank)` };
    if (f.name === 'lease.cam_charge' && a.cam) return { ...f, help: `Offices' CAM: ₹${a.cam.toLocaleString('en-IN')} (used if left blank)` };
    return f;
  });

  return (
    <FormModal title={tenant ? `Edit ${tenant.name}` : 'Add tenant'} fields={fields} initial={initial} wide
      onSubmit={async (v) => {
        const a = asking(v.office_ids);
        const lease = { ...v.lease };
        if (!lease.monthly_rent && a.rent) lease.monthly_rent = a.rent;
        if (!lease.cam_charge && a.cam) lease.cam_charge = a.cam;
        const payload = { ...v, lease, building_id: buildingId };
        const r = tenant ? await api.put(`/tenants/${tenant.id}`, payload) : await api.post('/tenants', payload);
        toast(tenant ? 'Tenant updated.' : 'Tenant added.');
        onSaved?.(r.data);
      }}
      onClose={onClose} submitText={tenant ? 'Save changes' : 'Add tenant'} />
  );
}
