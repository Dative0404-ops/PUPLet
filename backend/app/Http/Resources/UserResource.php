<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class UserResource extends JsonResource
{
    /**
     * The signed-in user's own payload.
     *
     * `role` IS exposed here — the SPA has to read it to pick a layout and to
     * gate routes, and it is the caller's own role, not somebody else's. What
     * must never leak is `password` and `remember_token` (hidden on the model)
     * and `suspended_at`, which only the admin user list reports.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'email_verified_at' => $this->email_verified_at,
        ];
    }
}
