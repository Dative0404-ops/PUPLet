<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuspendedAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_suspended_user_is_blocked_from_signed_in_endpoints(): void
    {
        $user = User::factory()->suspended()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->getJson('/api/user')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_suspended');
    }

    public function test_a_suspended_user_cannot_reach_admin_endpoints(): void
    {
        $user = User::factory()->admin()->suspended()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->getJson('/api/admin/users')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_suspended');
    }

    public function test_a_suspended_user_can_still_sign_out(): void
    {
        $user = User::factory()->suspended()->create();

        $this->fromSpa()
            ->actingAs($user)
            ->postJson('/api/auth/logout')
            ->assertNoContent();

        $this->assertGuest('web');
    }

    public function test_an_active_user_is_not_affected(): void
    {
        $user = User::factory()->create();

        $this->fromSpa()->actingAs($user)->getJson('/api/user')->assertOk();
    }
}
