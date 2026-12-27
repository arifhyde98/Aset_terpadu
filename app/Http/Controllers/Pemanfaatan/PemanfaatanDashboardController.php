<?php

namespace App\Http\Controllers\Pemanfaatan;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Http\Controllers\Controller;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Services\Pemanfaatan\PemanfaatanService;
use Carbon\Carbon;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class PemanfaatanDashboardController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly PemanfaatanService $service
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
        ];
    }

    public function index(): View
    {
        $stats = $this->service->getDashboardStats(auth()->user());
        $bentukList = BentukPemanfaatan::cases();

        $segeraBerakhir = PemanfaatanBmd::with(['opd', 'mitra'])
            ->where('status', StatusPemanfaatan::AKTIF)
            ->whereNotNull('tanggal_selesai')
            ->where('tanggal_selesai', '<=', Carbon::today()->addDays(90))
            ->orderBy('tanggal_selesai')
            ->limit(10)
            ->get();

        $terbaru = PemanfaatanBmd::with(['opd', 'mitra', 'objek'])
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        return view('pemanfaatan.dashboard', compact(
            'stats',
            'bentukList',
            'segeraBerakhir',
            'terbaru'
        ));
    }
}
