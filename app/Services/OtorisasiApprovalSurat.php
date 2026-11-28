<?php

namespace App\Services;

use App\Models\ApprovalSuratKeluar;
use App\Models\DelegasiWewenang;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\SuratKeluar;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Satu-satunya aturan siapa yang boleh menyetujui langkah Surat Keluar (dipakai tombol & proses):
 * - Admin (role 1) dan user tanpa data karyawan tidak boleh menandatangani.
 * - Pembuat tidak boleh menyetujui suratnya sendiri.
 * - Approver harus menjabat jabatan langkah aktif. Direksi (kode jabatan CEO/MD) boleh lintas
 *   departemen; jenjang lain wajib satu departemen dengan pembuat surat.
 * - Delegasi berstatus 'Aktif' dengan hari ini di rentang tgl_mulai–tgl_selesai: penerima mewarisi
 *   jabatan pemberi, dengan aturan departemen yang sama (berdasarkan pemberi).
 * - Eskalasi: HANYA bila langkah tidak punya approver yang sah (tidak ada pejabat aktif berjabatan itu
 *   selain pembuat, dan tidak ada delegasi aktif dari pejabat itu), langkah naik ke atasan terdekat
 *   pembuat (rantai atasan_id) yang jenjangnya setara atau lebih tinggi dari jenjang langkah.
 *   Pembuat tanpa atasan yang memenuhi (mis. CEO) tetap memakai Delegasi Wewenang.
 */
class OtorisasiApprovalSurat
{
    /** Batas penelusuran rantai atasan (penjaga data atasan yang melingkar). */
    private const MAKS_RANTAI = 20;

    /**
     * @return array{boleh: bool, pesan: string, eskalasi: ?string}
     */
    public function periksa(SuratKeluar $surat, ?User $user, ?ApprovalSuratKeluar $langkah): array
    {
        $tolak = fn (string $pesan) => ['boleh' => false, 'pesan' => $pesan, 'eskalasi' => null];

        if (! $user) {
            return $tolak('Silakan login terlebih dahulu.');
        }
        if (! $langkah) {
            return $tolak('Tidak ada antrean persetujuan aktif untuk surat ini.');
        }
        if ((int) $user->role_id === 1) {
            return $tolak('Admin tidak dapat menyetujui atau menandatangani Surat Keluar.');
        }
        if ((int) $surat->created_by === (int) $user->id) {
            return $tolak('Pembuat surat tidak dapat menyetujui suratnya sendiri.');
        }

        $karyawanLogin = Karyawan::with('jabatan')->where('user_id', $user->id)->first();
        if (! $karyawanLogin) {
            return $tolak('Akun Anda tidak terhubung dengan data karyawan.');
        }

        $berwenang = $this->aturanBerwenang($surat, $langkah);

        if ($berwenang($karyawanLogin)) {
            return ['boleh' => true, 'eskalasi' => null, 'pesan' => $karyawanLogin->isDireksi()
                ? 'Disetujui oleh Jajaran Direksi.'
                : 'Disetujui oleh pejabat berwenang di departemen.'];
        }

        $delegasis = $this->delegasiAktifUntuk($karyawanLogin->id);
        foreach ($delegasis as $delegasi) {
            if ($delegasi->pemberi && $berwenang($delegasi->pemberi)) {
                return ['boleh' => true, 'eskalasi' => null, 'pesan' => "Disetujui oleh Plt. atas nama {$delegasi->pemberi->nama_lengkap}."];
            }
        }

        $eskalasi = $this->eskalasi($surat, $langkah);
        if ($eskalasi) {
            if ($eskalasi['pejabat']->id === $karyawanLogin->id) {
                return ['boleh' => true, 'pesan' => $eskalasi['teks'], 'eskalasi' => $eskalasi['teks']];
            }
            foreach ($delegasis as $delegasi) {
                if ($delegasi->pemberi_id === $eskalasi['pejabat']->id) {
                    $teks = "Disetujui oleh Plt. atas nama {$eskalasi['pejabat']->nama_lengkap}. {$eskalasi['teks']}";

                    return ['boleh' => true, 'pesan' => $teks, 'eskalasi' => $eskalasi['teks']];
                }
            }
        }

        return $tolak('Anda tidak memiliki wewenang untuk menyetujui tahap ini.');
    }

