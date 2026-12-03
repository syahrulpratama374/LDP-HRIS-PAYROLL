<?php

namespace App\Services\Payroll;

use App\Models\Payroll;
use App\Models\Pengaturan;
use App\Models\PengaturanSuratLayout;
use Carbon\Carbon;

/**
 * Menyusun isi slip gaji PDF mengikuti format perusahaan (acuan payroll §7, Q7/Q12/Q13):
 * halaman 1 = Unsur Gaji, Pengurang, Penerimaan (Netto), tempat + tanggal akhir periode, tanda tangan HC Manager;
 * halaman 2 = rincian PPh 21. Hanya menyusun tampilan dari data payroll yang sudah dihitung;
 * tidak mengubah angka.
 */
class SusunanSlipGaji
{
    public const NAMA_PERUSAHAAN = 'PT. LINTAS DATA PRIMA';

    /** Baris Unsur Gaji yang selalu tampil ("-" bila tidak ada), sesuai format perusahaan. */
    private const UNSUR_TETAP = ['LBR' => 'Lembur', 'INS' => 'Insentif', 'KOR' => 'Koreksi'];

    /** Baris Pengurang tetap: label => kode komponen yang dijumlahkan. */
    private const PENGURANG_TETAP = [
        'BPJS Naker' => ['BPJS-JHT', 'BPJS-JP'],
        'BPJS Kes' => ['BPJS-KS'],
        'Pinjaman' => ['KASBON'],
        'PPh 21' => ['PPH21'],
    ];

    private const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /**
     * @return array{
     *     periode: string, nama: string, dept_idk: string, tmt: string,
     *     unsur_gaji: array<int, array{label: string, nominal: float|null}>, total_bruto: float,
     *     pengurang: array<int, array{label: string, nominal: float|null}>, total_pengurang: float,
     *     netto: float, tempat_tanggal: string, nama_hc_manager: string,
     *     rincian_pajak: array<string, mixed>|null, pph21: float, bpjs_perusahaan: float
     * }
     */
    public function susun(Payroll $payroll): array
    {
        $payroll->loadMissing(['karyawan.departemen', 'detailPayrolls.masterKomponen']);
        $karyawan = $payroll->karyawan;
        $detail = $payroll->detailPayrolls;
        $kode = fn ($baris) => $baris->masterKomponen?->kode_komponen;

        $unsurGaji = [];
        foreach ($detail->where('jenis', 'Pemasukan') as $baris) {
            $unsurGaji[] = ['label' => $baris->nama_komponen_snapshot, 'nominal' => $this->nominal($baris->nominal)];
        }
        $kodeAda = $detail->map($kode)->filter()->all();
        foreach (self::UNSUR_TETAP as $kodeTetap => $label) {
            if (! in_array($kodeTetap, $kodeAda, true)) {
                $unsurGaji[] = ['label' => $label, 'nominal' => null];
            }
        }

        $potongan = $detail->where('jenis', 'Potongan');
        $pengurang = [];
        $kodeTetap = [];
        foreach (self::PENGURANG_TETAP as $label => $daftarKode) {
            $kodeTetap = array_merge($kodeTetap, $daftarKode);
            $jumlah = $potongan->filter(fn ($b) => in_array($kode($b), $daftarKode, true))->sum('nominal');
            $pengurang[] = ['label' => $label, 'nominal' => $this->nominal($jumlah)];
        }
        // Potongan lain (mis. potongan absensi, komponen potongan per karyawan) tampil di bawah baris tetap
        foreach ($potongan->reject(fn ($b) => in_array($kode($b), $kodeTetap, true)) as $baris) {
            $pengurang[] = ['label' => $baris->nama_komponen_snapshot, 'nominal' => $this->nominal($baris->nominal)];
        }

        // Tanggal slip = akhir periode (bukan tanggal cetak) agar slip yang dicetak ulang tetap sama
        $tanggal = Carbon::create($payroll->periode_tahun, $payroll->periode_bulan, 1)->endOfMonth()->locale('id');
        $kota = trim((string) PengaturanSuratLayout::query()->value('kota_surat'));

        return [
            'periode' => self::NAMA_BULAN[$payroll->periode_bulan - 1].' '.$payroll->periode_tahun,
            'nama' => (string) $karyawan->nama_lengkap,
            'dept_idk' => ($karyawan->departemen->nama_departemen ?? '-').' / '.($karyawan->nik_internal ?: '-'),
            'tmt' => $karyawan->tgl_bergabung ? Carbon::parse($karyawan->tgl_bergabung)->locale('id')->translatedFormat('j F Y') : '-',
            'unsur_gaji' => $unsurGaji,
            'total_bruto' => (float) $payroll->total_pemasukan,
            'pengurang' => $pengurang,
            'total_pengurang' => (float) $payroll->total_potongan,
            'netto' => (float) $payroll->total_gaji_bersih,
            'tempat_tanggal' => ltrim(($kota !== '' ? $kota.', ' : '').$tanggal->translatedFormat('j F Y'), ', '),
            'nama_hc_manager' => trim(Pengaturan::teks('nama_hc_manager')),
            'rincian_pajak' => $payroll->rincian_pajak ?: null,
            'pph21' => (float) $payroll->pph21,
            'bpjs_perusahaan' => (float) $payroll->bpjs_perusahaan,
        ];
    }

    /** null bila 0, agar ditampilkan "-". */
    private function nominal(mixed $nilai): ?float
    {
        $nilai = (float) $nilai;

        return $nilai == 0.0 ? null : $nilai;
    }
}
