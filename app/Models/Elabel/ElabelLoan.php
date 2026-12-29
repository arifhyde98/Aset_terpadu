<?php

namespace App\Models\Elabel;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Model untuk Peminjaman / Request Scan.
 *
 * @property int $id
 * @property int $bpkb_id
 * @property int|null $requester_id
 * @property string|null $requester_name
 * @property string|null $requester_phone
 * @property string|null $requester_email
 * @property string|null $requester_org
 * @property string|null $requester_address
 * @property string|null $requester_note
 * @property string|null $requested_at
 * @property int|null $approved_by
 * @property string|null $approved_at
 * @property string $status
 * @property string|null $note
 * @property \Carbon\Carbon|null $created_at
 * @property \Carbon\Carbon|null $updated_at
 */
class ElabelLoan extends Model
{
    use HasFactory;

    protected $table = 'elabel_loans';

    protected $casts = [
        'requested_at'            => 'datetime',
        'approved_at'             => 'datetime',
        'tanggal_pinjam'          => 'date',
        'tanggal_rencana_kembali' => 'date',
        'tanggal_kembali_aktual'  => 'datetime',
    ];

    protected $fillable = [
        'bpkb_id',
        'loan_type',
        'requester_id',
        'requester_name',
        'requester_phone',
        'requester_email',
        'requester_org',
        'requester_address',
        'requester_note',
        'requested_at',
        'tanggal_pinjam',
        'tanggal_rencana_kembali',
        'tanggal_kembali_aktual',
        'approved_by',
        'approved_at',
        'returned_by',
        'status',
        'note',
        'return_note',
        'ba_pinjam_path',
        'ba_kembali_path',
        'sipat_opd_id',
    ];

    public function opd(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Opd::class, 'sipat_opd_id');
    }

    public function opdSipat(): BelongsTo
    {
        return $this->opd();
    }

    public function bpkb(): BelongsTo
    {
        return $this->belongsTo(ElabelBpkb::class, 'bpkb_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creationLog(): HasOne
    {
        return $this->hasOne(ElabelActivityLog::class, 'reference_id')
            ->where('reference_type', $this->getTable())
            ->where('action', 'create')
            ->latest('id');
    }

    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'returned_by');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ElabelLoanHistory::class, 'loan_id');
    }

    public function isPhysicalLoan(): bool
    {
        return ($this->loan_type ?? 'scan_digital') === 'pinjam_fisik';
    }

    public function isOverdue(): bool
    {
        return $this->isPhysicalLoan()
            && $this->status === 'Dipinjam'
            && $this->tanggal_rencana_kembali !== null
            && $this->tanggal_rencana_kembali->lt(now()->startOfDay());
    }
}
