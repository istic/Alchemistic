<?php

namespace App\Observers;

use App\Actions\Access\EndServiceSessions;
use App\Models\User;
use App\Services\Access\ServiceRegistry;

class UserObserver
{
    public function __construct(
        private ServiceRegistry $services,
        private EndServiceSessions $endServiceSessions,
    ) {}

    public function deleting(User $user): void
    {
        $this->endServiceSessions->end($user, $this->services->availableTo($user));
    }
}
