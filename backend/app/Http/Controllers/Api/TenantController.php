<?php

namespace App\Http\Controllers\Api;

use App\Models\Office;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TenantController extends ApiController
{
    public function index(Request $request)
    {
        $ids = $this->buildingIds($request);

        return Tenant::with(['building:id,name', 'company:id,name', 'lease.offices:id,unit_no,floor'])
            ->whereIn('building_id', $ids)
            ->when($request->building_id, fn ($q, $b) => $q->where('building_id', $b))
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->company_id, fn ($q, $c) => $q->where('company_id', $c))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('contact_person', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->orWhere('contacts', 'like', "%{$s}%")))
            ->orderBy('name')
            ->get()
            ->map(function (Tenant $t) {
                $row = $t->toArray();
                $row['outstanding'] = (float) $t->invoices()->whereIn('status', ['sent', 'partly_paid', 'overdue'])->sum('balance');
                $row['next_due'] = $t->nextRentDue();
                $row['agreement_uploaded'] = $t->hasSignedAgreement();

                return $row;
            });
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->ensureBuilding($request, $data['building_id']);
        $this->ensureOfficesFree($data['office_ids'], (int) $data['building_id']);

        $tenant = DB::transaction(function () use ($data, $request) {
            $tenant = Tenant::create($data);
            $lease = $tenant->leases()->create($data['lease']);
            $lease->offices()->sync($data['office_ids']);

            $status = $lease->status === 'draft' || $lease->start_date->isFuture() ? 'in_process' : 'occupied';
            Office::whereIn('id', $data['office_ids'])->get()->each(fn (Office $o) => $o->changeStatus($status, $request->user()->id));

            if (! empty($data['deposit']['amount'])) {
                $dep = $data['deposit'];
                $now = $dep['received_now'] ?? (! empty($dep['received_on']) ? $dep['amount'] : 0);
                abort_if($now > $dep['amount'], 422, 'Deposit received now cannot be more than the deposit.');
                unset($dep['received_now']);
                $deposit = $tenant->deposit()->create($dep + ['status' => 'held', 'amount_received' => 0]);
                if ($now > 0) {
                    $deposit->receipts()->create(['received_on' => $dep['received_on'] ?? now()->toDateString(), 'amount' => $now,
                        'mode' => $dep['mode'] ?? null, 'reference' => $dep['reference'] ?? null, 'recorded_by' => $request->user()->id]);
                }
                $deposit->recalculate();
            }

            return $tenant;
        });

        return response()->json($this->detail($tenant), 201);
    }

    public function show(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);

        return $this->detail($tenant);
    }

    public function update(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        $data = $this->validated($request, $tenant);
        $this->ensureOfficesFree($data['office_ids'], $tenant->building_id, $tenant);

        DB::transaction(function () use ($tenant, $data, $request) {
            $userId = $request->user()->id;
            unset($data['building_id']); // a tenant does not move between buildings
            $tenant->update($data);

            $lease = $tenant->lease ?? $tenant->leases()->create($data['lease']);
            $lease->update($data['lease']);

            $old = $lease->offices()->pluck('offices.id')->all();
            $lease->offices()->sync($data['office_ids']);
            Office::whereIn('id', array_diff($old, $data['office_ids']))->get()->each(fn ($o) => $o->changeStatus('available', $userId));

            $officeStatus = match (true) {
                $tenant->status === 'vacated' => 'available',
                $tenant->status === 'notice' => 'notice',
                $lease->status === 'draft' || $lease->start_date->isFuture() => 'in_process',
                default => 'occupied',
            };
            if ($tenant->status === 'vacated') {
                $lease->update(['status' => 'ended', 'move_out_date' => $lease->move_out_date ?? now()->toDateString()]);
            }
            Office::whereIn('id', $data['office_ids'])->get()->each(fn ($o) => $o->changeStatus($officeStatus, $userId));
        });

        return $this->detail($tenant->fresh());
    }

    /** The company's rent agreement filled with this tenant's details (Word file), to print and notarise. */
    public function agreement(Request $request, Tenant $tenant, \App\Services\AgreementService $agreements)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        abort_unless($tenant->lease, 422, 'Add the lease details first.');

        return response()->download($agreements->make($tenant), $agreements->filename($tenant), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend();
    }

    /** Handover inventory — printed as Annexure-A of the rent agreement. */
    public function handover(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        $data = $request->validate([
            'handover_date' => 'nullable|date',
            'items' => 'present|array|max:200',
            'items.*.item' => 'required|string|max:200',
            'items.*.qty' => 'nullable|integer|min:0|max:100000',
            'items.*.condition' => 'nullable|string|max:60',
            'items.*.remarks' => 'nullable|string|max:300',
        ], ['items.*.item.required' => 'Every row needs an item name (remove empty rows).']);
        $tenant->update([
            'handover_date' => $data['handover_date'] ?? null,
            'handover_items' => array_map(fn ($i) => [
                'item' => trim($i['item']), 'qty' => isset($i['qty']) ? (int) $i['qty'] : null,
                'condition' => trim($i['condition'] ?? ''), 'remarks' => trim($i['remarks'] ?? ''),
            ], $data['items']),
        ]);

        return ['handover_date' => $tenant->handover_date?->toDateString(), 'handover_items' => $tenant->handover_items, 'message' => count($data['items']).' items saved. They print as Annexure-A in the rent agreement.'];
    }

    public function destroy(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        abort_if($tenant->invoices()->exists(), 422, 'Tenant has invoices. Mark the tenant as vacated instead.');
        DB::transaction(function () use ($tenant, $request) {
            foreach ($tenant->leases as $lease) {
                $lease->offices->each(fn ($o) => $o->changeStatus('available', $request->user()->id));
            }
            $tenant->delete();
        });

        return response()->noContent();
    }

    /** Everything the tenant page shows, plus the tenant's portal logins. */
    private function detail(Tenant $tenant): array
    {
        $row = $tenant->detail();
        $row['logins'] = \App\Models\User::where('tenant_id', $tenant->id)->get(['id', 'name', 'email', 'is_active', 'last_login_at']);

        return $row;
    }

    private function ensureOfficesFree(array $officeIds, int $buildingId, ?Tenant $tenant = null): void
    {
        $offices = Office::with(['leases' => fn ($q) => $q->whereIn('status', ['active', 'draft'])])->whereIn('id', $officeIds)->get();
        abort_if($offices->count() !== count($officeIds), 422, 'Office not found.');
        foreach ($offices as $office) {
            abort_if((int) $office->building_id !== (int) $buildingId, 422, "Office {$office->unit_no} is in another building.");
            $other = $office->leases->first(fn ($l) => ! $tenant || (int) $l->tenant_id !== (int) $tenant->id);
            abort_if($other !== null, 422, "Office {$office->unit_no} is already leased to another tenant.");
        }
    }

    private function validated(Request $request, ?Tenant $tenant = null): array
    {
        $data = $request->validate([
            'building_id' => [$tenant ? 'nullable' : 'required', 'exists:buildings,id'],
            'company_id' => 'nullable|exists:companies,id',
            'name' => 'required|string|max:255',
            'contact_person' => 'required|string|max:255',
            'email' => 'required|email',
            'phone' => 'required|string|max:20',
            'contacts' => 'nullable|array|max:20',
            'contacts.*.name' => 'required|string|max:255',
            'contacts.*.designation' => 'nullable|string|max:100',
            'contacts.*.phone' => 'nullable|string|max:20',
            'contacts.*.email' => 'nullable|email|max:255',
            'contacts.*.cc_invoices' => 'boolean',
            'billing_address' => 'required|string|max:500',
            'gstin' => 'nullable|string|max:20',
            'pan' => 'nullable|string|max:10',
            'is_interstate' => 'boolean',
            'status' => 'required|in:active,notice,vacated',
            'office_ids' => 'required|array|min:1',
            'office_ids.*' => 'integer|exists:offices,id',
            'lease.start_date' => 'required|date',
            'lease.end_date' => 'required|date|after:lease.start_date',
            'lease.move_out_date' => 'nullable|date',
            'lease.lock_in_months' => 'nullable|integer|min:0',
            'lease.monthly_rent' => 'required|integer|min:0',
            'lease.cam_charge' => 'nullable|integer|min:0',
            'lease.min_electricity_charge' => 'nullable|integer|min:0',
            'lease.gst_rate' => 'required|numeric|min:0|max:28',
            'lease.rent_due_day' => 'required|integer|min:1|max:28',
            'lease.invoice_day' => 'nullable|integer|min:1|max:28',
            'lease.grace_days' => 'nullable|integer|min:0|max:60',
            'lease.late_fee_type' => 'nullable|in:none,flat,percent',
            'lease.late_fee_value' => 'nullable|numeric|min:0',
            'lease.escalation_pct' => 'nullable|numeric|min:0|max:100',
            'lease.escalation_every_months' => 'nullable|integer|min:1',
            'lease.tds_pct' => 'nullable|numeric|min:0|max:30',
            'lease.notice_months' => 'nullable|integer|min:0',
            'lease.status' => 'nullable|in:draft,active,ended',
            'deposit.amount' => 'nullable|integer|min:0',
            'deposit.received_now' => 'nullable|integer|min:0',
            'deposit.received_on' => 'nullable|date',
            'deposit.mode' => 'nullable|in:cash,bank,upi,cheque',
            'deposit.reference' => 'nullable|string|max:100',
        ]) + ['lease' => [], 'deposit' => []];

        // Drop empty optional lease fields so database defaults apply (these two may be cleared).
        $data['lease'] = array_filter($data['lease'], fn ($v, $k) => $v !== null || in_array($k, ['invoice_day', 'move_out_date'], true), ARRAY_FILTER_USE_BOTH);
        $data['office_ids'] = array_map('intval', $data['office_ids']);
        $data['contacts'] = collect($data['contacts'] ?? [])->map(fn ($c) => [
            'name' => trim($c['name']), 'designation' => $c['designation'] ?? null, 'phone' => $c['phone'] ?? null,
            'email' => $c['email'] ?? null, 'cc_invoices' => (bool) ($c['cc_invoices'] ?? false),
        ])->filter(fn ($c) => $c['name'] !== '')->values()->all();

        return $data;
    }
}
