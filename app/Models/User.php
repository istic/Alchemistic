<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, TwoFactorAuthenticatable;

    protected $fillable = [
        'name',
        'username',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Whether an address has an account, ignoring case because older accounts may have capitals.
     */
    public static function emailIsTaken(string $email): bool
    {
        return self::query()->whereRaw('lower(email) = ?', [Str::lower($email)])->exists();
    }

    public function sftpUsers(): HasMany
    {
        return $this->hasMany(SftpUser::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'user_permissions');
    }

    public function pendingServiceRoles(): HasMany
    {
        return $this->hasMany(PendingServiceRole::class);
    }

    public function hasPermission(string $name): bool
    {
        if ($this->permissions->contains('name', $name)) {
            return true;
        }
        if ($this->permissions->contains('name', 'admin')) {
            return true;
        }

        return false;
    }

    /**
     * The name to suggest for this person's account on other services. It is only
     * unique once they have chosen a username.
     */
    public function preferredUsername(): string
    {
        if ($this->username !== null) {
            return $this->username;
        }

        return self::usernameFromName($this->name) ?: 'user-'.$this->getKey();
    }

    /**
     * The username someone gets if they don't choose one. Empty if the name has no usable characters.
     */
    public static function usernameFromName(string $name): string
    {
        return Str::of($name)
            ->ascii()
            ->replaceMatches('/[^A-Za-z0-9 _.-]/', '')
            ->squish()
            ->limit(50, '')
            ->trim()
            ->toString();
    }

    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }
}
