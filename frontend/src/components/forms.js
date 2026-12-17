// Field lists for the add / edit forms. Names match the Laravel API.
import { opts, PAYMENT_MODES } from '../utils';
import { createElement } from 'react';
import { sourceField } from './money';
import ContactsEditor from './ContactsEditor';

const SPACE_TYPES = [
  { value: 'private_office', label: 'Private office' },
  { value: 'cabin', label: 'Private cabin' },
  { value: 'coworking', label: 'Coworking seats' },
  { value: 'meeting_room', label: 'Meeting room' },
  { value: 'floor', label: 'Full floor' },
];

/** Building form with "Owned by" (one of our companies) when there is more than one company. */
export const buildingFieldsFor = (lessors) => [
  buildingFields[0],
  ...(lessors && lessors.length > 1 ? [{ name: 'lessor_id', label: 'Owned by (company)', type: 'select', required: true, options: lessors.map((l) => ({ value: l.id, label: l.name })),
    help: "This company's name, GSTIN, bank, stamp and invoice series go on the building's invoices and rent agreements." }] : []),
  ...buildingFields.slice(1),
];

export const buildingFields = [
  { section: 'Building' },
  { name: 'name', label: 'Building name', required: true, half: true },
  { name: 'code', label: 'Short code', required: true, half: true, help: 'Short name for the building, e.g. A22' },
  { name: 'address', label: 'Address', required: true },
  { name: 'city', label: 'City', required: true, third: true },
  { name: 'state', label: 'State', required: true, third: true },
  { name: 'pincode', label: 'PIN code', third: true },
  { name: 'total_floors', label: 'Total floors', type: 'number', required: true, half: true, min: 1 },
  { name: 'total_area', label: 'Total area (sq ft)', type: 'number', half: true },
  { name: 'status', label: 'Status', type: 'select', required: true, options: opts(['active', 'inactive']), half: true },
  { section: 'Invoicing' },
  { name: 'owner_name', label: 'Lessor (who rents it out — usually your company)', required: true, help: 'Invoices print the company profile from Settings.' },
  { name: 'gstin', label: 'GSTIN', half: true },
  { name: 'invoice_day', label: 'Invoice generation day (1–28)', type: 'number', required: true, half: true, min: 1, max: 28 },
  { name: 'bank_details', label: 'Bank / UPI details (printed on invoices)', type: 'textarea', rows: 3 },
  { name: 'auto_send_invoices', type: 'checkbox', label: 'Email invoices to tenants automatically', checkLabel: 'Email invoices to tenants automatically (off = keep as draft for approval)' },
  { name: 'electricity_rate', label: 'Electricity rate (₹ / unit)', type: 'number', required: true, half: true },
  { name: 'electricity_gst_rate', label: 'GST on electricity (%)', type: 'number', half: true },
  { name: 'bill_electricity_with_rent', type: 'checkbox', checkLabel: 'Raise the electricity invoice (separate tax invoice) in the monthly invoice run' },
  { section: 'Head lease (printed in rent agreements)' },
  { name: 'head_owner_name', label: 'Building owner (M/s …)', half: true },
  { name: 'head_lease_date', label: 'Lease with owner dated', type: 'date', half: true },
  { name: 'authority_permission_date', label: 'Noida Authority permission dated', type: 'date', half: true },
];

export const buildingDefaults = {
  status: 'active', total_floors: 1, invoice_day: 1, electricity_rate: 10, electricity_gst_rate: 18, auto_send_invoices: true, bill_electricity_with_rent: true,
};

