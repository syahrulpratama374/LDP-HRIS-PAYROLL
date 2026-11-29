<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Karyawan extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id', 'departemen_id', 'jabatan_id', 'nama_posisi', 'kategori_tarif_spj', 'golongan_id', 'ptkp_id',
        'nik_internal', 'nama_lengkap', 'jenis_kelamin', 'tempat_lahir', 'tgl_lahir',
        'agama', 'status_pernikahan', 'alamat_ktp', 'alamat_domisili',
        'email_kantor', 'no_telp', 'tgl_bergabung',
        'no_ktp_encrypted', 'npwp_encrypted', 'no_rek_bca_encrypted',
        'no_bpjs_kesehatan', 'no_bpjs_ketenagakerjaan',
        'nama_kontak_darurat', 'no_telp_darurat',
        'status_aktif', 'atasan_id', 'foto_profil',
        'pendidikan_terakhir', 'nama_sekolah', 'jurusan', 'tahun_masuk_pendidikan', 'tahun_lulus_pendidikan',
        'tgl_mulai_kerja', 'no_sk_tetap', 'kontrak_ke', 'kontrak_1_awal', 'kontrak_1_akhir', 'no_pkwt_1',
        'kontrak_2_awal', 'kontrak_2_akhir', 'no_pkwt_2', 'pa_bulan_terakhir', 'pa_bulan_kembali',
        'pa_nilai', 'sp_jenis', 'sp_masa_berlaku', 'sp_dari_tgl', 'sp_sampai_tgl',
        'status_tdk_aktif', 'tgl_non_aktif', 'alasan_non_aktif',
    ];

    /**
     * Data sensitif tidak pernah ikut serialisasi (props Inertia/JSON). Halaman memakai versi tersamar
     * dari App\Services\Kepegawaian\DataSensitifKaryawan; kode server tetap bisa membaca atributnya.
     *
     * @var list<string>
     */
    protected $hidden = [
        'no_ktp_encrypted', 'npwp_encrypted', 'no_rek_bca_encrypted',
        'no_bpjs_kesehatan', 'no_bpjs_ketenagakerjaan',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function departemen()
    {
        return $this->belongsTo(Departemen::class);
    }

    public function jabatan()
    {
        return $this->belongsTo(Jabatan::class);
    }

    /** Apakah karyawan menjabat jajaran direksi (lihat Jabatan::KODE_DIREKSI). */
    public function isDireksi(): bool
    {
        return (bool) $this->jabatan?->isDireksi();
    }

    public function golongan()
    {
        return $this->belongsTo(Golongan::class);
    }

    public function riwayatGajis()
    {
        return $this->hasMany(RiwayatGaji::class)->orderBy('effective_date_start', 'desc');
    }

    public function riwayatJabatans()
    {
        return $this->hasMany(RiwayatJabatan::class)->orderBy('effective_date_start', 'desc');
    }

    public function atasan()
    {
        return $this->belongsTo(Karyawan::class, 'atasan_id');
    }

    public function bawahan()
    {
        return $this->hasMany(Karyawan::class, 'atasan_id');
    }

    // --- TAMBAHAN EXIT CLEARANCE ---
    public function pinjamans()
    {
        return $this->hasMany(PinjamanKaryawan::class, 'karyawan_id');
    }

    public function asets()
    {
        return $this->hasMany(Aset::class, 'penanggung_jawab_id');
    }

    // --- TAMBAHAN RELASI DOKUMEN ---
    public function dokumens()
    {
        // Pastikan Anda nanti membuat model DokumenKaryawan
        // php artisan make:model DokumenKaryawan
        return $this->hasMany(DokumenKaryawan::class, 'karyawan_id');
    }

    public function keluargas()
    {
        return $this->hasMany(KeluargaKaryawan::class, 'karyawan_id');
    }

    public function pendidikans()
    {
        return $this->hasMany(PendidikanKaryawan::class, 'karyawan_id')->orderBy('thn_lulus', 'desc');
    }

    public function kontraks()
    {
        return $this->hasMany(RiwayatKontrak::class, 'karyawan_id')->orderBy('tgl_mulai', 'desc');
    }

    public function saldoCutis()
    {
        return $this->hasMany(SaldoCuti::class);
    }

    public function pengajuanCutis()
    {
        return $this->hasMany(PengajuanCuti::class);
    }

    public function ptkp(): BelongsTo
    {
        return $this->belongsTo(MasterPtkp::class, 'ptkp_id');
    }

    public function absensis()
    {
        return $this->hasMany(Absensi::class, 'karyawan_id');
    }
}
