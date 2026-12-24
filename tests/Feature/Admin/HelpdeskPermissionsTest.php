<?php

use App\Models\Permission;
use Database\Seeders\PermissionSeeder;

test('the seeder adds each helpdesk permission exactly once', function (string $name, string $label) {
    $this->seed(PermissionSeeder::class);
    $this->seed(PermissionSeeder::class);

    $permissions = Permission::query()->where('name', $name)->get();

    expect($permissions)->toHaveCount(1)
        ->and($permissions->first()->label)->toBe($label);
})->with([
    'helpdesk admin' => ['helpdesk_admin', 'Helpdesk Admin'],
    'general inbox' => ['helpdesk_istic', 'Helpdesk: General inbox'],
    'bloom' => ['helpdesk_bloom', 'Helpdesk: Bloom'],
    'alchemistic' => ['helpdesk_alchemistic', 'Helpdesk: Alchemistic'],
    'death unto darkness' => ['helpdesk_dud', 'Helpdesk: Death Unto Darkness'],
]);
