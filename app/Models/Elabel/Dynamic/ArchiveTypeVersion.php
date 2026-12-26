<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model versi skema formulir jenis arsip dinamis (immutable setelah diterbitkan).
 *
 * @property int $id
 * @property int $archive_type_id
 * @property int $version
 * @property array<int, array<string, mixed>> $schema_fields
 * @property \Carbon\Carbon $published_at
 * @property int|null $published_by
 */
class ArchiveTypeVersion extends Model
{
    protected $table = 'archive_type_versions';

    protected $fillable = [
        'archive_type_id',
        'version',
        'schema_fields',
        'published_at',
        'published_by',
    ];

    protected $casts = [
        'version' => 'integer',
        'schema_fields' => 'array',
        'published_at' => UtcDatetimeCast::class,
    ];

    public function archiveType(): BelongsTo
    {
        return $this->belongsTo(ArchiveType::class, 'archive_type_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
