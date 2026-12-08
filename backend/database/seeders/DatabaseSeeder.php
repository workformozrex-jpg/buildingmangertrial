<?php

namespace Database\Seeders;

use App\Models\Building;
use App\Models\Contact;
use App\Models\Expense;
use App\Models\Office;
use App\Models\Partner;
use App\Models\Tag;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * php artisan migrate --seed
 * Creates the admin login, default expense tags and ONE sample building so the screens are not empty.
 * Delete the sample building from the app when you add your own.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::updateOrCreate(['email' => 'admin@example.com'], [
            'name' => 'Admin', 'password' => 'password', 'role' => 'admin', 'is_active' => true, 'must_change_password' => true,
        ]);

        $tags = [
            'Electrical' => '#f59e0b', 'Plumbing' => '#0ea5e9', 'Carpentry' => '#a16207', 'Painting' => '#ec4899',
            'Lift' => '#6366f1', 'HVAC / AC' => '#14b8a6', 'Housekeeping' => '#22c55e', 'Security' => '#ef4444',
            'Generator / DG' => '#78716c', 'Water tank' => '#3b82f6', 'Pest control' => '#84cc16',
            'Fire safety' => '#dc2626', 'Civil' => '#64748b', 'Property tax' => '#7c3aed', 'Insurance' => '#0f766e',
            'Other' => '#94a3b8',
        ];
        foreach ($tags as $name => $color) {
            Tag::updateOrCreate(['name' => $name], ['color' => $color]);
        }

        if (Building::exists()) {
            return;
        }

        // ---- Sample data ----
        $b = Building::create([
            'name' => 'Sample Tower', 'code' => 'SMP', 'address' => '12 MG Road', 'city' => 'Bengaluru',
            'state' => 'Karnataka', 'pincode' => '560001', 'total_floors' => 4, 'owner_name' => 'Sample Estates Pvt Ltd',
            'bank_details' => "A/c 001122334455, IFSC HDFC0000123\nUPI: sampleestates@hdfc", 'invoice_day' => 1,
            'auto_send_invoices' => false, 'electricity_rate' => 9.5,
        ]);

        $offices = [];
        foreach ([['G-1', 'Ground', 800, 64000], ['1-A', '1', 1200, 90000], ['1-B', '1', 1000, 75000], ['2-A', '2', 1500, 112000], ['3-A', '3', 2000, 150000]] as [$unit, $floor, $area, $rent]) {
            $offices[$unit] = Office::create([
                'building_id' => $b->id, 'unit_no' => $unit, 'floor' => $floor, 'carpet_area' => $area,
                'asking_rent' => $rent, 'cam_charge' => $area * 8, 'furnishing' => 'furnished', 'meter_no' => "MTR-{$unit}",
                'seats' => (int) round($area / 60), 'space_type' => $area >= 1500 ? 'floor' : 'private_office',
                'amenities' => 'Air conditioning, Pantry, Washroom, Power backup, High-speed internet',
                'description' => "Fully furnished {$area} sq ft office on floor {$floor}, ready to move in.",
            ]);
        }

        $t = Tenant::create([
            'building_id' => $b->id, 'name' => 'Acme Software Pvt Ltd', 'contact_person' => 'Priya Sharma',
            'email' => 'accounts@acme.example', 'phone' => '9800000001', 'billing_address' => 'Office 1-A, Sample Tower, Bengaluru',
            'gstin' => '29ABCDE1234F1Z5', 'status' => 'active',
        ]);
        $lease = $t->leases()->create([
            'start_date' => now()->subMonths(8)->startOfMonth(), 'end_date' => now()->addMonths(28)->endOfMonth(),
            'monthly_rent' => 90000, 'cam_charge' => 9600, 'gst_rate' => 18, 'rent_due_day' => 5, 'escalation_pct' => 5,
        ]);
        $lease->offices()->sync([$offices['1-A']->id]);
        $offices['1-A']->changeStatus('occupied', $admin->id);
        // Deposit of ₹5,40,000 received in two instalments.
        $dep = $t->deposit()->create(['amount' => 540000, 'amount_received' => 0, 'mode' => 'bank', 'status' => 'held']);
        $dep->receipts()->create(['received_on' => now()->subMonths(8)->startOfMonth(), 'amount' => 300000, 'mode' => 'bank']);
        $dep->receipts()->create(['received_on' => now()->subMonths(7)->startOfMonth(), 'amount' => 240000, 'mode' => 'cheque']);
        $dep->recalculate();
        $t->update(['contacts' => [['name' => 'Rahul Mehta', 'designation' => 'Finance head', 'phone' => '9811100022', 'email' => 'finance@acme.example', 'cc_invoices' => true]]]);
        $offices['2-A']->changeStatus('in_process', $admin->id);

        // Sample logins to try each role (all must choose a new password on first sign-in).
        User::updateOrCreate(['email' => 'accountant@example.com'], ['name' => 'Sample Accountant', 'password' => 'password', 'role' => 'accountant', 'must_change_password' => true]);
        User::updateOrCreate(['email' => 'ca@example.com'], ['name' => 'Sample CA', 'password' => 'password', 'role' => 'ca', 'must_change_password' => true]);
        User::updateOrCreate(['email' => 'tenant@example.com'], ['name' => 'Priya Sharma (Acme)', 'password' => 'password', 'role' => 'tenant', 'tenant_id' => $t->id, 'must_change_password' => true]);

        $v = Contact::create(['type' => 'vendor', 'name' => 'Ravi Electricals', 'category' => 'Electrician', 'phone' => '9800000002', 'rate_info' => 'Rs. 500 per visit']);
        $v->buildings()->sync([$b->id]);
        Contact::create(['type' => 'employee', 'name' => 'Suresh Kumar', 'category' => 'Security guard', 'phone' => '9800000003', 'employee_code' => 'EMP0001', 'shift' => '08:00-20:00', 'joining_date' => now()->subYear()])
            ->buildings()->sync([$b->id]);

        // Partners of the building (shares add up to 100%) and its company bank account.
        $p1 = Partner::create(['name' => 'Rajesh Gupta', 'phone' => '9800000011', 'pan' => 'ABCPG1234K']);
        $p2 = Partner::create(['name' => 'Anita Verma', 'phone' => '9800000012', 'pan' => 'ABCPV5678L']);
        $b->partners()->sync([$p1->id => ['share_pct' => 60], $p2->id => ['share_pct' => 40]]);
        $b->bankAccounts()->create(['name' => 'Sample Tower current a/c', 'bank_name' => 'HDFC Bank', 'account_no' => '50200012345678', 'ifsc' => 'HDFC0000123', 'is_default' => true]);

        $e = Expense::create([
            'building_id' => $b->id, 'vendor_id' => $v->id, 'expense_date' => now()->subDays(3),
            'description' => 'Lobby lighting repair', 'amount' => 4500, 'payment_status' => 'unpaid', 'payment_mode' => 'upi', 'created_by' => $admin->id,
        ]);
        // Part paid: Anita paid the electrician ₹2,500 from her own pocket; ₹2,000 still due.
        $e->payments()->create(['paid_on' => now()->subDays(2), 'amount' => 2500, 'mode' => 'upi', 'partner_id' => $p2->id, 'recorded_by' => $admin->id]);
        $e->recalculate();
        $e->tags()->sync(Tag::where('name', 'Electrical')->pluck('id'));
    }
}
