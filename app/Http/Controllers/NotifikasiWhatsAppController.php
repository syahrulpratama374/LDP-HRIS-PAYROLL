<?php

namespace App\Http\Controllers;

use App\Models\AuditTrail;
use App\Models\WhatsappLog;
use App\Services\WhatsApp\NomorWhatsApp;
use App\Services\WhatsApp\TemplatePesan;
use App\Services\WhatsApp\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman Admin "Notifikasi WhatsApp": status konfigurasi (tanpa token), riwayat, pesan uji.
 */
class NotifikasiWhatsAppController extends Controller
{
    private const PILIHAN_PER_HALAMAN = [20, 50, 100];

    public function __construct(private WhatsApp $whatsApp) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));
        $status = in_array($request->query('status'), WhatsappLog::DAFTAR_STATUS, true) ? $request->query('status') : null;
        $template = filled($request->query('template')) ? (string) $request->query('template') : null;
        $dari = $this->tanggal($request->query('dari'));
        $sampai = $this->tanggal($request->query('sampai'));
        $perPage = in_array((int) $request->query('per_page'), self::PILIHAN_PER_HALAMAN, true)
            ? (int) $request->query('per_page')
            : self::PILIHAN_PER_HALAMAN[0];

        $logs = WhatsappLog::with('karyawan:id,nama_lengkap')
            ->when($search !== '', function ($query) use ($search) {
                $kata = '%'.addcslashes($search, '\\%_').'%';
                $query->where(function ($q) use ($kata) {
                    $q->where('nomor_tersamar', 'like', $kata)
                        ->orWhereHas('karyawan', fn ($k) => $k->withTrashed()->where('nama_lengkap', 'like', $kata));
                });
            })
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($template !== null, fn ($query) => $query->where('template', $template))
            ->when($dari !== null, fn ($query) => $query->where('created_at', '>=', $dari->startOfDay()))
            ->when($sampai !== null, fn ($query) => $query->where('created_at', '<=', $sampai->endOfDay()))
            ->latest()
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (WhatsappLog $log): array => [
                'id' => $log->id,
                'dibuat_pada' => $log->created_at?->toIso8601String(),
                'dikirim_pada' => $log->dikirim_pada?->toIso8601String(),
                'karyawan' => $log->karyawan?->nama_lengkap,
                'nomor_tersamar' => $log->nomor_tersamar,
                'template' => $log->template,
                'judul_template' => TemplatePesan::DAFTAR[$log->template]['judul'] ?? $log->template,
                'isi_pesan' => $log->isi_pesan,
                'driver' => $log->driver,
                'mode_uji' => $log->mode_uji,
                'status' => $log->status,
                'percobaan' => $log->percobaan,
                'respons_ringkas' => $log->respons_ringkas,
            ]);

        $pilihanTemplate = collect(TemplatePesan::pilihan())
            ->union(WhatsappLog::distinct()->orderBy('template')->pluck('template')->mapWithKeys(fn ($t) => [$t => $t]))
            ->map(fn ($judul, $kunci) => ['value' => $kunci, 'label' => $judul])
            ->values();

        return Inertia::render('Admin/NotifikasiWhatsApp/Index', [
            'konfigurasi' => $this->konfigurasi(),
            'ringkasan' => WhatsappLog::selectRaw('status, COUNT(*) as jumlah')->groupBy('status')->pluck('jumlah', 'status'),
            'logs' => $logs,
            'filters' => [
                'search' => $search,
                'status' => $status ?? '',
                'template' => $template ?? '',
                'dari' => $dari?->toDateString() ?? '',
                'sampai' => $sampai?->toDateString() ?? '',
                'per_page' => $perPage,
            ],
            'pilihanPerHalaman' => self::PILIHAN_PER_HALAMAN,
            'pilihanStatus' => WhatsappLog::DAFTAR_STATUS,
            'pilihanTemplate' => $pilihanTemplate,
        ]);
    }

    /** Kirim template uji_coba ke WA_TEST_RECIPIENT (lewat aturan dan antrean yang sama). */
    public function kirimUji(Request $request): RedirectResponse
    {
        $log = $this->whatsApp->antrekan(config('whatsapp.test_recipient'), 'uji_coba', [
            'aplikasi' => config('app.name'),
            'waktu' => now()->translatedFormat('d F Y H:i'),
        ]);

        AuditTrail::create([
            'user_id' => $request->user()->id,
            'modul' => 'Notifikasi WhatsApp',
            'aksi' => "Kirim pesan uji #{$log->id} ({$log->status})",
            'data_lama' => null,
            'data_baru' => json_encode(['log_id' => $log->id, 'status' => $log->status, 'tujuan' => $log->nomor_tersamar]),
            'waktu' => now(),
        ]);

        return match ($log->status) {
            WhatsappLog::STATUS_TERKIRIM => back()->with('success', "Pesan uji #{$log->id} terkirim (driver {$log->driver})."),
            WhatsappLog::STATUS_ANTRI => back()->with('success', "Pesan uji #{$log->id} masuk antrean dan akan dikirim oleh worker queue."),
            default => back()->with('error', "Pesan uji #{$log->id} {$log->status}: {$log->respons_ringkas}"),
        };
    }

    /**
     * Status konfigurasi untuk ditampilkan. Token dan nomor lengkap TIDAK pernah dikirim.
     *
     * @return array<string, mixed>
     */
    private function konfigurasi(): array
    {
        $nomorUji = config('whatsapp.test_recipient');

        return [
            'aktif' => (bool) config('whatsapp.enabled'),
            'driver' => $this->whatsApp->namaDriver(),
            'lingkungan' => app()->environment(),
            'mode_uji' => $this->whatsApp->modeUji(),
            'token_terisi' => filled(config('whatsapp.fonnte.token')),
            'tujuan_uji' => NomorWhatsApp::samarkan($nomorUji),
            'tujuan_uji_valid' => $this->whatsApp->nomorUji() !== null,
            'queue' => config('queue.default'),
            'retensi_hari' => (int) config('whatsapp.retensi_hari'),
        ];
    }

    private function tanggal(mixed $nilai): ?Carbon
    {
        if (! is_string($nilai) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $nilai);
        } catch (\Throwable) {
            return null;
        }
    }
}
