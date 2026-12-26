<?php

use App\Actions\OAuth\UpdateOauthClient;
use App\Models\Permission;
use Illuminate\Validation\ValidationException;
use Laravel\Passport\ClientRepository;

beforeEach(function () {
    Permission::query()->firstOrCreate(['name' => 'ludoistic'], ['label' => 'Ludoistic']);
    $this->client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Ludoistic', ['http://localhost/callback']);
    $this->update = fn (array $addresses, ?string $permission) => app(UpdateOauthClient::class)->update($this->client, $addresses, $permission);
});

test('it saves the return addresses and permission it is given', function () {
    ($this->update)(['https://one.test/', 'https://two.test/', 'https://one.test/'], 'ludoistic');

    expect($this->client->refresh()->redirect_uris)->toBe(['https://one.test/', 'https://two.test/'])
        ->and($this->client->required_permission)->toBe('ludoistic');

    ($this->update)(['https://one.test/'], null);

    expect($this->client->refresh()->redirect_uris)->toBe(['https://one.test/'])
        ->and($this->client->required_permission)->toBeNull();
});

test('an address the client already has can stay, even if it could not be added now', function () {
    ($this->update)(['http://localhost/callback'], 'ludoistic');

    expect($this->client->refresh()->required_permission)->toBe('ludoistic');
});

test('it names the field that is wrong and saves nothing', function (array $addresses, ?string $permission, string $field) {
    expect(fn () => ($this->update)($addresses, $permission))
        ->toThrow(fn (ValidationException $exception) => expect(array_keys($exception->errors()))->toBe([$field]));

    expect($this->client->refresh()->redirect_uris)->toBe(['http://localhost/callback'])
        ->and($this->client->required_permission)->toBeNull();
})->with([
    'not https' => [['https://one.test/', 'http://two.test/'], 'ludoistic', 'redirect_uris.1'],
    'no addresses' => [[], 'ludoistic', 'redirect_uris'],
    'blank permission' => [['https://one.test/'], '', 'required_permission'],
    'unknown permission' => [['https://one.test/'], 'ludoisitc', 'required_permission'],
]);
