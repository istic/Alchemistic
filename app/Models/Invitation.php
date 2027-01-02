<?php

namespace App\Models;

use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    public const EXPIRES_AFTER_DAYS = 7;

    protected $fillable = [
        'email',
        'invited_by',
    ];

    protected $hidden = [
        'token',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'invitation_permissions');
    }

    public function pendingServiceRoles(): HasMany
    {
        return $this->hasMany(PendingServiceRole::class);
    }

    /**
     * Save the invitation with a new link, which stops any earlier link working.
     *
     * @return string The token for the link. Only its hash is stored.
     */
    public function issueToken(): string
    {
        $token = Str::random(64);

        $this->forceFill([
            'token' => self::hashToken($token),
            'expires_at' => now()->addDays(self::EXPIRES_AFTER_DAYS),
        ])->save();

        return $token;
    }

    public static function findUsable(string $token, bool $lock = false): ?self
    {
        return self::query()
            ->where('token', self::hashToken($token))
            ->where('expires_at', '>', now())
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    public function hasExpired(): bool
    {
        return ! $this->expires_at->isFuture();
    }

    private static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }
}