export const officeFields = [
  { name: 'unit_no', label: 'Office / unit no.', required: true, half: true },
  { name: 'floor', label: 'Floor', required: true, half: true, placeholder: 'Ground, 1, 2…' },
  { name: 'carpet_area', label: 'Carpet area (sq ft)', type: 'number', required: true, half: true },
  { name: 'super_area', label: 'Super built-up area (sq ft)', type: 'number', half: true },
  { name: 'space_type', label: 'Type of space', type: 'select', half: true, options: SPACE_TYPES },
  { name: 'seats', label: 'Seats (workstations)', type: 'number', half: true },
  { name: 'asking_rent', label: 'Rent (₹ / month)', type: 'money', required: true, half: true },
  { name: 'cam_charge', label: 'Maintenance / CAM (₹ / month)', type: 'money', half: true },
  { name: 'status', label: 'Occupancy status', type: 'select', required: true, half: true, options: opts(['available', 'in_process', 'occupied', 'notice', 'maintenance']) },
  { name: 'furnishing', label: 'Furnishing', type: 'select', half: true, options: [{ value: 'bare_shell', label: 'Bare shell' }, { value: 'warm_shell', label: 'Warm shell' }, { value: 'furnished', label: 'Furnished' }] },
  { name: 'parking_slots', label: 'Parking slots', type: 'number', half: true },
  { name: 'meter_no', label: 'Electricity meter no.', half: true },
  { name: 'amenities', label: 'Amenities (comma separated — shown on the website)', placeholder: 'AC, pantry, washroom, power backup' },
  { section: 'Website' },
  { name: 'show_on_website', type: 'checkbox', checkLabel: 'Show on the website while this office is Available' },
  { name: 'description', label: 'Description for the website', type: 'textarea', rows: 3, placeholder: 'e.g. Corner office with natural light, 2 cabins and a 6-seat meeting room.' },
  { section: 'Internal' },
  { name: 'notes', label: 'Notes (not shown on the website)', type: 'textarea', rows: 2 },
];

export const SPACE_TYPE_LABEL = { private_office: 'Private office', cabin: 'Private cabin', coworking: 'Coworking seats', meeting_room: 'Meeting room', floor: 'Full floor' };

/** offices: offices the tenant may take (free ones + their current ones). */
export function tenantFields(offices, isEdit, companies = []) {
  return [
    { section: 'Tenant' },
    { name: 'name', label: 'Company / tenant name', required: true },
    { name: 'company_id', label: 'Part of company (for clients with offices in several buildings)', type: 'select', options: companies.map((c) => ({ value: c.id, label: c.name })), help: 'Optional. Groups this tenant record with the same client in other buildings.' },
    { name: 'contact_person', label: 'Main contact person', required: true, half: true },
    { name: 'phone', label: 'Phone', required: true, half: true },
    { name: 'email', label: 'Email (invoices and reminders go here)', type: 'email', required: true, half: true },
    { name: 'contacts', type: 'custom', render: (v, setV) => createElement(ContactsEditor, { rows: v.contacts || [], onChange: (contacts) => setV((o) => ({ ...o, contacts })) }) },
    { name: 'status', label: 'Status', type: 'select', required: true, half: true, options: opts(['active', 'notice', 'vacated']) },
    { name: 'billing_address', label: 'Billing address', required: true },
    { name: 'gstin', label: 'GSTIN', half: true },
    { name: 'pan', label: 'PAN', half: true },
    { name: 'is_interstate', type: 'checkbox', checkLabel: 'Tenant is registered in another state (charge IGST)' },
    {
      name: 'office_ids', label: 'Offices rented', type: 'multiselect', required: true,
      options: offices.map((o) => ({ value: o.id, label: `${o.unit_no} · Floor ${o.floor} · ${Number(o.carpet_area)} sq ft` })),
      emptyText: 'No available offices in this building. Add an office first.',
    },
    { section: 'Lease' },
    { name: 'lease.start_date', label: 'Lease start', type: 'date', required: true, half: true },
    { name: 'lease.end_date', label: 'Lease end', type: 'date', required: true, half: true },
    { name: 'lease.monthly_rent', label: 'Monthly rent (₹)', type: 'money', required: true, half: true },
    { name: 'lease.cam_charge', label: 'CAM charge (₹ / month)', type: 'money', half: true },
    { name: 'lease.min_electricity_charge', label: 'Minimum electricity charge (₹ / month)', type: 'money', half: true, help: 'Electricity bills are never below this. Printed in the rent agreement.' },
    { name: 'lease.gst_rate', label: 'GST on rent (%)', type: 'number', required: true, third: true },
    { name: 'lease.rent_due_day', label: 'Rent due day (1–28)', type: 'number', required: true, third: true, min: 1, max: 28 },
    { name: 'lease.invoice_day', label: 'Invoice day (blank = building)', type: 'number', third: true, min: 1, max: 28 },
    { name: 'lease.grace_days', label: 'Grace days', type: 'number', third: true },
    { name: 'lease.tds_pct', label: 'TDS deducted by tenant (%)', type: 'number', third: true },
    { name: 'lease.lock_in_months', label: 'Lock-in (months)', type: 'number', third: true },
    { name: 'lease.escalation_pct', label: 'Escalation (%)', type: 'number', third: true },
    { name: 'lease.escalation_every_months', label: 'Escalate every (months)', type: 'number', third: true },
    { name: 'lease.notice_months', label: 'Notice period (months)', type: 'number', third: true },
    { name: 'lease.late_fee_type', label: 'Late fee', type: 'select', half: true, options: [{ value: 'none', label: 'None' }, { value: 'flat', label: 'Flat ₹ per month' }, { value: 'percent', label: '% per month' }] },
    { name: 'lease.late_fee_value', label: 'Late fee value', type: 'number', half: true },
    { name: 'lease.move_out_date', label: 'Move-out date (when leaving)', type: 'date', half: true, hidden: !isEdit },
    { name: 'lease.status', label: 'Lease status', type: 'select', half: true, options: opts(['draft', 'active', 'ended']), help: 'Draft = still being signed (office shows "In process")' },
    { section: isEdit ? null : 'Security deposit', hidden: isEdit },
    { name: 'deposit.amount', label: 'Deposit amount (₹)', type: 'money', half: true, hidden: isEdit },
    { name: 'deposit.received_now', label: 'Received now (₹)', type: 'money', half: true, hidden: isEdit, help: 'Blank = the full deposit if a date is given. Record later instalments on the tenant page.' },
    { name: 'deposit.received_on', label: 'Received on', type: 'date', half: true, hidden: isEdit },
    { name: 'deposit.mode', label: 'Mode', type: 'select', half: true, options: PAYMENT_MODES, hidden: isEdit },
    { name: 'deposit.reference', label: 'Reference', half: true, hidden: isEdit },
  ];
}

