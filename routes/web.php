<?php

use Illuminate\Support\Facades\Route;

// 1. IMPORT CONTROLLER (DIKELOMPOKKAN BERDASARKAN SUB-FOLDER)
use App\Http\Controllers\{
    ProfileController, DashboardController, AbsensiController, 
    PengajuanCutiController, PengajuanLemburController, PinjamanController, 
    PengajuanSpjController, PayrollController, ItTicketController, 
    SuratPeringatanController, PenilaianKinerjaController, DelegasiWewenangController,
    JabatanController, GolonganController, AuditTrailController, PengaturanController,
    AsetController, PengumumanController, JadwalShiftController, NotifikasiWhatsAppController,
};

use App\Http\Controllers\Persuratan\{
    MasterTemplateController,
    SuratKeluarController,
    PengaturanLayoutController,
    SuratMasukController
};

use App\Http\Controllers\MasterData\{
    DepartemenController,
    MasterShiftController
};

use App\Http\Controllers\Kepegawaian\DataSensitifController;
use App\Http\Controllers\Kepegawaian\{
    KaryawanController,
    MasterCutiLiburController
};

use App\Http\Controllers\Payroll\MasterKomponenPayrollController;
use App\Http\Controllers\ItTicket\LogbookController;
use App\Http\Controllers\Admin\RoleMenuController;
use App\Http\Controllers\MasterJenisCutiController;

// =========================================================================
// 2. RUTE PUBLIK (TANPA LOGIN)
// =========================================================================
Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/scan-aset/{kode_aset}', [AsetController::class, 'showPublic'])->name('aset.scan');
Route::get('/verifikasi/surat/{uuid}', [SuratKeluarController::class, 'verifikasi'])->name('surat.verifikasi');
Route::get('/v/{uuid}', [SuratKeluarController::class, 'verifikasi'])->name('keluar.verifikasi');
Route::get('/verifikasi/spj/{token}', [\App\Http\Controllers\Spj\SpjController::class, 'verifikasi'])->name('verifikasi.spj');


