<?php

use App\Models\User;
use App\Services\Access\ManagedService;
use App\Services\Access\ServiceRegistry;
use App\Services\Access\ServiceRequestFailed;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public User $user;

    #[Locked]
    public string $serviceKey;

    /** @var array<int|string, string> Resource id => label */
    #[Locked]
    public array $resources = [];

    /** @var array<int|string, string> Resource id => role, or an empty string for no access */
    public array $roles = [];

    /** @var array<int|string, string> The roles the service last told us about */
    #[Locked]
    public array $savedRoles = [];

    public string $error = '';

    public function boot(): void
    {
        abort_if(! Auth::user()->hasPermission('admin'), 403);
    }

    public function mount(User $user, string $serviceKey): void
    {
        $this->user = $user;
        $this->serviceKey = $serviceKey;

        try {
            $resources = $this->service()->resources();
            $held = $this->service()->rolesFor($user);
        } catch (ServiceRequestFailed $exception) {
            report($exception);
            $this->error = $exception->getMessage();

            return;
        }

        $this->resources = $resources;
        $this->savedRoles = collect($resources)->map(fn (string $label, int|string $id): string => $held[$id] ?? '')->all();
        $this->roles = $this->savedRoles;
    }

    public function updatedRoles(string $role, string $resourceId): void
    {
        $this->error = '';

        if ($role === ($this->savedRoles[$resourceId] ?? null)) {
            return;
        }

        try {
            if (! isset($this->resources[$resourceId]) || ($role !== '' && ! isset($this->service()->roles()[$role]))) {
                throw new ServiceRequestFailed(__('That choice is not available.'));
            }

            $this->service()->setRole($this->user, $resourceId, $role === '' ? null : $role);
        } catch (ServiceRequestFailed $exception) {
            report($exception);
            $this->error = $exception->getMessage();
            $this->roles = $this->savedRoles;

            return;
        }

        $this->savedRoles[$resourceId] = $role;
        $this->dispatch('role-saved');
    }

    public function service(): ManagedService
    {
        return app(ServiceRegistry::class)->all()->get($this->serviceKey) ?? abort(404);
    }
}; ?>

<div>
    <div class="mb-2 flex items-center gap-3">
        <flux:heading size="sm">{{ $this->service()->label() }}</flux:heading>
        <x-action-message on="role-saved">
            {{ __('Saved.') }}
        </x-action-message>
    </div>

    @if ($error)
        <flux:callout class="mb-3" variant="danger" icon="exclamation-triangle" :heading="$error" />
    @endif

    <div class="flex max-w-lg flex-col gap-2">
        @foreach ($resources as $resourceId => $label)
            <div wire:key="role-{{ $resourceId }}" class="grid grid-cols-2 items-center gap-3">
                <flux:text>{{ $label }}</flux:text>
                <x-role-select
                    wire:model.live="roles.{{ $resourceId }}"
                    :roles="$this->service()->roles()"
                    :current="$savedRoles[$resourceId]"
                    :aria-label="__('Role on :name', ['name' => $label])"
                />
            </div>
        @endforeach
    </div>
</div>
