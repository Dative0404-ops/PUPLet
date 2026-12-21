<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;

/**
 * Verification mail whose link points at the SPA, not at the API.
 *
 * The signature Laravel checks is computed over the *API* URL, so that URL is
 * built first and its `expires` + `signature` are carried across verbatim. The
 * `/verify-email` page then calls the API with `id`, `hash`, `expires` and
 * `signature`, and `signed` middleware validates them.
 */
class VerifyEmailNotification extends VerifyEmail
{
    protected function verificationUrl($notifiable): string
    {
        $id = $notifiable->getKey();
        $hash = sha1($notifiable->getEmailForVerification());

        $signedApiUrl = URL::temporarySignedRoute(
            'verification.verify',
            Carbon::now()->addMinutes(Config::get('auth.verification.expire', 60)),
            ['id' => $id, 'hash' => $hash],
        );

        // `id` and `hash` sit in the API path, so they are not part of the signed
        // query string and have to be repeated here for the SPA to rebuild the
        // request.
        parse_str((string) parse_url($signedApiUrl, PHP_URL_QUERY), $signed);

        return rtrim((string) config('app.frontend_url'), '/').'/verify-email?'.http_build_query([
            'id' => $id,
            'hash' => $hash,
            ...$signed,
        ]);
    }
}
