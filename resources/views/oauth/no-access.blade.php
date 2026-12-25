<x-layouts::auth :title="__('No access')">
    <div class="flex flex-col gap-6">
        <x-auth-header
            :title="__('You don\'t have access to :service', ['service' => $clientName])"
            :description="__('You\'re logged in as :email, but this account hasn\'t been given access. If you think it should have, contact support.', ['email' => auth()->user()->email])"
        />

        <flux:button variant="primary" :href="route('dashboard')" class="w-full">{{ __('Go to your dashboard') }}</flux:button>
        <flux:link href="mailto:support@istic.net" class="text-center text-sm">{{ __('Contact support') }}</flux:link>
    </div>
</x-layouts::auth>
