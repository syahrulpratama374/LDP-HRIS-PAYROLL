<?php

namespace App\Http\Controllers;

use App\Models\Departemen;
use App\Models\Pengumuman;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class PengumumanController extends Controller
{
    // [ADMIN / DIREKTUR / HC] Menampilkan daftar pengumuman yang pernah dibuat
    public function index()
    {
        // Props hanya kolom yang ditampilkan (SRS 22 T10): tanpa data akun pembuat
        $pengumumans = Pengumuman::orderBy('created_at', 'desc')
            ->get(['id', 'judul', 'tipe_banner', 'target_audiens', 'tgl_mulai', 'tgl_selesai'])
            ->map(fn (Pengumuman $p) => $p->only(['id', 'judul', 'tipe_banner', 'target_audiens', 'tgl_mulai', 'tgl_selesai']));

        return Inertia::render('Pengumuman/Index', [
            'pengumumans' => $pengumumans,
        ]);
    }

    // [ADMIN / DIREKTUR / HC] Menampilkan form pembuatan pengumuman
    public function create()
    {
        // Ambil data departemen untuk opsi target spesifik
        $departemens = Departemen::orderBy('nama_departemen')->get(['id', 'nama_departemen'])
            ->map(fn (Departemen $d) => $d->only(['id', 'nama_departemen']));

        return Inertia::render('Pengumuman/Create', [
            'departemens' => $departemens,
        ]);
    }

    // [ADMIN / DIREKTUR / HC] Menyimpan pengumuman (Broadcast)
    public function store(Request $request)
    {
        $request->validate([
            'judul' => 'required|string|max:255',
            'konten' => 'required|string',
            'target_audiens' => 'required|string',
            'tgl_mulai' => 'required|date',
            'tgl_selesai' => 'required|date|after_or_equal:tgl_mulai',
            'tipe_banner' => ['required', Rule::in(Pengumuman::TIPE)],
        ]);

        Pengumuman::create([
            'judul' => $request->judul,
            'konten' => $request->konten,
            'pembuat_id' => Auth::id(),
            'target_audiens' => $request->target_audiens,
            'tgl_mulai' => $request->tgl_mulai,
            'tgl_selesai' => $request->tgl_selesai,
            'tipe_banner' => $request->tipe_banner,
            'is_aktif' => true,
        ]);

        return redirect()->route('pengumuman.index')->with('success', 'Pengumuman berhasil disiarkan.');
    }

    // [ADMIN / DIREKTUR / HC] Mematikan / Menghapus pengumuman secara paksa
    public function destroy($id)
    {
        $pengumuman = Pengumuman::findOrFail($id);
        $pengumuman->delete();

        return redirect()->back()->with('success', 'Pengumuman berhasil dicabut.');
    }

    // =========================================================================
    // FUNGSI INI AKAN DIPANGGIL OLEH DASHBOARD CONTROLLER UNTUK MENAMPILKAN BANNER
    // =========================================================================
    public static function getPengumumanAktif($departemenId = null)
    {
        $hariIni = Carbon::today('Asia/Jakarta')->toDateString();

        $query = Pengumuman::where('is_aktif', true)
            ->where('tgl_mulai', '<=', $hariIni)
            ->where('tgl_selesai', '>=', $hariIni);

        // Filter Target: Ambil yang Global ATAU yang sesuai dengan Departemen user
        if ($departemenId) {
            $query->where(function ($q) use ($departemenId) {
                $q->where('target_audiens', 'Global')
                    ->orWhere('target_audiens', (string) $departemenId);
            });
        } else {
            $query->where('target_audiens', 'Global');
        }

        // Hanya kolom yang ditampilkan di papan pengumuman dashboard + nama pembuat (SRS 22 T10)
        // Urutan tampil (K6): tipe (Penting paling atas), lalu hari dibuat terbaru, lalu yang berakhir paling dekat
        // (beberapa pengingat dari satu jalan perintah harian: jatuh tempo terdekat di atas), lalu terbaru.
        // Dashboard eksekutif mengambil 4 teratas; dashboard Supervisor/Karyawan mempertahankan urutan ini.
        $kunci = fn (Pengumuman $p) => [Pengumuman::peringkatTipe($p->tipe_banner), $p->created_at?->toDateString(), (string) $p->tgl_selesai, $p->created_at, $p->id];

        return $query->with('pembuat:id,name')->get()
            ->sort(function (Pengumuman $a, Pengumuman $b) use ($kunci) {
                [$ta, $ha, $sa, $wa, $ia] = $kunci($a);
                [$tb, $hb, $sb, $wb, $ib] = $kunci($b);

                return [$ta, $hb, $sa, $wb, $ib] <=> [$tb, $ha, $sb, $wa, $ia];
            })
            ->values()
            ->map(fn (Pengumuman $p) => [
                'id' => $p->id,
                'judul' => $p->judul,
                'konten' => $p->konten,
                'tipe_banner' => $p->tipe_banner,
                'tgl_mulai' => $p->tgl_mulai,
                'tgl_selesai' => $p->tgl_selesai,
                'created_at' => $p->created_at?->toISOString(),
                'pembuat' => ['name' => $p->pembuat?->name],
            ]);
    }
}
