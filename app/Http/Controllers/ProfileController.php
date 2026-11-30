<?php

namespace App\Http\Controllers;

use App\Models\AuditTrail;
use App\Models\Karyawan;
use App\Services\Kepegawaian\DataSensitifKaryawan;
use App\Services\WhatsApp\NomorWhatsApp;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Tampilkan halaman Profil ESS (Employee Self-Service)
     */
    public function edit(Request $request): Response
    {
        // 1. Ambil data user beserta relasi Karyawan-nya (untuk ditampilkan sebagai Read-Only)
        // Pastikan model User sudah memiliki relasi public function karyawan()
        $user = $request->user()->load([
            'karyawan.departemen',
            'karyawan.jabatan',
            'karyawan.atasan',
            'karyawan.golongan',
        ]);

        return Inertia::render('Profile/Edit', [
            'status' => session('status'),
            'user' => $user,
            // Kita kirimkan objek karyawan secara terpisah agar mudah dipanggil di React
            'karyawan' => $user->karyawan,
            // Data sensitif milik sendiri, hanya versi tersamar (Admin/Direktur tanpa data karyawan: null)
            'data_sensitif' => $user->karyawan ? DataSensitifKaryawan::ringkasan($user->karyawan->load('keluargas')) : null,
            // Nama anggota keluarga untuk blok "Data Pribadi Terlindungi" (NIK-nya tersamar di data_sensitif)
            'keluargas' => $user->karyawan?->keluargas->map->only(['id', 'jenis_relasi', 'nama_anggota'])->values() ?? [],
        ]);
    }

    /** Pesan untuk akun login yang tidak terhubung dengan data karyawan (mis. Admin). */
    private const PESAN_TANPA_KARYAWAN = 'Akun ini tidak terhubung dengan data karyawan, sehingga data profil tidak dapat disimpan. Silakan hubungi HC.';

    /**
     * Update data Tier 1 (hanya data yang boleh diubah karyawan sendiri):
     * no. HP/WhatsApp, alamat domisili, dan kontak darurat. Perubahan dicatat di Audit Trail.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'no_telp' => ['nullable', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
                if (NomorWhatsApp::normalisasi($value) === null) {
                    $fail('Format nomor HP / WhatsApp tidak valid. Gunakan nomor seluler Indonesia, misalnya 081234567890 atau +6281234567890.');
                }
            }],
            'alamat_domisili' => 'nullable|string',
            'nama_kontak_darurat' => 'required|string|max:150',
            'no_telp_darurat' => ['required', 'string', 'max:20', function (string $attribute, mixed $value, Closure $fail): void {
                if (! self::nomorTeleponValid($value)) {
                    $fail('Format nomor telepon darurat tidak valid. Gunakan 8–15 digit angka, misalnya 081234567890 atau 0274123456.');
                }
            }],
        ]);

        $karyawan = $request->user()->karyawan;

        if (! $karyawan) {
            return Redirect::route('profile.edit')->with('error', self::PESAN_TANPA_KARYAWAN);
        }

        // Simpan no. HP dalam format baku 62xxxxxxxxxx (dipakai sebagai tujuan notifikasi WhatsApp)
        $validated['no_telp'] = filled($validated['no_telp'] ?? null) ? NomorWhatsApp::normalisasi($validated['no_telp']) : null;
        $validated['no_telp_darurat'] = trim($validated['no_telp_darurat']);

        $karyawan->fill($validated);

        if (! $karyawan->isDirty()) {
            return Redirect::route('profile.edit')->with('success', 'Tidak ada perubahan pada data kontak.');
        }

        $berubah = array_keys($karyawan->getDirty());
        $dataLama = self::untukAudit(array_intersect_key($karyawan->getOriginal(), array_flip($berubah)));
        $dataBaru = self::untukAudit($karyawan->getDirty());

        DB::transaction(function () use ($request, $karyawan, $dataLama, $dataBaru): void {
            $karyawan->save();
            $this->catatAudit($request, $karyawan, 'Ubah data kontak (ESS)', $dataLama, $dataBaru);
        });

        return Redirect::route('profile.edit')->with('success', 'Data profil berhasil diperbarui.');
    }

    /**
     * Fitur Khusus: Upload Foto Profil Karyawan (Self-Service)
     */
    public function updateFoto(Request $request): RedirectResponse
    {
        $request->validate([
            'foto_profil' => 'required|image|mimes:jpg,jpeg,png|max:2048',
        ]);

        $karyawan = $request->user()->karyawan;

        if (! $karyawan) {
            return Redirect::route('profile.edit')->with('error', self::PESAN_TANPA_KARYAWAN);
        }

        $fotoLama = $karyawan->foto_profil;

        $file = $request->file('foto_profil');
        $fileName = 'avatar_'.$karyawan->nik_internal.'_'.time().'.'.$file->getClientOriginalExtension();

        // Simpan ke folder yang sama dengan HRD
        $filePath = $file->storeAs('profil_karyawan', $fileName, 'public');

        $karyawan->update([
            'foto_profil' => '/storage/'.$filePath,
        ]);

        // Hapus foto lama setelah foto baru tersimpan
        if ($fotoLama) {
            Storage::disk('public')->delete(str_replace('/storage/', '', $fotoLama));
        }

        $this->catatAudit($request, $karyawan, 'Ubah foto profil (ESS)', ['foto_profil' => $fotoLama], ['foto_profil' => $karyawan->foto_profil]);

        return Redirect::route('profile.edit')->with('success', 'Foto profil berhasil diperbarui.');
    }

    /** Nomor telepon umum (seluler/rumah/kantor): hanya angka, spasi, +, -, titik, kurung; 8-15 digit. */
    private static function nomorTeleponValid(mixed $nomor): bool
    {
        if (! is_string($nomor) || ! preg_match('/^\+?[0-9\s().-]+$/', trim($nomor))) {
            return false;
        }

        $jumlahDigit = strlen(preg_replace('/\D+/', '', $nomor));

        return $jumlahDigit >= 8 && $jumlahDigit <= 15;
    }

    /**
     * Siapkan nilai untuk Audit Trail: nomor telepon disamarkan.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function untukAudit(array $data): array
    {
        foreach (['no_telp', 'no_telp_darurat'] as $kolom) {
            if (array_key_exists($kolom, $data)) {
                $data[$kolom] = NomorWhatsApp::samarkan($data[$kolom]);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $dataLama
     * @param  array<string, mixed>  $dataBaru
     */
    private function catatAudit(Request $request, Karyawan $karyawan, string $aksi, array $dataLama, array $dataBaru): void
    {
        AuditTrail::create([
            'user_id' => $request->user()->id,
            'modul' => 'Profil Karyawan',
            'aksi' => "{$aksi}: {$karyawan->nama_lengkap} ({$karyawan->nik_internal})",
            'data_lama' => json_encode($dataLama),
            'data_baru' => json_encode($dataBaru),
            'waktu' => now(),
        ]);
    }

    /**
     * BLOKIR FITUR HAPUS AKUN (Keamanan HRIS)
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Karyawan TIDAK BOLEH bisa menghapus akun perusahaan mereka sendiri
        // Kita timpa fungsi bawaan Breeze dengan pesan error
        return back()->withErrors(['error' => 'Aksi ditolak. Karyawan tidak diizinkan menghapus akun sistem. Silakan hubungi HRD.']);
    }
}
