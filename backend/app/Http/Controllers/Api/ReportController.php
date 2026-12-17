<?php

namespace App\Http\Controllers\Api;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports for the CA, accountant and admin: GST summary and CSV downloads (open in Excel / import into Tally).
 * Filters: from, to (dates), building_id.
 */
class ReportController extends ApiController
{
    /** Month-by-month GST on invoices (by invoice date), with CGST / SGST / IGST split. */
    public function gstSummary(Request $request)
    {
        [$from, $to, $ids] = $this->filters($request);

        $invoices = Invoice::with(['lines', 'tenant:id,is_interstate'])
            ->whereIn('building_id', $ids)->where('status', '!=', 'cancelled')->where('status', '!=', 'draft')
            ->whereBetween('issue_date', [$from, $to])->get();

        $months = [];
        foreach ($invoices as $inv) {
            $m = $inv->issue_date->format('Y-m');
            $row = $months[$m] ?? ['month' => $inv->issue_date->format('M Y'), 'invoices' => 0, 'taxable' => 0, 'exempt' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0, 'total' => 0];
            $row['invoices']++;
            foreach ($inv->lines as $l) {
                if ((float) $l->gst_rate > 0) {
                    $row['taxable'] += (float) $l->amount;
                } else {
                    $row['exempt'] += (float) $l->amount;
                }
            }
            if ($inv->tenant?->is_interstate) {
                $row['igst'] += (float) $inv->gst_amount;
            } else {
                $row['cgst'] += (float) $inv->gst_amount / 2;
                $row['sgst'] += (float) $inv->gst_amount / 2;
            }
            $row['total'] += (float) $inv->total;
            $months[$m] = $row;
        }
        ksort($months);
        $rows = array_values(array_map(fn ($r) => array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $r), $months));

