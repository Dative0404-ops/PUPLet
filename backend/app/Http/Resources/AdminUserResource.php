<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\User */
class AdminUserResource extends JsonResource
{
    /**
     * The admin user list payload. Difference from `UserResource`: `suspended_at`
     * is included, because telling a suspended account apart from an active one
     * is the entire point of this screen.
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
            'suspended_at' => $this->suspended_at,
            'created_at' => $this->created_at,
        ];
    }
}
