<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\Absensi;
use App\Models\JadwalShiftKaryawan;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Satu baris absensi dan satu jadwal roster per karyawan per tanggal, dijaga indeks unik
 * (karyawan_id, tanggal). Permintaan yang kalah balapan (klik ganda, dua tab, otomasi 00:00)
 * mendapat pesan atau dilewati, bukan error 500 atau baris ganda.
 *
 * Balapan disimulasikan dengan event model: "permintaan lain" menulis tepat sebelum kode menulis
 * (creating) atau tepat setelah kode membaca (retrieved).
 */
class PresensiKlikGandaTest extends KeuanganTestCase
{
    private const KANTOR = '-7.8014,110.3644';

    private const FOTO = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQ==';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->beriMenu(6, 'absensi.create');
        DB::table('pengaturans')->insert([
            ['kunci' => 'koordinat_kantor', 'nilai' => self::KANTOR, 'created_at' => now(), 'updated_at' => now()],
            ['kunci' => 'radius_absensi', 'nilai' => '50', 'created_at' => now(), 'updated_at' => now()],
        ]);
        // Senin 12 Jan 2026, 07:50 WIB
        Carbon::setTestNow(Carbon::parse('2026-01-12 07:50:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Absensi::flushEventListeners();
        JadwalShiftKaryawan::flushEventListeners();
        parent::tearDown();
    }

    public function test_indeks_unik_menolak_baris_ganda_di_absensi_dan_roster(): void
    {
        [, $karyawanId] = $this->buatUser(6);
        $baris = ['karyawan_id' => $karyawanId, 'tanggal' => '2026-01-12', 'created_at' => now(), 'updated_at' => now()];

        DB::table('absensis')->insert($baris + ['status' => 'Hadir']);
        DB::table('jadwal_shift_karyawans')->insert($baris + ['shift_id' => 1]);

        foreach ([['absensis', ['status' => 'Alpha']], ['jadwal_shift_karyawans', ['shift_id' => 2]]] as [$tabel, $tambahan]) {
            try {
                DB::table($tabel)->insert($baris + $tambahan);
                $this->fail("{$tabel} menerima baris ganda");
            } catch (UniqueConstraintViolationException) {
                $this->assertSame(1, DB::table($tabel)->where('karyawan_id', $karyawanId)->count());
            }
        }
    }

    public function test_clock_in_yang_kalah_balapan_mendapat_pesan_dan_fotonya_dihapus(): void
    {
        [$user, $karyawanId] = $this->buatUser(6);
        $this->sisipkanAbsensiLainSebelumDibuat($karyawanId, 'Hadir');

        $this->actingAs($user)->post(route('absensi.store'), [
            'image' => self::FOTO, 'koordinat' => self::KANTOR, 'tipe' => 'masuk',
        ])->assertSessionHasErrors(['error' => 'Anda sudah melakukan Clock In hari ini.']);

        $this->assertSame(1, DB::table('absensis')->where('karyawan_id', $karyawanId)->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_clock_out_yang_kalah_balapan_tidak_menimpa_clock_out_pertama(): void
    {
        [$user, $karyawanId] = $this->buatUser(6);
        $absensiId = DB::table('absensis')->insertGetId([
            'karyawan_id' => $karyawanId, 'tanggal' => '2026-01-12', 'status' => 'Hadir',
            'waktu_masuk' => '2026-01-12 07:50:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Permintaan lain menyelesaikan clock-out tepat setelah baris dibaca controller
        Absensi::retrieved(function (Absensi $absensi) use ($absensiId) {
            DB::table('absensis')->where('id', $absensiId)->update([
                'waktu_keluar' => '2026-01-12 17:00:00', 'foto_keluar_path' => 'absensi/2026/01/pertama.jpg',
            ]);
        });

        Carbon::setTestNow(Carbon::parse('2026-01-12 17:01:00', 'Asia/Jakarta'));
        $this->actingAs($user)->post(route('absensi.store'), [
            'image' => self::FOTO, 'koordinat' => self::KANTOR, 'tipe' => 'keluar',
        ])->assertSessionHasErrors(['error' => 'Anda sudah melakukan Clock Out hari ini.']);

        $baris = DB::table('absensis')->where('id', $absensiId)->first();
        $this->assertSame('2026-01-12 17:00:00', $baris->waktu_keluar);
        $this->assertSame('absensi/2026/01/pertama.jpg', $baris->foto_keluar_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_auto_alpha_melewati_karyawan_yang_clock_in_saat_otomasi_berjalan(): void
    {
        [, $karyawanId] = $this->buatUser(6);
        [, $lainId] = $this->buatUser(6);
        $this->sisipkanAbsensiLainSebelumDibuat($karyawanId, 'Hadir');

        $this->artisan('ldp:daily-automation', ['--tanggal' => '2026-01-12'])
            ->expectsOutputToContain('1 Alpha')
            ->assertSuccessful();

        $this->assertSame(['Hadir'], DB::table('absensis')->where('karyawan_id', $karyawanId)->pluck('status')->all());
        $this->assertSame(['Alpha'], DB::table('absensis')->where('karyawan_id', $lainId)->pluck('status')->all());
    }

    public function test_roster_yang_disimpan_bersamaan_menjadi_satu_baris(): void
    {
        [$admin] = $this->buatUser(1);
        [, $karyawanId] = $this->buatUser(6);
        foreach ([1 => 'PAGI', 2 => 'SIANG'] as $id => $kode) {
            DB::table('master_shifts')->insert(['id' => $id, 'kode_shift' => $kode, 'nama_shift' => $kode, 'jam_masuk' => '07:00', 'jam_keluar' => '15:00', 'created_at' => now(), 'updated_at' => now()]);
        }
        // Penyimpanan lain memasukkan shift PAGI tepat setelah updateOrCreate memeriksa (SELECT) dan sebelum
        // ia membuat baris. Disisipkan dari DB::listen, bukan event creating, karena createOrFirst membungkus
        // insert dalam savepoint yang juga akan membatalkan sisipan dari dalam event.
        $sudah = false;
        DB::listen(function ($query) use (&$sudah, $karyawanId) {
            if (! $sudah && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'jadwal_shift_karyawans')) {
                $sudah = true;
                DB::table('jadwal_shift_karyawans')->insert(['karyawan_id' => $karyawanId, 'shift_id' => 1, 'tanggal' => '2026-01-12', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $this->actingAs($admin)->post(route('jadwal-shift.store'), [
            'roster' => [['karyawan_id' => $karyawanId, 'tanggal' => '2026-01-12', 'shift_id' => 2]],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame([2], DB::table('jadwal_shift_karyawans')->where('karyawan_id', $karyawanId)->pluck('shift_id')->map(fn ($id) => (int) $id)->all());
    }

    /** "Permintaan lain" membuat absensi karyawan ini tepat sebelum kode yang diuji membuatnya (sekali saja). */
    private function sisipkanAbsensiLainSebelumDibuat(int $karyawanId, string $status): void
    {
        $sudah = false;
        Absensi::creating(function (Absensi $baru) use (&$sudah, $karyawanId, $status) {
            if ($sudah || (int) $baru->karyawan_id !== $karyawanId) {
                return;
            }
            $sudah = true;
            // Format tanggal sama dengan yang ditulis Eloquent, agar indeks unik SQLite membandingkan nilai yang sama
            Absensi::withoutEvents(fn () => Absensi::create([
                'karyawan_id' => $karyawanId, 'tanggal' => $baru->tanggal, 'status' => $status,
            ]));
        });
    }
}
