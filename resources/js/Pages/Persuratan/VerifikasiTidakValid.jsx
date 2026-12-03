import KerangkaVerifikasiPublik from "@/Components/Persuratan/KerangkaVerifikasiPublik";
import { FileX2, Info } from "lucide-react";

/**
 * Halaman 404 verifikasi QR. Sengaja sama untuk semua sebab (token salah, uuid, surat belum terbit)
 * agar tidak membocorkan apakah sebuah surat ada. Tanpa tombol Masuk: penggunanya pihak luar.
 */
export default function VerifikasiTidakValid({ perusahaan, diverifikasi_pada }) {
    const namaPerusahaan = perusahaan?.nama || "PT. LINTAS DATA PRIMA";

    return (
        <KerangkaVerifikasiPublik
            judulTab="Dokumen Tidak Dapat Diverifikasi"
            perusahaan={perusahaan}
            diverifikasiPada={diverifikasi_pada}
        >
            <div className="flex flex-col items-center gap-3 text-center">
                <div className="flex h-14 w-14 items-center justify-center rounded-2xl bg-[#2A164E]/5 text-[#2A164E]">
                    <FileX2 className="h-8 w-8" strokeWidth={1.75} />
                </div>
                <h1 className="text-lg font-bold text-[#2A164E] sm:text-xl">
                    Dokumen tidak dapat diverifikasi
                </h1>
                <p className="max-w-md text-sm text-gray-500">
                    Kode verifikasi tidak dikenali atau dokumen tidak tercatat
                    sebagai surat resmi yang telah terbit. Pastikan Anda
                    memindai QR langsung dari dokumen yang Anda terima.
                </p>
            </div>

            <div className="mt-6 flex gap-2 rounded-xl border border-[#F3B817]/40 bg-[#F3B817]/10 px-4 py-3 text-xs text-gray-700">
                <Info className="mt-0.5 h-4 w-4 shrink-0 text-[#2A164E]" />
                <p>
                    Untuk memastikan keaslian surat, hubungi bagian Human Capital
                    (HC) {namaPerusahaan}.
                </p>
            </div>
        </KerangkaVerifikasiPublik>
    );
}
