<?php

use App\Models\Permission;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('the sidebar compiles its conditionals and offers SFTP to people with access', function () {
    $user = User::factory()->create();
    $user->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'sftp_access'], ['label' => 'SFTP Access']));

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertOk()
        ->assertSee(route('sftp.password'))
        ->assertDontSee('@if', false);
});

test('people with an unverified address are asked to verify it', function () {
    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    $this->get(route('profile.edit'))->assertOk();
});

test('the Ludoistic link signs people in, and is only offered to people with access', function (string $page) {
    $user = User::factory()->create();
    $this->actingAs($user)->get(route($page))->assertOk()->assertDontSee('https://ludoistic.com');

    $user->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'ludoistic'], ['label' => 'Ludoistic']));
    $this->actingAs($user->fresh())->get(route($page))->assertOk()
        ->assertSee('href="https://ludoistic.com/wp-login.php?force_redirect=1&amp;redirect_to=https%3A%2F%2Fludoistic.com%2Fwp-admin%2Fmy-sites.php"', false)
        ->assertDontSee('href="https://ludoistic.com"', false);
})->with(['dashboard', 'profile.edit']);