export const tenantDefaults = {
  status: 'active',
  office_ids: [],
  lease: { gst_rate: 18, rent_due_day: 5, grace_days: 3, tds_pct: 10, lock_in_months: 0, escalation_pct: 5, escalation_every_months: 12, notice_months: 3, late_fee_type: 'none', status: 'active' },
  deposit: {},
};

/** Bill fields. Payment fields show only when adding a bill; later payments are added with "Pay". */
export function expenseFields({ buildings, tags, vendors, offices, sources, values = {}, isEdit }) {
  const st = values.payment_status;
  const total = Number(values.amount || 0) + Number(values.gst_amount || 0);
  return [
    { name: 'building_id', label: 'Building', type: 'select', required: true, options: buildings.map((b) => ({ value: b.id, label: b.name })), hidden: buildings.length === 1 },
    { name: 'expense_date', label: 'Bill date', type: 'date', required: true, half: true },
    { name: 'vendor_id', label: 'Vendor (who did the work)', type: 'select', half: true, options: vendors.map((v) => ({ value: v.id, label: `${v.name} (${v.category})` })) },
    { name: 'description', label: 'Work done / description', required: true, placeholder: 'e.g. Lift motor repair' },
    { name: 'tag_ids', label: 'Tags', type: 'multiselect', required: true, options: tags.map((t) => ({ value: t.id, label: t.name, color: t.color })) },
    { name: 'amount', label: 'Bill amount (₹, before GST)', type: 'money', required: true, half: true },
    { name: 'gst_amount', label: 'GST on the bill (₹)', type: 'money', half: true },
    { name: 'office_id', label: 'For office', type: 'select', half: true, options: offices.map((o) => ({ value: o.id, label: o.unit_no })), hidden: offices.length === 0 },
    { section: isEdit ? null : 'Payment', hidden: isEdit },
    { name: 'payment_status', label: 'Payment', type: 'select', required: true, half: true, hidden: isEdit,
      help: 'Every expense is checked and approved by an admin before it counts in the accounts. A payment entered here is recorded when it is approved.',
      options: [{ value: 'unpaid', label: 'Not paid yet' }, { value: 'partly_paid', label: 'Part paid now' }, { value: 'paid', label: 'Paid in full' }] },
    { name: 'paid_now', label: 'Amount paid now (₹)', type: 'money', required: true, half: true, hidden: isEdit || st !== 'partly_paid',
      help: total ? `Bill total ₹${total.toLocaleString('en-IN')}. The rest stays due; pay it later with "Pay".` : '' },
    { name: 'payment_mode', label: 'Mode', type: 'select', half: true, options: PAYMENT_MODES, hidden: isEdit || st === 'unpaid' },
    { ...sourceField(sources, { label: 'Paid from' }), hidden: isEdit || st === 'unpaid' || !(sources?.accounts?.length || sources?.partners?.length),
      help: "The building's bank account, or a partner who paid the vendor from their own pocket (it goes on their ledger). Blank = the default account." },
  ];
}

