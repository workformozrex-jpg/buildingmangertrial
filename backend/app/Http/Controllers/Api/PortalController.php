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
 * Tenant portal. A tenant login only ever reaches the tenant record it is linked to.
 * Draft invoices (not yet issued by the office) are hidden.
 */
class PortalController extends ApiController
{
    public function __construct(private InvoiceService $service)
    {
    }

    public function index(Request $request)
    {
        $tenant = $this->tenant($request);
        $row = $tenant->detail();

        $row['invoices'] = collect($row['invoices'])->reject(fn ($i) => $i['status'] === 'draft')->values();
        unset($row['building']['electricity_rate']);

        return $row;
    }

    public function invoicePdf(Request $request, Invoice $invoice)
    {
        $tenant = $this->tenant($request);
        abort_unless((int) $invoice->tenant_id === (int) $tenant->id && $invoice->status !== 'draft', 404);

        return response($this->service->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $this->service->pdfFilename($invoice) . '"',
        ]);
    }

    public function document(Request $request, Document $document)
    {
        $tenant = $this->tenant($request);
        $mine = ($document->documentable_type === 'tenant' && (int) $document->documentable_id === (int) $tenant->id)
            || ($document->documentable_type === 'electricity_bill'
                && ElectricityBill::whereKey($document->documentable_id)->where('tenant_id', $tenant->id)->exists());
        abort_unless($mine, 404);
        abort_unless(Storage::disk('local')->exists($document->path), 404, 'File missing on server.');

        return Storage::disk('local')->download($document->path, $document->original_name);
    }

    private function tenant(Request $request): Tenant
    {
        $user = $request->user();
        abort_unless($user->isTenant() && $user->tenant_id, 403, 'This area is for tenant logins.');

        return Tenant::findOrFail($user->tenant_id);
    }
}