// =========================================================================
// 3. RUTE PROTEKSI DINAMIS (WAJIB LOGIN & TEROTORISASI DATABASE)
// =========================================================================
Route::middleware(['auth', 'verified', 'dynamic.role'])->group(function () {

    // --- DASHBOARD & PROFILE ---
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::post('/profile/foto', [ProfileController::class, 'updateFoto'])->name('profile.foto.update');
    // Tombol "Tampilkan" data sensitif milik sendiri (dicatat di Audit Trail)
    Route::post('/profile/data-sensitif', [DataSensitifController::class, 'profil'])
        ->middleware('throttle:30,1')->name('profile.dataSensitif');

    // --- SELF-SERVICE KARYAWAN (ESS) ---
    Route::get('/absensi/karyawan', [AbsensiController::class, 'create'])->name('absensi.create');
    Route::post('/absensi/karyawan', [AbsensiController::class, 'store'])->name('absensi.store');
    // Swafoto presensi dari disk privat; lolos menu lewat prefix 'absensi.', izin dicek Gate lihat-foto-absensi
    Route::get('/absensi/foto/{absensi}/{jenis}', [AbsensiController::class, 'foto'])
        ->whereNumber('absensi')->whereIn('jenis', ['masuk', 'keluar'])->name('absensi.foto');

    Route::get('/cuti', [PengajuanCutiController::class, 'index'])->name('cuti.index');
    Route::get('/cuti/ajukan', [PengajuanCutiController::class, 'create'])->name('cuti.create');
    Route::post('/cuti', [PengajuanCutiController::class, 'store'])->name('cuti.store');

    Route::get('/lembur', [PengajuanLemburController::class, 'index'])->name('lembur.index');
    Route::get('/lembur/ajukan', [PengajuanLemburController::class, 'create'])->name('lembur.create');
    Route::post('/lembur', [PengajuanLemburController::class, 'store'])->name('lembur.store');

    Route::get('/pinjaman', [PinjamanController::class, 'index'])->name('pinjaman.index');
    Route::get('/pinjaman/ajukan', [PinjamanController::class, 'create'])->name('pinjaman.create');
    Route::post('/pinjaman', [PinjamanController::class, 'store'])->name('pinjaman.store');
    Route::post('/pinjaman/cicilan/{cicilanId}/bayar', [PinjamanController::class, 'uploadBuktiBayar'])->name('pinjaman.bayarManual');

    // SPJ Perjalanan Dinas model BARU (banyak peserta, dibayar Finance, tidak lewat payroll).
    // Akses lewat menu 'spj.index'; aturan per aksi ditegakkan di controller.
    Route::prefix('perjalanan-dinas')->name('spj.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Spj\SpjController::class, 'index'])->name('index');
        Route::get('/rekap-selisih', [\App\Http\Controllers\Spj\SpjController::class, 'rekapSelisih'])->name('rekap-selisih');
        Route::get('/menunggu-saya', [\App\Http\Controllers\Spj\SpjController::class, 'menunggu'])->name('menunggu');
        // Nota & reimburse (B6)
        Route::post('/{spj}/nota', [\App\Http\Controllers\Spj\SpjBiayaController::class, 'store'])->name('nota.store');
        Route::get('/nota/{biaya}/berkas', [\App\Http\Controllers\Spj\SpjBiayaController::class, 'berkas'])->name('nota.berkas');
        Route::post('/nota/{biaya}/validasi', [\App\Http\Controllers\Spj\SpjBiayaController::class, 'validasi'])->name('nota.validasi');
        Route::post('/nota/{biaya}/tolak', [\App\Http\Controllers\Spj\SpjBiayaController::class, 'tolak'])->name('nota.tolak');
        Route::delete('/nota/{biaya}', [\App\Http\Controllers\Spj\SpjBiayaController::class, 'destroy'])->name('nota.destroy');
        // Pembayaran (B7): Finance mencatat uang harian & reimburse dengan bukti transfer
        Route::post('/{spj}/pembayaran', [\App\Http\Controllers\Spj\SpjPembayaranController::class, 'store'])->name('pembayaran.store');
        Route::get('/pembayaran/{pembayaran}/bukti', [\App\Http\Controllers\Spj\SpjPembayaranController::class, 'bukti'])->name('pembayaran.bukti');
        Route::delete('/pembayaran/{pembayaran}', [\App\Http\Controllers\Spj\SpjPembayaranController::class, 'destroy'])->name('pembayaran.destroy');
        // Penutupan (B9)
        Route::post('/{spj}/selesai', [\App\Http\Controllers\Spj\SpjPenutupanController::class, 'selesai'])->name('selesai');
        Route::post('/{spj}/batalkan', [\App\Http\Controllers\Spj\SpjPenutupanController::class, 'batal'])->name('batal');
        // Koordinator & Risalah (B8b)
        Route::put('/{spj}/koordinator', [\App\Http\Controllers\Spj\SpjRisalahController::class, 'koordinator'])->name('koordinator');
        Route::get('/{spj}/risalah', [\App\Http\Controllers\Spj\SpjRisalahController::class, 'edit'])->name('risalah.edit');
        Route::put('/{spj}/risalah', [\App\Http\Controllers\Spj\SpjRisalahController::class, 'update'])->name('risalah.update');
        Route::get('/{spj}/risalah/pdf', [\App\Http\Controllers\Spj\SpjRisalahController::class, 'pdf'])->name('risalah.pdf');
        Route::post('/{spj}/risalah/lampiran', [\App\Http\Controllers\Spj\SpjRisalahController::class, 'lampiranStore'])->name('risalah.lampiran.store');
        Route::get('/risalah/lampiran/{lampiran}', [\App\Http\Controllers\Spj\SpjRisalahController::class, 'lampiranLihat'])->name('risalah.lampiran.lihat');
        Route::delete('/risalah/lampiran/{lampiran}', [\App\Http\Controllers\Spj\SpjRisalahController::class, 'lampiranDestroy'])->name('risalah.lampiran.destroy');
        Route::get('/buat', [\App\Http\Controllers\Spj\SpjController::class, 'create'])->name('create');
        Route::post('/', [\App\Http\Controllers\Spj\SpjController::class, 'store'])->name('store');
        Route::post('/hitung', [\App\Http\Controllers\Spj\SpjController::class, 'hitung'])->name('hitung');
        Route::get('/{spj}/ubah', [\App\Http\Controllers\Spj\SpjController::class, 'edit'])->name('edit');
        Route::put('/{spj}', [\App\Http\Controllers\Spj\SpjController::class, 'update'])->name('update');
        Route::delete('/{spj}', [\App\Http\Controllers\Spj\SpjController::class, 'destroy'])->name('destroy');
        Route::post('/{spj}/ajukan', [\App\Http\Controllers\Spj\SpjController::class, 'ajukan'])->name('ajukan');
        Route::get('/{spj}', [\App\Http\Controllers\Spj\SpjController::class, 'show'])->name('show');
        Route::get('/{spj}/pdf', [\App\Http\Controllers\Spj\SpjController::class, 'pdf'])->name('pdf');
        Route::post('/{spj}/setujui', [\App\Http\Controllers\Spj\SpjPersetujuanController::class, 'approve'])->name('approve');
        Route::post('/{spj}/tolak', [\App\Http\Controllers\Spj\SpjPersetujuanController::class, 'tolak'])->name('tolak');
    });

    // SPJ model LAMA (per karyawan, dicairkan lewat payroll) — dipensiunkan di B9.
    // URL tetap; nama 'spj.lama.*' tercakup menu 'spj.index' (prefix 'spj.').
    Route::get('/spj', [PengajuanSpjController::class, 'index'])->name('spj.lama.index');
    Route::get('/spj/ajukan', [PengajuanSpjController::class, 'create'])->name('spj.lama.create');
    Route::post('/spj', [PengajuanSpjController::class, 'store'])->name('spj.lama.store');
    Route::post('/spj/{id}/laporan', [PengajuanSpjController::class, 'storeLaporan'])->name('spj.lama.laporan');

    Route::get('/slip-gaji', [PayrollController::class, 'myPayslips'])->name('slip.index');
    Route::get('/slip-gaji/{id}', [PayrollController::class, 'show'])->name('slip.show');
    Route::get('/slip-gaji/{id}/download', [PayrollController::class, 'downloadPdf'])->name('slip.download');

    Route::get('/it-ticket', [ItTicketController::class, 'index'])->name('ticket.index');
    Route::post('/it-ticket', [ItTicketController::class, 'store'])->name('ticket.store');
    Route::post('/it-ticket/{ticket}/batalkan', [ItTicketController::class, 'batalkan'])->whereNumber('ticket')->name('ticket.batalkan');
    Route::get('/it-ticket/{ticket}/lampiran', [ItTicketController::class, 'lampiran'])->whereNumber('ticket')->name('ticket.lampiran');

    Route::get('/logbook-shift', [LogbookController::class, 'index'])->name('logbook.index');
    Route::post('/logbook-shift', [LogbookController::class, 'store'])->name('logbook.store');

    // --- MODUL E-PERSURATAN LDP ---
    Route::prefix('persuratan')->group(function () {
        Route::get('/template', [MasterTemplateController::class, 'index'])->name('template.index');
        Route::post('/template', [MasterTemplateController::class, 'store'])->name('template.store');
        Route::put('/template/{id}', [MasterTemplateController::class, 'update'])->whereNumber('id')->name('template.update');
        Route::patch('/template/{id}/status', [MasterTemplateController::class, 'ubahStatus'])->whereNumber('id')->name('template.status');

        Route::get('/keluar', [SuratKeluarController::class, 'index'])->name('keluar.index');
        Route::get('/keluar/create', [SuratKeluarController::class, 'create'])->name('keluar.create');
        Route::post('/keluar', [SuratKeluarController::class, 'store'])->name('keluar.store');
        Route::get('/keluar/{id}/edit', [SuratKeluarController::class, 'edit'])->name('keluar.edit');
        Route::put('/keluar/{id}', [SuratKeluarController::class, 'update'])->name('keluar.update');
        Route::delete('/keluar/{id}', [SuratKeluarController::class, 'destroy'])->name('keluar.destroy');

        Route::post('/keluar/{id}/approve', [SuratKeluarController::class, 'approve'])->name('keluar.approve');
        Route::post('/keluar/{id}/tolak', [SuratKeluarController::class, 'tolak'])->name('keluar.tolak');
        Route::post('/keluar/{id}/batal', [SuratKeluarController::class, 'batalkan'])->name('keluar.batalkan');
        Route::post('/keluar/{id}/cabut', [SuratKeluarController::class, 'cabut'])->name('keluar.cabut');
        Route::get('/keluar/{id}/pdf', [SuratKeluarController::class, 'unduhPdf'])->name('keluar.pdf');
        // Berkas privat surat (TTD, lampiran): lolos menu lewat prefix 'keluar.', izin dicek Gate lihat-surat-keluar
        Route::get('/keluar/{id}/ttd/{approval}', [SuratKeluarController::class, 'gambarTtd'])->whereNumber(['id', 'approval'])->name('keluar.ttd');
        Route::get('/keluar/{id}/lampiran/{lampiran}', [SuratKeluarController::class, 'unduhLampiran'])->whereNumber(['id', 'lampiran'])->name('keluar.lampiran');

        Route::get('/layout', [PengaturanLayoutController::class, 'index'])->name('layout.index');
        Route::post('/layout', [PengaturanLayoutController::class, 'store'])->name('layout.store');

        // TODO: Surat Masuk belum dibangun, menunggu keputusan ruang lingkup
        // Route::resource('masuk', SuratMasukController::class);
    });

    // --- MODUL APPROVAL CENTER & ADMINISTRASI ---
    Route::prefix('admin')->group(function () {
        // Approval Kehadiran & Lembur
        Route::get('/cuti', [PengajuanCutiController::class, 'adminIndex'])->name('admin.cuti.index');
        Route::patch('/cuti/{id}/status', [PengajuanCutiController::class, 'updateStatus'])->name('admin.cuti.status');
        Route::resource('/master-cuti', MasterJenisCutiController::class)->except(['create', 'show', 'edit']);

        Route::get('/lembur', [PengajuanLemburController::class, 'adminIndex'])->name('admin.lembur.index');
        Route::patch('/lembur/{id}/status', [PengajuanLemburController::class, 'updateStatus'])->name('admin.lembur.status');

        Route::get('/delegasi', [DelegasiWewenangController::class, 'index'])->name('admin.delegasi.index');
        Route::post('/delegasi', [DelegasiWewenangController::class, 'store'])->name('admin.delegasi.store');
        Route::patch('/delegasi/{id}/status', [DelegasiWewenangController::class, 'updateStatus'])->name('admin.delegasi.status');
        Route::delete('/delegasi/{id}', [DelegasiWewenangController::class, 'destroy'])->name('admin.delegasi.destroy');

        // Approval Finance & Kasbon
        Route::get('/pinjaman', [PinjamanController::class, 'adminIndex'])->name('admin.pinjaman.index');
        Route::post('/pinjaman/{id}/status', [PinjamanController::class, 'updateStatus'])->name('admin.pinjaman.update');
        Route::post('/pinjaman/cicilan/{cicilanId}/bayar', [PinjamanController::class, 'uploadBuktiBayar'])->name('admin.pinjaman.bayarManual');
        Route::post('/pinjaman/cicilan/{cicilanId}/verifikasi', [PinjamanController::class, 'verifikasiPelunasan'])->name('admin.pinjaman.verifikasi');

        // Kalkulator Payroll & Komponen Gaji
        Route::get('/payroll', [PayrollController::class, 'index'])->name('admin.payroll.index');
        Route::post('/payroll/generate', [PayrollController::class, 'generate'])->name('admin.payroll.generate');
        Route::post('/payroll/finalize-massal', [PayrollController::class, 'finalizeAll'])->name('admin.payroll.finalizeAll');
        Route::post('/payroll/{id}/finalize', [PayrollController::class, 'finalize'])->name('admin.payroll.finalize');

        // Penugasan komponen tetap per karyawan (harus di atas resource agar tidak bentrok dengan {komponen_gaji})
        Route::get('/komponen-gaji/karyawan', [MasterKomponenPayrollController::class, 'karyawanIndex'])->name('admin.komponen.karyawan.index');
        Route::post('/komponen-gaji/karyawan', [MasterKomponenPayrollController::class, 'karyawanStore'])->name('admin.komponen.karyawan.store');
        Route::delete('/komponen-gaji/karyawan/{id}', [MasterKomponenPayrollController::class, 'karyawanDestroy'])->name('admin.komponen.karyawan.destroy');

        Route::resource('komponen-gaji', MasterKomponenPayrollController::class)
            ->names('admin.komponen')
            ->except(['create', 'show', 'edit']);

        // Approval SPJ
        Route::get('/spj', [PengajuanSpjController::class, 'adminIndex'])->name('admin.spj.index');
        Route::post('/spj/{id}/status', [PengajuanSpjController::class, 'updateStatus'])->name('admin.spj.update');

        // IT Support, Settings, Audit & Aset
        Route::get('/it-ticket', [ItTicketController::class, 'adminIndex'])->name('admin.ticket.index');
        Route::post('/it-ticket/{id}', [ItTicketController::class, 'update'])->name('admin.ticket.update');

        Route::get('/pengaturan', [PengaturanController::class, 'index'])->name('admin.pengaturan.index');
        Route::post('/pengaturan', [PengaturanController::class, 'store'])->name('admin.pengaturan.store');

        // Master Potongan Absensi (menu role 1 & 3); tanpa hapus, aturan dinonaktifkan
        Route::get('/potongan-absensi', [\App\Http\Controllers\MasterData\MasterPotonganAbsensiController::class, 'index'])->name('admin.potongan-absensi.index');
        Route::post('/potongan-absensi', [\App\Http\Controllers\MasterData\MasterPotonganAbsensiController::class, 'store'])->name('admin.potongan-absensi.store');
        Route::put('/potongan-absensi/{potongan}', [\App\Http\Controllers\MasterData\MasterPotonganAbsensiController::class, 'update'])->whereNumber('potongan')->name('admin.potongan-absensi.update');

        Route::get('/audit-trails', [AuditTrailController::class, 'index'])->name('admin.audit.index');

        // Notifikasi WhatsApp (status, riwayat, pesan uji). Hak akses lewat menu admin.whatsapp.index
        Route::get('/notifikasi-whatsapp', [NotifikasiWhatsAppController::class, 'index'])->name('admin.whatsapp.index');
        Route::post('/notifikasi-whatsapp/uji', [NotifikasiWhatsAppController::class, 'kirimUji'])
            ->middleware('throttle:5,1')
            ->name('admin.whatsapp.uji');

        Route::resource('aset', AsetController::class)->names([
            'index'   => 'admin.aset.index',
            'create'  => 'admin.aset.create',
            'store'   => 'admin.aset.store',
            'edit'    => 'admin.aset.edit',
            'update'  => 'admin.aset.update',
            'destroy' => 'admin.aset.destroy',
        ])->except(['show']);

        // GUI Management Role & Permision Menu
        Route::get('/role-management', [RoleMenuController::class, 'index'])->name('admin.role.index');
        Route::post('/role-management', [RoleMenuController::class, 'updatePermissions'])->name('admin.role.update');

        Route::post('/role-management/store-role', [RoleMenuController::class, 'storeRole'])->name('admin.role.storeRole');
    });

    // --- KEPEGAWAIAN, MASTER DATA & DISIPLIN ---
    Route::get('/absensi', [AbsensiController::class, 'index'])->name('absensi.index');

    Route::prefix('master-data')->group(function () {
        Route::resource('departemen', DepartemenController::class)->except(['create', 'show', 'edit']);
        Route::resource('jabatan', JabatanController::class)->except(['create', 'show', 'edit']);
        Route::resource('golongan', GolonganController::class)->except(['create', 'show', 'edit']);
        Route::resource('shift', MasterShiftController::class)->except(['create', 'show', 'edit']);
        Route::resource('ptkp', \App\Http\Controllers\MasterPtkpController::class)->except(['create', 'show', 'edit']);
        Route::resource('tarif-ter', \App\Http\Controllers\MasterTarifTerController::class)->except(['create', 'show', 'edit']);
        // Master Tarif SPJ (HC & Admin mengubah; Finance hanya melihat — dibatasi di controller)
        Route::put('tarif-spj/kategori/{karyawan}', [\App\Http\Controllers\MasterData\MasterTarifSpjController::class, 'updateKategori'])->name('tarif-spj.kategori');
        Route::resource('tarif-spj', \App\Http\Controllers\MasterData\MasterTarifSpjController::class)->except(['create', 'show', 'edit']);

        Route::get('/hc/master-cuti', [MasterCutiLiburController::class, 'index'])->name('hc.cuti.index');
        Route::post('/hc/master-cuti/default', [MasterCutiLiburController::class, 'updateDefaultCuti'])->name('hc.cuti.default');
        Route::post('/hc/master-cuti/libur', [MasterCutiLiburController::class, 'storeLibur'])->name('hc.cuti.libur.store');
        Route::delete('/hc/master-cuti/libur/{id}', [MasterCutiLiburController::class, 'destroyLibur'])->name('hc.cuti.libur.destroy');
    });

    Route::prefix('kepegawaian')->group(function () {
        Route::resource('karyawan', KaryawanController::class);
        Route::post('karyawan/{id}/gaji', [KaryawanController::class, 'updateGaji'])->name('karyawan.updateGaji');
        Route::post('karyawan/{id}/jabatan', [KaryawanController::class, 'updateJabatan'])->name('karyawan.updateJabatan');
        Route::post('karyawan/{id}/dokumen', [KaryawanController::class, 'uploadDokumen'])->name('karyawan.dokumen.store');
        Route::delete('karyawan/{id}/dokumen/{dokumen_id}', [KaryawanController::class, 'deleteDokumen'])->name('karyawan.dokumen.destroy');
        Route::post('karyawan/{id}/foto', [KaryawanController::class, 'uploadFotoProfil'])->name('karyawan.foto.store');
        // Tombol "Tampilkan" data sensitif karyawan (Gate lihat-data-sensitif, dicatat di Audit Trail)
        Route::post('karyawan/{id}/data-sensitif', [DataSensitifController::class, 'karyawan'])
            ->whereNumber('id')->middleware('throttle:30,1')->name('karyawan.dataSensitif');

        Route::get('/jadwal-shift', [JadwalShiftController::class, 'index'])->name('jadwal-shift.index');
        Route::post('/jadwal-shift', [JadwalShiftController::class, 'store'])->name('jadwal-shift.store');
        
        Route::get('/surat-peringatan', [SuratPeringatanController::class, 'index'])->name('admin.sp.index');
        Route::get('/surat-peringatan/buat', [SuratPeringatanController::class, 'create'])->name('admin.sp.create');
        Route::post('/surat-peringatan', [SuratPeringatanController::class, 'store'])->name('admin.sp.store');
        Route::delete('/surat-peringatan/{id}', [SuratPeringatanController::class, 'destroy'])->name('admin.sp.destroy');

        Route::get('/kinerja', [PenilaianKinerjaController::class, 'index'])->name('admin.kinerja.index');
        Route::get('/kinerja/buat', [PenilaianKinerjaController::class, 'create'])->name('admin.kinerja.create');
        Route::post('/kinerja', [PenilaianKinerjaController::class, 'store'])->name('admin.kinerja.store');
        Route::delete('/kinerja/{id}', [PenilaianKinerjaController::class, 'destroy'])->name('admin.kinerja.destroy');
    });

    // --- BROADCAST & PENGUMUMAN ---
    Route::resource('/pengumuman', PengumumanController::class)->except(['show', 'edit', 'update']);

}); // <-- Kurung penutup untuk grup utama middleware dynamic.role

require __DIR__ . '/auth.php';

// =========================================================================
// 4. FALLBACK 404 (HARUS PALING AKHIR)
// =========================================================================
// Agar URL yang tidak dikenal tetap melewati middleware 'web' (session & Inertia),
// sehingga halaman 404 bisa menampilkan sidebar untuk pengguna yang sudah login.
Route::fallback(function () {
    abort(404);
});