    /**
     * Pejabat pengganti bila langkah tidak punya approver yang sah, beserta alasannya.
     *
     * @return array{pejabat: Karyawan, alasan: string, teks: string}|null
     */
    public function eskalasi(SuratKeluar $surat, ApprovalSuratKeluar $langkah): ?array
    {
        $jabatanLangkah = $langkah->jabatan ?? Jabatan::find($langkah->jabatan_id);
        $levelLangkah = $jabatanLangkah?->levelJenjang();
        if ($levelLangkah === null) {
            return null;
        }

        $pembuat = Karyawan::with('jabatan')->where('user_id', $surat->created_by)->first();
        if (! $pembuat) {
            return null;
        }

        $berwenang = $this->aturanBerwenang($surat, $langkah);
        $pemegangAktif = Karyawan::with('jabatan')
            ->where('jabatan_id', $langkah->jabatan_id)
            ->where('status_aktif', true)
            ->get()
            ->filter($berwenang);

        $approverSah = $pemegangAktif->reject(fn (Karyawan $k) => (int) $k->user_id === (int) $surat->created_by);
        if ($approverSah->isNotEmpty() || $this->adaDelegasiAktifDari($pemegangAktif->pluck('id')->all())) {
            return null;
        }

        $pejabat = $this->atasanTerdekatSetara($pembuat, $levelLangkah);
        if (! $pejabat) {
            return null;
        }

        $sebutan = $jabatanLangkah->sebutan();
        $pembuatPemegang = $pemegangAktif->contains(fn (Karyawan $k) => $k->id === $pembuat->id);
        if ($jabatanLangkah->isDireksi()) {
            $alasan = $pembuatPemegang ? "pembuat adalah {$sebutan}" : "tidak ada {$sebutan} yang aktif";
        } else {
            $alasan = $pembuatPemegang ? "pembuat adalah {$sebutan} departemen" : "departemen tidak memiliki {$sebutan}";
        }

        $kodePejabat = strtoupper((string) $pejabat->jabatan?->kode_jabatan);

        return [
            'pejabat' => $pejabat,
            'alasan' => $alasan,
            'teks' => "Dieskalasi ke {$pejabat->nama_lengkap} ({$kodePejabat}): {$alasan}",
        ];
    }

    /** Aturan dasar: jabatan sama dengan langkah dan (Direksi atau satu departemen dengan pembuat). */
    private function aturanBerwenang(SuratKeluar $surat, ApprovalSuratKeluar $langkah): \Closure
    {
        $departemenPembuat = Karyawan::where('user_id', $surat->created_by)->value('departemen_id');

        return fn (Karyawan $pejabat) => $pejabat->jabatan_id === $langkah->jabatan_id
            && ($pejabat->isDireksi() || ($departemenPembuat && $pejabat->departemen_id === $departemenPembuat));
    }

    private function atasanTerdekatSetara(Karyawan $pembuat, int $levelMinimal): ?Karyawan
    {
        $dikunjungi = [$pembuat->id => true];
        $atasanId = $pembuat->atasan_id;

        for ($i = 0; $atasanId && $i < self::MAKS_RANTAI; $i++) {
            if (isset($dikunjungi[$atasanId])) {
                return null;
            }
            $dikunjungi[$atasanId] = true;

            $atasan = Karyawan::with('jabatan')->find($atasanId);
            if (! $atasan) {
                return null;
            }
            if ($atasan->status_aktif && ($atasan->jabatan?->levelJenjang() ?? 0) >= $levelMinimal) {
                return $atasan;
            }
            $atasanId = $atasan->atasan_id;
        }

        return null;
    }

    /** @return Collection<int, DelegasiWewenang> */
    private function delegasiAktifUntuk(int $penerimaId)
    {
        $hariIni = now()->toDateString();

        return DelegasiWewenang::with('pemberi.jabatan')
            ->where('penerima_id', $penerimaId)
            ->where('status', 'Aktif')
            ->whereDate('tgl_mulai', '<=', $hariIni)
            ->whereDate('tgl_selesai', '>=', $hariIni)
            ->get();
    }

    /** @param array<int, int> $pemberiIds */
    private function adaDelegasiAktifDari(array $pemberiIds): bool
    {
        if ($pemberiIds === []) {
            return false;
        }
        $hariIni = now()->toDateString();

        return DelegasiWewenang::whereIn('pemberi_id', $pemberiIds)
            ->where('status', 'Aktif')
            ->whereDate('tgl_mulai', '<=', $hariIni)
            ->whereDate('tgl_selesai', '>=', $hariIni)
            ->exists();
    }
}
