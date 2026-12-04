import { usePage } from "@inertiajs/react";

/** Pesan hasil aksi dari server (flash `success` / `error`). */
export default function PesanFlash() {
    const { flash } = usePage().props;

    return (
        <>
            {flash?.success && (
                <div className="mb-4 p-3 bg-green-50 border border-green-300 text-green-800 rounded text-sm">
                    {flash.success}
                </div>
            )}
            {flash?.error && (
                <div className="mb-4 p-3 bg-red-50 border border-red-300 text-red-700 rounded text-sm">
                    {flash.error}
                </div>
            )}
        </>
    );
}
