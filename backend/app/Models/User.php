<?php

namespace App\Models;

use App\Enums\Role;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * `role` and `suspended_at` are deliberately absent: they are privilege
     * fields and must never be settable from request input. Use
     * `changeRole()`, `suspend()` and `unsuspend()` instead — they go through
     * `forceFill`, so the write is always explicit and greppable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * Mirror the column default so a freshly created instance — the one the
     * registration response is built from — reports the same role the database
     * already stored. This is a plain default, not mass assignment: `role` is
     * still absent from `$fillable`, so request input can never reach it.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => Role::Student->value,
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'suspended_at' => 'datetime',
        ];
    }

    /** @return HasMany<ExamAttempt, $this> */
    public function examAttempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }

    /** @return HasMany<Conversation, $this> */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function isStudent(): bool
    {
        return $this->role === Role::Student;
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /** Privilege write — not reachable from mass assignment. */
    public function changeRole(Role $role): void
    {
        $this->forceFill(['role' => $role])->save();
    }

    /** Privilege write — not reachable from mass assignment. */
    public function suspend(): void
    {
        $this->forceFill(['suspended_at' => now()])->save();
    }

    /** Privilege write — not reachable from mass assignment. */
    public function unsuspend(): void
    {
        $this->forceFill(['suspended_at' => null])->save();
    }

    /**
     * Both mails link back to the SPA, not to the API. The token/signature is
     * unchanged; only the host the user lands on differs.
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }
}
