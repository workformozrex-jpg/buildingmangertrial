<?php

namespace App\Http\Controllers\Api;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Vendors (carpenter, electrician, plumber …) and employees. */
class ContactController extends ApiController
{
    private const SENSITIVE = ['salary', 'bank_details'];

    public function meta()
    {
        return ['vendor_categories' => Contact::VENDOR_CATEGORIES, 'employee_roles' => Contact::EMPLOYEE_ROLES];
    }

    public function index(Request $request)
    {
        $ids = $this->buildingIds($request);

        $contacts = Contact::with(['buildings:id,name', 'documents'])
            ->when($request->type, fn ($q, $v) => $q->where('type', $v))
            ->when($request->category, fn ($q, $v) => $q->where('category', $v))
            ->when($request->status, fn ($q, $v) => $q->where('status', $v))
            ->when($request->building_id, fn ($q, $v) => $q->where(fn ($w) => $w->whereHas('buildings', fn ($b) => $b->where('buildings.id', $v))->orWhereDoesntHave('buildings')))
            ->when($request->search, fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->orWhere('category', 'like', "%{$s}%")))
            // Managers only see contacts for their buildings (or ones serving all buildings).
            ->when($request->user()->role === 'manager', fn ($q) => $q->where(fn ($w) => $w->whereHas('buildings', fn ($b) => $b->whereIn('buildings.id', $ids))->orWhereDoesntHave('buildings')))
            ->withSum('expenses as total_billed', DB::raw('amount + gst_amount'))
            ->withSum('expenses as total_paid', 'amount_paid')
            ->orderBy('name')
            ->get();

        return $contacts->map(fn (Contact $c) => $this->present($request, $c));
    }

    /** Profile; for a vendor also every bill (work done) across the buildings this login can see. */
    public function show(Request $request, Contact $contact)
    {
        $ids = $request->user()->buildingIds();
        $contact->load(['buildings:id,name', 'documents']);
        $row = $this->present($request, $contact);
        if ($contact->type !== 'vendor') {
            return $row;
        }

        $bills = $contact->expenses()->whereIn('building_id', $ids)
            ->with(['building:id,name', 'office:id,unit_no', 'tags:id,name,color', 'documents', 'payments.bankAccount:id,name', 'payments.partner:id,name', 'payments.recorder:id,name', 'creator:id,name', 'approver:id,name'])
            ->orderByDesc('expense_date')->orderByDesc('id')->get();

        $row['bills'] = $bills;
        $bills = $bills->where('approval_status', 'approved'); // totals count approved bills only
        $row['bill_totals'] = [
            'count' => $bills->count(),
            'billed' => round($bills->sum('total'), 2),
            'paid' => round((float) $bills->sum('amount_paid'), 2),
            'due' => round($bills->sum('balance'), 2),
            'last_job' => $bills->first()?->expense_date?->format('Y-m-d'),
        ];
        $row['by_building'] = $bills->groupBy('building_id')->map(fn ($g) => [
            'building' => $g->first()->building?->name,
            'building_id' => $g->first()->building_id,
            'count' => $g->count(),
            'billed' => round($g->sum('total'), 2),
            'paid' => round((float) $g->sum('amount_paid'), 2),
            'due' => round($g->sum('balance'), 2),
        ])->values();

        return $row;
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $contact = Contact::create($data);
        $contact->buildings()->sync($data['building_ids'] ?? []);
        if ($contact->type === 'employee' && ! $contact->employee_code) {
            $contact->update(['employee_code' => 'EMP' . str_pad((string) $contact->id, 4, '0', STR_PAD_LEFT)]);
        }

        return response()->json($this->present($request, $contact->load('buildings:id,name', 'documents')), 201);
    }

    public function update(Request $request, Contact $contact)
    {
        $data = $this->validated($request);
        if (! $request->user()->canSeeSensitive()) {
            foreach (self::SENSITIVE as $f) {
                unset($data[$f]); // managers cannot overwrite salary / bank details they cannot see
            }
        }
        $contact->update($data);
        $contact->buildings()->sync($data['building_ids'] ?? []);

        return $this->present($request, $contact->load('buildings:id,name', 'documents'));
    }

    public function destroy(Contact $contact)
    {
        $contact->delete();

        return response()->noContent();
    }

    private function present(Request $request, Contact $contact): array
    {
        $row = $contact->toArray();
        if (! $request->user()->canSeeSensitive()) {
            foreach (self::SENSITIVE as $f) {
                $row[$f] = null;
            }
        }

        return $row;
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'type' => 'required|in:vendor,employee',
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'required|string|max:20',
            'alt_phone' => 'nullable|string|max:20',
            'email' => 'nullable|email',
            'address' => 'nullable|string|max:500',
            'gstin' => 'nullable|string|max:20',
            'pan' => 'nullable|string|max:10',
            'bank_details' => 'nullable|string|max:1000',
            'rate_info' => 'nullable|string|max:255',
            'amc_start' => 'nullable|date',
            'amc_end' => 'nullable|date',
            'amc_amount' => 'nullable|integer|min:0',
            'employee_code' => 'nullable|string|max:30',
            'joining_date' => 'nullable|date',
            'leaving_date' => 'nullable|date',
            'shift' => 'nullable|string|max:50',
            'salary' => 'nullable|integer|min:0',
            'emergency_contact' => 'nullable|string|max:100',
            'rating' => 'nullable|integer|min:1|max:5',
            'notes' => 'nullable|string|max:2000',
            'status' => 'required|in:active,inactive',
            'building_ids' => 'array',
            'building_ids.*' => 'exists:buildings,id',
        ]);
    }
}
