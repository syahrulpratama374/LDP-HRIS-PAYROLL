<?php

namespace App\Http\Controllers\Kepegawaian;

use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Models\KeluargaKaryawan;
use App\Services\Kepegawaian\DataSensitifKaryawan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Tombol "Tampilkan" data sensitif: mengembalikan nomor lengkap satu jenis data (JSON) bila Gate
 * `lihat-data-sensitif` mengizinkan, dan mencatat setiap pembukaan ke Audit Trail.
 */
class DataSensitifController extends Controller
{
    /** Dari Profil/Edit Karyawan (Admin, Direktur, HC, Finance). */
    public function karyawan(Request $request, int $id): JsonResponse
    {
        return $this->tampilkan($request, Karyawan::findOrFail($id));
    }

    /** Dari halaman Profil sendiri (setiap karyawan, hanya datanya sendiri). */
    public function profil(Request $request): JsonResponse
    {
        $karyawan = $request->user()->karyawan;
        abort_if($karyawan === null, 404);

        return $this->tampilkan($request, $karyawan);
    }

    private function tampilkan(Request $request, Karyawan $pemilik): JsonResponse
    {
        Gate::authorize('lihat-data-sensitif', $pemilik);

        $validated = $request->validate([
            'jenis' => ['required', Rule::in([...array_keys(DataSensitifKaryawan::JENIS), DataSensitifKaryawan::JENIS_NIK_KELUARGA])],
            'keluarga_id' => ['required_if:jenis,'.DataSensitifKaryawan::JENIS_NIK_KELUARGA, 'nullable', 'integer'],
        ]);

        $keluarga = null;
        if ($validated['jenis'] === DataSensitifKaryawan::JENIS_NIK_KELUARGA) {
            // Hanya anggota keluarga milik karyawan ini
            $keluarga = KeluargaKaryawan::where('karyawan_id', $pemilik->id)->findOrFail($validated['keluarga_id']);
        }

        $hasil = DataSensitifKaryawan::nilaiLengkap($pemilik, $validated['jenis'], $keluarga);

        if ($hasil['status'] === DataSensitifKaryawan::STATUS_ADA) {
            DataSensitifKaryawan::catatAkses($request->user(), $pemilik, $validated['jenis'], $keluarga, $request->ip());
        }

        return response()
            ->json($hasil)
            ->header('Cache-Control', 'no-store, private');
    }
}
