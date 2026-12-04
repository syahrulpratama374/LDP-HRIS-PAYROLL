<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SuratKeluar extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'template_id',
        'unit_penerbit_id',
        'karyawan_id',
        'nomor_surat',
        'status',
        'status_approval',
        'qr_code_token',
        'tanggal_terbit',
        'file_pdf',
        'created_by',
        'isi_surat_final',
        'catatan_revisi',
        'alasan_batal',
    ];

    /** Token verifikasi tidak dikirim ke browser; QR dibentuk di server saat PDF dibuat. */
    protected $hidden = ['uuid', 'qr_code_token'];

    // Otomatis generate UUID acak saat draf surat pertama kali dibuat
    protected static function boot()
    {
        parent::boot();
        static::creating(function ($model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    // Relasi ke tabel Master Template
    public function template()
    {
        return $this->belongsTo(MasterTemplateSurat::class, 'template_id');
    }

    // Unit "Yang Mengeluarkan" (kode penerbit di nomor surat)
    public function unitPenerbit()
    {
        return $this->belongsTo(UnitPenerbitSurat::class, 'unit_penerbit_id');
    }

    // Relasi ke tabel Karyawan Tujuan
    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class, 'karyawan_id');
    }

    // Relasi ke tabel Lampiran (One-to-Many)
    public function lampirans()
    {
        return $this->hasMany(LampiranSuratKeluar::class, 'surat_keluar_id');
    }

    // Relasi ke Transaksi Approval Aktual
    public function approvals()
    {
        return $this->hasMany(ApprovalSuratKeluar::class, 'surat_keluar_id')->orderBy('urutan_langkah', 'asc');
    }

    /** Riwayat aksi surat (persetujuan, penolakan, pengajuan ulang, pembatalan, pencabutan), urut waktu. */
    public function riwayats()
    {
        return $this->hasMany(RiwayatSuratApproval::class, 'surat_keluar_id')->orderBy('id');
    }

    // Tambahkan relasi ini di SuratKeluar.php
    public function pembuat()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
