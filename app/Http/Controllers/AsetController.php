<?php

namespace App\Http\Controllers;

use App\Models\Aset;
use App\Models\Karyawan;
use App\Models\PengaturanSuratLayout;
use App\Services\Aset\AuditAset;
use App\Services\Aset\PenomoranKodeAset;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Symfony\Component\HttpFoundation\Response;

class AsetController extends Controller
{
    /** Kunci session untuk URL daftar aset terakhir (dengan filter). */
    private const SESSION_URL_DAFTAR = 'aset.index_url';

    /** Batas wajar harga beli (rupiah bulat); kolom DB menampung lebih besar, tetapi di atas ini hampir pasti salah ketik. */
    public const HARGA_MAKS = 10_000_000_000;

    /** Kolom yang boleh dipakai untuk sorting (nama param => kolom DB). */
    private const KOLOM_SORT = [
        'kode' => 'kode_aset',
        'nama' => 'nama_aset',
        'kategori' => 'kategori',
        'harga' => 'harga_beli',
        'status' => 'status',
    ];

    private const PILIHAN_PER_HALAMAN = [10, 25, 50];

    private const KATEGORI = ['Elektronik', 'Kendaraan', 'Furniture', 'Lisensi'];

    private const STATUS = ['Tersedia', 'Dipakai', 'Rusak', 'Maintenance'];

