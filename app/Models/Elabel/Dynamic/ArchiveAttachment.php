<?php

namespace App\Models\Elabel\Dynamic;

use App\Casts\UtcDatetimeCast;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model ArchiveAttachment (Berkas Lampiran Pendukung)
 * 
 * @property int $id
 * @property int $archive_item_id
 * @property string|null $field_name
 * @property string $file_title
 * @property string $file_path
 * @property string|null $file_type
 * @property int|null $file_size
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class ArchiveAttachment extends Model
{
    use HasFactory;

    protected $table = 'archive_attachments';

    protected $fillable = [
        'archive_item_id',
        'kind',
        'logical_key',
        'version',
        'field_name',
        'file_title',
        'file_path',
        'disk',
        'file_type',
        'mime',
        'file_size',
        'checksum',
        'uploaded_by',
        'verified_at',
    ];

    protected $casts = [
        'version' => 'integer',
        'file_size' => 'integer',
        'verified_at' => UtcDatetimeCast::class,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $attachment): void {
            if (empty($attachment->logical_key)) {
                $attachment->logical_key = ! empty($attachment->field_name)
                    ? mb_substr((string) $attachment->field_name, 0, 100)
                    : 'att_'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(10));
            }
            if (empty($attachment->version)) {
                $attachment->version = 1;
            }
        });
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'uploaded_by');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ArchiveItem::class, 'archive_item_id');
    }

    public function getFormattedSizeAttribute(): string
    {
        if (!$this->file_size) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB'];
        $power = floor(log($this->file_size, 1024));
        return round($this->file_size / pow(1024, $power), 2) . ' ' . $units[$power];
    }
}
