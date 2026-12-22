<?php

namespace App\Casts;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Cast timestamp UTC eksplisit agar penyimpanan dan pembacaan tetap konsisten UTC
 * tanpa mengubah timezone global aplikasi (Asia/Makassar).
 */
class UtcDatetimeCast implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return Carbon::instance($value)->utc();
        }

        return Carbon::parse((string) $value, 'UTC');
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof CarbonInterface) {
            return $value->copy()->utc()->format('Y-m-d H:i:s');
        }

        return CarbonImmutable::parse((string) $value, config('app.timezone', 'UTC'))
            ->utc()
            ->format('Y-m-d H:i:s');
    }
}
