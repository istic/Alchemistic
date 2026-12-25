<?php

namespace App\Console\Commands;

use App\Actions\OAuth\UpdateOauthClient;
use App\Models\Permission;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;

class ConfigureOauthClient extends Command
{
    protected $signature = 'oauth:client
        {client : Client ID}
        {--add-redirect=* : Return address to accept, starting with https://}
        {--remove-redirect=* : Return address to stop accepting}
        {--permission= : Permission people need to sign in, or "none" to let everyone in}';

    protected $description = 'Show or change the return addresses and required permission of an OAuth client';

    public function handle(UpdateOauthClient $updateOauthClient): int
    {
        $client = Passport::client()->newQuery()->find($this->argument('client'));

        if (! $client) {
            $this->error("Client [{$this->argument('client')}] not found.");

            return self::FAILURE;
        }

        $isChanging = $this->option('add-redirect') || $this->option('remove-redirect') || $this->option('permission') !== null;

        if ($isChanging && ! $this->change($client, $updateOauthClient)) {
            return self::FAILURE;
        }

        $this->info($client->name);
        $this->line('Permission needed: '.($client->required_permission ?? 'none'));
        $this->line('Return addresses:');
        foreach ($client->redirect_uris as $address) {
            $this->line("  {$address}");
        }

        return self::SUCCESS;
    }

    private function change(Client $client, UpdateOauthClient $updateOauthClient): bool
    {
        foreach (array_diff($this->option('remove-redirect'), $client->redirect_uris) as $address) {
            $this->error("The client does not have the return address [{$address}].");

            return false;
        }

        $permission = $this->option('permission') ?? $client->required_permission;

        try {
            $updateOauthClient->update(
                $client,
                array_diff([...$client->redirect_uris, ...$this->option('add-redirect')], $this->option('remove-redirect')),
                $permission === 'none' ? null : $permission,
            );
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->error($message);
            }

            if ($exception->validator->errors()->has('required_permission')) {
                $this->line('Available: '.Permission::query()->orderBy('name')->pluck('name')->join(', '));
            }

            return false;
        }

        return true;
    }
}
