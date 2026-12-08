<?php

namespace App\Http\Controllers\Api;

use App\Models\Building;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Setting;
use App\Models\Tenant;
use App\Services\AgreementService;
use App\Services\InvoiceService;
use App\Support\Templates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Settings → Formats: email texts, invoice texts and the rent agreement Word template. */
class TemplatesController extends ApiController
{
    public function index()
    {
        $saved = Setting::getValue('templates', []) ?? [];
        $list = [];
        foreach (Templates::catalogue() as $key => $t) {
            $list[] = [
                'key' => $key, 'label' => $t['label'], 'help' => $t['help'],
                'values' => Templates::get($key), 'defaults' => $t['fields'],
                'customised' => ! empty($saved[$key]),
                'placeholders' => $t['placeholders'],
            ];
        }
        $disk = Storage::disk('local');

        return [
            'templates' => $list,
            'sample' => Templates::commonVars() + [
                'what' => 'Rent Invoice for '.now()->format('F Y').' & Electricity Invoice for '.now()->subMonth()->format('F Y'),
                'invoice_list' => "Inv/26-27/12/061 — Rent, A 22 — Rs. 6,01,800 — due 07-12-2026\nInv/26-27/12/062 — Electricity, A 22 — Rs. 22,420 — due 07-12-2026",
                'total' => '6,24,220', 'tenant_name' => 'Ileads Auxiliary Services Private Limited', 'contact_person' => 'Mr. Sharma',
                'invoice_no' => 'Inv/26-27/12/061', 'due_date' => '07-12-2026', 'balance' => '6,01,800', 'days_overdue' => '7', 'building' => 'A 22',
                'name' => 'Mr. Sharma', 'access' => 'Tenant', 'login_url' => rtrim(env('FRONTEND_URL', config('app.url')), '/').'/login',
                'email' => 'accounts@tenant.example', 'password' => 'Xy7-kQ2m', 'for_tenant' => ' for Ileads Auxiliary Services Private Limited',
                'offices' => 'Ground Floor Office No. 1', 'current_rent' => '5,10,000', 'new_rent' => '5,35,500', 'increase_pct' => '5',
                'effective_date' => now()->addMonths(2)->startOfMonth()->format('d.m.Y'), 'effective_month' => now()->addMonths(2)->format('F Y'),
                'lease_start' => now()->subMonths(10)->startOfMonth()->format('d.m.Y'), 'lease_end' => now()->addMonths(2)->startOfMonth()->subDay()->format('d.m.Y'),
                'renewal_date' => now()->addMonths(2)->startOfMonth()->format('d.m.Y'), 'reply_by' => now()->addMonth()->startOfMonth()->format('d.m.Y'),
            ],
            'agreement' => [
                'custom' => $disk->exists(AgreementService::CUSTOM_PATH),
                'updated_at' => $disk->exists(AgreementService::CUSTOM_PATH) ? date('Y-m-d H:i', $disk->lastModified(AgreementService::CUSTOM_PATH)) : null,
                'placeholders' => AgreementService::PLACEHOLDERS,
                'found' => AgreementService::placeholdersIn(AgreementService::templatePath()),
            ],
        ];
    }

    public function update(Request $request, string $key)
    {
        $cat = Templates::catalogue()[$key] ?? abort(404);
        $rules = [];
        foreach ($cat['fields'] as $f => $default) {
            $rules[$f] = in_array($f, ['terms'], true) ? 'nullable|string|max:5000' : 'required|string|max:'.($f === 'body' ? 10000 : 300);
        }
        $data = $request->validate($rules);
        $all = Setting::getValue('templates', []) ?? [];
        $all[$key] = array_map(fn ($v) => $v ?? '', $data);
        Setting::put('templates', $all);

        return $this->index();
    }

    public function reset(string $key)
    {
        $all = Setting::getValue('templates', []) ?? [];
        unset($all[$key]);
        Setting::put('templates', $all);

        return $this->index();
    }

    /** Sample invoice PDF with the current texts and company profile (nothing is saved). */
    public function invoicePreview(InvoiceService $service)
    {
        $tenant = Tenant::with('building')->first();
        $building = $tenant?->building ?? new Building(['name' => 'A 22', 'code' => 'A22']);
        $inv = new Invoice([
            'invoice_no' => 'Inv/'.\App\Support\Company::fy(now()).'/'.now()->format('m').'/061', 'kind' => 'rent',
            'issue_date' => now()->startOfMonth(), 'due_date' => now()->startOfMonth()->addDays(6),
            'period_start' => now()->startOfMonth(), 'period_end' => now()->endOfMonth(),
            'subtotal' => 510000, 'gst_amount' => 91800, 'total' => 601800, 'amount_paid' => 0, 'balance' => 601800, 'status' => 'sent',
        ]);
        $inv->setRelation('lines', collect([new InvoiceLine([
            'type' => 'rent', 'sac_code' => '997212', 'amount' => 510000, 'gst_rate' => 18, 'gst_amount' => 91800,
            'description' => "Rent {$building->name}\nGround Floor Office No. 1\nRent for the Period\nFrom ".now()->startOfMonth()->format('d.m.Y').' To '.now()->endOfMonth()->format('d.m.Y'),
        ])]));
        $inv->setRelation('tenant', $tenant ?? new Tenant(['name' => 'Sample Tenant Pvt Ltd', 'billing_address' => 'A-22, Sector-16, Noida', 'gstin' => '09AAECI7868R1ZF']));
        $inv->setRelation('building', $building);
        $inv->setRelation('lease', null);
        $inv->setRelation('payments', collect());

        return response($service->pdf($inv), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="Invoice-format-sample.pdf"']);
    }

    /** The rent agreement template in use (with its ${PLACEHOLDERS}), to open and edit in Word. */
    public function agreementTemplate(Request $request)
    {
        $default = $request->boolean('default');
        $path = $default ? resource_path('templates/rent_agreement.docx') : AgreementService::templatePath();

        return response()->download($path, $default ? 'Rent agreement template (original).docx' : 'Rent agreement template.docx');
    }

    public function uploadAgreementTemplate(Request $request)
    {
        $request->validate(['file' => 'required|file|max:10240|mimes:docx']);
        $tmp = $request->file('file')->getRealPath();
        $found = AgreementService::placeholdersIn($tmp);
        $unknown = array_values(array_diff($found, array_keys(AgreementService::PLACEHOLDERS)));
        abort_if($unknown, 422, 'These placeholders are not known: ${'.implode('}, ${', $unknown).'}. Check the spelling (capital letters, underscores).');
        Storage::disk('local')->putFileAs(dirname(AgreementService::CUSTOM_PATH), $request->file('file'), basename(AgreementService::CUSTOM_PATH));

        return $this->index() + ['message' => count($found).' placeholders found in the new template.'];
    }

    public function resetAgreementTemplate()
    {
        Storage::disk('local')->delete(AgreementService::CUSTOM_PATH);

        return $this->index();
    }
}
