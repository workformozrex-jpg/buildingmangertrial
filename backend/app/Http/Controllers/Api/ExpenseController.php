<?php

namespace App\Http\Controllers\Api;

use App\Models\Expense;
use App\Models\Tag;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExpenseController extends ApiController
{
    public function index(Request $request)
    {
        $q = $this->filtered($request);

        $totals = (clone $q)->selectRaw('COALESCE(SUM(amount),0) amount, COALESCE(SUM(gst_amount),0) gst, COUNT(*) n')->first();

        $byTag = Tag::query()
            ->select('tags.id', 'tags.name', 'tags.color', DB::raw('SUM(expenses.amount) total'), DB::raw('COUNT(*) n'))
            ->join('expense_tag', 'expense_tag.tag_id', '=', 'tags.id')
            ->joinSub((clone $q)->select('expenses.id', 'expenses.amount'), 'expenses', 'expenses.id', '=', 'expense_tag.expense_id')
            ->groupBy('tags.id', 'tags.name', 'tags.color')
            ->orderByDesc('total')
            ->get();

        return [
            'data' => $q->with(['tags:id,name,color', 'vendor:id,name,category', 'office:id,unit_no', 'building:id,name', 'documents', 'bankAccount:id,name', 'partner:id,name'])
                ->orderByDesc('expense_date')->orderByDesc('id')->limit(500)->get(),
            'totals' => ['amount' => (float) $totals->amount, 'gst' => (float) $totals->gst, 'count' => (int) $totals->n],
            'by_tag' => $byTag,
        ];
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $this->ensureBuilding($request, $data['building_id']);
        $expense = Expense::create($data + ['created_by' => $request->user()->id]);
        $expense->tags()->sync($data['tag_ids']);

        return response()->json($expense->load('tags', 'vendor:id,name'), 201);
    }

    public function update(Request $request, Expense $expense)
    {
        $this->ensureBuilding($request, $expense->building_id);
        $data = $this->validated($request);
        $this->ensureBuilding($request, $data['building_id']);
        $expense->update($data);
        $expense->tags()->sync($data['tag_ids']);

        return $expense->load('tags', 'vendor:id,name');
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
            ->when($request->partner_id, fn ($q, $v) => $q->where('partner_id', $v))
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
            'payment_status' => 'required|in:paid,unpaid',
            'payment_mode' => 'nullable|in:cash,bank,upi,cheque',
            'bank_account_id' => 'nullable|integer',
            'partner_id' => 'nullable|integer',
            'tag_ids' => 'required|array|min:1',
            'tag_ids.*' => 'exists:tags,id',
        ]);
        $data['gst_amount'] = $data['gst_amount'] ?? 0;
        // Who paid: a company bank account or a partner from their own pocket. Unpaid bills have neither yet.
        $data = ($data['payment_status'] === 'paid'
            ? $this->moneySource($data, (int) $data['building_id'])
            : ['bank_account_id' => null, 'partner_id' => null]) + $data;

        return $data;
    }
}
