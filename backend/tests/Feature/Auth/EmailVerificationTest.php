<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unverified_user_can_request_a_new_link(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->postJson('/api/auth/email/verification-notification')
            ->assertStatus(202)
            ->assertJsonPath('status', 'verification-link-sent');

        Notification::assertSentTo($user, VerifyEmailNotification::class);
    }

    public function test_an_already_verified_user_gets_no_new_link(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->postJson('/api/auth/email/verification-notification')
            ->assertNoContent();

        Notification::assertNothingSent();
    }

    public function test_the_emailed_link_points_at_the_spa_and_carries_a_signature(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->fromSpa()->actingAs($user)->postJson('/api/auth/email/verification-notification');

        Notification::assertSentTo(
            $user,
            VerifyEmailNotification::class,
            function (VerifyEmailNotification $notification) use ($user): bool {
                $url = $notification->toMail($user)->actionUrl;
                $query = [];
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

                $this->assertStringStartsWith((string) config('app.frontend_url').'/verify-email?', $url);
                $this->assertSame((string) $user->getKey(), $query['id'] ?? null);
                $this->assertSame(sha1($user->email), $query['hash'] ?? null);
                $this->assertArrayHasKey('expires', $query);
                $this->assertArrayHasKey('signature', $query);

                return true;
            },
        );
    }

    public function test_a_signed_link_verifies_the_address(): void
    {
        $user = User::factory()->unverified()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->getJson($this->signedVerificationUrl($user))
            ->assertOk()
            ->assertJsonPath('status', 'verified');

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_an_unsigned_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->getJson('/api/auth/email/verify/'.$user->getKey().'/'.sha1($user->email))
            ->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_link_belonging_to_somebody_else_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();

        $this->fromSpa()
            ->actingAs($other)
            ->getJson($this->signedVerificationUrl($user))
            ->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_guest_cannot_request_a_new_link(): void
    {
        $this->fromSpa()->postJson('/api/auth/email/verification-notification')->assertUnauthorized();
    }

    private function signedVerificationUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ]);
    }
}
