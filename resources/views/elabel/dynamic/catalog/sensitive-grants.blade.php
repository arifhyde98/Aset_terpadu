@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold text-navy mb-1"><i class="bi bi-shield-lock-fill me-2 text-primary"></i>Izin Dokumen Sensitif</h4>
            <p class="text-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>.
                Halaman ini hanya menampilkan nomor register dan tingkat akses tanpa mengungkap metadata atau berkas.
            </p>
        </div>
        <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-light btn-sm">Kembali ke Katalog</a>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'settings'])

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Register No</th>
                        <th>Tingkat Akses</th>
                        <th>Status</th>
                        <th>Izin Aktif</th>
                        <th class="pe-3" style="min-width: 340px;">Atur Hak Akses Per Petugas</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php
                            $grantsByUser = $item->activeGrants->groupBy('user_id');
                        @endphp
                        <tr>
                            <td class="ps-3 font-monospace fw-semibold">{{ $item->register_no }}</td>
                            <td>
                                <span class="badge bg-danger-subtle text-danger">{{ strtoupper(str_replace('_', ' ', $item->access_level)) }}</span>
                            </td>
                            <td class="small">{{ strtoupper($item->lifecycle ?? 'aktif') }}</td>
                            <td class="small">
                                @forelse($grantsByUser as $userGrants)
                                    @php $grantee = $userGrants->first()?->user; @endphp
                                    <div class="mb-1">
                                        <strong>{{ $grantee?->name ?? 'User' }}</strong>:
                                        <span class="text-secondary">{{ $userGrants->pluck('ability')->implode(', ') }}</span>
                                    </div>
                                @empty
                                    <span class="text-muted">Belum ada izin</span>
                                @endforelse
                            </td>
                            <td class="pe-3">
                                <form method="POST" action="{{ route('elabel.dynamic.items.grants.sync', $item) }}" class="d-flex flex-column gap-2 py-1 js-grant-form" data-register-no="{{ $item->register_no }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                    <select name="user_id" class="form-select form-select-sm js-grant-user-select" required>
                                        <option value="">-- Pilih Petugas Unit Aktif --</option>
                                        @foreach($unitMembers as $member)
                                            <option value="{{ $member->id }}" data-user-name="{{ $member->name }}">{{ $member->name }} ({{ $member->email }})</option>
                                        @endforeach
                                    </select>
                                    <div class="d-flex flex-wrap gap-2">
                                        @foreach(\App\Models\Elabel\Dynamic\ArchiveItemGrant::ABILITIES as $ability)
                                            <label class="form-check form-check-inline small mb-0">
                                                <input class="form-check-input" type="checkbox" name="abilities[]" value="{{ $ability }}">
                                                <span class="form-check-label">{{ $ability }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <div class="d-flex flex-wrap gap-2">
                                        <button type="submit" class="btn btn-sm btn-primary">Simpan Hak Akses</button>
                                        <button type="submit" name="revoke_all" value="1" class="btn btn-sm btn-outline-danger js-revoke-all-btn">
                                            <i class="bi bi-shield-x me-1"></i>Cabut Semua Izin
                                        </button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada dokumen sensitif pada unit ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.js-grant-form').forEach(function (form) {
        const revokeBtn = form.querySelector('.js-revoke-all-btn');
        if (!revokeBtn) return;
        revokeBtn.addEventListener('click', function (e) {
            const select = form.querySelector('.js-grant-user-select');
            const selectedOption = select ? select.options[select.selectedIndex] : null;
            if (!select || !select.value) {
                return;
            }
            const userName = selectedOption?.getAttribute('data-user-name') || selectedOption?.textContent?.trim() || 'petugas terpilih';
            const regNo = form.getAttribute('data-register-no') || '';
            const promptText = 'Cabut semua izin untuk ' + userName + ' pada dokumen ' + regNo + '?';
            if (typeof window.Swal !== 'undefined') {
                e.preventDefault();
                window.Swal.fire({
                    title: 'Cabut Semua Izin?',
                    text: promptText,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    confirmButtonText: 'Ya, Cabut Semua Izin',
                    cancelButtonText: 'Batal',
                    reverseButtons: true,
                }).then(function (result) {
                    if (result.isConfirmed) {
                        const hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = 'revoke_all';
                        hidden.value = '1';
                        form.appendChild(hidden);
                        form.submit();
                    }
                });
            } else if (!window.confirm(promptText)) {
                e.preventDefault();
            }
        });
    });
});
</script>
@endsection
