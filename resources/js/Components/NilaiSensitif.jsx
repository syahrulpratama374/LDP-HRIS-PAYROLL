import { Lock } from "lucide-react";

/**
 * Tampilan satu data sensitif (No. KTP, NPWP, rekening, BPJS, NIK keluarga) dari server.
 * `data` = { status: "ada" | "kosong" | "tidak_terbaca", tersamar: "************1234" | null }.
 * Server tidak pernah mengirim nomor lengkap lewat props.
 */
export default function NilaiSensitif({ data }) {
    const status = data?.status ?? "kosong";

    if (status === "kosong") {
        return <span className="italic font-normal text-gray-400">Belum diisi</span>;
    }

    if (status === "tidak_terbaca") {
        return (
            <span
                className="italic font-normal text-amber-700"
                title="Nilai tersimpan tidak bisa dibaca (bukan hasil enkripsi aplikasi ini). Perbarui lewat Edit Karyawan."
            >
                Tidak terbaca
            </span>
        );
    }

    return (
        <span className="inline-flex items-center gap-1.5">
            <Lock className="h-3.5 w-3.5 shrink-0 text-gray-400" />
            <span className="font-mono tracking-wide">{data.tersamar}</span>
        </span>
    );
}
