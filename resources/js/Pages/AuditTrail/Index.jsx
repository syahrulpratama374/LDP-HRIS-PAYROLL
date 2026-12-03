import React from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import { SearchX } from "lucide-react";
import SecondaryButton from "@/Components/SecondaryButton";
import TableToolbar, { FilterSelect } from "@/Components/TableToolbar";
import Pagination from "@/Components/Pagination";

const warnaAksi = (aksi = "") => {
    if (aksi.includes("Create") || aksi.includes("Tambah")) return "bg-green-100 text-green-800";
    if (aksi.includes("Delete") || aksi.includes("Hapus")) return "bg-red-100 text-red-800";
    return "bg-blue-100 text-blue-800";
};

export default function Index({
    logs,
    filters = {},
    pilihanPerHalaman = [20, 50, 100],
    moduls = [],
    aksis = [],
}) {
    const daftar = logs?.data ?? [];
    const adaFilterAktif = Boolean(filters.search || filters.modul || filters.aksi);

    // Kirim parameter ke server; parameter kosong dibuang agar URL tetap bersih.
    // `page` tidak ikut, jadi setiap perubahan filter kembali ke halaman 1.
    const muatUlang = (perubahan) => {
        const params = { ...filters, ...perubahan };
        if (Number(params.per_page) === pilihanPerHalaman[0]) delete params.per_page;
        Object.keys(params).forEach((k) => {
            if (params[k] === "" || params[k] === null || params[k] === undefined) {
                delete params[k];
            }
        });

        router.get(route("admin.audit.index"), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const resetFilter = () => muatUlang({ search: "", modul: "", aksi: "" });

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 leading-tight">
                    <span className="sm:hidden">Audit Trail</span>
                    <span className="hidden sm:inline">
                        Log Forensik Sistem (Audit Trail)
                    </span>
                </h2>
            }
        >
            <Head title="Audit Trail" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">
                    <div className="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4 sm:p-6">
                        <div className="mb-4 border-b pb-4">
                            <h3 className="text-sm text-gray-500 font-bold uppercase tracking-wider">
                                🕵️‍♂️ Jejak Digital & Aktivitas Sistem
                            </h3>
                        </div>

                        <TableToolbar
                            search={filters.search}
                            onSearch={(search) => muatUlang({ search })}
                            searchPlaceholder="Cari user, modul, aksi..."
                            hasActiveFilters={adaFilterAktif}
                            onReset={resetFilter}
                        >
                            <FilterSelect
                                label="Filter modul"
                                placeholder="Semua modul"
                                value={filters.modul}
                                onChange={(modul) => muatUlang({ modul })}
                                options={moduls.map((m) => ({ value: m, label: m }))}
                            />
                            <FilterSelect
                                label="Filter aksi"
                                placeholder="Semua aksi"
                                value={filters.aksi}
                                onChange={(aksi) => muatUlang({ aksi })}
                                options={aksis.map((a) => ({ value: a, label: a }))}
                            />
                        </TableToolbar>

                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[56rem] divide-y divide-gray-200">
                                <thead className="bg-gray-900 text-white">
                                    <tr>
                                        <th className="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider">
                                            Waktu Akses
                                        </th>
                                        <th className="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider">
                                            Aktor / User
                                        </th>
                                        <th className="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider">
                                            Modul & Aksi
                                        </th>
                                        <th className="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider w-1/3">
                                            Detail Perubahan
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="bg-white divide-y divide-gray-200 text-sm">
                                    {daftar.length === 0 ? (
                                        <tr>
                                            <td colSpan="4" className="px-6 py-12 text-center">
                                                {adaFilterAktif ? (
                                                    <div className="flex flex-col items-center gap-3 text-gray-500">
                                                        <SearchX className="h-10 w-10 text-indigo-300" aria-hidden="true" />
                                                        <p className="font-semibold text-gray-700">
                                                            Log tidak ditemukan.
                                                        </p>
                                                        <p className="text-sm">
                                                            Coba ubah kata kunci atau reset filter.
                                                        </p>
                                                        <SecondaryButton onClick={resetFilter}>
                                                            Reset filter
                                                        </SecondaryButton>
                                                    </div>
                                                ) : (
                                                    <span className="text-gray-500">
                                                        Belum ada jejak aktivitas terekam.
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    ) : (
                                        daftar.map((log) => (
                                            <tr key={log.id} className="hover:bg-gray-50 transition">
                                                <td className="px-6 py-4 border-b whitespace-nowrap">
                                                    <div className="font-bold text-gray-800">
                                                        {new Date(log.waktu).toLocaleDateString("id-ID")}
                                                    </div>
                                                    <div className="text-xs text-gray-500">
                                                        {new Date(log.waktu).toLocaleTimeString("id-ID")}
                                                    </div>
                                                </td>
                                                <td className="px-6 py-4 border-b whitespace-nowrap">
                                                    <span className="font-bold text-indigo-600">
                                                        {log.user?.name || "System Auto"}
                                                    </span>
                                                </td>
                                                <td className="px-6 py-4 border-b whitespace-nowrap">
                                                    <div className="font-semibold text-gray-800">
                                                        {log.modul}
                                                    </div>
                                                    <span
                                                        className={`px-2 py-0.5 mt-1 inline-flex text-xs leading-5 font-bold rounded-full ${warnaAksi(log.aksi ?? "")}`}
                                                    >
                                                        {log.aksi}
                                                    </span>
                                                </td>
                                                <td className="px-6 py-4 border-b">
                                                    {log.data_lama && (
                                                        <div className="mb-2">
                                                            <span className="text-xs font-bold text-red-500 block mb-1">
                                                                Data Lama:
                                                            </span>
                                                            <pre className="text-xs text-gray-600 bg-red-50 p-2 rounded border border-red-100 overflow-x-auto break-all">
                                                                {log.data_lama}
                                                            </pre>
                                                        </div>
                                                    )}
                                                    {log.data_baru && (
                                                        <div>
                                                            <span className="text-xs font-bold text-green-500 block mb-1">
                                                                Data Baru:
                                                            </span>
                                                            <pre className="text-xs text-gray-600 bg-green-50 p-2 rounded border border-green-100 overflow-x-auto break-all">
                                                                {log.data_baru}
                                                            </pre>
                                                        </div>
                                                    )}
                                                    {!log.data_lama && !log.data_baru && (
                                                        <span className="text-xs text-gray-400 italic">
                                                            Tidak ada payload data
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <Pagination
                            paginator={logs}
                            itemLabel="log"
                            perPageOptions={pilihanPerHalaman}
                            onPerPageChange={(per_page) => muatUlang({ per_page })}
                        />
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
