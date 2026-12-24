<?php

use App\Models\Permission;
use App\Models\User;
use Database\Seeders\PermissionSeeder;

test('the seeder adds one helpdesk permission exactly once', function () {
    $this->seed(PermissionSeeder::class);
    $this->seed(PermissionSeeder::class);

    expect(Permission::query()->where('name', 'like', 'helpdesk%')->pluck('label', 'name')->all())->toBe(['helpdesk' => 'Helpdesk']);
});

test('people with an old helpdesk permission get the new one', function () {
    Permission::query()->where('name', 'helpdesk')->delete();
    $permission = fn (string $name) => Permission::query()->firstOrCreate(['name' => $name], ['label' => $name]);
    [$admin, $agent, $other] = User::factory()->count(3)->create()->all();
    $admin->permissions()->attach([$permission('helpdesk_admin')->id, $permission('helpdesk_dud')->id, $permission('admin')->id]);
    $agent->permissions()->attach($permission('helpdesk_bloom'));
    $other->permissions()->attach($permission('sftp_access'));

    (require database_path('migrations/2026_12_24_000001_replace_helpdesk_permissions_with_one.php'))->up();

    expect($admin->permissions()->pluck('name')->all())->toEqualCanonicalizing(['admin', 'helpdesk'])
        ->and($agent->permissions()->pluck('name')->all())->toBe(['helpdesk'])
        ->and($other->permissions()->pluck('name')->all())->toBe(['sftp_access'])
        ->and(Permission::query()->whereIn('name', ['helpdesk_admin', 'helpdesk_dud', 'helpdesk_bloom'])->count())->toBe(0);
});
