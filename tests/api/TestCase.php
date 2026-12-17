<?php

namespace Tests;

use App\Models\Building;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Lessor;
use App\Models\Office;
use App\Models\Tenant;
use App\Models\User;
use App\Services\InvoiceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

abstract class TestCase extends LaravelTestCase
{
    use DatabaseTransactions;

    protected Building $building;
    protected Tenant $tenant;
    protected Lease $lease;
    protected InvoiceService $billing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('building_manager_test', app('db')->connection()->getDatabaseName());
        $this->travelTo(Carbon::parse('2028-02-01 10:00:00'));
        Mail::fake();
        $this->billing = app(InvoiceService::class);
        $this->building = $this->makeBuilding('A');
        $this->tenant = $this->building->tenants()->create([
            'name' => 'Test Tenant', 'contact_person' => 'Sample Contact', 'phone' => '0000000000',
            'email' => 'tenant@example.test', 'billing_address' => 'Office A1',
        ])->refresh();
        $this->lease = $this->tenant->leases()->create([
            'start_date' => '2027-11-01', 'end_date' => '2029-10-31',
            'monthly_rent' => 29000, 'cam_charge' => 2900, 'gst_rate' => 18, 'grace_days' => 3,
        ])->refresh();
        $this->lease->offices()->attach($this->office('A1', ['status' => 'occupied']));
    }

    protected function makeBuilding(string $code): Building
    {
        return Building::create([
            'name' => "Tower $code", 'code' => $code, 'address' => '1 Sample Road',
            'city' => 'Noida', 'state' => 'UP', 'owner_name' => 'Test owner',
            'lessor_id' => Lessor::default()->id, 'auto_send_invoices' => false,
        ])->refresh();
    }

    protected function office(string $unit, array $fields = []): Office
    {
        return $this->building->offices()->create($fields + [
            'unit_no' => $unit, 'floor' => '1', 'carpet_area' => 600,
            'asking_rent' => 29000, 'show_on_website' => true,
        ])->refresh();
    }

    protected function user(string $role, array $fields = []): User
    {
        return User::create($fields + [
            'name' => "Test $role", 'email' => "$role@example.test", 'role' => $role,
            'password' => 'sample-pass', 'is_active' => true, 'must_change_password' => false,
            'tenant_id' => $role === 'tenant' ? $this->tenant->id : null,
        ])->refresh();
    }

    protected function loginAs(string $role): User
    {
        $user = $this->user($role);
        if ($role === 'manager') {
            $user->buildings()->attach($this->building);
        }
        Sanctum::actingAs($user);

        return $user;
    }

    protected function invoice(int $amount = 1000): Invoice
    {
        return $this->billing->createManual([
            'tenant_id' => $this->tenant->id, 'due_date' => '2028-02-05',
            'lines' => [['description' => 'Service', 'amount' => $amount]],
        ])->refresh();
    }

    protected function payment(int $amount, int $tds = 0): array
    {
        return ['amount' => $amount, 'tds_amount' => $tds, 'mode' => 'bank', 'paid_on' => '2028-02-01'];
    }
}
