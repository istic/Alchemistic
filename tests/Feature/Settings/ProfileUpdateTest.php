<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('profile page is displayed', function () {
    $this->actingAs($user = User::factory()->create());

    $this->get(route('profile.edit'))->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.profile')
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toEqual('Test User');
    expect($user->email)->toEqual('test@example.com');
    expect($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when email address is unchanged', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.profile')
        ->set('name', 'Test User')
        ->set('email', $user->email)
        ->call('updateProfileInformation');

    $response->assertHasNoErrors();

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('changing the email address sends a verification email to the new one', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->assertDontSee('Your email address is unverified.')
        ->set('email', 'new@example.test')
        ->call('updateProfileInformation')
        ->assertHasNoErrors()
        ->assertSee('Your email address is unverified.')
        ->assertSee('A new verification link has been sent to your email address.');

    Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    expect($user->refresh()->getEmailForVerification())->toBe('new@example.test');
});

test('a verification email that cannot be sent is reported without an error page', function () {
    Exceptions::fake();
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('email', 'new@example.test')
        ->call('updateProfileInformation')
        ->assertSuccessful()
        ->assertDispatched('profile-updated')
        ->assertSee('We could not send the verification email.')
        ->assertDontSee('A new verification link has been sent')
        ->call('resendVerificationNotification')
        ->assertSuccessful()
        ->assertSee('We could not send the verification email.');

    Exceptions::assertReportedCount(2);
    expect($user->refresh()->email)->toBe('new@example.test');
});

test('saving without changing the email address sends nothing', function () {
    Notification::fake();
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('pages::settings.profile')
        ->set('name', 'Test User')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    Notification::assertNothingSent();
});

test('user can delete their account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')
        ->call('deleteUser');

    $response
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh())->toBeNull();
    expect(auth()->check())->toBeFalse();
});

test('correct password must be provided to delete account', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    $response = Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'wrong-password')
        ->call('deleteUser');

    $response->assertHasErrors(['password']);

    expect($user->fresh())->not->toBeNull();
});

test('someone can change their username, and blank goes back to their name', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'username' => 'Ada Lovelace']);
    User::factory()->create(['username' => 'taken']);
    $this->actingAs($user);

    $page = Livewire::test('pages::settings.profile')
        ->assertSet('username', 'Ada Lovelace')
        ->call('updateProfileInformation')->assertHasNoErrors();

    $page->set('username', 'Taken')->call('updateProfileInformation')->assertHasErrors('username');
    $page->set('username', 'Ada')->call('updateProfileInformation')->assertHasNoErrors();
    expect($user->refresh()->username)->toBe('Ada');

    $page->set('username', '')->call('updateProfileInformation')->assertHasNoErrors();
    expect($user->refresh()->username)->toBe('Ada Lovelace');
});
