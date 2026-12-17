<?php

namespace App\Http\Controllers\Api;

use App\Models\Company;
use App\Models\Office;
use App\Models\SecurityDeposit;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Move a tenant to another building (or other offices) in one step:
 *  - the old tenancy ends the day before the move date (offices become Available; last invoice is pro-rata)
 *  - a new tenant record starts on the move date in the new building, linked to the same company
 *  - the security deposit is transferred (less any deductions), refunded, or left as it is
 *  - portal logins move to the new tenant record
 * Unpaid invoices stay on the old record so they can still be collected.
 */
class TenantMoveController extends ApiController
{
    public function move(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        abort_if($tenant->status === 'vacated', 422, 'This tenant has already left.');

        $data = $request->validate([
            'building_id' => 'required|exists:buildings,id',
            'office_ids' => 'required|array|min:1',
            'office_ids.*' => 'integer|exists:offices,id',
            'move_date' => 'required|date',
            'monthly_rent' => 'required|integer|min:0',
            'cam_charge' => 'nullable|integer|min:0',
            'end_date' => 'required|date|after:move_date',
            'rent_due_day' => 'nullable|integer|min:1|max:28',
            'deposit_action' => 'required|in:transfer,refund,keep',
            'deposit_amount' => 'nullable|integer|min:0',        // new deposit when not transferring, or a top-up target
            'deductions' => 'nullable|array',
            'deductions.*.reason' => 'required|string|max:255',
            'deductions.*.amount' => 'required|integer|min:0',
            'move_logins' => 'boolean',
            'note' => 'nullable|string|max:500',
        ]);
        $this->ensureBuilding($request, $data['building_id']);
        $officeIds = array_map('intval', $data['office_ids']);

        $offices = Office::with(['leases' => fn ($q) => $q->whereIn('status', ['active', 'draft'])])->whereIn('id', $officeIds)->get();
        abort_if($offices->count() !== count($officeIds), 422, 'Office not found.');
        foreach ($offices as $o) {
            abort_if((int) $o->building_id !== (int) $data['building_id'], 422, "Office {$o->unit_no} is in another building.");
            $other = $o->leases->first(fn ($l) => (int) $l->tenant_id !== (int) $tenant->id);
            abort_if($other !== null, 422, "Office {$o->unit_no} is already leased.");
        }

        $moveDate = Carbon::parse($data['move_date'])->startOfDay();
        $oldLease = $tenant->lease;
        abort_if($oldLease && $moveDate->lte($oldLease->start_date), 422, 'The move date must be after the current lease started.');
        $userId = $request->user()->id;

        $new = DB::transaction(function () use ($tenant, $oldLease, $data, $offices, $officeIds, $moveDate, $userId) {
            $oldBuilding = $tenant->building;
            $newBuilding = \App\Models\Building::find($data['building_id']);

            // 1. Group under a company so the full history stays together.
            if (! $tenant->company_id) {
                $company = Company::create([
                    'name' => $tenant->name, 'contact_person' => $tenant->contact_person, 'email' => $tenant->email,
                    'phone' => $tenant->phone, 'gstin' => $tenant->gstin, 'pan' => $tenant->pan,
                ]);
                $tenant->update(['company_id' => $company->id]);
            }

            // 2. End the old tenancy the day before the move.
            $lastDay = $moveDate->copy()->subDay();
            $oldOfficeIds = $oldLease ? $oldLease->offices()->pluck('offices.id')->all() : [];
            if ($oldLease) {
                $oldLease->update(['status' => 'ended', 'move_out_date' => $lastDay->toDateString(),
                    'end_date' => $oldLease->end_date->gt($lastDay) ? $lastDay->toDateString() : $oldLease->end_date->toDateString()]);
            }
            $tenant->update(['status' => 'vacated']);

            // 3. New tenant record in the new building, same details and company.
            $new = Tenant::create([
                'building_id' => $newBuilding->id, 'company_id' => $tenant->company_id, 'moved_from_tenant_id' => $tenant->id,
                'name' => $tenant->name, 'contact_person' => $tenant->contact_person, 'email' => $tenant->email, 'phone' => $tenant->phone,
                'billing_address' => $tenant->billing_address, 'gstin' => $tenant->gstin, 'pan' => $tenant->pan,
                'is_interstate' => $tenant->is_interstate, 'status' => 'active',
            ]);
            $terms = $oldLease ? collect($oldLease->only(['gst_rate', 'rent_due_day', 'invoice_day', 'grace_days', 'late_fee_type', 'late_fee_value', 'escalation_pct', 'escalation_every_months', 'tds_pct', 'notice_months', 'lock_in_months']))->all() : [];
            $lease = $new->leases()->create(array_merge($terms, [
                'start_date' => $moveDate->toDateString(),
                'end_date' => $data['end_date'],
                'monthly_rent' => $data['monthly_rent'],
                'cam_charge' => $data['cam_charge'] ?? 0,
                'rent_due_day' => $data['rent_due_day'] ?? ($terms['rent_due_day'] ?? 5),
                'status' => 'active',
            ]));
            $lease->offices()->sync($officeIds);

            // 4. Office statuses.
            foreach ($oldOfficeIds as $id) {
                if (! in_array((int) $id, $officeIds, true)) {
                    Office::find($id)?->changeStatus('available', $userId);
                }
            }
            $status = $moveDate->isFuture() ? 'in_process' : 'occupied';
            $offices->each(fn (Office $o) => $o->changeStatus($status, $userId));

            // 5. Security deposit.
            $old = $tenant->deposit()->lockForUpdate()->first();
            $deductions = collect($data['deductions'] ?? [])->map(fn ($d) => ['reason' => $d['reason'], 'amount' => (float) $d['amount']])->values()->all();
            if ($old && $data['deposit_action'] !== 'keep') {
                $remaining = $old->amount_received - $old->refund_amount - $old->total_deductions - collect($deductions)->sum('amount');
                abort_if($remaining < 0, 422, 'Deductions exceed the deposit still held.');
            }
            if ($old && $data['deposit_action'] === 'transfer') {
                $carried = $remaining;
                abort_if(($data['deposit_amount'] ?? $carried) < $carried, 422,
                    'Record the surplus refund before transferring to a smaller deposit.');
                $old->update([
                    'deductions' => array_merge($old->deductions ?? [], $deductions),
                    'status' => 'adjusted',
                    'reference' => trim(($old->reference ? $old->reference . ' · ' : '') . "Transferred to {$newBuilding->name}"),
                ]);
                $nd = $new->deposit()->create([
                    'amount' => $data['deposit_amount'] ?? $carried, 'amount_received' => 0, 'mode' => $old->mode,
                    'reference' => "Transferred from {$oldBuilding->name}" . (($data['deposit_amount'] ?? $carried) > $carried ? ' + top-up due' : ''),
                    'status' => 'held', 'refund_amount' => 0,
                ]);
                if ($carried > 0) { // the transferred part counts as received; any top-up is still to receive
                    $nd->receipts()->create(['received_on' => $moveDate->toDateString(), 'amount' => min($carried, (float) $nd->amount),
                        'reference' => "Transferred from {$oldBuilding->name}", 'recorded_by' => $userId]);
                }
                $nd->recalculate();
            } elseif ($old && $data['deposit_action'] === 'refund') {
                // refund_amount is cumulative, including any earlier partial refund.
                $refund = $old->refund_amount + $remaining;
                $old->update(['deductions' => array_merge($old->deductions ?? [], $deductions), 'refund_amount' => $refund, 'status' => 'refunded']);
                if (! empty($data['deposit_amount'])) {
                    $new->deposit()->create(['amount' => $data['deposit_amount'], 'status' => 'held', 'refund_amount' => 0]);
                }
            } elseif (! $old && ! empty($data['deposit_amount'])) {
                $new->deposit()->create(['amount' => $data['deposit_amount'], 'amount_received' => 0, 'status' => 'held', 'refund_amount' => 0]); // record receipts as they come in
            }

            // 6. Portal logins follow the tenant (company logins already cover every premises).
            if ($data['move_logins'] ?? true) {
                User::where('tenant_id', $tenant->id)->update(['tenant_id' => $new->id]);
            }

            return $new;
        });

        // If this month's invoice for the old office was already raised for the full month, flag it for adjustment.
        $warning = null;
        if ($oldLease) {
            $full = \App\Models\Invoice::where('lease_id', $oldLease->id)->whereDate('period_start', $moveDate->copy()->startOfMonth()->toDateString())
                ->where('status', '!=', 'cancelled')->first();
            if ($full && $moveDate->day > 1) {
                $warning = "Invoice {$full->invoice_no} for the old office already covers the whole of {$moveDate->format('M Y')}. Cancel it (or adjust it with a one-off credit) — the new office is billed from {$moveDate->format('d-m-Y')}.";
            }
        }

        return response()->json(['tenant_id' => $new->id, 'message' => "Moved to {$new->building->name}.", 'warning' => $warning], 201);
    }
}
