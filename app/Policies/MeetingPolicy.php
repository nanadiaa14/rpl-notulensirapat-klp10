<?php

namespace App\Policies;

use App\Models\Meeting;
use App\Models\User;

class MeetingPolicy
{
    public function view(User $user, Meeting $meeting): bool
    {
        return (int) $user->id === (int) $meeting->created_by || (int) $user->id === (int) $meeting->notulis_id;
    }
}
