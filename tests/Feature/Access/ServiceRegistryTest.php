<?php

use App\Models\Permission;
use App\Models\User;
use App\Services\Access\Ludoistic;
use App\Services\Access\ServiceRegistry;
use Tests\Fakes\FakeService;

test('a service is available to people with its permission and to admins', function (array $permissions, array $services) {
    FakeService::install();
    $user = User::factory()->create();

    foreach ($permissions as $name) {
        $user->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]));
    }

    expect(app(ServiceRegistry::class)->availableTo($user)->keys()->all())->toBe($services);
})->with([
    'its permission' => [['fake'], ['fake']],
    'admin' => [['admin'], ['fake']],
    'another permission' => [['sftp_access'], []],
    'none' => [[], []],
]);

test('a service without its secret is left out', function (?string $secret, array $services) {
    config(['access.services' => [Ludoistic::class], 'services.ludoistic.api_secret' => $secret]);

    expect(app(ServiceRegistry::class)->all()->keys()->all())->toBe($services);
})->with([
    'not set' => [null, []],
    'empty' => ['', []],
    'set' => ['test-secret', ['ludoistic']],
]);
