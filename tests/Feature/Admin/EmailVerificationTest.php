<?php

use App\Mail\NewUserWelcome;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Laravel\Passport\Passport;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'admin'], ['label' => 'Admin']));
});

test('the users page shows whether each address is verified', function () {
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.users')
        ->assertSee('Verified')
        ->assertDontSee('Unverified');

    User::factory()->unverified()->create();

    Livewire::test('pages::admin.users')->assertSee('Unverified');
});

test('an admin can mark an address as verified, and userinfo then says so', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.users')
        ->call('selectUser', $user->id)
        ->assertSee('Mark as verified')
        ->call('markEmailAsVerified', $user->id)
        ->assertDontSee('Mark as verified')
        ->assertDontSee('Unverified');

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();

    Passport::actingAs($user, ['openid']);

    $this->getJson('/oauth/userinfo')->assertSuccessful()->assertJson(['email_verified' => true]);
});

test('marking a verified address again keeps the original date', function () {
    $user = User::factory()->create(['email_verified_at' => '2026-01-01 12:00:00']);
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.users')->call('markEmailAsVerified', $user->id);

    expect($user->refresh()->email_verified_at->toDateTimeString())->toBe('2026-01-01 12:00:00');
});

test('someone who is not an admin cannot open the users page', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::admin.users')->assertForbidden();
});

test('someone who stops being an admin cannot mark an address as verified', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($this->admin);
    $page = Livewire::test('pages::admin.users');

    $this->admin->permissions()->detach();
    $this->actingAs($this->admin->fresh());

    $page->call('markEmailAsVerified', $user->id)->assertForbidden();

    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
});

test('people an admin adds start out verified', function () {
    Mail::fake();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.users')
        ->set('name', 'Ada Lovelace')
        ->set('email', 'ada@example.test')
        ->call('createUser')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'ada@example.test')->sole()->hasVerifiedEmail())->toBeTrue();
    Mail::assertSent(NewUserWelcome::class);
});

test('the migration verifies existing people without changing earlier dates', function () {
    $unverified = User::factory()->unverified()->create();
    $verified = User::factory()->create(['email_verified_at' => '2026-01-01 12:00:00']);

    (require database_path('migrations/2026_12_24_000002_verify_existing_users.php'))->up();

    expect($unverified->refresh()->hasVerifiedEmail())->toBeTrue()
        ->and($verified->refresh()->email_verified_at->toDateTimeString())->toBe('2026-01-01 12:00:00');
});
