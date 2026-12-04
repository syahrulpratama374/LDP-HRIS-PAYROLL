import { useEffect, useState } from "react";
import { router } from "@inertiajs/react";
import Modal from "@/Components/Modal";
import DangerButton from "@/Components/DangerButton";
import SecondaryButton from "@/Components/SecondaryButton";
import InputError from "@/Components/InputError";

/**
 * Dialog aksi surat yang meminta alasan (Tolak, Batalkan, Cabut).
 * `aksi` = { judul, keterangan, label, url, field, wajib, placeholder } atau null (tertutup).
 * Validasi tetap di server; pesan galat ditampilkan di bawah isian.
 */
export default function DialogAlasan({ aksi, onClose }) {
    const [alasan, setAlasan] = useState("");
    const [galat, setGalat] = useState(null);
    const [proses, setProses] = useState(false);

    useEffect(() => {
        setAlasan("");
        setGalat(null);
    }, [aksi]);

    const tutup = () => {
        if (!proses) {
            onClose();
        }
    };

    const kirim = () => {
        router.post(
            aksi.url,
            { [aksi.field]: alasan },
            {
                preserveScroll: true,
                onStart: () => setProses(true),
                onFinish: () => setProses(false),
                onError: (errors) => setGalat(errors[aksi.field] ?? Object.values(errors)[0]),
                onSuccess: () => onClose(),
            },
        );
    };

    return (
        <Modal show={!!aksi} maxWidth="md" onClose={tutup}>
            {aksi && (
                <div className="p-6" data-dialog-alasan>
                    <h2 className="text-lg font-bold text-gray-800">{aksi.judul}</h2>
                    {aksi.keterangan && (
                        <p className="mt-2 text-sm text-gray-600">{aksi.keterangan}</p>
                    )}

                    <label htmlFor="alasan-aksi-surat" className="mt-4 block text-sm font-semibold text-gray-700">
                        Alasan{" "}
                        {aksi.wajib ? (
                            <span className="text-red-600">*</span>
                        ) : (
                            <span className="font-normal text-gray-400">(opsional)</span>
                        )}
                    </label>
                    <textarea
                        id="alasan-aksi-surat"
                        rows={4}
                        maxLength={1000}
                        value={alasan}
                        onChange={(e) => setAlasan(e.target.value)}
                        placeholder={aksi.placeholder}
                        className="mt-1 w-full rounded-lg border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    />
                    <InputError message={galat} className="mt-1" />

                    <div className="mt-6 flex flex-wrap justify-end gap-3">
                        <SecondaryButton onClick={tutup} disabled={proses}>
                            Kembali
                        </SecondaryButton>
                        <DangerButton data-aksi="konfirmasi" onClick={kirim} disabled={proses}>
                            {proses ? "Memproses..." : aksi.label}
                        </DangerButton>
                    </div>
                </div>
            )}
        </Modal>
    );
}
