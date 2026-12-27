<?php

namespace App\Http\Controllers\Pemanfaatan;

use App\Http\Controllers\Controller;
use App\Http\Requests\Pemanfaatan\StoreMitraRequest;
use App\Models\Pemanfaatan\PemanfaatanMitra;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class PemanfaatanMitraController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin,admin'),
        ];
    }

    public function index(Request $request): View
    {
        $query = PemanfaatanMitra::withCount('pemanfaatan');

        if ($request->filled('search')) {
            $s = trim($request->string('search')->toString());
            $query->where(function ($q) use ($s) {
                $q->where('nama_mitra', 'like', "%{$s}%")
                    ->orWhere('npwp_nik', 'like', "%{$s}%")
                    ->orWhere('nama_penanggung_jawab', 'like', "%{$s}%");
            });
        }

        if ($request->filled('jenis_mitra')) {
            $query->where('jenis_mitra', $request->string('jenis_mitra')->toString());
        }

        $mitras = $query->orderBy('nama_mitra')->paginate(20)->withQueryString();
        $jenisMitraList = PemanfaatanMitra::JENIS_MITRA;

        return view('pemanfaatan.mitra.index', compact('mitras', 'jenisMitraList'));
    }

    public function store(StoreMitraRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['aktif'] = $request->boolean('aktif', true);
        $data['created_by'] = auth()->id();

        PemanfaatanMitra::create($data);

        return back()->with('success', 'Master Mitra Pemanfaatan berhasil ditambahkan.');
    }

    public function update(StoreMitraRequest $request, PemanfaatanMitra $mitra): RedirectResponse
    {
        $data = $request->validated();
        $data['aktif'] = $request->boolean('aktif', true);

        $mitra->update($data);

        return back()->with('success', 'Data Mitra Pemanfaatan berhasil diperbarui.');
    }

    public function destroy(PemanfaatanMitra $mitra): RedirectResponse
    {
        if ($mitra->pemanfaatan()->exists()) {
            return back()->with('error', 'Mitra tidak dapat dihapus karena masih terhubung dengan data Pemanfaatan BMD.');
        }

        $mitra->delete();

        return back()->with('success', 'Data Mitra Pemanfaatan berhasil dihapus.');
    }
}
