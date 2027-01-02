<?php

namespace App\Actions\Access;

use App\Models\User;
use App\Services\Access\ServiceRegistry;
use App\Services\Access\ServiceRequestFailed;

class ApplyPendingServiceRoles
{
    public function __construct(private ServiceRegistry $services) {}

    /**
     * Give someone the roles that are waiting for them. Any that fail stay waiting.
     *
     * @return ?ServiceRequestFailed The last failure, if there was one
     */
    public function apply(User $user): ?ServiceRequestFailed
    {
        $failure = null;
        $services = $this->services->all();

        foreach ($user->pendingServiceRoles()->whereIn('service', $services->keys())->get() as $pending) {
            try {
                $services[$pending->service]->setRole($user, $pending->resource_id, $pending->role);
                $pending->delete();
            } catch (ServiceRequestFailed $exception) {
                report($exception);
                $failure = $exception;
            }
        }

        return $failure;
    }
}
