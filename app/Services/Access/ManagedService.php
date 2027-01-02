<?php

namespace App\Services\Access;

use App\Models\User;

/**
 * Another service where Alchemistic can see and set what people can do.
 *
 * Access is given on a resource, such as a site. A service that has only one
 * set of roles can return itself as its only resource.
 */
interface ManagedService
{
    /** A short name that never changes, used to refer to the service in the database. */
    public function key(): string;

    public function label(): string;

    /** The name of the permission that lets people use the service. */
    public function permission(): string;

    public function isConfigured(): bool;

    /**
     * @return array<int|string, string> Each resource's id and label
     *
     * @throws ServiceRequestFailed
     */
    public function resources(): array;

    /**
     * @return array<string, string> Each role's name and label, lowest first
     */
    public function roles(): array;

    /**
     * @return array<int|string, string> The role they have on each resource, leaving out any where they have none
     *
     * @throws ServiceRequestFailed
     */
    public function rolesFor(User $user): array;

    /**
     * @param  ?string  $role  Null takes away their access to the resource
     *
     * @throws ServiceRequestFailed
     */
    public function setRole(User $user, string $resourceId, ?string $role): void;

    /**
     * @throws ServiceRequestFailed
     */
    public function endSessions(User $user): void;
}