    // [ADMIN / GA] Menampilkan Dasbor Manajemen Aset
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $kategori = in_array($request->query('kategori'), self::KATEGORI, true) ? $request->query('kategori') : null;
        $status = in_array($request->query('status'), self::STATUS, true) ? $request->query('status') : null;
        $pemegang = $this->filterPemegang($request->query('pemegang'));
        $sort = array_key_exists((string) $request->query('sort'), self::KOLOM_SORT) ? $request->query('sort') : null;
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) $request->query('per_page'), self::PILIHAN_PER_HALAMAN, true)
            ? (int) $request->query('per_page')
            : self::PILIHAN_PER_HALAMAN[0];

        $asets = Aset::with(['penanggungJawab:id,nama_lengkap,departemen_id', 'penanggungJawab.departemen:id,nama_departemen'])
            ->when($search !== '', function ($query) use ($search) {
                // Escape wildcard LIKE agar input user diperlakukan sebagai teks biasa
                $kata = '%'.addcslashes($search, '\\%_').'%';
                // Dibungkus satu grup agar orWhere tidak mengabaikan filter lain
                $query->where(function ($q) use ($kata) {
                    $q->where('nama_aset', 'like', $kata)
                        ->orWhere('kode_aset', 'like', $kata)
                        ->orWhereHas('penanggungJawab', fn ($k) => $k->where('nama_lengkap', 'like', $kata));
                });
            })
            ->when($kategori !== null, fn ($query) => $query->where('kategori', $kategori))
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($pemegang === 'gudang', fn ($query) => $query->whereNull('penanggung_jawab_id'))
            ->when($pemegang === 'ditugaskan', fn ($query) => $query->whereNotNull('penanggung_jawab_id'))
            ->when(is_int($pemegang), fn ($query) => $query->where('penanggung_jawab_id', $pemegang))
            ->when($sort !== null, fn ($query) => $query->orderBy(self::KOLOM_SORT[$sort], $dir))
            // Urutan default (tanpa sort) tetap seperti sebelumnya: terbaru dulu
            ->when($sort === null, fn ($query) => $query->latest())
            ->orderBy('asets.id', $sort === null ? 'desc' : $dir)
            ->paginate($perPage)
            ->withQueryString()
            // Props hanya kolom yang ditampilkan (SRS 22 T10): tanpa data pribadi pemegang
            ->through(fn (Aset $a) => [
                'id' => $a->id,
                'kode_aset' => $a->kode_aset,
                'nama_aset' => $a->nama_aset,
                'kategori' => $a->kategori,
                'harga_beli' => $a->harga_beli,
                'tgl_expired_pajak' => $a->tgl_expired_pajak,
                // Sisa hari menuju jatuh tempo (negatif = sudah lewat), dihitung per tanggal Jakarta (A8)
                'sisa_hari_pajak' => $a->tgl_expired_pajak
                    ? (int) now()->startOfDay()->diffInDays(Carbon::parse($a->tgl_expired_pajak)->startOfDay(), false)
                    : null,
                'status' => $a->status,
                'qr_code_path' => $a->qr_code_path,
                'penanggung_jawab_id' => $a->penanggung_jawab_id,
                'penanggung_jawab' => $a->penanggungJawab ? [
                    'nama_lengkap' => $a->penanggungJawab->nama_lengkap,
                    'departemen' => $a->penanggungJawab->departemen ? ['nama_departemen' => $a->penanggungJawab->departemen->nama_departemen] : null,
                ] : null,
            ]);

        // Simpan URL daftar agar tombol "Batal" & redirect setelah update/hapus mempertahankan filter
        $request->session()->put(self::SESSION_URL_DAFTAR, $request->fullUrl());

        return Inertia::render('Aset/Index', [
            'asets' => $asets,
            'filters' => [
                'search' => $search,
                'kategori' => $kategori ?? '',
                'status' => $status ?? '',
                'pemegang' => $pemegang === null ? '' : (string) $pemegang,
                'sort' => $sort ?? '',
                'dir' => $sort ? $dir : '',
                'per_page' => $perPage,
            ],
            'pilihanPerHalaman' => self::PILIHAN_PER_HALAMAN,
            'kategoris' => self::KATEGORI,
            'statuses' => self::STATUS,
            // Hanya karyawan yang sedang memegang aset, agar dropdown tetap pendek
            'pemegangs' => Karyawan::whereIn('id', Aset::whereNotNull('penanggung_jawab_id')->select('penanggung_jawab_id'))
                ->orderBy('nama_lengkap')
                ->get(['id', 'nama_lengkap']),
        ]);
    }

    /**
     * Normalisasi filter pemegang: 'gudang', 'ditugaskan', id karyawan, atau null (semua).
     */
    private function filterPemegang(mixed $nilai): string|int|null
    {
        if (in_array($nilai, ['gudang', 'ditugaskan'], true)) {
            return $nilai;
        }

        return is_string($nilai) && ctype_digit($nilai) && (int) $nilai > 0 ? (int) $nilai : null;
    }

    /** URL daftar aset terakhir (dengan filter), fallback ke index polos. */
    private function urlDaftar(): string
    {
        $url = session(self::SESSION_URL_DAFTAR);
        $dasar = route('admin.aset.index');

        // Hanya terima URL halaman daftar aset sendiri
        return is_string($url) && ($url === $dasar || str_starts_with($url, $dasar.'?')) ? $url : $dasar;
    }

    /**
     * Daftar karyawan aktif untuk pilihan pemegang: hanya id, nama, dan nama departemen (SRS 22 T10).
     *
     * @return list<array{id: int, nama_lengkap: string, departemen: ?array{nama_departemen: string}}>
     */
    private function pilihanPemegang(): array
    {
        return Karyawan::with('departemen:id,nama_departemen')
            ->where('status_aktif', true)
            ->orderBy('nama_lengkap')
            ->get(['id', 'nama_lengkap', 'departemen_id'])
            ->map(fn (Karyawan $k) => [
                'id' => $k->id,
                'nama_lengkap' => $k->nama_lengkap,
                'departemen' => $k->departemen ? ['nama_departemen' => $k->departemen->nama_departemen] : null,
            ])->all();
    }

    // [ADMIN / GA] Menampilkan Form Tambah Aset
    public function create()
    {
        return Inertia::render('Aset/Create', [
            'karyawans' => $this->pilihanPemegang(),
            'kembaliUrl' => $this->urlDaftar(),
        ]);
    }

    /**
     * Aturan isian aset (tambah dan ubah). Status dan pemegang harus konsisten (SRS 22 K2):
     * Tersedia = di gudang tanpa pemegang, Dipakai wajib pemegang, Rusak/Maintenance bebas;
     * pemegang selalu karyawan aktif yang tidak terhapus.
     *
     * @return array<string, mixed>
     */
    private function aturanAset(): array
    {
        return [
            'nama_aset' => 'required|string|max:150',
            'kategori' => ['required', Rule::in(self::KATEGORI)],
            'tgl_beli' => 'nullable|date|before_or_equal:today',
            // Rupiah bulat; "14500000.00" (nilai dari DB di form edit) tetap diterima
            'harga_beli' => ['nullable', 'regex:/^\d+(\.0{1,2})?$/', 'numeric', 'min:0', 'max:'.self::HARGA_MAKS],
            'tgl_expired_pajak' => ['nullable', 'date', Rule::when(fn ($input) => filled($input['tgl_beli'] ?? null), 'after_or_equal:tgl_beli')],
            'status' => ['required', Rule::in(self::STATUS)],
            'penanggung_jawab_id' => [
                'nullable', 'integer',
                'required_if:status,Dipakai',
                'prohibited_if:status,Tersedia',
                Rule::exists('karyawans', 'id')->where('status_aktif', true)->whereNull('deleted_at'),
            ],
        ];
    }

    /** @return array<string, string> */
    private function pesanAset(): array
    {
        return [
            'penanggung_jawab_id.required_if' => 'Aset berstatus Dipakai wajib punya pemegang.',
            'penanggung_jawab_id.prohibited_if' => 'Aset berstatus Tersedia berada di gudang dan tidak boleh punya pemegang.',
            'penanggung_jawab_id.exists' => 'Pemegang aset harus karyawan aktif.',
            'penanggung_jawab_id.integer' => 'Pemegang aset harus karyawan aktif.',
            'harga_beli.regex' => 'Harga beli harus bilangan bulat rupiah (tanpa sen).',
            'harga_beli.min' => 'Harga beli tidak boleh negatif.',
            'harga_beli.max' => 'Harga beli maksimal Rp10.000.000.000.',
            'tgl_beli.before_or_equal' => 'Tanggal pembelian tidak boleh di masa depan.',
            'tgl_expired_pajak.after_or_equal' => 'Tanggal jatuh tempo pajak tidak boleh sebelum tanggal pembelian.',
        ];
    }

    // [ADMIN / GA] Menyimpan Aset & Mencetak QR Code Otomatis
    public function store(Request $request, PenomoranKodeAset $penomoran, AuditAset $audit)
    {
        // Hanya isian tervalidasi yang disimpan (kode dan QR ditentukan sistem)
        $dataValid = $request->validate($this->aturanAset(), $this->pesanAset());

        // Nomor dipesan dari penghitung per tahun dan aset disimpan dalam satu transaksi (SRS 22 K4):
        // baris penghitung terkunci sampai selesai, jadi dua penyimpanan bersamaan tidak bentrok.
        DB::transaction(function () use ($dataValid, $penomoran, $audit) {
            $kodeAset = $penomoran->berikutnya();
            $aset = Aset::create(array_merge($dataValid, ['kode_aset' => $kodeAset]));

            // QR berisi URL halaman scan publik
            $qrFileName = 'qr_codes/'.$kodeAset.'.svg';
            Storage::disk('public')->put($qrFileName, QrCode::size(300)->generate(route('aset.scan', $kodeAset)));
            $aset->update(['qr_code_path' => $qrFileName]);

            $audit->tambah($aset);
        });

        return redirect()->route('admin.aset.index')->with('success', 'Aset baru berhasil dicatat dan QR Code telah diterbitkan!');
    }

    /**
     * Halaman publik dari QR aset. Tanpa login hanya kode, nama, kategori, status, dan departemen
     * pemegang; nama pemegang hanya untuk pengguna yang login. Harga, tanggal, dan data pribadi
     * tidak pernah dikirim. Kode yang tidak dikenal memakai satu halaman 404 yang sama.
     */
    public function showPublic(Request $request, string $kode_aset): Response
    {
        $aset = Aset::with(['penanggungJawab' => fn ($q) => $q->withTrashed()->select('id', 'nama_lengkap', 'departemen_id'),
            'penanggungJawab.departemen:id,nama_departemen'])
            ->where('kode_aset', $kode_aset)
            ->first();

        $kerangka = [
            'perusahaan' => PengaturanSuratLayout::kopHalamanPublik(),
            'diverifikasi_pada' => now()->format('Y-m-d H:i:s'),
        ];

        // Perbandingan persis: collation MySQL tidak membedakan huruf besar/kecil
        if (! $aset || $aset->kode_aset !== $kode_aset) {
            return Inertia::render('Aset/ScanTidakValid', $kerangka)
                ->toResponse($request)
                ->setStatusCode(404);
        }

        $pemegang = $aset->penanggungJawab;
        $data = [
            'kode_aset' => $aset->kode_aset,
            'nama_aset' => $aset->nama_aset,
            'kategori' => $aset->kategori,
            'status' => $aset->status,
            'ditugaskan' => $aset->penanggung_jawab_id !== null,
            'departemen' => $pemegang?->departemen?->nama_departemen,
        ];
        if ($request->user()) {
            $data['pemegang'] = $pemegang?->nama_lengkap;
        }

        return Inertia::render('Aset/Scan', $kerangka + ['aset' => $data])->toResponse($request);
    }

    public function edit($id)
    {
        $aset = Aset::findOrFail($id);

        // Pemegang lama yang sudah nonaktif/terhapus tidak ada di daftar; dikirim terpisah agar form
        // menampilkannya sebagai "nonaktif, harus diganti" alih-alih diam-diam tampil "tidak ditugaskan".
        $pemegang = $aset->penanggung_jawab_id
            ? Karyawan::withTrashed()->find($aset->penanggung_jawab_id, ['id', 'nama_lengkap', 'status_aktif', 'deleted_at'])
            : null;
        $pemegangNonaktif = $pemegang && (! $pemegang->status_aktif || $pemegang->trashed())
            ? ['id' => $pemegang->id, 'nama_lengkap' => $pemegang->nama_lengkap]
            : null;

        return Inertia::render('Aset/Edit', [
            'aset' => $aset->only(['id', 'kode_aset', 'nama_aset', 'kategori', 'tgl_beli', 'harga_beli', 'tgl_expired_pajak', 'status', 'penanggung_jawab_id']),
            'karyawans' => $this->pilihanPemegang(),
            'kembaliUrl' => $this->urlDaftar(),
            'pemegangNonaktif' => $pemegangNonaktif,
        ]);
    }

    // [ADMIN / GA] Memperbarui Data Aset
    public function update(Request $request, AuditAset $audit, $id)
    {
        $aset = Aset::findOrFail($id);

        // Hanya field yang divalidasi yang disimpan, agar kode_aset dan qr_code_path tidak bisa diubah lewat request
        $dataValid = $request->validate($this->aturanAset(), $this->pesanAset());

        DB::transaction(function () use ($aset, $dataValid, $audit) {
            $lama = $audit->keadaan($aset);
            $aset->update($dataValid);
            $audit->ubah($lama, $aset->refresh());
        });

        return redirect($this->urlDaftar())->with('success', 'Data Aset berhasil diperbarui!');
    }

    // [ADMIN / GA] Menghapus Data Aset & File QR Code
    public function destroy(AuditAset $audit, $id)
    {
        $aset = Aset::findOrFail($id);

        // Aset yang masih dipegang karyawan harus dikembalikan dulu (SRS 22 K4); kodenya tidak dipakai ulang
        if ($aset->penanggung_jawab_id !== null) {
            return redirect($this->urlDaftar())->with('error', "Aset {$aset->kode_aset} masih dipegang karyawan. Kembalikan aset ke gudang (kosongkan pemegang) sebelum menghapus.");
        }

        DB::transaction(function () use ($aset, $audit) {
            $audit->hapus($aset);
            $aset->delete();
        });

        // Berkas QR dihapus setelah transaksi berhasil, agar tidak hilang bila penghapusan gagal
        if ($aset->qr_code_path) {
            Storage::disk('public')->delete($aset->qr_code_path);
        }

        return redirect($this->urlDaftar())->with('success', 'Aset dan QR Code berhasil dihapus permanen!');
    }
}
