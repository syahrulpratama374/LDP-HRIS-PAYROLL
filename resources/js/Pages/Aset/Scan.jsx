import KerangkaVerifikasiPublik from "@/Components/Persuratan/KerangkaVerifikasiPublik";
import { Building2, Info, PackageCheck, UserRound, Warehouse } from "lucide-react";

/** Warna lencana per status aset. */
const GAYA_STATUS = {
    Tersedia: "bg-emerald-100 text-emerald-800",
    Dipakai: "bg-[#2A164E]/10 text-[#2A164E]",
    Maintenance: "bg-amber-100 text-amber-800",
    Rusak: "bg-red-100 text-red-800",
};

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

/**
 * Halaman publik hasil pindai QR aset. Tamu hanya melihat data umum dan departemen pemegang;
 * nama pemegang dikirim server hanya bila pemindai sudah login (kunci `pemegang` ada).
 */
export default function Scan({ aset, perusahaan, diverifikasi_pada }) {
    const namaPerusahaan = perusahaan?.nama || "PT. LINTAS DATA PRIMA";
    const login = Object.prototype.hasOwnProperty.call(aset, "pemegang");

    return (
        <KerangkaVerifikasiPublik
            judulTab={`Aset ${aset.kode_aset}`}
            perusahaan={perusahaan}
            diverifikasiPada={diverifikasi_pada}
            labelBilah="Verifikasi Aset"
            labelKaki="Inventaris Aset"
        >
            <div className="flex flex-col items-center gap-3 text-center">
                <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-600">
                    <PackageCheck className="h-8 w-8" strokeWidth={1.75} />
                </div>
                <span className="inline-flex items-center rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold tracking-wider text-emerald-800">
                    ASET TERDAFTAR
                </span>
                <h1 className="break-all font-mono text-xl font-bold text-[#2A164E] sm:text-2xl">
                    {aset.kode_aset}
                </h1>
                <p className="max-w-md text-sm text-gray-500">
                    Aset ini tercatat dalam inventaris {namaPerusahaan}.
                </p>
            </div>

            <dl className="mt-6 grid grid-cols-1 gap-4 rounded-xl border border-gray-200 bg-gray-50 p-4 sm:grid-cols-2">
                <div className="sm:col-span-2">
                    <Butir label="Nama Aset">{aset.nama_aset}</Butir>
                </div>
                <Butir label="Kategori">{aset.kategori}</Butir>
                <Butir label="Status">
                    <span
                        className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-bold ${GAYA_STATUS[aset.status] ?? "bg-gray-100 text-gray-700"}`}
                    >
                        {aset.status}
                    </span>
                </Butir>
            </dl>

            <h2 className="mt-6 text-xs font-bold uppercase tracking-wider text-[#2A164E]">
                Pemegang
            </h2>
            {aset.ditugaskan ? (
                <ul className="mt-3 space-y-2">
                    <li className="flex items-start gap-3 rounded-xl border border-gray-200 p-3">
                        <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#2A164E]/5 text-[#2A164E]">
                            <Building2 className="h-4 w-4" />
                        </div>
                        <div className="min-w-0 flex-1">
                            <p className="text-xs text-gray-500">Departemen</p>
                            <p className="text-sm font-semibold text-[#2A164E]">
                                {aset.departemen || "-"}
                            </p>
                        </div>
                    </li>
                    {login && (
                        <li className="flex items-start gap-3 rounded-xl border border-gray-200 p-3">
                            <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#2A164E]/5 text-[#2A164E]">
                                <UserRound className="h-4 w-4" />
                            </div>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs text-gray-500">Nama pemegang</p>
                                <p className="text-sm font-semibold text-[#2A164E]">
                                    {aset.pemegang || "-"}
                                </p>
                            </div>
                        </li>
                    )}
                </ul>
            ) : (
                <div className="mt-3 flex items-start gap-3 rounded-xl border border-gray-200 p-3">
                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-[#2A164E]/5 text-[#2A164E]">
                        <Warehouse className="h-4 w-4" />
                    </div>
                    <p className="text-sm font-semibold text-[#2A164E]">
                        Di gudang (tidak ditugaskan)
                    </p>
                </div>
            )}

            <div className="mt-6 flex gap-2 rounded-xl border border-[#F3B817]/40 bg-[#F3B817]/10 px-4 py-3 text-xs text-gray-700">
                <Info className="mt-0.5 h-4 w-4 shrink-0 text-[#2A164E]" />
                <p>
                    {aset.ditugaskan && !login &&
                        "Nama pemegang hanya tampil bagi karyawan yang sudah masuk ke LDP HRIS. "}
                    Bila aset ini ditemukan rusak atau tidak pada tempatnya, laporkan ke
                    bagian Human Capital (HC) {namaPerusahaan}.
                </p>
            </div>
        </KerangkaVerifikasiPublik>
    );
}
