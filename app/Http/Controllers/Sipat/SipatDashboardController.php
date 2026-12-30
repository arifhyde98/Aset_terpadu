<?php

namespace App\Http\Controllers\Sipat;

use App\Http\Controllers\Controller;
use App\Services\Sipat\SipatService;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class SipatDashboardController extends Controller implements HasMiddleware
{
    protected $sipatService;

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
        ];
    }

    public function __construct(SipatService $sipatService)
    {
        $this->sipatService = $sipatService;
    }

    public function index()
    {
        $data = $this->sipatService->getDashboardStats(auth()->user());

        if (request()->ajax() || request()->expectsJson()) {
            return response()->json($data, 200, [
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return response()
            ->view('sipat.dashboard', $data)
            ->withHeaders([
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ]);
    }
}
