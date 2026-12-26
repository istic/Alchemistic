<x-layouts::auth :title="__('Logged out')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('You are logged out')" :description="__('You can close this page.')" />

        <flux:button :href="route('login')" class="w-full">{{ __('Log in again') }}</flux:button>
    </div>
</x-layouts::auth>
