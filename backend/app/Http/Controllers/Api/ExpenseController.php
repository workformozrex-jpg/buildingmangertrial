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
        $pendingCount = (clone $q)->where('expenses.approval_status', 'pending')->count();
        if (! $request->filled('approval_status')) {
            $q->where('expenses.approval_status', '!=', 'rejected'); // rejected ones only when asked for
        }
        $countable = (clone $q)->where('expenses.approval_status', 'approved');

        $totals = (clone $countable)->selectRaw('COALESCE(SUM(amount),0) amount, COALESCE(SUM(gst_amount),0) gst, COALESCE(SUM(amount + gst_amount - amount_paid),0) due, COUNT(*) n')->first();

        $byTag = Tag::query()
            ->select('tags.id', 'tags.name', 'tags.color', DB::raw('SUM(expenses.amount) total'), DB::raw('COUNT(*) n'))
            ->join('expense_tag', 'expense_tag.tag_id', '=', 'tags.id')
            ->joinSub((clone $countable)->select('expenses.id', 'expenses.amount'), 'expenses', 'expenses.id', '=', 'expense_tag.expense_id')
            ->groupBy('tags.id', 'tags.name', 'tags.color')
            ->orderByDesc('total')
            ->get();

        return [
            'data' => $q->with(['tags:id,name,color', 'vendor:id,name,category', 'office:id,unit_no', 'building:id,name', 'documents', 'payments.bankAccount:id,name', 'payments.partner:id,name', 'payments.recorder:id,name', 'creator:id,name', 'approver:id,name'])
                ->orderByRaw("CASE WHEN expenses.approval_status = 'pending' THEN 0 ELSE 1 END")->orderByDesc('expense_date')->orderByDesc('id')->limit(500)->get(),
            'totals' => ['amount' => (float) $totals->amount, 'gst' => (float) $totals->gst, 'due' => round(max((float) $totals->due, 0), 2), 'count' => (int) $totals->n, 'pending' => $pendingCount],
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
            'paid_now' => 'nullable|integer|min:0',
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
        $isAdmin = $request->user()->isAdmin();
        $payment = $now > 0 ? $source + [
            'paid_on' => $pay['paid_on'] ?? $data['expense_date']->toDateString(), 'amount' => $now, 'mode' => $data['payment_mode'] ?? null,
            'reference' => $pay['reference'] ?? null, 'recorded_by' => $request->user()->id,
        ] : null;

        $expense = DB::transaction(function () use ($data, $request, $isAdmin, $payment) {
            // An admin's own entry is approved by them at once; anyone else's waits for an admin.
            $expense = Expense::create(['payment_status' => 'unpaid', 'amount_paid' => 0] + $data + [
                'created_by' => $request->user()->id,
                'approval_status' => $isAdmin ? 'approved' : 'pending',
                'approved_by' => $isAdmin ? $request->user()->id : null,
                'approved_at' => $isAdmin ? now() : null,
                'pending_payment' => $isAdmin ? null : $payment,
            ]);
            $expense->tags()->sync($data['tag_ids']);
            if ($isAdmin && $payment) {
                $expense->payments()->create($payment);
            }
            $expense->recalculate();

            return $expense;
        });

        return response()->json($expense->load('tags', 'vendor:id,name', 'payments', 'creator:id,name', 'approver:id,name'), 201);
    }

    /** Edit the bill itself. Payments are added and removed separately. */
    public function update(Request $request, Expense $expense)
    {
        $this->ensureBuilding($request, $expense->building_id);
        $isAdmin = $request->user()->isAdmin();
        abort_if(! $isAdmin && $expense->approval_status === 'approved', 403, 'This expense is approved. Only an admin can change it now.');
        $data = $this->validated($request);
        $this->ensureBuilding($request, $data['building_id']);
        unset($data['payment_status']);
        if (! $isAdmin) {
            // A changed (or corrected after rejection) expense goes back to the admin.
            $data += ['approval_status' => 'pending', 'approved_by' => null, 'approved_at' => null, 'rejection_reason' => null];
        }
        if ($expense->pending_payment) {
            abort_if($data['building_id'] != $expense->building_id, 422, 'A payment is awaiting approval for this building.');
            abort_if($data['amount'] + $data['gst_amount'] < $expense->pending_payment['amount'], 422,
                'The total cannot be less than the payment awaiting approval.');
        }
        abort_if((float) $data['amount'] + (float) $data['gst_amount'] < (float) $expense->amount_paid - 0.5, 422, 'The bill total cannot be less than the ₹'.number_format((float) $expense->amount_paid, 2).' already paid. Delete a payment first.');
        abort_if($data['building_id'] != $expense->building_id && $expense->payments()->exists(), 422, 'This bill has payments recorded, so it cannot move to another building.');
        $expense->update($data);
        $expense->tags()->sync($data['tag_ids']);
        $expense->recalculate();

        return $expense->load('tags', 'vendor:id,name', 'payments', 'creator:id,name', 'approver:id,name');
    }

    /** Admin: approve. Any payment entered when it was lodged is recorded now. */
    public function approve(Request $request, Expense $expense)
    {
        $this->ensureBuilding($request, $expense->building_id);
        DB::transaction(function () use ($expense, $request) {
            $expense = Expense::lockForUpdate()->findOrFail($expense->id);
            abort_unless($expense->approval_status === 'pending', 422, 'Only pending expenses can be approved.');
            $p = $expense->pending_payment;
            if ($p) {
                abort_if($p['amount'] > $expense->balance, 422, 'The pending payment exceeds the bill balance.');
                $this->moneySource($p, $expense->building_id);
            }
            $expense->update(['approval_status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'rejection_reason' => null]);
            if ($p) {
                $expense->payments()->create($p);
                $expense->update(['pending_payment' => null]);
            }
            $expense->recalculate();
        });

        return $expense->fresh(['tags', 'vendor:id,name', 'payments', 'creator:id,name', 'approver:id,name']);
    }

    /** Admin: reject with a reason. The person who lodged it can correct it, which sends it back for approval. */
    public function reject(Request $request, Expense $expense)
    {
        $this->ensureBuilding($request, $expense->building_id);
        $data = $request->validate(['reason' => 'required|string|max:500']);
        abort_if($expense->payments()->exists(), 422, 'This expense already has payments. Delete them first, then reject it.');
        $expense->update(['approval_status' => 'rejected', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'rejection_reason' => $data['reason']]);

        return $expense->fresh(['tags', 'vendor:id,name', 'payments', 'creator:id,name', 'approver:id,name']);
    }

    /** Pay a bill in full or in part. */
    public function storePayment(Request $request, Expense $expense)
    {
        $this->ensureBuilding($request, $expense->building_id);
        $data = $request->validate([
            'amount' => 'required|integer|gt:0',
            'paid_on' => 'required|date',
            'mode' => 'nullable|in:cash,bank,upi,cheque',
            'bank_account_id' => 'nullable|integer',
            'partner_id' => 'nullable|integer',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);
        abort_unless($expense->approval_status === 'approved', 422, 'This expense is waiting for an admin to approve it. It can be paid after approval.');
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
        abort_if(! $request->user()->isAdmin() && $expense->approval_status === 'approved', 403, 'This expense is approved. Only an admin can delete it.');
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
            ->when($request->approval_status, fn ($q, $v) => $q->where('expenses.approval_status', $v))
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
            'amount' => 'required|integer|min:0',
            'gst_amount' => 'nullable|integer|min:0',
            'payment_status' => 'required|in:paid,unpaid,partly_paid',
            'payment_mode' => 'nullable|in:cash,bank,upi,cheque',
            'tag_ids' => 'required|array|min:1',
            'tag_ids.*' => 'exists:tags,id',
        ]);
        $data['gst_amount'] = $data['gst_amount'] ?? 0;
        $data['expense_date'] = \Carbon\Carbon::parse($data['expense_date']);

        return $data;
    }
}
