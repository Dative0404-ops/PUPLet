<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EmailVerificationController extends Controller
{
    /**
     * Verify the address from the link that was emailed out.
     *
     * `EmailVerificationRequest` is a FormRequest: it authorises the request by
     * checking the `{id}` and `{hash}` segment against the signed-in user, and
     * `signed` middleware on the route is what proves the URL was not tampered
     * with. Both must pass before `fulfill()` marks the address verified.
     */
    public function verify(EmailVerificationRequest $request): JsonResponse
    {
        $alreadyVerified = $request->user()->hasVerifiedEmail();

        $request->fulfill();

        return response()->json([
            'status' => $alreadyVerified ? 'already-verified' : 'verified',
        ]);
    }

    /**
     * Re-send the verification mail.
     *
     * 204 when there is nothing to do, 202 when a link was actually sent.
     */
    public function send(Request $request): JsonResponse|Response
    {
        if ($request->user()->hasVerifiedEmail()) {
            return response()->noContent();
        }

        $request->user()->sendEmailVerificationNotification();

        return response()->json(['status' => 'verification-link-sent'], Response::HTTP_ACCEPTED);
    }
}
