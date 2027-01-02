<?php

use App\Actions\Access\ApplyPendingServiceRoles;
use App\Actions\Invitations\AcceptInvitation;
use App\Models\Invitation;
use App\Models\PendingServiceRole;
use App\Models\Permission;
use App\Models\User;
use App\Services\Access\ServiceRequestFailed;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use Tests\Fakes\FakeService;

beforeEach(function () {
    $this->withoutDefer();
    $this->service = FakeService::install();
    $this->invitation = Invitation::factory()->create();
    $this->invitation->permissions()->attach(Permission::query()->create(['name' => 'fake', 'label' => 'Uses the fake']));
    $this->waiting = PendingServiceRole::factory()->for($this->invitation)->create();

    $this->accept = fn (): User => app(AcceptInvitation::class)->accept($this->invitation->issueToken(), [
        'name' => 'Ada Lovelace',
        'username' => 'ada',
        'password' => 'a-good-password',
    ]);

    $this->openPanel = function (User $user) {
        $admin = User::factory()->create();
        $admin->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'admin'], ['label' => 'Admin']));
        $this->actingAs($admin);

        return Livewire::test('pages::admin.service-access', ['user' => $user, 'serviceKey' => 'fake']);
    };
});

test('accepting an invitation gives the roles that came with it', function () {
    $user = ($this->accept)();

    expect($this->service->held[$user->id])->toBe([1 => 'editor']);
    $this->assertDatabaseCount('pending_service_roles', 0);
});

test('an account is still created when the service cannot be reached', function () {
    Exceptions::fake();
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');

    $user = ($this->accept)();

    $this->assertModelExists($user);
    expect($this->waiting->fresh())
        ->user_id->toBe($user->id)
        ->invitation_id->toBeNull();
    Exceptions::assertReported(ServiceRequestFailed::class);
});

test('one failed role does not stop the others', function () {
    $missing = PendingServiceRole::factory()->for($this->invitation)->create(['resource_id' => '9']);
    $this->waiting->update(['resource_id' => '2']);

    $user = ($this->accept)();

    expect($this->service->held[$user->id])->toBe([2 => 'editor'])
        ->and(PendingServiceRole::query()->pluck('id')->all())->toBe([$missing->id]);
});

test('roles for a service that is no longer set up are left waiting', function () {
    $this->waiting->update(['service' => 'gone']);

    ($this->accept)();

    $this->assertModelExists($this->waiting);
});

test('an admin can try again', function () {
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');
    $user = ($this->accept)();

    $page = ($this->openPanel)($user)
        ->assertSee('Waiting')
        ->assertSee('One')
        ->call('retryPending')
        ->assertSee('Could not reach Fake.')
        ->assertSee('Waiting');

    $this->service->failure = null;

    $page->call('retryPending')
        ->assertDontSee('Could not reach Fake.')
        ->assertDontSee('Waiting')
        ->assertSet('roles', [1 => 'editor', 2 => '']);
    $this->assertDatabaseCount('pending_service_roles', 0);
});

test('an admin can discard a waiting role, but only from the person it belongs to', function () {
    $waiting = PendingServiceRole::factory()->for($user = User::factory()->create())->create();
    $someoneElses = PendingServiceRole::factory()->for(User::factory()->create())->create();

    ($this->openPanel)($user)->call('discardPending', $waiting->id)->assertDontSee('Waiting');
    ($this->openPanel)($user)->call('discardPending', $someoneElses->id)->assertNotFound();

    $this->assertModelMissing($waiting);
    $this->assertModelExists($someoneElses);
});

test('setting a role by hand replaces the waiting one', function () {
    $user = User::factory()->create();
    PendingServiceRole::factory()->for($user)->create();

    ($this->openPanel)($user)->call('setRole', '1', 'viewer')->assertDontSee('Waiting');
    app(ApplyPendingServiceRoles::class)->apply($user);

    expect($this->service->held[$user->id])->toBe([1 => 'viewer']);
});

test('rescinding an invitation removes its waiting roles', function () {
    $this->invitation->delete();

    $this->assertDatabaseCount('pending_service_roles', 0);
});

test('roles are only given for services the person can use', function () {
    $user = User::factory()->create();
    $waiting = PendingServiceRole::factory()->for($user)->create();

    app(ApplyPendingServiceRoles::class)->apply($user);

    expect($this->service->held)->toBe([]);
    $this->assertModelExists($waiting);
});

test('trying again in one service leaves the others alone', function () {
    $user = User::factory()->create();
    $user->permissions()->attach(Permission::query()->where('name', 'fake')->sole());
    $waiting = PendingServiceRole::factory()->for($user)->create();

    app(ApplyPendingServiceRoles::class)->apply($user, 'other');
    $this->assertModelExists($waiting);

    app(ApplyPendingServiceRoles::class)->apply($user, 'fake');
    $this->assertModelMissing($waiting);
});
