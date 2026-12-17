<?php

namespace App\Http\Controllers\Api;

use App\Models\DepositReceipt;
use App\Models\ElectricityBill;
use App\Models\ElectricityPayment;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Electricity bills (paid in full or in parts) and the security deposit (received in full or in parts). */
class TenantRecordsController extends ApiController
{
    public function storeElectricity(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        $bill = $tenant->electricityBills()->create($this->electricityData($request, $tenant) + ['status' => 'unpaid', 'amount_paid' => 0]);

        return response()->json($bill, 201);
    }

    public function updateElectricity(Request $request, ElectricityBill $bill)
    {
        $this->ensureBuilding($request, $bill->tenant->building_id);
        abort_if($bill->invoice_id, 422, 'This bill is already on an invoice. Cancel the invoice to edit it.');
        $data = $this->electricityData($request, $bill->tenant);
        abort_if($data['amount'] < (float) $bill->amount_paid - 0.5, 422, 'The bill amount cannot be less than the ₹'.number_format((float) $bill->amount_paid).' already paid.');
        DB::transaction(function () use ($bill, $data, $request) {
            $bill->update($data);
            if ($request->boolean('mark_paid') && $bill->balance > 0) { // older screens: pay what is left in one go
                $bill->payments()->create(['paid_on' => $request->input('paid_on', now()->toDateString()), 'amount' => $bill->balance, 'recorded_by' => $request->user()->id]
                    + $this->moneySource([], $bill->tenant->building_id));
            }
            $bill->recalculate();
        });

        return $bill->fresh(['payments.recorder:id,name', 'payments.bankAccount:id,name', 'payments.partner:id,name']);
    }

    public function destroyElectricity(Request $request, ElectricityBill $bill)
    {
        $this->ensureBuilding($request, $bill->tenant->building_id);
        abort_if($bill->invoice_id, 422, 'This bill is already on an invoice.');
        abort_if($bill->payments()->exists(), 422, 'Payments are recorded on this bill. Delete them first.');
        $bill->delete();

        return response()->noContent();
    }

    /** Pay an electricity bill in full or in part (two, three or more times). */
    public function storeElectricityPayment(Request $request, ElectricityBill $bill)
    {
        $buildingId = $bill->tenant->building_id;
        $this->ensureBuilding($request, $buildingId);
        abort_if($bill->invoice_id, 422, 'This bill is on a rent invoice. Record the payment on the invoice.');
        $data = $request->validate([
            'amount' => 'required|integer|min:1',
            'paid_on' => 'required|date',
            'mode' => 'nullable|in:cash,bank,upi,cheque',
            'bank_account_id' => 'nullable|integer',
            'partner_id' => 'nullable|integer',
            'reference' => 'nullable|string|max:100',
        ]);
        abort_if($data['amount'] > $bill->balance + 0.5, 422, 'That is more than the ₹'.number_format($bill->balance).' still due on this bill.');
        $bill->payments()->create($this->moneySource($data, $buildingId) + $data + ['recorded_by' => $request->user()->id]);
        $bill->recalculate();

        return $bill->fresh(['payments.recorder:id,name', 'payments.bankAccount:id,name', 'payments.partner:id,name']);
    }

    public function destroyElectricityPayment(Request $request, ElectricityPayment $payment)
    {
        $bill = $payment->bill;
        $this->ensureBuilding($request, $bill->tenant->building_id);
        abort_if($bill->invoice_id, 422, 'This bill is on a rent invoice now. Cancel the invoice first.');
        $payment->delete();
        $bill->recalculate();

        return $bill->fresh(['payments.recorder:id,name', 'payments.bankAccount:id,name', 'payments.partner:id,name']);
    }

