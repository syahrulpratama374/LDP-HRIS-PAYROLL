import LencanaStatus from "@/Components/ItTicket/LencanaStatus";

const formatWaktu = (iso) =>
    new Date(iso).toLocaleString("id-ID", {
        day: "numeric",
        month: "short",
        year: "numeric",
        hour: "2-digit",
        minute: "2-digit",
    });

/**
 * Riwayat penanganan tiket (terbaru di atas): waktu, petugas/pelapor, perubahan status, progres, catatan.
 * Riwayat lama (sebelum kolom status ada) tidak punya status, jadi hanya progres yang tampil.
 */
export default function TimelineRiwayat({ riwayats = [] }) {
    if (riwayats.length === 0) {
        return <p className="text-sm text-slate-500">Belum ada riwayat penanganan.</p>;
    }

    return (
        <ol className="relative ml-2 border-l-2 border-[#E9DDF4] pl-4">
            {riwayats.map((r) => {
                const statusBerubah = r.status_baru && r.status_baru !== r.status_sebelumnya;
                const progresBerubah = r.progress_sebelumnya !== r.progress_baru;

                return (
                    <li key={r.id} className="relative mb-5 last:mb-0">
                        <span className="absolute -left-[23px] top-1 h-3 w-3 rounded-full border-2 border-white bg-[#431D6D]" />
                        <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                            <span className="font-semibold text-slate-700">{formatWaktu(r.created_at)}</span>
                            {r.petugas && <span className="text-slate-500">· {r.petugas}</span>}
                        </div>
                        <div className="mt-1 flex flex-wrap items-center gap-1.5">
                            {statusBerubah && (
                                <>
                                    {r.status_sebelumnya && (
                                        <>
                                            <LencanaStatus status={r.status_sebelumnya} />
                                            <span className="text-xs text-slate-400">→</span>
                                        </>
                                    )}
                                    <LencanaStatus status={r.status_baru} />
                                </>
                            )}
                            {(progresBerubah || !statusBerubah) && (
                                <span className="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600">
                                    Progres {r.progress_sebelumnya ?? 0}% → {r.progress_baru ?? 0}%
                                </span>
                            )}
                        </div>
                        {r.catatan && (
                            <p className="mt-1.5 whitespace-pre-line break-words rounded-lg border border-slate-100 bg-white p-2 text-sm text-slate-700">
                                {r.catatan}
                            </p>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}
