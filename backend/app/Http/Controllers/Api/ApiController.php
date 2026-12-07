<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    /** Building ids the signed-in user may see. */
    protected function buildingIds(Request $request): array
    {
        return $request->user()->buildingIds();
    }

    /**
     * Where money went or came from: a company bank account of the building, or a partner's own pocket.
     * Blank means the building's default bank account (if it has one).
     */
    protected function moneySource(array $data, int $buildingId): array
    {
        $bank = $data['bank_account_id'] ?? null;
        $partner = $data['partner_id'] ?? null;
        abort_if($bank && $partner, 422, 'Choose either a bank account or a partner, not both.');
        if ($bank) {
            abort_unless(\App\Models\BankAccount::where('id', $bank)->where('building_id', $buildingId)->exists(), 422, 'That bank account belongs to another building.');
        } elseif ($partner) {
            abort_unless(\Illuminate\Support\Facades\DB::table('building_partner')->where('building_id', $buildingId)->where('partner_id', $partner)->exists(), 422, 'That person is not a partner in this building.');
        } else {
            $bank = \App\Models\BankAccount::where('building_id', $buildingId)->where('is_default', true)->value('id');
        }

        return ['bank_account_id' => $bank, 'partner_id' => $bank ? null : $partner];
    }

    protected function ensureBuilding(Request $request, int|string|null $buildingId): void
    {
        abort_unless($buildingId && $request->user()->canAccessBuilding((int) $buildingId), 403, 'You do not have access to this building.');
    }
}
