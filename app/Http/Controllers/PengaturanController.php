<?php

namespace App\Http\Controllers;

use App\Models\AuditTrail;
use App\Models\Departemen;
use App\Models\ItTicket;
use App\Models\Pengaturan;
use App\Services\Kepegawaian\Koordinat;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PengaturanController extends Controller
{
    public const MODUL_AUDIT = 'Parameter Sistem';

    /** Tarif iuran BPJS (persen dari upah); dibaca PayrollCalculator::muatPengaturan. */
    public const KUNCI_PERSEN_BPJS = [
        'bpjs_jht_karyawan' => 'iuran JHT karyawan',
        'bpjs_jp_karyawan' => 'iuran JP karyawan',
        'bpjs_kes_karyawan' => 'iuran BPJS Kesehatan karyawan',
        'bpjs_jht_perusahaan' => 'iuran JHT perusahaan',
        'bpjs_jp_perusahaan' => 'iuran JP perusahaan',
        'bpjs_kes_perusahaan' => 'iuran BPJS Kesehatan perusahaan',
        'bpjs_jkk_perusahaan' => 'iuran JKK perusahaan',
        'bpjs_jkm_perusahaan' => 'iuran JKM perusahaan',
    ];

    /** Batas atas upah (Rp) untuk iuran BPJS. */
    public const KUNCI_BATAS_BPJS = [
        'bpjs_batas_upah_jp' => 'batas upah JP',
        'bpjs_batas_upah_kes' => 'batas upah BPJS Kesehatan',
    ];

    public function index(): Response
    {
        $pengaturan = Pengaturan::all()->keyBy('kunci')->map(function ($item) {
            return $item->nilai;
        });

        return Inertia::render('Admin/Pengaturan/Index', [
            'pengaturan' => $pengaturan,
            'departemens' => Departemen::orderBy('kode_departemen')->get(['kode_departemen', 'nama_departemen'])
                ->map(fn (Departemen $d) => ['kode' => $d->kode_departemen, 'nama' => $d->nama_departemen]),
        ]);
    }

    /**
     * Simpan parameter dari form. Jatah cuti default tidak diatur di sini (kunci hak_cuti_default,
     * halaman Cuti Default & Hari Libur); kunci lama default_cuti_tahunan tidak dibaca kode.
     * Hanya kunci yang dikenal form ini (lihat aturan()) dan sudah ada di tabel
     * `pengaturans` yang diubah; kunci baru tidak dibuat dari sini. Setiap perubahan dicatat di Audit Trail.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->aturan(), [
            ItTicket::KUNCI_DEPARTEMEN_PETUGAS.'.exists' => 'Departemen petugas IT Helpdesk tidak ditemukan.',
        ], $this->namaAtribut());

        $tersimpan = Pengaturan::whereIn('kunci', array_keys($data))->pluck('nilai', 'kunci');
        $lama = [];
        $baru = [];
        $belumAda = [];

        foreach ($data as $kunci => $nilai) {
            $nilai = $this->normalkan($kunci, $nilai);

            if (! $tersimpan->has($kunci)) {
                $belumAda[] = $kunci;

                continue;
            }
            if ((string) $tersimpan[$kunci] === $nilai) {
                continue;
            }
            $lama[$kunci] = $tersimpan[$kunci];
            $baru[$kunci] = $nilai;
        }

        if ($baru !== []) {
            DB::transaction(function () use ($request, $lama, $baru) {
                foreach ($baru as $kunci => $nilai) {
                    Pengaturan::where('kunci', $kunci)->update(['nilai' => $nilai]);
                }
                $this->catatAudit($request, $lama, $baru);
            });
        }

        $redirect = redirect()->back()->with('success', $baru === []
            ? 'Tidak ada parameter yang berubah.'
            : 'Parameter sistem berhasil diperbarui ('.count($baru).' perubahan).');

        if ($belumAda !== []) {
            $redirect->with('error', 'Parameter berikut belum terdaftar di sistem sehingga tidak disimpan: '
                .implode(', ', array_map(fn ($kunci) => $this->namaAtribut()[$kunci], $belumAda))
                .'. Hubungi pengembang untuk mendaftarkannya.');
        }

        return $redirect;
    }

    /** @return array<string, array<int, mixed>> */
    private function aturan(): array
    {
        $nominal = ['required', 'integer', 'min:0', 'max:1000000000'];

        return [
            'koordinat_kantor' => ['required', 'string', 'max:100', function (string $atribut, mixed $nilai, Closure $gagal) {
                if (Koordinat::baca((string) $nilai) === null) {
                    $gagal('Koordinat kantor harus berformat "lintang, bujur" dengan lintang -90 s.d. 90 dan bujur -180 s.d. 180, contoh -7.795580, 110.369490.');
                }
            }],
            'radius_absensi' => ['required', 'integer', 'min:1', 'max:100000'],
            'jam_masuk_operasional' => ['required', 'date_format:H:i'],
            'toleransi_keterlambatan' => ['required', 'integer', 'min:0', 'max:1440'],
            // Jendela clock-in karyawan shift sebelum jam masuk; > 4 jam akan menumpuk dengan shift sebelumnya (shift 8 jam)
            'buka_absen_menit' => ['required', 'integer', 'min:0', 'max:240'],
            'batas_approval_finance' => $nominal,
            'maksimal_kasbon_finance' => $nominal,
            'maksimal_kasbon_divisi' => $nominal,
            'nama_hc_manager' => ['nullable', 'string', 'max:100'],
            'lembur_metode' => ['required', 'in:flat,kepmenaker,tarif_tetap'],
            'tarif_lembur_per_jam' => $nominal,
            'lembur_tarif_hari_kerja' => $nominal,
            'lembur_tarif_libur' => $nominal,
            'lembur_tarif_idul_fitri' => $nominal,
            'lembur_jam_per_tarif_hari_kerja' => ['required', 'integer', 'min:1', 'max:24'],
            'lembur_jam_per_tarif_libur' => ['required', 'integer', 'min:1', 'max:24'],
            'lembur_jam_per_tarif_idul_fitri' => ['required', 'integer', 'min:1', 'max:24'],
            'lembur_mulai_periode' => ['nullable', 'date_format:Y-m'],
            'hari_kerja_reguler' => ['required', 'in:senin_jumat,senin_sabtu'],
            // Tidak dikirim = tidak diubah (form lama); dikirim = wajib kode departemen yang ada
            ItTicket::KUNCI_DEPARTEMEN_PETUGAS => ['sometimes', 'required', 'string',
                Rule::exists('departemens', 'kode_departemen')->whereNull('deleted_at')],
        ]
            + array_fill_keys(array_keys(self::KUNCI_PERSEN_BPJS), ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'])
            + array_fill_keys(array_keys(self::KUNCI_BATAS_BPJS), $nominal);
    }

    /** @return array<string, string> */
    private function namaAtribut(): array
    {
        return [
            'koordinat_kantor' => 'koordinat kantor',
            'radius_absensi' => 'radius absensi',
            'jam_masuk_operasional' => 'jam masuk standar',
            'toleransi_keterlambatan' => 'toleransi terlambat',
            'buka_absen_menit' => 'jendela buka absen shift',
            'batas_approval_finance' => 'batas approval Finance',
            'maksimal_kasbon_finance' => 'limit maksimal kasbon Finance',
            'maksimal_kasbon_divisi' => 'limit maksimal kasbon Divisi',
            'nama_hc_manager' => 'nama HC Manager',
            'lembur_metode' => 'metode lembur',
            'tarif_lembur_per_jam' => 'tarif lembur per jam (metode flat)',
            'lembur_tarif_hari_kerja' => 'tarif lembur hari kerja',
            'lembur_tarif_libur' => 'tarif lembur hari libur',
            'lembur_tarif_idul_fitri' => 'tarif lembur Idul Fitri',
            'lembur_jam_per_tarif_hari_kerja' => 'pembagi jam hari kerja',
            'lembur_jam_per_tarif_libur' => 'pembagi jam hari libur',
            'lembur_jam_per_tarif_idul_fitri' => 'pembagi jam Idul Fitri',
            'lembur_mulai_periode' => 'periode mulai tarif tetap',
            'hari_kerja_reguler' => 'hari kerja reguler',
            ItTicket::KUNCI_DEPARTEMEN_PETUGAS => 'departemen petugas IT Helpdesk',
        ] + self::KUNCI_PERSEN_BPJS + self::KUNCI_BATAS_BPJS;
    }

    /** Persen BPJS disimpan tanpa nol berlebih ("3.70" → "3.7") agar penulisan setara tidak tercatat sebagai perubahan. */
    private function normalkan(string $kunci, mixed $nilai): string
    {
        $nilai = trim((string) $nilai);

        return array_key_exists($kunci, self::KUNCI_PERSEN_BPJS) ? (string) (float) $nilai : $nilai;
    }

    /**
     * @param  array<string, string|null>  $lama
     * @param  array<string, string>  $baru
     */
    private function catatAudit(Request $request, array $lama, array $baru): void
    {
        $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $ringkas = implode(', ', array_map(
            fn ($kunci) => "{$kunci}: {$lama[$kunci]} → {$baru[$kunci]}",
            array_keys($baru)
        ));

        AuditTrail::create([
            'user_id' => $request->user()->id,
            'modul' => self::MODUL_AUDIT,
            'aksi' => AuditTrail::potongAksi("Ubah Parameter Sistem: {$ringkas}"),
            'data_lama' => json_encode($lama, $json),
            'data_baru' => json_encode($baru, $json),
            'waktu' => now(),
        ]);
    }
}
