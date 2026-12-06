import React from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, router, usePage } from "@inertiajs/react";
import { Megaphone, SearchX } from "lucide-react";
import TableToolbar, { FilterSelect } from "@/Components/TableToolbar";
import Pagination from "@/Components/Pagination";
import SecondaryButton from "@/Components/SecondaryButton";
import { useConfirmDialog } from "@/Components/ConfirmDialog";

// Status tayang dihitung server per tanggal Asia/Jakarta (hari terakhir masih tayang)
const GAYA_STATUS = {
    Tayang: "bg-green-100 text-green-800",
    Terjadwal: "bg-yellow-100 text-yellow-800",
    Berakhir: "bg-gray-200 text-gray-600",
    Dicabut: "bg-red-100 text-red-700",
};

const WARNA_TIPE = {
    Penting: "text-red-600",
    Peringatan: "text-orange-600",
    Info: "text-blue-600",
    Sukses: "text-green-600",
};

/** "YYYY-MM-DD" → "6/12/2026" tanpa objek Date (zona waktu perangkat tidak menggeser tanggal). */
const tanggal = (nilai) => {
    const [t, b, h] = String(nilai ?? "").slice(0, 10).split("-");
    return t ? `${Number(h)}/${Number(b)}/${t}` : "-";
};

export default function Index({
    pengumumans,
    filters = {},
    pilihanStatus = [],
    pilihanTipe = [],
    pilihanPerHalaman = [15, 30, 50],
}) {
    const { flash } = usePage().props;
    const [dialogKonfirmasi, mintaKonfirmasi] = useConfirmDialog();

    const daftar = pengumumans?.data ?? [];
    const adaFilterAktif = Boolean(filters.cari || filters.status || filters.tipe);

    // Parameter kosong dibuang agar URL bersih; setiap perubahan filter kembali ke halaman 1
    const muatUlang = (perubahan) => {
        const params = { ...filters, ...perubahan };
        if (Number(params.per_page) === pilihanPerHalaman[0]) delete params.per_page;
        Object.keys(params).forEach((k) => {
            if (params[k] === "" || params[k] === null || params[k] === undefined) delete params[k];
        });
        router.get(route("pengumuman.index"), params, { preserveState: true, preserveScroll: true, replace: true });
    };

    const resetFilter = () => muatUlang({ cari: "", status: "", tipe: "" });

    const cabut = (p) =>
        mintaKonfirmasi({
            title: "Cabut pengumuman?",
            message: (
                <>
                    Pengumuman <span className="font-bold text-indigo-600">{p.judul}</span> tidak lagi tampil di
                    dashboard karyawan. Riwayatnya tetap tersimpan dan pencabutan tidak dapat dibatalkan.
                </>
            ),
            confirmLabel: "Ya, Cabut",
            variant: "danger",
            onConfirm: () => router.delete(route("pengumuman.destroy", p.id), { preserveScroll: true }),
        });

    const aksi = (p) =>
        p.bisa_ubah || p.bisa_cabut ? (
            <>
                {p.bisa_ubah && (
                    <Link
                        href={route("pengumuman.edit", p.id)}
                        className="inline-block bg-gray-200 hover:bg-gray-300 text-gray-800 text-xs font-bold py-1.5 px-3 rounded transition"
                    >
                        Edit
                    </Link>
                )}
                {p.bisa_cabut && (
                    <button
                        type="button"
                        onClick={() => cabut(p)}
                        className="bg-red-100 hover:bg-red-200 text-red-700 text-xs font-bold py-1.5 px-3 rounded transition"
                    >
                        Cabut
                    </button>
                )}
            </>
        ) : (
            <span className="text-xs text-gray-400">
                {p.status_tayang === "Dicabut" ? "Sudah dicabut" : "Hanya pembuat / Admin"}
            </span>
        );

    const lencanaStatus = (p) => (
        <span className={`text-xs font-bold px-2 py-1 rounded uppercase ${GAYA_STATUS[p.status_tayang] || "bg-gray-100 text-gray-600"}`}>
            {p.status_tayang}
        </span>
    );

    const pembuat = (p) => (
        <div className="text-xs text-gray-500 mt-0.5">
            Oleh{" "}
            <span className={p.otomatis ? "font-semibold text-indigo-700" : "font-semibold text-gray-700"}>
                {p.pembuat || "-"}
            </span>
        </div>
    );

    const kosong = adaFilterAktif ? (
        <div className="flex flex-col items-center gap-3 text-gray-500">
            <SearchX className="h-10 w-10 text-indigo-300" aria-hidden="true" />
            <p className="font-semibold text-gray-700">Pengumuman tidak ditemukan.</p>
            <SecondaryButton onClick={resetFilter}>Reset filter</SecondaryButton>
        </div>
    ) : (
        <div className="flex flex-col items-center gap-3 text-gray-500">
            <Megaphone className="h-10 w-10 text-indigo-300" aria-hidden="true" />
            <p>Belum ada riwayat pengumuman.</p>
        </div>
    );

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 leading-tight">
                    Manajemen Broadcast (Pengumuman)
                </h2>
            }
        >
            <Head title="Manajemen Pengumuman" />

            <div className="py-6 sm:py-12">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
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

                    <div className="bg-white shadow-sm sm:rounded-lg p-4 sm:p-6">
                        <div className="flex flex-wrap gap-3 justify-between items-center mb-4 border-b pb-4">
                            <h3 className="text-lg font-bold text-gray-700">Daftar Pengumuman</h3>
                            <Link
                                href={route("pengumuman.create")}
                                className="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-6 rounded-lg shadow-lg transition"
                            >
                                + Buat Siaran Baru
                            </Link>
                        </div>

                        <TableToolbar
                            search={filters.cari}
                            onSearch={(cari) => muatUlang({ cari })}
                            searchPlaceholder="Cari judul pengumuman..."
                            hasActiveFilters={adaFilterAktif}
                            onReset={resetFilter}
                        >
                            <FilterSelect
                                label="Filter status tayang"
                                placeholder="Semua status"
                                value={filters.status}
                                onChange={(status) => muatUlang({ status })}
                                options={pilihanStatus.map((s) => ({ value: s, label: s }))}
                            />
                            <FilterSelect
                                label="Filter tipe"
                                placeholder="Semua tipe"
                                value={filters.tipe}
                                onChange={(tipe) => muatUlang({ tipe })}
                                options={pilihanTipe.map((t) => ({ value: t, label: t }))}
                            />
                        </TableToolbar>

                        {/* HP: kartu */}
                        <div className="space-y-3 md:hidden">
                            {daftar.length === 0 ? (
                                <div className="rounded-lg border px-4 py-10 text-center">{kosong}</div>
                            ) : (
                                daftar.map((p) => (
                                    <article key={p.id} className="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <div className="font-bold text-gray-900 break-words">{p.judul}</div>
                                                {pembuat(p)}
                                            </div>
                                            {lencanaStatus(p)}
                                        </div>
                                        <dl className="mt-3 grid grid-cols-2 gap-2 text-sm">
                                            <div>
                                                <dt className="text-xs text-gray-500">Tipe</dt>
                                                <dd className={`font-semibold ${WARNA_TIPE[p.tipe_banner] || "text-gray-600"}`}>{p.tipe_banner}</dd>
                                            </div>
                                            <div>
                                                <dt className="text-xs text-gray-500">Masa tayang</dt>
                                                <dd className="font-semibold text-gray-800">
                                                    {tanggal(p.tgl_mulai)} – {tanggal(p.tgl_selesai)}
                                                </dd>
                                            </div>
                                            <div className="col-span-2">
                                                <dt className="text-xs text-gray-500">Sasaran</dt>
                                                <dd className="font-semibold text-gray-800">{p.sasaran}</dd>
                                            </div>
                                        </dl>
                                        <div className="mt-3 flex justify-end gap-2">{aksi(p)}</div>
                                    </article>
                                ))
                            )}
                        </div>

                        {/* md ke atas: tabel */}
                        <div className="hidden overflow-x-auto md:block">
                            <table className="min-w-full divide-y divide-gray-200">
                                <thead className="bg-gray-50">
                                    <tr>
                                        <th className="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">Judul & Tipe</th>
                                        <th className="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">Target Audiens</th>
                                        <th className="px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase">Masa Tayang</th>
                                        <th className="px-6 py-3 text-center text-xs font-bold text-gray-500 uppercase">Status</th>
                                        <th className="px-6 py-3 text-center text-xs font-bold text-gray-500 uppercase">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="bg-white divide-y divide-gray-200">
                                    {daftar.length === 0 ? (
                                        <tr>
                                            <td colSpan="5" className="px-6 py-12 text-center">{kosong}</td>
                                        </tr>
                                    ) : (
                                        daftar.map((p) => (
                                            <tr key={p.id} className="hover:bg-gray-50">
                                                <td className="px-6 py-4">
                                                    <div className="font-bold text-gray-900">{p.judul}</div>
                                                    {pembuat(p)}
                                                    <div className={`text-xs font-semibold mt-1 ${WARNA_TIPE[p.tipe_banner] || "text-gray-600"}`}>
                                                        Banner: {p.tipe_banner}
                                                    </div>
                                                </td>
                                                <td className="px-6 py-4 text-sm text-gray-700 font-semibold">{p.sasaran}</td>
                                                <td className="px-6 py-4 text-sm text-gray-600 whitespace-nowrap">
                                                    {tanggal(p.tgl_mulai)} – {tanggal(p.tgl_selesai)}
                                                </td>
                                                <td className="px-6 py-4 text-center">{lencanaStatus(p)}</td>
                                                <td className="px-6 py-4 text-center whitespace-nowrap space-x-2">{aksi(p)}</td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <Pagination
                            paginator={pengumumans}
                            itemLabel="pengumuman"
                            perPageOptions={pilihanPerHalaman}
                            onPerPageChange={(per_page) => muatUlang({ per_page })}
                        />
                    </div>
                </div>
            </div>

            {dialogKonfirmasi}
        </AuthenticatedLayout>
    );
}
