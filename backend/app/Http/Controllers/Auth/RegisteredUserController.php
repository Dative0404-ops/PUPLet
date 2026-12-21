<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class RegisteredUserController extends Controller
{
    public function __construct(private readonly AuthService $auth)
    {
    }

    /**
     * Create an account and sign it in.
     *
     * Signing in straight away lets the SPA land on the "verify your email"
     * screen instead of bouncing the user back to the login form.
     */
    public function store(RegisterRequest $request): JsonResponse
    {
        $user = $this->auth->register($request->validated());

        $this->auth->establishSession($user, false, $request);

        return (new UserResource($user))->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
