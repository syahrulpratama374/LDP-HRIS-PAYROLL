<?php

namespace App\Http\Controllers;

use App\Models\Departemen;
use App\Models\Pengumuman;
use App\Models\User;
use App\Services\AuditPengumuman;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Broadcast Internal (SRS 22 A7): pengumuman Global atau satu departemen, edit dan cabut hanya oleh pembuat
 * dan Admin, cabut = nonaktif (riwayat tetap), Audit Trail modul "Broadcast Internal".
 */
class PengumumanController extends Controller
{
    /** Role yang melihat semua pengumuman aktif di dashboard, apa pun sasarannya. */
    public const ROLE_LIHAT_SEMUA = [1, 3];

    public const PANJANG_MAKS_JUDUL = 150;

    public const PANJANG_MAKS_ISI = 5000;

    public const PILIHAN_PER_HALAMAN = [15, 30, 50];

    public const PILIHAN_STATUS = [Pengumuman::STATUS_TERJADWAL, Pengumuman::STATUS_TAYANG, Pengumuman::STATUS_BERAKHIR, Pengumuman::STATUS_DICABUT];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $labelDepartemen = $this->labelDepartemen();
        $hariIni = now()->toDateString();

        // Filter (A8): nilai tak dikenal diabaikan
        $cari = trim((string) $request->query('cari', ''));
        $status = in_array($request->query('status'), self::PILIHAN_STATUS, true) ? $request->query('status') : '';
        $tipe = in_array($request->query('tipe'), Pengumuman::TIPE, true) ? $request->query('tipe') : '';
        $perHalaman = in_array((int) $request->query('per_page'), self::PILIHAN_PER_HALAMAN, true)
            ? (int) $request->query('per_page') : self::PILIHAN_PER_HALAMAN[0];

        // Props hanya kolom yang ditampilkan (SRS 22 T10); status tayang dihitung server per tanggal Jakarta
        $pengumumans = Pengumuman::with('pembuat:id,name')
            ->when($cari !== '', function ($q) use ($cari) {
                // % dan _ dari masukan diperlakukan sebagai teks biasa (ESCAPE eksplisit: sama di MySQL dan SQLite)
                $q->whereRaw("judul LIKE ? ESCAPE '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cari).'%']);
            })
            ->when($tipe !== '', fn ($q) => $q->where('tipe_banner', $tipe))
            ->when($status === Pengumuman::STATUS_DICABUT, fn ($q) => $q->where('is_aktif', false))
            ->when($status === Pengumuman::STATUS_TERJADWAL, fn ($q) => $q->where('is_aktif', true)->where('tgl_mulai', '>', $hariIni))
            ->when($status === Pengumuman::STATUS_BERAKHIR, fn ($q) => $q->where('is_aktif', true)->where('tgl_selesai', '<', $hariIni))
            ->when($status === Pengumuman::STATUS_TAYANG, fn ($q) => $q->where('is_aktif', true)
                ->where('tgl_mulai', '<=', $hariIni)->where('tgl_selesai', '>=', $hariIni))
            ->orderBy('created_at', 'desc')->orderBy('id', 'desc')
            ->paginate($perHalaman)
            ->withQueryString()
            ->through(fn (Pengumuman $p) => [
                'id' => $p->id,
                'judul' => $p->judul,
                'tipe_banner' => $p->tipe_banner,
                'sasaran' => $this->labelSasaran($p->target_audiens, $labelDepartemen),
                'tgl_mulai' => $p->tgl_mulai,
                'tgl_selesai' => $p->tgl_selesai,
                'status_tayang' => $p->statusTayang(),
                'pembuat' => $p->namaPembuatTampil(),
                'otomatis' => $p->otomatis(),
                'bisa_ubah' => $p->bolehDiubahOleh($user),
                'bisa_cabut' => $p->bolehDicabutOleh($user),
            ]);

        return Inertia::render('Pengumuman/Index', [
            'pengumumans' => $pengumumans,
            'filters' => ['cari' => $cari, 'status' => $status, 'tipe' => $tipe, 'per_page' => $perHalaman],
            'pilihanStatus' => self::PILIHAN_STATUS,
            'pilihanTipe' => Pengumuman::TIPE,
            'pilihanPerHalaman' => self::PILIHAN_PER_HALAMAN,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Pengumuman/Create', [
            'departemens' => $this->pilihanDepartemen(),
            'batas' => ['judul' => self::PANJANG_MAKS_JUDUL, 'isi' => self::PANJANG_MAKS_ISI],
        ]);
    }

