import { useEffect, useRef } from "react";
import { usePage } from "@inertiajs/react";

/**
 * Pesan hasil aksi dari server (flash `success` / `error`). Setiap ada pesan baru, pesan digulir ke
 * tampilan: area gulir halaman ada di kontainer layout, jadi Inertia tidak mengembalikan posisi ke atas.
 */
export default function PesanFlash() {
    const { flash } = usePage().props;
    const ref = useRef(null);

    useEffect(() => {
        if ((flash?.success || flash?.error) && ref.current) {
            ref.current.scrollIntoView({ block: "nearest", behavior: "smooth" });
        }
    }, [flash?.success, flash?.error]);

    return (
        <div ref={ref} className="scroll-mt-4">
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
        </div>
    );
}
