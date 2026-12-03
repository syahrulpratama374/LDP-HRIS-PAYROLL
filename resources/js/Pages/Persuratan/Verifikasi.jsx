import KerangkaVerifikasiPublik, {
    formatWaktuWib,
} from "@/Components/Persuratan/KerangkaVerifikasiPublik";
import { BadgeCheck, CircleX, Info, PenLine } from "lucide-react";

function Butir({ label, children }) {
    return (
        <div>
            <dt className="text-[11px] font-semibold uppercase tracking-wider text-gray-400">
                {label}
            </dt>
            <dd className="mt-1 text-sm font-semibold text-[#2A164E]">{children}</dd>
        </div>
    );
}

export default function Verifikasi({ surat, penandatangan, perusahaan, diverifikasi_pada }) {
    const sah = surat.status === "Terbit";
    const Ikon = sah ? BadgeCheck : CircleX;

    return (
        <KerangkaVerifikasiPublik
            judulTab={`Verifikasi Surat ${surat.nomor_surat}`}
            perusahaan={perusahaan}
            diverifikasiPada={diverifikasi_pada}
        >
            <div className="flex flex-col items-center gap-3 text-center">
                <div
                    className={`flex h-14 w-14 items-center justify-center rounded-2xl ${sah ? "bg-emerald-50 text-emerald-600" : "bg-red-50 text-red-600"}`}
                >
                    <Ikon className="h-8 w-8" strokeWidth={1.75} />
                </div>
                <span
                    className={`inline-flex items-center rounded-full px-3 py-1 text-xs font-bold tracking-wider ${sah ? "bg-emerald-100 text-emerald-800" : "bg-red-100 text-red-800"}`}
                >
                    {sah ? "SAH / TERBIT" : "DIBATALKAN"}
                </span>
                <h1 className="text-lg font-bold text-[#2A164E] sm:text-xl">
                    Hasil Verifikasi Surat
                </h1>
                <p className="max-w-md text-sm text-gray-500">
                    {sah
                        ? "Surat ini tercatat resmi terbit di sistem E-Persuratan."
                        : "Surat ini pernah terbit, tetapi telah dibatalkan dan tidak berlaku lagi."}
                </p>
            </div>

            <dl className="mt-6 grid grid-cols-1 gap-4 rounded-xl border border-gray-200 bg-gray-50 p-4 sm:grid-cols-2">
                <Butir label="Nomor Surat">
                    <span className="break-all font-mono">{surat.nomor_surat}</span>
                </Butir>
                <Butir label="Perihal">{surat.perihal || "-"}</Butir>
                <Butir label="Tanggal Terbit">
                    {formatWaktuWib(surat.tanggal_terbit, false)}
                </Butir>
                <Butir label="Status">
                    <span className={sah ? "text-emerald-700" : "text-red-700"}>
                        {sah ? "Sah / Terbit" : "Dibatalkan"}
                    </span>
                </Butir>
            </dl>

            <h2 className="mt-6 text-xs font-bold uppercase tracking-wider text-[#2A164E]">
                Pejabat Penandatangan
            </h2>
            <ul className="mt-3 space-y-2">
                {penandatangan.length > 0 ? (
                    penandatangan.map((ttd, i) => (
                        <li
                            key={i}
                            className="flex items-start gap-3 rounded-xl border border-gray-200 p-3"
                        >
                            <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#2A164E]/5 text-[#2A164E]">
                                <PenLine className="h-4 w-4" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs text-gray-500">{ttd.label}</p>
                                <p className="text-sm font-semibold text-[#2A164E]">
                                    {ttd.nama || "-"}
                                </p>
                                <p className="text-xs text-gray-500">{ttd.jabatan}</p>
                                <p className="mt-1 text-[11px] text-gray-400">
                                    Disetujui {formatWaktuWib(ttd.waktu)}
                                </p>
                            </div>
                        </li>
                    ))
                ) : (
                    <li className="text-xs italic text-gray-400">
                        Tidak ada data penandatangan.
                    </li>
                )}
            </ul>

            <div className="mt-6 flex gap-2 rounded-xl border border-[#F3B817]/40 bg-[#F3B817]/10 px-4 py-3 text-xs text-gray-700">
                <Info className="mt-0.5 h-4 w-4 shrink-0 text-[#2A164E]" />
                <p>
                    Cocokkan nomor dan penandatangan dengan dokumen yang Anda
                    terima. Isi surat tidak ditampilkan di halaman ini.
                </p>
            </div>
        </KerangkaVerifikasiPublik>
    );
}
