<?php

namespace App\Http\Controllers\Persuratan;

use App\Http\Controllers\Controller;
use App\Models\ApprovalSuratKeluar;
use App\Models\Jabatan;
use App\Models\Karyawan;
use App\Models\LampiranSuratKeluar;
use App\Models\MasterTemplateSurat;
use App\Models\PengaturanSuratLayout;
use App\Models\RiwayatSuratApproval;
use App\Models\SuratKeluar;
use App\Models\UnitPenerbitSurat;
use App\Models\User;
use App\Services\AksesSuratKeluar;
use App\Services\AuditPersuratan;
use App\Services\KarantinaBerkasPersuratan;
use App\Services\OtorisasiApprovalSurat;
use App\Services\PenomoranSuratService;
use App\Services\SanitasiHtmlSurat;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SuratKeluarController extends Controller
{
    public function index(AksesSuratKeluar $akses)
    {
        $userLogin = auth()->user()->load('karyawan');

        // Cakupan: Admin/Direktur/HC semua surat; lainnya hanya surat yang terkait (AksesSuratKeluar)
        $suratKeluars = $akses->batasiQuery(SuratKeluar::query(), $userLogin)
            ->with([
                'template:id,nama_template,kode_surat',
                'karyawan:id,nama_lengkap,nik_internal',
                'pembuat:id,name',
                'lampirans',
                'approvals.jabatan:id,kode_jabatan,nama_jabatan', // kode_jabatan dipakai perhitungan eskalasi
                'approvals.userAktual:id,name',
                'riwayats.user:id,name',
            ])
            ->latest()
            ->paginate(10);

        // Hak aksi per surat dihitung server (tombol di halaman hanya mengikuti flag ini)
        $otorisasi = app(OtorisasiApprovalSurat::class);
        $suratKeluars->getCollection()->transform(function ($surat) use ($userLogin, $otorisasi, $akses) {
            $menunggu = $surat->status === 'Draft' && $surat->status_approval !== 'Ditolak';
            $surat->can_approve = $menunggu && $this->checkCanApprove($surat, $userLogin);
            $surat->boleh_ubah = $akses->bolehUbah($userLogin, $surat);
            $surat->boleh_batalkan = $akses->bolehBatalkan($userLogin, $surat);
            $surat->boleh_cabut = $akses->bolehCabut($userLogin, $surat);
            // Alasan eskalasi langkah yang sedang menunggu (untuk Tracking), null bila tidak dieskalasi
            $langkahAktif = $surat->approvals->where('status', 'Menunggu')->sortBy('urutan_langkah')->first();
            $surat->eskalasi_aktif = $langkahAktif ? ($otorisasi->eskalasi($surat, $langkahAktif)['teks'] ?? null) : null;

            return $surat;
        });

        // Jangan kirim prop 'auth' di sini: props halaman digabung dangkal dengan props shared,
        // sehingga 'auth' akan menimpa auth.menus dari HandleInertiaRequests (sidebar jadi kosong).
        return Inertia::render('Persuratan/Keluar/Index', [
            'suratKeluars' => $suratKeluars,
        ]);
    }

    public function create()
    {
        // Template dengan rute berbasis role (mis. SPJ-PD) dibuat lewat modulnya sendiri
        $templates = MasterTemplateSurat::with('ruteApprovals.jabatan')
            ->where('is_active', true)
            ->tanpaRuteRole()
            ->get()
            // Konten lama di DB disaring saat dikirim (dirender sebagai HTML di pratinjau); DB tidak diubah
            ->each(fn (MasterTemplateSurat $t) => $t->konten = $this->saringHtml($t->konten));

        return Inertia::render('Persuratan/Keluar/Create', [
            'templates' => $templates,
            'karyawans' => $this->daftarKaryawanTujuan(),
            'unitPenerbits' => $this->daftarUnitPenerbit(),
            // Kosong bila departemen pembuat belum punya unit (atau Admin tanpa karyawan): wajib dipilih manual
            'defaultUnitPenerbitId' => UnitPenerbitSurat::defaultUntukUser(auth()->user())?->id,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'template_id' => ['required', Rule::exists('master_template_surats', 'id')->where('is_active', true)],
            'unit_penerbit_id' => $this->aturanUnitPenerbit(),
            'karyawan_id' => 'nullable|exists:karyawans,id',
            'isi_surat_final' => 'required|string',
            'lampirans.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,docx|max:5120',
        ]);

        $template = MasterTemplateSurat::with('ruteApprovals')->findOrFail($request->template_id);
        if ($template->ruteApprovals->contains(fn ($r) => $r->berbasisRole())) {
            return redirect()->back()->withInput()->withErrors([
                'template_id' => "Jenis surat {$template->kode_surat} memakai rute berbasis role dan dibuat lewat modulnya sendiri (mis. SPJ Perjalanan Dinas), bukan lewat Surat Keluar.",
            ]);
        }

        // Template tanpa rute: satu langkah ke Direktur Utama (jabatan kode CEO). Tanpa jabatan itu surat ditolak,
        // agar tidak pernah ada surat tanpa langkah persetujuan.
        $jabatanDirut = $template->ruteApprovals->isEmpty() ? Jabatan::where('kode_jabatan', self::KODE_JABATAN_DIRUT)->value('id') : null;
        if ($template->ruteApprovals->isEmpty() && ! $jabatanDirut) {
            return redirect()->back()->withInput()->withErrors([
                'template_id' => 'Jenis surat ini belum punya rute persetujuan dan jabatan Direktur Utama (kode CEO) tidak ditemukan. Hubungi HC untuk mengatur rute persetujuan.',
            ]);
        }

        DB::transaction(fn () => $this->simpanDrafBaru($request, $template, $jabatanDirut));

        return redirect()->route('keluar.index')->with('success', 'Draft surat berhasil diajukan dan masuk ke antrean persetujuan.');
    }

    /** Kode jabatan penyetuju default untuk template yang belum punya rute. */
    public const KODE_JABATAN_DIRUT = 'CEO';

    private function simpanDrafBaru(Request $request, MasterTemplateSurat $template, ?int $jabatanDirut): SuratKeluar
    {
        $surat = new SuratKeluar;
        $surat->template_id = $template->id;
        $surat->unit_penerbit_id = $request->unit_penerbit_id;
        $surat->karyawan_id = $request->karyawan_id;
        $surat->created_by = auth()->id();
        $surat->isi_surat_final = $this->saringHtml($request->isi_surat_final);
        $surat->nomor_surat = null; // Nomor diterbitkan otomatis saat approval terakhir
        $surat->status = 'Draft';
        $surat->status_approval = 'Menunggu_Approval';
        $surat->save();

        // Generasi Rute Persetujuan berdasarkan Master Template
        if ($template->ruteApprovals->isNotEmpty()) {
            foreach ($template->ruteApprovals as $rute) {
                ApprovalSuratKeluar::create([
                    'surat_keluar_id' => $surat->id,
                    'urutan_langkah' => $rute->urutan_langkah,
                    'jabatan_id' => $rute->jabatan_id,
                    'label_ttd' => $rute->label_ttd,
                    'status' => 'Menunggu',
                ]);
            }
        } else {
            // Rute belum diatur HC: satu langkah ke Direktur Utama (dicari lewat kode jabatan, bukan id)
            ApprovalSuratKeluar::create([
                'surat_keluar_id' => $surat->id,
                'urutan_langkah' => 1,
                'jabatan_id' => $jabatanDirut,
                'label_ttd' => 'Menyetujui, Direktur Utama',
                'status' => 'Menunggu',
            ]);
        }

        // Lampiran: disk privat, nama acak; ekstensi dari isi berkas (bukan dari nama berkas klien)
        if ($request->hasFile('lampirans')) {
            foreach ($request->file('lampirans') as $file) {
                $path = LampiranSuratKeluar::pathBaru($file->guessExtension() ?: 'bin');
                $file->storeAs(dirname($path), basename($path), LampiranSuratKeluar::DISK);
                LampiranSuratKeluar::create([
                    'surat_keluar_id' => $surat->id,
                    'nama_file_asli' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_type' => $file->getClientOriginalExtension(),
                    'file_size' => round($file->getSize() / 1024),
                ]);
            }
        }

        $surat->setRelation('template', $template)->load('unitPenerbit:id,kode');
        $audit = $this->audit();
        $audit->catat(AuditPersuratan::MODUL_SURAT, 'Buat Draf Surat Keluar '.$audit->sebutanSurat($surat), null, $audit->keadaanSurat($surat) + [
            'isi' => $audit->sidikIsi($surat->isi_surat_final),
            'jumlah_langkah' => ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)->count(),
            'jumlah_lampiran' => LampiranSuratKeluar::where('surat_keluar_id', $surat->id)->count(),
        ]);

        return $surat;
    }

    public function edit($id)
    {
        $surat = SuratKeluar::with(['pembuat.karyawan'])->findOrFail($id);
        $this->tolakBilaSudahTerbit($surat);
        $this->pastikanPembuatDraf($surat);

        return Inertia::render('Persuratan/Keluar/Edit', [
            'surat' => ['isi_surat_final' => $this->saringHtml($surat->isi_surat_final)]
                + $surat->only(['id', 'karyawan_id', 'unit_penerbit_id', 'catatan_revisi']),
            'karyawans' => $this->daftarKaryawanTujuan(),
            'unitPenerbits' => $this->daftarUnitPenerbit(),
            // Draf lama tanpa penerbit: usulkan unit departemen pembuat (bila ada)
            'defaultUnitPenerbitId' => $surat->unit_penerbit_id
                ?? UnitPenerbitSurat::defaultUntukUser($surat->pembuat)?->id,
        ]);
    }

    public function update(Request $request, $id)
    {
        $surat = SuratKeluar::findOrFail($id);
        $this->tolakBilaSudahTerbit($surat);
        $this->pastikanPembuatDraf($surat);

        $request->validate([
            'unit_penerbit_id' => $this->aturanUnitPenerbit(),
            'karyawan_id' => 'nullable|exists:karyawans,id',
            'isi_surat_final' => 'required|string',
        ]);

        $isiBaru = $this->saringHtml($request->isi_surat_final);

        $pesan = DB::transaction(function () use ($request, $surat, $isiBaru) {
            $surat = SuratKeluar::with(['template:id,kode_surat', 'unitPenerbit:id,kode'])->lockForUpdate()->findOrFail($surat->id);
            $audit = $this->audit();
            $sebelum = $audit->keadaanSurat($surat) + ['isi' => $audit->sidikIsi($surat->isi_surat_final)];
            $ditolak = $surat->status_approval === 'Ditolak';
            $isiBerubah = $surat->isi_surat_final !== $isiBaru
                || (int) $surat->karyawan_id !== (int) $request->karyawan_id
                || (int) $surat->unit_penerbit_id !== (int) $request->unit_penerbit_id;
            $sudahAdaPersetujuan = ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)->where('status', 'Disetujui')->exists();

            // Persetujuan diulang dari langkah 1 bila surat ditolak, atau isinya berubah setelah ada yang menyetujui.
            // Jejak persetujuan/penolakan lama tetap tersimpan di riwayat_surat_approvals.
            $aksiRiwayat = match (true) {
                $ditolak => 'Diajukan Ulang',
                $isiBerubah && $sudahAdaPersetujuan => 'Persetujuan Direset',
                default => null,
            };

            if ($aksiRiwayat) {
                $ttdLama = $this->resetLangkahPersetujuan($surat);
                DB::afterCommit(fn () => app(KarantinaBerkasPersuratan::class)->karantina($ttdLama, 'ttd'));
                RiwayatSuratApproval::create([
                    'surat_keluar_id' => $surat->id,
                    'user_id' => auth()->id(),
                    'aksi' => $aksiRiwayat,
                    'catatan' => $ditolak
                        ? 'Surat diperbaiki dan diajukan ulang; persetujuan dimulai dari langkah pertama.'
                        : 'Isi surat diubah setelah disetujui sebagian; persetujuan diulang dari langkah pertama.',
                ]);
            }

            $surat->update([
                'unit_penerbit_id' => $request->unit_penerbit_id,
                'karyawan_id' => $request->karyawan_id,
                'isi_surat_final' => $isiBaru,
                'status_approval' => 'Menunggu_Approval',
                'catatan_revisi' => null,
            ]);

            $sesudah = $audit->keadaanSurat($surat->load('unitPenerbit:id,kode')) + ['isi' => $audit->sidikIsi($surat->isi_surat_final)];
            [$lama, $baru] = $audit->selisih($sebelum, $sesudah);
            if ($aksiRiwayat || $baru !== []) {
                $judul = match ($aksiRiwayat) {
                    'Diajukan Ulang' => 'Ajukan Ulang Surat Keluar ',
                    'Persetujuan Direset' => 'Reset Persetujuan Surat Keluar ',
                    default => 'Ubah Draf Surat Keluar ',
                };
                $audit->catat(AuditPersuratan::MODUL_SURAT, $judul.$audit->sebutanSurat($surat), $lama, $baru);
            }

            return match ($aksiRiwayat) {
                'Diajukan Ulang' => 'Perbaikan surat disimpan dan diajukan ulang mulai dari langkah persetujuan pertama.',
                'Persetujuan Direset' => 'Isi surat diubah setelah disetujui sebagian; persetujuan diulang dari langkah pertama.',
                default => 'Perubahan draf surat berhasil disimpan.',
            };
        });

        return redirect()->route('keluar.index')->with('success', $pesan);
    }

    /**
     * Kembalikan semua langkah ke Menunggu (penyetuju, waktu, catatan, dan TTD langkah dikosongkan).
     *
     * @return array<int, string> path gambar TTD lama (untuk dikarantina setelah commit)
     */
    private function resetLangkahPersetujuan(SuratKeluar $surat): array
    {
        $ttdLama = ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)
            ->whereNotNull('ttd_image_path')->pluck('ttd_image_path')->all();

        ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)->update([
            'status' => 'Menunggu',
            'user_id_aktual' => null,
            'waktu_approval' => null,
            'catatan' => null,
            'jenis_ttd' => null,
            'ttd_image_path' => null,
        ]);

        return $ttdLama;
    }

    /** Penyetuju sah langkah aktif menolak: surat kembali ke pembuat sebagai Draft (Perlu Revisi). */
    public function tolak(Request $request, $id)
    {
        $surat = SuratKeluar::findOrFail($id);
        $langkah = $this->langkahAktifUntukDiproses($surat);
        $wewenang = $this->wewenangApproval($surat, $request->user(), $langkah);
        abort_unless($wewenang['boleh'], 403, $wewenang['pesan']);

        $request->validate(['catatan' => 'required|string|max:1000'], ['catatan.required' => 'Alasan penolakan wajib diisi.']);

        try {
            DB::transaction(function () use ($request, $surat, $langkah) {
                $surat = SuratKeluar::with(['template:id,kode_surat', 'unitPenerbit:id,kode'])->lockForUpdate()->findOrFail($surat->id);
                $antrean = $this->langkahAktifUntukDiproses($surat, true);
                if ($antrean->id !== $langkah->id) {
                    throw new \DomainException('Tahap persetujuan ini sudah diproses. Muat ulang halaman.');
                }

                $sebelum = $this->audit()->keadaanSurat($surat);
                $antrean->update([
                    'status' => 'Ditolak',
                    'user_id_aktual' => $request->user()->id,
                    'waktu_approval' => now(),
                    'catatan' => $request->catatan,
                ]);
                $surat->update(['status_approval' => 'Ditolak', 'catatan_revisi' => $request->catatan]);
                RiwayatSuratApproval::create([
                    'surat_keluar_id' => $surat->id,
                    'user_id' => $request->user()->id,
                    'aksi' => 'Ditolak',
                    'catatan' => $request->catatan,
                ]);

                $audit = $this->audit();
                $audit->catat(AuditPersuratan::MODUL_SURAT,
                    'Tolak Surat Keluar '.$audit->sebutanSurat($surat).' di langkah '.$antrean->urutan_langkah,
                    $sebelum,
                    $audit->keadaanSurat($surat) + ['langkah' => ['urutan' => $antrean->urutan_langkah, 'label_ttd' => $antrean->label_ttd]]);
            });
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Surat ditolak dan dikembalikan ke pembuat untuk diperbaiki.');
    }

    /** Pembuat membatalkan suratnya sebelum terbit. */
    public function batalkan(Request $request, AksesSuratKeluar $akses, $id)
    {
        $surat = SuratKeluar::findOrFail($id);
        abort_if($surat->status === 'Terbit', 403, 'Surat yang sudah terbit hanya dapat dicabut oleh HC atau Admin.');
        abort_if($surat->status === 'Batal', 403, 'Surat ini sudah dibatalkan.');
        abort_unless($akses->bolehBatalkan($request->user(), $surat), 403, 'Hanya pembuat yang dapat membatalkan surat ini.');

        $request->validate(['alasan' => 'nullable|string|max:1000']);

        return $this->ubahJadiBatal($surat, $request, 'Draft', 'Dibatalkan', 'Surat berhasil dibatalkan.');
    }

    /** HC/Admin mencabut surat terbit: status Batal, nomor tetap tercatat dan tidak dipakai ulang. */
    public function cabut(Request $request, AksesSuratKeluar $akses, $id)
    {
        $surat = SuratKeluar::findOrFail($id);
        abort_unless(in_array((int) $request->user()->role_id, AksesSuratKeluar::ROLE_PENCABUT, true), 403,
            'Hanya HC atau Admin yang dapat mencabut surat yang sudah terbit.');
        abort_unless($akses->bolehCabut($request->user(), $surat), 403, 'Hanya surat yang sudah terbit yang dapat dicabut.');

        $request->validate(['alasan' => 'required|string|max:1000'], ['alasan.required' => 'Alasan pencabutan wajib diisi.']);

        return $this->ubahJadiBatal($surat, $request, 'Terbit', 'Dicabut', 'Surat '.$surat->nomor_surat.' berhasil dicabut dan kini berstatus Dibatalkan.');
    }

    private function ubahJadiBatal(SuratKeluar $surat, Request $request, string $statusAwal, string $aksi, string $pesanSukses)
    {
        try {
            DB::transaction(function () use ($surat, $request, $statusAwal, $aksi) {
                $surat = SuratKeluar::with(['template:id,kode_surat', 'unitPenerbit:id,kode'])->lockForUpdate()->findOrFail($surat->id);
                if ($surat->status !== $statusAwal) {
                    throw new \DomainException('Status surat sudah berubah. Muat ulang halaman.');
                }

                $audit = $this->audit();
                $sebelum = $audit->keadaanSurat($surat);
                $surat->update(['status' => 'Batal', 'alasan_batal' => $request->alasan]);
                // Alasan tidak disalin ke Audit Trail (bisa memuat keterangan pribadi); teksnya ada di riwayat surat
                $audit->catat(AuditPersuratan::MODUL_SURAT,
                    ($aksi === 'Dicabut' ? 'Cabut' : 'Batalkan').' Surat Keluar '.$audit->sebutanSurat($surat),
                    $sebelum, $audit->keadaanSurat($surat) + ['ada_alasan' => $request->filled('alasan')]);
                RiwayatSuratApproval::create([
                    'surat_keluar_id' => $surat->id,
                    'user_id' => $request->user()->id,
                    'aksi' => $aksi,
                    'catatan' => $request->alasan,
                ]);
            });
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', $pesanSukses);
    }

    /**
     * Langkah Menunggu terkecil dari surat yang sedang menunggu persetujuan (Draft, bukan Ditolak).
     * Tanpa langkah aktif: 403 (tidak ada yang bisa diproses).
     */
    private function langkahAktifUntukDiproses(SuratKeluar $surat, bool $kunci = false): ApprovalSuratKeluar
    {
        abort_unless($surat->status === 'Draft' && $surat->status_approval !== 'Ditolak', 403,
            'Surat ini tidak sedang menunggu persetujuan.');

        $query = ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)->where('status', 'Menunggu')->orderBy('urutan_langkah');
        $langkah = ($kunci ? $query->lockForUpdate() : $query)->first();
        abort_unless($langkah, 403, 'Tidak ada antrean persetujuan aktif untuk surat ini.');

        return $langkah;
    }

    public function destroy($id)
    {
        $surat = SuratKeluar::findOrFail($id);
        $this->tolakBilaSudahTerbit($surat, 'Surat yang sudah terbit tidak dapat dihapus.');
        $this->pastikanPembuatDraf($surat);

        // Riwayat persetujuan ikut terhapus (FK CASCADE) bila draf dihapus: draf yang sudah pernah diproses
        // hanya boleh dibatalkan (keputusan pengguna 2026-12-04)
        $pernahDiproses = RiwayatSuratApproval::where('surat_keluar_id', $surat->id)->exists()
            || ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)->where('status', '!=', 'Menunggu')->exists();
        if ($pernahDiproses) {
            return redirect()->route('keluar.index')->with('error', 'Draf ini sudah punya riwayat persetujuan sehingga tidak dapat dihapus. Gunakan Batalkan agar riwayatnya tetap tersimpan.');
        }

        // Berkas TTD & lampiran draf dikarantina (bukan dihapus) setelah baris surat terhapus
        $ttd = ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)->whereNotNull('ttd_image_path')->pluck('ttd_image_path')->all();
        $lampiran = LampiranSuratKeluar::where('surat_keluar_id', $surat->id)->pluck('file_path')->all();
        DB::transaction(function () use ($surat, $lampiran) {
            $audit = $this->audit();
            $surat->load(['template:id,kode_surat', 'unitPenerbit:id,kode']);
            $audit->catat(AuditPersuratan::MODUL_SURAT, 'Hapus Draf Surat Keluar '.$audit->sebutanSurat($surat),
                $audit->keadaanSurat($surat) + ['isi' => $audit->sidikIsi($surat->isi_surat_final), 'jumlah_lampiran' => count($lampiran)]);
            $surat->delete();
        });
        $karantina = app(KarantinaBerkasPersuratan::class);
        $karantina->karantina($ttd, 'ttd');
        $karantina->karantina($lampiran, 'lampiran');

        return redirect()->route('keluar.index')->with('success', 'Draf surat berhasil dihapus.');
    }

    /** Gambar TTD satu langkah persetujuan, dari disk privat; hanya untuk yang boleh melihat suratnya. */
    public function gambarTtd($id, $approval)
    {
        $surat = $this->suratYangBolehDilihat($id);
        $langkah = ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)->findOrFail($approval);
        $disk = Storage::disk(ApprovalSuratKeluar::DISK_TTD);
        abort_unless($langkah->ttd_image_path && $disk->exists($langkah->ttd_image_path), 404, 'Gambar tanda tangan tidak ditemukan.');

        return $disk->response($langkah->ttd_image_path, null, self::HEADER_BERKAS_PRIVAT);
    }

    /** Unduh lampiran surat dari disk privat dengan nama asli; hanya untuk yang boleh melihat suratnya. */
    public function unduhLampiran($id, $lampiran)
    {
        $surat = $this->suratYangBolehDilihat($id);
        $berkas = LampiranSuratKeluar::where('surat_keluar_id', $surat->id)->findOrFail($lampiran);
        $disk = Storage::disk(LampiranSuratKeluar::DISK);
        abort_unless($disk->exists($berkas->file_path), 404, 'Berkas lampiran tidak ditemukan.');

        return $disk->download($berkas->file_path, $berkas->nama_file_asli, self::HEADER_BERKAS_PRIVAT);
    }

    /** Header respons berkas privat: tidak di-cache dan tidak ditebak ulang jenisnya oleh browser. */
    private const HEADER_BERKAS_PRIVAT = [
        'Cache-Control' => 'no-store, private',
        'X-Content-Type-Options' => 'nosniff',
    ];

    private function suratYangBolehDilihat($id): SuratKeluar
    {
        $surat = SuratKeluar::findOrFail($id);
        abort_unless(Gate::allows('lihat-surat-keluar', $surat), 403, 'Anda tidak berhak membuka surat ini.');

        return $surat;
    }

    public function approve(Request $request, $id)
    {
        $surat = SuratKeluar::with(['template'])->findOrFail($id);
        $user = auth()->user();

        if ($surat->status === 'Batal' || $surat->status_approval === 'Ditolak') {
            return redirect()->back()->with('error', 'Surat ini tidak sedang menunggu persetujuan.');
        }

        // 1. CARI ANTREAN AKTIF
        $approvalAktif = ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)
            ->where('status', 'Menunggu')
            ->orderBy('urutan_langkah', 'asc')
            ->first();

        if (! $approvalAktif) {
            return redirect()->back()->with('error', 'Tidak ada antrean persetujuan aktif untuk surat ini.');
        }

        // 2. OTORISASI (helper yang sama dengan can_approve di daftar surat)
        $wewenang = $this->wewenangApproval($surat, $user, $approvalAktif);
        abort_unless($wewenang['boleh'], 403, $wewenang['pesan']);
        $keteranganApproval = $wewenang['pesan'];
        $teksEskalasi = $wewenang['eskalasi'];
        // Alasan eskalasi selalu tersimpan di catatan langkah agar tampil di Tracking
        $catatanApproval = $teksEskalasi
            ? trim($keteranganApproval.($request->filled('catatan') ? ' · Catatan: '.$request->input('catatan') : ''))
            : ($request->input('catatan') ?? $keteranganApproval);

        // 3. TANDA TANGAN: divalidasi dari isi berkas, disimpan di disk privat dengan nama acak
        $jenisTtd = $request->input('jenis_ttd') ?: 'qr_code';
        $gambarTtd = $this->bacaGambarTtd($request, $jenisTtd);
        $ttdImagePath = $gambarTtd ? ApprovalSuratKeluar::pathTtdBaru($gambarTtd['ekstensi']) : null;
        $hapusTtdBaru = function () use ($ttdImagePath) {
            if ($ttdImagePath) {
                Storage::disk(ApprovalSuratKeluar::DISK_TTD)->delete($ttdImagePath);
            }
        };

        try {
            // Di dalam try: gagal menulis berkas (mis. izin folder) menjadi pesan, bukan error 500
            if ($gambarTtd) {
                Storage::disk(ApprovalSuratKeluar::DISK_TTD)->put($ttdImagePath, $gambarTtd['isi']);
            }

            // Retry 3x bila MySQL mendeteksi deadlock/lock timeout saat dua persetujuan bersamaan
            $nomorResmi = DB::transaction(function () use ($surat, $approvalAktif, $user, $keteranganApproval, $catatanApproval, $teksEskalasi, $jenisTtd, $ttdImagePath) {
                // Kunci surat & antrean aktif lalu cek ulang: cegah klik ganda / dua approver bersamaan
                $surat = SuratKeluar::with(['template', 'unitPenerbit', 'pembuat'])->lockForUpdate()->findOrFail($surat->id);
                if ($surat->status === 'Terbit') {
                    throw new \DomainException('Surat ini sudah terbit dengan nomor '.$surat->nomor_surat.'.');
                }
                if ($surat->status === 'Batal' || $surat->status_approval === 'Ditolak') {
                    throw new \DomainException('Surat ini tidak sedang menunggu persetujuan.');
                }

                $antrean = ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)
                    ->where('status', 'Menunggu')
                    ->orderBy('urutan_langkah', 'asc')
                    ->lockForUpdate()
                    ->first();
                if (! $antrean || $antrean->id !== $approvalAktif->id) {
                    throw new \DomainException('Tahap persetujuan ini sudah diproses. Muat ulang halaman.');
                }

                $audit = $this->audit();
                $sebelum = $audit->keadaanSurat($surat);
                $dataLangkah = ['langkah' => [
                    'urutan' => $antrean->urutan_langkah,
                    'label_ttd' => $antrean->label_ttd,
                    // Dasar wewenang tanpa nama: pejabat langkah, Plt (delegasi), atau eskalasi
                    'dasar' => match (true) {
                        $teksEskalasi !== null => str_starts_with($keteranganApproval, 'Disetujui oleh Plt.') ? 'Plt Eskalasi' : 'Eskalasi',
                        str_starts_with($keteranganApproval, 'Disetujui oleh Plt.') => 'Plt',
                        default => 'Pejabat',
                    },
                    'jenis_ttd' => $jenisTtd,
                ]];

                $antrean->update([
                    'status' => 'Disetujui',
                    'user_id_aktual' => $user->id,
                    'waktu_approval' => now(),
                    'catatan' => $catatanApproval,
                    'jenis_ttd' => $jenisTtd,
                    'ttd_image_path' => $ttdImagePath,
                ]);

                $sisaMenunggu = ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)
                    ->where('status', 'Menunggu')
                    ->count();

                if ($sisaMenunggu > 0) {
                    RiwayatSuratApproval::create([
                        'surat_keluar_id' => $surat->id,
                        'user_id' => $user->id,
                        'aksi' => 'Disetujui Parsial',
                        'catatan' => $keteranganApproval,
                    ]);
                    $audit->catat(AuditPersuratan::MODUL_SURAT,
                        "Setujui Langkah {$antrean->urutan_langkah} Surat Keluar ".$audit->sebutanSurat($surat), null, $dataLangkah);

                    return null;
                }

                // Persetujuan terakhir: terbitkan nomor resmi (bulan & tahun = waktu terbit)
                $waktuTerbit = now();
                $kodePenerbit = $this->kodePenerbitSaatTerbit($surat);
                $kodeJenis = ($surat->template && ! empty($surat->template->kode_surat)) ? $surat->template->kode_surat : 'UMUM';
                $nomor = app(PenomoranSuratService::class)->terbitkan($kodeJenis, $kodePenerbit, $waktuTerbit, $surat);

                $surat->update([
                    'nomor_surat' => $nomor,
                    'status' => 'Terbit',
                    'status_approval' => 'Disetujui',
                    'tanggal_terbit' => $waktuTerbit,
                    'qr_code_token' => (string) Str::uuid(),
                ]);

                RiwayatSuratApproval::create([
                    'surat_keluar_id' => $surat->id,
                    'user_id' => $user->id,
                    'aksi' => 'Terbit',
                    'catatan' => 'Surat disetujui penuh dan resmi diterbitkan.'.($teksEskalasi ? ' '.$teksEskalasi.'.' : ''),
                ]);
                $audit->catat(AuditPersuratan::MODUL_SURAT, 'Terbitkan Surat Keluar '.$nomor,
                    $sebelum, $audit->keadaanSurat($surat->load('unitPenerbit:id,kode')) + $dataLangkah);

                return $nomor;
            }, 3);
        } catch (\DomainException $e) {
            $hapusTtdBaru();

            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            $hapusTtdBaru();
            report($e);

            // Detail teknis hanya di log, tidak ditampilkan ke pengguna
            return redirect()->back()->with('error', 'Terjadi kesalahan sistem saat menyimpan persetujuan. Silakan coba lagi atau hubungi Admin.');
        }

        return $nomorResmi
            ? redirect()->back()->with('success', 'Surat selesai disetujui! Nomor Resmi: '.$nomorResmi)
            : redirect()->back()->with('success', 'Persetujuan disimpan. Diteruskan ke tahap berikutnya.');
    }

    /** Batas gambar tanda tangan: 1 MB dan 2000 × 2000 piksel. */
    private const TTD_MAKS_KB = 1024;

    private const TTD_MAKS_PIKSEL = 2000;

    /**
     * Validasi dan baca gambar tanda tangan (kanvas atau unggahan). Jenis dan ukuran diperiksa dari isi
     * berkas (MIME terdeteksi + dimensi terbaca), bukan dari ekstensi nama berkas. QR tidak punya gambar.
     *
     * @return array{isi: string, ekstensi: string}|null
     */
    private function bacaGambarTtd(Request $request, string $jenisTtd): ?array
    {
        $bukanGambar = 'Tanda tangan harus berupa gambar PNG atau JPG.';
        $request->validate([
            'jenis_ttd' => ['nullable', Rule::in(['canvas', 'qr_code', 'upload_gambar'])],
            'ttd_file' => ['exclude_unless:jenis_ttd,upload_gambar', 'bail', 'required', 'file',
                'mimes:png,jpg,jpeg', 'mimetypes:image/png,image/jpeg',
                // Isi berkas harus benar-benar gambar PNG/JPEG yang bisa dibaca (bukan hanya nama/ekstensi)
                function (string $atribut, $berkas, \Closure $gagal) use ($bukanGambar) {
                    $jenis = @getimagesize($berkas->getRealPath())[2] ?? null;
                    if (! in_array($jenis, [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
                        $gagal($bukanGambar);
                    }
                },
                'max:'.self::TTD_MAKS_KB,
                'dimensions:max_width='.self::TTD_MAKS_PIKSEL.',max_height='.self::TTD_MAKS_PIKSEL],
        ], [
            'jenis_ttd.in' => 'Jenis tanda tangan tidak dikenal.',
            'ttd_file.required' => 'Pilih berkas gambar tanda tangan.',
            'ttd_file.file' => $bukanGambar,
            'ttd_file.mimes' => $bukanGambar,
            'ttd_file.mimetypes' => $bukanGambar,
            'ttd_file.max' => 'Ukuran gambar tanda tangan maksimal 1 MB.',
            'ttd_file.dimensions' => 'Ukuran gambar tanda tangan maksimal 2000 × 2000 piksel.',
        ]);

        $isi = match ($jenisTtd) {
            'upload_gambar' => (string) $request->file('ttd_file')->get(),
            'canvas' => $this->dekodeKanvas((string) $request->input('ttd_base64')),
            default => null,
        };
        if ($isi === null) {
            return null;
        }

        $info = @getimagesizefromstring($isi);
        $ekstensi = match ($info[2] ?? null) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => $jenisTtd === 'upload_gambar' ? 'jpg' : null,
            default => null,
        };
        $kebesaran = strlen($isi) > self::TTD_MAKS_KB * 1024
            || ($info[0] ?? 0) > self::TTD_MAKS_PIKSEL || ($info[1] ?? 0) > self::TTD_MAKS_PIKSEL;
        if (! $ekstensi || $kebesaran) {
            $kolom = $jenisTtd === 'canvas' ? 'ttd_base64' : 'ttd_file';
            throw ValidationException::withMessages([
                $kolom => $jenisTtd === 'canvas' ? 'Gambar tanda tangan dari kanvas tidak terbaca.' : $bukanGambar,
            ]);
        }

        return ['isi' => $isi, 'ekstensi' => $ekstensi];
    }

    /** Isi biner PNG dari data URL kanvas; string kosong bila tidak terbaca (ditolak pemanggil). */
    private function dekodeKanvas(string $dataUrl): string
    {
        if (! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            return '';
        }
        $biner = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);

        return $biner === false ? '' : $biner;
    }

    /**
     * Kode penerbit saat surat terbit. Surat baru selalu punya unit_penerbit_id; fallback di bawah
     * hanya untuk draf lama: unit departemen pembuat, lalu LDP-CORP. Keduanya dicatat di log.
     */
    private function kodePenerbitSaatTerbit(SuratKeluar $surat): string
    {
        if ($surat->unitPenerbit) {
            return $surat->unitPenerbit->kode;
        }

        $unit = UnitPenerbitSurat::defaultUntukUser($surat->pembuat);
        if ($unit) {
            Log::info("Penomoran surat: draf lama #{$surat->id} tanpa penerbit, memakai unit departemen pembuat {$unit->kode}.");
        } else {
            $unit = UnitPenerbitSurat::where('kode', PenomoranSuratService::PENERBIT_FALLBACK)->first();
            Log::warning("Penomoran surat: draf lama #{$surat->id} tanpa penerbit dan departemen pembuat tanpa unit, memakai fallback ".PenomoranSuratService::PENERBIT_FALLBACK.'.');
        }

        if ($unit) {
            $surat->unit_penerbit_id = $unit->id;
        }

        return $unit->kode ?? PenomoranSuratService::PENERBIT_FALLBACK;
    }

    /** Surat yang sudah terbit tidak boleh diedit, dihapus, atau diganti nomor/penerbitnya. */
    private function tolakBilaSudahTerbit(SuratKeluar $surat, string $pesan = 'Surat yang sudah terbit tidak dapat diubah.'): void
    {
        abort_if($surat->status === 'Terbit' || ! empty($surat->nomor_surat), 403, $pesan);
    }

    /** Edit, ubah, dan hapus draf hanya oleh pembuatnya selama berstatus Draft (Gate ubah-surat-keluar). */
    private function pastikanPembuatDraf(SuratKeluar $surat): void
    {
        abort_unless(Gate::allows('ubah-surat-keluar', $surat), 403, 'Hanya pembuat yang dapat mengubah atau menghapus draf surat ini.');
    }

    /**
     * Karyawan aktif untuk pilihan tujuan surat: hanya kolom yang dipakai form dan isian otomatis.
     *
     * @return Collection<int, Karyawan>
     */
    private function daftarKaryawanTujuan(): Collection
    {
        return Karyawan::query()
            ->select(['id', 'nama_lengkap', 'nik_internal', 'jabatan_id', 'departemen_id'])
            ->with(['jabatan:id,nama_jabatan', 'departemen:id,nama_departemen'])
            ->where('status_aktif', true)
            ->orderBy('nama_lengkap')
            ->get();
    }

    private function daftarUnitPenerbit()
    {
        return UnitPenerbitSurat::aktif()->orderBy('kode')->get(['id', 'kode', 'nama', 'departemen_id']);
    }

    private function aturanUnitPenerbit(): array
    {
        return ['required', Rule::exists('unit_penerbit_surats', 'id')->where('is_active', true)];
    }

    /**
     * Halaman publik dari QR di PDF. Hanya token QR (diterbitkan saat surat terbit) yang diterima;
     * uuid draf tidak. Data dikirim seminimal mungkin: tanpa isi surat, data karyawan tujuan,
     * akun penyetuju, maupun alasan pembatalan.
     */
    public function verifikasi(Request $request, string $token)
    {
        $surat = SuratKeluar::with(['template:id,nama_template', 'approvals.jabatan:id,nama_jabatan',
            'approvals.userAktual.karyawan.jabatan:id,nama_jabatan'])
            ->where('qr_code_token', $token)
            ->whereNotNull('nomor_surat')
            ->whereIn('status', ['Terbit', 'Batal'])
            ->first();

        $kerangka = $this->kerangkaHalamanPublik();

        // Satu halaman yang sama untuk token salah, uuid, maupun surat belum terbit:
        // pemindai tidak bisa membedakan surat yang ada dari yang tidak ada.
        if (! $surat) {
            return Inertia::render('Persuratan/VerifikasiTidakValid', $kerangka)
                ->toResponse($request)
                ->setStatusCode(404);
        }

        return Inertia::render('Persuratan/Verifikasi', $kerangka + [
            'surat' => [
                'nomor_surat' => $surat->nomor_surat,
                // Tabel surat belum punya kolom perihal; nama jenis surat dipakai sebagai perihal
                'perihal' => $surat->template?->nama_template,
                'tanggal_terbit' => $surat->tanggal_terbit,
                'status' => $surat->status,
            ],
            'penandatangan' => $surat->approvals
                ->where('status', 'Disetujui')
                ->map(fn (ApprovalSuratKeluar $a) => [
                    'label' => $a->label_ttd,
                    'nama' => $a->userAktual?->karyawan?->nama_lengkap ?? $a->userAktual?->name,
                    'jabatan' => $a->userAktual?->karyawan?->jabatan?->nama_jabatan ?? $a->jabatan?->nama_jabatan,
                    'waktu' => $a->waktu_approval,
                ])->values(),
        ]);
    }

    /**
     * Data kop dan waktu verifikasi untuk halaman publik (dipakai halaman sah maupun tidak valid).
     *
     * @return array{perusahaan: array{nama: ?string, slogan: ?string, logo: ?string}, diverifikasi_pada: string}
     */
    private function kerangkaHalamanPublik(): array
    {
        $layout = PengaturanSuratLayout::where('is_active', true)->first();
        $logo = $layout?->logo_header_path;

        return [
            'perusahaan' => [
                'nama' => $layout?->nama_perusahaan,
                'slogan' => $layout?->slogan,
                'logo' => $logo && Storage::disk('public')->exists($logo) ? Storage::disk('public')->url($logo) : null,
            ],
            'diverifikasi_pada' => now()->format('Y-m-d H:i:s'),
        ];
    }

    public function unduhPdf($id)
    {
        $surat = SuratKeluar::with(['template', 'karyawan.jabatan', 'approvals.jabatan', 'approvals.userAktual.karyawan.jabatan'])
            ->findOrFail($id);
        abort_unless(Gate::allows('lihat-surat-keluar', $surat), 403, 'Anda tidak berhak membuka surat ini.');

        $layout = PengaturanSuratLayout::where('is_active', true)->first();

        $nomorAman = str_replace(['/', '\\'], '_', $surat->nomor_surat ?? $surat->id);
        $filename = "Surat_{$nomorAman}.pdf";

        $pdf = Pdf::loadView('pdf.surat', [
            'surat' => $surat,
            'layout' => $layout,
            // Disaring saat dirender (termasuk isi lama); isi di DB, termasuk arsip surat terbit, tidak diubah
            'konten' => $this->saringHtml($surat->isi_surat_final ?? $surat->template->konten),
        ])->setPaper('a4', 'portrait');

        return $pdf->stream($filename);
    }

    private function saringHtml(?string $html): string
    {
        return app(SanitasiHtmlSurat::class)->saring($html);
    }

    private function audit(): AuditPersuratan
    {
        return app(AuditPersuratan::class);
    }

    /** Dipakai daftar surat untuk menampilkan tombol Setujui. */
    private function checkCanApprove($surat, $user)
    {
        if (! $user) {
            return false;
        }

        $approvalAktif = ApprovalSuratKeluar::where('surat_keluar_id', $surat->id)
            ->where('status', 'Menunggu')
            ->orderBy('urutan_langkah', 'asc')
            ->first();

        return $this->wewenangApproval($surat, $user, $approvalAktif)['boleh'];
    }

    /**
     * Aturan persetujuan (termasuk delegasi dan eskalasi) ada di OtorisasiApprovalSurat.
     *
     * @return array{boleh: bool, pesan: string, eskalasi: ?string}
     */
    private function wewenangApproval(SuratKeluar $surat, ?User $user, ?ApprovalSuratKeluar $langkah): array
    {
        return app(OtorisasiApprovalSurat::class)->periksa($surat, $user, $langkah);
    }
}
