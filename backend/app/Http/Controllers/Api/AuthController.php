<?php

namespace App\Http\Controllers\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends ApiController
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required']);
        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }
        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'This login has been switched off. Please contact the building office.']);
        }
        if ($user->isTenant() && ! $user->portalTenantIds()) {
            throw ValidationException::withMessages(['email' => 'This tenant login is not linked to a tenant. Please contact the building office.']);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return [
            'token' => $user->createToken('web')->plainTextToken,
            'user' => $this->present($user),
        ];
    }

    public function me(Request $request)
    {
        return $this->present($request->user());
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }

    public function changePassword(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => 'required|min:8|confirmed|different:current_password',
        ]);
        $request->user()->update(['password' => $data['password'], 'must_change_password' => false]);

        return ['message' => 'Password changed.', 'user' => $this->present($request->user()->fresh())];
    }

    private function present(User $user): User
    {
        return $user->load(['buildings:id,name', 'tenant:id,name,building_id', 'company:id,name']);
    }
}
