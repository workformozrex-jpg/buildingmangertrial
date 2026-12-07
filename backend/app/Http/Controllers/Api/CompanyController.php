<?php

namespace App\Http\Controllers\Api;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;

/** Client companies: one company groups its tenant records (premises) across buildings. */
class CompanyController extends ApiController
{
    public function index(Request $request)
    {
        $ids = $this->buildingIds($request);

        return Company::orderBy('name')
            ->when($request->search, fn ($q, $s) => $q->where('name', 'like', "%{$s}%"))
            // Managers see companies with premises in their buildings, plus companies with none yet.
            ->when($request->user()->role === 'manager', fn ($q) => $q->where(fn ($w) => $w->whereHas('tenants', fn ($t) => $t->whereIn('building_id', $ids))->orWhereDoesntHave('tenants')))
            ->get()
            ->map(fn (Company $c) => array_merge($c->toArray(), ['totals' => $c->totals($ids)]));
    }

    public function show(Request $request, Company $company)
    {
        $ids = $this->buildingIds($request);
        $tenants = $company->tenants()->whereIn('building_id', $ids)
            ->with(['building:id,name', 'lease.offices:id,unit_no,floor,carpet_area', 'deposit'])
            ->orderByRaw("FIELD(status,'active','notice','vacated')")->orderBy('building_id')->get();
        abort_if($company->tenants()->exists() && $tenants->isEmpty() && $request->user()->role === 'manager', 403, 'You do not have access to this company.');

        // One statement: every invoice and payment across all premises, newest first.
        $invoices = Invoice::with(['building:id,name', 'payments', 'lease.offices:id,unit_no'])
            ->whereIn('tenant_id', $tenants->pluck('id'))
            ->orderByDesc('issue_date')->orderByDesc('id')->get();

        return array_merge($company->toArray(), [
            'totals' => $company->totals($ids),
            'tenants' => $tenants->map(fn (Tenant $t) => array_merge($t->toArray(), [
                'outstanding' => (float) $invoices->where('tenant_id', $t->id)->whereIn('status', ['sent', 'partly_paid', 'overdue'])->sum('balance'),
                'current_rent' => $t->lease ? $t->lease->currentRent() : null,
            ])),
            'invoices' => $invoices,
            'logins' => User::where('company_id', $company->id)->orWhereIn('tenant_id', $tenants->pluck('id'))
                ->get(['id', 'name', 'email', 'tenant_id', 'company_id', 'is_active', 'last_login_at']),
        ]);
    }

    public function store(Request $request)
    {
        $company = Company::create($this->validated($request));
        if ($request->filled('tenant_ids')) {
            $this->link($request, $company, $request->input('tenant_ids'));
        }

        return response()->json($company, 201);
    }

    public function update(Request $request, Company $company)
    {
        $company->update($this->validated($request));

        return $company;
    }

    /** Add existing tenant records to this company. */
    public function attach(Request $request, Company $company)
    {
        $data = $request->validate(['tenant_ids' => 'required|array|min:1', 'tenant_ids.*' => 'exists:tenants,id']);
        $this->link($request, $company, $data['tenant_ids']);

        return $this->show($request, $company);
    }

    public function detach(Request $request, Company $company, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        abort_unless((int) $tenant->company_id === (int) $company->id, 404);
        $tenant->update(['company_id' => null]);

        return $this->show($request, $company);
    }

    public function destroy(Company $company)
    {
        abort_if($company->tenants()->exists(), 422, 'Remove its tenant records from the company first.');
        $company->delete();

        return response()->noContent();
    }

    private function link(Request $request, Company $company, array $tenantIds): void
    {
        foreach (Tenant::whereIn('id', $tenantIds)->get() as $t) {
            $this->ensureBuilding($request, $t->building_id);
            $t->update(['company_id' => $company->id]);
        }
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'email' => 'nullable|email',
            'phone' => 'nullable|string|max:20',
            'gstin' => 'nullable|string|max:20',
            'pan' => 'nullable|string|max:10',
            'notes' => 'nullable|string|max:2000',
        ]);
    }
}
