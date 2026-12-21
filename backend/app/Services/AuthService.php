<?php

namespace App\Services;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * All authentication business logic lives here so the controllers stay thin and
 * the SPA only ever talks to JSON endpoints.
 */
class AuthService
{
    /**
     * Create an account.
     *
     * `role` is not mass assignable (see User::$fillable), so the column default
     * — `student` — applies. Privilege fields are only ever written through
     * UserService / the model's own methods.
     *
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): User
    {
        $user = User::create($data);

        // The framework's own listener turns this into the verification mail,
        // because User implements MustVerifyEmail.
        event(new Registered($user));

        return $user;
    }

    /**
     * Check credentials and sign the user in.
     *
     * @throws ValidationException when the credentials are wrong or the account
     *                             is suspended.
     */
    public function login(LoginRequest $request): User
    {
        $user = User::query()->where('email', $request->credentials()['email'])->first();

        // One generic message for "no such account" and "wrong password", so the
        // endpoint cannot be used to enumerate registered addresses.
        if (! $user || ! Hash::check($request->credentials()['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'email' => ['This account has been suspended. Please contact an administrator.'],
            ]);
        }

        $this->establishSession($user, $request->remember(), $request);

        return $user;
    }

    /**
     * Start a first-party session for the user (login, and register-then-signed-in).
     */
    public function establishSession(User $user, bool $remember, Request $request): void
    {
        Auth::guard('web')->login($user, $remember);

        // Only stateful SPA requests carry a session; a bare JSON client has
        // nothing to regenerate and must not blow up here.
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
    }

    public function logout(Request $request): void
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }
}
