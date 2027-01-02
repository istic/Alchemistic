<?php

use App\Models\Permission;
use App\Models\User;
use App\Services\Access\ServiceRequestFailed;
use Livewire\Livewire;
use Tests\Fakes\FakeService;

beforeEach(function () {
    $this->service = FakeService::install();
    $this->adminPermission = Permission::query()->firstOrCreate(['name' => 'admin'], ['label' => 'Admin']);
    $this->admin = User::factory()->create();
    $this->admin->permissions()->attach($this->adminPermission);
    $this->actingAs($this->admin);

    $this->person = User::factory()->create();
    $this->person->permissions()->attach(Permission::query()->create(['name' => 'fake', 'label' => 'Uses the fake']));

    $this->openPanel = fn () => Livewire::test('pages::admin.service-access', ['user' => $this->person, 'serviceKey' => 'fake']);
});

test('an admin sees and changes roles', function () {
    $this->service->held[$this->person->id] = ['1' => 'viewer'];

    ($this->openPanel)()
        ->assertSee('One')
        ->assertSet('roles', [1 => 'viewer', 2 => ''])
        ->call('setRole', '2', 'editor')
        ->call('setRole', '1', '')
        ->assertSet('error', '');

    expect($this->service->held[$this->person->id])->toBe([2 => 'editor']);
});

test('a refused change shows why and keeps the old role', function () {
    $this->service->held[$this->person->id] = ['1' => 'viewer'];
    $page = ($this->openPanel)();

    $page->call('setRole', '9', 'editor')
        ->assertSee('That choice is not available.')
        ->assertSet('roles.1', 'viewer')
        ->call('setRole', '1', 'editor')
        ->assertDontSee('That choice is not available.');
});

test('a change whose reply was lost shows the role the service now has', function () {
    $page = ($this->openPanel)();
    $this->service->lostReply = new ServiceRequestFailed('Could not reach Fake.');

    $page->call('setRole', '1', 'editor')
        ->assertSee('Could not reach Fake.')
        ->assertSet('roles.1', 'editor')
        ->call('setRole', '1', '')
        ->assertDontSee('Could not reach Fake.');

    expect($this->service->held[$this->person->id])->toBe([]);
});

test('roles are hidden when a change fails and they cannot be read again', function () {
    $page = ($this->openPanel)();
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');

    $page->call('setRole', '1', 'editor')
        ->assertSee('Could not reach Fake.')
        ->assertDontSee('No access');
});

test('roles are not shown when the service cannot be reached', function () {
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');

    ($this->openPanel)()
        ->assertSee('Could not reach Fake.')
        ->assertDontSee('No access');
});

test('a role we do not list is shown as it is', function () {
    $this->service->held[$this->person->id] = ['1' => 'shop_manager'];

    ($this->openPanel)()
        ->assertSeeHtml('value="shop_manager"')
        ->call('setRole', '2', 'viewer')
        ->assertSet('roles.1', 'shop_manager');

    expect($this->service->held[$this->person->id])->toBe([1 => 'shop_manager', 2 => 'viewer']);
});

test('only roles and resources the service has can be set', function (string $resource, string $role) {
    $this->service->held[$this->person->id] = ['1' => 'viewer'];

    ($this->openPanel)()
        ->call('setRole', $resource, $role)
        ->assertSet('error', 'That choice is not available.')
        ->assertSet('roles', [1 => 'viewer', 2 => '']);

    expect($this->service->held[$this->person->id])->toBe([1 => 'viewer']);
})->with([
    'unknown role' => ['1', 'owner'],
    'unknown resource' => ['9', 'editor'],
]);

test('someone who stops being an admin cannot change roles', function () {
    $page = ($this->openPanel)();
    $this->admin->permissions()->detach($this->adminPermission);
    $this->actingAs($this->admin->fresh());

    $page->call('setRole', '1', 'editor')->assertForbidden();

    expect($this->service->held)->toBe([]);
});

test('an unknown service is not found', function () {
    Livewire::test('pages::admin.service-access', ['user' => $this->person, 'serviceKey' => 'other'])->assertNotFound();
});

test('roles are read again once an address is verified', function () {
    Livewire::withoutLazyLoading();
    $this->person->forceFill(['email_verified_at' => null])->save();
    $page = Livewire::test('pages::admin.users')->call('selectUser', $this->person->id)->assertDontSeeHtml('value="shop_manager"');
    $this->service->held[$this->person->id] = ['1' => 'shop_manager'];

    Livewire::withoutLazyLoading();
    $page->call('markEmailAsVerified', $this->person->id)->assertSeeHtml('value="shop_manager"');
});

test('the users page shows roles to set for people who can use the service', function () {
    Livewire::withoutLazyLoading();
    $outsider = User::factory()->create();

    Livewire::test('pages::admin.users')
        ->call('selectUser', $this->person->id)
        ->assertSeeLivewire('pages::admin.service-access')
        ->call('selectUser', $outsider->id)
        ->assertDontSeeLivewire('pages::admin.service-access');
});
