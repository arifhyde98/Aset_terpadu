<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Pemberian Hak Akses Per Objek untuk Dokumen Sensitif (terbatas/rahasia/sangat_rahasia).
 *
 * @property int $id
 * @property int $archive_item_id
 * @property int $user_id
 * @property string $ability
 * @property int|null $granted_by
 * @property \Carbon\Carbon|null $expires_at
 * @property \Carbon\Carbon|null $revoked_at
 */
class ArchiveItemGrant extends Model
{
    public const ABILITIES = [
        'view_metadata',
        'read_file',
        'download',
        'edit',
        'loan',
    ];

    protected $table = 'archive_item_grants';

    protected $fillable = [
        'archive_item_id',
        'user_id',
        'ability',
        'granted_by',
        'expires_at',
        'revoked_at',
    ];

    protected $casts = [
        'expires_at' => UtcDatetimeCast::class,
        'revoked_at' => UtcDatetimeCast::class,
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(ArchiveItem::class, 'archive_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function grantor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now()->utc());
            });
    }
}
