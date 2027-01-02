<x-layouts::app :title="__('Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <x-slot:header>
            {{ __('Dashboard') }}
        </x-slot:header>
        <heading class="text-2xl font-semibold tracking-tight">
            {{ __('Istic Hosting Dashboard') }}
        </heading>

        <p class="mt-4">Welcome to the Istic Hosting Dashboard. From here you can manage your hosting services, view analytics, and access support resources. Use the navigation menu to explore the various features and tools available to you.</p>
        <p class="mt-2">Here you will find quick access to the services you have permission to use. If you do not see a service you expect, please <a href="mailto:support@istic.net?subject=Missing%20Service">contact support</a> for assistance.</p>
        <div class="grid auto-rows-min gap-4 md:grid-cols-3">
            @if (Auth::user()->hasPermission('sftp_access'))
            <a class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700" href="{{ route('sftp.password') }}" wire:navigate>
                <flux:icon name="server" class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
                <p class="absolute inset-0 flex items-center justify-center text-lg font-medium">SFTP</p>
            </a>
            @endif
            @if (Auth::user()->hasPermission('helpdesk'))
            <a class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700" href="https://help.istic.systems">
                <flux:icon name="lifebuoy" class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
                <p class="absolute inset-0 flex items-center justify-center text-lg font-medium">Helpdesk</p>
            </a>
            @endif
            @if (Auth::user()->hasPermission('ludoistic'))
            <a class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700" href="{{ config('services.ludoistic.login_url') }}">
                <flux:icon name="book-open" class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
                <p class="absolute inset-0 flex items-center justify-center text-lg font-medium">Ludoistic</p>
            </a>
            @endif
            <a class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700" href="https://analytics.istic.systems">
                <flux:icon name="chart-bar" class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
                <p class="absolute inset-0 flex items-center justify-center text-lg font-medium">Web Analytics</p>
            </a>
            <a class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700" href="https://signoz.svc.istic.systems/">
                <flux:icon name="clock" class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
                <p class="absolute inset-0 flex items-center justify-center text-lg font-medium">Telemetry</p>
            </a>

        </div>
    </div>
</x-layouts::app>
