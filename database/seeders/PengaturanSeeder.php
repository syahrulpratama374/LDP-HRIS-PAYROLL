<?php

namespace Database\Seeders;

use App\Models\Pengaturan;
use Illuminate\Database\Seeder;

class PengaturanSeeder extends Seeder
{
    public function run(): void
    {
        $pengaturans = [
            [
                'kunci' => 'koordinat_kantor',
                'nilai' => '-7.795580, 110.369490', // Contoh titik koordinat pusat Jogja (Ganti dengan koordinat asli gedung LDP nanti)
                'keterangan' => 'Latitude dan Longitude gedung kantor LDP Jogja untuk titik pusat absensi.',
            ],
            [
                'kunci' => 'radius_absensi',
                'nilai' => '50',
                'keterangan' => 'Batas maksimal jarak absensi Karyawan dari kantor (dalam satuan meter).',
            ],
            [
                'kunci' => 'jam_masuk_operasional',
                'nilai' => '08:00',
                'keterangan' => 'Jam masuk standar kantor LDP Jogja.',
            ],
            [
                'kunci' => 'toleransi_keterlambatan',
                'nilai' => '15',
                'keterangan' => 'Batas toleransi keterlambatan absensi (dalam satuan menit).',
            ],
            [
                'kunci' => 'batas_approval_finance',
                'nilai' => '5000000',
                'keterangan' => 'Batas maksimal nominal (Rp) pencairan SPJ/Dana yang bisa disetujui Finance. Lebih dari ini wajib ke Direktur.',
            ],
            [
                'kunci' => 'default_cuti_tahunan',
                'nilai' => '12',
                'keterangan' => 'Jatah cuti tahunan bawaan yang diberikan saat Karyawan baru masuk.',
            ],
            [
                'kunci' => 'denda_terlambat',
                'nilai' => '50000',
                'keterangan' => 'Potongan per hari keterlambatan (Rp).',
            ],
            [
                'kunci' => 'tarif_lembur_per_jam',
                'nilai' => '25000',
                'keterangan' => 'Tarif lembur flat per jam (Rp), dipakai bila lembur_metode = flat.',
            ],
            [
                'kunci' => 'lembur_metode',
                'nilai' => 'flat',
                'keterangan' => 'Metode hitung lembur: flat (tarif per jam) atau kepmenaker (Kepmenaker 102/2004, 1/173 upah).',
            ],
            [
                'kunci' => 'hari_kerja_sebulan',
                'nilai' => '22',
                'keterangan' => 'Pembagi potongan Alpha per hari (hari kerja per bulan).',
            ],
            [
                'kunci' => 'kpi_ambang_bonus',
                'nilai' => '90',
                'keterangan' => 'Skor KPI minimum untuk mendapat bonus kinerja.',
            ],
            [
                'kunci' => 'kpi_bonus_persen',
                'nilai' => '10',
                'keterangan' => 'Bonus kinerja dalam persen dari gaji pokok.',
            ],
            [
                'kunci' => 'bpjs_jht_karyawan',
                'nilai' => '2',
                'keterangan' => 'Iuran JHT porsi karyawan (% dari upah).',
            ],
            [
                'kunci' => 'bpjs_jp_karyawan',
                'nilai' => '1',
                'keterangan' => 'Iuran JP porsi karyawan (% dari upah, maks. batas upah JP).',
            ],
            [
                'kunci' => 'bpjs_kes_karyawan',
                'nilai' => '1',
                'keterangan' => 'Iuran BPJS Kesehatan porsi karyawan (% dari upah, maks. batas upah Kesehatan).',
            ],
            [
                'kunci' => 'bpjs_jht_perusahaan',
                'nilai' => '3.7',
                'keterangan' => 'Iuran JHT porsi perusahaan (%).',
            ],
            [
                'kunci' => 'bpjs_jp_perusahaan',
                'nilai' => '2',
                'keterangan' => 'Iuran JP porsi perusahaan (%).',
            ],
            [
                'kunci' => 'bpjs_kes_perusahaan',
                'nilai' => '4',
                'keterangan' => 'Iuran BPJS Kesehatan porsi perusahaan (%).',
            ],
            [
                'kunci' => 'bpjs_jkk_perusahaan',
                'nilai' => '0.24',
                'keterangan' => 'Iuran JKK porsi perusahaan (%), sesuai kelas risiko.',
            ],
            [
                'kunci' => 'bpjs_jkm_perusahaan',
                'nilai' => '0.3',
                'keterangan' => 'Iuran JKM porsi perusahaan (%).',
            ],
            [
                'kunci' => 'bpjs_batas_upah_jp',
                'nilai' => '10547400',
                'keterangan' => 'Batas atas upah untuk iuran JP (Rp). Perbarui setiap tahun sesuai ketentuan BPJS.',
            ],
            [
                'kunci' => 'bpjs_batas_upah_kes',
                'nilai' => '12000000',
                'keterangan' => 'Batas atas upah untuk iuran BPJS Kesehatan (Rp).',
            ],
            [
                'kunci' => 'biaya_jabatan_persen',
                'nilai' => '5',
                'keterangan' => 'Biaya jabatan PPh 21 (% dari bruto setahun).',
            ],
            [
                'kunci' => 'biaya_jabatan_maks_tahunan',
                'nilai' => '6000000',
                'keterangan' => 'Batas maksimal biaya jabatan setahun (Rp).',
            ],
            [
                'kunci' => 'rasio_maks_cicilan_kasbon',
                'nilai' => '30',
                'keterangan' => 'Total cicilan kasbon aktif maksimal (% dari gaji pokok).',
            ],
            // Nilai = cadangan yang sudah dipakai kode (KasbonLimitService::plafonJenis, AbsensiController),
            // jadi mendaftarkannya tidak mengubah perilaku; hanya membuatnya bisa diatur dari Parameter Sistem.
            [
                'kunci' => 'maksimal_kasbon_finance',
                'nilai' => '5000000',
                'keterangan' => 'Plafon nominal kasbon jenis Finance per karyawan (Rp).',
            ],
            [
                'kunci' => 'maksimal_kasbon_divisi',
                'nilai' => '1000000',
                'keterangan' => 'Plafon nominal kasbon jenis Divisi per karyawan (Rp).',
            ],
            [
                'kunci' => 'hak_cuti_default',
                'nilai' => '12',
                'keterangan' => 'Jatah hak cuti tahunan default untuk karyawan (diatur di halaman Cuti Default & Hari Libur).',
            ],
            [
                'kunci' => 'potongan_absensi_sumber',
                'nilai' => 'master',
                'keterangan' => 'Sumber potongan absensi payroll: master (Master Potongan Absensi, hanya aturan aktif) | lama (rumus sebelum 3 Des 2026).',
            ],
            [
                'kunci' => 'jam_kerja_per_hari',
                'nilai' => '8',
                'keterangan' => 'Jam kerja per hari; gaji per jam = gaji harian / nilai ini (potongan absensi per jam/menit).',
            ],
            [
                'kunci' => 'bpjs_dasar_penuh_saat_prorata',
                'nilai' => '1',
                'keterangan' => 'Iuran BPJS dihitung dari upah penuh walau gaji diprorata (karyawan masuk/keluar tengah bulan): 1 = ya, 0 = ikut prorata. Menunggu konfirmasi Finance (Q15).',
            ],
            [
                'kunci' => 'lembur_tarif_hari_kerja',
                'nilai' => '60000',
                'keterangan' => 'Tarif lembur hari kerja (Rp) per kelipatan jam di bawah (tarif tetap perusahaan).',
            ],
            [
                'kunci' => 'lembur_jam_per_tarif_hari_kerja',
                'nilai' => '5',
                'keterangan' => 'Pembagi jam lembur hari kerja: jam / nilai ini × tarif.',
            ],
            [
                'kunci' => 'lembur_tarif_libur',
                'nilai' => '150000',
                'keterangan' => 'Tarif lembur istirahat mingguan, libur nasional, cuti bersama (Rp).',
            ],
            [
                'kunci' => 'lembur_jam_per_tarif_libur',
                'nilai' => '8',
                'keterangan' => 'Pembagi jam lembur hari libur.',
            ],
            [
                'kunci' => 'lembur_tarif_idul_fitri',
                'nilai' => '250000',
                'keterangan' => 'Tarif lembur Hari Raya Idul Fitri (Rp).',
            ],
            [
                'kunci' => 'lembur_jam_per_tarif_idul_fitri',
                'nilai' => '8',
                'keterangan' => 'Pembagi jam lembur Idul Fitri.',
            ],
            [
                'kunci' => 'lembur_mulai_periode',
                'nilai' => '',
                'keterangan' => 'Periode payroll pertama (YYYY-MM) yang memakai tarif tetap + bayar bulan berikutnya; kosong = semua periode.',
            ],
            [
                'kunci' => 'hari_kerja_reguler',
                'nilai' => 'senin_jumat',
                'keterangan' => 'Hari kerja karyawan reguler untuk jenis hari lembur: senin_jumat | senin_sabtu.',
            ],
            [
                'kunci' => 'nama_hc_manager',
                'nilai' => '',
                'keterangan' => 'Nama penanda tangan "HC Manager" di slip gaji (kosong = garis tanda tangan tanpa nama).',
            ],
            [
                'kunci' => 'it_ticket_departemen_petugas',
                'nilai' => 'HC',
                'keterangan' => 'Kode departemen yang karyawannya menjadi petugas IT Helpdesk (selain role Admin dan HC).',
            ],
            [
                'kunci' => 'buka_absen_menit',
                'nilai' => '60',
                'keterangan' => 'Clock-in karyawan shift dibuka sekian menit sebelum jam masuk shift.',
            ],
        ];

        // firstOrCreate: kunci baru dibuat, nilai yang sudah ada (mis. diubah HC) tidak pernah ditimpa
        foreach ($pengaturans as $pengaturan) {
            Pengaturan::firstOrCreate(
                ['kunci' => $pengaturan['kunci']],
                $pengaturan
            );
        }

        // Kunci yang tidak boleh ditimpa (firstOrCreate), mis. penomoran_surat_mode
        $this->call(PengaturanPenomoranSuratSeeder::class);
    }
}
