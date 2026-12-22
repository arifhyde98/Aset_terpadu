<?php

namespace App\Http\Middleware;

use App\Services\Elabel\Dynamic\ArchiveEventLogger;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware resolusi unit pengelola arsip operasional (aktif, teraktivasi, dan masuk daftar pilot)
 * serta verifikasi kesesuaian konteks unit asal formulir pada operasi tulis.
 */
class ResolveArchiveUnit
{
    public const FORM_UNIT_FIELD = '_archive_unit_id';

    public const FORM_UNIT_HEADER = 'X-Archive-Unit-Id';

    public function __construct(
        private ArchiveUnitContext $unitContext,
        private ArchiveEventLogger $events
    ) {}

    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        $unit = $this->unitContext->resolveActiveUnit($request, $request->user(), operationalOnly: true);
        $request->attributes->set('archive_unit', $unit);

        if ($mode === 'required' && $unit === null) {
            $reselectRequired = $this->unitContext->isReselectRequired($request, $request->user());

            $this->logDenied($request, 'pilot_unit_denied', [
                'reselect_required' => $reselectRequired,
            ]);

            $message = $reselectRequired
                ? 'Konteks unit pengelola arsip Anda telah berubah atau dicabut. Pilih ulang unit aktif terlebih dahulu sebelum melanjutkan.'
                : 'Unit pengelola arsip belum dipilih, belum diaktivasi, atau tidak termasuk dalam daftar unit pilot aktif.';

            return $this->reject($request, $message, Response::HTTP_FORBIDDEN);
        }

        // Pada operasi tulis, WAJIB ada konteks unit asal formulir (_archive_unit_id atau X-Archive-Unit-Id)
        // yang valid, konsisten antar sumber, dan cocok dengan unit aktif hasil otorisasi server.
        // Input client tidak pernah dipakai sebagai penentu unit tujuan.
        if ($mode === 'required' && $unit !== null && ! $request->isMethodSafe()) {
            $hasBody = $request->exists(self::FORM_UNIT_FIELD);
            $hasHeader = $request->headers->has(self::FORM_UNIT_HEADER);

            $bodyRaw = $hasBody ? $request->input(self::FORM_UNIT_FIELD) : null;
            $headerRaw = $hasHeader ? $request->header(self::FORM_UNIT_HEADER) : null;

            $bodyEmpty = ! $hasBody || $bodyRaw === null || $bodyRaw === '';
            $headerEmpty = ! $hasHeader || $headerRaw === null || $headerRaw === '';

            if ($bodyEmpty && $headerEmpty) {
                $this->logDenied($request, 'stale_unit_context_denied', [
                    'reason' => 'missing_unit_context',
                    'active_unit_id' => (int) $unit->id,
                ]);

                $message = 'Konteks unit pengelola arsip wajib disertakan pada formulir ini. Muat ulang halaman sebelum menyimpan.';

                return $this->reject($request, $message, Response::HTTP_CONFLICT);
            }

            $bodyId = ! $bodyEmpty ? $this->parsePositiveUnitId($bodyRaw) : null;
            $headerId = ! $headerEmpty ? $this->parsePositiveUnitId($headerRaw) : null;

            if ((! $bodyEmpty && $bodyId === null) || (! $headerEmpty && $headerId === null)) {
                $this->logDenied($request, 'stale_unit_context_denied', [
                    'reason' => 'invalid_unit_context',
                    'active_unit_id' => (int) $unit->id,
                ]);

                $message = 'Konteks unit pengelola arsip tidak valid. Muat ulang halaman formulir sebelum menyimpan.';

                return $this->reject($request, $message, Response::HTTP_CONFLICT);
            }

            if ($bodyId !== null && $headerId !== null && $bodyId !== $headerId) {
                $this->logDenied($request, 'stale_unit_context_denied', [
                    'reason' => 'conflicting_unit_context',
                    'body_unit_id' => $bodyId,
                    'header_unit_id' => $headerId,
                    'active_unit_id' => (int) $unit->id,
                ]);

                $message = 'Konteks unit pada formulir dan header tidak selaras. Muat ulang halaman formulir sebelum menyimpan.';

                return $this->reject($request, $message, Response::HTTP_CONFLICT);
            }

            $submittedUnitId = $bodyId ?? $headerId;

            if ($submittedUnitId !== (int) $unit->id) {
                $this->logDenied($request, 'stale_unit_context_denied', [
                    'reason' => 'unit_context_mismatch',
                    'submitted_unit_id' => $submittedUnitId,
                    'active_unit_id' => (int) $unit->id,
                ]);

                $message = 'Formulir ini dibuka pada unit pengelola arsip yang berbeda dari unit aktif saat ini. Muat ulang halaman formulir sebelum menyimpan.';

                return $this->reject($request, $message, Response::HTTP_CONFLICT);
            }
        }

        return $next($request);
    }

    private function parsePositiveUnitId(mixed $raw): ?int
    {
        if (is_int($raw)) {
            return $raw > 0 ? $raw : null;
        }

        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed !== '' && ctype_digit($trimmed)) {
                $value = (int) $trimmed;

                return $value > 0 ? $value : null;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function logDenied(Request $request, string $action, array $extra = []): void
    {
        try {
            $this->events->log(
                action: $action,
                subjectType: 'route',
                subjectId: null,
                unitId: null,
                oldData: null,
                newData: array_merge([
                    'method' => $request->method(),
                    'path' => '/'.ltrim($request->path(), '/'),
                    'route' => $request->route()?->getName(),
                ], $extra),
                actor: $request->user()
            );
        } catch (\Throwable) {
            // Jangan gagalkan respons penolakan bila pencatatan event gagal
        }
    }

    private function reject(Request $request, string $message, int $status): Response
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        if ($request->routeIs('elabel.dashboard')) {
            abort($status, $message);
        }

        return redirect()->route('elabel.dashboard')->with('error', $message);
    }
}
