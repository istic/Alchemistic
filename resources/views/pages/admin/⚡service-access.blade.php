<?php

use App\Actions\Access\ApplyPendingServiceRoles;
use App\Models\PendingServiceRole;
use App\Models\User;
use App\Services\Access\ManagedService;
use App\Services\Access\ServiceRegistry;
use App\Services\Access\ServiceRequestFailed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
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
        $this->load();
    }

    private function load(): void
    {
        $this->error = '';

        try {
            $resources = $this->service()->resources();
            $held = $this->service()->rolesFor($this->user);
        } catch (ServiceRequestFailed $exception) {
            report($exception);
            $this->error = $exception->getMessage();
            $this->reset('resources', 'roles', 'savedRoles');

            return;
        }

        $this->resources = $resources;
        $this->savedRoles = collect($resources)->map(fn (string $label, int|string $id): string => $held[$id] ?? '')->all();
        $this->roles = $this->savedRoles;
    }

    /**
     * The role is passed in, not read from $roles, because Livewire leaves out
     * a change that it thinks puts things back as they were.
     */
    public function setRole(string $resourceId, string $role): void
    {
        $this->error = '';

        if ($role === ($this->savedRoles[$resourceId] ?? null)) {
            $this->roles = $this->savedRoles;

            return;
        }

        try {
            if (! isset($this->resources[$resourceId]) || ($role !== '' && ! isset($this->service()->roles()[$role]))) {
                throw new ServiceRequestFailed(__('That choice is not available.'));
            }

            $this->service()->setRole($this->user, $resourceId, $role === '' ? null : $role);
        } catch (ServiceRequestFailed $exception) {
            report($exception);

            // The change may have been made even so, if only the reply was lost.
            $this->load();
            $this->error = $exception->getMessage();

            return;
        }

        $this->pending()->where('resource_id', $resourceId)->each->delete();
        unset($this->pending);

        $this->savedRoles[$resourceId] = $role;
        $this->roles = $this->savedRoles;
        $this->dispatch('role-saved');
    }

    /**
     * @return Collection<int, PendingServiceRole>
     */
    #[Computed]
    public function pending(): Collection
    {
        return $this->user->pendingServiceRoles()->where('service', $this->serviceKey)->orderBy('resource_label')->get();
    }

    public function retryPending(ApplyPendingServiceRoles $applyPendingServiceRoles): void
    {
        $failure = $applyPendingServiceRoles->apply($this->user, $this->serviceKey);

        unset($this->pending);
        $this->load();

        if ($failure !== null) {
            $this->error = $failure->getMessage();
        }
    }

    public function discardPending(int $id): void
    {
        $this->user->pendingServiceRoles()->where('service', $this->serviceKey)->findOrFail($id)->delete();

        unset($this->pending);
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

    @if ($this->pending->isNotEmpty())
        <div class="mb-3 flex max-w-lg flex-col gap-2">
            <div class="flex items-center justify-between gap-3">
                <flux:text>{{ __('Waiting to be given. Something went wrong the first time.') }}</flux:text>
                <flux:button size="sm" wire:click="retryPending">{{ __('Try again') }}</flux:button>
            </div>
            @foreach ($this->pending as $pending)
                <div wire:key="pending-{{ $pending->id }}" class="flex items-center justify-between gap-3">
                    <flux:text>{{ $pending->resource_label }}: {{ $this->service()->roles()[$pending->role] ?? $pending->role }}</flux:text>
                    <flux:button size="sm" variant="ghost" wire:click="discardPending({{ $pending->id }})">{{ __('Discard') }}</flux:button>
                </div>
            @endforeach
        </div>
    @endif

    <div class="flex max-w-lg flex-col gap-2">
        @foreach ($resources as $resourceId => $label)
            <div wire:key="role-{{ $resourceId }}" class="grid grid-cols-2 items-center gap-3">
                <flux:text>{{ $label }}</flux:text>
                <x-role-select
                    wire:model="roles.{{ $resourceId }}"
                    wire:change="setRole({{ Js::from((string) $resourceId) }}, $event.target.value)"
                    wire:loading.attr="disabled"
                    wire:target="setRole, retryPending"
                    :roles="$this->service()->roles()"
                    :current="$savedRoles[$resourceId]"
                    :aria-label="__('Role on :name', ['name' => $label])"
                />
            </div>
        @endforeach
    </div>
</div>
