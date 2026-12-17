<?php

namespace Tests\Feature;

use App\Models\Tenant;
use Tests\TestCase;

class TenancyTest extends TestCase
{
    private function deposit(): string
    {
        $path = "/api/tenants/{$this->tenant->id}/deposit";
        $this->putJson($path, ['amount' => 10000, 'received_now' => 3000, 'status' => 'held'])
            ->assertOk()->assertJsonPath('balance_due', 7000);

        return $path;
    }

    private function move(string $action): array
    {
        return [
            'building_id' => $this->building->id, 'office_ids' => [$this->office('A2')->id],
            'move_date' => '2028-02-01', 'end_date' => '2029-01-31', 'monthly_rent' => 20000,
            'deposit_action' => $action, 'deposit_amount' => 8000,
            'deductions' => [['reason' => 'Painting', 'amount' => 500]],
        ];
    }

    public function test_deposit_installments_cannot_exceed_target_and_deletion_reopens_balance(): void
    {
        $this->loginAs('accountant');
        $path = $this->deposit();
        $this->putJson($path, ['amount' => 2999, 'status' => 'held'])->assertUnprocessable();
        $this->postJson("$path/receipts", ['amount' => 7001, 'received_on' => '2028-02-01'])->assertUnprocessable();
        $receipt = $this->postJson("$path/receipts", ['amount' => 7000, 'received_on' => '2028-02-02'])
            ->assertOk()->assertJsonPath('balance_due', 0)->json('receipts.1.id');
        $this->deleteJson("/api/deposit-receipts/$receipt")->assertOk()->assertJsonPath('balance_due', 7000);
    }

    public function test_move_transfers_receipts_less_deductions_and_updates_occupancy_and_login(): void
    {
        $this->loginAs('admin');
        $this->deposit();
        $portal = $this->user('tenant');
        $data = $this->move('transfer');
        $id = $this->postJson("/api/tenants/{$this->tenant->id}/move", $data)->assertCreated()->json('tenant_id');
        $this->assertSame($id, $portal->fresh()->tenant_id);
        $this->assertSame('vacated', $this->tenant->fresh()->status);
        $this->assertSame('2028-01-31', $this->lease->fresh()->move_out_date->toDateString());
        $this->assertDatabaseHas('offices', ['unit_no' => 'A1', 'status' => 'available']);
        $this->assertDatabaseHas('offices', ['unit_no' => 'A2', 'status' => 'occupied']);
        $new = Tenant::findOrFail($id)->deposit;
        $this->assertSame('2500.00', $new->amount_received);
        $this->assertSame(5500.0, $new->balance_due);
        $this->postJson("/api/tenants/{$this->tenant->id}/move", $data)->assertUnprocessable();
    }

    public function test_refund_cannot_include_deposit_money_never_received(): void
    {
        $this->loginAs('admin');
        $this->deposit();
        $this->postJson("/api/tenants/{$this->tenant->id}/move", $this->move('refund'))->assertCreated();
        $this->assertSame('2500.00', $this->tenant->deposit->refund_amount);
    }

    public function test_move_to_a_different_buildings_office_is_rejected_without_changes(): void
    {
        $this->loginAs('admin');
        $data = $this->move('keep');
        $data['building_id'] = $this->makeBuilding('B')->id;
        $this->postJson("/api/tenants/{$this->tenant->id}/move", $data)->assertUnprocessable();
        $this->assertDatabaseCount('tenants', 1);
        $this->assertSame('active', $this->lease->fresh()->status);
        $this->assertDatabaseHas('offices', ['unit_no' => 'A1', 'status' => 'occupied']);
    }

    public function test_second_tenant_cannot_take_an_occupied_office(): void
    {
        $this->loginAs('manager');
        $this->postJson('/api/tenants', [
            'building_id' => $this->building->id, 'name' => 'Second tenant',
            'contact_person' => 'Sample', 'email' => 'other@example.test', 'phone' => '0000000000',
            'billing_address' => 'A1', 'status' => 'active', 'office_ids' => $this->lease->offices->modelKeys(),
            'lease' => [
                'start_date' => '2028-02-01', 'end_date' => '2029-01-31',
                'monthly_rent' => 10000, 'gst_rate' => 18, 'rent_due_day' => 5,
            ],
        ])->assertUnprocessable()->assertJsonPath('message', 'Office A1 is already leased to another tenant.');
        $this->assertDatabaseCount('tenants', 1);
        $this->assertDatabaseCount('leases', 1);
    }

    public function test_transfer_cannot_silently_discard_surplus_money(): void
    {
        $this->loginAs('admin');
        $this->deposit();
        $data = $this->move('transfer');
        $data['deposit_amount'] = 2000;
        $this->postJson("/api/tenants/{$this->tenant->id}/move", $data)->assertUnprocessable();
        $this->assertSame('active', $this->tenant->fresh()->status);
        $this->assertDatabaseCount('tenants', 1);
        $this->assertSame('held', $this->tenant->deposit->status);
    }

    public function test_deductions_and_refunds_cannot_exceed_the_amount_received(): void
    {
        $this->loginAs('admin');
        $path = $this->deposit();
        $this->putJson($path, [
            'amount' => 10000, 'status' => 'refunded', 'refund_amount' => 2800,
            'deductions' => [['reason' => 'Repair', 'amount' => 201]],
        ])->assertUnprocessable();
        $this->assertSame('held', $this->tenant->deposit->status);
    }

    public function test_a_receipt_already_used_for_a_refund_cannot_be_deleted(): void
    {
        $this->loginAs('admin');
        $path = $this->deposit();
        $this->putJson($path, [
            'amount' => 10000, 'status' => 'partly_refunded', 'refund_amount' => 1000,
        ])->assertOk();
        $receipt = $this->tenant->deposit->receipts()->sole();
        $this->deleteJson("/api/deposit-receipts/$receipt->id")->assertUnprocessable();
        $this->assertDatabaseHas('deposit_receipts', ['id' => $receipt->id]);
    }
}
