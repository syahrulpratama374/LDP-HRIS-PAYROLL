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
            'konten' => 'required|string',
            'gaya_kepala' => ['nullable', Rule::in(MasterTemplateSurat::GAYA_KEPALA)],

            'rute_approvals' => 'nullable|array',
            'rute_approvals.*.urutan' => 'required|integer',
            'rute_approvals.*.jabatan_id' => 'required|exists:jabatans,id',
            'rute_approvals.*.label_ttd' => 'required|string|max:255',
        ], [
            'kode_surat.regex' => 'Kode surat hanya boleh berisi huruf, angka, dan tanda hubung (-).',
        ]);

        DB::transaction(fn () => $this->simpanTemplateBaru($request));

        return redirect()->back()->with('success', 'Master Template dan Rute Approval berhasil dibuat.');
    }

    private function simpanTemplateBaru(Request $request): void
    {
        $template = MasterTemplateSurat::create([
            'nama_template' => $request->nama_template,
            'kode_surat' => strtoupper(trim($request->kode_surat)),
            'konten' => app(SanitasiHtmlSurat::class)->saring($request->konten),
            'gaya_kepala' => $request->gaya_kepala ?: MasterTemplateSurat::GAYA_BLOK_NOMOR,
            'is_active' => true,
        ]);

        if ($request->has('rute_approvals')) {
            foreach ($request->rute_approvals as $rute) {
                RuteApprovalTemplate::create([
                    'template_id' => $template->id,
                    'urutan_langkah' => $rute['urutan'],
                    'jabatan_id' => $rute['jabatan_id'],
                    'label_ttd' => $rute['label_ttd'],
                ]);
            }
        }

        $audit = app(AuditPersuratan::class);
        $audit->catat(AuditPersuratan::MODUL_TEMPLATE, "Tambah Template Surat {$template->kode_surat} ({$template->nama_template})", null,
            $this->keadaanTemplate($template, $audit));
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
