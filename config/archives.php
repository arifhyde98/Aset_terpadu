<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sakelar Fitur Manajemen Arsip Bidang
    |--------------------------------------------------------------------------
    |
    | Secara bawaan bernilai false agar rute lama, menu lama, dan hak akses
    | yang sedang berjalan tetap terjaga hingga unit pilot siap diaktifkan.
    */
    'enabled' => filter_var(env('ARSIP_BIDANG_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    /*
    |--------------------------------------------------------------------------
    | Daftar ID Unit Pilot
    |--------------------------------------------------------------------------
    |
    | Daftar ID unit pengelola arsip yang diizinkan memakai fitur baru
    | (dipisahkan koma di env, contoh: "1,2"). Daftar kosong menutup akses baru.
    */
    'pilot_unit_ids' => array_values(array_unique(array_filter(
        array_map(
            static fn (string $id): int => (int) trim($id),
            explode(',', (string) env('ARSIP_BIDANG_PILOT_UNITS', ''))
        ),
        static fn (int $id): bool => $id > 0
    ))),

    /*
    |--------------------------------------------------------------------------
    | Sakelar Sub-Fitur Arsip Bidang (Independen dari Pilot A0-A5)
    |--------------------------------------------------------------------------
    |
    | Sub-fitur lanjutan seperti Berkas Kegiatan (A6.1) secara bawaan nonaktif
    | sehingga dapat diaktifkan bertahap tanpa mengganggu operasional A0-A5.
    */
    'features' => [
        'dossier' => filter_var(env('ARSIP_BIDANG_DOSSIER_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'dossier_template' => filter_var(env('ARSIP_BIDANG_DOSSIER_TEMPLATE_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'inventory' => filter_var(env('ARSIP_BIDANG_INVENTORY_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'batch' => filter_var(env('ARSIP_BIDANG_BATCH_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'reports' => filter_var(env('ARSIP_BIDANG_REPORTS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'retention' => filter_var(env('ARSIP_BIDANG_RETENTION_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Batas Sistem Penyimpanan & Unggahan Arsip Dinamis
    |--------------------------------------------------------------------------
    */
    'storage' => [
        'disk' => 'local',
        'directory' => 'dynamic',
        'backup_reader' => env('ARSIP_BACKUP_READER'),
        'max_upload_bytes' => (int) env('ARSIP_BIDANG_MAX_UPLOAD_BYTES', 20 * 1024 * 1024),
        'allowed_mimes' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],
];
