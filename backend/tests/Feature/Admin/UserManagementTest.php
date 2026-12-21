<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_can_list_users(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->count(3)->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('meta.total', 4);
    }

    public function test_a_student_cannot_list_users(): void
    {
        $student = User::factory()->create();

        $this->fromSpa()->actingAs($student)->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_an_admin_can_change_another_users_role(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson("/api/admin/users/{$student->id}/role", ['role' => 'admin'])
            ->assertOk()
            ->assertJsonPath('data.role', 'admin');

        $this->assertTrue($student->fresh()->isAdmin());
    }

    public function test_an_admin_cannot_change_their_own_role(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson("/api/admin/users/{$admin->id}/role", ['role' => 'student'])
            ->assertForbidden();

        $this->assertTrue($admin->fresh()->isAdmin());
    }

    public function test_a_student_cannot_change_a_role(): void
    {
        $student = User::factory()->create();
        $other = User::factory()->create();

        $this->fromSpa()
            ->actingAs($student)
            ->patchJson("/api/admin/users/{$other->id}/role", ['role' => 'admin'])
            ->assertForbidden();

        $this->assertFalse($other->fresh()->isAdmin());
    }

    public function test_a_role_must_be_a_known_value(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->patchJson("/api/admin/users/{$student->id}/role", ['role' => 'superuser'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('role');
    }

    public function test_an_admin_can_suspend_and_unsuspend_a_user(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/users/{$student->id}/suspend")
            ->assertOk()
            ->assertJsonPath('data.suspended_at', fn ($value) => $value !== null);

        $this->assertTrue($student->fresh()->isSuspended());

        $this->fromSpa()
            ->actingAs($admin)
            ->deleteJson("/api/admin/users/{$student->id}/suspend")
            ->assertOk()
            ->assertJsonPath('data.suspended_at', null);

        $this->assertFalse($student->fresh()->isSuspended());
    }

    public function test_an_admin_cannot_suspend_themselves(): void
    {
        $admin = User::factory()->admin()->create();

        $this->fromSpa()
            ->actingAs($admin)
            ->postJson("/api/admin/users/{$admin->id}/suspend")
            ->assertForbidden();

        $this->assertFalse($admin->fresh()->isSuspended());
    }

    public function test_a_guest_cannot_reach_the_admin_endpoints(): void
    {
        $student = User::factory()->create();

        $this->fromSpa()->getJson('/api/admin/users')->assertUnauthorized();
        $this->fromSpa()->postJson("/api/admin/users/{$student->id}/suspend")->assertUnauthorized();
    }
}
