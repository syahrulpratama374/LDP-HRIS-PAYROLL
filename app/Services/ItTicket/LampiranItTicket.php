<?php

namespace App\Services\ItTicket;

use App\Models\ItTicket;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lampiran tiket IT Helpdesk di disk privat (SRS 21 K1, K2).
 *
 * Gambar JPG/PNG diperiksa dari isinya, lalu selalu disimpan ulang sebagai JPEG lewat GD (sisi terpanjang
 * maks. 1600 px, orientasi EXIF diluruskan, latar transparan menjadi putih); proses ini juga membuang muatan
 * lain di dalam berkas. PDF diperiksa tanda tangan berkasnya dan disimpan apa adanya. Nama berkas UUID.
 */
class LampiranItTicket
{
    public const DISK = 'local';

    public const FOLDER = 'it_tickets';

    public const MAKS_KB = 2048;

    /** Batas dimensi gambar yang diterima (memori GD ± 4 byte/piksel). */
    public const MAKS_PIKSEL_UNGGAH = 5000;

    /** Sisi terpanjang gambar yang disimpan. */
    public const MAKS_PIKSEL_SIMPAN = 1600;

    public const KUALITAS_JPEG = 82;

    public const PESAN_BUKAN_LAMPIRAN = 'Lampiran harus berupa gambar JPG/PNG atau dokumen PDF.';

    public const PESAN_GAGAL_SIMPAN = 'Lampiran gagal disimpan. Silakan coba lagi atau hubungi Admin.';

    /** Header berkas privat: tidak di-cache dan jenisnya tidak ditebak ulang browser. */
    private const HEADER_PRIVAT = [
        'Cache-Control' => 'no-store, private',
        'X-Content-Type-Options' => 'nosniff',
    ];

    /** @return array<int, mixed> aturan validasi `file_lampiran` */
    public static function aturan(): array
    {
        return [
            'nullable', 'bail', 'file', 'max:'.self::MAKS_KB, 'mimes:jpg,jpeg,png,pdf',
            function (string $atribut, $berkas, \Closure $gagal): void {
                if (self::jenisIsi($berkas->getRealPath()) === null) {
                    $gagal(self::PESAN_BUKAN_LAMPIRAN);
                }
            },
            function (string $atribut, $berkas, \Closure $gagal): void {
                $info = @getimagesize($berkas->getRealPath());
                if ($info && max($info[0], $info[1]) > self::MAKS_PIKSEL_UNGGAH) {
                    $gagal('Ukuran gambar lampiran maksimal '.self::MAKS_PIKSEL_UNGGAH.' × '.self::MAKS_PIKSEL_UNGGAH.' piksel.');
                }
            },
        ];
    }

    /** @return array<string, string> */
    public static function pesan(): array
    {
        return [
            'file_lampiran.file' => self::PESAN_BUKAN_LAMPIRAN,
            'file_lampiran.mimes' => self::PESAN_BUKAN_LAMPIRAN,
            'file_lampiran.max' => 'Ukuran lampiran maksimal 2 MB.',
        ];
    }

    /** Jenis lampiran dari isi berkas: 'gambar' (PNG/JPEG terbaca), 'pdf' (tanda tangan %PDF-), atau null. */
    public static function jenisIsi(string $lengkap): ?string
    {
        $jenisGambar = @getimagesize($lengkap)[2] ?? null;
        if (in_array($jenisGambar, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            return 'gambar';
        }
        $kepala = (string) @file_get_contents($lengkap, false, null, 0, 1024);

        return str_contains($kepala, '%PDF-') ? 'pdf' : null;
    }

    /**
     * Simpan lampiran yang sudah lolos validasi; kembalikan path di disk privat.
     *
     * @throws RuntimeException bila gambar tidak bisa diolah GD atau berkas gagal ditulis
     */
    public function simpan(UploadedFile $berkas): string
    {
        $lengkap = $berkas->getRealPath();
        [$isi, $ekstensi] = self::jenisIsi($lengkap) === 'pdf'
            ? [(string) file_get_contents($lengkap), 'pdf']
            : [$this->jadikanJpeg($lengkap), 'jpg'];

        $path = self::FOLDER.'/'.now()->format('Y/m').'/'.Str::uuid().'.'.$ekstensi;
        if (! Storage::disk(self::DISK)->put($path, $isi)) {
            throw new RuntimeException("Gagal menulis lampiran tiket {$path}");
        }

        return $path;
    }

    /** Hapus lampiran yang batal dipakai (tiket gagal tersimpan). */
    public function hapus(?string $path): void
    {
        if ($path) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    /** Respons lampiran: gambar tampil di browser, PDF diunduh. */
    public function respons(ItTicket $tiket): StreamedResponse
    {
        $disk = Storage::disk(self::DISK);
        abort_unless($tiket->file_lampiran && $disk->exists($tiket->file_lampiran), 404, 'Lampiran tidak ditemukan.');

        return str_ends_with($tiket->file_lampiran, '.pdf')
            ? $disk->download($tiket->file_lampiran, "lampiran-tiket-{$tiket->id}.pdf", self::HEADER_PRIVAT)
            : $disk->response($tiket->file_lampiran, null, self::HEADER_PRIVAT);
    }

    /** Baca PNG/JPEG, luruskan orientasi EXIF, perkecil, tulis ulang sebagai JPEG. */
    private function jadikanJpeg(string $lengkap): string
    {
        $png = (@getimagesize($lengkap)['mime'] ?? null) === 'image/png';
        $img = $png ? @imagecreatefrompng($lengkap) : @imagecreatefromjpeg($lengkap);
        if (! $img) {
            throw new RuntimeException('Gambar lampiran tidak dapat dibaca GD');
        }

        $orientasi = (! $png && function_exists('exif_read_data')) ? (int) (@exif_read_data($lengkap)['Orientation'] ?? 1) : 1;
        $sudut = [3 => 180, 6 => -90, 8 => 90][$orientasi] ?? 0;
        if ($sudut !== 0) {
            $img = imagerotate($img, $sudut, 0);
        }

        $lebar = imagesx($img);
        $tinggi = imagesy($img);
        $skala = min(1, self::MAKS_PIKSEL_SIMPAN / max($lebar, $tinggi));
        $lebarBaru = max(1, (int) round($lebar * $skala));
        $tinggiBaru = max(1, (int) round($tinggi * $skala));

        // Kanvas putih: JPEG tidak punya transparansi
        $hasil = imagecreatetruecolor($lebarBaru, $tinggiBaru);
        imagefill($hasil, 0, 0, imagecolorallocate($hasil, 255, 255, 255));
        imagecopyresampled($hasil, $img, 0, 0, 0, 0, $lebarBaru, $tinggiBaru, $lebar, $tinggi);

        ob_start();
        imagejpeg($hasil, null, self::KUALITAS_JPEG);

        return (string) ob_get_clean();
    }
}
