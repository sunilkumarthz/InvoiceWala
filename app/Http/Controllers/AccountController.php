<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function edit(Request $request)
    {
        return view('account', [
            'user' => $request->user(),
            'tokens' => $request->user()->apiTokens()->latest()->get(),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $emailChanged = Rule::requiredIf(fn () => mb_strtolower((string) $request->input('email')) !== mb_strtolower($user->email));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            // Changing the login email or the password needs the current password.
            'current_password' => ['nullable', 'required_with:password', $emailChanged, 'current_password'],
            'password' => ['nullable', 'confirmed', Password::defaults()],
        ], [
            'current_password.required' => 'Enter your current password to change the login email.',
            'current_password.required_with' => 'Enter your current password to set a new one.',
        ]);

        $user->name = $data['name'];
        $user->email = $data['email'];
        $passwordChanged = ! empty($data['password']);
        if ($passwordChanged) {
            $user->password = Hash::make($data['password']);
        }
        $user->save();

        if ($passwordChanged) {
            // Sign out every other browser that was logged in with the old password.
            Auth::logoutOtherDevices($data['password']);
            $request->session()->regenerate();
            Log::info('Password changed', ['user_id' => $user->id, 'ip' => $request->ip()]);
        }

        return back()->with('success', $passwordChanged ? 'Account updated. Other devices have been signed out.' : 'Account updated.');
    }

    public function storeToken(Request $request)
    {
        $request->validate(['token_name' => ['required', 'string', 'max:100']]);
        [$token, $plain] = ApiToken::issue($request->user(), $request->string('token_name')->trim());

        return back()->with('plain_token', $plain)->with('success', 'API Token created successfully. Copy it now, it will not be shown again.');
    }

    public function destroyToken(Request $request, ApiToken $token)
    {
        abort_unless($token->user_id === $request->user()->id, 403);
        $token->delete();

        return back()->with('success', 'API token revoked.');
    }
}
