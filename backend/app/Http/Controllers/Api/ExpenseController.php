<?php

namespace App\Http\Controllers\Api;

use App\Models\Expense;
use App\Models\ExpensePayment;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExpenseController extends ApiController
{
    public function index(Request $request)
    {
        $q = $this->filtered($request);

        $totals = (clone $q)->selectRaw('COALESCE(SUM(amount),0) amount, COALESCE(SUM(gst_amount),0) gst, COALESCE(SUM(amount + gst_amount - amount_paid),0) due, COUNT(*) n')->first();

        $byTag = Tag::query()
            ->select('tags.id', 'tags.name', 'tags.color', DB::raw('SUM(expenses.amount) total'), DB::raw('COUNT(*) n'))
            ->join('expense_tag', 'expense_tag.tag_id', '=', 'tags.id')
            ->joinSub((clone $q)->select('expenses.id', 'expenses.amount'), 'expenses', 'expenses.id', '=', 'expense_tag.expense_id')
            ->groupBy('tags.id', 'tags.name', 'tags.color')
            ->orderByDesc('total')
            ->get();

        return [
            'data' => $q->with(['tags:id,name,color', 'vendor:id,name,category', 'office:id,unit_no', 'building:id,name', 'documents', 'payments.bankAccount:id,name', 'payments.partner:id,name'])
                ->orderByDesc('expense_date')->orderByDesc('id')->limit(500)->get(),
            'totals' => ['amount' => (float) $totals->amount, 'gst' => (float) $totals->gst, 'due' => round(max((float) $totals->due, 0), 2), 'count' => (int) $totals->n],
            'by_tag' => $byTag,
        ];
    }

    /**
     * New bill. payment_status: unpaid, paid (in full) or partly_paid (with paid_now).
     * A payment made now is recorded with where it came from: a bank account or a partner's own pocket.
     */
    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->ensureBuilding($request, $data['building_id']);
        $pay = $request->validate([
            'paid_now' => 'nullable|numeric|min:0',
            'paid_on' => 'nullable|date',
            'reference' => 'nullable|string|max:100',
        ]);
        $total = round((float) $data['amount'] + (float) $data['gst_amount'], 2);
        $now = match ($data['payment_status']) {
            'paid' => $total,
            'partly_paid' => (float) ($pay['paid_now'] ?? 0),
            default => 0.0,
        };
        abort_if($data['payment_status'] === 'partly_paid' && ($now <= 0 || $now >= $total), 422, 'For a part payment, enter an amount paid now that is less than the bill total of ₹'.number_format($total, 2).'.');
        $source = $now > 0 ? $this->moneySource($request->only('bank_account_id', 'partner_id'), (int) $data['building_id']) : [];

        $expense = DB::transaction(function () use ($data, $request, $now, $pay, $source) {
            $expense = Expense::create(['payment_status' => 'unpaid', 'amount_paid' => 0] + $data + ['created_by' => $request->user()->id]);
            $expense->tags()->sync($data['tag_ids']);
            if ($now > 0) {
                $expense->payments()->create($source + [
                    'paid_on' => $pay['paid_on'] ?? $data['expense_date'], 'amount' => $now, 'mode' => $data['payment_mode'] ?? null,
                    'reference' => $pay['reference'] ?? null, 'recorded_by' => $request->user()->id,
                ]);
            }
            $expense->recalculate();

            return $expense;
        });

        return response()->json($expense->load('tags', 'vendor:id,name', 'payments'), 201);
    }

    /** Edit the bill itself. Payments are added and removed separately. */
    public function update(Request $request, Expense $expense)
    {
        $this->ensureBuilding($request, $expense->building_id);
        $data = $this->validated($request);
        $this->ensureBuilding($request, $data['building_id']);
        unset($data['payment_status']);
        abort_if((float) $data['amount'] + (float) $data['gst_amount'] < (float) $expense->amount_paid - 0.5, 422, 'The bill total cannot be less than the ₹'.number_format((float) $expense->amount_paid, 2).' already paid. Delete a payment first.');
        abort_if($data['building_id'] != $expense->building_id && $expense->payments()->exists(), 422, 'This bill has payments recorded, so it cannot move to another building.');
        $expense->update($data);
        $expense->tags()->sync($data['tag_ids']);
        $expense->recalculate();

        return $expense->load('tags', 'vendor:id,name', 'payments');
    }

    /** Pay a bill in full or in part. */
    public function storePayment(Request $request, Expense $expense)
    {
        $this->ensureBuilding($request, $expense->building_id);
        $data = $request->validate([
            'amount' => 'required|numeric|gt:0',
            'paid_on' => 'required|date',
            'mode' => 'nullable|in:cash,bank,upi,cheque',
            'bank_account_id' => 'nullable|integer',
            'partner_id' => 'nullable|integer',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);
        abort_if($data['amount'] > $expense->balance + 0.5, 422, 'That is more than the ₹'.number_format($expense->balance, 2).' still due on this bill.');
        $data = $this->moneySource($data, $expense->building_id) + $data;
        $expense->payments()->create($data + ['recorded_by' => $request->user()->id]);
        $expense->recalculate();

        return $expense->fresh(['payments.bankAccount:id,name', 'payments.partner:id,name']);
    }

    public function destroyPayment(Request $request, ExpensePayment $payment)
    {
        $expense = $payment->expense;
        $this->ensureBuilding($request, $expense->building_id);
        $payment->delete();
        $expense->recalculate();

        return $expense->fresh(['payments.bankAccount:id,name', 'payments.partner:id,name']);
    }

    public function destroy(Request $request, Expense $expense)
    {
        $this->ensureBuilding($request, $expense->building_id);
        $expense->delete();

        return response()->noContent();
    }

    private function filtered(Request $request)
    {
        return Expense::query()
            ->whereIn('expenses.building_id', $this->buildingIds($request))
            ->when($request->building_id, fn ($q, $v) => $q->where('expenses.building_id', $v))
            ->when($request->vendor_id, fn ($q, $v) => $q->where('vendor_id', $v))
            ->when($request->payment_status, fn ($q, $v) => $q->where('payment_status', $v))
            ->when($request->from, fn ($q, $v) => $q->whereDate('expense_date', '>=', $v))
            ->when($request->to, fn ($q, $v) => $q->whereDate('expense_date', '<=', $v))
            ->when($request->partner_id, fn ($q, $v) => $q->whereHas('payments', fn ($p) => $p->where('partner_id', $v)))
            ->when($request->tag_id, fn ($q, $v) => $q->whereHas('tags', fn ($t) => $t->where('tags.id', $v)))
            ->when($request->search, fn ($q, $s) => $q->where('description', 'like', "%{$s}%"));
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'building_id' => 'required|exists:buildings,id',
            'office_id' => 'nullable|exists:offices,id',
            'vendor_id' => 'nullable|exists:contacts,id',
            'expense_date' => 'required|date',
            'description' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'gst_amount' => 'nullable|numeric|min:0',
            'payment_status' => 'required|in:paid,unpaid,partly_paid',
            'payment_mode' => 'nullable|in:cash,bank,upi,cheque',
            'tag_ids' => 'required|array|min:1',
            'tag_ids.*' => 'exists:tags,id',
        ]);
        $data['gst_amount'] = $data['gst_amount'] ?? 0;

        return $data;
    }
}
