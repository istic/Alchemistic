<?php

use App\Actions\Invitations\AcceptInvitation;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::auth')] #[Title('Accept your invitation')] class extends Component
{
    use PasswordValidationRules, ProfileValidationRules;

    #[Locked]
    public string $token = '';

    public string $name = '';

    public string $username = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
    }

    #[Computed]
    public function invitation(): ?Invitation
    {
        return Invitation::findUsable($this->token);
    }

    #[Computed]
    public function emailIsTaken(): bool
    {
        return User::query()->where('email', $this->invitation?->email)->exists();
    }

    public function accept(AcceptInvitation $acceptInvitation): void
    {
        if ($this->invitation === null || $this->emailIsTaken) {
            return;
        }

        $this->username = Str::lower(trim($this->username));

        $validated = $this->validate([
            'name' => $this->nameRules(),
            'username' => ['required', ...$this->usernameRules()],
            'password' => $this->passwordRules(),
        ], $this->usernameMessages());

        $user = $acceptInvitation->accept($this->token, $validated);

        if ($user === null) {
            unset($this->invitation);

            return;
        }

        Auth::login($user);
        Session::regenerate();

        $this->redirectIntended(default: route('dashboard', absolute: false));
    }
}; ?>

<div class="flex flex-col gap-6">
    @if ($this->invitation === null)
        <x-auth-header
            :title="__('This invitation no longer works')"
            :description="__('It may have expired, been withdrawn or already been used. Ask whoever invited you to send a new one.')"
        />

        <flux:button :href="route('login')" variant="primary" class="w-full">{{ __('Log in') }}</flux:button>
    @elseif ($this->emailIsTaken)
        <x-auth-header
            :title="__('You already have an account')"
            :description="__('There is already an account for :email.', ['email' => $this->invitation->email])"
        />

        <flux:button :href="route('login')" variant="primary" class="w-full">{{ __('Log in') }}</flux:button>
    @else
        <x-auth-header
            :title="__('Create your account')"
            :description="__('You will log in as :email', ['email' => $this->invitation->email])"
        />

        <form wire:submit="accept" class="flex flex-col gap-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <flux:input
                wire:model="username"
                :label="__('Username')"
                :description="__('Letters, numbers, dots, dashes and underscores.')"
                type="text"
                required
                maxlength="32"
                autocapitalize="none"
                autocomplete="username"
            />

            <flux:input
                wire:model="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                viewable
            />

            <flux:input
                wire:model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                viewable
            />

            <flux:button type="submit" variant="primary" class="w-full" data-test="accept-invitation-button">
                {{ __('Create account') }}
            </flux:button>
        </form>
    @endif
</div>
