<?php

namespace App\Http\Controllers\Kepegawaian;

use App\Http\Controllers\Controller;
use App\Models\Aset;
use App\Models\AuditTrail;
use App\Models\Departemen;
use App\Models\DokumenKaryawan;
use App\Models\Golongan;
use App\Models\Jabatan;
use App\Models\Karyawan; // <-- Model baru
use App\Models\KeluargaKaryawan;
use App\Models\PengajuanCuti;
use App\Models\PinjamanKaryawan;
use App\Models\RiwayatGaji;
use App\Models\RiwayatJabatan;
use App\Models\SaldoCuti; // <-- Untuk upload file
use App\Models\User;
use App\Services\Kepegawaian\DataSensitifKaryawan;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class KaryawanController extends Controller
{
    /** Kunci session untuk URL terakhir halaman daftar (beserta filter/sort/halaman). */
    private const SESSION_URL_DAFTAR = 'karyawan.index_url';

    /** Kolom yang boleh dipakai sorting (whitelist). */
    private const KOLOM_SORT = ['nama', 'nik', 'departemen'];

    /** Pilihan jumlah baris per halaman. */
    private const PILIHAN_PER_HALAMAN = [10, 25, 50];

    /** Data sensitif opsional yang boleh dikosongkan lewat centang "Hapus nilai ini" di Edit. */
    private const SENSITIF_BOLEH_DIHAPUS = ['npwp', 'no_rek_bca', 'no_bpjs_kesehatan', 'no_bpjs_ketenagakerjaan'];

    /** Pesan umum bila simpan gagal karena error tak terduga (detail hanya di log, bukan ke pengguna). */
    private const PESAN_GAGAL_SIMPAN = 'Gagal menyimpan data, silakan coba lagi atau hubungi admin.';

    /**
     * Pesan validasi keunikan NIK/email (NIK juga menjadi username, email juga menjadi email akun).
     *
     * @return array<string, string>
     */
    private function pesanKeunikan(): array
    {
        return [
            'nik_internal.unique' => 'NIK ini sudah dipakai karyawan lain atau sebagai username akun lain.',
            'email_kantor.unique' => 'Email ini sudah dipakai karyawan atau akun lain.',
        ];
    }

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $departemen = $request->query('departemen');
        $jabatan = $request->query('jabatan');
        $status = in_array($request->query('status'), ['aktif', 'nonaktif'], true) ? $request->query('status') : null;
        $sort = in_array($request->query('sort'), self::KOLOM_SORT, true) ? $request->query('sort') : null;
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        $perPage = in_array((int) $request->query('per_page'), self::PILIHAN_PER_HALAMAN, true)
            ? (int) $request->query('per_page')
            : self::PILIHAN_PER_HALAMAN[0];

        $karyawans = Karyawan::with(['departemen', 'jabatan', 'golongan', 'atasan'])
            ->when($search !== '', function ($query) use ($search) {
                // Escape wildcard LIKE agar input user diperlakukan sebagai teks biasa
                $kata = '%'.addcslashes($search, '\\%_').'%';
                // Dibungkus satu grup agar orWhere tidak mengabaikan filter lain
                $query->where(function ($q) use ($kata) {
                    $q->where('nama_lengkap', 'like', $kata)
                        ->orWhere('nik_internal', 'like', $kata)
                        ->orWhere('email_kantor', 'like', $kata);
                });
            })
            ->when(filled($departemen), fn ($query) => $query->where('departemen_id', (int) $departemen))
            ->when(filled($jabatan), fn ($query) => $query->where('jabatan_id', (int) $jabatan))
            ->when($status !== null, fn ($query) => $query->where('status_aktif', $status === 'aktif'))
            ->when($sort === 'nama', fn ($query) => $query->orderBy('nama_lengkap', $dir))
            ->when($sort === 'nik', fn ($query) => $query->orderBy('nik_internal', $dir))
            ->when($sort === 'departemen', fn ($query) => $query->orderBy(
                Departemen::select('nama_departemen')->whereColumn('departemens.id', 'karyawans.departemen_id'),
                $dir
            ))
            // Urutan default (tanpa sort) tetap seperti sebelumnya: terbaru dulu
            ->when($sort === null, fn ($query) => $query->latest())
            ->orderBy('karyawans.id', $sort === null ? 'desc' : $dir)
            ->paginate($perPage)
            ->withQueryString()
            // Flag untuk label atasan kosong (jabatan sudah di-eager-load, tanpa query tambahan)
            ->through(fn (Karyawan $k) => $k->setAttribute('is_direksi', $k->isDireksi()));

        // Simpan URL daftar agar tombol "Kembali" & redirect setelah update/hapus mempertahankan filter
        $request->session()->put(self::SESSION_URL_DAFTAR, $request->fullUrl());

        return Inertia::render('Kepegawaian/Karyawan/Index', [
            'karyawans' => $karyawans,
            'filters' => [
                'search' => $search,
                'departemen' => filled($departemen) ? (string) (int) $departemen : '',
                'jabatan' => filled($jabatan) ? (string) (int) $jabatan : '',
                'status' => $status ?? '',
                'sort' => $sort ?? '',
                'dir' => $sort ? $dir : '',
                'per_page' => $perPage,
            ],
            'pilihanPerHalaman' => self::PILIHAN_PER_HALAMAN,
            'departemens' => Departemen::orderBy('nama_departemen')->get(['id', 'nama_departemen']),
            'jabatans' => Jabatan::orderBy('nama_jabatan')->get(['id', 'nama_jabatan']),
        ]);
    }

    /** URL daftar karyawan terakhir (dengan filter), fallback ke index polos. */
    private function urlDaftar(): string
    {
        $url = session(self::SESSION_URL_DAFTAR);
        $dasar = route('karyawan.index');

        // Hanya terima URL halaman daftar karyawan sendiri
        return is_string($url) && ($url === $dasar || str_starts_with($url, $dasar.'?')) ? $url : $dasar;
    }

    public function create()
    {
        return Inertia::render('Kepegawaian/Karyawan/Create', [
            'departemens' => Departemen::orderBy('nama_departemen')->get(),
            'jabatans' => Jabatan::orderBy('nama_jabatan')->get(),
            'golongans' => Golongan::orderBy('kode_golongan')->get(),
            'ptkps' => DB::table('master_ptkps')->get(),
            'atasans' => Karyawan::where('status_aktif', true)->orderBy('nama_lengkap')->get(),
            // roles tidak perlu lagi dikirim ke view karena di-set default
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            // ... validasi dasar ...
            'nik_internal' => ['required', 'string', 'max:50', 'bail', 'unique:karyawans', Rule::unique('users', 'username')],
            'nama_lengkap' => 'required|string|max:150',
            'jenis_kelamin' => 'required|in:Laki-laki,Perempuan',
            'tempat_lahir' => 'required|string|max:100',
            'tgl_lahir' => 'required|date',
            'agama' => 'required|string|max:30',
            'status_pernikahan' => 'required|string|max:30',
            'alamat_ktp' => 'required|string',
            'alamat_domisili' => 'nullable|string',
            'email_kantor' => ['required', 'email', 'bail', 'unique:karyawans', Rule::unique('users', 'email')],
            'no_telp' => 'nullable|string|max:20',
            'tgl_bergabung' => 'required|date',
            'departemen_id' => 'required|exists:departemens,id',
            'jabatan_id' => 'required|exists:jabatans,id',
            'nama_posisi' => 'nullable|string|max:150', // judul posisi di bagan (mis. Head of Artistic)
            'golongan_id' => 'required|exists:golongans,id',
            'ptkp_id' => 'required|exists:master_ptkps,id',
            'atasan_id' => 'nullable|exists:karyawans,id',
            'no_ktp' => 'required|string',
            'npwp' => 'nullable|string',
            'no_rek_bca' => 'nullable|string',
            'no_bpjs_kesehatan' => 'nullable|string',
            'no_bpjs_ketenagakerjaan' => 'nullable|string',
            'nama_kontak_darurat' => 'required|string|max:150',
            'no_telp_darurat' => 'required|string|max:20',

            // Validasi Array Data Keluarga
            'keluargas' => 'nullable|array',
            'keluargas.*.jenis_relasi' => 'required|string',
            'keluargas.*.nama_anggota' => 'required|string|max:150',
            'keluargas.*.nik_keluarga' => 'nullable|string',
            'keluargas.*.tgl_lahir' => 'nullable|date',
            'keluargas.*.jenis_kelamin' => 'required|in:Laki-laki,Perempuan',
            'keluargas.*.status_tanggungan_bpjs' => 'boolean',
        ], $this->pesanKeunikan());

        $alamatDomisili = $validated['alamat_domisili'] ?? $validated['alamat_ktp'];

        DB::beginTransaction();
        try {
            $user = User::create([
                'name' => $validated['nama_lengkap'],
                'username' => $validated['nik_internal'],
                'email' => $validated['email_kantor'],
                'password' => Hash::make($validated['nik_internal']),
                'role_id' => 6,
            ]);

            $karyawan = Karyawan::create([
                'user_id' => $user->id,
                'departemen_id' => $validated['departemen_id'],
                'jabatan_id' => $validated['jabatan_id'],
                'nama_posisi' => $validated['nama_posisi'] ?? null,
                'golongan_id' => $validated['golongan_id'],
                'ptkp_id' => $validated['ptkp_id'],
                'atasan_id' => $validated['atasan_id'] ?? null,
                'nik_internal' => $validated['nik_internal'],
                'nama_lengkap' => $validated['nama_lengkap'],
                'jenis_kelamin' => $validated['jenis_kelamin'],
                'tempat_lahir' => $validated['tempat_lahir'],
                'tgl_lahir' => $validated['tgl_lahir'],
                'agama' => $validated['agama'],
                'status_pernikahan' => $validated['status_pernikahan'],
                'alamat_ktp' => $validated['alamat_ktp'],
                'alamat_domisili' => $alamatDomisili,
                'email_kantor' => $validated['email_kantor'],
                'no_telp' => $validated['no_telp'] ?? null,
                'tgl_bergabung' => $validated['tgl_bergabung'],
                'no_ktp_encrypted' => Crypt::encryptString($validated['no_ktp']),
                'npwp_encrypted' => ! empty($validated['npwp']) ? Crypt::encryptString($validated['npwp']) : null,
                'no_rek_bca_encrypted' => ! empty($validated['no_rek_bca']) ? Crypt::encryptString($validated['no_rek_bca']) : null,
                'no_bpjs_kesehatan' => $validated['no_bpjs_kesehatan'] ?? null,
                'no_bpjs_ketenagakerjaan' => $validated['no_bpjs_ketenagakerjaan'] ?? null,
                'nama_kontak_darurat' => $validated['nama_kontak_darurat'],
                'no_telp_darurat' => $validated['no_telp_darurat'],
                'status_aktif' => true,
            ]);

            // Simpan Data Anggota Keluarga jika diisi
            if (! empty($request->keluargas)) {
                foreach ($request->keluargas as $kel) {
                    KeluargaKaryawan::create([
                        'karyawan_id' => $karyawan->id,
                        'jenis_relasi' => $kel['jenis_relasi'],
                        'nama_anggota' => $kel['nama_anggota'],
                        'nik_keluarga_encrypted' => ! empty($kel['nik_keluarga']) ? Crypt::encryptString($kel['nik_keluarga']) : null,
                        'tgl_lahir' => $kel['tgl_lahir'] ?? null,
                        'jenis_kelamin' => $kel['jenis_kelamin'],
                        'status_tanggungan_bpjs' => $kel['status_tanggungan_bpjs'] ?? false,
                    ]);
                }
            }

            DB::commit();

            return redirect()->route('karyawan.index')->with('success', 'Karyawan beserta data keluarga berhasil didaftarkan!');
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()->withErrors(['error' => self::PESAN_GAGAL_SIMPAN]);
        }
    }

    public function edit($id)
    {
        $karyawan = Karyawan::with(['user', 'keluargas'])->findOrFail($id);

        return Inertia::render('Kepegawaian/Karyawan/Edit', [
            'karyawan' => $karyawan,
            // Hanya versi tersamar; nomor lengkap tidak dikirim (field kosong saat simpan = nilai lama tetap)
            'data_sensitif' => Gate::allows('lihat-data-sensitif', $karyawan) ? DataSensitifKaryawan::ringkasan($karyawan) : null,
            'departemens' => Departemen::orderBy('nama_departemen')->get(),
            'jabatans' => Jabatan::orderBy('nama_jabatan')->get(),
            'golongans' => Golongan::orderBy('kode_golongan')->get(),
            'ptkps' => DB::table('master_ptkps')->get(),
            'atasans' => Karyawan::where('status_aktif', true)->where('id', '!=', $id)->orderBy('nama_lengkap')->get(),
            'kembaliUrl' => $this->urlDaftar(),
        ]);
    }

    public function update(Request $request, $id)
    {
        $karyawan = Karyawan::findOrFail($id);

        $validated = $request->validate([
            'nik_internal' => [
                'required', 'string', 'max:50', 'bail',
                Rule::unique('karyawans', 'nik_internal')->ignore($karyawan->id),
                Rule::unique('users', 'username')->ignore($karyawan->user_id),
            ],
            'nama_lengkap' => 'required|string|max:150',
            'jenis_kelamin' => 'nullable|in:Laki-laki,Perempuan', // #61: opsional saat edit (data lama banyak yang kosong)
            'tempat_lahir' => 'required|string|max:100',
            'tgl_lahir' => 'required|date',
            'agama' => 'required|string|max:30',
            'status_pernikahan' => 'required|string|max:30',
            'alamat_ktp' => 'nullable|string',
            'alamat_domisili' => 'nullable|string',
            'email_kantor' => [
                'required', 'email', 'bail',
                Rule::unique('karyawans', 'email_kantor')->ignore($karyawan->id),
                Rule::unique('users', 'email')->ignore($karyawan->user_id),
            ],
            'no_telp' => 'nullable|string|max:20',
            'tgl_bergabung' => 'required|date',
            'departemen_id' => 'required|exists:departemens,id',
            'jabatan_id' => 'required|exists:jabatans,id',
            'nama_posisi' => 'nullable|string|max:150', // judul posisi di bagan (mis. Head of Artistic)
            'golongan_id' => 'required|exists:golongans,id',
            'ptkp_id' => 'required|exists:master_ptkps,id',

            // FIX 1: Gunakan not_in:$id bukan different:id
            'atasan_id' => 'nullable|exists:karyawans,id|not_in:'.$karyawan->id,

            // KTP wajib hanya bila belum pernah tersimpan; kosong = nilai lama tetap
            'no_ktp' => [Rule::requiredIf(blank($karyawan->no_ktp_encrypted)), 'nullable', 'string'],
            'npwp' => 'nullable|string',
            'no_rek_bca' => 'nullable|string',
            'no_bpjs_kesehatan' => 'nullable|string',
            'no_bpjs_ketenagakerjaan' => 'nullable|string',
            'nama_kontak_darurat' => 'nullable|string|max:150',
            'no_telp_darurat' => 'nullable|string|max:20',
            'status_aktif' => 'required|boolean',
            // Tanggal & alasan non-aktif wajib saat menonaktifkan; dipakai prorata gaji bulan terakhir
            'tgl_non_aktif' => [Rule::requiredIf(fn () => ! $request->boolean('status_aktif')), 'nullable', 'date', 'after_or_equal:tgl_bergabung'],
            'alasan_non_aktif' => [Rule::requiredIf(fn () => ! $request->boolean('status_aktif')), 'nullable', 'string', 'max:255'],

            // FIX 2: Tambahkan validasi untuk form dinamis Keluarga
            'keluargas' => 'nullable|array',
            // id baris lama wajib milik karyawan ini (tidak bisa mengubah keluarga karyawan lain)
            'keluargas.*.id' => [
                'nullable', 'integer', 'distinct',
                Rule::exists('keluarga_karyawans', 'id')->where('karyawan_id', $karyawan->id),
            ],
            'keluargas.*.jenis_relasi' => 'required|string',
            'keluargas.*.nama_anggota' => 'required|string|max:150',
            'keluargas.*.nik_keluarga' => 'nullable|string',
            'keluargas.*.tgl_lahir' => 'nullable|date',
            'keluargas.*.jenis_kelamin' => 'required|in:Laki-laki,Perempuan',
            'keluargas.*.status_tanggungan_bpjs' => 'boolean',
            'keluargas.*.hapus_nik' => 'boolean',

            // Centang "Hapus nilai ini" untuk data sensitif opsional (KTP wajib, tidak bisa dihapus)
            'hapus_sensitif' => 'nullable|array',
            'hapus_sensitif.*' => [Rule::in(self::SENSITIF_BOLEH_DIHAPUS)],
        ], $this->pesanKeunikan() + [
            'tgl_non_aktif.required' => 'Tanggal non-aktif wajib diisi saat menonaktifkan karyawan.',
            'tgl_non_aktif.after_or_equal' => 'Tanggal non-aktif tidak boleh sebelum tanggal bergabung.',
            'alasan_non_aktif.required' => 'Alasan non-aktif wajib diisi saat menonaktifkan karyawan.',
        ]);

        // GATEKEEPER EXIT CLEARANCE: aset APA PUN atas nama karyawan (semua status) dan kasbon belum selesai
        if ($karyawan->status_aktif == true && $validated['status_aktif'] == false) {
            $kodeAset = $this->kodeAsetDipegang($karyawan->id);
            $hutangKasbon = $this->jumlahKasbonBelumSelesai($karyawan->id);

            if ($kodeAset->isNotEmpty() || $hutangKasbon > 0) {
                return back()->withErrors([
                    'error' => 'EXIT CLEARANCE DITOLAK: Karyawan ini tidak bisa dinonaktifkan karena '
                        .$this->alasanTertahan($kodeAset, $hutangKasbon)
                        .'. Lakukan serah terima aset dan pelunasan kasbon terlebih dahulu.',
                ]);
            }
        }

        DB::beginTransaction();
        try {
            // Update akun user. Username hanya ikut NIK bila NIK berubah DAN username lama = NIK lama
            // (username otomatis); username buatan manual (mis. hakim, staff.hc1) tidak pernah ditimpa.
            $user = User::findOrFail($karyawan->user_id);
            $usernameLama = $user->username;
            $usernameBaru = $this->usernameSetelahEdit($usernameLama, $karyawan->nik_internal, $validated['nik_internal']);
            $user->update([
                'name' => $validated['nama_lengkap'],
                'username' => $usernameBaru,
                'email' => $validated['email_kantor'],
            ]);
            if ($usernameBaru !== $usernameLama) {
                $this->catatGantiUsername($request, $karyawan, $usernameLama, $usernameBaru);
            }

            // Update Biodata Karyawan
            $karyawan->update([
                'departemen_id' => $validated['departemen_id'],
                'jabatan_id' => $validated['jabatan_id'],
                'nama_posisi' => $validated['nama_posisi'] ?? null,
                'golongan_id' => $validated['golongan_id'],
                'ptkp_id' => $validated['ptkp_id'],
                'atasan_id' => $validated['atasan_id'] ?? null,
                'nik_internal' => $validated['nik_internal'],
                'nama_lengkap' => $validated['nama_lengkap'],
                'jenis_kelamin' => $validated['jenis_kelamin'] ?? null,
                'tempat_lahir' => $validated['tempat_lahir'],
                'tgl_lahir' => $validated['tgl_lahir'],
                'agama' => $validated['agama'],
                'status_pernikahan' => $validated['status_pernikahan'],
                'alamat_ktp' => $validated['alamat_ktp'] ?? null,
                'alamat_domisili' => $validated['alamat_domisili'] ?? null,
                'email_kantor' => $validated['email_kantor'],
                'no_telp' => $validated['no_telp'] ?? null,
                'tgl_bergabung' => $validated['tgl_bergabung'],
                'nama_kontak_darurat' => $validated['nama_kontak_darurat'] ?? null,
                'no_telp_darurat' => $validated['no_telp_darurat'] ?? null,
                'status_aktif' => $validated['status_aktif'],
                // Aktif kembali = tanggal & alasan non-aktif dikosongkan
                'tgl_non_aktif' => $validated['status_aktif'] ? null : $validated['tgl_non_aktif'],
                'alasan_non_aktif' => $validated['status_aktif'] ? null : $validated['alasan_non_aktif'],
            ] + $this->dataSensitifDariForm($validated));

            // Keluarga: baris lama di-update di tempat (id & riwayat tetap), baris baru dibuat,
            // baris yang dihilangkan dari form dihapus.
            $this->sinkronKeluarga($karyawan, $validated['keluargas'] ?? []);

            DB::commit();

            return redirect($this->urlDaftar())->with('success', 'Data Karyawan berhasil diperbarui!');
        } catch (\Exception $e) {
            DB::rollBack();
            report($e);

            return back()->withErrors(['error' => self::PESAN_GAGAL_SIMPAN]);
        }
    }

    /**
     * Kolom sensitif yang diisi di form Edit. Field kosong tidak disertakan, sehingga nilai lama tetap
     * (form Edit tidak menerima nomor lengkap, hanya versi tersamar). Centang "Hapus nilai ini" = null.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, ?string>
     */
    private function dataSensitifDariForm(array $validated): array
    {
        $kolom = [];
        $dihapus = $validated['hapus_sensitif'] ?? [];
        foreach (DataSensitifKaryawan::JENIS as $jenis => [$namaKolom, $terenkripsi]) {
            if (in_array($jenis, $dihapus, true)) {
                $kolom[$namaKolom] = null;

                continue;
            }
            $nilai = trim((string) ($validated[$jenis] ?? ''));
            if ($nilai !== '') {
                $kolom[$namaKolom] = $terenkripsi ? Crypt::encryptString($nilai) : $nilai;
            }
        }

        return $kolom;
    }

    /**
     * Samakan data keluarga karyawan dengan isi form tanpa hapus-buat ulang.
     * Semua query dibatasi ke keluarga milik $karyawan; NIK keluarga tetap terenkripsi
     * dan hanya dienkripsi ulang bila diisi dengan nilai berbeda (kosong = tetap).
     *
     * @param  array<int, array{id?: int|null, jenis_relasi: string, nama_anggota: string, nik_keluarga?: string|null, tgl_lahir?: string|null, jenis_kelamin: string, status_tanggungan_bpjs?: bool}>  $barisForm
     */
    private function sinkronKeluarga(Karyawan $karyawan, array $barisForm): void
    {
        $idDipertahankan = collect($barisForm)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();

        $karyawan->keluargas()->whereNotIn('id', $idDipertahankan)->delete();

        foreach ($barisForm as $kel) {
            $nik = $kel['nik_keluarga'] ?? null;
            $data = [
                'jenis_relasi' => $kel['jenis_relasi'],
                'nama_anggota' => $kel['nama_anggota'],
                'tgl_lahir' => ! empty($kel['tgl_lahir']) ? $kel['tgl_lahir'] : null,
                'jenis_kelamin' => $kel['jenis_kelamin'],
                'status_tanggungan_bpjs' => $kel['status_tanggungan_bpjs'] ?? false,
            ];

            $lama = ! empty($kel['id']) ? $karyawan->keluargas()->whereKey($kel['id'])->first() : null;

            if ($lama === null) {
                $karyawan->keluargas()->create($data + [
                    'nik_keluarga_encrypted' => ! empty($nik) ? Crypt::encryptString($nik) : null,
                ]);

                continue;
            }

            // NIK kosong = nilai lama tetap (form Edit hanya menerima versi tersamar); centang hapus = null
            if (! empty($kel['hapus_nik'])) {
                $data['nik_keluarga_encrypted'] = null;
            } elseif (! empty($nik) && $this->dekripsiAman($lama->nik_keluarga_encrypted) !== (string) $nik) {
                $data['nik_keluarga_encrypted'] = Crypt::encryptString($nik);
            }

            $lama->update($data);
        }
    }

    /** Dekripsi nilai terenkripsi; kosong atau rusak dianggap string kosong. */
    private function dekripsiAman(?string $terenkripsi): string
    {
        if (empty($terenkripsi)) {
            return '';
        }

        try {
            return Crypt::decryptString($terenkripsi);
        } catch (\Exception $e) {
            return '';
        }
    }

    /**
     * Kode aset yang masih tercatat atas nama karyawan, apa pun statusnya (SRS 22 K3). Dipakai gerbang
     * nonaktif dan hapus karyawan agar aturannya satu.
     *
     * @return Collection<int, string>
     */
    private function kodeAsetDipegang(int $karyawanId): Collection
    {
        return Aset::where('penanggung_jawab_id', $karyawanId)->orderBy('kode_aset')->pluck('kode_aset');
    }

    private function jumlahKasbonBelumSelesai(int $karyawanId): int
    {
        return PinjamanKaryawan::where('karyawan_id', $karyawanId)
            ->whereIn('status', ['Pending', 'Menunggu Pencairan', 'Menunggu Approval Direktur', 'Berjalan'])
            ->count();
    }

    /** Kalimat alasan gerbang, mis. "masih memegang 2 aset (AST-2026-0001, AST-2026-0002) dan memiliki 1 kasbon yang belum selesai". */
    private function alasanTertahan(Collection $kodeAset, int $hutangKasbon): string
    {
        $alasan = [];
        if ($kodeAset->isNotEmpty()) {
            $alasan[] = 'masih memegang '.$kodeAset->count().' aset ('.$kodeAset->implode(', ').')';
        }
        if ($hutangKasbon > 0) {
            $alasan[] = "memiliki {$hutangKasbon} kasbon yang belum selesai";
        }

        return implode(' dan ', $alasan);
    }

    public function destroy($id)
    {
        $karyawan = Karyawan::findOrFail($id);

        $kodeAset = $this->kodeAsetDipegang($karyawan->id);
        $hutangKasbon = $this->jumlahKasbonBelumSelesai($karyawan->id);

        if ($kodeAset->isNotEmpty() || $hutangKasbon > 0) {
            return back()->withErrors([
                'error' => 'PENGHAPUSAN DITOLAK: Karyawan ini '.$this->alasanTertahan($kodeAset, $hutangKasbon).'.',
            ]);
        }

        DB::beginTransaction();
        try {
            $userId = $karyawan->user_id;
            $karyawan->delete();
            User::where('id', $userId)->delete();

            DB::commit();

            return redirect($this->urlDaftar())->with('success', 'Karyawan dan akun loginnya berhasil dihapus.');
        } catch (QueryException $e) {
            DB::rollBack();

            return back()->withErrors([
                'error' => 'SISTEM MENOLAK: Karyawan ini tidak dapat dihapus karena sudah memiliki riwayat transaksi (Absensi/Cuti/SPJ/Lembur) di sistem. Silakan Edit dan ubah statusnya menjadi "NON-AKTIF" sebagai gantinya.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'Gagal menghapus data: '.$e->getMessage()]);
        }
    }

    public function show($id)
    {
        $tahunSekarang = date('Y');

        $karyawan = Karyawan::with([
            'departemen',
            'jabatan',
            'atasan',
            'keluargas',
            'dokumens',
            'riwayatJabatans.jabatan',
            'riwayatGajis',
            'user.role',
            'golongan',
            'ptkp',
        ])->findOrFail($id);

        // Flag untuk label atasan kosong
        $karyawan->setAttribute('is_direksi', $karyawan->isDireksi());

        // Load Saldo Cuti Tahun Ini
        $saldoCuti = SaldoCuti::where('karyawan_id', $id)
            ->where('tahun_periode', $tahunSekarang)
            ->first();

        // Load Riwayat Cuti Karyawan
        $riwayatCuti = PengajuanCuti::where('karyawan_id', $id)
            ->orderBy('created_at', 'desc')
            ->get();

        return Inertia::render('Kepegawaian/Karyawan/Show', [
            'karyawan' => $karyawan,
            'data_sensitif' => Gate::allows('lihat-data-sensitif', $karyawan) ? DataSensitifKaryawan::ringkasan($karyawan) : null,
            'saldoCuti' => $saldoCuti ?? ['hak_cuti_tahunan' => 12, 'cuti_terpakai' => 0],
            'riwayatCuti' => $riwayatCuti,
            'jabatans' => Jabatan::all(),
            'bawahans' => Karyawan::where('atasan_id', $id)->get(),
            'kembaliUrl' => $this->urlDaftar(),
        ]);
    }

    public function updateGaji(Request $request, $id)
    {
        $karyawan = Karyawan::findOrFail($id);

        $request->validate([
            'nominal_gaji_pokok' => 'required|numeric|min:0',
            'effective_date_start' => 'required|date',
        ]);

        DB::beginTransaction();
        try {
            $riwayatAktif = RiwayatGaji::where('karyawan_id', $karyawan->id)
                ->whereNull('effective_date_end')
                ->orderBy('effective_date_start', 'desc')
                ->first();

            $dataLama = null;
            if ($riwayatAktif) {
                $tanggalTutup = Carbon::parse($request->effective_date_start)->subDay()->toDateString();
                $dataLama = [
                    'nominal_gaji_pokok' => $this->formatNominal($riwayatAktif->nominal_gaji_pokok),
                    'effective_date_start' => Carbon::parse($riwayatAktif->effective_date_start)->toDateString(),
                    'effective_date_end' => $tanggalTutup,
                ];
                $riwayatAktif->update(['effective_date_end' => $tanggalTutup]);
            }

            $baru = RiwayatGaji::create([
                'karyawan_id' => $karyawan->id,
                'nominal_gaji_pokok' => $request->nominal_gaji_pokok,
                'effective_date_start' => $request->effective_date_start,
            ]);

            $this->catatAuditGaji($request, $karyawan, $dataLama, [
                'riwayat_gaji_id' => $baru->id,
                'nominal_gaji_pokok' => $this->formatNominal($request->nominal_gaji_pokok),
                'effective_date_start' => Carbon::parse($request->effective_date_start)->toDateString(),
            ]);

            DB::commit();

            return back()->with('success', 'Riwayat Gaji berhasil diperbarui.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'Gagal memperbarui gaji: '.$e->getMessage()]);
        }
    }

    /** Username baru: ikut NIK baru hanya bila NIK berubah dan username lama adalah NIK lama. */
    private function usernameSetelahEdit(?string $usernameLama, ?string $nikLama, string $nikBaru): ?string
    {
        return $nikBaru !== $nikLama && $usernameLama === $nikLama ? $nikBaru : $usernameLama;
    }

    private function catatGantiUsername(Request $request, Karyawan $karyawan, ?string $lama, ?string $baru): void
    {
        AuditTrail::create([
            'user_id' => $request->user()->id,
            'modul' => 'Akun Pengguna',
            'aksi' => AuditTrail::potongAksi("Ubah Username: {$karyawan->nama_lengkap} ({$lama} → {$baru})"),
            'data_lama' => json_encode(['username' => $lama], JSON_UNESCAPED_UNICODE),
            'data_baru' => json_encode(['username' => $baru], JSON_UNESCAPED_UNICODE),
            'waktu' => now(),
        ]);
    }

    /**
     * Catat perubahan gaji ke Audit Trail. Nominal hanya disimpan di data_lama/data_baru (halaman Audit Trail
     * hanya untuk Admin); teks aksi tidak memuat angka agar tidak terbaca di tempat lain.
     *
     * @param  array<string, string>|null  $lama
     * @param  array<string, int|string>  $baru
     */
    private function catatAuditGaji(Request $request, Karyawan $karyawan, ?array $lama, array $baru): void
    {
        $json = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        AuditTrail::create([
            'user_id' => $request->user()->id,
            'modul' => 'Gaji Karyawan',
            'aksi' => AuditTrail::potongAksi("Ubah Gaji Pokok: {$karyawan->nama_lengkap} ({$karyawan->nik_internal})"),
            'data_lama' => $lama === null ? null : json_encode($lama, $json),
            'data_baru' => json_encode($baru, $json),
            'waktu' => now(),
        ]);
    }

    private function formatNominal(mixed $nominal): string
    {
        return number_format((float) $nominal, 2, '.', '');
    }

    public function updateJabatan(Request $request, $id)
    {
        $request->validate([
            'jabatan_id' => 'required|exists:jabatans,id',
            'effective_date_start' => 'required|date',
        ]);

        DB::beginTransaction();
        try {
            $riwayatAktif = RiwayatJabatan::where('karyawan_id', $id)
                ->whereNull('effective_date_end')
                ->orderBy('effective_date_start', 'desc')
                ->first();

            if ($riwayatAktif) {
                $tanggalTutup = Carbon::parse($request->effective_date_start)->subDay()->toDateString();
                $riwayatAktif->update(['effective_date_end' => $tanggalTutup]);
            }

            RiwayatJabatan::create([
                'karyawan_id' => $id,
                'jabatan_id' => $request->jabatan_id,
                'effective_date_start' => $request->effective_date_start,
            ]);

            $karyawan = Karyawan::findOrFail($id);
            $karyawan->update(['jabatan_id' => $request->jabatan_id]);

            DB::commit();

            return back()->with('success', 'Riwayat Jabatan berhasil diperbarui.');
        } catch (\Exception $e) {
            DB::rollBack();

            return back()->withErrors(['error' => 'Gagal memperbarui jabatan: '.$e->getMessage()]);
        }
    }

    // ====================================================================
    // FITUR BARU: MANAJEMEN UPLOAD DOKUMEN KARYAWAN
    // ====================================================================

    public function uploadDokumen(Request $request, $id)
    {
        $request->validate([
            'jenis_dokumen' => 'required|string|max:100',
            'nama_dokumen' => 'required|string|max:255',
            'file_dokumen' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120', // Maks 5MB
        ]);

        try {
            $karyawan = Karyawan::findOrFail($id);

            if ($request->hasFile('file_dokumen')) {
                $file = $request->file('file_dokumen');
                // Format Nama File: NIK_JenisDokumen_Timestamp.ext
                $fileName = $karyawan->nik_internal.'_'.str_replace(' ', '', $request->jenis_dokumen).'_'.time().'.'.$file->getClientOriginalExtension();

                // Simpan ke storage/app/public/dokumen_karyawan
                $filePath = $file->storeAs('dokumen_karyawan', $fileName, 'public');

                DokumenKaryawan::create([
                    'karyawan_id' => $karyawan->id,
                    'jenis_dokumen' => $request->jenis_dokumen,
                    'nama_dokumen' => $request->nama_dokumen,
                    'file_path' => '/storage/'.$filePath,
                ]);

                return back()->with('success', 'Dokumen berhasil diunggah.');
            }
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Gagal mengunggah dokumen: '.$e->getMessage()]);
        }
    }

    public function deleteDokumen($karyawanId, $dokumenId)
    {
        try {
            $dokumen = DokumenKaryawan::where('karyawan_id', $karyawanId)->findOrFail($dokumenId);

            // Hapus file fisik dari server
            $pathParts = explode('/storage/', $dokumen->file_path);
            if (isset($pathParts[1])) {
                Storage::disk('public')->delete($pathParts[1]);
            }

            // Hapus data dari database
            $dokumen->delete();

            return back()->with('success', 'Dokumen berhasil dihapus.');
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Gagal menghapus dokumen: '.$e->getMessage()]);
        }
    }

    public function uploadFotoProfil(Request $request, $id)
    {
        $request->validate([
            'foto_profil' => 'required|image|mimes:jpg,jpeg,png|max:2048', // Maks 2MB, wajib gambar
        ]);

        try {
            $karyawan = Karyawan::findOrFail($id);

            if ($request->hasFile('foto_profil')) {
                // Jika sudah punya foto sebelumnya, hapus foto lama agar server tidak penuh
                if ($karyawan->foto_profil) {
                    $oldPhotoPath = str_replace('/storage/', '', $karyawan->foto_profil);
                    Storage::disk('public')->delete($oldPhotoPath);
                }

                $file = $request->file('foto_profil');
                $fileName = 'avatar_'.$karyawan->nik_internal.'_'.time().'.'.$file->getClientOriginalExtension();

                // Simpan ke folder public/profil_karyawan
                $filePath = $file->storeAs('profil_karyawan', $fileName, 'public');

                // Update database
                $karyawan->update([
                    'foto_profil' => '/storage/'.$filePath,
                ]);

                return back()->with('success', 'Foto profil berhasil diperbarui.');
            }
        } catch (\Exception $e) {
            return back()->withErrors(['error' => 'Gagal mengunggah foto: '.$e->getMessage()]);
        }
    }
}
