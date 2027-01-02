<?php

use App\Mail\UserInvitation;
use App\Models\Invitation;
use App\Models\PendingServiceRole;
use App\Models\Permission;
use App\Models\User;
use App\Services\Access\ServiceRequestFailed;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Fakes\FakeService;

beforeEach(function () {
    Mail::fake();
    $this->service = FakeService::install();
    $this->adminPermission = Permission::query()->firstOrCreate(['name' => 'admin'], ['label' => 'Admin']);
    $this->permission = Permission::query()->create(['name' => 'fake', 'label' => 'Uses the fake']);
    $admin = User::factory()->create();
    $admin->permissions()->attach($this->adminPermission);
    $this->actingAs($admin);

    $this->openForm = fn (Permission ...$permissions) => Livewire::test('pages::admin.users')
        ->set('showInviteForm', true)
        ->set('inviteEmail', 'ada@example.test')
        ->set('invitePermissions', array_map(fn (Permission $permission): string => (string) $permission->id, $permissions));
});

test('an invitation can carry service roles', function () {
    ($this->openForm)()
        ->assertDontSee('Two')
        ->set('invitePermissions', [(string) $this->permission->id])
        ->assertSee('Two')
        ->set('inviteRoles.fake.1', '')
        ->set('inviteRoles.fake.2', 'editor')
        ->call('inviteUser')
        ->assertHasNoErrors()
        ->assertSee('Two: Editor')
        ->assertSet('inviteRoles', []);

    expect(PendingServiceRole::query()->sole())
        ->service->toBe('fake')
        ->resource_id->toBe('2')
        ->resource_label->toBe('Two')
        ->role->toBe('editor')
        ->invitation_id->toBe(Invitation::query()->sole()->id)
        ->user_id->toBeNull();
});

test('roles chosen before unticking the permission are left out', function () {
    ($this->openForm)($this->permission)
        ->set('inviteRoles.fake.2', 'editor')
        ->set('invitePermissions', [])
        ->assertDontSee('Two')
        ->call('inviteUser')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('invitations', 1);
    $this->assertDatabaseCount('pending_service_roles', 0);
});

test('inviting an admin offers every service', function () {
    ($this->openForm)($this->adminPermission)->assertSee('Two');
});

test('only roles and resources the service has can be chosen', function (array $roles) {
    ($this->openForm)($this->permission)
        ->set('inviteRoles', ['fake' => $roles])
        ->call('inviteUser')
        ->assertHasErrors('inviteRoles');

    $this->assertDatabaseCount('invitations', 0);
    Mail::assertNothingOutgoing();
})->with([
    'unknown role' => [['1' => 'owner']],
    'unknown resource' => [['9' => 'editor']],
    'not a role at all' => [['1' => ['editor']]],
]);

test('a role that stops being available is cleared, so the invitation can be sent without it', function () {
    $page = ($this->openForm)($this->permission)->set('inviteRoles', ['fake' => ['1' => 'editor']]);
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');

    $page->call('inviteUser')
        ->assertHasErrors('inviteRoles')
        ->assertSee('have been cleared')
        ->call('inviteUser')
        ->assertHasNoErrors();

    $this->assertDatabaseCount('invitations', 1);
    $this->assertDatabaseCount('pending_service_roles', 0);
});

test('cancelling forgets what was chosen', function () {
    ($this->openForm)($this->permission)
        ->set('inviteRoles', ['fake' => ['1' => 'editor']])
        ->call('cancelInvite')
        ->assertSet('showInviteForm', false)
        ->assertSet('inviteRoles', [])
        ->assertSet('invitePermissions', [])
        ->assertSet('inviteEmail', '');
});

test('people can still be invited when the service cannot be reached', function () {
    $this->service->failure = new ServiceRequestFailed('Could not reach Fake.');

    ($this->openForm)($this->permission)
        ->assertSee('Could not reach Fake.')
        ->call('inviteUser')
        ->assertHasNoErrors();

    Mail::assertSent(UserInvitation::class);
});
