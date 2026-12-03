<?php

namespace App\Http\Controllers\Api;

use App\Models\ElectricityBill;
use App\Models\Tenant;
use Illuminate\Http\Request;

/** Electricity bills and the security deposit on a tenant. */
class TenantRecordsController extends ApiController
{
    public function storeElectricity(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);

        return response()->json($tenant->electricityBills()->create($this->electricityData($request, $tenant)), 201);
    }

    public function updateElectricity(Request $request, ElectricityBill $bill)
    {
        $this->ensureBuilding($request, $bill->tenant->building_id);
        abort_if($bill->status === 'invoiced', 422, 'This bill is already on an invoice. Cancel the invoice to edit it.');
        $data = $this->electricityData($request, $bill->tenant);
        if ($request->boolean('mark_paid')) {
            $data['status'] = 'paid';
            $data['paid_on'] = $request->input('paid_on', now()->toDateString());
        }
        $bill->update($data);

        return $bill;
    }

    public function destroyElectricity(Request $request, ElectricityBill $bill)
    {
        $this->ensureBuilding($request, $bill->tenant->building_id);
        abort_if($bill->status === 'invoiced', 422, 'This bill is already on an invoice.');
        $bill->delete();

        return response()->noContent();
    }

    public function saveDeposit(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        $data = $request->validate([
            'amount' => 'required|numeric|min:0',
            'received_on' => 'nullable|date',
            'mode' => 'nullable|in:cash,bank,upi,cheque',
            'reference' => 'nullable|string|max:100',
            'deductions' => 'nullable|array',
            'deductions.*.reason' => 'required|string|max:255',
            'deductions.*.amount' => 'required|numeric|min:0',
            'refund_amount' => 'nullable|numeric|min:0',
            'refunded_on' => 'nullable|date',
            'status' => 'required|in:held,partly_refunded,refunded,adjusted',
        ]);
        $data['refund_amount'] = $data['refund_amount'] ?? 0;

        return $tenant->deposit()->updateOrCreate(['tenant_id' => $tenant->id], $data);
    }

    private function electricityData(Request $request, Tenant $tenant): array
    {
        $data = $request->validate([
            'office_id' => 'nullable|exists:offices,id',
            'billing_month' => 'required|date',
            'prev_reading' => 'nullable|numeric|min:0',
            'curr_reading' => 'nullable|numeric|min:0',
            'rate' => 'nullable|numeric|min:0',
            'fixed_charges' => 'nullable|numeric|min:0',
            'amount' => 'nullable|numeric|min:0', // enter directly instead of readings
        ]);

        $data['billing_month'] = \Carbon\Carbon::parse($data['billing_month'])->startOfMonth()->toDateString();
        $data['prev_reading'] = $data['prev_reading'] ?? 0;
        $data['curr_reading'] = $data['curr_reading'] ?? 0;
        $data['rate'] = $data['rate'] ?? (float) $tenant->building->electricity_rate;
        $data['fixed_charges'] = $data['fixed_charges'] ?? 0;
        $data['units'] = max($data['curr_reading'] - $data['prev_reading'], 0);
        if (! isset($data['amount']) || $data['amount'] === null || $data['amount'] == 0) {
            $data['amount'] = round($data['units'] * $data['rate'] + $data['fixed_charges'], 2);
        }

        return $data;
    }
}
