<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Tag;
use Tests\TestCase;

class ExpenseTest extends TestCase
{
    private function expenseData(): array
    {
        $tag = Tag::create(['name' => 'Test repairs', 'color' => '#345678']);

        return [
            'building_id' => $this->building->id, 'tag_ids' => [$tag->id],
            'description' => 'Lift repair', 'expense_date' => '2028-02-01',
            'amount' => 1000, 'gst_amount' => 180, 'payment_mode' => 'upi',
            'payment_status' => 'partly_paid', 'paid_now' => 400,
        ];
    }

    public function test_pending_payment_is_posted_exactly_once_and_only_on_admin_approval(): void
    {
        $manager = $this->loginAs('manager');
        $data = $this->expenseData();
        $id = $this->postJson('/api/expenses', $data)->assertCreated()
            ->assertJsonPath('approval_status', 'pending')->assertJsonCount(0, 'payments')->json('id');
        $url = "/api/expenses/$id";
        $this->getJson('/api/expenses')->assertOk()->assertJsonPath('totals.amount', 0)->assertJsonPath('totals.pending', 1);
        $this->postJson("$url/approve")->assertForbidden();
        $this->postJson("$url/payments", $this->payment(100))->assertUnprocessable();
        $admin = $this->loginAs('admin');
        $this->getJson("/api/buildings/{$this->building->id}/ledger")->assertOk()->assertJsonPath('period.expenses', 0);
        $this->postJson("$url/approve")->assertOk()->assertJsonPath('approved_by', $admin->id)
            ->assertJsonPath('payments.0.recorded_by', $manager->id)->assertJsonPath('balance', 780);
        $this->postJson("$url/approve")->assertUnprocessable();
        $this->assertDatabaseCount('expense_payments', 1);
        $this->getJson('/api/expenses')->assertOk()->assertJsonPath('totals.due', 780)->assertJsonPath('by_tag.0.n', 1);
        $this->getJson("/api/buildings/{$this->building->id}/ledger")->assertOk()
            ->assertJsonPath('period.expenses', 400)->assertJsonPath('bills_due', 780);
        $this->postJson("$url/payments", $this->payment(781))->assertUnprocessable();
        $this->postJson("$url/payments", $this->payment(780))->assertOk()->assertJsonPath('payment_status', 'paid');
        $this->loginAs('accountant');
        $this->deleteJson($url)->assertForbidden();
        $this->putJson($url, $data)->assertForbidden();
    }

    public function test_rejected_expense_requires_a_reason_and_never_posts_its_pending_payment(): void
    {
        $this->loginAs('accountant');
        $this->postJson('/api/expenses', $this->expenseData())->assertCreated();
        $expense = Expense::sole();
        $this->loginAs('admin');
        $url = "/api/expenses/$expense->id/reject";
        $this->postJson($url)->assertUnprocessable();
        $this->postJson($url, ['reason' => 'Missing receipt'])->assertOk()->assertJsonPath('approval_status', 'rejected');
        $this->postJson("/api/expenses/$expense->id/approve")->assertUnprocessable();
        $this->getJson('/api/expenses')->assertJsonCount(0, 'data')->assertJsonPath('totals.amount', 0);
        $this->assertDatabaseCount('expense_payments', 0);
    }

    public function test_edit_cannot_reduce_a_pending_bill_below_its_deferred_payment(): void
    {
        $this->loginAs('manager');
        $data = $this->expenseData();
        $this->postJson('/api/expenses', $data)->assertCreated();
        $expense = Expense::sole();
        $data['amount'] = 100;
        $this->putJson("/api/expenses/$expense->id", $data)->assertUnprocessable();
        $this->assertSame('1000.00', $expense->fresh()->amount);
    }

    public function test_admin_payment_posts_immediately_but_cannot_exceed_bill_total(): void
    {
        $this->loginAs('admin');
        $data = $this->expenseData();
        $data['paid_now'] = 1180;
        $this->postJson('/api/expenses', $data)->assertUnprocessable();
        $data['payment_status'] = 'paid';
        $this->postJson('/api/expenses', $data)->assertCreated()->assertJsonPath('approval_status', 'approved')
            ->assertJsonPath('payment_status', 'paid')->assertJsonPath('balance', 0);
        $this->assertDatabaseCount('expense_payments', 1);
    }

    public function test_bill_with_deferred_payment_cannot_be_reassigned_to_another_building(): void
    {
        $this->loginAs('accountant');
        $data = $this->expenseData();
        $this->postJson('/api/expenses', $data)->assertCreated();
        $expense = Expense::sole();
        $data['building_id'] = $this->makeBuilding('B')->id;
        $this->putJson("/api/expenses/$expense->id", $data)->assertUnprocessable();
        $this->assertSame($this->building->id, $expense->fresh()->building_id);
    }
}
