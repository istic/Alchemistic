<?php

namespace App\Services\Access;

use App\Models\User;
use Illuminate\Support\Collection;

class ServiceRegistry
{
    /**
     * @return Collection<string, ManagedService> Configured services by key
     */
    public function all(): Collection
    {
        return collect(config('access.services'))
            ->map(fn (string $class): ManagedService => app($class))
            ->filter(fn (ManagedService $service): bool => $service->isConfigured())
            ->keyBy(fn (ManagedService $service): string => $service->key());
    }

    /**
     * @return Collection<string, ManagedService> The services this person can sign in to, by key
     */
    public function availableTo(User $user): Collection
    {
        return $this->all()->filter(fn (ManagedService $service): bool => $user->hasPermission($service->permission()));
    }
}
