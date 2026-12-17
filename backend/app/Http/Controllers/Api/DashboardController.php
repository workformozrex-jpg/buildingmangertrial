<?php

namespace App\Http\Controllers\Api;

use App\Models\Contact;
use App\Models\Document;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Office;
use App\Models\SecurityDeposit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends ApiController
{
    public function index(Request $request)
    {
        $ids = $this->buildingIds($request);
        if ($request->building_id) {
            $this->ensureBuilding($request, $request->building_id);
            $ids = [(int) $request->building_id];
        }

        $today = now()->startOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $monthEnd = $today->copy()->endOfMonth();

        $inv = fn () => Invoice::whereIn('building_id', $ids);
        $open = fn () => $inv()->whereIn('status', ['sent', 'partly_paid', 'overdue']);

        $invoicedMonth = (float) $inv()->where('status', '!=', 'cancelled')->whereBetween('issue_date', [$monthStart, $monthEnd])->sum('total');
        $collectedMonth = (float) DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->whereIn('invoices.building_id', $ids)->whereBetween('paid_on', [$monthStart, $monthEnd])
            ->sum(DB::raw('payments.amount + payments.tds_amount'));

        $offices = Office::whereIn('building_id', $ids)->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
        $totalOffices = (int) $offices->sum();
        $occupied = (int) (($offices['occupied'] ?? 0) + ($offices['notice'] ?? 0));

        $due7 = $open()->whereBetween('due_date', [$today, $today->copy()->addDays(7)]);

        $cards = [
            'invoiced_month' => $invoicedMonth,
            'collected_month' => $collectedMonth,
            'collection_pct' => $invoicedMonth > 0 ? round($collectedMonth * 100 / $invoicedMonth, 1) : null,
            'outstanding' => (float) $open()->sum('balance'),
            'overdue_count' => $open()->whereDate('due_date', '<', $today)->count(),
            'overdue_amount' => (float) $open()->whereDate('due_date', '<', $today)->sum('balance'),
            'due_7_amount' => (float) (clone $due7)->sum('balance'),
            'due_7_count' => (clone $due7)->distinct()->count('tenant_id'),
            'offices_total' => $totalOffices,
            'offices_occupied' => $occupied,
            'offices_available' => (int) ($offices['available'] ?? 0),
            'offices_in_process' => (int) ($offices['in_process'] ?? 0),
            'occupancy_pct' => $totalOffices ? round($occupied * 100 / $totalOffices, 1) : 0,
            'maintenance_month' => (float) Expense::approved()->whereIn('building_id', $ids)->whereBetween('expense_date', [$monthStart, $monthEnd])->sum('amount'),
            'expenses_pending' => Expense::whereIn('building_id', $ids)->where('approval_status', 'pending')->count(),
            'deposits_held' => (float) SecurityDeposit::whereIn('status', ['held', 'partly_refunded'])
                ->whereHas('tenant', fn ($q) => $q->whereIn('building_id', $ids))
                ->get()->sum(fn ($d) => (float) $d->amount_received - (float) $d->refund_amount),
            // Tenants whose signed / notarised rent agreement is not uploaded yet
            'agreements_pending' => \App\Models\Tenant::whereIn('building_id', $ids)->where('status', '!=', 'vacated')
                ->whereDoesntHave('documents', fn ($q) => $q->whereIn('doc_type', ['notarised_agreement', 'lease_agreement']))->count(),
        ];

        return [
            'cards' => $cards,
            'upcoming_rent' => $this->upcomingRent($ids, $today),
            'recent_invoices' => $inv()->with(['tenant:id,name', 'building:id,name'])
                ->orderByRaw("FIELD(status,'overdue') DESC")->orderByDesc('issue_date')->orderByDesc('id')->limit(15)->get(),
            'leases_expiring' => Lease::with(['tenant:id,name,building_id', 'tenant.building:id,name', 'offices:id,unit_no'])
                ->where('status', 'active')->whereBetween('end_date', [$today, $today->copy()->addDays(90)])
                ->whereHas('tenant', fn ($q) => $q->whereIn('building_id', $ids))
                ->orderBy('end_date')->get(),
            'amc_expiring' => Contact::where('type', 'vendor')->whereNotNull('amc_end')
                ->whereBetween('amc_end', [$today, $today->copy()->addDays(30)])->orderBy('amc_end')->get(['id', 'name', 'category', 'amc_end']),
            'documents_expiring' => Document::whereNotNull('expiry_date')->whereBetween('expiry_date', [$today, $today->copy()->addDays(30)])
                ->orderBy('expiry_date')->limit(20)->get(),
            'collection_trend' => $this->trend($ids),
            'maintenance_by_tag' => DB::table('expenses')->where('expenses.approval_status', 'approved')->join('expense_tag', 'expense_tag.expense_id', '=', 'expenses.id')
                ->join('tags', 'tags.id', '=', 'expense_tag.tag_id')
                ->whereIn('expenses.building_id', $ids)->whereYear('expense_date', $today->year)
                ->groupBy('tags.id', 'tags.name', 'tags.color')
                ->orderByDesc('total')
                ->get(['tags.name', 'tags.color', DB::raw('SUM(expenses.amount) total')]),
        ];
    }

    /**
     * Rent falling due in the next 30 days, grouped Overdue / Due today / Next 7 days / Next 30 days.
     * Uses open invoices, plus active leases whose next invoice has not been raised yet.
     */
    private function upcomingRent(array $ids, $today): array
    {
        $rows = Invoice::with(['tenant:id,name,phone', 'building:id,name', 'lease.offices:id,unit_no'])
            ->whereIn('building_id', $ids)->whereIn('status', ['draft', 'sent', 'partly_paid', 'overdue'])
            ->whereDate('due_date', '<=', $today->copy()->addDays(30))
            ->orderBy('due_date')->get()
            ->map(fn (Invoice $i) => [
                'tenant_id' => $i->tenant_id,
                'tenant' => $i->tenant->name,
                'phone' => $i->tenant->phone,
                'building' => $i->building->name,
                'offices' => $i->lease?->offices->pluck('unit_no')->implode(', '),
                'due_date' => $i->due_date->toDateString(),
                'amount' => (float) $i->balance,
                'invoice_id' => $i->id,
                'invoice_no' => $i->invoice_no,
                'invoice_status' => $i->status,
            ]);

        // Projected: leases with no invoice yet for the month whose due date is within 30 days.
        $leases = Lease::with(['tenant:id,name,phone,building_id,status', 'tenant.building:id,name', 'offices:id,unit_no'])
            ->where('status', 'active')->whereHas('tenant', fn ($q) => $q->whereIn('building_id', $ids)->where('status', '!=', 'vacated'))->get();
        foreach ($leases as $lease) {
            foreach ([$today->copy(), $today->copy()->addMonthNoOverflow()] as $m) {
                $due = $m->copy()->setDay(min($lease->rent_due_day, $m->daysInMonth))->startOfDay();
                if ($due->lt($today) || $due->gt($today->copy()->addDays(30)) || $due->gt($lease->lastBillableDate()) || $lease->start_date->gt($due)) {
                    continue;
                }
                $has = Invoice::where('lease_id', $lease->id)->whereDate('period_start', $m->copy()->startOfMonth()->toDateString())->exists();
                if ($has) {
                    continue;
                }
                $rows->push([
                    'tenant_id' => $lease->tenant_id,
                    'tenant' => $lease->tenant->name,
                    'phone' => $lease->tenant->phone,
                    'building' => $lease->tenant->building->name,
                    'offices' => $lease->offices->pluck('unit_no')->implode(', '),
                    'due_date' => $due->toDateString(),
                    'amount' => round($lease->currentRent($due) + (float) $lease->cam_charge, 2),
                    'invoice_id' => null,
                    'invoice_no' => null,
                    'invoice_status' => 'not_invoiced',
                ]);
            }
        }

        $groups = ['overdue' => [], 'today' => [], 'next_7' => [], 'next_30' => []];
        foreach ($rows->sortBy('due_date')->values() as $r) {
            $days = (int) $today->diffInDays(\Carbon\Carbon::parse($r['due_date']), false);
            $r['days'] = $days;
            $key = $days < 0 ? 'overdue' : ($days === 0 ? 'today' : ($days <= 7 ? 'next_7' : 'next_30'));
            $groups[$key][] = $r;
        }

        return $groups;
    }

    /** Invoiced vs collected, last 12 months. */
    private function trend(array $ids): array
    {
        $start = now()->startOfMonth()->subMonths(11);
        $invoiced = Invoice::whereIn('building_id', $ids)->where('status', '!=', 'cancelled')->where('issue_date', '>=', $start)
            ->selectRaw("DATE_FORMAT(issue_date,'%Y-%m') m, SUM(total) t")->groupBy('m')->pluck('t', 'm');
        $collected = DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->whereIn('invoices.building_id', $ids)->where('paid_on', '>=', $start)
            ->selectRaw("DATE_FORMAT(paid_on,'%Y-%m') m, SUM(payments.amount + payments.tds_amount) t")->groupBy('m')->pluck('t', 'm');

        $out = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $start->copy()->addMonths($i);
            $k = $m->format('Y-m');
            $out[] = ['month' => $m->format('M y'), 'invoiced' => (float) ($invoiced[$k] ?? 0), 'collected' => (float) ($collected[$k] ?? 0)];
        }

        return $out;
    }
}
