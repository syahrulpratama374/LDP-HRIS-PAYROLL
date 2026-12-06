import KerangkaVerifikasiPublik from "@/Components/Persuratan/KerangkaVerifikasiPublik";
import { Info, PackageX } from "lucide-react";

/**
 * Halaman 404 pindai QR aset. Sengaja sama untuk semua sebab (kode salah, huruf berbeda, aset
 * tidak tercatat) agar tidak membocorkan apakah sebuah kode pernah ada.
 */
export default function ScanTidakValid({ perusahaan, diverifikasi_pada }) {
    const namaPerusahaan = perusahaan?.nama || "PT. LINTAS DATA PRIMA";

    return (
        <KerangkaVerifikasiPublik
            judulTab="Aset Tidak Dapat Diverifikasi"
            perusahaan={perusahaan}
            diverifikasiPada={diverifikasi_pada}
            labelBilah="Verifikasi Aset"
            labelKaki="Inventaris Aset"
        >
            <div className="flex flex-col items-center gap-3 text-center">
                <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#2A164E]/5 text-[#2A164E]">
                    <PackageX className="h-8 w-8" strokeWidth={1.75} />
                </div>
                <h1 className="text-lg font-bold text-[#2A164E] sm:text-xl">
                    Aset tidak dapat diverifikasi
                </h1>
                <p className="max-w-md text-sm text-gray-500">
                    Kode aset tidak dikenali atau tidak tercatat dalam inventaris
                    perusahaan. Pastikan Anda memindai QR langsung dari stiker
                    yang menempel pada aset.
                </p>
            </div>

            <div className="mt-6 flex gap-2 rounded-xl border border-[#F3B817]/40 bg-[#F3B817]/10 px-4 py-3 text-xs text-gray-700">
                <Info className="mt-0.5 h-4 w-4 shrink-0 text-[#2A164E]" />
                <p>
                    Untuk memastikan status aset, hubungi bagian Human Capital
                    (HC) {namaPerusahaan}.
                </p>
            </div>
        </KerangkaVerifikasiPublik>
    );
}
