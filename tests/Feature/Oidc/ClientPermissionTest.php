<?php

use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Client;
use Laravel\Passport\ClientRepository;
use Laravel\Passport\Passport;

function ludoisticClient(?string $permission = 'ludoistic'): Client
{
    $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Ludoistic', ['https://ludoistic.test/callback']);
    $client->forceFill(['required_permission' => $permission])->save();

    return $client;
}

/** @param  array<string, string>  $extra */
function signInTo(Client $client, array $extra = []): TestResponse
{
    return test()->get('/oauth/authorize?'.http_build_query($extra + [
        'client_id' => $client->getKey(),
        'redirect_uri' => 'https://ludoistic.test/callback',
        'response_type' => 'code',
        'scope' => 'openid',
        'state' => 'xyz',
        'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', Str::random(128), true)), '+/', '-_'), '='),
        'code_challenge_method' => 'S256',
    ]));
}

function personWith(string ...$permissions): User
{
    $user = User::factory()->create();
    foreach ($permissions as $name) {
        $user->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
    }

    return $user;
}

test('people without the permission are told so and get no code', function (array $extra) {
    $this->actingAs(personWith('helpdesk'));
    $response = signInTo(ludoisticClient(), $extra);

    $response->assertForbidden()->assertSee('Ludoistic')->assertSee('have access')->assertSee(route('dashboard'));
    expect($response->headers->get('Location'))->toBeNull()
        ->and(Passport::authCode()->newQuery()->count())->toBe(0);
})->with([
    'plain' => [[]],
    'silent' => [['prompt' => 'none']],
]);

test('people with the permission, and admins, are signed in', function (string $permission) {
    $this->actingAs(personWith($permission));

    expect(signInTo(ludoisticClient())->assertRedirect()->headers->get('Location'))
        ->toStartWith('https://ludoistic.test/callback?code=');
})->with(['ludoistic', 'admin']);

test('a client that needs no permission lets everyone in', function () {
    $this->actingAs(personWith());

    signInTo(ludoisticClient(null))->assertRedirect();
});

test('leaving the client out of the address does not get round the check', function () {
    $this->actingAs(personWith());
    $client = ludoisticClient();

    $this->withServerVariables(['PHP_AUTH_USER' => $client->getKey(), 'PHP_AUTH_PW' => 'x']);
    signInTo($client, ['client_id' => '']);

    expect(Passport::authCode()->newQuery()->count())->toBe(0);
});

test('guests are asked to log in first', function () {
    signInTo(ludoisticClient())->assertRedirect(route('login'));
});

test('the ludoistic permission exists without running the seeder', function () {
    expect(Permission::query()->where('name', 'ludoistic')->value('label'))->toBe('Ludoistic');
});
