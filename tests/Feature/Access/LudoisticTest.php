<?php

use App\Models\User;
use App\Services\Access\Ludoistic;
use App\Services\Access\ServiceRequestFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.ludoistic.api_url' => 'https://ludoistic.com/wp-json/alchemistic/v1',
        'services.ludoistic.api_secret' => 'test-secret',
    ]);
    Http::preventStrayRequests();
});

test('it lists sites with their addresses', function () {
    Http::fake(['https://ludoistic.com/wp-json/alchemistic/v1/sites' => Http::response([
        ['id' => 1, 'name' => 'Ludoistic', 'url' => 'https://ludoistic.com/'],
        ['id' => 3, 'name' => 'Chess', 'url' => 'https://ludoistic.com/chess/'],
    ])]);

    expect(app(Ludoistic::class)->resources())
        ->toBe([1 => 'Ludoistic (ludoistic.com)', 3 => 'Chess (ludoistic.com/chess)']);
    Http::assertSent(fn (Request $request) => $request->hasHeader('X-Alchemistic-Secret', 'test-secret'));
});

test('it remembers the list of sites for a minute, but not a failure to get it', function () {
    Http::fakeSequence()
        ->push('', 500)
        ->push([['id' => 1, 'name' => 'Ludoistic', 'url' => 'https://ludoistic.com/']])
        ->push([['id' => 1, 'name' => 'Renamed', 'url' => 'https://ludoistic.com/']]);
    $ludoistic = app(Ludoistic::class);

    expect(fn () => $ludoistic->resources())->toThrow(ServiceRequestFailed::class)
        ->and($ludoistic->resources())->toBe([1 => 'Ludoistic (ludoistic.com)'])
        ->and($ludoistic->resources())->toBe([1 => 'Ludoistic (ludoistic.com)']);

    $this->travel(61)->seconds();

    expect($ludoistic->resources())->toBe([1 => 'Renamed (ludoistic.com)']);
});

test('it reads roles, including ones it does not list', function () {
    Http::fake(['*' => Http::response(['roles' => ['3' => 'shop_manager']])]);
    $user = User::factory()->create(['email' => 'ada+1@example.test']);

    expect(app(Ludoistic::class)->rolesFor($user))->toBe([3 => 'shop_manager']);
    Http::assertSent(fn (Request $request) => $request->method() === 'GET'
        && str_contains($request->url(), "/users/{$user->id}/roles")
        && $request->data() === ['email' => 'ada+1@example.test']);
});

test('it sends what WordPress needs to create an account', function () {
    Http::fake(['*' => Http::response(['roles' => ['3' => 'editor']])]);
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'username' => 'ada', 'email' => 'ada@example.test']);

    app(Ludoistic::class)->setRole($user, '3', 'editor');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && str_ends_with($request->url(), "/users/{$user->id}/roles")
        && $request->data() === ['site' => 3, 'role' => 'editor', 'email' => 'ada@example.test', 'username' => 'ada', 'name' => 'Ada Lovelace']);
});

test('it removes a role', function () {
    Http::fake(['*' => Http::response(['roles' => []])]);

    app(Ludoistic::class)->setRole(User::factory()->create(), '3', null);

    Http::assertSent(fn (Request $request) => $request->data()['site'] === 3 && $request->data()['role'] === null);
});

test('it removes a role from someone with an unverified address, without using the address', function () {
    Http::fake(['*' => Http::response(['roles' => []])]);

    app(Ludoistic::class)->setRole(User::factory()->unverified()->create(), '3', null);

    Http::assertSent(fn (Request $request) => $request->data() === ['site' => 3, 'role' => null]);
});

test('it ends sessions', function () {
    Http::fake(['*' => Http::response(['ended' => true])]);
    $user = User::factory()->create();

    app(Ludoistic::class)->endSessions($user);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), "/users/{$user->id}/logout"));
});

test('an unverified address is never used to find or create an account', function () {
    Http::fake(['*' => Http::response(['roles' => []])]);
    $user = User::factory()->unverified()->create();

    expect(app(Ludoistic::class)->rolesFor($user))->toBe([]);
    Http::assertSent(fn (Request $request) => ! str_contains($request->url(), 'email'));

    expect(fn () => app(Ludoistic::class)->setRole($user, '3', 'editor'))
        ->toThrow(ServiceRequestFailed::class, 'Their email address needs to be verified first.');
    Http::assertSentCount(1);
});

test('an answer that is not ours counts as a failure', function (Closure $response) {
    Http::fake(['*' => $response]);

    expect(fn () => app(Ludoistic::class)->rolesFor(User::factory()->create()))
        ->toThrow(ServiceRequestFailed::class, 'Could not reach Ludoistic.');
})->with([
    'a web page' => [fn () => Http::response('<html>Maintenance</html>')],
    'some other JSON' => [fn () => Http::response(['status' => 'ok'])],
    'a server error' => [fn () => Http::response('', 500)],
    'a page that is not there' => [fn () => Http::response('<html>Not found</html>', 404)],
    'a missing plugin' => [fn () => Http::response(['code' => 'rest_no_route', 'message' => 'No route was found.'], 404)],
    'no connection' => [fn () => throw new ConnectionException('timed out')],
]);

test('a role counts as set only if WordPress says it now has it', function () {
    Http::fake(['*' => Http::response(['roles' => ['3' => 'author']])]);

    expect(fn () => app(Ludoistic::class)->setRole(User::factory()->create(), '3', 'editor'))->toThrow(ServiceRequestFailed::class)
        ->and(fn () => app(Ludoistic::class)->setRole(User::factory()->create(), '3', null))->toThrow(ServiceRequestFailed::class);
});

test('it does not follow redirects, which would turn a change into a read', function () {
    Http::fakeSequence()
        ->push('', 301, ['Location' => 'https://www.ludoistic.com/wp-json/alchemistic/v1/users/1/roles'])
        ->push(['roles' => ['3' => 'editor']]);

    expect(fn () => app(Ludoistic::class)->setRole(User::factory()->create(), '3', 'editor'))->toThrow(ServiceRequestFailed::class);
});

test('it passes on why WordPress refused', function () {
    Http::fake(['*' => Http::response(['code' => 'alchemistic_conflict', 'message' => 'That account belongs to someone else.'], 409)]);

    expect(fn () => app(Ludoistic::class)->setRole(User::factory()->create(), '3', 'editor'))
        ->toThrow(ServiceRequestFailed::class, 'That account belongs to someone else.');
});
