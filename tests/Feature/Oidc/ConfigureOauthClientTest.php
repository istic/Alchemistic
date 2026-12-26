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

test('it changes nothing when given a mistake', function (array $options, string $message) {
    ($this->configure)($options + ['--add-redirect' => ['https://good.test/']])->expectsOutputToContain($message)->assertFailed();

    expect($this->client->refresh()->redirect_uris)->toBe(['https://one.test/callback'])
        ->and($this->client->required_permission)->toBeNull();
})->with([
    'blank permission' => [['--permission' => ''], 'or none'],
    'unknown permission' => [['--permission' => 'ludoisitc'], 'Permission [ludoisitc] not found.'],
    'not https' => [['--add-redirect' => ['http://two.test/']], '[http://two.test/] is not an https:// address.'],
    'not an address' => [['--add-redirect' => ['two.test']], '[two.test] is not an https:// address.'],
    'address it does not have' => [['--remove-redirect' => ['https://nope.test/']], '[https://nope.test/]'],
]);

test('it needs a client that exists', function () {
    $this->artisan('oauth:client', ['client' => 'nope'])->assertFailed();
    expect(Client::query()->count())->toBe(1);
});

test('it can always show a client', function () {
    $this->client->forceFill(['required_permission' => 'since_deleted'])->save();

    ($this->configure)([])->expectsOutputToContain('since_deleted')->assertSuccessful();
});
