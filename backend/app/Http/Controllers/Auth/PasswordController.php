<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class PasswordController extends Controller
{
    /**
     * Change the signed-in user's own password.
     *
     * `current_password` in the Form Request means a stolen session alone cannot
     * be used to lock the owner out. Rotating the remember token invalidates any
     * "remember me" cookie issued against the old password.
     */
    public function update(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        // `hashed` in User::casts() does the hashing.
        $user->forceFill(['password' => $request->validated('password')])
            ->setRememberToken(Str::random(60));

        $user->save();

        return response()->json(['status' => 'password-updated']);
    }
}
