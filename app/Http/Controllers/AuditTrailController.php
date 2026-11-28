<?php

namespace App\Http\Controllers;

use App\Models\AuditTrail;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AuditTrailController extends Controller
{
    private const PILIHAN_PER_HALAMAN = [20, 50, 100];

    // [ADMIN / SYSTEM] Menampilkan Log Forensik Pergerakan Sistem
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $modul = filled($request->query('modul')) ? (string) $request->query('modul') : null;
        $aksi = filled($request->query('aksi')) ? (string) $request->query('aksi') : null;
        $perPage = in_array((int) $request->query('per_page'), self::PILIHAN_PER_HALAMAN, true)
            ? (int) $request->query('per_page')
            : self::PILIHAN_PER_HALAMAN[0];

        $logs = AuditTrail::with('user')
            ->when($search !== '', function ($query) use ($search) {
                // Escape wildcard LIKE agar input user diperlakukan sebagai teks biasa
                $kata = '%'.addcslashes($search, '\\%_').'%';
                // Dibungkus satu grup agar orWhere tidak mengabaikan filter lain
                $query->where(function ($q) use ($kata) {
                    $q->where('modul', 'like', $kata)
                        ->orWhere('aksi', 'like', $kata)
                        ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $kata));
                });
            })
            ->when($modul !== null, fn ($query) => $query->where('modul', $modul))
            ->when($aksi !== null, fn ($query) => $query->where('aksi', $aksi))
            ->orderBy('waktu', 'desc')
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('AuditTrail/Index', [
            'logs' => $logs,
            'filters' => [
                'search' => $search,
                'modul' => $modul ?? '',
                'aksi' => $aksi ?? '',
                'per_page' => $perPage,
            ],
            'pilihanPerHalaman' => self::PILIHAN_PER_HALAMAN,
            // Opsi dropdown diambil dari nilai yang benar-benar tercatat
            'moduls' => AuditTrail::whereNotNull('modul')->distinct()->orderBy('modul')->pluck('modul'),
            'aksis' => AuditTrail::whereNotNull('aksi')->distinct()->orderBy('aksi')->pluck('aksi'),
        ]);
    }
}
