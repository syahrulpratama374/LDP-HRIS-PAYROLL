import React, { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router } from "@inertiajs/react";
import { SearchX } from "lucide-react";
import SecondaryButton from "@/Components/SecondaryButton";
import TableToolbar, { FilterSelect } from "@/Components/TableToolbar";
import Pagination from "@/Components/Pagination";
import Modal from "@/Components/Modal";

/** Data lama/baru disimpan sebagai teks JSON; null bila bukan JSON objek. */
const bacaJson = (teks) => {
    if (!teks) return null;
    try {
        const hasil = JSON.parse(teks);
        return hasil && typeof hasil === "object" ? hasil : null;
    } catch {
        return null;
    }
};

const teksNilai = (nilai) => {
    if (nilai === null || nilai === undefined || nilai === "") return "–";
    if (typeof nilai === "object") return JSON.stringify(nilai);
    return String(nilai);
};

/** Daftar perubahan per kunci (lama → baru); kunci yang nilainya sama dilewati. */
const daftarPerubahan = (lama, baru) => {
    const kunci = [...new Set([...Object.keys(lama ?? {}), ...Object.keys(baru ?? {})])];
    return kunci
        .filter((k) => JSON.stringify(lama?.[k]) !== JSON.stringify(baru?.[k]))
        .map((k) => ({
            kunci: k,
            lama: lama && k in lama ? teksNilai(lama[k]) : null,
            baru: baru && k in baru ? teksNilai(baru[k]) : null,
        }));
};

const MAKS_RINGKAS = 3;

function RingkasanDetail({ log, onLihat }) {
    if (!log.data_lama && !log.data_baru) {
        return <span className="text-xs text-gray-400 italic">Tidak ada payload data</span>;
    }

    const lama = bacaJson(log.data_lama);
    const baru = bacaJson(log.data_baru);
    const bukanJson = (log.data_lama && !lama) || (log.data_baru && !baru);
    const perubahan = bukanJson ? [] : daftarPerubahan(lama, baru);

    return (
        <div className="min-w-0 space-y-1">
            {bukanJson ? (
                <p className="text-xs text-gray-600 line-clamp-2 break-all">
                    {log.data_baru || log.data_lama}
                </p>
            ) : (
                <ul className="space-y-0.5 text-xs">
                    {perubahan.slice(0, MAKS_RINGKAS).map((p) => (
                        <li key={p.kunci} className="truncate text-gray-700" title={`${p.kunci}: ${p.lama ?? ""} → ${p.baru ?? ""}`}>
                            <span className="font-semibold text-gray-800">{p.kunci}</span>
                            {": "}
                            {p.lama !== null && <span className="text-red-600">{p.lama}</span>}
                            {p.lama !== null && p.baru !== null && " → "}
                            {p.baru !== null && <span className="text-green-700">{p.baru}</span>}
                        </li>
                    ))}
                    {perubahan.length > MAKS_RINGKAS && (
                        <li className="text-gray-400">+{perubahan.length - MAKS_RINGKAS} perubahan lain</li>
                    )}
                </ul>
            )}
            <button
                type="button"
                onClick={() => onLihat(log)}
                className="text-xs font-bold text-indigo-600 hover:text-indigo-800 hover:underline"
            >
                Lihat detail
            </button>
        </div>
    );
}

const rapikanJson = (teks) => {
    const data = bacaJson(teks);
    return data ? JSON.stringify(data, null, 2) : teks;
};

function DialogDetail({ log, onClose }) {
    return (
        <Modal show={Boolean(log)} onClose={onClose} maxWidth="2xl">
            {log && (
                <div className="p-6">
                    <h2 className="text-lg font-bold text-gray-900">Detail Perubahan</h2>
                    <p className="mt-1 text-sm text-gray-600 break-words">
                        <span className="font-semibold">{log.modul}</span> · {log.aksi}
                    </p>
                    <p className="text-xs text-gray-500">
                        {log.user?.name || "System Auto"} ·{" "}
                        {new Date(log.waktu).toLocaleString("id-ID")}
                    </p>
                    <div className="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                        {[
                            ["Data Lama", log.data_lama, "bg-red-50 border-red-100", "text-red-600"],
                            ["Data Baru", log.data_baru, "bg-green-50 border-green-100", "text-green-700"],
                        ].map(([judul, isi, warna, warnaJudul]) => (
                            <div key={judul} className="min-w-0">
                                <span className={`mb-1 block text-xs font-bold ${warnaJudul}`}>{judul}</span>
                                {isi ? (
                                    <pre className={`max-h-[60vh] overflow-auto whitespace-pre-wrap break-all rounded border p-3 text-xs text-gray-700 ${warna}`}>
                                        {rapikanJson(isi)}
                                    </pre>
                                ) : (
                                    <p className="text-xs italic text-gray-400">Tidak ada</p>
                                )}
                            </div>
                        ))}
                    </div>
                    <div className="mt-6 flex justify-end">
                        <SecondaryButton onClick={onClose}>Tutup</SecondaryButton>
                    </div>
                </div>
            )}
        </Modal>
    );
}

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
    const [logDetail, setLogDetail] = useState(null);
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
                            {/* Lebar kolom tetap: isi panjang dibungkus/diringkas, tidak menggeser tabel */}
                            <table className="w-full min-w-[48rem] table-fixed divide-y divide-gray-200">
                                <colgroup>
                                    <col className="w-28" />
                                    <col className="w-40" />
                                    <col className="w-[34%]" />
                                    <col />
                                </colgroup>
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
                                        <th className="px-6 py-4 text-left text-xs font-bold uppercase tracking-wider">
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
                                                <td className="px-6 py-4 border-b break-words">
                                                    <span className="font-bold text-indigo-600">
                                                        {log.user?.name || "System Auto"}
                                                    </span>
                                                </td>
                                                <td className="px-6 py-4 border-b">
                                                    <div className="font-semibold text-gray-800 break-words">
                                                        {log.modul}
                                                    </div>
                                                    <span
                                                        className={`px-2 py-0.5 mt-1 inline-block max-w-full whitespace-normal break-words text-xs leading-5 font-bold rounded-xl ${warnaAksi(log.aksi ?? "")}`}
                                                    >
                                                        {log.aksi}
                                                    </span>
                                                </td>
                                                <td className="px-6 py-4 border-b">
                                                    <RingkasanDetail log={log} onLihat={setLogDetail} />
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <DialogDetail log={logDetail} onClose={() => setLogDetail(null)} />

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
