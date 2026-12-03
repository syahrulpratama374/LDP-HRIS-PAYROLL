import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, usePage } from "@inertiajs/react";
import { ArrowLeft, LayoutDashboard, LogIn, SearchX, ShieldX } from "lucide-react";

const ISI = {
    403: {
        Ikon: ShieldX,
        judulTab: "Akses Ditolak",
        judul: "Anda tidak memiliki akses ke halaman ini",
        keterangan:
            "Halaman ini tidak tersedia untuk peran Anda. Jika Anda merasa seharusnya bisa membukanya, hubungi Admin atau tim HC.",
    },
    404: {
        Ikon: SearchX,
        judulTab: "Halaman Tidak Ditemukan",
        judul: "Halaman tidak ditemukan",
        keterangan:
            "Alamat yang Anda buka tidak ada atau sudah dipindahkan. Periksa kembali alamat yang Anda tuju.",
    },
};

/**
 * Halaman error 403/404 (dirender dari bootstrap/app.php).
 * Pengguna yang sudah login tetap mendapat sidebar lewat AuthenticatedLayout.
 */
export default function HalamanError({ status, pesan = null }) {
    const { auth } = usePage().props;
    const sudahLogin = !!auth?.user;
    const { Ikon, judulTab, judul, keterangan } = ISI[status] || ISI[404];

    const kembali = () => {
        if (window.history.length > 1) {
            window.history.back();
        } else {
            window.location.href = route(sudahLogin ? "dashboard" : "login");
        }
    };

    const kartu = (
        <div className="flex min-h-full items-center justify-center px-4 py-10 sm:px-6 lg:px-8">
            <div className="w-full max-w-lg rounded-2xl border border-gray-200 bg-white p-6 text-center shadow-sm sm:p-10">
                <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-[#2A164E]/5 text-[#2A164E]">
                    <Ikon className="h-8 w-8" strokeWidth={1.75} />
                </div>

                <p className="mt-5 text-xs font-bold uppercase tracking-widest text-[#F3B817]">
                    Kode {status}
                </p>
                <h1 className="mt-2 text-xl font-bold text-[#2A164E] sm:text-2xl">
                    {judul}
                </h1>
                <p className="mx-auto mt-3 max-w-md text-sm text-gray-500">
                    {keterangan}
                </p>

                {pesan && (
                    <div className="mx-auto mt-5 max-w-md rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-left text-sm text-amber-800">
                        {pesan}
                    </div>
                )}

                <div className="mt-8 flex flex-col-reverse justify-center gap-3 sm:flex-row">
                    <button
                        type="button"
                        onClick={kembali}
                        className="inline-flex items-center justify-center gap-2 rounded-lg border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 transition hover:bg-gray-50"
                    >
                        <ArrowLeft className="h-4 w-4" />
                        Halaman Sebelumnya
                    </button>
                    {sudahLogin ? (
                        <Link
                            href={route("dashboard")}
                            className="inline-flex items-center justify-center gap-2 rounded-lg bg-[#2A164E] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#431D6D]"
                        >
                            <LayoutDashboard className="h-4 w-4" />
                            Kembali ke Dashboard
                        </Link>
                    ) : (
                        <Link
                            href={route("login")}
                            className="inline-flex items-center justify-center gap-2 rounded-lg bg-[#2A164E] px-4 py-2.5 text-sm font-bold text-white transition hover:bg-[#431D6D]"
                        >
                            <LogIn className="h-4 w-4" />
                            Masuk
                        </Link>
                    )}
                </div>
            </div>
        </div>
    );

    if (sudahLogin) {
        return (
            <AuthenticatedLayout header={judulTab}>
                <Head title={judulTab} />
                {kartu}
            </AuthenticatedLayout>
        );
    }

    return (
        <div className="min-h-screen bg-[#F8F9FA]">
            <Head title={judulTab} />
            <div className="flex min-h-screen flex-col">
                <div className="px-6 pt-8 text-center">
                    <span className="text-lg font-bold tracking-wider text-[#2A164E]">
                        LDP <span className="text-[#F3B817]">HRIS</span>
                    </span>
                </div>
                <div className="flex-1">{kartu}</div>
            </div>
        </div>
    );
}
