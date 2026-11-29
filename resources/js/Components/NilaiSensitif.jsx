import { useEffect, useRef, useState } from "react";
import { Eye, EyeOff, Loader2, Lock } from "lucide-react";

/** Lama nomor lengkap ditampilkan sebelum disamarkan lagi. */
const DURASI_TAMPIL_MS = 30000;

/**
 * Tampilan satu data sensitif (No. KTP, NPWP, rekening, BPJS, NIK keluarga) dari server.
 * `data` = { status: "ada" | "kosong" | "tidak_terbaca", tersamar: "************1234" | null }.
 * Server tidak pernah mengirim nomor lengkap lewat props. Bila `url` diberikan, tombol "Tampilkan"
 * meminta nomor lengkap (POST `url` dengan `params`; dicatat di Audit Trail), lalu nomor kembali
 * tersamar setelah 30 detik atau saat pindah halaman (state tidak disimpan).
 */
export default function NilaiSensitif({ data, url = null, params = {} }) {
    const status = data?.status ?? "kosong";
    const [lengkap, setLengkap] = useState(null);
    const [memuat, setMemuat] = useState(false);
    const [pesan, setPesan] = useState(null);
    const timer = useRef(null);

    useEffect(() => () => clearTimeout(timer.current), []);

    const sembunyikan = () => {
        clearTimeout(timer.current);
        setLengkap(null);
    };

    const tampilkan = async () => {
        setMemuat(true);
        setPesan(null);
        try {
            const res = await window.axios.post(url, params);
            if (res.data?.status === "ada") {
                setLengkap(res.data.nilai);
                clearTimeout(timer.current);
                timer.current = setTimeout(() => setLengkap(null), DURASI_TAMPIL_MS);
            } else {
                setPesan(res.data?.status === "tidak_terbaca" ? "Tidak terbaca" : "Belum diisi");
            }
        } catch (err) {
            const kode = err?.response?.status;
            setPesan(
                kode === 429
                    ? "Terlalu sering. Coba lagi sebentar."
                    : kode === 403
                      ? "Anda tidak berhak melihat data ini."
                      : "Gagal memuat. Coba lagi.",
            );
        } finally {
            setMemuat(false);
        }
    };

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
        <span className="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
            <span className="inline-flex items-center gap-1.5">
                <Lock className="h-3.5 w-3.5 shrink-0 text-gray-400" />
                <span className="font-mono tracking-wide" data-nilai-sensitif>
                    {lengkap ?? data.tersamar}
                </span>
            </span>
            {url && (
                <button
                    type="button"
                    onClick={lengkap ? sembunyikan : tampilkan}
                    disabled={memuat}
                    className="inline-flex items-center gap-1 rounded-md border border-gray-200 bg-white px-1.5 py-0.5 text-xs font-medium not-italic text-gray-500 hover:bg-gray-50 hover:text-indigo-600 disabled:opacity-60"
                >
                    {memuat ? (
                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                    ) : lengkap ? (
                        <EyeOff className="h-3.5 w-3.5" />
                    ) : (
                        <Eye className="h-3.5 w-3.5" />
                    )}
                    {lengkap ? "Sembunyikan" : "Tampilkan"}
                </button>
            )}
            {pesan && <span className="text-xs not-italic text-red-600">{pesan}</span>}
        </span>
    );
}
