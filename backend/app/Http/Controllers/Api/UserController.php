<?php

namespace App\Http\Controllers\Api;

use App\Mail\LoginDetailsMail;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Admin only: create and manage logins for admins, managers (sub-admins), accountants, CAs and tenants.
 */
class UserController extends ApiController
{
    public function index(Request $request)
    {
        return User::with(['buildings:id,name', 'tenant:id,name,building_id', 'tenant.building:id,name', 'company:id,name'])
            ->when($request->role, fn ($q, $r) => $q->where('role', $r))
            ->when($request->tenant_id, fn ($q, $t) => $q->where('tenant_id', $t))
            ->orderByRaw("FIELD(role,'admin','manager','accountant','ca','tenant')")
            ->orderBy('name')
            ->get();
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $plain = $data['password'] ?? Str::password(10, symbols: false);
        $user = User::create(array_merge($data, ['password' => $plain]));
        $user->buildings()->sync($user->role === 'manager' ? ($data['building_ids'] ?? []) : []);

        $emailed = $request->boolean('send_email') ? $this->sendDetails($user, $plain) : null;

        return response()->json([
            'user' => $user->load('buildings:id,name', 'tenant:id,name', 'company:id,name'),
            'password' => $plain,           // shown once to the admin so it can be shared
            'emailed' => $emailed,
        ], 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        abort_if($user->id === $request->user()->id && ($data['role'] !== 'admin' || ! ($data['is_active'] ?? true)), 422, 'You cannot remove your own admin access.');

        $plain = $data['password'] ?? null;
        if (! $plain) {
            unset($data['password']);
        }
        $user->update($data);
        $user->buildings()->sync($user->role === 'manager' ? ($data['building_ids'] ?? []) : []);
        if ($plain) {
            $user->tokens()->delete(); // sign out everywhere after a password reset
        }

        $emailed = $plain && $request->boolean('send_email') ? $this->sendDetails($user, $plain) : null;

        return ['user' => $user->load('buildings:id,name', 'tenant:id,name', 'company:id,name'), 'password' => $plain, 'emailed' => $emailed];
    }

    /** Reset to a new random password, shown once to the admin. */
    public function resetPassword(Request $request, User $user)
    {
        $plain = Str::password(10, symbols: false);
        $user->update(['password' => $plain, 'must_change_password' => true]);
        $user->tokens()->delete();
        $emailed = $request->boolean('send_email') ? $this->sendDetails($user, $plain) : null;

        return ['password' => $plain, 'emailed' => $emailed];
    }

    public function destroy(Request $request, User $user)
    {
        abort_if($user->id === $request->user()->id, 422, 'You cannot delete yourself.');
        $user->tokens()->delete();
        $user->delete();

        return response()->noContent();
    }

    private function sendDetails(User $user, string $plain): bool
    {
        try {
            Mail::to($user->email)->send(new LoginDetailsMail($user, $plain));

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users')->ignore($user?->id)],
            'password' => ['nullable', 'min:8'],
            'role' => ['required', Rule::in(User::ROLES)],
            'tenant_id' => ['nullable', 'exists:tenants,id'],
            'company_id' => ['nullable', 'exists:companies,id'],
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'building_ids' => 'array',
            'building_ids.*' => 'exists:buildings,id',
        ]);

        if ($data['role'] !== 'tenant') {
            $data['tenant_id'] = null;
            $data['company_id'] = null;
        } else {
            // A tenant login sees one tenant record, or every premises of a company.
            abort_if(empty($data['tenant_id']) && empty($data['company_id']), 422, 'Choose the tenant or the company this login belongs to.');
            if (! empty($data['company_id'])) {
                $data['tenant_id'] = null;
            }
        }
        $data['must_change_password'] = $data['must_change_password'] ?? ! $user; // new logins change their password first

        return $data;
    }
}
