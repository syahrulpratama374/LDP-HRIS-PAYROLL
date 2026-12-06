import { Head } from "@inertiajs/react";
import { Clock, ShieldCheck } from "lucide-react";

const BULAN = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember",
];

/**
 * Format "YYYY-MM-DD[ HH:MM[:SS]]" (sudah WIB dari server) tanpa objek Date,
 * agar zona waktu perangkat pemindai tidak menggeser tanggal/jam.
 */
export function formatWaktuWib(nilai, denganJam = true) {
    const cocok = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2}))?/.exec(nilai ?? "");
    if (!cocok) {
        return "-";
    }
    const [, tahun, bulan, hari, jam, menit] = cocok;
    const tanggal = `${Number(hari)} ${BULAN[Number(bulan) - 1]} ${tahun}`;

    return denganJam && jam ? `${tanggal}, ${jam}.${menit} WIB` : tanggal;
}

/**
 * Kerangka halaman publik verifikasi (surat, aset): bilah LDP HRIS, kop perusahaan, waktu verifikasi.
 * labelBilah dan labelKaki bawaan untuk surat; halaman aset memberi label sendiri.
 */
export default function KerangkaVerifikasiPublik({
    judulTab,
    perusahaan,
    diverifikasiPada,
    labelBilah = "Verifikasi Dokumen",
    labelKaki = "E-Persuratan",
    children,
}) {
    const namaPerusahaan = perusahaan?.nama || "PT. LINTAS DATA PRIMA";

    return (
        <div className="min-h-screen bg-[#F8F9FA] font-sans text-gray-700">
            <Head title={judulTab} />

            <header className="bg-[#2A164E]">
                <div className="mx-auto flex h-14 max-w-2xl items-center justify-between px-4">
                    <span className="text-lg font-bold tracking-wider text-white">
                        LDP <span className="text-[#F3B817]">HRIS</span>
                    </span>
                    <span className="inline-flex items-center gap-1.5 text-xs font-medium text-white/70">
                        <ShieldCheck className="h-4 w-4 text-[#F3B817]" />
                        {labelBilah}
                    </span>
                </div>
            </header>

            <main className="mx-auto max-w-2xl px-4 py-6 sm:py-10">
                <div className="overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
                    <div className="h-1 bg-[#F3B817]" />

                    <div className="border-b border-gray-100 px-5 py-5 text-center sm:px-8">
                        {perusahaan?.logo ? (
                            <img
                                src={perusahaan.logo}
                                alt={namaPerusahaan}
                                className="mx-auto max-h-14 w-auto max-w-full object-contain"
                            />
                        ) : (
                            <p className="text-base font-bold uppercase tracking-wide text-[#2A164E]">
                                {namaPerusahaan}
                            </p>
                        )}
                        {perusahaan?.slogan && (
                            <p className="mt-1 text-xs text-gray-500">{perusahaan.slogan}</p>
                        )}
                    </div>

                    <div className="px-5 py-6 sm:px-8">{children}</div>

                    <div className="flex items-center justify-center gap-2 border-t border-gray-100 bg-gray-50 px-5 py-3 text-xs text-gray-500">
                        <Clock className="h-3.5 w-3.5 shrink-0" />
                        <span>Diverifikasi pada {formatWaktuWib(diverifikasiPada)}</span>
                    </div>
                </div>

                <p className="mt-6 text-center text-[11px] text-gray-400">
                    {labelKaki} {namaPerusahaan} · LDP HRIS
                </p>
            </main>
        </div>
    );
}
