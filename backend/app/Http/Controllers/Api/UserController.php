<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin only: manage app users and which buildings managers can see. */
class UserController extends ApiController
{
    public function index()
    {
        return User::with('buildings:id,name')->orderBy('name')->get();
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $user = User::create($data);
        $user->buildings()->sync($data['building_ids'] ?? []);

        return response()->json($user->load('buildings:id,name'), 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        if (empty($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        $user->buildings()->sync($data['building_ids'] ?? []);

        return $user->load('buildings:id,name');
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'You cannot delete yourself.');
        $user->delete();

        return response()->noContent();
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'min:8'],
            'role' => 'required|in:admin,manager,accountant,viewer',
            'is_active' => 'boolean',
            'building_ids' => 'array',
            'building_ids.*' => 'exists:buildings,id',
        ]);
    }
}
