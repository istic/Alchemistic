<?php

use App\Models\User;
use App\Services\Oidc\IdTokenBuilder;
use Laravel\Passport\ClientRepository;

beforeEach(function () {
    $this->client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('Ludoistic', ['https://ludoistic.test/callback']);
    $this->user = User::factory()->create();
    $this->hint = app(IdTokenBuilder::class)->build($this->user, $this->client->getKey());
    $this->logoutUrl = fn (array $query = []): string => '/oauth/logout?'.http_build_query($query + [
        'id_token_hint' => $this->hint,
        'post_logout_redirect_uri' => 'https://ludoistic.test/bye?site=3',
        'state' => 'xyz',
    ]);
});

test('it logs the person out and returns them to the app', function () {
    $this->actingAs($this->user)->get(($this->logoutUrl)())->assertRedirect('https://ludoistic.test/bye?site=3&state=xyz');

    $this->assertGuest();
});

test('an old login token still works', function () {
    $this->travel(3)->months();

    $this->actingAs($this->user)->get(($this->logoutUrl)())->assertRedirect();

    $this->assertGuest();
});

test('someone already logged out is still returned to the app', function () {
    $this->get(($this->logoutUrl)())->assertRedirect('https://ludoistic.test/bye?site=3&state=xyz');
});

test('it asks first when it cannot tell the request is for this person', function (Closure $hint) {
    $this->actingAs($this->user)->get(($this->logoutUrl)(['id_token_hint' => $hint->call($this)]))
        ->assertOk()->assertSee('Log out?');

    $this->assertAuthenticatedAs($this->user);
})->with([
    'no token' => [fn () => null],
    'not a token' => [fn () => 'nonsense'],
    'a list' => [fn () => ['nonsense']],
    'a changed token' => [fn () => substr($this->hint, 0, strrpos($this->hint, '.')).'.'.rtrim(strtr(base64_encode('forged'), '+/', '-_'), '=')],
    'a token for someone else' => [fn () => app(IdTokenBuilder::class)->build(User::factory()->create(), $this->client->getKey())],
]);

test('it logs out once the person confirms', function () {
    $this->actingAs($this->user)->post('/oauth/logout', [
        'client_id' => $this->client->getKey(),
        'post_logout_redirect_uri' => 'https://ludoistic.test/bye',
    ])->assertRedirect('https://ludoistic.test/bye');

    $this->assertGuest();
});

test('it only returns people to a domain the app has registered', function (mixed $address) {
    $this->actingAs($this->user)->get(($this->logoutUrl)(['post_logout_redirect_uri' => $address]))
        ->assertOk()->assertSee('You are logged out');

    $this->assertGuest();
})->with([
    'none' => [null],
    'a list' => [['https://ludoistic.test/']],
    'another domain' => ['https://evil.test/'],
    'a lookalike' => ['https://ludoistic.test.evil.test/'],
    'a username trick' => ['https://ludoistic.test@evil.test/'],
    'a backslash trick' => ['https://evil.test\\@ludoistic.test/'],
    'another port' => ['https://ludoistic.test:8443/'],
    'not https' => ['http://ludoistic.test/'],
    'a script' => ['javascript://ludoistic.test/%0aalert(1)'],
    'no scheme' => ['//ludoistic.test/'],
]);

test('it does not return people to an app that has been revoked', function () {
    $this->client->forceFill(['revoked' => true])->save();

    $this->actingAs($this->user)->get(($this->logoutUrl)())->assertOk()->assertSee('You are logged out');
});

test('another site cannot confirm for them', function () {
    $this->app['env'] = 'local';

    $this->actingAs($this->user)->post('/oauth/logout')->assertStatus(419);

    $this->assertAuthenticatedAs($this->user);
});

test('apps can still ask for tokens without a form token', function () {
    $this->app['env'] = 'local';

    expect($this->post('/oauth/token')->status())->not->toBe(419);
});

test('an app can name itself when it has no login token', function () {
    $this->get(($this->logoutUrl)(['id_token_hint' => null, 'client_id' => $this->client->getKey()]))
        ->assertRedirect('https://ludoistic.test/bye?site=3&state=xyz');
});

test('it does not return people to an app it does not know', function (string $clientId) {
    $this->get(($this->logoutUrl)(['id_token_hint' => null, 'client_id' => $clientId]))
        ->assertOk()->assertSee('You are logged out');
})->with(['not an id' => 'nonsense', 'an unknown id' => '01a2b2bd-0000-7000-8000-000000000000']);

test('it refuses a login token from a different app', function () {
    $this->actingAs($this->user)->get(($this->logoutUrl)(['client_id' => '01a2b2bd-0000-7000-8000-000000000000']))
        ->assertBadRequest();

    $this->assertAuthenticatedAs($this->user);
});
