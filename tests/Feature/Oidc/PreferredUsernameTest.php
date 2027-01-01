<?php

use App\Models\User;

test('usernames only use characters other services accept', function (string $name, string $expected) {
    $user = User::factory()->create(['name' => $name]);

    expect($user->preferredUsername())->toBe(str_replace('{id}', (string) $user->id, $expected));
})->with([
    'plain' => ['Ada Lovelace', 'Ada Lovelace'],
    'accents' => ['Zoë Müller-Åström', 'Zoe Muller-Astrom'],
    'punctuation' => ["  Pat O'Neil <3 @home ", 'Pat ONeil 3 home'],
    'nothing usable' => ['★★★', 'user-{id}'],
    'very long' => [str_repeat('ab ', 40), rtrim(str_repeat('ab ', 17), ' ')],
]);

test('a username someone chose is used instead of their name', function () {
    $user = User::factory()->create(['name' => 'Ada Lovelace', 'username' => 'ada']);

    expect($user->preferredUsername())->toBe('ada');
});

test('the migration gives existing people their display name, without duplicates', function () {
    $migration = require database_path('migrations/2027_01_01_000001_add_username_to_users_table.php');
    $users = collect(['Ada Lovelace', 'ada lovelace', 'Zoë Müller', '★★★', 'J. Smith Jr.'])
        ->map(fn (string $name) => User::factory()->create(['name' => $name]));

    $migration->down();
    $migration->up();

    expect($users->map(fn (User $user) => $user->refresh()->username)->all())
        ->toBe(['Ada Lovelace', 'ada lovelace 2', 'Zoe Muller', 'user-'.$users[3]->id, 'J. Smith Jr.']);
});
