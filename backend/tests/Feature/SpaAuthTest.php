<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SpaAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_access_the_user_endpoint(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_authenticated_user_receives_their_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', $user->email)
            // The SPA reads `role` to pick a layout, so it IS exposed. What must
            // never leak is the password and the suspension flag.
            ->assertJsonPath('data.role', 'student')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.suspended_at');
    }
}
