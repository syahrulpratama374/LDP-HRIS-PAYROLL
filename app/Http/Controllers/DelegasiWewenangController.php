<?php

namespace App\Http\Controllers;

use App\Models\DelegasiWewenang;
use App\Models\Karyawan;
use App\Models\User;
use App\Services\AuditPersuratan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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

    /** Role yang boleh mengelola delegasi siapa pun (Admin, HC); Supervisor hanya delegasi miliknya. */
    private const ROLE_PENGELOLA = [1, 3];

    private const PESAN_BENTROK = 'Anda sudah memiliki pendelegasian wewenang yang aktif pada rentang tanggal tersebut.';

    // Menyimpan pendelegasian baru
    public function store(Request $request)
    {
        $user = $request->user();

        // Supervisor selalu menjadi pemberi untuk dirinya sendiri; Admin/HC memilih pemberi dari form
        if ($this->pengelola($user)) {
            $request->validate(
                ['pemberi_id' => 'required|integer|exists:karyawans,id'],
                ['pemberi_id.required' => 'Pilih pemberi wewenang.', 'pemberi_id.exists' => 'Pemberi wewenang tidak ditemukan.'],
            );
            $pemberiId = (int) $request->pemberi_id;
        } else {
            abort_unless($user->karyawan, 403, 'Anda tidak terdaftar sebagai Karyawan.');
            $pemberiId = $user->karyawan->id;
        }

        $request->validate([
            'penerima_id' => ['required', 'integer', 'exists:karyawans,id', Rule::notIn([$pemberiId])],
            'tgl_mulai' => 'required|date',
            'tgl_selesai' => 'required|date|after_or_equal:tgl_mulai',
            'alasan' => 'nullable|string',
        ], ['penerima_id.not_in' => 'Penerima wewenang harus berbeda dari pemberi.']);

        if ($this->bentrok($pemberiId, $request->tgl_mulai, $request->tgl_selesai)) {
            return redirect()->back()->withErrors(['error' => self::PESAN_BENTROK]);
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

    // Mencabut atau mengaktifkan kembali delegasi
    public function updateStatus(Request $request, $id)
    {
        $delegasi = $this->delegasiYangBolehDikelola($request, $id);
        $statusLama = $delegasi->status;
        $statusBaru = $statusLama === 'Aktif' ? 'Dicabut' : 'Aktif';

        if ($statusBaru === 'Aktif' && $this->bentrok($delegasi->pemberi_id, $delegasi->tgl_mulai, $delegasi->tgl_selesai, $delegasi->id)) {
            return redirect()->back()->withErrors(['error' => self::PESAN_BENTROK]);
        }

        $delegasi->update(['status' => $statusBaru]);

        app(AuditPersuratan::class)->catat(AuditPersuratan::MODUL_DELEGASI,
            "Ubah Status Delegasi Wewenang #{$delegasi->id} ({$statusLama} → {$statusBaru})",
            ['status' => $statusLama], ['status' => $statusBaru]);

        return redirect()->back()->with('success', 'Status delegasi wewenang diperbarui.');
    }

    // Menghapus data delegasi
    public function destroy(Request $request, $id)
    {
        $delegasi = $this->delegasiYangBolehDikelola($request, $id);
        $audit = app(AuditPersuratan::class);
        $audit->catat(AuditPersuratan::MODUL_DELEGASI, "Hapus Delegasi Wewenang #{$delegasi->id}", $audit->keadaanDelegasi($delegasi));
        $delegasi->delete();

        return redirect()->back()->with('success', 'Arsip delegasi dihapus.');
    }

    private function pengelola(User $user): bool
    {
        return in_array((int) $user->role_id, self::ROLE_PENGELOLA, true);
    }

    /** Admin/HC: delegasi siapa pun; selain itu hanya delegasi yang ia berikan. */
    private function delegasiYangBolehDikelola(Request $request, $id): DelegasiWewenang
    {
        $delegasi = DelegasiWewenang::findOrFail($id);
        $user = $request->user();
        abort_unless($this->pengelola($user) || ($user->karyawan && (int) $delegasi->pemberi_id === (int) $user->karyawan->id), 403,
            'Hanya pemberi delegasi, HC, atau Admin yang dapat mengubah delegasi ini.');

        return $delegasi;
    }

    /** Ada delegasi Aktif lain milik pemberi yang rentangnya beririsan (termasuk yang membungkus rentang baru). */
    private function bentrok(int $pemberiId, mixed $mulai, mixed $selesai, ?int $kecualiId = null): bool
    {
        return DelegasiWewenang::where('pemberi_id', $pemberiId)
            ->where('status', 'Aktif')
            ->when($kecualiId, fn ($q) => $q->whereKeyNot($kecualiId))
            ->whereDate('tgl_mulai', '<=', $selesai)
            ->whereDate('tgl_selesai', '>=', $mulai)
            ->exists();
    }
}
