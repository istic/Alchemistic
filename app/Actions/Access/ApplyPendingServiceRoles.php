<?php

namespace App\Actions\Access;

use App\Models\User;
use App\Services\Access\ServiceRegistry;
use App\Services\Access\ServiceRequestFailed;
use Illuminate\Support\Collection;

class ApplyPendingServiceRoles
{
    public function __construct(private ServiceRegistry $services) {}

    /**
     * Give someone the roles that are waiting for them, on services they can
     * use. Any that fail stay waiting.
     *
     * @param  ?string  $serviceKey  Only this service, or every service if null
     * @return ?ServiceRequestFailed The last failure, if there was one
     */
    public function apply(User $user, ?string $serviceKey = null): ?ServiceRequestFailed
    {
        $failure = null;
        $services = $this->services->availableTo($user)
            ->when($serviceKey !== null, fn (Collection $services): Collection => $services->only([$serviceKey]));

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
