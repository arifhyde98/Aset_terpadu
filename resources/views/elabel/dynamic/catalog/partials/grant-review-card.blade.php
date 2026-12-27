@php
    $grantReview = session('grant_review');
    $reviewAbilityLabels = [
        'view_metadata' => 'Lihat Metadata',
        'read_file' => 'Baca Berkas',
        'download' => 'Unduh Berkas',
        'edit' => 'Sunting',
        'loan' => 'Layanan / Pinjam',
    ];
    $formatReviewAbilities = static function (array $list) use ($reviewAbilityLabels): string {
        if (empty($list)) {
            return 'Tidak ada';
        }

        return implode(', ', array_map(static fn (string $ab): string => $reviewAbilityLabels[$ab] ?? $ab, $list));
    };
@endphp

@if(is_array($grantReview) && (! isset($expectedItemId) || (int) ($grantReview['item_id'] ?? 0) === (int) $expectedItemId))
<div id="grantRevocationReviewCard" class="card border-danger shadow-sm rounded-4 p-3 mb-3 bg-danger-subtle bg-opacity-25">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <h6 class="fw-bold text-danger mb-1">
                <i class="bi bi-shield-exclamation me-1" aria-hidden="true"></i>Konfirmasi Perubahan &amp; Pencabutan Hak Akses
            </h6>
            <p class="small text-body-secondary mb-0">
                Penyimpanan ini akan mencabut sebagian atau seluruh hak aktif penerima. Tinjau rincian berikut sebelum menerapkan perubahan.
            </p>
        </div>
        <a href="{{ url()->current() }}" class="btn btn-light btn-sm">Batal</a>
    </div>

    <div class="bg-body border rounded-3 p-3 mb-3 small">
        <div class="row g-2">
            <div class="col-12 col-md-6">
                <div class="text-secondary" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700;">Dokumen</div>
                <div class="font-monospace fw-bold text-navy">{{ $grantReview['register_no'] ?? '-' }}</div>
            </div>
            <div class="col-12 col-md-6">
                <div class="text-secondary" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700;">Penerima Izin</div>
                <div class="fw-semibold text-body">{{ $grantReview['target_user_name'] ?? '-' }} ({{ $grantReview['target_user_email'] ?? '-' }})</div>
            </div>
            <div class="col-12 pt-2 border-top">
                <div><strong>Hak Saat Ini:</strong> {{ $formatReviewAbilities($grantReview['current_abilities'] ?? []) }}</div>
                <div class="text-success-emphasis mt-1">
                    <strong>+ Hak yang Ditambahkan:</strong> {{ $formatReviewAbilities($grantReview['added_abilities'] ?? []) }}
                </div>
                <div class="text-danger-emphasis fw-semibold mt-1">
                    <strong>− Hak yang Akan Dicabut:</strong> {{ $formatReviewAbilities($grantReview['revoked_abilities'] ?? []) }}
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <form method="POST" action="{{ $grantReview['action_url'] }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="_archive_unit_id" value="{{ $grantReview['unit_id'] }}">
            <input type="hidden" name="user_id" value="{{ $grantReview['target_user_id'] }}">
            <input type="hidden" name="revocation_confirmed" value="1">
            @if(! empty($grantReview['grant_snapshot_token']))
                <input type="hidden" name="grant_snapshot_token" value="{{ $grantReview['grant_snapshot_token'] }}">
            @endif
            @if(! empty($grantReview['known_active_present']))
                <input type="hidden" name="known_active_present" value="1">
                @foreach(($grantReview['known_active_abilities'] ?? []) as $kab)
                    <input type="hidden" name="known_active_abilities[]" value="{{ $kab }}">
                @endforeach
            @endif
            @if(! empty($grantReview['revoke_all']))
                <input type="hidden" name="revoke_all" value="1">
            @else
                @foreach(($grantReview['target_abilities'] ?? []) as $tab)
                    <input type="hidden" name="abilities[]" value="{{ $tab }}">
                @endforeach
            @endif
            <button type="submit" class="btn btn-danger btn-sm">
                <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Konfirmasi &amp; Terapkan Perubahan
            </button>
        </form>

        @if(! empty($grantReview['added_abilities']))
            <form method="POST" action="{{ $grantReview['action_url'] }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="_archive_unit_id" value="{{ $grantReview['unit_id'] }}">
                <input type="hidden" name="user_id" value="{{ $grantReview['target_user_id'] }}">
                <input type="hidden" name="revocation_confirmed" value="1">
                @if(! empty($grantReview['grant_snapshot_token']))
                    <input type="hidden" name="grant_snapshot_token" value="{{ $grantReview['grant_snapshot_token'] }}">
                @endif
                @if(! empty($grantReview['known_active_present']))
                    <input type="hidden" name="known_active_present" value="1">
                    @foreach(($grantReview['known_active_abilities'] ?? []) as $kab)
                        <input type="hidden" name="known_active_abilities[]" value="{{ $kab }}">
                    @endforeach
                @endif
                @foreach(($grantReview['add_only_abilities'] ?? []) as $aab)
                    <input type="hidden" name="abilities[]" value="{{ $aab }}">
                @endforeach
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Tambahkan Saja Tanpa Mencabut Hak Lama
                </button>
            </form>
        @endif

        <a href="{{ url()->current() }}" class="btn btn-light btn-sm">Batal</a>
    </div>
</div>
@endif