    /** The agreed deposit, deductions and refund. Money received is added with storeDepositReceipt. */
    public function saveDeposit(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        $data = $request->validate([
            'amount' => 'required|integer|min:0',
            'received_now' => 'nullable|integer|min:0',   // only when creating the deposit record
            'received_on' => 'nullable|date',
            'mode' => 'nullable|in:cash,bank,upi,cheque',
            'reference' => 'nullable|string|max:100',
            'deductions' => 'nullable|array',
            'deductions.*.reason' => 'required|string|max:255',
            'deductions.*.amount' => 'required|integer|min:0',
            'refund_amount' => 'nullable|integer|min:0',
            'refunded_on' => 'nullable|date',
            'status' => 'required|in:held,partly_refunded,refunded,adjusted',
        ]);
        $deposit = DB::transaction(function () use ($tenant, $data, $request) {
            $existing = $tenant->deposit()->lockForUpdate()->first();
            $data['refund_amount'] ??= $existing?->refund_amount ?? 0;
            $first = $data['received_now'] ?? (! empty($data['received_on']) ? $data['amount'] : 0);
            unset($data['received_now']);
            $received = $existing ? (float) $existing->amount_received : $first;
            abort_if($received > $data['amount'], 422, 'The deposit cannot be less than the amount received.');
            abort_if($data['refund_amount'] + collect($data['deductions'] ?? $existing?->deductions ?? [])->sum('amount') > $received,
                422, 'Deductions and refunds cannot exceed the amount received.');
            if ($existing) {
                unset($data['received_on']);
                $existing->update($data);

                return $existing;
            }
            $deposit = $tenant->deposit()->create(['amount_received' => 0] + $data);
            if ($first > 0) {
                $deposit->receipts()->create(['received_on' => $data['received_on'] ?? now()->toDateString(), 'amount' => $first,
                    'mode' => $data['mode'] ?? null, 'reference' => $data['reference'] ?? null, 'recorded_by' => $request->user()->id]);
            }
            $deposit->recalculate();

            return $deposit;
        });

        return $deposit->fresh('receipts.recorder:id,name');
    }

    /** Deposit received in instalments. */
    public function storeDepositReceipt(Request $request, Tenant $tenant)
    {
        $this->ensureBuilding($request, $tenant->building_id);
        $data = $request->validate([
            'amount' => 'required|integer|min:1',
            'received_on' => 'required|date',
            'mode' => 'nullable|in:cash,bank,upi,cheque',
            'reference' => 'nullable|string|max:100',
        ]);
        return DB::transaction(function () use ($tenant, $data, $request) {
            $deposit = $tenant->deposit()->lockForUpdate()->first();
            abort_unless($deposit, 422, 'Set the security deposit amount first.');
            abort_if($data['amount'] > $deposit->balance_due, 422, 'That exceeds the amount still to receive.');
            $deposit->receipts()->create($data + ['recorded_by' => $request->user()->id]);
            $deposit->recalculate();

            return $deposit->fresh('receipts.recorder:id,name');
        });
    }

    public function destroyDepositReceipt(Request $request, DepositReceipt $receipt)
    {
        $deposit = $receipt->deposit;
        $this->ensureBuilding($request, $deposit->tenant->building_id);

        return DB::transaction(function () use ($receipt) {
            $deposit = $receipt->deposit()->lockForUpdate()->firstOrFail();
            abort_if($deposit->status === 'adjusted' ||
                $deposit->amount_received - $receipt->amount < $deposit->refund_amount + $deposit->total_deductions,
                422, 'This receipt covers a transfer, deduction or refund.');
            $receipt->delete();
            $deposit->recalculate();

            return $deposit->fresh('receipts.recorder:id,name');
        });
    }

    private function electricityData(Request $request, Tenant $tenant): array
    {
        $data = $request->validate([
            'office_id' => 'nullable|exists:offices,id',
            'billing_month' => 'required|date',
            'prev_reading' => 'nullable|numeric|min:0',
            'curr_reading' => 'nullable|numeric|min:0',
            'rate' => 'nullable|numeric|min:0',
            'fixed_charges' => 'nullable|integer|min:0',
            'amount' => 'nullable|integer|min:0', // enter directly instead of readings
        ]);

        $data['billing_month'] = \Carbon\Carbon::parse($data['billing_month'])->startOfMonth()->toDateString();
        $data['prev_reading'] = $data['prev_reading'] ?? 0;
        $data['curr_reading'] = $data['curr_reading'] ?? 0;
        abort_if($data['curr_reading'] < $data['prev_reading'], 422, 'The current reading cannot be less than the previous reading.');
        $data['rate'] = $data['rate'] ?? (float) $tenant->building->electricity_rate;
        $data['fixed_charges'] = $data['fixed_charges'] ?? 0;
        $data['units'] = max($data['curr_reading'] - $data['prev_reading'], 0);
        if (empty($data['amount'])) {
            // Bills are in whole rupees, and never below the lease's minimum monthly electricity charge.
            $data['amount'] = (int) max(round($data['units'] * $data['rate'] + $data['fixed_charges']), (float) ($tenant->lease->min_electricity_charge ?? 0));
        }

        abort_if($data['amount'] < ($tenant->lease->min_electricity_charge ?? 0), 422,
            'The amount is below the minimum electricity charge in the lease.');

        return $data;
    }
}
