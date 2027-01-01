<?php

use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::livewire('invitation/{token}', 'pages::auth.accept-invitation')
    ->middleware('guest')
    ->name('invitation.accept');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
    Route::livewire('admin/users', 'pages::admin.users')->name('admin.users');
    Route::livewire('sftp/password', 'pages::sftp.password')->name('sftp.password');
});

require __DIR__.'/settings.php';
require __DIR__.'/oauth.php';
