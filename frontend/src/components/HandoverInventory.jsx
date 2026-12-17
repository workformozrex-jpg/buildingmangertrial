import { useState } from 'react';
import api, { downloadFile, errorMessage } from '../api';
import { useToast } from './ui';

export const COMMON_ITEMS = ['Split AC', 'Cassette AC', 'Workstations', 'Chairs', 'Cabin tables', 'Conference table', 'Reception desk', 'LED panel lights', 'Ceiling fans', 'Glass partitions', 'Window blinds', 'Pantry counter', 'Washroom fittings', 'Main door keys', 'Cabin keys', 'Access cards', 'Fire extinguisher', 'Power points / sockets', 'Network / LAN points', 'Carpet / flooring'];
const CONDITIONS = ['New', 'Good', 'Working', 'Used', 'Needs repair', 'Damaged'];
const blank = () => ({ item: '', qty: 1, condition: 'Good', remarks: '' });

/** Handover inventory for one tenant: prints as Annexure-A in the rent agreement. */
export default function HandoverInventory({ tenant, canEdit, reload }) {
  const toast = useToast();
  const [rows, setRows] = useState(() => (tenant.handover_items?.length ? tenant.handover_items.map((r) => ({ ...r, qty: r.qty ?? '' })) : []));
  const [date, setDate] = useState(String(tenant.handover_date || tenant.lease?.start_date || '').slice(0, 10));
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState('');
  const [dirty, setDirty] = useState(false);
  const upd = (i, k, v) => { setRows(rows.map((r, j) => (j === i ? { ...r, [k]: v } : r))); setDirty(true); };
  const add = (item = '') => { setRows([...rows, { ...blank(), item }]); setDirty(true); };
  const del = (i) => { setRows(rows.filter((_, j) => j !== i)); setDirty(true); };
  const move = (i, d) => { const r = [...rows]; const j = i + d; if (j < 0 || j >= r.length) return; [r[i], r[j]] = [r[j], r[i]]; setRows(r); setDirty(true); };
  const used = new Set(rows.map((r) => r.item.trim().toLowerCase()));

  async function save() {
    const items = rows.filter((r) => r.item.trim() || r.remarks.trim());
    if (items.some((r) => !r.item.trim())) { setErr('Every row needs an item name (or remove the row).'); return; }
    if (items.some((r) => r.qty !== '' && r.qty !== null && !/^\d+$/.test(String(r.qty)))) { setErr('Quantity must be a whole number.'); return; }
    setBusy(true); setErr('');
    try {
      const { data } = await api.put(`/tenants/${tenant.id}/handover`, { handover_date: date || null, items: items.map((r) => ({ ...r, qty: r.qty === '' || r.qty === null ? null : Number(r.qty) })) });
      toast(data.message); setDirty(false); reload?.();
    } catch (e) { setErr(errorMessage(e)); } finally { setBusy(false); }
  }

  return (
    <div className="handover">
      <p className="muted small">Everything handed over with the premises — furniture, ACs, lights, keys, access cards. This list prints as <strong>Annexure-A – Handover Inventory</strong> in the rent agreement, to be signed by both sides at possession and checked again when the tenant leaves.</p>
      <div className="handover-head">
        <div className="field"><label htmlFor="ho-date">Handover date</label><input id="ho-date" type="date" value={date} disabled={!canEdit} onChange={(e) => { setDate(e.target.value); setDirty(true); }} /></div>
        <button className="btn" onClick={() => downloadFile(`/tenants/${tenant.id}/agreement`, 'Rent agreement.docx').catch((e) => toast(errorMessage(e), 'bad'))} disabled={!tenant.lease || dirty} title={dirty ? 'Save the inventory first' : ''}>Download agreement with Annexure-A</button>
      </div>
      <div className="scroll">
        <table className="table inv-table">
          <thead><tr><th className="num">S. No.</th><th>Item / Description</th><th className="num">Qty</th><th>Condition</th><th>Remarks</th>{canEdit && <th />}</tr></thead>
          <tbody>
            {rows.length === 0 && <tr><td colSpan={canEdit ? 6 : 5} className="muted">No items yet. {canEdit ? 'Add rows below, or tap the common items.' : ''} The agreement prints 8 blank numbered rows until items are added.</td></tr>}
            {rows.map((r, i) => (
              <tr key={i}>
                <td className="num">{i + 1}.</td>
                <td><input aria-label={`Item ${i + 1}`} value={r.item} readOnly={!canEdit} onChange={(e) => upd(i, 'item', e.target.value)} placeholder="e.g. Split AC 1.5 ton (Daikin)" /></td>
                <td className="num"><input aria-label={`Quantity ${i + 1}`} className="qty" inputMode="numeric" value={r.qty ?? ''} readOnly={!canEdit} onChange={(e) => upd(i, 'qty', e.target.value.replace(/[^\d]/g, ''))} /></td>
                <td>{canEdit ? <select aria-label={`Condition ${i + 1}`} value={CONDITIONS.includes(r.condition) || !r.condition ? r.condition : '__other'} onChange={(e) => upd(i, 'condition', e.target.value === '__other' ? ' ' : e.target.value)}>
                  <option value="">—</option>{CONDITIONS.map((c) => <option key={c}>{c}</option>)}{r.condition && !CONDITIONS.includes(r.condition) && <option value="__other">{r.condition}</option>}
                </select> : r.condition}</td>
                <td><input aria-label={`Remarks ${i + 1}`} value={r.remarks} readOnly={!canEdit} onChange={(e) => upd(i, 'remarks', e.target.value)} placeholder="Location, serial no., marks…" /></td>
                {canEdit && <td className="row-actions nowrap">
                  <button className="btn small ghost" aria-label="Move up" onClick={() => move(i, -1)} disabled={i === 0}>↑</button>
                  <button className="btn small ghost" aria-label="Move down" onClick={() => move(i, 1)} disabled={i === rows.length - 1}>↓</button>
                  <button className="btn small ghost" aria-label={`Remove row ${i + 1}`} onClick={() => del(i)}>✕</button>
                </td>}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      {canEdit && (
        <>
          <div className="chips-row">
            <button className="btn small" onClick={() => add()}>+ Add row</button>
            {COMMON_ITEMS.filter((c) => !used.has(c.toLowerCase())).map((c) => <button key={c} type="button" className="chip" onClick={() => add(c)}>+ {c}</button>)}
          </div>
          {err && <div className="form-error">{err}</div>}
          <div className="form-actions"><button className="btn primary" disabled={busy || !dirty} onClick={save}>{busy ? 'Saving…' : dirty ? 'Save inventory' : 'Saved'}</button></div>
        </>
      )}
    </div>
  );
}
