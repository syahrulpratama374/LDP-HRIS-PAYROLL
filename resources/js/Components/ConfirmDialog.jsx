import { useState } from "react";
import Modal from "@/Components/Modal";
import DangerButton from "@/Components/DangerButton";
import PrimaryButton from "@/Components/PrimaryButton";
import SecondaryButton from "@/Components/SecondaryButton";

/**
 * Dialog konfirmasi pengganti confirm() bawaan browser.
 * Pola visual mengikuti dialog hapus di Data Karyawan dan Aset.
 *
 * variant: "danger" (merah, untuk tolak/hapus), "success" (hijau, untuk setujui/terbitkan),
 *          "primary" (indigo, aksi biasa).
 */
export default function ConfirmDialog({
    show = false,
    title = "Konfirmasi",
    message = null,
    confirmLabel = "Ya, Lanjutkan",
    cancelLabel = "Batal",
    variant = "primary",
    processing = false,
    onConfirm = () => {},
    onClose = () => {},
}) {
    const tutup = () => {
        if (!processing) {
            onClose();
        }
    };

    const tombolKonfirmasi =
        variant === "danger" ? (
            <DangerButton data-aksi="konfirmasi" onClick={onConfirm} disabled={processing}>
                {confirmLabel}
            </DangerButton>
        ) : (
            <PrimaryButton
                data-aksi="konfirmasi"
                onClick={onConfirm}
                disabled={processing}
                className={
                    variant === "success"
                        ? "!bg-emerald-600 hover:!bg-emerald-700 focus:!bg-emerald-700"
                        : "!bg-indigo-600 hover:!bg-indigo-700 focus:!bg-indigo-700"
                }
            >
                {confirmLabel}
            </PrimaryButton>
        );

    return (
        <Modal show={show} maxWidth="md" onClose={tutup}>
            <div className="p-6" data-confirm-dialog>
                <h2 className="text-lg font-bold text-gray-800">{title}</h2>
                {message && <div className="mt-3 text-sm text-gray-600">{message}</div>}
                <div className="mt-6 flex flex-wrap justify-end gap-3">
                    <SecondaryButton data-aksi="batal" onClick={tutup} disabled={processing}>
                        {cancelLabel}
                    </SecondaryButton>
                    {tombolKonfirmasi}
                </div>
            </div>
        </Modal>
    );
}

/**
 * Hook praktis: `const [dialogKonfirmasi, mintaKonfirmasi] = useConfirmDialog();`
 * Panggil `mintaKonfirmasi({ title, message, confirmLabel, variant, onConfirm })`
 * lalu render `{dialogKonfirmasi}` di halaman. Dialog ditutup dulu, baru `onConfirm` dijalankan,
 * sehingga aksinya sama persis dengan blok `if (confirm(...)) { ... }` sebelumnya.
 */
export function useConfirmDialog() {
    const [keadaan, setKeadaan] = useState({ show: false, opsi: {} });

    const mintaKonfirmasi = (opsi) => setKeadaan({ show: true, opsi });
    const tutup = () => setKeadaan((lama) => ({ ...lama, show: false }));

    const { onConfirm, ...opsiTampilan } = keadaan.opsi;

    const dialog = (
        <ConfirmDialog
            {...opsiTampilan}
            show={keadaan.show}
            onClose={tutup}
            onConfirm={() => {
                tutup();
                if (onConfirm) {
                    onConfirm();
                }
            }}
        />
    );

    return [dialog, mintaKonfirmasi];
}
