<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

/**
 * Authorization for the study assistant's chats.
 *
 * Auto-discovered by Laravel: `App\Models\Conversation` maps to
 * `App\Policies\ConversationPolicy`. A chat is private to the student who opened
 * it — history is server-persisted, so one candidate must never be able to read
 * or continue another's. Admins are not granted access either: this is a study
 * tool, not an administrative view.
 */
class ConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Conversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }
}
