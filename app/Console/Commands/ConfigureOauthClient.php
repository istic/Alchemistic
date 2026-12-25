<?php

namespace App\Console\Commands;

use App\Models\Permission;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

class ConfigureOauthClient extends Command
{
    protected $signature = 'oauth:client
        {client : Client ID}
        {--add-redirect=* : Return address to accept, starting with https://}
        {--remove-redirect=* : Return address to stop accepting}
        {--permission= : Permission people need to sign in, or "none" to let everyone in}';

    protected $description = 'Show or change the return addresses and required permission of an OAuth client';

    public function handle(): int
    {
        $client = Passport::client()->newQuery()->find($this->argument('client'));

        if (! $client) {
            $this->error("Client [{$this->argument('client')}] not found.");

            return self::FAILURE;
        }

        $permission = $this->option('permission');

        if ($permission !== null && $permission !== 'none' && ! Permission::query()->where('name', $permission)->exists()) {
            $available = Permission::query()->orderBy('name')->pluck('name')->join(', ');
            $this->error("Permission [{$permission}] not found. Available: {$available}");

            return self::FAILURE;
        }

        foreach ($this->option('add-redirect') as $address) {
            if (! Str::isUrl($address, ['https'])) {
                $this->error("[{$address}] is not an https:// address.");

                return self::FAILURE;
            }
        }

        foreach (array_diff($this->option('remove-redirect'), $client->redirect_uris) as $address) {
            $this->error("The client does not have the return address [{$address}].");

            return self::FAILURE;
        }

        $addresses = array_diff([...$client->redirect_uris, ...$this->option('add-redirect')], $this->option('remove-redirect'));
        $client->redirect_uris = array_values(array_unique($addresses));

        if ($permission !== null) {
            $client->required_permission = $permission === 'none' ? null : $permission;
        }

        $client->save();

        $this->info($client->name);
        $this->line('Permission needed: '.($client->required_permission ?? 'none'));
        $this->line('Return addresses:');
        foreach ($client->redirect_uris as $address) {
            $this->line("  {$address}");
        }

        return self::SUCCESS;
    }
}
