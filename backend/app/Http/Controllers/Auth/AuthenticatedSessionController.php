<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthenticatedSessionController extends Controller
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    /** Sign in and return the profile the SPA boots its AuthContext from. */
    public function store(LoginRequest $request): UserResource
    {
        return new UserResource($this->auth->login($request));
    }

    public function destroy(Request $request): Response
    {
        $this->auth->logout($request);

        return response()->noContent();
    }
}
