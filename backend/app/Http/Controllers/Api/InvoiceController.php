<?php

namespace App\Http\Controllers\Api;

use App\Mail\RentReminderMail;
use App\Models\ElectricityBill;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ReminderLog;
use App\Models\Tenant;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class InvoiceController extends ApiController
{
    public function __construct(private InvoiceService $service)
    {
    }

    public function index(Request $request)
    {
        $q = Invoice::with(['tenant:id,name,company_id', 'building:id,name,code', 'lease.offices:id,unit_no'])->withCount('payments')->withMax('payments', 'paid_on')
            ->whereIn('building_id', $this->buildingIds($request))
            ->when($request->building_id, fn ($q, $v) => $q->where('building_id', $v))
            ->when($request->tenant_id, fn ($q, $v) => $q->where('tenant_id', $v))
            ->when($request->company_id, fn ($q, $v) => $q->whereHas('tenant', fn ($t) => $t->where('company_id', $v)))
            ->when($request->from, fn ($q, $v) => $q->whereDate('issue_date', '>=', $v))
            ->when($request->to, fn ($q, $v) => $q->whereDate('issue_date', '<=', $v))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('invoice_no', 'like', "%{$s}%")->orWhereHas('tenant', fn ($t) => $t->where('name', 'like', "%{$s}%"))));

        match ($request->status) {
            null, '', 'all' => null,
            'unpaid' => $q->whereIn('status', ['sent', 'partly_paid', 'overdue']),
            'this_month' => $q->whereBetween('issue_date', [now()->startOfMonth(), now()->endOfMonth()]),
            default => $q->where('status', $request->status),
        };

        return $q->orderByRaw("FIELD(status,'overdue') DESC")->orderByDesc('issue_date')->orderByDesc('id')->paginate($request->integer('per_page', 50));
    }

    public function show(Request $request, Invoice $invoice)
    {
        $this->ensureBuilding($request, $invoice->building_id);

        return $invoice->load(['lines', 'payments.bankAccount:id,name', 'payments.partner:id,name', 'payments.recorder:id,name', 'tenant', 'building:id,name,code,owner_name', 'lease.offices:id,unit_no']);
    }

    /** Manual invoice, e.g. a one-off charge. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'tenant_id' => 'required|exists:tenants,id',
            'issue_date' => 'nullable|date',
            'due_date' => 'required|date',
            'notes' => 'nullable|string|max:1000',
            'lines' => 'required|array|min:1',
            'lines.*.type' => 'required|in:rent,cam,electricity,late_fee,other',
            'lines.*.description' => 'required|string|max:255',
            'lines.*.amount' => 'required|integer|min:0',
            'lines.*.gst_rate' => 'nullable|numeric|min:0|max:28',
        ]);
        $this->ensureBuilding($request, Tenant::findOrFail($data['tenant_id'])->building_id);

        return response()->json($this->service->createManual($data)->load('lines'), 201);
    }

    public function send(Request $request, Invoice $invoice)
    {
        $this->ensureBuilding($request, $invoice->building_id);
        abort_if($invoice->status === 'cancelled', 422, 'Invoice is cancelled.');
        $ok = $this->service->send($invoice);

        return ['sent' => $ok, 'invoice' => $invoice->fresh(), 'message' => $ok ? 'Invoice emailed to tenant.' : 'The invoice is issued, but the email failed. Check Settings → Emails → Mail server, then use Email again.'];
    }

    /** Raise the electricity tax invoice now for all electricity bills still due (instead of waiting for the monthly run). */
    public function electricity(Request $request, \App\Models\Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        $invoice = $this->service->createElectricityInvoice($tenant);
        abort_unless($invoice, 422, 'No electricity bill is due to invoice.');
        $sent = $request->boolean('send') ? $this->service->send($invoice) : null;

        return response()->json(['invoice' => $invoice->fresh(), 'sent' => $sent], 201);
    }

    public function cancel(Request $request, Invoice $invoice)
    {
        $this->ensureBuilding($request, $invoice->building_id);

        return $this->service->cancel($invoice);
    }

    public function pdf(Request $request, Invoice $invoice)
    {
        $this->ensureBuilding($request, $invoice->building_id);

        return response($this->service->pdf($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $this->service->pdfFilename($invoice) . '"',
        ]);
    }

    /** "Run now" button: same job the scheduler runs every morning. */
    public function generate()
    {
        return $this->service->generateDue();
    }

    /** Manual reminder from the dashboard or tenant page. */
    public function remind(Request $request, Invoice $invoice)
    {
        $this->ensureBuilding($request, $invoice->building_id);
        abort_unless(in_array($invoice->status, ['sent', 'partly_paid', 'overdue', 'draft'], true), 422, 'Nothing to remind: invoice is paid or cancelled.');
        $invoice->load('tenant', 'building');
        $kind = $invoice->due_date->isPast() && ! $invoice->due_date->isToday() ? 'overdue' : ($invoice->due_date->isToday() ? 'due_today' : 'upcoming');

        $mail = new RentReminderMail($invoice, $kind);
        try {
            Mail::to($invoice->tenant->email)->cc($invoice->tenant->ccEmails())->send($mail);
            $ok = true;
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        }
        ReminderLog::record(['type' => 'manual', 'invoice_id' => $invoice->id, 'tenant_id' => $invoice->tenant_id, 'sent_to' => $invoice->tenant->email, 'subject' => $mail->subjectLine(), 'status' => $ok ? 'sent' : 'failed']);

        return ['sent' => $ok, 'message' => $ok ? "Reminder emailed to {$invoice->tenant->email}." : 'Reminder email failed. Check mail settings.'];
    }

    public function storePayment(Request $request, Invoice $invoice)
    {
        $this->ensureBuilding($request, $invoice->building_id);
        abort_if($invoice->status === 'cancelled', 422, 'Invoice is cancelled.');
        $data = $request->validate([
            'amount' => 'required|integer|min:0',
            'tds_amount' => 'nullable|integer|min:0',
            'paid_on' => 'required|date',
            'mode' => 'required|in:cash,bank,upi,cheque',
            'bank_account_id' => 'nullable|integer',
            'partner_id' => 'nullable|integer',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);
        $data = $this->moneySource($data, $invoice->building_id) + $data;
        $this->service->recordPayment($invoice, $data, $request->user());

        return $invoice->fresh(['payments.recorder:id,name', 'lines']);
    }

    public function destroyPayment(Request $request, Payment $payment)
    {
        $invoice = $payment->invoice;
        $this->ensureBuilding($request, $invoice->building_id);
        return DB::transaction(function () use ($payment, $invoice) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $invoice->payments()->findOrFail($payment->id)->delete();
            $invoice->recalculate();
            if ($invoice->balance > 0) {
                ElectricityBill::where('invoice_id', $invoice->id)
                    ->update(['status' => 'invoiced', 'paid_on' => null]);
            }

            return $invoice->fresh('payments.recorder:id,name');
        });
    }
}
