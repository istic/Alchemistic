<?php

namespace App\Actions\Access;

use App\Models\User;
use App\Services\Access\ManagedService;
use App\Services\Access\ServiceRequestFailed;
use Illuminate\Support\Collection;

class EndServiceSessions
{
    /**
     * Sign someone out of services. A failure doesn't stop the others.
     *
     * @param  Collection<string, ManagedService>  $services
     * @return ?ServiceRequestFailed The last failure, if there was one
     */
    public function end(User $user, Collection $services): ?ServiceRequestFailed
    {
        $failure = null;

        foreach ($services as $service) {
            try {
                $service->endSessions($user);
            } catch (ServiceRequestFailed $exception) {
                report($exception);
                $failure = $exception;
            }
        }

        return $failure;
    }
}
