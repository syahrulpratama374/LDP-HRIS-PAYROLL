<?php

namespace App\Http\Controllers;

use App\Models\ItTicket;
use App\Models\RiwayatItTicket;
use App\Models\User;
use App\Services\ItTicket\AuditItTicket;
use App\Services\ItTicket\LampiranItTicket;
use App\Services\ItTicket\PenangananItTicket;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ItTicketController extends Controller
{
    // [KARYAWAN] Menampilkan daftar tiket milik sendiri
    public function index(Request $request)
    {
        $user = $request->user();

        $tickets = ItTicket::where('user_id', $user->id)
            ->with(self::RELASI_RIWAYAT)
            ->orderBy('created_at', 'desc')->orderBy('id', 'desc')
            ->get();

        return Inertia::render('ItTicket/Index', [
            'tickets' => $tickets->map(fn (ItTicket $tiket) => [
                ...self::dataTiket($tiket),
                'boleh_batalkan' => $tiket->status === ItTicket::STATUS_PENDING,
            ]),
            'kategori' => ItTicket::KATEGORI,
        ]);
    }

    // [KARYAWAN] Menyimpan tiket keluhan baru
    public function store(Request $request, LampiranItTicket $lampiran, AuditItTicket $audit)
    {
        $request->validate([
            'judul' => 'required|string|max:150',
            'modul' => ['required', Rule::in(ItTicket::KATEGORI)],
            'prioritas' => ['required', Rule::in(ItTicket::PRIORITAS)],
            'deskripsi' => 'required|string|max:'.ItTicket::MAKS_DESKRIPSI,
            'file_lampiran' => LampiranItTicket::aturan(),
        ], [
            'modul.in' => 'Kategori tidak dikenal.',
            'deskripsi.max' => 'Deskripsi maksimal '.ItTicket::MAKS_DESKRIPSI.' karakter.',
            ...LampiranItTicket::pesan(),
        ]);

        $filePath = null;
        if ($request->hasFile('file_lampiran')) {
            try {
                $filePath = $lampiran->simpan($request->file('file_lampiran'));
            } catch (\Throwable $e) {
                report($e);

                return redirect()->back()->withInput()->with('error', LampiranItTicket::PESAN_GAGAL_SIMPAN);
            }
        }

        // Tiket, riwayat pertama, dan Audit Trail tersimpan bersama (H4); bila gagal, lampiran tidak ditinggal yatim
        try {
            $this->simpanTiket($request, $filePath, $audit);
        } catch (\Throwable $e) {
            $lampiran->hapus($filePath);

            throw $e;
        }

        return redirect()->route('ticket.index')->with('success', 'Tiket kendala berhasil dilaporkan ke tim operasional.');
    }

    private function simpanTiket(Request $request, ?string $filePath, AuditItTicket $audit): void
    {
        DB::transaction(function () use ($request, $filePath, $audit) {
            $ticket = ItTicket::create([
                'user_id' => $request->user()->id,
                'judul' => $request->judul,
                'modul' => $request->modul,
                'prioritas' => $request->prioritas,
                'deskripsi' => $request->deskripsi,
                'file_lampiran' => $filePath,
                'status' => ItTicket::STATUS_PENDING,
                'persentase_progress' => 0,
            ]);

            // Catat entri awal ke tabel riwayat_it_tickets
            RiwayatItTicket::create([
                'ticket_id' => $ticket->id,
                'user_id' => $request->user()->id,
                'status_baru' => ItTicket::STATUS_PENDING,
                'progress_sebelumnya' => 0,
                'progress_baru' => 0,
                'catatan' => 'Tiket kendala berhasil dibuat oleh pelapor.',
            ]);

            $audit->lapor($ticket);
        });
    }

    /** Lampiran tiket dari disk privat; hanya pelapor dan petugas IT (termasuk Admin). */
    public function lampiran(ItTicket $ticket, LampiranItTicket $lampiran)
    {
        abort_unless(Gate::allows('lihat-lampiran-it-ticket', $ticket), 403, 'Anda tidak berhak membuka lampiran tiket ini.');

        return $lampiran->respons($ticket);
    }

    // [ADMIN / TIM HC-GA] Menampilkan seluruh antrean tiket masuk
    public function adminIndex(Request $request)
    {
        abort_unless(
            Gate::allows('tangani-it-ticket'),
            403,
            'Akses Ditolak: Monitoring IT Ticket khusus Admin dan tim Human Capital (termasuk GA).'
        );

        $cari = trim((string) $request->query('cari', ''));
        $status = in_array($request->query('status'), ItTicket::DAFTAR_STATUS, true) ? $request->query('status') : '';
        $prioritas = in_array($request->query('prioritas'), ItTicket::PRIORITAS, true) ? $request->query('prioritas') : '';

        $paginasi = ItTicket::with([
            'user:id,name', 'user.karyawan:id,user_id,nama_lengkap,departemen_id', 'user.karyawan.departemen:id,nama_departemen',
            ...self::RELASI_RIWAYAT,
        ])
            ->when($cari !== '', function ($query) use ($cari) {
                // % dan _ dari masukan diperlakukan sebagai teks biasa (ESCAPE eksplisit: sama di MySQL dan SQLite)
                $kata = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $cari).'%';
                $mirip = fn ($q, string $kolom) => $q->whereRaw("{$kolom} LIKE ? ESCAPE '!'", [$kata]);
                $query->where(fn ($q) => $mirip($q, 'judul')
                    ->orWhereHas('user', fn ($u) => $mirip($u, 'name')
                        ->orWhereHas('karyawan', fn ($k) => $mirip($k, 'nama_lengkap'))));
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($prioritas !== '', fn ($query) => $query->where('prioritas', $prioritas))
            ->orderBy('created_at', 'desc')->orderBy('id', 'desc')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        $jumlah = ItTicket::selectRaw('status, COUNT(*) AS jumlah')->groupBy('status')->pluck('jumlah', 'status');

        return Inertia::render('ItTicket/AdminIndex', [
            'tickets' => $paginasi->getCollection()->map(fn (ItTicket $tiket) => [
                ...self::dataTiket($tiket),
                'boleh_tangani' => $tiket->bolehDitindaklanjutiOleh($request->user()),
                'pelapor' => [
                    'nama' => self::namaOrang($tiket->user),
                    'departemen' => $tiket->user?->karyawan?->departemen?->nama_departemen,
                ],
            ])->values(),
            // Metadata paginasi terpisah agar `tickets` tetap berupa daftar
            'paginasi' => collect($paginasi->toArray())->except('data'),
            'filters' => ['cari' => $cari, 'status' => $status, 'prioritas' => $prioritas],
            'ringkasan' => collect(ItTicket::DAFTAR_STATUS)->mapWithKeys(fn (string $s) => [$s => (int) ($jumlah[$s] ?? 0)]),
            'daftarStatus' => ItTicket::DAFTAR_STATUS,
            'daftarPrioritas' => ItTicket::PRIORITAS,
        ]);
    }

    // [ADMIN / TIM HC-GA] Memperbarui progress & status penanganan tiket (aturan di PenangananItTicket)
    public function update(Request $request, $id, PenangananItTicket $penanganan)
    {
        $user = $request->user();
        abort_unless(
            Gate::allows('tangani-it-ticket'),
            403,
            'Akses Ditolak: hanya Admin dan tim Human Capital (termasuk GA) yang dapat menangani tiket.'
        );

        $isian = $request->validate([
            'status' => 'required|string|max:30',
            'persentase_progress' => 'required|integer|min:0|max:100',
            'catatan' => 'nullable|string|max:500',
        ]);

        $ticket = ItTicket::findOrFail($id);
        abort_if($ticket->dilaporkanOleh($user), 403, 'Tiket yang Anda laporkan sendiri ditangani petugas lain.');

        try {
            $penanganan->perbarui($ticket, $user, $isian);
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Perkembangan tiket berhasil diperbarui.');
    }

    /** Pelapor membatalkan tiket miliknya selama masih Pending (SRS 21 K7). */
    public function batalkan(Request $request, ItTicket $ticket, PenangananItTicket $penanganan)
    {
        abort_unless($ticket->dilaporkanOleh($request->user()), 403, 'Hanya pelapor yang dapat membatalkan tiket ini.');
        $data = $request->validate(['alasan' => 'nullable|string|max:500']);

        try {
            $penanganan->batalkan($ticket, $request->user(), $data['alasan'] ?? null);
        } catch (DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Tiket dibatalkan.');
    }

    private const PER_HALAMAN = 15;

    /** Relasi riwayat + nama petugas (hanya kolom yang ditampilkan). */
    private const RELASI_RIWAYAT = ['riwayats.user:id,name', 'riwayats.user.karyawan:id,user_id,nama_lengkap'];

    /**
     * Data tiket yang dikirim ke halaman: hanya yang ditampilkan (SRS 21 T4).
     *
     * @return array<string, mixed>
     */
    private static function dataTiket(ItTicket $tiket): array
    {
        return [
            ...$tiket->only(['id', 'judul', 'modul', 'prioritas', 'deskripsi', 'status', 'persentase_progress', 'created_at', 'ada_lampiran']),
            'riwayats' => $tiket->riwayats->map(fn (RiwayatItTicket $riwayat) => [
                ...$riwayat->only(['id', 'status_sebelumnya', 'status_baru', 'progress_sebelumnya', 'progress_baru', 'catatan', 'created_at']),
                'petugas' => self::namaOrang($riwayat->user),
            ])->values(),
        ];
    }

    /** Nama karyawan bila ada, selain itu nama akun (mis. Admin tanpa data karyawan). */
    private static function namaOrang(?User $user): ?string
    {
        return $user?->karyawan?->nama_lengkap ?? $user?->name;
    }
}