        $tds = (float) Payment::whereHas('invoice', fn ($q) => $q->whereIn('building_id', $ids))->whereBetween('paid_on', [$from, $to])->sum('tds_amount');
        $collected = (float) Payment::whereHas('invoice', fn ($q) => $q->whereIn('building_id', $ids))->whereBetween('paid_on', [$from, $to])->sum('amount');
        $expenses = Expense::approved()->whereIn('building_id', $ids)->whereBetween('expense_date', [$from, $to]);

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'months' => $rows,
            'totals' => [
                'taxable' => round(array_sum(array_column($rows, 'taxable')), 2),
                'cgst' => round(array_sum(array_column($rows, 'cgst')), 2),
                'sgst' => round(array_sum(array_column($rows, 'sgst')), 2),
                'igst' => round(array_sum(array_column($rows, 'igst')), 2),
                'invoiced' => round(array_sum(array_column($rows, 'total')), 2),
                'collected' => round($collected, 2),
                'tds' => round($tds, 2),
                'expenses' => round((float) (clone $expenses)->sum('amount'), 2),
                'expense_gst' => round((float) (clone $expenses)->sum('gst_amount'), 2),
            ],
        ];
    }

    public function invoicesCsv(Request $request): StreamedResponse
    {
        [$from, $to, $ids] = $this->filters($request);
        $rows = Invoice::with(['tenant:id,name,gstin,is_interstate', 'building:id,name'])
            ->whereIn('building_id', $ids)->where('status', '!=', 'draft')
            ->whereBetween('issue_date', [$from, $to])->orderBy('issue_date')->orderBy('id')->get();

        return $this->csv('invoices', ['Invoice no', 'Invoice date', 'Due date', 'Building', 'Tenant', 'Tenant GSTIN', 'Period', 'Taxable value', 'CGST', 'SGST', 'IGST', 'Total', 'Received incl TDS', 'Balance', 'Status'],
            $rows->map(function (Invoice $i) {
                $inter = $i->tenant?->is_interstate;
                $gst = (float) $i->gst_amount;
                $cancelled = $i->status === 'cancelled';

                return [
                    $i->invoice_no, $i->issue_date->format('d-m-Y'), $i->due_date->format('d-m-Y'), $i->building?->name, $i->tenant?->name, $i->tenant?->gstin,
                    $i->period_start?->format('M Y') ?? 'One-off', $cancelled ? 0 : $i->subtotal,
                    $cancelled || $inter ? 0 : round($gst / 2, 2), $cancelled || $inter ? 0 : round($gst / 2, 2), $cancelled || ! $inter ? 0 : $gst,
                    $cancelled ? 0 : $i->total, $i->amount_paid, $i->balance, $i->status,
                ];
            }));
    }

    public function paymentsCsv(Request $request): StreamedResponse
    {
        [$from, $to, $ids] = $this->filters($request);
        $rows = Payment::with(['invoice:id,invoice_no,building_id,tenant_id', 'invoice.building:id,name', 'invoice.tenant:id,name,pan'])
            ->whereHas('invoice', fn ($q) => $q->whereIn('building_id', $ids))
            ->whereBetween('paid_on', [$from, $to])->orderBy('paid_on')->get();

        return $this->csv('payments', ['Date', 'Invoice no', 'Building', 'Tenant', 'Tenant PAN', 'Amount received', 'TDS deducted', 'Total credited', 'Mode', 'Reference'],
            $rows->map(fn (Payment $p) => [
                $p->paid_on->format('d-m-Y'), $p->invoice?->invoice_no, $p->invoice?->building?->name, $p->invoice?->tenant?->name, $p->invoice?->tenant?->pan,
                $p->amount, $p->tds_amount, round((float) $p->amount + (float) $p->tds_amount, 2), $p->mode, $p->reference,
            ]));
    }

    public function expensesCsv(Request $request): StreamedResponse
    {
        [$from, $to, $ids] = $this->filters($request);
        $rows = Expense::approved()->with(['building:id,name', 'vendor:id,name,gstin,pan', 'tags:id,name', 'office:id,unit_no'])
            ->whereIn('building_id', $ids)->whereBetween('expense_date', [$from, $to])->orderBy('expense_date')->get();

        return $this->csv('expenses', ['Date', 'Building', 'Office', 'Description', 'Tags', 'Vendor', 'Vendor GSTIN', 'Vendor PAN', 'Amount', 'GST', 'Total', 'Paid so far', 'Due', 'Status', 'Mode'],
            $rows->map(fn (Expense $e) => [
                $e->expense_date->format('d-m-Y'), $e->building?->name, $e->office?->unit_no, $e->description, $e->tags->pluck('name')->implode('; '),
                $e->vendor?->name, $e->vendor?->gstin, $e->vendor?->pan, $e->amount, $e->gst_amount, $e->total, $e->amount_paid, $e->balance, $e->payment_status, $e->payment_mode,
            ]));
    }

    /** Defaults to the current financial year (April–March). */
    private function filters(Request $request): array
    {
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date', 'building_id' => 'nullable|integer']);
        $now = now();
        $fyStart = Carbon::create($now->month >= 4 ? $now->year : $now->year - 1, 4, 1);
        $from = $request->from ? Carbon::parse($request->from)->startOfDay() : $fyStart;
        $to = $request->to ? Carbon::parse($request->to)->endOfDay() : $fyStart->copy()->addYear()->subDay()->endOfDay();

        $ids = $this->buildingIds($request);
        if ($request->building_id) {
            $this->ensureBuilding($request, $request->building_id);
            $ids = [(int) $request->building_id];
        }

        return [$from, $to, $ids];
    }

    private function csv(string $name, array $header, $rows): StreamedResponse
    {
        $filename = $name . '-' . now()->format('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ₹ and names correctly
            fputcsv($out, $header);
            foreach ($rows as $r) {
                // Prefix cells that start with = + - @ so a spreadsheet never runs them as formulas.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v, $r));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
