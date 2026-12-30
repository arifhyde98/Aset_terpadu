<?php

namespace App\Services;

/**
 * Utilitas sanitasi data sensitif terpusat (Tahap 1A R2.1 + Tahap 1B B3).
 *
 * Digunakan bersama oleh ActivityLogService (jalur baca) dan
 * ActivityRecordingService (jalur tulis) agar aturan penyamaran 100% identik.
 */
final class ActivitySanitizer
{
    public const MAX_SANITIZE_DEPTH = 20;
    public const REDACTED_VALUE = '[DISAMARKAN]';

    /** @var array<int, string> */
    public const SENSITIVE_SUBSTRINGS = [
        'password',
        'passwd',
        'secret',
        'token',
        'api_key',
        'private_key',
        'authorization',
        'credential',
        'passphrase',
        'session_id',
        'phpsessid',
        'set_cookie',
    ];

    /** @var array<int, string> */
    public const SENSITIVE_SEGMENTS = [
        'pwd',
        'pin',
        'otp',
        'cookie',
        'jwt',
        'bearer',
    ];

    /**
     * @return list<string>
     */
    public static function sensitiveSpellings(): array
    {
        static $spellings = null;

        return $spellings ??= array_values(array_unique(array_merge(
            self::SENSITIVE_SUBSTRINGS,
            str_replace('_', '-', self::SENSITIVE_SUBSTRINGS),
            str_replace('_', '', self::SENSITIVE_SUBSTRINGS),
        )));
    }

    public static function isSensitiveKey(string $key): bool
    {
        $normalized = strtolower(trim($key));
        if ($normalized === '') {
            return false;
        }

        foreach (self::sensitiveSpellings() as $needle) {
            if (str_contains($normalized, $needle)) {
                return true;
            }
        }

        $segments = preg_split('/[^a-z0-9]+/i', $normalized) ?: [];
        foreach ($segments as $segment) {
            if (in_array($segment, self::SENSITIVE_SEGMENTS, true)) {
                return true;
            }
        }

        return false;
    }

    public static function sanitizePayload(mixed $value, int $depth = 0): mixed
    {
        if ($depth >= self::MAX_SANITIZE_DEPTH) {
            return '[TERPOTONG: KEDALAMAN MAKSIMUM]';
        }

        if (is_array($value)) {
            $sanitized = [];
            foreach ($value as $k => $v) {
                if (is_string($k) && self::isSensitiveKey($k)) {
                    $sanitized[$k] = self::REDACTED_VALUE;
                } else {
                    $sanitized[$k] = self::sanitizePayload($v, $depth + 1);
                }
            }

            return $sanitized;
        }

        if (is_object($value)) {
            return self::sanitizePayload((array) $value, $depth + 1);
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if (
                strlen($trimmed) >= 2
                && (($trimmed[0] === '{' && str_ends_with($trimmed, '}')) || ($trimmed[0] === '[' && str_ends_with($trimmed, ']')))
            ) {
                $nested = json_decode($trimmed, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($nested)) {
                    $sanitizedNested = self::sanitizePayload($nested, $depth + 1);
                    return json_encode($sanitizedNested, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            return self::sanitizeInlineText($value);
        }

        return $value;
    }

    public static function sanitizeInlineText(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $text = preg_replace_callback(
            '/\b(Bearer|Basic)\s+(?:"([^"]+)"|\'([^\']+)\'|([A-Za-z0-9\-._~+\/=]{6,}))/i',
            static function (array $m): string {
                if (isset($m[2]) && $m[2] !== '') {
                    return $m[1] . ' "' . self::REDACTED_VALUE . '"';
                }
                if (isset($m[3]) && $m[3] !== '') {
                    return $m[1] . " '" . self::REDACTED_VALUE . "'";
                }
                return $m[1] . ' ' . self::REDACTED_VALUE;
            },
            $text
        ) ?? $text;

        $subParts = implode('|', self::sensitiveSpellings());
        $segParts = implode('|', self::SENSITIVE_SEGMENTS);
        $keyExpr = "(?:[A-Za-z0-9_\\-]{0,32}(?:{$subParts})[A-Za-z0-9_\\-]{0,32}|(?:[A-Za-z0-9_\\-]{0,32}[_\\-])?(?:{$segParts})(?:[_\\-][A-Za-z0-9_\\-]{0,32})?)";

        $pattern = '/(?<![A-Za-z0-9_\-])(["\']?)(' . $keyExpr . ')\1(\s*(?:=>|:=|=|:)\s*)(?:"((?:\\\\.|[^"\\\\])*)"|\'((?:\\\\.|[^\'\\\\])*)\'|([^\s,;\]\)\}"\'&]+))/i';

        return preg_replace_callback(
            $pattern,
            static function (array $m): string {
                $keyQuote = $m[1];
                $key = $m[2];
                $sep = $m[3];
                $afterSep = substr($m[0], strlen($keyQuote . $key . $keyQuote . $sep));

                if (str_starts_with($afterSep, '"')) {
                    return $keyQuote . $key . $keyQuote . $sep . '"' . self::REDACTED_VALUE . '"';
                }
                if (str_starts_with($afterSep, "'")) {
                    return $keyQuote . $key . $keyQuote . $sep . "'" . self::REDACTED_VALUE . "'";
                }

                return $keyQuote . $key . $keyQuote . $sep . self::REDACTED_VALUE;
            },
            $text
        ) ?? $text;
    }
}
