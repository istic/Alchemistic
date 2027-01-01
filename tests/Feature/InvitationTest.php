<?php

use App\Mail\UserInvitation;
use App\Models\Invitation;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'admin'], ['label' => 'Admin']));
    $this->sftp = Permission::query()->firstOrCreate(['name' => 'sftp_access'], ['label' => 'SFTP Access']);

    $this->acceptWith = fn (string $token, array $details = []) => Livewire::test('pages::auth.accept-invitation', ['token' => $token])
        ->set([
            'name' => 'Ada Lovelace',
            'username' => 'ada',
            'password' => 'a-good-password',
            'password_confirmation' => 'a-good-password',
            ...$details,
        ])
        ->call('accept');
});

test('an invited person gets the permissions attached to the invitation and their own username', function () {
    Mail::fake();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.users')
        ->set('inviteEmail', 'Ada@Example.test')
        ->set('invitePermissions', [(string) $this->sftp->id])
        ->call('inviteUser')
        ->assertHasNoErrors()
        ->assertSee('Pending invitations')
        ->assertSee('ada@example.test');

    $this->assertDatabaseMissing('users', ['email' => 'ada@example.test']);

    $token = Mail::sent(UserInvitation::class)->sole()->token;
    auth()->logout();

    $this->get(route('invitation.accept', $token))->assertSuccessful()->assertSee('ada@example.test');

    ($this->acceptWith)($token, ['username' => 'Ada.L'])->assertHasNoErrors()->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->where('email', 'ada@example.test')->sole();

    expect($user->username)->toBe('Ada.L')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->permissions()->pluck('name')->all())->toBe(['sftp_access']);
    $this->assertAuthenticatedAs($user);
    $this->assertDatabaseCount('invitations', 0);
    $this->assertDatabaseCount('invitation_permissions', 0);
});

test('the email contains a working link, and only its hash is stored', function () {
    $invitation = Invitation::factory()->create();
    $token = $invitation->issueToken();

    (new UserInvitation($invitation, $token))->assertSeeInHtml(route('invitation.accept', $token));

    expect($invitation->token)->not->toBe($token);
});

test('someone with an account or an invitation cannot be invited again', function () {
    Mail::fake();
    $this->actingAs($this->admin);

    foreach ([User::factory()->create()->email, Str::lower(User::factory()->create(['email' => 'Bob@Example.test'])->email), Invitation::factory()->create()->email] as $email) {
        Livewire::test('pages::admin.users')
            ->set('inviteEmail', $email)
            ->call('inviteUser')
            ->assertHasErrors('inviteEmail');
    }

    Mail::assertNothingOutgoing();
});

test('resending replaces the link and restarts the expiry', function () {
    Mail::fake();
    $invitation = Invitation::factory()->create();
    $oldToken = $invitation->issueToken();
    $this->travel(Invitation::EXPIRES_AFTER_DAYS + 1)->days();
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.users')
        ->assertSee('Expired')
        ->call('resendInvitation', $invitation->id)
        ->assertDontSee('Expired');

    $newToken = Mail::sent(UserInvitation::class)->sole()->token;

    expect(Invitation::findUsable($oldToken))->toBeNull()
        ->and(Invitation::findUsable($newToken)?->id)->toBe($invitation->id);
});

test('a rescinded invitation cannot be accepted, even from a page already open', function () {
    $invitation = Invitation::factory()->create();
    $token = $invitation->issueToken();
    $openPage = Livewire::test('pages::auth.accept-invitation', ['token' => $token])->assertSee('Create your account');
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.users')
        ->assertSee($invitation->email)
        ->call('rescindInvitation', $invitation->id)
        ->assertDontSee($invitation->email);

    $openPage->set(['name' => 'Ada', 'username' => 'ada', 'password' => 'a-good-password', 'password_confirmation' => 'a-good-password'])
        ->call('accept')
        ->assertSee('This invitation no longer works');

    $this->assertDatabaseMissing('users', ['email' => $invitation->email]);
});

test('an expired or unknown link creates nothing', function () {
    $invitation = Invitation::factory()->create();
    $token = $invitation->issueToken();
    $this->travel(Invitation::EXPIRES_AFTER_DAYS)->days();
    $users = User::query()->count();

    ($this->acceptWith)($token)->assertSee('This invitation no longer works');
    ($this->acceptWith)('unknown')->assertSee('This invitation no longer works');

    expect(User::query()->count())->toBe($users);
});

test('an invitation for an address that has since got an account creates nothing', function () {
    $invitation = Invitation::factory()->create();
    $token = $invitation->issueToken();
    User::factory()->create(['email' => Str::upper($invitation->email)]);

    ($this->acceptWith)($token)->assertSee('You already have an account');

    $this->assertDatabaseMissing('users', ['email' => $invitation->email]);
});

test('usernames must be free and use plain characters', function (string $username) {
    User::factory()->create(['username' => 'taken']);
    $token = Invitation::factory()->create()->issueToken();

    ($this->acceptWith)($token, ['username' => $username])->assertHasErrors('username');

    $this->assertDatabaseCount('invitations', 1);
})->with([
    'taken' => 'taken',
    'taken in another case' => 'Taken',
    'accents' => 'zoë',
    'only punctuation' => '...',
    'too long' => str_repeat('a', 51),
]);

test('leaving the username blank uses the name, unless it is taken or unusable', function () {
    $token = Invitation::factory()->create()->issueToken();
    User::factory()->create(['username' => 'ada lovelace']);

    ($this->acceptWith)($token, ['username' => ''])->assertHasErrors('username');
    ($this->acceptWith)($token, ['username' => '', 'name' => '★★★'])->assertHasErrors('username');
    ($this->acceptWith)($token, ['username' => ' ', 'name' => 'Zoë Müller'])->assertHasNoErrors();

    expect(User::query()->where('name', 'Zoë Müller')->sole()->username)->toBe('Zoe Muller');
});

test('the admin is told when an invitation cannot be emailed, and it stays to be resent', function () {
    Exceptions::fake();
    Mail::shouldReceive('to->send')->andThrow(new TransportException('Connection refused'));
    $this->actingAs($this->admin);

    Livewire::test('pages::admin.users')
        ->set('inviteEmail', 'ada@example.test')
        ->call('inviteUser')
        ->assertSee('We could not email ada@example.test')
        ->assertSee('Resend');

    Exceptions::assertReported(TransportException::class);
    $this->assertDatabaseHas('invitations', ['email' => 'ada@example.test']);
});
