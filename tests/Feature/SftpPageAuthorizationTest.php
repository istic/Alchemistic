<?php

use App\Models\Permission;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->user->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'sftp_access'], ['label' => 'SFTP Access']));
    $this->actingAs($this->user);

    $this->loseAccess = function (): void {
        $this->user->permissions()->detach();
        $this->actingAs($this->user->fresh());
    };
});

test('someone without SFTP access cannot open the page', function () {
    ($this->loseAccess)();

    $this->get(route('sftp.password'))->assertForbidden();
});

test('people with either permission can create an account after opening the page', function (string $permission) {
    $this->user->permissions()->sync(Permission::query()->firstOrCreate(['name' => $permission], ['label' => $permission]));
    $this->actingAs($this->user->fresh());

    Livewire::test('pages::sftp.password')
        ->set('username', 'someone')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password')
        ->call('createAccount')
        ->assertHasNoErrors();

    $this->assertDatabaseHas('sftp_users', ['user_id' => $this->user->id, 'username' => 'someone']);
})->with(['sftp_access', 'admin']);

test('someone who loses SFTP access cannot create an account', function () {
    $page = Livewire::test('pages::sftp.password')
        ->set('username', 'someone')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password');
    ($this->loseAccess)();

    $page->call('createAccount')->assertForbidden();

    $this->assertDatabaseCount('sftp_users', 0);
});

test('someone who loses SFTP access cannot change their SFTP password', function () {
    $sftpUser = $this->user->sftpUsers()->create(['username' => 'someone', 'password' => 'old-password']);
    $page = Livewire::test('pages::sftp.password')
        ->set('password', 'new-password')
        ->set('password_confirmation', 'new-password');
    $originalHash = $sftpUser->refresh()->password;
    ($this->loseAccess)();

    $page->call('updatePassword')->assertForbidden();

    expect($sftpUser->refresh()->password)->toBe($originalHash);
});

test('someone who loses SFTP access cannot change their SSH key', function () {
    $sftpUser = $this->user->sftpUsers()->create(['username' => 'someone', 'password' => 'old-password']);
    $page = Livewire::test('pages::sftp.password')
        ->set('public_key', 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIAv9SEXZgL7TslH2UOUD5FwRWJ6BrAoIZzCNULVKMxjG test');
    ($this->loseAccess)();

    $page->call('updatePublicKey')->assertForbidden();

    expect($sftpUser->refresh()->public_key)->toBeNull();
});

test('someone who loses SFTP access cannot refresh the page', function () {
    $page = Livewire::test('pages::sftp.password');
    ($this->loseAccess)();

    $page->call('$refresh')->assertForbidden();
});
