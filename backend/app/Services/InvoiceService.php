<?php

namespace App\Services;

use App\Mail\InvoiceMail;
use App\Models\Building;
use App\Models\ElectricityBill;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Models\ReminderLog;
use App\Models\User;
use App\Support\Company;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class InvoiceService
{
    /**
     * Create this month's rent invoice for every active lease whose invoice day has arrived.
     * Safe to run many times a day: a lease is never invoiced twice for the same month.
     */
    public function generateDue(?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();
        $result = ['created' => [], 'skipped' => 0, 'failed' => []];

        // Ended leases are included so a tenant who leaves (or moves) mid-month still gets the pro-rata invoice
        // for their last days; leases that ended before this month are skipped below.
        $leases = Lease::with(['tenant.building', 'offices'])->whereIn('status', ['active', 'ended'])
            ->where(fn ($q) => $q->where('status', 'active')->orWhereDate('end_date', '>=', $monthStart->toDateString())->orWhereDate('move_out_date', '>=', $monthStart->toDateString()))
            ->get();

        foreach ($leases as $lease) {
            $tenant = $lease->tenant;
            if (! $tenant || $tenant->building->status !== 'active') {
                continue;
            }
            if ($today->day < $lease->invoiceDay()) {
                continue; // not invoice day yet this month
            }
            if ($lease->start_date->gt($monthEnd) || $lease->lastBillableDate()->lt($monthStart)) {
                continue; // lease not running this month
            }
            $exists = Invoice::where('lease_id', $lease->id)
                ->whereDate('period_start', $monthStart->toDateString())
                ->exists(); // a cancelled month is not re-created automatically; raise a manual invoice instead
            if ($exists) {
                $result['skipped']++;
                continue;
            }

            try {
                $invoice = $this->createForLease($lease, $monthStart, true);
                $result['created'][] = $invoice->invoice_no;
            } catch (\Throwable $e) {
                report($e);
                $result['failed'][] = ['lease_id' => $lease->id, 'tenant' => $tenant->name, 'error' => $e->getMessage()];
            }
        }

        Log::info('Invoice run', ['date' => $today->toDateString(), 'created' => count($result['created']), 'skipped' => $result['skipped'], 'failed' => count($result['failed'])]);

        return $result;
    }

    /** Build the invoice for one lease and one month (pro-rata when the lease starts or ends mid-month). */
    public function createForLease(Lease $lease, Carbon $monthStart, bool $auto = false): Invoice
    {
        $lease->loadMissing(['tenant.building', 'offices']);
        $tenant = $lease->tenant;
        $building = $tenant->building;
        $monthStart = $monthStart->copy()->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $from = $lease->start_date->gt($monthStart) ? $lease->start_date->copy() : $monthStart->copy();
        $to = $lease->lastBillableDate()->lt($monthEnd) ? $lease->lastBillableDate() : $monthEnd->copy();
        $daysInMonth = $monthStart->daysInMonth;
        $days = (int) $from->diffInDays($to) + 1;
        $fraction = $days >= $daysInMonth ? 1 : $days / $daysInMonth;
        $proRata = $fraction < 1 ? " (pro-rata {$days}/{$daysInMonth} days)" : '';

        // Line text in the company's format: "Rent A 22 / Ground Floor Office No. 1 / Rent for the Period / From 01.12.2026 To 31.12.2026"
        $place = self::officesText($lease->offices);
        $period = 'From '.$from->format('d.m.Y').' To '.$to->format('d.m.Y').($fraction < 1 ? " ({$days}/{$daysInMonth} days)" : '');
        $gstRate = (float) $lease->gst_rate;

        // Part month (moving in or out mid-month): monthly amount ÷ days in the month = one day; × days occupied.
        $perDay = fn (float $monthly) => $monthly / $daysInMonth;
        $calc = fn (float $monthly) => $fraction < 1 ? "\n(Rs. ".Money::whole($monthly).' ÷ '.$daysInMonth.' days = Rs. '.number_format($perDay($monthly), 2).' per day × '.$days.' days)' : '';

        $lines = [];
        $monthlyRent = (float) $lease->currentRent($from);
        $rent = round($perDay($monthlyRent) * $days >= $monthlyRent ? $monthlyRent : $perDay($monthlyRent) * $days);
        $lines[] = ['type' => 'rent', 'description' => "Rent {$building->name}\n{$place}\nRent for the Period\n{$period}".$calc($monthlyRent), 'amount' => $fraction < 1 ? $rent : round($monthlyRent), 'gst_rate' => $gstRate];

        if ((float) $lease->cam_charge > 0) {
            $monthlyCam = (float) $lease->cam_charge;
            $cam = round($fraction < 1 ? $perDay($monthlyCam) * $days : $monthlyCam);
            $lines[] = ['type' => 'cam', 'description' => "Maintenance Charges {$building->name}\n{$place}\nMaintenance for the Period\n{$period}".$calc($monthlyCam), 'amount' => $cam, 'gst_rate' => $gstRate];
        }

        $issueDate = now()->startOfDay();
        $dueDate = $monthStart->copy()->setDay(min($lease->rent_due_day, $monthStart->daysInMonth));
        if ($dueDate->lt($issueDate)) {
            $dueDate = $issueDate->copy()->addDays(max($lease->rent_due_day, 5));
        }

        [$invoice, $elec] = DB::transaction(function () use ($lease, $tenant, $building, $monthStart, $monthEnd, $lines, $issueDate, $dueDate, $auto) {
            $invoice = Invoice::create([
                'building_id' => $building->id,
                'tenant_id' => $tenant->id,
                'lease_id' => $lease->id,
                'kind' => 'rent',
                'lessor_id' => $building->lessor_id,
                'invoice_no' => $this->nextNumber($building, $issueDate),
                'period_start' => $monthStart->toDateString(),
                'period_end' => $monthEnd->toDateString(),
                'issue_date' => $issueDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'status' => 'draft',
                'is_auto' => $auto,
            ]);
            $this->addLines($invoice, $lines);
            $invoice->recalculate();

            // Electricity is billed on its own tax invoice, raised in the same run.
            $elec = $building->bill_electricity_with_rent ? $this->createElectricityInvoice($tenant, $issueDate, $dueDate, $auto) : null;

            return [$invoice, $elec];
        });

        if ($building->auto_send_invoices && \App\Support\EmailSchedule::get()['invoice_auto_email']) {
            $this->sendTogether(array_values(array_filter([$invoice->fresh(), $elec?->fresh()])));
        }

        return $invoice;
    }

    /**
     * One tax invoice for every electricity bill of the tenant that is not paid or invoiced yet
     * (only the part still due), with GST at the building's electricity rate. Returns null if nothing is due.
     */
    public function createElectricityInvoice(\App\Models\Tenant $tenant, ?Carbon $issueDate = null, ?Carbon $dueDate = null, bool $auto = false): ?Invoice
    {
        $tenant->loadMissing('building', 'lease.offices');
        $building = $tenant->building;
        $bills = ElectricityBill::with('office')->where('tenant_id', $tenant->id)->whereIn('status', ['unpaid', 'partly_paid'])->whereNull('invoice_id')
            ->orderBy('billing_month')->get()->filter(fn ($b) => $b->balance > 0);
        if ($bills->isEmpty()) {
            return null;
        }
        $issueDate = ($issueDate ?? now())->copy()->startOfDay();
        $dueDate = $dueDate ?? $issueDate->copy()->addDays(max((int) ($tenant->lease->rent_due_day ?? 7), 5));
        $rate = (float) ($building->electricity_gst_rate ?? 18);

        return DB::transaction(function () use ($tenant, $building, $bills, $issueDate, $dueDate, $auto, $rate) {
            $lines = $bills->map(function ($bill) use ($building, $tenant, $rate) {
                $place = $bill->office ? self::officesText(collect([$bill->office])) : self::officesText($tenant->lease?->offices ?? collect());
                $paid = (float) $bill->amount_paid > 0 ? "\nBalance after Rs. ".Money::whole($bill->amount_paid).' paid' : '';

                return [
                    'type' => 'electricity',
                    'description' => "Electricity Charges {$building->name}\n{$place}\nFor the month of ".$bill->billing_month->format('F Y')
                        ."\nReading ".rtrim(rtrim((string) $bill->prev_reading, '0'), '.').' to '.rtrim(rtrim((string) $bill->curr_reading, '0'), '.')
                        .' = '.rtrim(rtrim((string) $bill->units, '0'), '.').' units @ Rs. '.rtrim(rtrim((string) $bill->rate, '0'), '.').$paid,
                    'amount' => $bill->balance,
                    'gst_rate' => $rate,
                    'sac_code' => '996912',
                ];
            })->values()->all();
            $first = $bills->first()->billing_month->copy()->startOfMonth();
            $last = $bills->last()->billing_month->copy()->endOfMonth();
            $invoice = Invoice::create([
                'building_id' => $building->id,
                'tenant_id' => $tenant->id,
                'lease_id' => null,
                'kind' => 'electricity',
                'lessor_id' => $building->lessor_id,
                'invoice_no' => $this->nextNumber($building, $issueDate),
                'period_start' => $first->toDateString(),
                'period_end' => $last->toDateString(),
                'issue_date' => $issueDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'status' => 'draft',
                'is_auto' => $auto,
            ]);
            $this->addLines($invoice, $lines);
            ElectricityBill::whereIn('id', $bills->pluck('id'))->update(['status' => 'invoiced', 'invoice_id' => $invoice->id]);

            return $invoice->recalculate();
        });
    }

    /** "Ground Floor Office No. 1, 1st Floor Office No. 4" */
    public static function officesText($offices): string
    {
        return collect($offices)->map(fn ($o) => trim(AgreementService::floorLabel($o->floor).' Office No. '.$o->unit_no))->implode(', ');
    }

    /** Manual invoice with free-form lines: [['type','description','amount','gst_rate'], ...] */
    public function createManual(array $data): Invoice
    {
        $tenant = \App\Models\Tenant::with('building', 'lease')->findOrFail($data['tenant_id']);

        return DB::transaction(function () use ($tenant, $data) {
            $issue = Carbon::parse($data['issue_date'] ?? now());
            $invoice = Invoice::create([
                'building_id' => $tenant->building_id,
                'tenant_id' => $tenant->id,
                'lease_id' => null, // manual invoices never block the monthly auto invoice
                'kind' => $data['kind'] ?? 'other',
                'lessor_id' => $tenant->building->lessor_id,
                'invoice_no' => $this->nextNumber($tenant->building, $issue),
                'issue_date' => $issue->toDateString(),
                'due_date' => $data['due_date'],
                'status' => 'draft',
                'notes' => $data['notes'] ?? null,
            ]);
            $this->addLines($invoice, $data['lines']);

            return $invoice->recalculate();
        });
    }

    private function addLines(Invoice $invoice, array $lines): void
    {
        foreach ($lines as $line) {
            $rate = (float) ($line['gst_rate'] ?? 0);
            $invoice->lines()->create([
                'type' => $line['type'] ?? 'other',
                'description' => $line['description'],
                'sac_code' => $line['sac_code'] ?? '997212',
                'amount' => round((float) $line['amount'], 2),
                'gst_rate' => $rate,
                'gst_amount' => round((float) $line['amount'] * $rate / 100, 2),
            ]);
        }
    }

    /** One series for the whole company: Inv/26-27/12/061 (running number restarts every April). */
    public function nextNumber(Building $building, Carbon $date): string
    {
        return Company::nextInvoiceNumber($date, $building->lessor_id); // each company has its own series
    }

    /** Email one invoice PDF to the tenant and mark it sent. */
    public function send(Invoice $invoice): bool
    {
        return $this->sendTogether([$invoice]);
    }

    /**
     * Email several invoices of one tenant in a single message (e.g. rent for December + electricity for November),
     * each attached as a PDF. Drafts become issued even if the email fails; email_status records the delivery.
     *
     * @param  Invoice[]  $invoices
     */
    public function sendTogether(array $invoices): bool
    {
        if (! $invoices) {
            return false;
        }
        $tenant = $invoices[0]->tenant()->first();
        $mail = new InvoiceMail($invoices);
        try {
            Mail::to($tenant->email)->cc($tenant->ccEmails())->send($mail);
            $ok = true;
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        }

        foreach ($invoices as $invoice) {
            // Issuing and emailing are separate: the invoice is issued either way (it has its number and is due),
            // and email_status says whether this email reached the mail server. A failed one can be sent again.
            if ($invoice->status === 'draft') {
                $invoice->status = 'sent';
            }
            $invoice->sent_at ??= now(); // issued at (first time only)
            $invoice->email_status = $ok ? 'sent' : 'failed';
            if ($ok) {
                $invoice->emailed_at = now();
            }
            $invoice->save();
            $invoice->recalculate();
            ReminderLog::record([
                'type' => 'invoice', 'invoice_id' => $invoice->id, 'tenant_id' => $invoice->tenant_id,
                'sent_to' => $tenant->email, 'subject' => $mail->subjectLine(), 'status' => $ok ? 'sent' : 'failed',
            ]);
        }

        return $ok;
    }

    public function recordPayment(Invoice $invoice, array $data, ?User $user = null): Payment
    {
        return DB::transaction(function () use ($invoice, $data, $user) {
            // Re-read after locking so a second submit sees the first payment's balance.
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            abort_if($invoice->status === 'cancelled', 422, 'Invoice is cancelled.');
            $credit = $data['amount'] + ($data['tds_amount'] ?? 0);
            abort_if($credit <= 0 || $credit > $invoice->balance, 422,
                'Payment including TDS must be positive and cannot exceed the outstanding balance.');

            $payment = $invoice->payments()->create([
                'tenant_id' => $invoice->tenant_id,
                'amount' => $data['amount'],
                'tds_amount' => $data['tds_amount'] ?? 0,
                'paid_on' => $data['paid_on'],
                'mode' => $data['mode'],
                'bank_account_id' => $data['bank_account_id'] ?? null,
                'partner_id' => $data['partner_id'] ?? null,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $user?->id,
            ]);
            if ($invoice->status === 'draft') {
                $invoice->status = 'sent';
            }
            $invoice->recalculate();
            if ($invoice->status === 'paid') {
                ElectricityBill::where('invoice_id', $invoice->id)->update(['status' => 'paid', 'paid_on' => $data['paid_on']]);
            }

            return $payment;
        });
    }

    public function cancel(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            abort_if($invoice->payments()->exists(), 422, 'Delete the payments on this invoice first.');
            $invoice->update(['status' => 'cancelled', 'balance' => 0]);
            foreach (ElectricityBill::where('invoice_id', $invoice->id)->get() as $bill) {
                $bill->update(['status' => 'unpaid', 'invoice_id' => null, 'paid_on' => null]);
                $bill->recalculate(); // Keep payments made before invoicing.
            }

            return $invoice;
        });
    }

    /** Move unpaid invoices past due date + grace period to Overdue. */
    public function markOverdue(): int
    {
        $count = 0;
        Invoice::with('lease')->whereIn('status', ['sent'])->whereDate('due_date', '<', now()->toDateString())->get()
            ->each(function (Invoice $inv) use (&$count) {
                $before = $inv->status;
                $inv->recalculate();
                if ($inv->status !== $before) {
                    $count++;
                }
            });

        return $count;
    }

    public function pdf(Invoice $invoice): string
    {
        $invoice->loadMissing(['lines', 'tenant', 'building', 'lease.offices', 'payments']);
        $company = Company::profile($invoice->lessor_id ?? $invoice->building?->lessor_id); // the company that issued it
        $sig = Company::imageDataUri($company['signature_path']);
        $logo = Company::imageDataUri($company['logo_path'])
            ?? (file_exists(public_path('images/logo.jpg')) ? 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('images/logo.jpg'))) : null);
        $intra = ! $invoice->tenant->is_interstate;

        // HSN/SAC-wise tax summary (as on GST invoices)
        $summary = $invoice->lines->groupBy(fn ($l) => $l->sac_code.'|'.(float) $l->gst_rate)->map(fn ($g) => [
            'sac' => $g->first()->sac_code,
            'rate' => (float) $g->first()->gst_rate,
            'taxable' => (float) $g->sum('amount'),
            'tax' => (float) $g->sum('gst_amount'),
        ])->values();

        return Pdf::loadView('invoices.pdf', [
            'invoice' => $invoice,
            'intra' => $intra,
            'company' => $company,
            'tpl' => \App\Support\Templates::get('invoice'),
            'signature' => $sig,
            'logo' => $logo,
            'summary' => $summary,
            'words' => Money::inrWords((float) $invoice->total),
            'taxWords' => Money::inrWords((float) $invoice->gst_amount),
            'roundOff' => round((float) $invoice->total - (float) $invoice->subtotal - (float) $invoice->gst_amount, 2),
        ])->setPaper('a4')->output();
    }

    public function pdfFilename(Invoice $invoice): string
    {
        return 'Invoice-' . str_replace('/', '-', $invoice->invoice_no) . '.pdf';
    }
}
