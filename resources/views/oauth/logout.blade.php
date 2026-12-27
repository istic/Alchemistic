<x-layouts::auth :title="__('Log out')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('Log out?')"
            :description="__('You\'re logged in as :email. Logging out here also means logging in again for apps that use this account.', ['email' => auth()->user()->email])"
        />

        <form method="POST" action="{{ route('oidc.logout.confirm', absolute: false) }}">
            @csrf
            @foreach ($fields as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <flux:button variant="primary" type="submit" class="w-full">{{ __('Log out') }}</flux:button>
        </form>
        <flux:link :href="route('dashboard')" class="text-center text-sm">{{ __('Stay logged in') }}</flux:link>
    </div>
</x-layouts::auth>
