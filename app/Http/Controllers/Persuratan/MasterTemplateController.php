<?php

namespace App\Http\Controllers\Persuratan;

use App\Http\Controllers\Controller;
use App\Models\Jabatan;
use App\Models\MasterTemplateSurat;
use App\Models\RuteApprovalTemplate;
use App\Services\AuditPersuratan;
use App\Services\SanitasiHtmlSurat;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class MasterTemplateController extends Controller
{
    public function index()
    {
        $penyaring = app(SanitasiHtmlSurat::class);
        // Konten lama di DB disaring saat dikirim ke halaman; DB tidak diubah
        $templates = MasterTemplateSurat::with(['ruteApprovals.jabatan', 'ruteApprovals.role'])->latest()->get()
            ->each(fn (MasterTemplateSurat $t) => $t->konten = $penyaring->saring($t->konten));

        // Ambil semua jabatan dan urutkan berdasarkan ID
        $jabatans = Jabatan::orderBy('id', 'asc')->get();

        return Inertia::render('Persuratan/Template/Index', [
            'templates' => $templates,
            'jabatans' => $jabatans,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'nama_template' => 'required|string|max:255',
            // Segmen ke-2 nomor surat: tanpa '/' agar format nomor tidak rusak. Penerbit dipilih per surat.
            'kode_surat' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9-]+$/'],
            ...$this->aturanIsiDanRute(),
        ], [
            'kode_surat.regex' => 'Kode surat hanya boleh berisi huruf, angka, dan tanda hubung (-).',
            ...self::PESAN_RUTE,
        ]);

        DB::transaction(function () use ($request) {
            $template = MasterTemplateSurat::create([
                'nama_template' => $request->nama_template,
                'kode_surat' => strtoupper(trim($request->kode_surat)),
                'konten' => app(SanitasiHtmlSurat::class)->saring($request->konten),
                'gaya_kepala' => $request->gaya_kepala ?: MasterTemplateSurat::GAYA_BLOK_NOMOR,
                'is_active' => true,
            ]);
            $this->simpanRute($template, $request->rute_approvals);

            $audit = app(AuditPersuratan::class);
            $audit->catat(AuditPersuratan::MODUL_TEMPLATE, "Tambah Template Surat {$template->kode_surat} ({$template->nama_template})", null,
                $this->keadaanTemplate($template, $audit));
        });

        return redirect()->back()->with('success', 'Master Template dan Rute Approval berhasil dibuat.');
    }

    /**
     * Ubah nama, konten, gaya kepala, dan rute. Kode surat tidak diubah (bagian nomor surat yang sudah terbit).
     * Rute baru hanya berlaku untuk surat yang dibuat sesudahnya; draf yang ada tetap memakai langkahnya.
     */
    public function update(Request $request, $id)
    {
        $template = MasterTemplateSurat::with('ruteApprovals')->findOrFail($id);
        if ($template->ruteApprovals->contains(fn (RuteApprovalTemplate $r) => $r->berbasisRole())) {
            return redirect()->back()->with('error', "Template {$template->kode_surat} memakai rute berbasis role dan dikelola modulnya sendiri; tidak dapat diubah di sini.");
        }

        $request->validate([
            'nama_template' => 'required|string|max:255',
            ...$this->aturanIsiDanRute(),
        ], self::PESAN_RUTE);

        DB::transaction(function () use ($request, $template) {
            $audit = app(AuditPersuratan::class);
            $sebelum = $this->keadaanTemplate($template, $audit);

            $template->update([
                'nama_template' => $request->nama_template,
                'konten' => app(SanitasiHtmlSurat::class)->saring($request->konten),
                'gaya_kepala' => $request->gaya_kepala ?: $template->gaya_kepala,
            ]);
            $template->ruteApprovals()->delete();
            $this->simpanRute($template, $request->rute_approvals);

            [$lama, $baru] = $audit->selisih($sebelum, $this->keadaanTemplate($template, $audit));
            $audit->catat(AuditPersuratan::MODUL_TEMPLATE, "Ubah Template Surat {$template->kode_surat} ({$template->nama_template})", $lama, $baru);
        });

        return redirect()->back()->with('success', "Template {$template->kode_surat} berhasil diperbarui. Rute baru berlaku untuk surat yang dibuat setelah ini.");
    }

    /** Aktifkan/nonaktifkan template. Template nonaktif tidak bisa dipilih di Buat Surat; surat yang ada tidak berubah. */
    public function ubahStatus($id)
    {
        $template = MasterTemplateSurat::findOrFail($id);
        $template->update(['is_active' => ! $template->is_active]);

        $aksi = $template->is_active ? 'Aktifkan' : 'Nonaktifkan';
        app(AuditPersuratan::class)->catat(AuditPersuratan::MODUL_TEMPLATE,
            "{$aksi} Template Surat {$template->kode_surat} ({$template->nama_template})",
            ['is_active' => ! $template->is_active], ['is_active' => $template->is_active]);

        return redirect()->back()->with('success', "Template {$template->kode_surat} ".($template->is_active ? 'diaktifkan.' : 'dinonaktifkan.'));
    }

    /** @var array<string, string> */
    private const PESAN_RUTE = [
        'rute_approvals.required' => 'Template wajib punya minimal satu langkah persetujuan.',
        'rute_approvals.min' => 'Template wajib punya minimal satu langkah persetujuan.',
        'rute_approvals.*.urutan.distinct' => 'Urutan langkah persetujuan tidak boleh ganda.',
        'rute_approvals.*.jabatan_id.required' => 'Pilih jabatan penyetuju.',
        'rute_approvals.*.label_ttd.required' => 'Isi label tanda tangan.',
    ];

    /**
     * Aturan konten, gaya kepala, dan rute (minimal satu langkah; tidak ada jalur terbit tanpa persetujuan).
     *
     * @return array<string, mixed>
     */
    private function aturanIsiDanRute(): array
    {
        return [
            'konten' => 'required|string',
            'gaya_kepala' => ['nullable', Rule::in(MasterTemplateSurat::GAYA_KEPALA)],
            'rute_approvals' => 'required|array|min:1',
            'rute_approvals.*.urutan' => 'required|integer|min:1|distinct',
            'rute_approvals.*.jabatan_id' => 'required|exists:jabatans,id',
            'rute_approvals.*.label_ttd' => 'required|string|max:255',
        ];
    }

    /** @param  array<int, array{urutan: int|string, jabatan_id: int|string, label_ttd: string}>  $rute */
    private function simpanRute(MasterTemplateSurat $template, array $rute): void
    {
        foreach ($rute as $langkah) {
            RuteApprovalTemplate::create([
                'template_id' => $template->id,
                'urutan_langkah' => $langkah['urutan'],
                'jabatan_id' => $langkah['jabatan_id'],
                'label_ttd' => $langkah['label_ttd'],
            ]);
        }
    }

    /**
     * Keadaan template untuk Audit Trail: konten hanya panjang + sidik, rute memakai kode jabatan.
     *
     * @return array<string, mixed>
     */
    private function keadaanTemplate(MasterTemplateSurat $template, AuditPersuratan $audit): array
    {
        $rute = $template->ruteApprovals()->with('jabatan:id,kode_jabatan')->orderBy('urutan_langkah')->get();

        return [
            'template_id' => $template->id,
            'nama_template' => $template->nama_template,
            'kode_surat' => $template->kode_surat,
            'gaya_kepala' => $template->gaya_kepala,
            'is_active' => (bool) $template->is_active,
            'konten' => $audit->sidikIsi($template->konten),
            'rute' => $rute->map(fn (RuteApprovalTemplate $r) => [
                'urutan' => (int) $r->urutan_langkah,
                'jabatan' => $r->jabatan?->kode_jabatan,
                'label_ttd' => $r->label_ttd,
            ])->all(),
        ];
    }
}
