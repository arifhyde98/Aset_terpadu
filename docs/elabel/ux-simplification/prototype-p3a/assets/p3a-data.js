/*
 * Data latihan sintetis bersama untuk Prototipe P3A (Variasi A & Variasi B).
 * Tidak menggunakan data dokumen asli, data pribadi, maupun permintaan jaringan.
 */
(function (global) {
    'use strict';

    const P3A_DATA = {
        bannerText: 'Simulasi pelatihan — data tidak disimpan',

        roles: [
            {
                id: 'admin_arsip',
                label: 'Admin Arsip (Petugas Unit)',
                canManageBoxes: true,
                canManageTerbatas: true,
                canManageRahasia: false,
            },
            {
                id: 'superadmin',
                label: 'Superadmin (Pengelola Izin)',
                canManageBoxes: true,
                canManageTerbatas: true,
                canManageRahasia: true,
            },
        ],

        mediums: [
            {
                value: 'fisik',
                label: 'Fisik',
                shortDesc: 'Box wajib, berkas digital opsional',
                needsBox: true,
                needsFile: false,
            },
            {
                value: 'elektronik',
                label: 'Elektronik',
                shortDesc: 'Berkas digital wajib, tanpa box',
                needsBox: false,
                needsFile: true,
            },
            {
                value: 'keduanya',
                label: 'Fisik & Digital',
                shortDesc: 'Box fisik dan berkas digital wajib',
                needsBox: true,
                needsFile: true,
            },
        ],

        accessLevels: [
            {
                value: 'internal',
                label: 'INTERNAL — Terbuka bagi petugas unit aktif',
                sensitive: false,
                notice: '',
            },
            {
                value: 'terbatas',
                label: 'TERBATAS — Sensitif (butuh izin per kemampuan)',
                sensitive: true,
                notice: 'Dokumen berstatus TERBATAS memerlukan izin eksplisit terpisah untuk membuka detail, membaca berkas, mengunduh, mengubah, atau meminjam. Pengelolaan izin terbatas mengikuti kebijakan unit aktif.',
            },
            {
                value: 'rahasia',
                label: 'RAHASIA — Sensitif (izin khusus Superadmin)',
                sensitive: true,
                notice: 'Dokumen berstatus RAHASIA tidak dapat langsung dibuka detailnya setelah registrasi tanpa izin eksplisit. Pemberian izin baca, unduh, ubah, dan pinjam hanya dikelola oleh Superadmin.',
            },
            {
                value: 'sangat_rahasia',
                label: 'SANGAT RAHASIA — Sensitif ketat (izin khusus Superadmin)',
                sensitive: true,
                notice: 'Dokumen berstatus SANGAT RAHASIA memerlukan izin eksplisit per kemampuan yang hanya dapat diberikan oleh Superadmin. Menyimpan dokumen ini tidak otomatis memberi hak baca kepada pendaftar.',
            },
        ],

        mockFiles: [
            {
                id: 'mock-pdf-st',
                name: 'latihan-surat-tugas-001.pdf',
                sizeLabel: '240 KB',
                type: 'application/pdf',
            },
            {
                id: 'mock-pdf-sk',
                name: 'latihan-sk-penghapusan-2026.pdf',
                sizeLabel: '512 KB',
                type: 'application/pdf',
            },
            {
                id: 'mock-jpg-scan',
                name: 'latihan-scan-halaman1.jpg',
                sizeLabel: '185 KB',
                type: 'image/jpeg',
            },
        ],

        units: [
            {
                id: 'unit-1',
                kode: 'UNIT-LAT-01',
                nama: 'Bidang Pengelolaan Aset (Latihan)',
                opd: 'BPKAD Provinsi Latihan',
                types: [
                    {
                        id: 'stg',
                        kode: 'STG',
                        nama: 'Surat Tugas',
                        schemaFields: [
                            { name: 'tujuan_tugas', label: 'Tujuan Penugasan', type: 'text', required: true, placeholder: 'Contoh: Pemeriksaan aset di Kabupaten A' },
                            { name: 'tanggal_tugas', label: 'Tanggal Surat Tugas', type: 'date', required: true },
                            { name: 'penandatangan', label: 'Pejabat Penandatangan', type: 'select', required: false, options: ['Kepala Bidang', 'Sekretaris Badan', 'Kepala Badan'] },
                        ],
                    },
                    {
                        id: 'skp',
                        kode: 'SKP',
                        nama: 'SK Penghapusan Aset',
                        schemaFields: [
                            { name: 'nomor_sk', label: 'Nomor Keputusan (SK)', type: 'text', required: true, placeholder: 'Contoh: SK-104/BPKAD/2026' },
                            { name: 'nilai_perolehan', label: 'Perkiraan Nilai (Rp)', type: 'number', required: false, placeholder: 'Contoh: 15000000' },
                            { name: 'sudah_verifikasi', label: 'Sudah diverifikasi tim penilai', type: 'checkbox', required: false },
                            { name: 'ringkasan_objek', label: 'Ringkasan Objek Aset', type: 'textarea', required: false, placeholder: 'Contoh: 2 unit peralatan kantor rusak berat' },
                        ],
                    },
                    {
                        id: 'bau',
                        kode: 'BAU',
                        nama: 'Berita Acara Usulan (Belum Punya Box)',
                        schemaFields: [
                            { name: 'lokasi_kegiatan', label: 'Lokasi Kegiatan', type: 'text', required: true, placeholder: 'Contoh: Ruang Rapat Lantai 2' },
                        ],
                    },
                ],
                rooms: [
                    {
                        id: 'r-01',
                        kode: 'R-01',
                        nama: 'Ruang Arsip Utama',
                        racks: [
                            { id: 'rak-a', kode: 'RAK-A', levels: 4 },
                            { id: 'rak-b', kode: 'RAK-B', levels: 3 },
                        ],
                    },
                    {
                        id: 'r-02',
                        kode: 'R-02',
                        nama: 'Ruang Arsip Khusus',
                        racks: [
                            { id: 'rak-c', kode: 'RAK-C', levels: 2 },
                        ],
                    },
                ],
                boxes: [
                    {
                        id: 'box-stg-1',
                        archiveTypeId: 'stg',
                        nomorBox: 'BOX-STG-01',
                        hasVerifiedRack: true,
                        roomId: 'r-01',
                        rackId: 'rak-a',
                        shelfNo: 1,
                        locationShort: 'R-01 / RAK-A / T1',
                        locationPath: 'R-01 (Ruang Arsip Utama) → RAK-A → Tingkat 1 → BOX-STG-01',
                        folders: [
                            { id: 'map-stg-1a', kode: 'MAP-01', label: 'MAP-01 — Triwulan I 2026' },
                            { id: 'map-stg-1b', kode: 'MAP-02', label: 'MAP-02 — Triwulan II 2026' },
                        ],
                    },
                    {
                        id: 'box-stg-2',
                        archiveTypeId: 'stg',
                        nomorBox: 'BOX-STG-02',
                        hasVerifiedRack: true,
                        roomId: 'r-01',
                        rackId: 'rak-b',
                        shelfNo: 2,
                        locationShort: 'R-01 / RAK-B / T2',
                        locationPath: 'R-01 (Ruang Arsip Utama) → RAK-B → Tingkat 2 → BOX-STG-02',
                        folders: [
                            { id: 'map-stg-2a', kode: 'MAP-03', label: 'MAP-03 — Penugasan Khusus' },
                        ],
                    },
                    {
                        id: 'box-stg-3',
                        archiveTypeId: 'stg',
                        nomorBox: 'BOX-STG-03',
                        hasVerifiedRack: false,
                        roomId: '',
                        rackId: '',
                        shelfNo: null,
                        locationShort: 'Belum ditempatkan',
                        locationPath: 'BOX-STG-03 (Belum ditempatkan di rak)',
                        folders: [],
                    },
                    {
                        id: 'box-skp-1',
                        archiveTypeId: 'skp',
                        nomorBox: 'BOX-SKP-01',
                        hasVerifiedRack: true,
                        roomId: 'r-02',
                        rackId: 'rak-c',
                        shelfNo: 1,
                        locationShort: 'R-02 / RAK-C / T1',
                        locationPath: 'R-02 (Ruang Arsip Khusus) → RAK-C → Tingkat 1 → BOX-SKP-01',
                        folders: [
                            { id: 'map-skp-1a', kode: 'MAP-A', label: 'MAP-A — Penghapusan Kendaraan' },
                            { id: 'map-skp-1b', kode: 'MAP-B', label: 'MAP-B — Penghapusan Peralatan' },
                        ],
                    },
                    {
                        id: 'box-skp-2',
                        archiveTypeId: 'skp',
                        nomorBox: 'BOX-SKP-02',
                        hasVerifiedRack: true,
                        roomId: 'r-02',
                        rackId: 'rak-c',
                        shelfNo: 2,
                        locationShort: 'R-02 / RAK-C / T2',
                        locationPath: 'R-02 (Ruang Arsip Khusus) → RAK-C → Tingkat 2 → BOX-SKP-02',
                        folders: [],
                    },
                ],
            },
            {
                id: 'unit-2',
                kode: 'UNIT-LAT-02',
                nama: 'Bidang Keuangan & Pelaporan (Latihan)',
                opd: 'BPKAD Provinsi Latihan',
                types: [
                    {
                        id: 'spj',
                        kode: 'SPJ',
                        nama: 'Surat Pertanggungjawaban',
                        schemaFields: [
                            { name: 'kode_kegiatan', label: 'Kode Kegiatan', type: 'text', required: true, placeholder: 'Contoh: KEG-5.02.01' },
                            { name: 'triwulan', label: 'Triwulan Pelaporan', type: 'select', required: true, options: ['Triwulan I', 'Triwulan II', 'Triwulan III', 'Triwulan IV'] },
                        ],
                    },
                ],
                rooms: [
                    {
                        id: 'r-u2-1',
                        kode: 'R-KEU',
                        nama: 'Ruang Arsip Keuangan',
                        racks: [
                            { id: 'rak-k1', kode: 'RAK-K1', levels: 3 },
                        ],
                    },
                ],
                boxes: [
                    {
                        id: 'box-spj-1',
                        archiveTypeId: 'spj',
                        nomorBox: 'BOX-SPJ-01',
                        hasVerifiedRack: true,
                        roomId: 'r-u2-1',
                        rackId: 'rak-k1',
                        shelfNo: 1,
                        locationShort: 'R-KEU / RAK-K1 / T1',
                        locationPath: 'R-KEU (Ruang Arsip Keuangan) → RAK-K1 → Tingkat 1 → BOX-SPJ-01',
                        folders: [
                            { id: 'map-spj-1a', kode: 'MAP-K1', label: 'MAP-K1 — SPJ Rutin' },
                        ],
                    },
                ],
            },
        ],
    };

    global.P3A_DATA = P3A_DATA;
})(typeof window !== 'undefined' ? window : globalThis);
