<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\Building;
use App\Models\Expense;
use App\Models\ElectricityPayment;
use App\Models\ExpensePayment;
use App\Models\Partner;
use App\Models\PartnerEntry;
use App\Models\Payment;
use App\Models\ProfitRun;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Building and partner ledgers.
 *
 * Money in:  rent payments (into a company bank account or taken by a partner) and money a partner pays in.
 * Money out: paid expenses (from a bank account or a partner's own pocket) and payouts to partners.
 *
 * Partner balance = expenses they paid + money they paid in + profit shares (+/- adjustments)
 *                 - rent they took - payouts they received.
 * Positive: the building owes the partner. Negative: the partner owes the building.
 */
class LedgerService
{
    // ---------------------------------------------------------------- building

    /** Cash ledger of a building: every rupee in and out, with where it went. */
    public function buildingLedger(Building $building, ?string $from = null, ?string $to = null): array
    {
        $rows = $this->buildingRows($building->id);

        $opening = 0.0;
        foreach ($building->bankAccounts as $a) {
            $opening += (float) $a->opening_balance;
        }

        $inPeriod = $rows->filter(fn ($r) => (! $from || $r['date'] >= $from) && (! $to || $r['date'] <= $to))->values();

        $income = $inPeriod->whereIn('kind', ['rent', 'electricity'])->sum('in');
        $expenses = $inPeriod->where('kind', 'expense')->sum('out');

        return [
            'rows' => $inPeriod->sortByDesc(fn ($r) => $r['date'].sprintf('%010d', $r['sort']))->values(),
            'period' => [
                'from' => $from, 'to' => $to,
                'income' => round($income, 2),
                'expenses' => round($expenses, 2),
                'net' => round($income - $expenses, 2),
                'paid_in' => round($inPeriod->where('kind', 'paid_in')->sum('in'), 2),
                'payouts' => round($inPeriod->where('kind', 'payout')->sum('out'), 2),
            ],
            'all_time' => [
                'income' => round($rows->whereIn('kind', ['rent', 'electricity'])->sum('in'), 2),
                'expenses' => round($rows->where('kind', 'expense')->sum('out'), 2),
                'distributed' => round((float) ProfitRun::where('building_id', $building->id)->sum('profit'), 2),
            ],
            'accounts' => $this->accountBalances($building),
            'partners' => $this->partnerBalances($building),
            'unassigned' => round(
                $rows->whereIn('kind', ['rent', 'electricity'])->whereNull('bank_account_id')->whereNull('partner_id')->sum('in')
                - $rows->where('kind', 'expense')->whereNull('bank_account_id')->whereNull('partner_id')->sum('out'), 2),
            'bills_due' => round((float) Expense::approved()->where('building_id', $building->id)->where('payment_status', '!=', 'paid')->sum(DB::raw('amount + gst_amount - amount_paid')), 2),
            'opening_total' => round($opening, 2),
            'last_profit_run_to' => optional(ProfitRun::where('building_id', $building->id)->orderByDesc('period_to')->first())->period_to?->format('Y-m-d'),
        ];
    }

    /** All cash rows of a building (rent, expenses, partner paid-in and payouts). */
    private function buildingRows(int $buildingId): Collection
    {
        $rows = collect();

        $payments = Payment::query()
            ->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->where('invoices.building_id', $buildingId)
            ->with(['invoice:id,invoice_no,tenant_id', 'invoice.tenant:id,name', 'bankAccount:id,name', 'partner:id,name'])
            ->select('payments.*')
            ->get();
        foreach ($payments as $p) {
            $rows->push($this->row($p->paid_on->format('Y-m-d'), 'rent', 'Rent received — '.($p->invoice->tenant->name ?? 'Tenant').' · '.$p->invoice->invoice_no,
                (float) $p->amount, 0, $p->bank_account_id, $p->partner_id, $p->bankAccount?->name, $p->partner?->name, 'payment', $p->id, $p->mode, $p->invoice_id));
        }

        // Electricity paid directly (not through a rent invoice)
        $elec = ElectricityPayment::query()
            ->join('electricity_bills', 'electricity_bills.id', '=', 'electricity_payments.electricity_bill_id')
            ->join('tenants', 'tenants.id', '=', 'electricity_bills.tenant_id')
            ->where('tenants.building_id', $buildingId)
            ->with(['bill:id,tenant_id,billing_month,amount', 'bill.tenant:id,name', 'bankAccount:id,name', 'partner:id,name'])
            ->select('electricity_payments.*')->get();
        foreach ($elec as $x) {
            $rows->push($this->row($x->paid_on->format('Y-m-d'), 'electricity', 'Electricity received — '.($x->bill->tenant->name ?? 'Tenant').' · '.$x->bill->billing_month->format('M Y'),
                (float) $x->amount, 0, $x->bank_account_id, $x->partner_id, $x->bankAccount?->name, $x->partner?->name, 'electricity_payment', $x->id, $x->mode));
        }

        $expPays = ExpensePayment::query()
            ->join('expenses', 'expenses.id', '=', 'expense_payments.expense_id')
            ->where('expenses.building_id', $buildingId)
            ->with(['expense:id,description,vendor_id,amount,gst_amount,amount_paid', 'expense.vendor:id,name', 'bankAccount:id,name', 'partner:id,name'])
            ->select('expense_payments.*')->get();
        foreach ($expPays as $x) {
            $e = $x->expense;
            $part = abs((float) $x->amount - $e->total) > 0.5 ? ' (part payment of ₹'.number_format($e->total, 0).')' : '';
            $rows->push($this->row($x->paid_on->format('Y-m-d'), 'expense', $e->description.($e->vendor ? ' — '.$e->vendor->name : '').$part,
                0, (float) $x->amount, $x->bank_account_id, $x->partner_id, $x->bankAccount?->name, $x->partner?->name, 'expense_payment', $x->id, $x->mode));
        }

        $entries = PartnerEntry::where('building_id', $buildingId)->whereIn('type', ['paid_in', 'payout'])
            ->with(['partner:id,name', 'bankAccount:id,name'])->get();
        foreach ($entries as $x) {
            $in = $x->type === 'paid_in';
            $desc = ($in ? 'Paid in by ' : 'Paid out to ').$x->partner->name.($x->description ? ' — '.$x->description : '');
            $rows->push($this->row($x->entry_date->format('Y-m-d'), $x->type, $desc,
                $in ? (float) $x->amount : 0, $in ? 0 : (float) $x->amount, $x->bank_account_id, $x->partner_id, $x->bankAccount?->name, $x->partner->name, 'entry', $x->id, $x->mode));
        }

        return $rows;
    }

    private function row(string $date, string $kind, string $desc, float $in, float $out, $bankId, $partnerId, $bankName, $partnerName, string $refType, int $refId, $mode = null, $invoiceId = null): array
    {
        // The "via" column: which bank account or which partner the money passed through.
        $via = match (true) {
            in_array($kind, ['paid_in', 'payout'], true) => $bankName ? $bankName : 'Cash',
            (bool) $bankId => $bankName,
            (bool) $partnerId => $partnerName.' (own pocket)',
            default => 'Not set',
        };
        static $seq = 0;

        return [
            'date' => $date, 'kind' => $kind, 'description' => $desc,
            'in' => round($in, 2), 'out' => round($out, 2),
            'bank_account_id' => $bankId, 'partner_id' => $partnerId,
            'via' => $via, 'mode' => $mode,
            'ref_type' => $refType, 'ref_id' => $refId, 'invoice_id' => $invoiceId,
            'sort' => ++$seq,
        ];
    }

    /** Balance of every company bank account of a building. */
    public function accountBalances(Building $building): array
    {
        $ids = $building->bankAccounts->pluck('id');
        $in = Payment::whereIn('bank_account_id', $ids)->groupBy('bank_account_id')->selectRaw('bank_account_id, SUM(amount) s')->pluck('s', 'bank_account_id');
        $elecIn = ElectricityPayment::whereIn('bank_account_id', $ids)->groupBy('bank_account_id')->selectRaw('bank_account_id, SUM(amount) s')->pluck('s', 'bank_account_id');
        $out = ExpensePayment::whereIn('bank_account_id', $ids)->groupBy('bank_account_id')->selectRaw('bank_account_id, SUM(amount) s')->pluck('s', 'bank_account_id');
        $paidIn = PartnerEntry::whereIn('bank_account_id', $ids)->where('type', 'paid_in')->groupBy('bank_account_id')->selectRaw('bank_account_id, SUM(amount) s')->pluck('s', 'bank_account_id');
        $payouts = PartnerEntry::whereIn('bank_account_id', $ids)->where('type', 'payout')->groupBy('bank_account_id')->selectRaw('bank_account_id, SUM(amount) s')->pluck('s', 'bank_account_id');

        return $building->bankAccounts->map(fn (BankAccount $a) => [
            'id' => $a->id,
            'name' => $a->name,
            'bank_name' => $a->bank_name,
            'account_no' => $a->account_no,
            'ifsc' => $a->ifsc,
            'is_default' => $a->is_default,
            'opening_balance' => (float) $a->opening_balance,
            'opening_date' => $a->opening_date?->format('Y-m-d'),
            'balance' => round((float) $a->opening_balance + (float) ($in[$a->id] ?? 0) + (float) ($elecIn[$a->id] ?? 0) + (float) ($paidIn[$a->id] ?? 0)
                - (float) ($out[$a->id] ?? 0) - (float) ($payouts[$a->id] ?? 0), 2),
        ])->values()->all();
    }

    /** Each partner's share and balance in one building. */
    public function partnerBalances(Building $building): array
    {
        $partners = $building->partners;

        return $partners->map(function (Partner $p) use ($building) {
            $t = $this->partnerTotals($p->id, $building->id);

            return ['id' => $p->id, 'name' => $p->name, 'share_pct' => (float) $p->pivot->share_pct] + $t;
        })->values()->all();
    }

    // ---------------------------------------------------------------- partner

    /** Totals for one partner, optionally in one building. */
    public function partnerTotals(int $partnerId, ?int $buildingId = null): array
    {
        $took = (float) Payment::where('payments.partner_id', $partnerId)
            ->when($buildingId, fn ($q) => $q->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->where('invoices.building_id', $buildingId))
            ->sum('payments.amount');
        $took += (float) ElectricityPayment::where('electricity_payments.partner_id', $partnerId)
            ->when($buildingId, fn ($q) => $q->join('electricity_bills', 'electricity_bills.id', '=', 'electricity_payments.electricity_bill_id')
                ->join('tenants', 'tenants.id', '=', 'electricity_bills.tenant_id')->where('tenants.building_id', $buildingId))
            ->sum('electricity_payments.amount');
        $paidExp = (float) ExpensePayment::where('expense_payments.partner_id', $partnerId)
            ->when($buildingId, fn ($q) => $q->join('expenses', 'expenses.id', '=', 'expense_payments.expense_id')->where('expenses.building_id', $buildingId))
            ->sum('expense_payments.amount');
        $e = PartnerEntry::where('partner_id', $partnerId)->when($buildingId, fn ($q) => $q->where('building_id', $buildingId))
            ->groupBy('type')->selectRaw('type, SUM(amount) s')->pluck('s', 'type');

        $paidIn = (float) ($e['paid_in'] ?? 0);
        $payout = (float) ($e['payout'] ?? 0);
        $profit = (float) ($e['profit_share'] ?? 0);
        $adj = (float) ($e['adjustment'] ?? 0);

        return [
            'rent_taken' => round($took, 2),
            'expenses_paid' => round($paidExp, 2),
            'paid_in' => round($paidIn, 2),
            'payouts' => round($payout, 2),
            'profit_share' => round($profit, 2),
            'adjustments' => round($adj, 2),
            'balance' => round($paidExp + $paidIn + $profit + $adj - $took - $payout, 2),
        ];
    }

    /** Every line of a partner's ledger, oldest first, with a running balance. */
    public function partnerLedger(Partner $partner, array $buildingIds, ?int $onlyBuilding = null): array
    {
        $ids = $onlyBuilding ? array_values(array_intersect($buildingIds, [$onlyBuilding])) : $buildingIds;
        $names = Building::whereIn('id', $ids)->pluck('name', 'id');
        $rows = collect();

        $payments = Payment::query()->join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->where('payments.partner_id', $partner->id)->whereIn('invoices.building_id', $ids)
            ->with(['invoice:id,invoice_no,tenant_id', 'invoice.tenant:id,name'])
            ->select('payments.*', 'invoices.building_id as b_id')->get();
        foreach ($payments as $p) {
            $rows->push(['date' => $p->paid_on->format('Y-m-d'), 'building_id' => (int) $p->b_id, 'kind' => 'rent_taken',
                'description' => 'Took rent from '.($p->invoice->tenant->name ?? 'tenant').' · '.$p->invoice->invoice_no,
                'debit' => (float) $p->amount, 'credit' => 0.0, 'ref_type' => 'payment', 'ref_id' => $p->id]);
        }

        $elec = ElectricityPayment::query()
            ->join('electricity_bills', 'electricity_bills.id', '=', 'electricity_payments.electricity_bill_id')
            ->join('tenants', 'tenants.id', '=', 'electricity_bills.tenant_id')
            ->where('electricity_payments.partner_id', $partner->id)->whereIn('tenants.building_id', $ids)
            ->with(['bill:id,tenant_id,billing_month', 'bill.tenant:id,name'])
            ->select('electricity_payments.*', 'tenants.building_id as b_id')->get();
        foreach ($elec as $x) {
            $rows->push(['date' => $x->paid_on->format('Y-m-d'), 'building_id' => (int) $x->b_id, 'kind' => 'rent_taken',
                'description' => 'Took electricity payment from '.($x->bill->tenant->name ?? 'tenant').' · '.$x->bill->billing_month->format('M Y'),
                'debit' => (float) $x->amount, 'credit' => 0.0, 'ref_type' => 'electricity_payment', 'ref_id' => $x->id]);
        }

        $expPays = ExpensePayment::query()->join('expenses', 'expenses.id', '=', 'expense_payments.expense_id')
            ->where('expense_payments.partner_id', $partner->id)->whereIn('expenses.building_id', $ids)
            ->with(['expense:id,description,vendor_id,amount,gst_amount', 'expense.vendor:id,name'])
            ->select('expense_payments.*', 'expenses.building_id as b_id')->get();
        foreach ($expPays as $x) {
            $e = $x->expense;
            $rows->push(['date' => $x->paid_on->format('Y-m-d'), 'building_id' => (int) $x->b_id, 'kind' => 'expense_paid',
                'description' => 'Paid '.($e->vendor ? $e->vendor->name.' for ' : 'expense: ').$e->description.(abs((float) $x->amount - $e->total) > 0.5 ? ' (part of ₹'.number_format($e->total, 0).')' : ''),
                'debit' => 0.0, 'credit' => (float) $x->amount, 'ref_type' => 'expense_payment', 'ref_id' => $x->id]);
        }

        $entries = PartnerEntry::where('partner_id', $partner->id)->whereIn('building_id', $ids)->with('bankAccount:id,name')->get();
        foreach ($entries as $x) {
            $s = $x->signedAmount();
            $desc = match ($x->type) {
                'paid_in' => 'Paid in to '.($x->bankAccount?->name ?? 'the building'),
                'payout' => 'Payout from '.($x->bankAccount?->name ?? 'the building'),
                'profit_share' => $s >= 0 ? 'Share of profit' : 'Share of loss',
                default => 'Adjustment',
            };
            $rows->push(['date' => $x->entry_date->format('Y-m-d'), 'building_id' => $x->building_id, 'kind' => $x->type,
                'description' => $desc.($x->description ? ' — '.$x->description : ''),
                'debit' => $s < 0 ? -$s : 0.0, 'credit' => $s > 0 ? $s : 0.0, 'ref_type' => 'entry', 'ref_id' => $x->id,
                'deletable' => $x->type !== 'profit_share', 'profit_run_id' => $x->profit_run_id]);
        }

        $order = ['profit_share' => 0, 'expense_paid' => 1, 'paid_in' => 2, 'adjustment' => 3, 'rent_taken' => 4, 'payout' => 5];
        $rows = $rows->sortBy(fn ($r) => $r['date'].($order[$r['kind']] ?? 9).sprintf('%010d', $r['ref_id']))->values();

        $bal = 0.0;
        $rows = $rows->map(function ($r) use (&$bal, $names) {
            $bal = round($bal + $r['credit'] - $r['debit'], 2);

            return $r + ['balance' => $bal, 'building' => $names[$r['building_id']] ?? ''];
        });

        return $rows->all();
    }

    // ---------------------------------------------------------------- profit

    /** Suggested profit for a period: rent received minus paid expenses. */
    public function profitPreview(Building $building, string $from, string $to): array
    {
        $income = (float) Payment::join('invoices', 'invoices.id', '=', 'payments.invoice_id')
            ->where('invoices.building_id', $building->id)
            ->whereBetween('payments.paid_on', [$from, $to])->sum('payments.amount');
        $income += (float) ElectricityPayment::join('electricity_bills', 'electricity_bills.id', '=', 'electricity_payments.electricity_bill_id')
            ->join('tenants', 'tenants.id', '=', 'electricity_bills.tenant_id')->where('tenants.building_id', $building->id)
            ->whereBetween('electricity_payments.paid_on', [$from, $to])->sum('electricity_payments.amount');
        $expenses = (float) ExpensePayment::join('expenses', 'expenses.id', '=', 'expense_payments.expense_id')
            ->where('expenses.building_id', $building->id)
            ->whereBetween('expense_payments.paid_on', [$from, $to])->sum('expense_payments.amount');
        $profit = round($income - $expenses, 2);
        $overlap = ProfitRun::where('building_id', $building->id)
            ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)->first();

        return [
            'income' => round($income, 2),
            'expenses' => round($expenses, 2),
            'profit' => $profit,
            'split' => $this->split($building, $profit),
            'shares_total' => round((float) $building->partners->sum('pivot.share_pct'), 3),
            'overlap' => $overlap ? ['id' => $overlap->id, 'from' => $overlap->period_from->format('Y-m-d'), 'to' => $overlap->period_to->format('Y-m-d')] : null,
        ];
    }

    /** Split an amount by share; the last partner gets the rounding remainder. */
    public function split(Building $building, float $amount): array
    {
        $partners = $building->partners->values();
        $out = [];
        $left = round($amount, 2);
        foreach ($partners as $i => $p) {
            $part = $i === $partners->count() - 1 ? $left : round($amount * (float) $p->pivot->share_pct / 100, 2);
            $left = round($left - $part, 2);
            $out[] = ['partner_id' => $p->id, 'name' => $p->name, 'share_pct' => (float) $p->pivot->share_pct, 'amount' => $part];
        }

        return $out;
    }
}
