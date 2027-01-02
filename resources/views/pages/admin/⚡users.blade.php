<?php

use App\Actions\Access\EndServiceSessions;
use App\Mail\UserInvitation;
use App\Models\Invitation;
use App\Models\PendingServiceRole;
use App\Models\Permission;
use App\Models\User;
use App\Rules\SshPublicKey;
use App\Services\Access\ManagedService;
use App\Services\Access\ServiceRegistry;
use App\Services\Access\ServiceRequestFailed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

new #[Title('User Management')] class extends Component
{
    public string $inviteEmail = '';

    /** @var array<int, int|string> */
    public array $invitePermissions = [];

    /** @var array<string, array<int|string, string>> Service key => resource id => role */
    public array $inviteRoles = [];

    public bool $showInviteForm = false;

    public string $invitationError = '';

    public string $sessionsError = '';

    public ?int $selectedUserId = null;

    public array $sftpUsername = [];

    public array $sftpPublicKey = [];

    public function boot(): void
    {
        abort_if(! Auth::user()->hasPermission('admin'), 403);
    }

    #[Computed]
    public function users()
    {
        return User::with('permissions', 'sftpUsers')->orderBy('name')->get();
    }

    #[Computed]
    public function invitations()
    {
        return Invitation::with('permissions', 'inviter', 'pendingServiceRoles')->orderBy('email')->get();
    }

    #[Computed]
    public function permissions()
    {
        return Permission::orderBy('label')->get();
    }

    /**
     * @return Collection<string, ManagedService>
     */
    public function servicesFor(User $user): Collection
    {
        return app(ServiceRegistry::class)->availableTo($user);
    }

    /**
     * The services that the permissions ticked on the invite form let someone use.
     *
     * @return Collection<string, array{service: ManagedService, resources: array<int|string, string>, error: string}>
     */
    #[Computed]
    public function inviteServices(): Collection
    {
        $granted = $this->permissions->whereIn('id', $this->invitePermissions)->pluck('name');

        return app(ServiceRegistry::class)->all()
            ->filter(fn (ManagedService $service): bool => $granted->contains('admin') || $granted->contains($service->permission()))
            ->map(function (ManagedService $service): array {
                try {
                    return ['service' => $service, 'resources' => $service->resources(), 'error' => ''];
                } catch (ServiceRequestFailed $exception) {
                    report($exception);

                    return ['service' => $service, 'resources' => [], 'error' => $exception->getMessage()];
                }
            });
    }

    /**
     * What a role is called, for a service that may no longer be set up.
     */
    public function roleLabel(PendingServiceRole $pending): string
    {
        return app(ServiceRegistry::class)->all()->get($pending->service)?->roles()[$pending->role] ?? $pending->role;
    }

    public function selectUser(int $id): void
    {
        $this->selectedUserId = $this->selectedUserId === $id ? null : $id;
        $this->reset('sessionsError');
    }

    public function togglePermission(int $userId, int $permissionId): void
    {
        $user = User::findOrFail($userId);
        $servicesBefore = $this->servicesFor($user);

        $user->permissions()->toggle($permissionId);
        $user->unsetRelation('permissions');
        unset($this->users);

        $failure = app(EndServiceSessions::class)->end($user, $servicesBefore->diffKeys($this->servicesFor($user)));

        $this->sessionsError = $failure === null ? '' : __('They may still be signed in.').' '.$failure->getMessage();
    }

    public function markEmailAsVerified(int $userId): void
    {
        $user = User::findOrFail($userId);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        unset($this->users);
    }

    public function createSftpUser(int $userId): void
    {
        if (! empty($this->sftpPublicKey[$userId])) {
            $this->sftpPublicKey[$userId] = SshPublicKey::normalize($this->sftpPublicKey[$userId]);
        }

        $this->validate([
            "sftpUsername.{$userId}" => ['required', 'string', 'max:32', 'alpha_dash', 'unique:sftp_users,username'],
            "sftpPublicKey.{$userId}" => ['nullable', 'string', new SshPublicKey],
        ], [], [
            "sftpUsername.{$userId}" => 'username',
            "sftpPublicKey.{$userId}" => 'public key',
        ]);

        $user = User::findOrFail($userId);

        abort_if($user->sftpUsers()->exists(), 422, 'SFTP account already exists.');

        $user->sftpUsers()->create([
            'username' => $this->sftpUsername[$userId],
            'public_key' => $this->sftpPublicKey[$userId] ?? null ?: null,
        ]);

        unset($this->sftpUsername[$userId], $this->sftpPublicKey[$userId], $this->users);

        $this->dispatch("sftp-created-{$userId}");
    }

    public function inviteUser(): void
    {
        $this->inviteEmail = Str::lower(trim($this->inviteEmail));
        $alreadyInvited = __('This person already has an account or a pending invitation.');

        $this->validate([
            'inviteEmail' => [
                'required',
                'email',
                'max:255',
                Rule::unique(Invitation::class, 'email'),
                function (string $attribute, mixed $value, Closure $fail) use ($alreadyInvited): void {
                    if (User::emailIsTaken($value)) {
                        $fail($alreadyInvited);
                    }
                },
            ],
            'invitePermissions' => ['array'],
            'invitePermissions.*' => ['integer', 'exists:permissions,id'],
        ], [
            'inviteEmail.unique' => $alreadyInvited,
        ], [
            'inviteEmail' => 'email',
        ]);

        $serviceRoles = $this->chosenServiceRoles();

        $invitation = new Invitation([
            'email' => $this->inviteEmail,
            'invited_by' => Auth::id(),
        ]);

        $token = DB::transaction(function () use ($invitation, $serviceRoles): string {
            $token = $invitation->issueToken();
            $invitation->permissions()->attach($this->invitePermissions);
            $invitation->pendingServiceRoles()->createMany($serviceRoles);

            return $token;
        });

        $this->cancelInvite();
        $this->sendInvitation($invitation, $token);
    }

    /**
     * Close the invite form and forget what was filled in.
     */
    public function cancelInvite(): void
    {
        $this->reset('inviteEmail', 'invitePermissions', 'inviteRoles', 'showInviteForm');
        $this->resetErrorBag();
        unset($this->inviteServices);
    }

    /**
     * @return list<array{service: string, resource_id: string, resource_label: string, role: string}>
     *
     * @throws ValidationException
     */
    private function chosenServiceRoles(): array
    {
        $chosen = [];
        $cleared = false;

        foreach ($this->inviteServices as $serviceKey => ['service' => $service, 'resources' => $resources]) {
            foreach ((array) ($this->inviteRoles[$serviceKey] ?? []) as $resourceId => $role) {
                if ($role === '') {
                    continue;
                }

                if (! is_string($role) || ! isset($resources[$resourceId], $service->roles()[$role])) {
                    unset($this->inviteRoles[$serviceKey][$resourceId]);
                    $cleared = true;

                    continue;
                }

                $chosen[] = [
                    'service' => $serviceKey,
                    'resource_id' => (string) $resourceId,
                    'resource_label' => $resources[$resourceId],
                    'role' => $role,
                ];
            }
        }

        if ($cleared) {
            throw ValidationException::withMessages([
                'inviteRoles' => __('Some roles are not available any more and have been cleared. Check the roles, then send the invitation again.'),
            ]);
        }

        return $chosen;
    }

    public function resendInvitation(int $invitationId): void
    {
        $invitation = Invitation::findOrFail($invitationId);

        $this->sendInvitation($invitation, $invitation->issueToken());
    }

    public function rescindInvitation(int $invitationId): void
    {
        Invitation::query()->whereKey($invitationId)->delete();

        unset($this->invitations);
        $this->reset('invitationError');
    }

    /**
     * Email the invitation, telling the admin if it can't be sent.
     */
    private function sendInvitation(Invitation $invitation, string $token): void
    {
        unset($this->invitations);
        $this->reset('invitationError');

        try {
            Mail::to($invitation->email)->send(new UserInvitation($invitation, $token));

            $this->dispatch('invitation-sent');
        } catch (TransportExceptionInterface $exception) {
            report($exception);

            $this->invitationError = __('We could not email :email. Use Resend to try again.', ['email' => $invitation->email]);
        }
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-6 p-6">

    <div class="flex items-center justify-between">
        <flux:heading size="xl">{{ __('Users') }}</flux:heading>
        <flux:button wire:click="$set('showInviteForm', true)" variant="primary" icon="plus">
            {{ __('Invite someone') }}
        </flux:button>
    </div>

    @if ($showInviteForm)
        <flux:card class="max-w-lg">
            <flux:heading size="lg" class="mb-4">{{ __('Invite someone') }}</flux:heading>

            <form wire:submit="inviteUser" class="space-y-4">
                <flux:input wire:model="inviteEmail" :label="__('Email')" type="email" required autofocus />

                <flux:checkbox.group wire:model.live="invitePermissions" :label="__('Permissions')">
                    @foreach ($this->permissions as $permission)
                        <flux:checkbox
                            wire:key="invite-permission-{{ $permission->id }}"
                            :value="$permission->id"
                            :label="$permission->label"
                        />
                    @endforeach
                </flux:checkbox.group>

                @foreach ($this->inviteServices as $serviceKey => ['service' => $service, 'resources' => $resources, 'error' => $serviceError])
                    <div wire:key="invite-service-{{ $serviceKey }}" class="flex flex-col gap-2">
                        <flux:heading size="sm">{{ __('Roles on :service', ['service' => $service->label()]) }}</flux:heading>
                        @if ($serviceError)
                            <flux:callout
                                variant="warning"
                                icon="exclamation-triangle"
                                :heading="$serviceError"
                                :text="__('You can still invite them, and choose their roles once they have joined.')"
                            />
                        @endif
                        @foreach ($resources as $resourceId => $label)
                            <div wire:key="invite-role-{{ $serviceKey }}-{{ $resourceId }}" class="grid grid-cols-2 items-center gap-3">
                                <flux:text>{{ $label }}</flux:text>
                                <x-role-select
                                    wire:model="inviteRoles.{{ $serviceKey }}.{{ $resourceId }}"
                                    :roles="$service->roles()"
                                    :aria-label="__('Role on :name', ['name' => $label])"
                                />
                            </div>
                        @endforeach
                    </div>
                @endforeach
                <flux:error name="inviteRoles" />

                <flux:text>{{ __('They choose their own name, username and password.') }}</flux:text>

                <div class="flex items-center gap-3">
                    <flux:button type="submit" variant="primary">{{ __('Send invitation') }}</flux:button>
                    <flux:button wire:click="cancelInvite" variant="ghost">{{ __('Cancel') }}</flux:button>
                </div>
            </form>
        </flux:card>
    @endif

    <x-action-message on="invitation-sent">
        {{ __('Invitation sent.') }}
    </x-action-message>

    @if ($invitationError)
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$invitationError" />
    @endif

    @if ($this->invitations->isNotEmpty())
        <section class="flex flex-col gap-2">
            <flux:heading size="lg">{{ __('Pending invitations') }}</flux:heading>

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Email') }}</flux:table.column>
                    <flux:table.column>{{ __('Permissions') }}</flux:table.column>
                    <flux:table.column>{{ __('Invited by') }}</flux:table.column>
                    <flux:table.column>{{ __('Expires') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->invitations as $invitation)
                        <flux:table.row wire:key="invitation-{{ $invitation->id }}">
                            <flux:table.cell>{{ $invitation->email }}</flux:table.cell>
                            <flux:table.cell>
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($invitation->permissions as $permission)
                                        <flux:badge color="{{ $permission->name === 'admin' ? 'amber' : 'zinc' }}" size="sm">
                                            {{ $permission->label }}
                                        </flux:badge>
                                    @endforeach
                                    @foreach ($invitation->pendingServiceRoles as $pending)
                                        <flux:badge color="blue" size="sm">
                                            {{ $pending->resource_label }}: {{ $this->roleLabel($pending) }}
                                        </flux:badge>
                                    @endforeach
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $invitation->inviter?->name }}</flux:table.cell>
                            <flux:table.cell>
                                @if ($invitation->hasExpired())
                                    <flux:badge color="red" size="sm">{{ __('Expired') }}</flux:badge>
                                @else
                                    {{ $invitation->expires_at->toDateString() }}
                                @endif
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex gap-2">
                                    <flux:button size="sm" wire:click="resendInvitation({{ $invitation->id }})">
                                        {{ __('Resend') }}
                                    </flux:button>
                                    <flux:button
                                        size="sm"
                                        variant="danger"
                                        wire:click="rescindInvitation({{ $invitation->id }})"
                                        wire:confirm="{{ __('Rescind the invitation to :email?', ['email' => $invitation->email]) }}"
                                    >{{ __('Rescind') }}</flux:button>
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </section>
    @endif

    <flux:table>
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Email') }}</flux:table.column>
            <flux:table.column>{{ __('Permissions') }}</flux:table.column>
            <flux:table.column>{{ __('Created') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach ($this->users as $user)
                <flux:table.row>
                    <flux:table.cell>
                        {{ $user->name }}
                        @if ($user->username)
                            <flux:text size="sm">{{ $user->username }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex flex-wrap items-center gap-2">
                            {{ $user->email }}
                            @if ($user->hasVerifiedEmail())
                                <flux:badge color="green" size="sm">{{ __('Verified') }}</flux:badge>
                            @else
                                <flux:badge color="red" size="sm">{{ __('Unverified') }}</flux:badge>
                            @endif
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <div class="flex flex-wrap gap-1">
                            @foreach ($user->permissions as $permission)
                                <flux:badge color="{{ $permission->name === 'admin' ? 'amber' : 'zinc' }}" size="sm">
                                    {{ $permission->label }}
                                </flux:badge>
                            @endforeach
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $user->created_at->toDateString() }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:button
                            size="sm"
                            variant="{{ $selectedUserId === $user->id ? 'primary' : 'ghost' }}"
                            wire:click="selectUser({{ $user->id }})"
                        >{{ __('Manage') }}</flux:button>
                    </flux:table.cell>
                </flux:table.row>

                @if ($selectedUserId === $user->id)
                    <flux:table.row>
                        <flux:table.cell colspan="5" class="bg-zinc-50 dark:bg-zinc-800/50">
                            <div class="flex flex-col gap-6 py-3 px-1">

                                {{-- Email verification --}}
                                @if (! $user->hasVerifiedEmail())
                                    <div>
                                        <flux:heading size="sm" class="mb-2">{{ __('Email address') }}</flux:heading>
                                        <flux:text class="mb-2">
                                            {{ __('Apps that need a verified address will turn this person away.') }}
                                        </flux:text>
                                        <flux:button size="sm" wire:click="markEmailAsVerified({{ $user->id }})">
                                            {{ __('Mark as verified') }}
                                        </flux:button>
                                    </div>
                                @endif

                                {{-- Permissions --}}
                                <div>
                                    <flux:heading size="sm" class="mb-2">{{ __('Permissions') }}</flux:heading>
                                    <div class="flex flex-wrap gap-4">
                                        @foreach ($this->permissions as $permission)
                                            <label class="flex items-center gap-2 cursor-pointer">
                                                <flux:checkbox
                                                    wire:click="togglePermission({{ $user->id }}, {{ $permission->id }})"
                                                    :checked="$user->permissions->contains('id', $permission->id)"
                                                />
                                                <span class="text-sm">{{ $permission->label }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @if ($sessionsError)
                                        <flux:callout class="mt-3" variant="danger" icon="exclamation-triangle" :heading="$sessionsError" />
                                    @endif
                                </div>

                                {{-- SFTP --}}
                                @if ($user->permissions->contains('name', 'sftp_access'))
                                    <div>
                                        <flux:heading size="sm" class="mb-2">{{ __('SFTP Account') }}</flux:heading>
                                        @php $sftpUser = $user->sftpUsers->first(); @endphp
                                        @if ($sftpUser)
                                            <flux:text class="font-mono">{{ $sftpUser->username }}</flux:text>
                                            @if ($sftpUser->public_key)
                                                <flux:text size="sm" class="font-mono text-zinc-500 mt-1">
                                                    {{ $sftpUser->public_key_type }} {{ $sftpUser->public_key_fingerprint }}
                                                </flux:text>
                                            @endif
                                        @else
                                            <form wire:submit="createSftpUser({{ $user->id }})" class="space-y-3">
                                                <div class="flex items-end gap-3">
                                                    <flux:input
                                                        wire:model="sftpUsername.{{ $user->id }}"
                                                        :label="__('Username')"
                                                        type="text"
                                                        size="sm"
                                                        placeholder="username"
                                                    />
                                                    <flux:button type="submit" size="sm" variant="primary">
                                                        {{ __('Create') }}
                                                    </flux:button>
                                                    <x-action-message on="sftp-created-{{ $user->id }}">
                                                        {{ __('Created.') }}
                                                    </x-action-message>
                                                </div>
                                                <flux:textarea
                                                    wire:model="sftpPublicKey.{{ $user->id }}"
                                                    :label="__('SSH public key (optional)')"
                                                    :placeholder="__('ssh-ed25519 AAAA...')"
                                                    rows="2"
                                                    class="font-mono text-xs"
                                                />
                                            </form>
                                        @endif
                                    </div>
                                @endif

                                {{-- Roles on other services --}}
                                @foreach ($this->servicesFor($user) as $serviceKey => $service)
                                    <livewire:pages::admin.service-access
                                        lazy
                                        wire:key="service-{{ $serviceKey }}-{{ $user->id }}-{{ $user->hasVerifiedEmail() ? 'verified' : 'unverified' }}"
                                        :user="$user"
                                        :service-key="$serviceKey"
                                    />
                                @endforeach

                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endif
            @endforeach
        </flux:table.rows>
    </flux:table>

</div>
