<?php

namespace App\Http\Middleware;

use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware resolusi unit pengelola arsip aktif khusus operasi arsip dinamis.
 */
class ResolveArchiveUnit
{
    public function __construct(private ArchiveUnitContext $unitContext) {}

    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        $unit = $this->unitContext->resolveActiveUnit($request, $request->user());
        $request->attributes->set('archive_unit', $unit);

        if ($mode === 'required' && $unit === null) {
            $message = 'Pilih unit pengelola arsip aktif terlebih dahulu atau hubungi Superadmin untuk penugasan unit.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], Response::HTTP_FORBIDDEN);
            }

            return redirect()->route('elabel.dashboard')->with('error', $message);
        }

        return $next($request);
    }
}
