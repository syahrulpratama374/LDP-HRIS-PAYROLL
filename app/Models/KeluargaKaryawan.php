<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KeluargaKaryawan extends Model
{
    use HasFactory;

    protected $table = 'keluarga_karyawans';

    protected $fillable = [
        'karyawan_id',
        'jenis_relasi',
        'nik_keluarga_encrypted',
        'nama_anggota',
        'tgl_lahir',
        'jenis_kelamin',
        'status_tanggungan_bpjs',
    ];

    /**
     * NIK keluarga tidak pernah ikut serialisasi (lihat DataSensitifKaryawan).
     *
     * @var list<string>
     */
    protected $hidden = ['nik_keluarga_encrypted'];

    /** Boolean agar simpan ulang dengan nilai sama tidak dianggap perubahan. */
    protected $casts = [
        'status_tanggungan_bpjs' => 'boolean',
    ];

    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class);
    }
}
