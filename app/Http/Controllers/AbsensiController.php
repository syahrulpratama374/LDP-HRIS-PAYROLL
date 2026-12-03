<?php

namespace App\Http\Controllers;

use App\Models\Absensi;
use App\Models\Departemen;
use App\Models\JadwalShiftKaryawan;
use App\Models\Karyawan;
use App\Models\LogbookShift;
use App\Models\MasterShift;
use App\Models\PengajuanCuti;
use App\Models\PengajuanLembur;
use App\Models\Pengaturan;
use App\Services\Kepegawaian\BawahanKaryawan;
use App\Services\Kepegawaian\Koordinat;
use App\Services\Spj\DinasLuarService;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AbsensiController extends Controller
{
    public function index(Request $request)
    {
        $tanggal = $request->input('tanggal', Carbon::today('Asia/Jakarta')->toDateString());
        $departemenId = $request->input('departemen_id');
        $search = $request->input('search');

        // 1. Base Query Seluruh Karyawan Aktif
        $query = Karyawan::with([
            'departemen',
            'jabatan',
            'user.role',
            'absensis' => function ($q) use ($tanggal) {
                $q->where('tanggal', $tanggal);
            },
        ])->where('status_aktif', true);

        // Supervisor/Manager (role 5) hanya melihat bawahannya (langsung & tidak langsung) + bawahan
        // pemberi delegasi wewenang yang aktif hari ini. Role 1, 2, 3 melihat semua karyawan & departemen.
        // Sumber cakupan yang sama dipakai Gate `lihat-foto-absensi`.
        $cakupanIds = app(BawahanKaryawan::class)->cakupanMonitorAbsensi($request->user());
        $cakupanTerbatas = $cakupanIds !== null;
        $departemens = Departemen::orderBy('nama_departemen');

        if ($cakupanTerbatas) {
            $query->whereIn('id', $cakupanIds);

            // Dropdown hanya departemen yang berisi bawahan aktif dalam cakupan
            $departemens->whereIn('id', Karyawan::whereIn('id', $cakupanIds)->where('status_aktif', true)->select('departemen_id'));
        }

        $departemens = $departemens->get(['id', 'nama_departemen']);

        // Departemen di luar cakupan (mis. dimanipulasi lewat URL) diabaikan; data tetap sebatas cakupan
        if ($cakupanTerbatas && $departemenId && ! $departemens->contains('id', (int) $departemenId)) {
            $departemenId = null;
        }

        if ($departemenId) {
            $query->where('departemen_id', $departemenId);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                    ->orWhere('nik_internal', 'like', "%{$search}%");
            });
        }

        $karyawans = $query->orderBy('nama_lengkap')->get();

        // 2. Data SPJ Aktif (SPJ lama + semua peserta SPJ baru yang Disetujui/Selesai)
        $spjKaryawanIds = app(DinasLuarService::class)->karyawanIdsAktifPada($tanggal);

        // 3. Data Cuti/Izin Approved
        $cutiKaryawan = PengajuanCuti::with('masterJenisCuti')
            ->where('status_approval', 'Disetujui')
            ->where('tanggal_mulai', '<=', $tanggal)
            ->where('tanggal_selesai', '>=', $tanggal)
            ->get()
            ->keyBy('karyawan_id');

        // 4. Data Lembur Approved
        $lemburKaryawan = PengajuanLembur::where('status_approval', 'Disetujui')
            ->where('tanggal', $tanggal)
            ->get()
            ->keyBy('karyawan_id');

        // 5. Olah Status Kehadiran Karyawan
        $processed = $karyawans->map(function ($karyawan) use ($spjKaryawanIds, $cutiKaryawan, $lemburKaryawan) {
            $absensi = $karyawan->absensis->first();
            $isSPJ = in_array($karyawan->id, $spjKaryawanIds);
            $dataCuti = $cutiKaryawan->get($karyawan->id);
            $dataLembur = $lemburKaryawan->get($karyawan->id);

            $statusAbsensi = 'Belum Absen';
            $menitTerlambat = 0;
            $catatan = null;

            $infoLembur = null;
            if ($dataLembur) {
                $infoLembur = [
                    'jam_mulai' => Carbon::parse($dataLembur->jam_mulai)->format('H:i'),
                    'jam_selesai' => Carbon::parse($dataLembur->jam_selesai)->format('H:i'),
                    'deskripsi' => $dataLembur->deskripsi_pekerjaan,
                ];
            }

            if ($absensi) {
                $catatan = $absensi->catatan;

                if ($absensi->status === 'Cuti') {
                    $statusAbsensi = 'Cuti / Izin';
                } elseif ($absensi->status === 'Dinas Luar') {
                    $statusAbsensi = 'Dinas Luar';
                } elseif ($absensi->status === 'Terlambat') {
                    $statusAbsensi = 'Terlambat';
                    if (preg_match('/Terlambat ([\d\.]+) menit/i', $absensi->catatan ?? '', $matches)) {
                        $menitTerlambat = (int) round((float) $matches[1]);
                        $catatan = str_replace($matches[0], "Terlambat {$menitTerlambat} menit", $catatan);
                    }
                } elseif ($absensi->status === 'Alpha') {
                    $statusAbsensi = 'Alpha';
                } else {
                    $statusAbsensi = 'Tepat Waktu';
                }
            } elseif ($isSPJ) {
                $statusAbsensi = 'Dinas Luar';
            } elseif ($dataCuti) {
                $statusAbsensi = 'Cuti / Izin';
                $namaJenis = $dataCuti->masterJenisCuti ? $dataCuti->masterJenisCuti->nama_cuti : 'Cuti';
                $catatan = 'Cuti: '.$namaJenis;
            }

            return [
                'id' => $karyawan->id,
                'nik_internal' => $karyawan->nik_internal,
                'nama_lengkap' => $karyawan->nama_lengkap,
                'departemen' => $karyawan->departemen ? $karyawan->departemen->nama_departemen : '-',
                'jabatan' => $karyawan->jabatan ? $karyawan->jabatan->nama_jabatan : '-',
                'role' => $karyawan->user && $karyawan->user->role ? $karyawan->user->role->nama_role : 'Staff',
                'status_absensi' => $statusAbsensi,
                'waktu_masuk' => $absensi ? $absensi->waktu_masuk : null,
                'waktu_keluar' => $absensi ? $absensi->waktu_keluar : null,
                // Path berkas tidak dikirim; foto dibuka lewat route absensi.foto (cek Gate di server)
                'absensi_id' => $absensi ? $absensi->id : null,
                'ada_foto_masuk' => (bool) ($absensi?->foto_masuk_path),
                'ada_foto_keluar' => (bool) ($absensi?->foto_keluar_path),
                'koordinat_masuk' => $absensi ? $absensi->koordinat_masuk : null,
                'menit_terlambat' => $menitTerlambat,
                'catatan' => $catatan,
                'info_lembur' => $infoLembur,
                'has_absensi' => ! is_null($absensi),
            ];
        });

        $stats = [
            'total_karyawan' => $processed->count(),
            'tepat_waktu' => $processed->where('status_absensi', 'Tepat Waktu')->count(),
            'terlambat' => $processed->where('status_absensi', 'Terlambat')->count(),
            'total_menit_terlambat' => $processed->sum('menit_terlambat'),
            'dinas_luar' => $processed->where('status_absensi', 'Dinas Luar')->count(),
            'cuti_izin' => $processed->where('status_absensi', 'Cuti / Izin')->count(),
            'belum_absen' => $processed->where('status_absensi', 'Belum Absen')->count(),
            'alpha' => $processed->where('status_absensi', 'Alpha')->count(),
            'total_lembur' => $processed->whereNotNull('info_lembur')->count(),
        ];

        return Inertia::render('Kepegawaian/Absensi/Index', [
            'absensiList' => $processed->values(),
            'stats' => $stats,
            'filters' => [
                'tanggal' => $tanggal,
                'departemen_id' => $departemenId ?? '',
                'search' => $search ?? '',
            ],
            'departemens' => $departemens,
            'cakupanTerbatas' => $cakupanTerbatas,
        ]);
    }

    public function create()
    {
        $user = Auth::user();
        $karyawan = $user->karyawan;

        if ($user->role_id === 1 && ! $karyawan) {
            abort(403, 'Super Admin tidak diwajibkan melakukan absensi harian.');
        }

        if (! $karyawan) {
            abort(403, 'Profil Karyawan Anda belum terdaftar. Silakan hubungi bagian HC.');
        }

        $hariIni = Carbon::today('Asia/Jakarta')->toDateString();

        $absensiHariIni = Absensi::where('karyawan_id', $karyawan->id)
            ->where('tanggal', $hariIni)
            ->first();

        // Ambil pengaturan jendela buka absen (default 60 menit sebelum shift)
        $bukaAbsenMenit = (int) (Pengaturan::where('kunci', 'buka_absen_menit')->value('nilai') ?? 60);

        $shifts = [];
        $scheduledShiftId = null;
        $isNoc = $karyawan->departemen && $karyawan->departemen->is_wajib_logbook;

        if ($isNoc) {
            $shifts = MasterShift::orderBy('jam_masuk')->get();

            $jadwalRoster = JadwalShiftKaryawan::where('karyawan_id', $karyawan->id)
                ->where('tanggal', $hariIni)
                ->first();

            if ($jadwalRoster) {
                $scheduledShiftId = $jadwalRoster->shift_id;
            }
        }

        return Inertia::render('Kepegawaian/Absensi/Create', [
            'absensiHariIni' => $absensiHariIni,
            'karyawan' => $karyawan,
            'shifts' => $shifts,
            'isNoc' => $isNoc,
            'scheduledShiftId' => $scheduledShiftId,
            'bukaAbsenMenit' => $bukaAbsenMenit, // <-- Dikirimsan ke Frontend React
        ]);
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $karyawan = $user->karyawan;

        if ($user->role_id === 1 && ! $karyawan) {
            return back()->withErrors(['error' => 'Super Admin tidak diwajibkan melakukan absensi harian.']);
        }
        if (! $karyawan) {
            return back()->withErrors(['error' => 'Akses Ditolak: Akun Anda belum terhubung dengan data profil Karyawan.']);
        }

        $request->validate([
            'image' => 'required|string',
            'koordinat' => 'required|string',
            'tipe' => 'required|in:masuk,keluar',
            'catatan_logbook' => 'nullable|string|max:500',
            'shift_id' => 'nullable|exists:master_shifts,id',
        ]);

        $waktuSekarang = Carbon::now('Asia/Jakarta');
        $tanggal = $waktuSekarang->toDateString();

        // --- VALIDASI GEOFENCING ---
        $koorUser = Koordinat::baca($request->koordinat);
        if ($koorUser === null) {
            return back()->withErrors(['error' => 'Gagal: Koordinat lokasi tidak valid. Muat ulang halaman dan izinkan akses lokasi.']);
        }

        // SPJ aktif (sudah disetujui atasan & dalam rentang tanggal perjalanan) -> radius kantor diabaikan,
        // tetapi selfie & koordinat tetap dicatat dan status menjadi 'Dinas Luar'.
        $sedangSPJ = app(DinasLuarService::class)->sedangDinasLuar($karyawan->id, $tanggal);

        if (! $sedangSPJ) {
            $teksKantor = Pengaturan::where('kunci', 'koordinat_kantor')->value('nilai') ?? '-7.8014,110.3644';
            $teksRadius = Pengaturan::where('kunci', 'radius_absensi')->value('nilai') ?? '50';
            $koorKantor = Koordinat::baca($teksKantor);
            $radiusMaksimal = is_numeric($teksRadius) ? (int) $teksRadius : 0;

            if ($koorKantor === null || $radiusMaksimal <= 0) {
                Log::warning('Presensi ditolak: pengaturan lokasi kantor tidak valid.', [
                    'koordinat_kantor' => $teksKantor, 'radius_absensi' => $teksRadius,
                ]);

                return back()->withErrors(['error' => 'Gagal: Pengaturan lokasi kantor belum valid, hubungi Admin.']);
            }

            $jarakMeter = $this->hitungJarakMeter(
                $koorKantor['lintang'], $koorKantor['bujur'],
                $koorUser['lintang'], $koorUser['bujur']
            );

            if ($jarakMeter > $radiusMaksimal) {
                return back()->withErrors(['error' => 'Gagal: Anda di luar jangkauan kantor. Jarak Anda '.round($jarakMeter)."m (Batas: {$radiusMaksimal}m)."]);
            }
        }

        // Swafoto baru disimpan setelah semua pemeriksaan lolos (lihat simpanFoto), agar tidak ada berkas yatim.
        $fotoBiner = $this->dekodeFoto($request->image);
        if ($fotoBiner === null) {
            return back()->withErrors(['error' => 'Gagal: Foto absensi tidak terbaca. Silakan ambil ulang foto.']);
        }

        $absensi = Absensi::where('karyawan_id', $karyawan->id)->where('tanggal', $tanggal)->first();
        $isNoc = $karyawan->departemen && $karyawan->departemen->is_wajib_logbook;

        // ==============================================================
        // LOGIKA CLOCK IN (MASUK)
        // ==============================================================
        if ($request->tipe === 'masuk') {
            if ($absensi) {
                return back()->withErrors(['error' => 'Anda sudah melakukan Clock In hari ini.']);
            }

            $jamMasukStandar = Pengaturan::where('kunci', 'jam_masuk_operasional')->value('nilai') ?? '08:00';
            $toleransiMenit = (int) (Pengaturan::where('kunci', 'toleransi_keterlambatan')->value('nilai') ?? 15);
            $bukaAbsenMenit = (int) (Pengaturan::where('kunci', 'buka_absen_menit')->value('nilai') ?? 60);
            $namaShift = 'Reguler';

            if ($isNoc) {
                $jadwalRoster = JadwalShiftKaryawan::where('karyawan_id', $karyawan->id)
                    ->where('tanggal', $tanggal)
                    ->first();

                $shiftIdDigunakan = $jadwalRoster ? $jadwalRoster->shift_id : $request->shift_id;

                if (! $shiftIdDigunakan) {
                    return back()->withErrors(['error' => 'Tim Operasional/NOC wajib memilih Jam Shift saat Clock In.']);
                }

                $shiftAktif = MasterShift::find($shiftIdDigunakan);
                $jamMasukStandar = $shiftAktif->jam_masuk;
                $namaShift = $shiftAktif->nama_shift;
            }

            // -------------------------------------------------------------
            // VALIDASI JENDELA WAKTU ABSEN (BATAS AWAL BUKA ABSEN)
            // -------------------------------------------------------------
            $jamMasukCarbon = Carbon::parse($tanggal.' '.$jamMasukStandar, 'Asia/Jakarta');
            $batasBukaAbsen = $jamMasukCarbon->copy()->subMinutes($bukaAbsenMenit);

            if ($isNoc && $waktuSekarang->lessThan($batasBukaAbsen)) {
                return back()->withErrors([
                    'error' => "Gagal: Absensi belum dibuka. Shift {$namaShift} ({$jamMasukStandar}) baru dibuka pada pukul ".$batasBukaAbsen->format('H:i').' WIB.',
                ]);
            }

            // Kalkulasi Keterlambatan
            $batasWaktuMasuk = $jamMasukCarbon->copy()->addMinutes($toleransiMenit);

            $status = 'Hadir';
            $catatan = $namaShift;
            $menitTerlambat = null;

            if ($sedangSPJ) {
                $status = 'Dinas Luar';
                $catatan .= ' | Bypass Radius: SPJ Aktif';
            } elseif ($waktuSekarang->greaterThan($batasWaktuMasuk)) {
                $status = 'Terlambat';
                $selisih = (int) round($batasWaktuMasuk->diffInMinutes($waktuSekarang));
                $catatan .= " | Terlambat {$selisih} menit";
                $menitTerlambat = $selisih; // menit sesudah batas toleransi, sama dengan angka di catatan
            }

            $pathFoto = $this->simpanFoto($fotoBiner, $waktuSekarang);

            try {
                Absensi::create([
                    'karyawan_id' => $karyawan->id,
                    'tanggal' => $tanggal,
                    'waktu_masuk' => $waktuSekarang,
                    'koordinat_masuk' => $request->koordinat,
                    'foto_masuk_path' => $pathFoto,
                    'status' => $status,
                    'menit_terlambat' => $menitTerlambat,
                    'toleransi_menit' => $toleransiMenit, // agar "dihitung dari jam masuk" = menit_terlambat + toleransi
                    'catatan' => $catatan,
                ]);
            } catch (UniqueConstraintViolationException) {
                // Klik ganda / dua tab: permintaan lain sudah membuat baris hari ini lebih dulu (indeks unik karyawan_id + tanggal)
                Storage::disk(Absensi::DISK_FOTO)->delete($pathFoto);

                return back()->withErrors(['error' => 'Anda sudah melakukan Clock In hari ini.']);
            }

            return back()->with('success', 'Clock In berhasil! Status: '.$status);
        }

        // ==============================================================
        // LOGIKA CLOCK OUT (KELUAR)
        // ==============================================================
        elseif ($request->tipe === 'keluar') {
            if (! $absensi) {
                return back()->withErrors(['error' => 'Anda belum melakukan Clock In.']);
            }
            if ($absensi->waktu_keluar) {
                return back()->withErrors(['error' => 'Anda sudah melakukan Clock Out hari ini.']);
            }

            $catatanKeluar = $absensi->catatan;
            if ($request->filled('catatan_logbook')) {
                $tambahanLogbook = 'Handover: '.$request->catatan_logbook;
                $catatanKeluar = $catatanKeluar ? $catatanKeluar.' | '.$tambahanLogbook : $tambahanLogbook;
            }

            $pathFoto = $this->simpanFoto($fotoBiner, $waktuSekarang);

            // Hanya baris yang belum clock-out yang diubah: klik ganda / dua tab tidak menimpa clock-out pertama
            $diubah = Absensi::whereKey($absensi->id)->whereNull('waktu_keluar')->update([
                'waktu_keluar' => $waktuSekarang,
                'koordinat_keluar' => $request->koordinat,
                'foto_keluar_path' => $pathFoto,
                'catatan' => $catatanKeluar,
            ]);

            if ($diubah === 0) {
                Storage::disk(Absensi::DISK_FOTO)->delete($pathFoto);

                return back()->withErrors(['error' => 'Anda sudah melakukan Clock Out hari ini.']);
            }

            // Logbook dibuat setelah clock-out benar-benar tercatat agar tidak ganda
            if ($request->filled('catatan_logbook') && $isNoc && $request->shift_id) {
                LogbookShift::create([
                    'karyawan_id' => $karyawan->id,
                    'shift_id' => $request->shift_id,
                    'tanggal' => $tanggal,
                    'catatan_handover' => $request->catatan_logbook,
                ]);
            }

            return back()->with('success', 'Clock Out berhasil dicatat! Selamat beristirahat.');
        }
    }

    /**
     * Buka swafoto presensi (masuk/keluar) dari disk privat. Hanya untuk yang lolos Gate
     * `lihat-foto-absensi`; pembukaan oleh selain pemilik dicatat di Audit Trail.
     */
    public function foto(Request $request, Absensi $absensi, string $jenis): StreamedResponse
    {
        Gate::authorize('lihat-foto-absensi', $absensi);

        $path = $absensi->getAttribute(Absensi::KOLOM_FOTO[$jenis]);
        abort_unless($path && Storage::disk(Absensi::DISK_FOTO)->exists($path), 404, 'Foto presensi tidak ditemukan.');

        if (! $absensi->milik($request->user())) {
            $absensi->catatAksesFoto($request->user(), $jenis, $request->ip());
        }

        return Storage::disk(Absensi::DISK_FOTO)->response($path, null, [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Isi biner dari data URL base64 (`data:image/jpeg;base64,...`); null bila tidak terbaca. */
    private function dekodeFoto(string $dataUrl): ?string
    {
        $bagian = explode(';base64,', $dataUrl, 2);
        $biner = isset($bagian[1]) ? base64_decode($bagian[1], true) : false;

        return $biner === false || $biner === '' ? null : $biner;
    }

    /** Simpan swafoto ke disk privat dengan nama acak; kembalikan path relatifnya. */
    private function simpanFoto(string $biner, Carbon $waktu): string
    {
        $path = Absensi::pathFotoBaru($waktu);
        Storage::disk(Absensi::DISK_FOTO)->put($path, $biner);

        return $path;
    }

    private function hitungJarakMeter($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