    public function store(Request $request, AuditPengumuman $audit): RedirectResponse
    {
        $data = $request->validate($this->aturan(), $this->pesan());

        DB::transaction(function () use ($data, $audit) {
            $pengumuman = Pengumuman::create($data + [
                'pembuat_id' => Auth::id(),
                'sumber' => Pengumuman::SUMBER_MANUAL,
                'is_aktif' => true,
            ]);
            $audit->buat($pengumuman);
        });

        return redirect()->route('pengumuman.index')->with('success', 'Pengumuman berhasil disiarkan.');
    }

    public function edit(Request $request, Pengumuman $pengumuman): Response|RedirectResponse
    {
        if ($tolak = $this->tolakKelola($request->user(), $pengumuman)) {
            return $tolak;
        }

        return Inertia::render('Pengumuman/Edit', [
            'pengumuman' => $pengumuman->only(['id', 'judul', 'konten', 'target_audiens', 'tgl_mulai', 'tgl_selesai', 'tipe_banner']),
            'departemens' => $this->pilihanDepartemen(),
            'batas' => ['judul' => self::PANJANG_MAKS_JUDUL, 'isi' => self::PANJANG_MAKS_ISI],
        ]);
    }

    public function update(Request $request, Pengumuman $pengumuman, AuditPengumuman $audit): RedirectResponse
    {
        if ($tolak = $this->tolakKelola($request->user(), $pengumuman)) {
            return $tolak;
        }

        $data = $request->validate($this->aturan(), $this->pesan());

        DB::transaction(function () use ($pengumuman, $data, $audit) {
            $lama = $audit->keadaan($pengumuman);
            $pengumuman->update($data);
            $audit->ubah($lama, $pengumuman->refresh());
        });

        return redirect()->route('pengumuman.index')->with('success', 'Pengumuman berhasil diperbarui.');
    }

    /** Cabut = nonaktifkan (bukan hapus): pengumuman hilang dari dashboard, riwayatnya tetap. */
    public function destroy(Request $request, Pengumuman $pengumuman, AuditPengumuman $audit): RedirectResponse
    {
        if ($tolak = $this->tolakKelola($request->user(), $pengumuman, cabut: true)) {
            return $tolak;
        }

        DB::transaction(function () use ($pengumuman, $audit) {
            $pengumuman->update(['is_aktif' => false]);
            $audit->cabut($pengumuman);
        });

        return redirect()->back()->with('success', 'Pengumuman berhasil dicabut.');
    }

    /**
     * Pengumuman aktif untuk dashboard. Admin dan HC ($lihatSemua) melihat semua sasaran; lainnya Global +
     * departemennya sendiri (tanpa departemen: Global saja). Urutan: tipe (Penting paling atas), hari dibuat
     * terbaru, tanggal selesai terdekat, lalu terbaru. Dashboard eksekutif mengambil 4 teratas.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function getPengumumanAktif($departemenId = null, bool $lihatSemua = false): Collection
    {
        $hariIni = now()->toDateString();

        $query = Pengumuman::where('is_aktif', true)
            ->where('tgl_mulai', '<=', $hariIni)
            ->where('tgl_selesai', '>=', $hariIni);

        if (! $lihatSemua) {
            $query->where(function ($q) use ($departemenId) {
                $q->where('target_audiens', Pengumuman::SASARAN_GLOBAL);
                if ($departemenId) {
                    $q->orWhere('target_audiens', (string) $departemenId);
                }
            });
        }

        $kunci = fn (Pengumuman $p) => [Pengumuman::peringkatTipe($p->tipe_banner), $p->created_at?->toDateString(), (string) $p->tgl_selesai, $p->created_at, $p->id];

        return $query->with('pembuat:id,name')->get()
            ->sort(function (Pengumuman $a, Pengumuman $b) use ($kunci) {
                [$ta, $ha, $sa, $wa, $ia] = $kunci($a);
                [$tb, $hb, $sb, $wb, $ib] = $kunci($b);

                return [$ta, $hb, $sa, $wb, $ib] <=> [$tb, $ha, $sb, $wa, $ia];
            })
            ->values()
            ->map(fn (Pengumuman $p) => [
                'id' => $p->id,
                'judul' => $p->judul,
                'konten' => $p->konten,
                'tipe_banner' => $p->tipe_banner,
                'tgl_mulai' => $p->tgl_mulai,
                'tgl_selesai' => $p->tgl_selesai,
                'created_at' => $p->created_at?->toISOString(),
                'pembuat' => ['name' => $p->namaPembuatTampil()],
            ]);
    }

    /** Apakah role user melihat semua pengumuman aktif di dashboard (Admin, HC). */
    public static function lihatSemua(?User $user): bool
    {
        return $user !== null && in_array((int) $user->role_id, self::ROLE_LIHAT_SEMUA, true);
    }

