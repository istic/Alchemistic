<?php

namespace Tests\Fakes;

use App\Models\User;
use App\Services\Access\ManagedService;
use App\Services\Access\ServiceRequestFailed;

class FakeService implements ManagedService
{
    /** @var array<int, array<int|string, string>> User id => resource id => role */
    public array $held = [];

    /** @var list<int> Ids of the users whose sessions were ended */
    public array $ended = [];

    /** Thrown by everything that would contact the service */
    public ?ServiceRequestFailed $failure = null;

    /** Thrown once, after a role has been set */
    public ?ServiceRequestFailed $lostReply = null;

    /**
     * Make this the only service, as if it were the one in config/access.php.
     */
    public static function install(): self
    {
        $service = new self;

        config(['access.services' => [self::class]]);
        app()->instance(self::class, $service);

        return $service;
    }

    public function key(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'Fake';
    }

    public function permission(): string
    {
        return 'fake';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function resources(): array
    {
        $this->failIfAsked();

        return ['1' => 'One', '2' => 'Two'];
    }

    public function roles(): array
    {
        return ['viewer' => 'Viewer', 'editor' => 'Editor'];
    }

    public function rolesFor(User $user): array
    {
        $this->failIfAsked();

        return $this->held[$user->id] ?? [];
    }

    public function setRole(User $user, string $resourceId, ?string $role): void
    {
        $this->failIfAsked();

        if (! isset($this->resources()[$resourceId])) {
            throw new ServiceRequestFailed('That no longer exists.');
        }

        if ($role === null) {
            unset($this->held[$user->id][$resourceId]);
        } else {
            $this->held[$user->id][$resourceId] = $role;
        }

        if ($lostReply = $this->lostReply) {
            $this->lostReply = null;

            throw $lostReply;
        }
    }

    public function endSessions(User $user): void
    {
        $this->failIfAsked();

        $this->ended[] = $user->id;
    }

    private function failIfAsked(): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
    }
}
