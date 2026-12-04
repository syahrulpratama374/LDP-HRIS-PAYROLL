/** Warna per status tiket IT (Pending, Diproses, Selesai, Ditolak, Dibatalkan). */
export const GAYA_STATUS = {
    Pending: "bg-amber-50 text-amber-700 border-amber-200",
    Diproses: "bg-indigo-50 text-indigo-700 border-indigo-200",
    Selesai: "bg-emerald-50 text-emerald-700 border-emerald-200",
    Ditolak: "bg-rose-50 text-rose-700 border-rose-200",
    Dibatalkan: "bg-slate-100 text-slate-600 border-slate-200",
};

/** Warna bilah progres sesuai status. */
export const WARNA_BILAH = {
    Selesai: "bg-emerald-500",
    Ditolak: "bg-rose-400",
    Dibatalkan: "bg-slate-400",
};

export default function LencanaStatus({ status, className = "" }) {
    return (
        <span
            className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide ${
                GAYA_STATUS[status] ?? GAYA_STATUS.Dibatalkan
            } ${className}`}
        >
            {status}
        </span>
    );
}

/** Bilah progres + angka persen. */
export function BilahProgres({ status, persen }) {
    return (
        <div>
            <div className="mb-1 flex items-center justify-between text-xs">
                <LencanaStatus status={status} />
                <span className="font-bold text-[#431D6D]">{persen}%</span>
            </div>
            <div className="h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                <div
                    className={`h-full rounded-full ${WARNA_BILAH[status] ?? "bg-[#431D6D]"}`}
                    style={{ width: `${persen}%` }}
                />
            </div>
        </div>
    );
}
