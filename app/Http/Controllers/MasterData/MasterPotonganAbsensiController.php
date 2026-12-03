<?php

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Models\AuditTrail;
use App\Models\MasterPotonganAbsensi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master Potongan Absensi (menu role 1 dan 3). Tidak ada hapus: aturan dinonaktifkan agar riwayat terjaga.
 * Setiap tambah/ubah (termasuk aktif/nonaktif) dicatat di Audit Trail.
 */
class MasterPotonganAbsensiController extends Controller
{
    public const MODUL_AUDIT = 'Master Potongan Absensi';

    private const KOLOM = ['is_aktif', 'metode', 'satuan', 'nilai', 'dasar_persentase', 'hitung_terlambat_dari', 'batas_maks_bulanan', 'keterangan'];

    public function index(): Response
    {
        $urutan = array_flip(MasterPotonganAbsensi::STATUS);
        $aturan = MasterPotonganAbsensi::all()->sortBy(fn ($a) => $urutan[$a->status_kehadiran] ?? PHP_INT_MAX)->values();

        return Inertia::render('MasterData/PotonganAbsensi/Index', [
            'aturan' => $aturan,
            'statusBelumAda' => array_values(array_diff(MasterPotonganAbsensi::STATUS, $aturan->pluck('status_kehadiran')->all())),
            'opsi' => [
                'metode' => MasterPotonganAbsensi::METODE,
                'satuan' => MasterPotonganAbsensi::SATUAN,
                'dasar_persentase' => MasterPotonganAbsensi::DASAR_PERSENTASE,
                'hitung_terlambat_dari' => MasterPotonganAbsensi::HITUNG_TERLAMBAT_DARI,
                'status_bermenit' => MasterPotonganAbsensi::STATUS_BERMENIT,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['status_kehadiran' => ['required', Rule::in(MasterPotonganAbsensi::STATUS), 'unique:master_potongan_absensis,status_kehadiran']]);
        $data = $this->validasi($request, $request->input('status_kehadiran'));

        DB::transaction(function () use ($request, $data) {
            $aturan = MasterPotonganAbsensi::create(['status_kehadiran' => $request->input('status_kehadiran')] + $data);
            $this->catatAudit($request, "Tambah Potongan Absensi: {$aturan->status_kehadiran}", null, $this->ringkas($aturan));
        });

        return back()->with('success', 'Aturan potongan absensi ditambahkan.');
    }

    public function update(Request $request, MasterPotonganAbsensi $potongan): RedirectResponse
    {
        $data = $this->validasi($request, $potongan->status_kehadiran);
        $lama = $this->ringkas($potongan);

        $potongan->fill($data);
        if (! $potongan->isDirty()) {
            return back()->with('success', 'Tidak ada perubahan.');
        }

        DB::transaction(function () use ($request, $potongan, $lama) {
            $potongan->save();
            $baru = $this->ringkas($potongan);
            $berubah = array_keys(array_diff_assoc(array_map('strval', $baru), array_map('strval', $lama)));
            $this->catatAudit(
                $request,
                "Ubah Potongan Absensi: {$potongan->status_kehadiran} (".implode(', ', $berubah).')',
                array_intersect_key($lama, array_flip($berubah)),
                array_intersect_key($baru, array_flip($berubah)),
            );
        });

        return back()->with('success', "Aturan potongan {$potongan->status_kehadiran} disimpan.");
    }

    /**
     * Validasi per kolom + kombinasi yang tidak masuk akal (mis. Alpha per menit, nominal dengan dasar persentase).
     *
     * @return array<string, mixed>
     */
    private function validasi(Request $request, string $status): array
    {
        $bermenit = MasterPotonganAbsensi::statusBermenit($status);
        $persen = $request->input('metode') === 'persentase';

        $data = $request->validate([
            'is_aktif' => ['required', 'boolean'],
            'metode' => ['required', Rule::in(array_keys(MasterPotonganAbsensi::METODE))],
            'satuan' => ['required', Rule::in($bermenit ? array_keys(MasterPotonganAbsensi::SATUAN) : ['per_hari'])],
            'nilai' => $persen
                ? ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100']
                : ['required', 'integer', 'min:0', 'max:10000000'],
            'dasar_persentase' => $persen
                ? ['required', Rule::in(array_keys(MasterPotonganAbsensi::DASAR_PERSENTASE))]
                : ['prohibited'],
            'hitung_terlambat_dari' => $bermenit
                ? ['required', Rule::in(array_keys(MasterPotonganAbsensi::HITUNG_TERLAMBAT_DARI))]
                : ['prohibited'],
            'batas_maks_bulanan' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ], [
            'satuan.in' => $bermenit ? 'Satuan tidak dikenal.' : "Status {$status} hanya bisa dihitung per hari.",
            'dasar_persentase.prohibited' => 'Dasar persentase hanya untuk metode persentase.',
            'hitung_terlambat_dari.prohibited' => "Titik hitung keterlambatan tidak berlaku untuk status {$status}.",
        ], [
            'is_aktif' => 'status aktif', 'metode' => 'metode', 'satuan' => 'satuan', 'nilai' => 'nilai',
            'dasar_persentase' => 'dasar persentase', 'hitung_terlambat_dari' => 'titik hitung keterlambatan',
            'batas_maks_bulanan' => 'batas maksimal bulanan', 'keterangan' => 'keterangan',
        ]);

        return array_merge(array_fill_keys(['dasar_persentase', 'hitung_terlambat_dari', 'batas_maks_bulanan', 'keterangan'], null), $data);
    }

    /** @return array<string, mixed> */
    private function ringkas(MasterPotonganAbsensi $aturan): array
    {
        $isi = $aturan->only(self::KOLOM);
        $isi['is_aktif'] = $aturan->is_aktif ? 'aktif' : 'nonaktif';

        return $isi;
    }

    /**
     * @param  array<string, mixed>|null  $lama
     * @param  array<string, mixed>  $baru
     */
    private function catatAudit(Request $request, string $aksi, ?array $lama, array $baru): void
    {
        $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        AuditTrail::create([
            'user_id' => $request->user()->id,
            'modul' => self::MODUL_AUDIT,
            'aksi' => AuditTrail::potongAksi($aksi),
            'data_lama' => $lama === null ? null : json_encode($lama, $json),
            'data_baru' => json_encode($baru, $json),
            'waktu' => now(),
        ]);
    }
}
