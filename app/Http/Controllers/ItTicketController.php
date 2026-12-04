<?php

namespace App\Http\Controllers;

use App\Models\ItTicket;
use App\Models\RiwayatItTicket;
use App\Models\User;
use App\Services\ItTicket\LampiranItTicket;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
            'tickets' => $tickets->map(fn (ItTicket $tiket) => self::dataTiket($tiket)),
        ]);
    }

    // [KARYAWAN] Menyimpan tiket keluhan baru
    public function store(Request $request, LampiranItTicket $lampiran)
    {
        $request->validate([
            'judul' => 'required|string|max:150',
            'modul' => 'required|string|max:100',
            'prioritas' => 'required|in:Rendah,Sedang,Tinggi,Darurat',
            'deskripsi' => 'required|string',
            'file_lampiran' => LampiranItTicket::aturan(),
        ], LampiranItTicket::pesan());

        $filePath = null;
        if ($request->hasFile('file_lampiran')) {
            try {
                $filePath = $lampiran->simpan($request->file('file_lampiran'));
            } catch (\Throwable $e) {
                report($e);

                return redirect()->back()->withInput()->with('error', LampiranItTicket::PESAN_GAGAL_SIMPAN);
            }
        }

        $ticket = ItTicket::create([
            'user_id' => $request->user()->id,
            'judul' => $request->judul,
            'modul' => $request->modul,
            'prioritas' => $request->prioritas,
            'deskripsi' => $request->deskripsi,
            'file_lampiran' => $filePath,
            'status' => 'Pending',
            'persentase_progress' => 0,
        ]);

        // Catat entri awal ke tabel riwayat_it_tickets
        RiwayatItTicket::create([
            'ticket_id' => $ticket->id,
            'user_id' => $request->user()->id,
            'progress_sebelumnya' => 0,
            'progress_baru' => 0,
            'catatan' => 'Tiket kendala berhasil dibuat oleh pelapor.',
        ]);

        return redirect()->route('ticket.index')->with('success', 'Tiket kendala berhasil dilaporkan ke tim operasional.');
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

        $tickets = ItTicket::with([
            'user:id,name', 'user.karyawan:id,user_id,nama_lengkap,departemen_id', 'user.karyawan.departemen:id,nama_departemen',
            ...self::RELASI_RIWAYAT,
        ])
            ->orderBy('created_at', 'desc')->orderBy('id', 'desc')
            ->get();

        return Inertia::render('ItTicket/AdminIndex', [
            'tickets' => $tickets->map(fn (ItTicket $tiket) => [
                ...self::dataTiket($tiket),
                'pelapor' => [
                    'nama' => self::namaOrang($tiket->user),
                    'departemen' => $tiket->user?->karyawan?->departemen?->nama_departemen,
                ],
            ]),
        ]);
    }

    // [ADMIN / TIM HC-GA] Memperbarui progress & status penanganan tiket
    public function update(Request $request, $id)
    {
        $user = $request->user();
        abort_unless(
            Gate::allows('tangani-it-ticket'),
            403,
            'Akses Ditolak: hanya Admin dan tim Human Capital (termasuk GA) yang dapat menangani tiket.'
        );

        $request->validate([
            'status' => 'required|in:Pending,Diproses,Selesai,Ditolak',
            'persentase_progress' => 'required|integer|min:0|max:100',
            'catatan' => 'required|string|max:500',
        ]);

        $ticket = ItTicket::findOrFail($id);
        $progressLama = $ticket->persentase_progress;

        $ticket->update([
            'status' => $request->status,
            'persentase_progress' => $request->persentase_progress,
        ]);

        // Catat audit trail perbaikan
        RiwayatItTicket::create([
            'ticket_id' => $ticket->id,
            'user_id' => $user->id,
            'progress_sebelumnya' => $progressLama,
            'progress_baru' => $request->persentase_progress,
            'catatan' => $request->catatan,
        ]);

        return redirect()->back()->with('success', 'Perkembangan tiket berhasil diperbarui.');
    }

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
                ...$riwayat->only(['id', 'progress_sebelumnya', 'progress_baru', 'catatan', 'created_at']),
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