export function contactFields(type, meta, buildings, canSeeSensitive) {
  const vendor = type === 'vendor';
  const cats = vendor ? meta.vendor_categories : meta.employee_roles;
  return [
    { name: 'name', label: vendor ? 'Name / firm name' : 'Full name', required: true, half: true },
    { name: 'category', label: vendor ? 'Category' : 'Role', type: 'select', required: true, half: true, options: cats.map((c) => ({ value: c, label: c })) },
    { name: 'contact_person', label: 'Contact person', half: true, hidden: !vendor },
    { name: 'employee_code', label: 'Employee ID (auto if blank)', half: true, hidden: vendor },
    { name: 'phone', label: 'Phone', required: true, half: true },
    { name: 'alt_phone', label: vendor ? 'Alternate phone' : 'Alternate phone', half: true },
    { name: 'emergency_contact', label: 'Emergency contact', half: true, hidden: vendor },
    { name: 'email', label: 'Email', type: 'email', half: true },
    { name: 'address', label: 'Address' },
    { name: 'building_ids', label: vendor ? 'Buildings served (none = all)' : 'Buildings assigned', type: 'multiselect', options: buildings.map((b) => ({ value: b.id, label: b.name })) },
    { name: 'gstin', label: 'GSTIN', half: true, hidden: !vendor },
    { name: 'pan', label: 'PAN', half: true, hidden: !vendor },
    { name: 'rate_info', label: 'Rates / charges', placeholder: '₹500 per visit', hidden: !vendor },
    { name: 'amc_start', label: 'AMC start', type: 'date', third: true, hidden: !vendor },
    { name: 'amc_end', label: 'AMC end', type: 'date', third: true, hidden: !vendor },
    { name: 'amc_amount', label: 'AMC amount (₹)', type: 'money', third: true, hidden: !vendor },
    { name: 'joining_date', label: 'Date of joining', type: 'date', third: true, hidden: vendor },
    { name: 'leaving_date', label: 'Date of leaving', type: 'date', third: true, hidden: vendor },
    { name: 'shift', label: 'Shift', third: true, placeholder: '08:00–20:00', hidden: vendor },
    { name: 'salary', label: 'Salary (₹ / month)', type: 'money', half: true, hidden: vendor || !canSeeSensitive },
    { name: 'bank_details', label: 'Bank / UPI details', type: 'textarea', rows: 2, hidden: !canSeeSensitive },
    { name: 'rating', label: 'Rating (1–5)', type: 'number', half: true, min: 1, max: 5, hidden: !vendor },
    { name: 'status', label: 'Status', type: 'select', required: true, half: true, options: opts(['active', 'inactive']) },
    { name: 'notes', label: 'Notes', type: 'textarea', rows: 2 },
  ];
}
