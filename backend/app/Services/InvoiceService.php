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

        $units = $lease->offices->pluck('unit_no')->implode(', ');
        $label = $monthStart->format('M Y');
        $gstRate = (float) $lease->gst_rate;

        $lines = [];
        $rent = round($lease->currentRent($from) * $fraction, 2);
        $lines[] = ['type' => 'rent', 'description' => "Rent for {$label} — Office {$units}{$proRata}", 'amount' => $rent, 'gst_rate' => $gstRate];

        if ((float) $lease->cam_charge > 0) {
            $cam = round((float) $lease->cam_charge * $fraction, 2);
            $lines[] = ['type' => 'cam', 'description' => "Maintenance (CAM) charges for {$label}{$proRata}", 'amount' => $cam, 'gst_rate' => $gstRate];
        }

        $elecBills = collect();
        if ($building->bill_electricity_with_rent) {
            // Unpaid and part-paid electricity bills: only what is still due goes on the rent invoice.
            $elecBills = ElectricityBill::where('tenant_id', $tenant->id)->whereIn('status', ['unpaid', 'partly_paid'])->whereNull('invoice_id')->get();
            foreach ($elecBills as $bill) {
                $part = (float) $bill->amount_paid > 0 ? ' (balance after Rs. ' . number_format((float) $bill->amount_paid) . ' paid)' : '';
                $lines[] = [
                    'type' => 'electricity',
                    'description' => 'Electricity ' . $bill->billing_month->format('M Y') . " — {$bill->units} units @ Rs. {$bill->rate}{$part}",
                    'amount' => $bill->balance,
                    'gst_rate' => 0,
                    'sac_code' => '996912',
                ];
            }
        }

        $issueDate = now()->startOfDay();
        $dueDate = $monthStart->copy()->setDay(min($lease->rent_due_day, $monthStart->daysInMonth));
        if ($dueDate->lt($issueDate)) {
            $dueDate = $issueDate->copy()->addDays(max($lease->rent_due_day, 5));
        }

        return DB::transaction(function () use ($lease, $tenant, $building, $monthStart, $monthEnd, $lines, $elecBills, $issueDate, $dueDate, $auto) {
            $invoice = Invoice::create([
                'building_id' => $building->id,
                'tenant_id' => $tenant->id,
                'lease_id' => $lease->id,
                'invoice_no' => $this->nextNumber($building, $issueDate),
                'period_start' => $monthStart->toDateString(),
                'period_end' => $monthEnd->toDateString(),
                'issue_date' => $issueDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'status' => 'draft',
                'is_auto' => $auto,
            ]);
            $this->addLines($invoice, $lines);
            ElectricityBill::whereIn('id', $elecBills->pluck('id'))->update(['status' => 'invoiced', 'invoice_id' => $invoice->id]);
            $invoice->recalculate();

            if ($building->auto_send_invoices) {
                DB::afterCommit(fn () => $this->send($invoice->fresh()));
            }

            return $invoice;
        });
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

    /** SKY/2026-27/0001 — sequence restarts every financial year (April). */
    public function nextNumber(Building $building, Carbon $date): string
    {
        $startYear = $date->month >= 4 ? $date->year : $date->year - 1;
        $fy = $startYear . '-' . substr((string) ($startYear + 1), -2);
        $prefix = "{$building->code}/{$fy}/";

        Building::whereKey($building->id)->lockForUpdate()->first();
        $last = Invoice::where('invoice_no', 'like', $prefix . '%')->orderByDesc('invoice_no')->value('invoice_no');
        $seq = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    /** Email the invoice PDF to the tenant and mark it sent. */
    public function send(Invoice $invoice): bool
    {
        $invoice->loadMissing('tenant');
        try {
            Mail::to($invoice->tenant->email)->cc($invoice->tenant->ccEmails())->send(new InvoiceMail($invoice));
            $ok = true;
        } catch (\Throwable $e) {
            report($e);
            $ok = false;
        }

        if ($invoice->status === 'draft') {
            $invoice->status = 'sent';
        }
        $invoice->sent_at = now();
        $invoice->save();
        $invoice->recalculate();

        ReminderLog::create([
            'type' => 'invoice', 'invoice_id' => $invoice->id, 'tenant_id' => $invoice->tenant_id,
            'channel' => 'email', 'sent_to' => $invoice->tenant->email, 'status' => $ok ? 'sent' : 'failed',
        ]);

        return $ok;
    }

    public function recordPayment(Invoice $invoice, array $data, ?User $user = null): Payment
    {
        return DB::transaction(function () use ($invoice, $data, $user) {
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
        $invoice->status = 'cancelled';
        $invoice->balance = 0;
        $invoice->save();
        $bills = ElectricityBill::where('invoice_id', $invoice->id)->get();
        foreach ($bills as $bill) {
            $bill->update(['status' => 'unpaid', 'invoice_id' => null, 'paid_on' => null]);
            $bill->recalculate(); // part payments made before invoicing still count
        }

        return $invoice;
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
        $intra = ! $invoice->tenant->is_interstate;

        return Pdf::loadView('invoices.pdf', [
            'invoice' => $invoice,
            'intra' => $intra,
            'words' => Money::words((float) $invoice->total),
        ])->setPaper('a4')->output();
    }

    public function pdfFilename(Invoice $invoice): string
    {
        return 'Invoice-' . str_replace('/', '-', $invoice->invoice_no) . '.pdf';
    }
}
