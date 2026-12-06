import React from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, router, usePage } from "@inertiajs/react";

export default function Index({ pengumumans }) {
    const { flash } = usePage().props;

    const handleDelete = (id) => {
        if (
            confirm(
                "Cabut pengumuman ini? Pengumuman tidak lagi tampil di dashboard karyawan (riwayatnya tetap tersimpan).",
            )
        ) {
            router.delete(route("pengumuman.destroy", id), {
                preserveScroll: true,
            });
        }
    };

    // Status tayang dihitung server per tanggal Asia/Jakarta (hari terakhir masih tayang)
    const GAYA_STATUS = {
        Tayang: "bg-green-100 text-green-800",
        Terjadwal: "bg-yellow-100 text-yellow-800",
        Berakhir: "bg-gray-200 text-gray-600",
        Dicabut: "bg-red-100 text-red-700",
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 leading-tight">
                    Manajemen Broadcast (Pengumuman)
                </h2>
            }
        >
            <Head title="Manajemen Pengumuman" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">
                    {flash?.success && (
                        <div className="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative shadow-sm">
                            {flash.success}
                        </div>
                    )}
                    {flash?.error && (
                        <div className="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative shadow-sm">
                            {flash.error}
                        </div>
                    )}

                    <div className="flex justify-end">
                        <Link
                            href={route("pengumuman.create")}
                            className="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-6 rounded-lg shadow-lg transition"
                        >
                            + Buat Siaran Baru
                        </Link>
                    </div>

                    <div className="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                        <div className="overflow-x-auto p-6">
                            <table className="min-w-full divide-y divide-gray-200">
                                <thead className="bg-gray-50">
                                    <tr>
                                        <th className="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">
                                            Judul & Tipe
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">
                                            Target Audiens
                                        </th>
                                        <th className="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">
                                            Masa Tayang
                                        </th>
                                        <th className="px-6 py-3 text-center text-xs font-bold text-gray-500 uppercase">
                                            Status
                                        </th>
                                        <th className="px-6 py-3 text-center text-xs font-bold text-gray-500 uppercase">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="bg-white divide-y divide-gray-200">
                                    {pengumumans.length === 0 ? (
                                        <tr>
                                            <td
                                                colSpan="5"
                                                className="px-6 py-8 text-center text-gray-500"
                                            >
                                                Belum ada riwayat pengumuman.
                                            </td>
                                        </tr>
                                    ) : (
                                        pengumumans.map((p) => (
                                            <tr
                                                key={p.id}
                                                className="hover:bg-gray-50"
                                            >
                                                <td className="px-6 py-4">
                                                    <div className="font-bold text-gray-900">
                                                        {p.judul}
                                                    </div>
                                                    <div className="text-xs text-gray-500 mt-0.5">
                                                        Oleh{" "}
                                                        <span className={p.otomatis ? "font-semibold text-indigo-700" : "font-semibold text-gray-700"}>
                                                            {p.pembuat || "-"}
                                                        </span>
                                                    </div>
                                                    <div
                                                        className={`text-xs font-semibold mt-1 
                                                        ${{ Penting: "text-red-600", Peringatan: "text-orange-600", Info: "text-blue-600", Sukses: "text-green-600" }[p.tipe_banner] || "text-gray-600"}`}
                                                    >
                                                        Banner: {p.tipe_banner}
                                                    </div>
                                                </td>
                                                <td className="px-6 py-4 text-sm text-gray-700 font-semibold">
                                                    {p.sasaran}
                                                </td>
                                                <td className="px-6 py-4 text-sm text-gray-600">
                                                    {new Date(
                                                        p.tgl_mulai,
                                                    ).toLocaleDateString(
                                                        "id-ID",
                                                    )}{" "}
                                                    -{" "}
                                                    {new Date(
                                                        p.tgl_selesai,
                                                    ).toLocaleDateString(
                                                        "id-ID",
                                                    )}
                                                </td>
                                                <td className="px-6 py-4 text-center">
                                                    <span className={`text-xs font-bold px-2 py-1 rounded uppercase ${GAYA_STATUS[p.status_tayang] || "bg-gray-100 text-gray-600"}`}>
                                                        {p.status_tayang}
                                                    </span>
                                                </td>
                                                <td className="px-6 py-4 text-center whitespace-nowrap space-x-2">
                                                    {p.bisa_ubah || p.bisa_cabut ? (
                                                        <>
                                                            {p.bisa_ubah && (
                                                                <Link
                                                                    href={route("pengumuman.edit", p.id)}
                                                                    className="inline-block bg-gray-200 hover:bg-gray-300 text-gray-800 text-xs font-bold py-1 px-3 rounded transition"
                                                                >
                                                                    Edit
                                                                </Link>
                                                            )}
                                                            {p.bisa_cabut && (
                                                                <button
                                                                    onClick={() => handleDelete(p.id)}
                                                                    className="bg-red-100 hover:bg-red-200 text-red-700 text-xs font-bold py-1 px-3 rounded transition"
                                                                >
                                                                    Cabut
                                                                </button>
                                                            )}
                                                        </>
                                                    ) : (
                                                        <span className="text-xs text-gray-400">
                                                            {p.status_tayang === "Dicabut" ? "Sudah dicabut" : "Hanya pembuat / Admin"}
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
