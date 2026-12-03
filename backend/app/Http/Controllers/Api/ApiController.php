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

    protected function ensureBuilding(Request $request, int|string|null $buildingId): void
    {
        abort_unless($buildingId && $request->user()->canAccessBuilding((int) $buildingId), 403, 'You do not have access to this building.');
    }
}
