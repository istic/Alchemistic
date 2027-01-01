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
