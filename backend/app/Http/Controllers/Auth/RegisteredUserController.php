<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use App\Services\SettingService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class RegisteredUserController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly SettingService $settings,
    ) {
    }

    /**
     * Create an account and sign it in.
     *
     * Signing in straight away lets the SPA land on the "verify your email"
     * screen instead of bouncing the user back to the login form.
     *
     * `registration.enabled` is a platform setting an administrator can switch
     * off, so the guard sits here rather than being assumed — the route stays
     * open and answers 403 while sign-ups are closed.
     */
    public function store(RegisterRequest $request): JsonResponse
    {
        abort_unless(
            (bool) $this->settings->get('registration.enabled'),
            Response::HTTP_FORBIDDEN,
            'Registration is currently closed.',
        );

        $user = $this->auth->register($request->validated());

        $this->auth->establishSession($user, false, $request);

        return (new UserResource($user))->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
