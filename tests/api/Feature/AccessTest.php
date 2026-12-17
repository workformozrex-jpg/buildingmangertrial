<?php

namespace Tests\Feature;

use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccessTest extends TestCase
{
    public function test_login_issues_a_revocable_token_without_password_fields(): void
    {
        $user = $this->user('admin');
        $this->getJson('/api/me')->assertUnauthorized();
        $login = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'sample-pass'])
            ->assertOk()->assertJsonPath('user.role', 'admin')->assertJsonMissingPath('user.password');
        $this->withToken($login->json('token'))->getJson('/api/me')->assertOk()->assertJsonPath('id', $user->id);
        $this->postJson('/api/logout')->assertNoContent();
        app('auth')->forgetGuards();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_disabled_and_unlinked_logins_do_not_create_tokens(): void
    {
        $disabled = $this->user('manager', ['is_active' => false]);
        $unlinked = $this->user('tenant', ['tenant_id' => null]);
        foreach ([$disabled, $unlinked] as $user) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'sample-pass'])
                ->assertUnprocessable()->assertJsonValidationErrors('email');
        }
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_temporary_password_allows_change_but_blocks_business_routes_until_changed(): void
    {
        $user = $this->user('admin', ['must_change_password' => true]);
        Sanctum::actingAs($user);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('must_change_password', true);
        $this->getJson('/api/buildings')->assertForbidden();
        $this->postJson('/api/me/password', [
            'current_password' => 'sample-pass', 'password' => 'new-test-pass',
            'password_confirmation' => 'new-test-pass',
        ])->assertOk()->assertJsonPath('user.must_change_password', false);
        $this->getJson('/api/buildings')->assertOk();
    }

    public function test_manager_is_limited_to_assigned_buildings(): void
    {
        $this->loginAs('manager');
        $other = $this->makeBuilding('B');
        $this->getJson('/api/buildings')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $this->building->id);
        $this->getJson("/api/buildings/$other->id")->assertForbidden();
        $this->getJson("/api/dashboard?building_id=$other->id")->assertForbidden();
        $this->postJson('/api/invoices/generate')->assertForbidden();
    }

    public static function inventoryRoles(): array
    {
        return [['ca', 403], ['accountant', 403], ['tenant', 403], ['manager', 200], ['admin', 200]];
    }

    #[DataProvider('inventoryRoles')]
    public function test_handover_edits_match_property_permissions(string $role, int $status): void
    {
        $this->loginAs($role);
        $this->putJson("/api/tenants/{$this->tenant->id}/handover", [
            'items' => [['item' => 'Keys', 'qty' => 2]],
        ])->assertStatus($status);
        $this->assertSame($status === 200 ? 2 : null, $this->tenant->fresh()->handover_items[0]['qty'] ?? null);
    }

    public function test_drafts_are_absent_from_the_portal_including_next_due(): void
    {
        $draft = $this->invoice(123);
        $issued = $this->invoice(500);
        $issued->update(['status' => 'sent', 'due_date' => '2028-02-10']);
        $this->loginAs('tenant');
        $this->getJson("/api/portal/invoices/$draft->id/pdf")->assertNotFound();
        $this->getJson('/api/portal')->assertOk()->assertJsonCount(1, 'tenants.0.invoices')
            ->assertJsonPath('outstanding', 500)
            ->assertJsonPath('tenants.0.next_due.invoice_id', $issued->id)
            ->assertJsonPath('tenants.0.next_due.amount', 500);
    }

    public function test_tenant_cannot_read_another_tenants_issued_pdf_or_staff_pages(): void
    {
        $invoice = $this->invoice();
        $invoice->update(['status' => 'sent']);
        $other = $this->tenant->replicate();
        $other->name = 'Unrelated company';
        $other->save();
        Sanctum::actingAs($this->user('tenant', ['tenant_id' => $other->id]));
        $this->getJson('/api/portal')->assertOk()->assertJsonCount(1, 'tenants')
            ->assertJsonPath('tenants.0.id', $other->id)->assertJsonCount(0, 'tenants.0.invoices');
        $this->getJson("/api/portal/invoices/$invoice->id/pdf")->assertNotFound();
        $this->getJson('/api/dashboard')->assertForbidden();
    }

    public function test_public_listing_and_detail_apply_the_same_visibility_and_price_rules(): void
    {
        $free = $this->office('A2', ['meter_no' => 'private-meter', 'seats' => 11]);
        $hidden = $this->office('A3', ['show_on_website' => false]);
        $busy = $this->lease->offices()->firstOrFail();
        $this->getJson('/api/public/offices?min_seats=11')->assertOk()->assertJsonCount(1, 'offices')
            ->assertJsonPath('offices.0.id', $free->id)->assertJsonPath('offices.0.rent', null)
            ->assertJsonMissingPath('offices.0.meter_no')->assertJsonMissingPath('offices.0.asking_rent');
        foreach ([$hidden, $busy] as $office) {
            $this->getJson("/api/public/offices/$office->id")->assertNotFound();
        }
        config(['website.show_rent' => true]);
        $this->getJson("/api/public/offices/$free->id")->assertOk()->assertJsonPath('rent', 29000);
        $this->building->update(['status' => 'inactive']);
        $this->getJson('/api/public/offices')->assertOk()->assertJsonCount(0, 'offices');
        $this->getJson("/api/public/offices/$free->id")->assertNotFound();
    }
}
