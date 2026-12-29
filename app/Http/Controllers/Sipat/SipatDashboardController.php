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
        $data = $this->sipatService->getDashboardStats();

        if (request()->ajax()) {
            return response()->json($data);
        }

        return view('sipat.dashboard', $data);
    }
}
