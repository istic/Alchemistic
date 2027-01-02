<?php

namespace App\Models;

use Database\Factories\PendingServiceRoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A role on another service that hasn't been given there yet. It belongs to an
 * invitation until the person accepts it, and then to them.
 */
class PendingServiceRole extends Model
{
    /** @use HasFactory<PendingServiceRoleFactory> */
    use HasFactory;

    protected $fillable = [
        'service',
        'resource_id',
        'resource_label',
        'role',
    ];

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(Invitation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
