<?php

namespace App\Http\Controllers\Api;

use App\Models\BankAccount;
use App\Models\Building;
use App\Models\Expense;
use App\Models\PartnerEntry;
use App\Models\Payment;
use App\Models\ProfitRun;
use App\Services\LedgerService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A building's partners and shares, bank accounts, ledger, partner entries and profit sharing. */
class BuildingFinanceController extends ApiController
{
    public function __construct(private LedgerService $ledger) {}

    /** Names only, for the "Received into" / "Paid from" choices. Every staff login may read this. */
    public function moneySources(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);

        return [
            'accounts' => $building->bankAccounts->map->only(['id', 'name', 'is_default'])->values(),
            'partners' => $building->partners->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values(),
        ];
    }

    public function ledger(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);
        $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date']);

        return $this->ledger->buildingLedger($building, $request->from, $request->to) + [
            'profit_runs' => ProfitRun::where('building_id', $building->id)->with('entries.partner:id,name')
                ->orderByDesc('period_to')->get(),
        ];
    }

    // ------------------------------------------------------------ partners and shares

    /** Replace the partner list of a building. Shares must add up to 100%. */
    public function saveShares(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);
        $data = $request->validate([
            'partners' => 'present|array',
            'partners.*.partner_id' => 'required|distinct|exists:partners,id',
            'partners.*.share_pct' => 'required|numeric|gt:0|max:100',
        ]);
        $total = round(collect($data['partners'])->sum('share_pct'), 3);
        abort_if(count($data['partners']) && abs($total - 100) > 0.001, 422, "Shares add up to {$total}%. They must add up to 100%.");

        $removed = $building->partners()->pluck('partners.id')->diff(collect($data['partners'])->pluck('partner_id'));
        foreach ($removed as $pid) {
            $t = $this->ledger->partnerTotals($pid, $building->id);
            abort_if(abs($t['balance']) >= 0.01, 422, 'A partner being removed still has a balance of ₹'.number_format($t['balance'], 2).' in this building. Settle it first.');
        }

        $building->partners()->sync(collect($data['partners'])->mapWithKeys(fn ($p) => [$p['partner_id'] => ['share_pct' => $p['share_pct']]])->all());

        return $building->partners()->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'share_pct' => (float) $p->pivot->share_pct]);
    }

    // ------------------------------------------------------------ bank accounts

    public function storeAccount(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);
        $data = $this->accountData($request);
        $acc = DB::transaction(function () use ($building, $data) {
            $first = ! $building->bankAccounts()->exists();
            if (! empty($data['is_default']) || $first) {
                $building->bankAccounts()->update(['is_default' => false]);
                $data['is_default'] = true;
            }

            return $building->bankAccounts()->create($data);
        });

        return response()->json($acc, 201);
    }

    public function updateAccount(Request $request, BankAccount $account)
    {
        $this->ensureBuilding($request, $account->building_id);
        $data = $this->accountData($request);
        DB::transaction(function () use ($account, $data) {
            if (! empty($data['is_default'])) {
                BankAccount::where('building_id', $account->building_id)->update(['is_default' => false]);
            }
            $account->update($data);
        });

        return $account->fresh();
    }

    public function destroyAccount(Request $request, BankAccount $account)
    {
        $this->ensureBuilding($request, $account->building_id);
        $used = Payment::where('bank_account_id', $account->id)->exists()
            || \App\Models\ExpensePayment::where('bank_account_id', $account->id)->exists() || \App\Models\ElectricityPayment::where('bank_account_id', $account->id)->exists()
            || PartnerEntry::where('bank_account_id', $account->id)->exists();
        abort_if($used, 422, 'Money is recorded against this account, so it cannot be deleted.');
        $account->delete();

        return response()->noContent();
    }

    private function accountData(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:100',
            'bank_name' => 'nullable|string|max:100',
            'account_no' => 'nullable|string|max:40',
            'ifsc' => 'nullable|string|max:20',
            'opening_balance' => 'nullable|integer|min:0',
            'opening_date' => 'nullable|date',
            'is_default' => 'boolean',
        ]) + ['opening_balance' => 0];
    }

    // ------------------------------------------------------------ partner entries

    /** Money a partner paid in, a payout to a partner, or an adjustment. */
    public function storeEntry(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);
        $data = $request->validate([
            'partner_id' => 'required|exists:partners,id',
            'type' => 'required|in:paid_in,payout,adjustment',
            'entry_date' => 'required|date',
            'amount' => 'required|integer|min:1',
            'direction' => 'required_if:type,adjustment|nullable|in:credit,debit',
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'mode' => 'nullable|in:cash,bank,upi,cheque',
            'reference' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);
        abort_unless($building->partners()->where('partners.id', $data['partner_id'])->exists(), 422, 'This person is not a partner in this building.');
        if (! empty($data['bank_account_id'])) {
            abort_unless(BankAccount::where('id', $data['bank_account_id'])->where('building_id', $building->id)->exists(), 422, 'That bank account belongs to another building.');
        }
        if ($data['type'] === 'adjustment') {
            // Amounts are always entered as positive; the direction decides the sign on the ledger.
            $data['bank_account_id'] = null;
            $data['amount'] = $data['direction'] === 'debit' ? -$data['amount'] : $data['amount'];
        }
        unset($data['direction']);

        $entry = PartnerEntry::create($data + ['building_id' => $building->id, 'created_by' => $request->user()->id]);

        return response()->json($entry, 201);
    }

    public function destroyEntry(Request $request, PartnerEntry $entry)
    {
        $this->ensureBuilding($request, $entry->building_id);
        abort_if($entry->type === 'profit_share', 422, 'Profit shares are removed by deleting the whole profit split.');
        $entry->delete();

        return response()->noContent();
    }

    // ------------------------------------------------------------ profit sharing

    public function profitPreview(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);
        $data = $request->validate(['from' => 'required|date', 'to' => 'required|date|after_or_equal:from']);

        return $this->ledger->profitPreview($building, $data['from'], $data['to']);
    }

    /** Split a period's profit (or loss) between the partners by share. */
    public function storeProfitRun(Request $request, Building $building)
    {
        $this->ensureBuilding($request, $building->id);
        $data = $request->validate([
            'period_from' => 'required|date',
            'period_to' => 'required|date|after_or_equal:period_from',
            'profit' => 'required|integer',
            'notes' => 'nullable|string|max:500',
        ]);
        $building->load('partners');
        abort_if($building->partners->isEmpty(), 422, 'Add the partners of this building first.');
        abort_if(abs($building->partners->sum('pivot.share_pct') - 100) > 0.001, 422, 'Partner shares must add up to 100%.');
        $preview = $this->ledger->profitPreview($building, $data['period_from'], $data['period_to']);
        abort_if($preview['overlap'], 422, "Profit for {$preview['overlap']['from']} to {$preview['overlap']['to']} is already split. Pick dates after that, or delete that split first.");

        $run = DB::transaction(function () use ($building, $data, $preview, $request) {
            $run = ProfitRun::create($data + [
                'building_id' => $building->id,
                'income' => $preview['income'],
                'expenses' => $preview['expenses'],
                'created_by' => $request->user()->id,
            ]);
            foreach ($this->ledger->split($building, (float) $data['profit']) as $s) {
                if (abs($s['amount']) < 0.005) {
                    continue;
                }
                $run->entries()->create([
                    'building_id' => $building->id,
                    'partner_id' => $s['partner_id'],
                    'entry_date' => $data['period_to'],
                    'type' => 'profit_share',
                    'amount' => $s['amount'],
                    'description' => rtrim(rtrim(number_format($s['share_pct'], 3, '.', ''), '0'), '.').'% of '.($data['profit'] < 0 ? 'loss' : 'profit').' '.$data['period_from'].' to '.$data['period_to'],
                    'created_by' => $request->user()->id,
                ]);
            }

            return $run;
        });

        return response()->json($run->load('entries.partner:id,name'), 201);
    }

    public function destroyProfitRun(Request $request, ProfitRun $run)
    {
        $this->ensureBuilding($request, $run->building_id);
        $run->delete(); // entries cascade

        return response()->noContent();
    }
}
