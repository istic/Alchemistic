<?php

use App\Models\Permission;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;

beforeEach(function () {
    Permission::query()->firstOrCreate(['name' => 'ludoistic'], ['label' => 'Ludoistic']);
    $this->client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Ludoistic', ['https://one.test/callback']);
    $this->configure = fn (array $options) => $this->artisan('oauth:client', ['client' => $this->client->getKey()] + $options);
});

test('it adds and removes return addresses without repeating them', function () {
    ($this->configure)(['--add-redirect' => ['https://two.test/a.php?action=x', 'https://one.test/callback']])
        ->expectsOutputToContain('https://two.test/a.php?action=x')->assertSuccessful();
    expect($this->client->refresh()->redirect_uris)->toBe(['https://one.test/callback', 'https://two.test/a.php?action=x']);

    ($this->configure)(['--remove-redirect' => ['https://one.test/callback']])->assertSuccessful();
    expect($this->client->refresh()->redirect_uris)->toBe(['https://two.test/a.php?action=x']);
});

test('it sets and clears the permission people need', function () {
    ($this->configure)(['--permission' => 'ludoistic'])->assertSuccessful();
    expect($this->client->refresh()->required_permission)->toBe('ludoistic');

    ($this->configure)([])->expectsOutputToContain('ludoistic')->assertSuccessful();
    expect($this->client->refresh()->required_permission)->toBe('ludoistic');

    ($this->configure)(['--permission' => 'none'])->assertSuccessful();
    expect($this->client->refresh()->required_permission)->toBeNull();
});

test('it changes nothing when given a mistake', function (array $options) {
    ($this->configure)($options + ['--add-redirect' => ['https://good.test/']])->assertFailed();

    expect($this->client->refresh()->redirect_uris)->toBe(['https://one.test/callback'])
        ->and($this->client->required_permission)->toBeNull();
})->with([
    'unknown permission' => [['--permission' => 'ludoisitc']],
    'not https' => [['--add-redirect' => ['http://two.test/']]],
    'not an address' => [['--add-redirect' => ['two.test']]],
    'address it does not have' => [['--remove-redirect' => ['https://nope.test/']]],
]);

test('it needs a client that exists', function () {
    $this->artisan('oauth:client', ['client' => 'nope'])->assertFailed();
    expect(Client::query()->count())->toBe(1);
});
