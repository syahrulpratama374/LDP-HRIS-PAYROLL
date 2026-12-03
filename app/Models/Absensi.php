<?php

namespace App\Models;

use App\Http\Middleware\DynamicRolePermission;
use App\Services\Kepegawaian\BawahanKaryawan;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Absensi extends Model
{
    use HasFactory;

    /** Disk privat (storage/app/private) tempat swafoto presensi disimpan; dibuka lewat route absensi.foto. */
    public const DISK_FOTO = 'local';

    /** Jenis foto => kolom path. */
    public const KOLOM_FOTO = [
        'masuk' => 'foto_masuk_path',
        'keluar' => 'foto_keluar_path',
    ];

    protected $fillable = [
        'karyawan_id',
        'tanggal',
        'waktu_masuk',
        'koordinat_masuk',
        'foto_masuk_path',
        'waktu_keluar',
        'koordinat_keluar',
        'foto_keluar_path',
        'status',
        'menit_terlambat',
        'toleransi_menit',
        'catatan',
    ];

    /** Path swafoto tidak pernah dikirim ke browser; foto dibuka lewat route absensi.foto. */
    protected $hidden = [
        'foto_masuk_path',
        'foto_keluar_path',
    ];

    protected $casts = [
        'tanggal' => 'date',
        // Format khusus Y-m-d H:i:s agar Laravel tidak mengubahnya jadi UTC (Z)
        'waktu_masuk' => 'datetime:Y-m-d H:i:s',
        'waktu_keluar' => 'datetime:Y-m-d H:i:s',
    ];

    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class);
    }

    /** Path acak untuk swafoto baru, mis. absensi/2026/12/<uuid>.jpg (tanpa ID karyawan atau jam). */
    public static function pathFotoBaru(\DateTimeInterface $waktu): string
    {
        return 'absensi/'.$waktu->format('Y/m').'/'.Str::uuid().'.jpg';
    }

    /**
     * Satu-satunya aturan siapa yang boleh melihat swafoto presensi ini (Gate `lihat-foto-absensi`):
     * pemilik foto, atau pengguna yang boleh membuka Monitor Absensi dan karyawan ini ada di cakupan
     * Monitor-nya (BawahanKaryawan::cakupanMonitorAbsensi, sumber yang sama dengan daftar Monitor).
     */
    public function fotoBolehDilihatOleh(User $user): bool
    {
        if ($this->milik($user)) {
            return true;
        }

        if (! DynamicRolePermission::bolehAkses($user, 'absensi.index')) {
            return false;
        }

        $cakupan = app(BawahanKaryawan::class)->cakupanMonitorAbsensi($user);

        return $cakupan === null || in_array((int) $this->karyawan_id, $cakupan, true);
    }

    /** Apakah absensi ini milik karyawan dari $user. */
    public function milik(User $user): bool
    {
        return $user->karyawan !== null && (int) $user->karyawan->id === (int) $this->karyawan_id;
    }

    /** Catat ke Audit Trail bahwa $user (bukan pemilik) membuka swafoto presensi ini. */
    public function catatAksesFoto(User $user, string $jenis, ?string $ip = null): void
    {
        $nama = $this->karyawan?->nama_lengkap ?? "karyawan #{$this->karyawan_id}";

        AuditTrail::create([
            'user_id' => $user->id,
            'modul' => 'Presensi',
            'aksi' => AuditTrail::potongAksi("Melihat foto presensi {$jenis} milik {$nama} ({$this->tanggal?->toDateString()})"),
            'data_lama' => null,
            'data_baru' => json_encode([
                'absensi_id' => $this->id,
                'karyawan_id' => $this->karyawan_id,
                'jenis' => $jenis,
                'ip' => $ip,
            ]),
            'waktu' => now(),
        ]);
    }
}