    /**
     * 403 bila tidak berhak (ubah: pembuat/Admin; cabut: juga role HC untuk pengingat aset); pesan bila sudah
     * dicabut. Null = boleh.
     */
    private function tolakKelola(User $user, Pengumuman $pengumuman, bool $cabut = false): ?RedirectResponse
    {
        $berhak = (int) $user->role_id === 1 || (int) $pengumuman->pembuat_id === (int) $user->id
            || ($cabut && $pengumuman->sumber === Pengumuman::SUMBER_PENGINGAT_ASET
                && in_array((int) $user->role_id, Pengumuman::ROLE_CABUT_OTOMATIS, true));
        if (! $berhak) {
            abort(403, $cabut
                ? 'Pengumuman hanya dapat dicabut oleh pembuatnya dan Admin (pengingat aset: juga HC).'
                : 'Pengumuman hanya dapat diubah oleh pembuatnya dan Admin.');
        }

        if (! $pengumuman->is_aktif) {
            return redirect()->route('pengumuman.index')->with('error', 'Pengumuman ini sudah dicabut dan tidak dapat diubah lagi.');
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function aturan(): array
    {
        return [
            'judul' => 'required|string|max:'.self::PANJANG_MAKS_JUDUL,
            'konten' => 'required|string|max:'.self::PANJANG_MAKS_ISI,
            // Sasaran: "Global" atau id departemen yang ada
            'target_audiens' => ['required', 'string', function (string $atribut, mixed $nilai, \Closure $gagal) {
                $sah = $nilai === Pengumuman::SASARAN_GLOBAL
                    || (ctype_digit((string) $nilai) && Departemen::whereKey((int) $nilai)->exists());
                if (! $sah) {
                    $gagal('Sasaran harus Global atau departemen yang terdaftar.');
                }
            }],
            'tgl_mulai' => 'required|date',
            'tgl_selesai' => 'required|date|after_or_equal:tgl_mulai',
            'tipe_banner' => ['required', Rule::in(Pengumuman::TIPE)],
        ];
    }

    /** @return array<string, string> */
    private function pesan(): array
    {
        return [
            'judul.max' => 'Judul maksimal '.self::PANJANG_MAKS_JUDUL.' karakter.',
            'konten.max' => 'Isi pengumuman maksimal '.number_format(self::PANJANG_MAKS_ISI, 0, ',', '.').' karakter.',
            'tgl_selesai.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ];
    }

    /** @return list<array{id: int, kode_departemen: string, nama_departemen: string}> */
    private function pilihanDepartemen(): array
    {
        return Departemen::orderBy('nama_departemen')->get(['id', 'kode_departemen', 'nama_departemen'])
            ->map(fn (Departemen $d) => $d->only(['id', 'kode_departemen', 'nama_departemen']))->all();
    }

    /** @return array<int, string> id => "HC – Human Capital" */
    private function labelDepartemen(): array
    {
        /** @var EloquentCollection<int, Departemen> $departemen */
        $departemen = Departemen::query()->get(['id', 'kode_departemen', 'nama_departemen']);

        return $departemen->mapWithKeys(fn (Departemen $d) => [$d->id => "{$d->kode_departemen} – {$d->nama_departemen}"])->all();
    }

    /** @param  array<int, string>  $labelDepartemen */
    private function labelSasaran(?string $sasaran, array $labelDepartemen): string
    {
        if ($sasaran === Pengumuman::SASARAN_GLOBAL) {
            return 'Global (semua karyawan)';
        }

        return $labelDepartemen[(int) $sasaran] ?? "Departemen tidak ditemukan (#{$sasaran})";
    }
}
