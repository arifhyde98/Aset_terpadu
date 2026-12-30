<?php

namespace Tests\Unit;

use App\Services\ActivityLogService;
use PHPUnit\Framework\TestCase;

class ActivityLogServiceTest extends TestCase
{
    private ActivityLogService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ActivityLogService();
    }

    public function test_module_classification_rules_respect_module_key_and_detect_conflicts(): void
    {
        // E-RANDIS dengan kata 'sertifikat'/'sipat'/'aset tanah' tetap erandis
        $this->assertSame('erandis', $this->service->resolveActivityModuleKey('erandis', 1));
        $this->assertSame('erandis', $this->service->resolveActivityModuleKey('erandis', null));
        $this->assertSame('erandis', $this->service->resolveActivityModuleKey('  ERANDIS  ', 1));

        // Pemanfaatan BMD memakai module_id = 2 (MODULE_SIPAT) tetap pemanfaatan
        $this->assertSame('pemanfaatan', $this->service->resolveActivityModuleKey('pemanfaatan', 2));
        $this->assertSame('pemanfaatan', $this->service->resolveActivityModuleKey('Pemanfaatan', 1));
        $this->assertSame('pemanfaatan', $this->service->resolveActivityModuleKey('pemanfaatan', null));

        // SIPAT dan eLABEL
        $this->assertSame('sipat', $this->service->resolveActivityModuleKey('sipat', 2));
        $this->assertSame('sipat', $this->service->resolveActivityModuleKey('sipat', null));
        $this->assertSame('elabel', $this->service->resolveActivityModuleKey('elabel', 3));

        // Konflik module_key=erandis namun module_id != 1 -> other
        $this->assertSame('other', $this->service->resolveActivityModuleKey('erandis', 2));
        $this->assertSame('other', $this->service->resolveActivityModuleKey('erandis', 3));

        // Nilai asing atau modul lain -> other
        $this->assertSame('other', $this->service->resolveActivityModuleKey('bangunan', 4));
        $this->assertSame('other', $this->service->resolveActivityModuleKey('unknown_mod', 1));

        // Fallback ketika module_key kosong/null -> berdasarkan module_id
        $this->assertSame('erandis', $this->service->resolveActivityModuleKey(null, 1));
        $this->assertSame('sipat', $this->service->resolveActivityModuleKey('', 2));
        $this->assertSame('elabel', $this->service->resolveActivityModuleKey('   ', 3));
        $this->assertSame('other', $this->service->resolveActivityModuleKey(null, 4));
        $this->assertSame('other', $this->service->resolveActivityModuleKey(null, null));
    }

    public function test_recursive_sanitization_redacts_sensitive_keys_and_preserves_types_and_domain_fields(): void
    {
        $payload = [
            'password' => 'rahasia-1',
            'password_confirmation' => 'rahasia-1',
            'plain_password' => 'rahasia-plain',
            'remember_token' => 'rem-123',
            'token' => 'tok-123',
            'api_token' => 'api-tok',
            'access_token' => 'acc-tok',
            'refresh_token' => 'ref-tok',
            'secret' => 'sec-123',
            'authorization' => 'Bearer eyJhbGciOiJIUzI1NiJ9.payload.sig',
            'api_key' => 'sk-test-123456',
            'private_key' => '-----BEGIN PRIVATE KEY-----',
            'nested' => [
                'client_secret' => 'nested-secret',
                'otp' => '998877',
                'pin' => '1234',
                'items' => [
                    ['jwt' => 'abc.def.ghi', 'label' => 'Item Aman'],
                ],
            ],
            'embedded_json' => json_encode(['api_token' => 'hidden-json-tok', 'count' => 0]),
            'note_inline' => 'Login header Bearer abcdefgh12345678 dan password=supersecret!',
            // Field domain yang TIDAK boleh ikut disamarkan
            'nama_pimpinan' => 'H. Ahmad',
            'nip_pimpinan' => '197001011995011001',
            'ba_pinjam_path' => 'peminjaman/ba-01.pdf',
            'pinjam_fisik' => true,
            // Pembeda tipe data
            'val_null' => null,
            'val_false' => false,
            'val_true' => true,
            'val_zero' => 0,
            'val_empty' => '',
        ];

        $result = $this->service->sanitizePayload($payload);

        foreach ([
            'password', 'password_confirmation', 'plain_password', 'remember_token',
            'token', 'api_token', 'access_token', 'refresh_token',
            'secret', 'authorization', 'api_key', 'private_key',
        ] as $sensitiveKey) {
            $this->assertSame('[DISAMARKAN]', $result[$sensitiveKey], "Key {$sensitiveKey} wajib disamarkan");
        }

        $this->assertSame('[DISAMARKAN]', $result['nested']['client_secret']);
        $this->assertSame('[DISAMARKAN]', $result['nested']['otp']);
        $this->assertSame('[DISAMARKAN]', $result['nested']['pin']);
        $this->assertSame('[DISAMARKAN]', $result['nested']['items'][0]['jwt']);
        $this->assertSame('Item Aman', $result['nested']['items'][0]['label']);

        $decodedEmbedded = json_decode($result['embedded_json'], true);
        $this->assertSame('[DISAMARKAN]', $decodedEmbedded['api_token']);
        $this->assertSame(0, $decodedEmbedded['count']);

        $this->assertStringNotContainsString('abcdefgh12345678', $result['note_inline']);
        $this->assertStringNotContainsString('supersecret', $result['note_inline']);
        $this->assertStringContainsString('[DISAMARKAN]', $result['note_inline']);

        // Domain non-sensitif tetap utuh
        $this->assertSame('H. Ahmad', $result['nama_pimpinan']);
        $this->assertSame('197001011995011001', $result['nip_pimpinan']);
        $this->assertSame('peminjaman/ba-01.pdf', $result['ba_pinjam_path']);
        $this->assertTrue($result['pinjam_fisik']);

        // Tipe primitif tetap terjaga
        $this->assertNull($result['val_null']);
        $this->assertFalse($result['val_false']);
        $this->assertTrue($result['val_true']);
        $this->assertSame(0, $result['val_zero']);
        $this->assertSame('', $result['val_empty']);
    }

    public function test_decode_payload_handles_empty_valid_and_invalid_json(): void
    {
        $this->assertSame(['status' => 'empty', 'data' => null], $this->service->decodePayload(null));
        $this->assertSame(['status' => 'empty', 'data' => null], $this->service->decodePayload('   '));

        $broken = $this->service->decodePayload('{"password":"leak-me-if-exposed"');
        $this->assertSame('invalid_json', $broken['status']);
        $this->assertNull($broken['data']);

        $valid = $this->service->decodePayload('{"count":0,"flag":false,"token":"abc"}');
        $this->assertSame('valid', $valid['status']);
        $this->assertSame(0, $valid['data']['count']);
        $this->assertFalse($valid['data']['flag']);
        $this->assertSame('[DISAMARKAN]', $valid['data']['token']);
    }

    public function test_audit_log_description_formatting_and_broken_json_safety(): void
    {
        $createTanah = (object) [
            'action' => 'create',
            'entity' => 'aset_tanah',
            'entity_id' => 42,
            'old_data' => null,
            'new_data' => json_encode(['nama_aset' => 'Tanah Kantor Camat']),
        ];
        $this->assertSame(
            'Menambahkan data aset tanah: Tanah Kantor Camat [Data Lama ID: 42]',
            $this->service->formatAuditLogDescription($createTanah)
        );

        $deleteOpd = (object) [
            'action' => 'delete',
            'entity' => 'opd',
            'entity_id' => 7,
            'old_data' => json_encode(['nama' => 'Dinas Pekerjaan Umum']),
            'new_data' => null,
        ];
        $this->assertSame(
            'Menghapus data master data OPD: Dinas Pekerjaan Umum [Data Lama ID: 7]',
            $this->service->formatAuditLogDescription($deleteOpd)
        );

        $brokenJson = (object) [
            'action' => 'update',
            'entity' => 'aset_tanah',
            'entity_id' => 99,
            'old_data' => null,
            'new_data' => '{bukan json valid',
        ];
        $this->assertSame(
            'Memperbarui data aset tanah [Data Lama ID: 99]',
            $this->service->formatAuditLogDescription($brokenJson)
        );
    }

    public function test_escape_like_escapes_sql_wildcards(): void
    {
        $this->assertSame('100!% tanah!_baru!!', $this->service->escapeLike('100% tanah_baru!'));
    }

    public function test_inline_text_sanitization_covers_token_variants_and_preserves_normal_text(): void
    {
        $cases = [
            'Verifikasi token=SYNTH_TOK_EQ_123 selesai' => 'SYNTH_TOK_EQ_123',
            'Header Token: SYNTH_TOK_COLON_456 aktif' => 'SYNTH_TOK_COLON_456',
            "Konfig API-Key => 'SYNTH_APIKEY_ARROW_789'" => 'SYNTH_APIKEY_ARROW_789',
            'Auth access_token="SYNTH ACCESS SPACES 111" dikirim' => 'SYNTH ACCESS SPACES 111',
            'Authorization: Bearer eyJ_SYNTH_BEARER_222.abc.def' => 'eyJ_SYNTH_BEARER_222',
            'Verifikasi otp=654321 pin: 9876 selesai' => '654321',
            'Payload {"token": "SYNTH_NESTED_JSON_TOK", "nama": "Aman"}' => 'SYNTH_NESTED_JSON_TOK',
            "Ref {'refresh_token': 'SYNTH_SINGLE_QUOTE_TOK'}" => 'SYNTH_SINGLE_QUOTE_TOK',
        ];

        foreach ($cases as $input => $secret) {
            $sanitized = $this->service->sanitizeInlineText($input);
            $this->assertStringNotContainsString($secret, $sanitized, "Rahasia '{$secret}' bocor pada: {$sanitized}");
            $this->assertStringContainsString('[DISAMARKAN]', $sanitized);
        }

        // Pin pada kasus otp+pin juga harus ikut tersamarkan
        $this->assertStringNotContainsString('9876', $this->service->sanitizeInlineText('Verifikasi otp=654321 pin: 9876 selesai'));

        // Tes positif: teks domain biasa tidak rusak
        $safe = 'Memperbarui aset tanah NIB: 12345 milik nama_pimpinan: H. Ahmad (Aman)';
        $this->assertSame($safe, $this->service->sanitizeInlineText($safe));

        $safeNested = $this->service->sanitizeInlineText('Payload {"token": "SYNTH_NESTED_JSON_TOK", "nama": "Aman"}');
        $this->assertStringContainsString('"nama": "Aman"', $safeNested);

        $safePhrase = 'Reset password akun admin@example.com berhasil';
        $this->assertSame($safePhrase, $this->service->sanitizeInlineText($safePhrase));

        // R2.1: awalan kalimat / label nonsensitif tidak boleh menutup sanitasi nilai sensitif di belakangnya
        $r2Cases = [
            'Verifikasi: token=CONTOHUJI' => ['CONTOHUJI'],
            'Catatan: password=CONTOH_PW' => ['CONTOH_PW'],
            'pesan="Verifikasi: api_key=CONTOH_KEY"' => ['CONTOH_KEY'],
            'Info: https://host/cb?ok=1&token=CONTOH_URL&x=2' => ['CONTOH_URL'],
            'Payload: {"nested": {"token": "CONTOH_NESTED", "nama": "Aman"}}' => ['CONTOH_NESTED'],
            'Header: Authorization: Bearer CONTOH_BEARER_TOKEN_123' => ['CONTOH_BEARER_TOKEN_123'],
        ];

        foreach ($r2Cases as $input => $secrets) {
            $sanitized = $this->service->sanitizeInlineText($input);
            foreach ($secrets as $secret) {
                $this->assertStringNotContainsString($secret, $sanitized, "R2.1 rahasia '{$secret}' bocor pada: {$sanitized}");
            }
            $this->assertStringContainsString('[DISAMARKAN]', $sanitized);
        }

        // Pastikan nilai nonsensitif pada URL dan JSON bersarang tetap utuh
        $urlSanitized = $this->service->sanitizeInlineText('Info: https://host/cb?ok=1&token=CONTOH_URL&x=2');
        $this->assertStringContainsString('ok=1', $urlSanitized);
        $this->assertStringContainsString('&x=2', $urlSanitized);

        $nestedSanitized = $this->service->sanitizeInlineText('Payload: {"nested": {"token": "CONTOH_NESTED", "nama": "Aman"}}');
        $this->assertStringContainsString('"nama": "Aman"', $nestedSanitized);
    }

    public function test_explicit_action_and_neutral_payload_labels(): void
    {
        $this->assertSame('Pembaruan Data', $this->service->resolveExplicitAction('update')['label']);
        $this->assertSame('update', $this->service->resolveExplicitAction('edit')['key']);
        $this->assertSame('Penambahan Data', $this->service->resolveExplicitAction('create')['label']);
        $this->assertSame('Penghapusan Data', $this->service->resolveExplicitAction('destroy')['label']);
        $this->assertNull($this->service->resolveExplicitAction('info')['label']);
        $this->assertNull($this->service->resolveExplicitAction('warning')['label']);
        $this->assertNull($this->service->resolveExplicitAction('success')['label']);
        $this->assertNull($this->service->resolveExplicitAction('danger')['label']);

        $this->assertSame('Perbandingan', $this->service->resolvePayloadLabel(true, true));
        $this->assertSame('Data sesudah', $this->service->resolvePayloadLabel(false, true));
        $this->assertSame('Data sebelum', $this->service->resolvePayloadLabel(true, false));
        $this->assertSame('Pesan Log', $this->service->resolvePayloadLabel(false, false));
    }
}
