<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Tahap 1B Paket B2 — Konfigurasi Prototipe (Default NON-AKTIF)
    |--------------------------------------------------------------------------
    |
    | Seluruh kemampuan B2 bersifat opt-in dan tidak aktif secara default agar
    | kompatibel penuh dengan jalur produksi B1. Jangan mengaktifkan pada
    | produksi sebelum persetujuan Direktur dan Pemilik Sistem.
    |
    */
    'enabled' => (bool) env('ACTIVITY_B2_ENABLED', false),

    'use_projection_search' => (bool) env('ACTIVITY_B2_USE_PROJECTION_SEARCH', false),

    // Mode pengujian pencarian B2.4: 'like' | 'ft_standard' | 'ft_ngram_hybrid'
    'projection_search_mode' => env('ACTIVITY_B2_PROJECTION_SEARCH_MODE', 'like'),

    'sanitizer_version' => 'r2.1-v1',

    'fallback_channel' => env('ACTIVITY_B2_FALLBACK_CHANNEL', 'audit_fallback'),

    'journal_lock_timeout_seconds' => (int) env('ACTIVITY_B2_JOURNAL_LOCK_TIMEOUT', 5),

    'default_retention_timezone' => env('ACTIVITY_B2_RETENTION_TIMEZONE', 'Asia/Makassar'),
];
