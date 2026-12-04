<?php

namespace App\Http\Controllers;

use App\Models\DelegasiWewenang;
use App\Models\Karyawan;
use App\Services\AuditPersuratan;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DelegasiWewenangController extends Controller
{
    /** Kolom karyawan yang dikirim ke halaman (nama, NIK internal, jabatan, departemen). */
    private const KOLOM_KARYAWAN = ['id', 'nama_lengkap', 'nik_internal', 'jabatan_id', 'departemen_id'];

    // Menampilkan daftar delegasi wewenang
    public function index(Request $request)
    {
        $user = $request->user();
        $karyawan = $user->karyawan;

        // Hanya kolom yang ditampilkan halaman; data pribadi karyawan tidak dikirim ke browser
        $kolom = fn ($q) => $q->select(self::KOLOM_KARYAWAN)->with(['jabatan:id,nama_jabatan', 'departemen:id,nama_departemen']);
        $query = DelegasiWewenang::with(['pemberi' => $kolom, 'penerima' => $kolom]);

        // LOGIKA KEAMANAN: Jika Supervisor (Role 5), hanya bisa lihat miliknya sendiri
        if ($user->role_id == 5) {
            if (! $karyawan) {
                abort(403, 'Anda tidak terdaftar sebagai Karyawan.');
            }
            $query->where('pemberi_id', $karyawan->id);
        }

        $delegasis = $query->orderBy('created_at', 'desc')->get();

        // Ambil daftar kandidat pengganti (Kecuali dirinya sendiri)
        $karyawans = Karyawan::select(self::KOLOM_KARYAWAN)
            ->with(['jabatan:id,nama_jabatan', 'departemen:id,nama_departemen'])
            ->where('status_aktif', true)
            ->where('id', '!=', $karyawan ? $karyawan->id : 0)
            ->orderBy('nama_lengkap')
            ->get();

        return Inertia::render('Kepegawaian/Delegasi/Index', [
            'delegasis' => $delegasis,
            'karyawans' => $karyawans,
        ]);
    }

    // Menyimpan pendelegasian baru
    public function store(Request $request)
    {
        $user = $request->user();
        $karyawan = $user->karyawan;

        // AUTO-ASSIGN: Jika SPV, paksa pemberi_id pakai ID-nya sendiri.
        // Jika Admin/HC, ambil dari input form (request->pemberi_id).
        $pemberiId = ($user->role_id == 5) ? $karyawan->id : $request->pemberi_id;

        $request->validate([
            'penerima_id' => 'required|exists:karyawans,id|different:pemberi_id',
            'tgl_mulai' => 'required|date',
            'tgl_selesai' => 'required|date|after_or_equal:tgl_mulai',
            'alasan' => 'nullable|string',
        ]);

        // CEK BENTROK JADWAL: Pastikan tidak ada delegasi aktif di tanggal yang beririsan
        $bentrok = DelegasiWewenang::where('pemberi_id', $pemberiId)
            ->where('status', 'Aktif')
            ->where(function ($query) use ($request) {
                $query->whereBetween('tgl_mulai', [$request->tgl_mulai, $request->tgl_selesai])
                    ->orWhereBetween('tgl_selesai', [$request->tgl_mulai, $request->tgl_selesai]);
            })->exists();

        if ($bentrok) {
            return redirect()->back()->withErrors(['error' => 'Anda sudah memiliki pendelegasian wewenang yang aktif pada rentang tanggal tersebut.']);
        }

        $delegasi = DelegasiWewenang::create([
            'pemberi_id' => $pemberiId,
            'penerima_id' => $request->penerima_id,
            'tgl_mulai' => $request->tgl_mulai,
            'tgl_selesai' => $request->tgl_selesai,
            'alasan' => $request->alasan,
            'status' => 'Aktif',
        ]);

        $audit = app(AuditPersuratan::class);
        $audit->catat(AuditPersuratan::MODUL_DELEGASI, "Buat Delegasi Wewenang #{$delegasi->id}", null, $audit->keadaanDelegasi($delegasi));

        return redirect()->back()->with('success', 'Wewenang approval berhasil didelegasikan.');
    }

    // Mencabut atau mengubah status delegasi
    public function updateStatus($id)
    {
        $delegasi = DelegasiWewenang::findOrFail($id);
        $statusLama = $delegasi->status;
        $delegasi->update([
            'status' => $delegasi->status === 'Aktif' ? 'Dicabut' : 'Aktif',
        ]);

        app(AuditPersuratan::class)->catat(AuditPersuratan::MODUL_DELEGASI,
            "Ubah Status Delegasi Wewenang #{$delegasi->id} ({$statusLama} → {$delegasi->status})",
            ['status' => $statusLama], ['status' => $delegasi->status]);

        return redirect()->back()->with('success', 'Status delegasi wewenang diperbarui.');
    }

    // Menghapus data delegasi
    public function destroy($id)
    {
        $delegasi = DelegasiWewenang::findOrFail($id);
        $audit = app(AuditPersuratan::class);
        $audit->catat(AuditPersuratan::MODUL_DELEGASI, "Hapus Delegasi Wewenang #{$delegasi->id}", $audit->keadaanDelegasi($delegasi));
        $delegasi->delete();

        return redirect()->back()->with('success', 'Arsip delegasi dihapus.');
    }
}
