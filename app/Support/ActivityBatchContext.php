<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Konteks eksekusi batch untuk mencegah pencatatan ganda oleh Observer
 * selama operasi massal atau rekonsiliasi lintas modul, serta membawa
 * correlation_id yang konsisten.
 */
final class ActivityBatchContext
{
    private int $suppressDepth = 0;

    /** @var array<int, string> */
    private array $correlationStack = [];

    public function isSuppressed(): bool
    {
        return $this->suppressDepth > 0;
    }

    public function currentCorrelationId(): ?string
    {
        if (empty($this->correlationStack)) {
            return null;
        }

        return $this->correlationStack[array_key_last($this->correlationStack)];
    }

    /**
     * Menjalankan callback dengan Observer pencatatan ditekan (mencegah duplikasi per baris)
     * dan tetap menyediakan correlation_id untuk entri ringkasan batch.
     *
     * @template TReturn
     * @param  callable(string): TReturn  $callback
     * @return TReturn
     */
    public function suppress(callable $callback, ?string $correlationId = null): mixed
    {
        $cid = ($correlationId !== null && trim($correlationId) !== '') ? trim($correlationId) : (string) Str::uuid();
        $this->suppressDepth++;
        $this->correlationStack[] = $cid;

        try {
            return $callback($cid);
        } finally {
            array_pop($this->correlationStack);
            $this->suppressDepth = max(0, $this->suppressDepth - 1);
        }
    }

    /**
     * Menjalankan callback dengan correlation_id aktif tanpa menekan Observer.
     *
     * @template TReturn
     * @param  callable(string): TReturn  $callback
     * @return TReturn
     */
    public function withCorrelation(callable $callback, ?string $correlationId = null): mixed
    {
        $cid = ($correlationId !== null && trim($correlationId) !== '') ? trim($correlationId) : (string) Str::uuid();
        $this->correlationStack[] = $cid;

        try {
            return $callback($cid);
        } finally {
            array_pop($this->correlationStack);
        }
    }
}
