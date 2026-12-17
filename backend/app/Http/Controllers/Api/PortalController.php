<?php

namespace App\Http\Controllers\Api;

use App\Models\Document;
use App\Models\ElectricityBill;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Tenant portal. A tenant login only ever reaches its own tenant record, or — for a company login —
 * every premises of its company. Draft invoices (not yet issued by the office) are hidden.
 */
class PortalController extends ApiController
{
    public function __construct(private InvoiceService $service)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $tenants = Tenant::whereIn('id', $this->allowed($request))
            ->orderByRaw("FIELD(status,'active','notice','vacated')")->orderBy('id')->get();

        $premises = $tenants->map(function (Tenant $t) {
            $row = $t->detail(includeDrafts: false);
            $row['invoices'] = collect($row['invoices'])->reject(fn ($i) => $i['status'] === 'draft')->values();
            unset($row['building']['electricity_rate'], $row['moved_to']);

            return $row;
        })->values();

        return [
            'name' => $user->company?->name ?? $premises->first()['name'] ?? '',
            'company' => $user->company ? ['id' => $user->company->id, 'name' => $user->company->name] : null,
            'outstanding' => (float) $premises->sum('outstanding'),
            'tenants' => $premises,
        ];
    }

    public function invoicePdf(Request $request, Invoice $invoice)
    {
        abort_unless(in_array((int) $invoice->tenant_id, $this->allowed($request), true) && $invoice->status !== 'draft', 404);

        return response($this->service->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $this->service->pdfFilename($invoice) . '"',
        ]);
    }

    public function document(Request $request, Document $document)
    {
        $ids = $this->allowed($request);
        $mine = ($document->documentable_type === 'tenant' && in_array((int) $document->documentable_id, $ids, true))
            || ($document->documentable_type === 'electricity_bill'
                && ElectricityBill::whereKey($document->documentable_id)->whereIn('tenant_id', $ids)->exists());
        abort_unless($mine, 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404, 'File missing on server.');

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    private function allowed(Request $request): array
    {
        $user = $request->user();
        abort_unless($user->isTenant(), 403, 'This area is for tenant logins.');
        $ids = $user->portalTenantIds();
        abort_if(! $ids, 403, 'This login is not linked to a tenant yet. Please contact the building office.');

        return $ids;
    }
}
