<?php

use App\Models\Invitation;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->adminPermission = Permission::query()->firstOrCreate(['name' => 'admin'], ['label' => 'Admin']);
    $this->admin = User::factory()->create();
    $this->admin->permissions()->attach($this->adminPermission);
    $this->actingAs($this->admin);

    $this->loseAdmin = function (): void {
        $this->admin->permissions()->detach($this->adminPermission);
        $this->actingAs($this->admin->fresh());
    };
});

test('someone who is not an admin cannot open the users page', function () {
    ($this->loseAdmin)();

    $this->get(route('admin.users'))->assertForbidden();
});

test('an admin can still use the page after opening it', function () {
    $user = User::factory()->create();

    Livewire::test('pages::admin.users')
        ->call('togglePermission', $user->id, $this->adminPermission->id)
        ->assertSuccessful()
        ->assertSee($user->email);

    expect($user->permissions()->pluck('name')->all())->toBe(['admin']);
});

test('someone who stops being an admin cannot give themselves admin back', function () {
    $page = Livewire::test('pages::admin.users');
    ($this->loseAdmin)();

    $page->call('togglePermission', $this->admin->id, $this->adminPermission->id)->assertForbidden();

    expect($this->admin->permissions()->count())->toBe(0);
});

test('someone who stops being an admin cannot invite anyone', function () {
    Mail::fake();
    $page = Livewire::test('pages::admin.users')
        ->set('inviteEmail', 'ada@example.test');
    ($this->loseAdmin)();

    $page->call('inviteUser')->assertForbidden();

    $this->assertDatabaseCount('invitations', 0);
    Mail::assertNothingOutgoing();
});

test('someone who stops being an admin cannot resend or rescind an invitation', function (string $method) {
    Mail::fake();
    $invitation = Invitation::factory()->create();
    $page = Livewire::test('pages::admin.users');
    ($this->loseAdmin)();

    $page->call($method, $invitation->id)->assertForbidden();

    expect($invitation->fresh()->token)->toBe($invitation->token);
    Mail::assertNothingOutgoing();
})->with(['resendInvitation', 'rescindInvitation']);

test('someone who stops being an admin cannot create an SFTP account', function () {
    $user = User::factory()->create();
    $page = Livewire::test('pages::admin.users')->set('sftpUsername.'.$user->id, 'managed_user');
    ($this->loseAdmin)();

    $page->call('createSftpUser', $user->id)->assertForbidden();

    $this->assertDatabaseCount('sftp_users', 0);
});

test('someone who stops being an admin no longer gets the list of users', function (string $method, mixed ...$arguments) {
    $page = Livewire::test('pages::admin.users');
    ($this->loseAdmin)();
    $addedLater = User::factory()->create();

    $page->{$method}(...$arguments)
        ->assertForbidden()
        ->assertDontSee($addedLater->email);
})->with([
    'when the page refreshes' => ['call', '$refresh'],
    'when a property changes' => ['set', 'showInviteForm', true],
    'when selecting a user' => ['call', 'selectUser', 1],
]);
