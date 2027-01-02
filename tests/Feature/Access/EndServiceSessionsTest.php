<?php

use App\Models\Permission;
use App\Models\User;
use App\Services\Access\ServiceRequestFailed;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use Tests\Fakes\FakeService;

beforeEach(function () {
    $this->service = FakeService::install();
    $this->adminPermission = Permission::query()->firstOrCreate(['name' => 'admin'], ['label' => 'Admin']);
    $this->permission = Permission::query()->create(['name' => 'fake', 'label' => 'Uses the fake']);
    $admin = User::factory()->create();
    $admin->permissions()->attach($this->adminPermission);
    $this->actingAs($admin);
    $this->person = User::factory()->create();

    $this->toggle = fn (Permission $permission) => Livewire::test('pages::admin.users')
        ->call('togglePermission', $this->person->id, $permission->id)
        ->assertSuccessful();
});

test('losing a permission signs the person out of its service', function () {
    $this->person->permissions()->attach($this->permission);
    $this->service->held[$this->person->id] = ['1' => 'editor'];

    ($this->toggle)($this->permission);

    expect($this->service->ended)->toBe([$this->person->id])
        ->and($this->service->held[$this->person->id])->toBe([1 => 'editor']);
});

test('gaining a permission signs nobody out', function () {
    ($this->toggle)($this->permission);

    expect($this->service->ended)->toBe([])
        ->and($this->person->permissions()->count())->toBe(1);
});

test('an admin who loses the permission stays signed in', function () {
    $this->person->permissions()->attach([$this->permission->id, $this->adminPermission->id]);

    ($this->toggle)($this->permission);

    expect($this->service->ended)->toBe([]);
});

test('someone who loses admin is signed out if nothing else gives access', function () {
    $this->person->permissions()->attach($this->adminPermission);

    ($this->toggle)($this->adminPermission);

    expect($this->service->ended)->toBe([$this->person->id]);
});

test('the permission is removed even if the service cannot be reached', function () {
    $this->person->permissions()->attach($this->permission);
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');

    $page = Livewire::test('pages::admin.users')
        ->call('selectUser', $this->person->id)
        ->call('togglePermission', $this->person->id, $this->permission->id)
        ->assertSee('They may still be signed in. Could not reach Fake.');

    expect($this->person->permissions()->count())->toBe(0);

    $page->call('togglePermission', $this->person->id, $this->permission->id)
        ->assertDontSee('They may still be signed in.');
});

test('deleting an account signs the person out', function () {
    $this->person->permissions()->attach($this->permission);

    $this->person->delete();

    expect($this->service->ended)->toBe([$this->person->id]);
    $this->assertModelMissing($this->person);
});

test('an account can be deleted when the service cannot be reached', function () {
    Exceptions::fake();
    $this->person->permissions()->attach($this->permission);
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');

    $this->person->delete();

    $this->assertModelMissing($this->person);
    Exceptions::assertReported(ServiceRequestFailed::class);
});
