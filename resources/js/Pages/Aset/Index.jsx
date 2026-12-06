import React, { useEffect, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import { PackageOpen, SearchX } from "lucide-react";
import formatRupiah from "@/Utils/formatRupiah";
import SecondaryButton from "@/Components/SecondaryButton";
import DangerButton from "@/Components/DangerButton";
import Modal from "@/Components/Modal";
import TableToolbar, { FilterSelect } from "@/Components/TableToolbar";
import SortableHeader from "@/Components/SortableHeader";
import Pagination from "@/Components/Pagination";
import PenandaJatuhTempo from "@/Components/Aset/PenandaJatuhTempo";

const WARNA_STATUS = {
    Tersedia: "bg-green-100 text-green-800",
    Dipakai: "bg-blue-100 text-blue-800",
    Maintenance: "bg-orange-100 text-orange-800",
    Rusak: "bg-red-100 text-red-800",
};

export default function Index({
    asets,
    filters = {},
    pilihanPerHalaman = [10, 25, 50],
    kategoris = [],
    statuses = [],
    pemegangs = [],
}) {
    const { flash } = usePage().props;
    const { delete: destroy, processing } = useForm();
    const [akanDihapus, setAkanDihapus] = useState(null);

    const daftar = asets?.data ?? [];
    const adaFilterAktif = Boolean(
        filters.search || filters.kategori || filters.status || filters.pemegang,
    );

    // Kirim parameter ke server; parameter kosong dibuang agar URL tetap bersih.
    // `page` tidak ikut kecuali diminta, jadi setiap perubahan filter kembali ke halaman 1.
    const muatUlang = (perubahan) => {
        const params = { ...filters, ...perubahan };
        if (Number(params.per_page) === pilihanPerHalaman[0]) delete params.per_page;
        Object.keys(params).forEach((k) => {
            if (params[k] === "" || params[k] === null || params[k] === undefined) {
                delete params[k];
            }
        });

        router.get(route("admin.aset.index"), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    // Jika halaman saat ini melebihi halaman terakhir (mis. setelah hapus), pindah ke halaman terakhir
    useEffect(() => {
        if (asets && daftar.length === 0 && asets.current_page > asets.last_page) {
            muatUlang({ page: asets.last_page });
        }
    }, [asets?.current_page, asets?.last_page, daftar.length]); // eslint-disable-line react-hooks/exhaustive-deps

    // Klik judul kolom: naik -> turun -> kembali ke urutan default
    const handleSort = (kolom) => {
        if (filters.sort !== kolom) return muatUlang({ sort: kolom, dir: "asc" });
        if (filters.dir === "asc") return muatUlang({ sort: kolom, dir: "desc" });
        return muatUlang({ sort: "", dir: "" });
    };

    const resetFilter = () =>
        muatUlang({ search: "", kategori: "", status: "", pemegang: "" });

    const konfirmasiHapus = () => {
        if (!akanDihapus) return;
        // Tanpa preserveScroll agar pesan sukses di atas halaman terlihat
        destroy(route("admin.aset.destroy", akanDihapus.id), {
            onFinish: () => setAkanDihapus(null),
        });
    };

    const propsSort = { activeSort: filters.sort, activeDir: filters.dir, onSort: handleSort };

    const kosong =
        adaFilterAktif ? (
        <div className="flex flex-col items-center gap-3 text-gray-500">
            <SearchX className="h-10 w-10 text-indigo-300" aria-hidden="true" />
            <p className="font-semibold text-gray-700">
                Aset tidak ditemukan.
            </p>
            <p className="text-sm">
                Coba ubah kata kunci atau reset filter.
            </p>
            <SecondaryButton onClick={resetFilter}>
                Reset filter
            </SecondaryButton>
        </div>
    ) : (
        <div className="flex flex-col items-center gap-3 text-gray-500">
            <PackageOpen className="h-10 w-10 text-indigo-300" aria-hidden="true" />
            <p>Belum ada aset terdaftar di sistem.</p>
        </div>
    );
    const kelasTh = "px-6 py-3 text-left text-xs font-bold text-gray-500 uppercase border-r whitespace-nowrap";

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 leading-tight">
                    Manajemen Aset & Inventaris
                </h2>
            }
        >
            <Head title="Manajemen Aset" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">
                    <div className="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4 sm:p-6">
                        {flash?.success && (
                            <div className="mb-6 p-4 bg-green-100 text-green-700 rounded-md border border-green-300 font-bold shadow-sm">
                                ✅ {flash.success}
                            </div>
                        )}
                        {flash?.error && (
                            <div className="mb-6 p-4 bg-red-100 text-red-700 rounded-md border border-red-300 font-bold shadow-sm">
                                🚨 {flash.error}
                            </div>
                        )}

                        <div className="flex flex-wrap gap-3 justify-between items-center mb-4 border-b pb-4">
                            <h3 className="text-lg font-bold text-gray-700">
                                Daftar Aset Terdaftar
                            </h3>
                            <Link
                                href={route("admin.aset.create")}
                                className="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2 px-6 rounded-lg shadow-lg transition"
                            >
                                + Tambah Aset Baru
                            </Link>
                        </div>

                        <TableToolbar
                            search={filters.search}
                            onSearch={(search) => muatUlang({ search })}
                            searchPlaceholder="Cari kode, nama aset, atau pemegang..."
                            hasActiveFilters={adaFilterAktif}
                            onReset={resetFilter}
                        >
                            <FilterSelect
                                label="Filter kategori"
                                placeholder="Semua kategori"
                                value={filters.kategori}
                                onChange={(kategori) => muatUlang({ kategori })}
                                options={kategoris.map((k) => ({ value: k, label: k }))}
                            />
                            <FilterSelect
                                label="Filter status"
                                placeholder="Semua status"
                                value={filters.status}
                                onChange={(status) => muatUlang({ status })}
                                options={statuses.map((s) => ({ value: s, label: s }))}
                            />
                            <FilterSelect
                                label="Filter pemegang"
                                placeholder="Semua pemegang"
                                value={filters.pemegang}
                                onChange={(pemegang) => muatUlang({ pemegang })}
                                options={[
                                    { value: "gudang", label: "Di gudang (tanpa pemegang)" },
                                    { value: "ditugaskan", label: "Sedang ditugaskan" },
                                    ...pemegangs.map((p) => ({
                                        value: String(p.id),
                                        label: p.nama_lengkap,
                                    })),
                                ]}
                            />
                        </TableToolbar>

                        {/* HP: kartu; md ke atas: tabel */}
                        <div className="space-y-3 md:hidden">
                            {daftar.length === 0 ? (
                                <div className="rounded-lg border px-4 py-10 text-center">{kosong}</div>
                            ) : (
                                daftar.map((aset) => (
                                    <article key={aset.id} className="rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
                                        <div className="flex items-start gap-3">
                                            {aset.qr_code_path && (
                                                <a href={`/storage/${aset.qr_code_path}`} download={`QR-${aset.kode_aset}.svg`} className="shrink-0" title="Unduh QR">
                                                    <img src={`/storage/${aset.qr_code_path}`} alt={`QR ${aset.kode_aset}`} className="h-14 w-14 rounded border border-gray-300 bg-white p-1" />
                                                </a>
                                            )}
                                            <div className="min-w-0 flex-1">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="font-bold text-gray-900">{aset.kode_aset}</span>
                                                    <span className={`px-2.5 py-0.5 text-xs font-bold rounded-full ${WARNA_STATUS[aset.status] ?? "bg-gray-100 text-gray-800"}`}>
                                                        {aset.status}
                                                    </span>
                                                </div>
                                                <div className="font-semibold text-indigo-600 break-words">{aset.nama_aset}</div>
                                                <div className="text-xs text-gray-500 uppercase tracking-wider">{aset.kategori}</div>
                                            </div>
                                        </div>
                                        <dl className="mt-3 grid grid-cols-2 gap-2 text-sm">
                                            <div>
                                                <dt className="text-xs text-gray-500">Pemegang</dt>
                                                <dd className="font-semibold text-gray-800 break-words">
                                                    {aset.penanggung_jawab_id ? (
                                                        <>
                                                            {aset.penanggung_jawab?.nama_lengkap}
                                                            <span className="block text-xs font-normal text-gray-500">
                                                                {aset.penanggung_jawab?.departemen?.nama_departemen}
                                                            </span>
                                                        </>
                                                    ) : (
                                                        <span className="italic font-normal text-gray-400">Di gudang</span>
                                                    )}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="text-xs text-gray-500">Harga beli</dt>
                                                <dd className="font-semibold text-gray-800">{aset.harga_beli ? formatRupiah(aset.harga_beli) : "-"}</dd>
                                            </div>
                                        </dl>
                                        <PenandaJatuhTempo tanggal={aset.tgl_expired_pajak} sisaHari={aset.sisa_hari_pajak} />
                                        <div className="mt-3 flex justify-end gap-2">
                                            <Link
                                                href={route("admin.aset.edit", aset.id)}
                                                className="bg-gray-200 hover:bg-gray-300 text-gray-800 px-3 py-1.5 rounded-md text-xs font-bold transition"
                                            >
                                                Edit
                                            </Link>
                                            <button
                                                type="button"
                                                onClick={() => setAkanDihapus(aset)}
                                                disabled={!!aset.penanggung_jawab_id}
                                                title={aset.penanggung_jawab_id ? "Kembalikan aset ke gudang (kosongkan pemegang) sebelum menghapus." : undefined}
                                                className="bg-red-100 hover:bg-red-200 text-red-700 px-3 py-1.5 rounded-md text-xs font-bold transition disabled:cursor-not-allowed disabled:opacity-40"
                                            >
                                                Hapus
                                            </button>
                                        </div>
                                    </article>
                                ))
                            )}
                        </div>

                        <div className="hidden overflow-x-auto md:block">
                            <table className="w-full min-w-[60rem] divide-y divide-gray-200 border">
                                <thead className="bg-gray-50">
                                    <tr>
                                        <th className={kelasTh}>QR Code</th>
                                        <SortableHeader column="kode" className={kelasTh} {...propsSort}>
                                            Detail Aset
                                        </SortableHeader>
                                        <th className={kelasTh}>Pemegang / Lokasi</th>
                                        <SortableHeader column="harga" className={kelasTh} {...propsSort}>
                                            Info Finansial
                                        </SortableHeader>
                                        <SortableHeader
                                            column="status"
                                            className="px-6 py-3 text-center text-xs font-bold text-gray-500 uppercase border-r whitespace-nowrap"
                                            {...propsSort}
                                        >
                                            Status
                                        </SortableHeader>
                                        <th className="px-6 py-3 text-center text-xs font-bold text-gray-500 uppercase">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="bg-white divide-y divide-gray-200">
                                    {daftar.length === 0 ? (
                                        <tr>
                                            <td colSpan="6" className="px-6 py-12 text-center">
                                                {kosong}
                                            </td>
                                        </tr>
                                    ) : (
                                        daftar.map((aset) => (
                                            <tr key={aset.id} className="hover:bg-gray-50 transition border-b">
                                                <td className="px-6 py-4 border-r text-center">
                                                    {aset.qr_code_path ? (
                                                        <div className="flex flex-col items-center">
                                                            <a
                                                                href={`/storage/${aset.qr_code_path}`}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                            >
                                                                <img
                                                                    src={`/storage/${aset.qr_code_path}`}
                                                                    alt={`QR ${aset.kode_aset}`}
                                                                    className="w-16 h-16 object-contain border border-gray-300 rounded p-1 bg-white hover:scale-150 transition-transform duration-300"
                                                                    title="Klik untuk memperbesar"
                                                                />
                                                            </a>
                                                            <a
                                                                href={`/storage/${aset.qr_code_path}`}
                                                                download={`QR-${aset.kode_aset}.svg`}
                                                                className="mt-2 text-[10px] bg-indigo-50 border border-indigo-200 hover:bg-indigo-100 text-indigo-700 px-2 py-1 rounded inline-block font-bold cursor-pointer transition"
                                                            >
                                                                ⬇️ Unduh
                                                            </a>
                                                        </div>
                                                    ) : (
                                                        <span className="text-xs text-red-500">No QR</span>
                                                    )}
                                                </td>
                                                <td className="px-6 py-4 border-r">
                                                    <div className="font-bold text-gray-900 text-lg whitespace-nowrap">
                                                        {aset.kode_aset}
                                                    </div>
                                                    <div className="font-semibold text-indigo-600">
                                                        {aset.nama_aset}
                                                    </div>
                                                    <div className="text-xs text-gray-500 mt-1 uppercase tracking-wider">
                                                        {aset.kategori}
                                                    </div>
                                                </td>
                                                <td className="px-6 py-4 border-r">
                                                    {aset.penanggung_jawab_id ? (
                                                        <>
                                                            <div className="font-bold text-gray-800">
                                                                {aset.penanggung_jawab?.nama_lengkap}
                                                            </div>
                                                            <div className="text-xs text-gray-500">
                                                                {aset.penanggung_jawab?.departemen?.nama_departemen}
                                                            </div>
                                                        </>
                                                    ) : (
                                                        <span className="text-gray-400 italic text-sm">
                                                            Di Gudang (Tidak ditugaskan)
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-6 py-4 border-r">
                                                    <div className="text-sm font-semibold text-gray-800 whitespace-nowrap">
                                                        {aset.harga_beli ? formatRupiah(aset.harga_beli) : "-"}
                                                    </div>
                                                    <PenandaJatuhTempo tanggal={aset.tgl_expired_pajak} sisaHari={aset.sisa_hari_pajak} />
                                                </td>
                                                <td className="px-6 py-4 text-center border-r">
                                                    <span
                                                        className={`px-3 py-1 inline-flex text-xs leading-5 font-bold rounded-full ${WARNA_STATUS[aset.status] ?? "bg-gray-100 text-gray-800"}`}
                                                    >
                                                        {aset.status}
                                                    </span>
                                                </td>
                                                <td className="px-6 py-4 text-center space-x-2 whitespace-nowrap">
                                                    <Link
                                                        href={route("admin.aset.edit", aset.id)}
                                                        className="bg-gray-200 hover:bg-gray-300 text-gray-800 px-3 py-1.5 rounded-md text-xs font-bold transition inline-block"
                                                    >
                                                        Edit
                                                    </Link>
                                                    <button
                                                        type="button"
                                                        onClick={() => setAkanDihapus(aset)}
                                                        disabled={!!aset.penanggung_jawab_id}
                                                        title={aset.penanggung_jawab_id ? "Kembalikan aset ke gudang (kosongkan pemegang) sebelum menghapus." : undefined}
                                                        className="bg-red-100 hover:bg-red-200 text-red-700 px-3 py-1.5 rounded-md text-xs font-bold transition inline-block disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-red-100"
                                                    >
                                                        Hapus
                                                    </button>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <Pagination
                            paginator={asets}
                            itemLabel="aset"
                            perPageOptions={pilihanPerHalaman}
                            onPerPageChange={(per_page) => muatUlang({ per_page })}
                        />
                    </div>
                </div>
            </div>

            {/* Dialog konfirmasi hapus */}
            <Modal
                show={akanDihapus !== null}
                maxWidth="md"
                onClose={() => !processing && setAkanDihapus(null)}
            >
                <div className="p-6">
                    <h2 className="text-lg font-bold text-gray-800">Hapus aset?</h2>
                    <p className="mt-3 text-sm text-gray-600">
                        Aset{" "}
                        <span className="font-bold text-indigo-600">
                            {akanDihapus?.nama_aset}
                        </span>{" "}
                        ({akanDihapus?.kode_aset}) beserta file QR Code-nya akan
                        dihapus secara permanen. Kode asetnya tidak akan dipakai
                        ulang. Tindakan ini tidak dapat dibatalkan.
                    </p>
                    <div className="mt-6 flex justify-end gap-3">
                        <SecondaryButton
                            onClick={() => setAkanDihapus(null)}
                            disabled={processing}
                        >
                            Batal
                        </SecondaryButton>
                        <DangerButton onClick={konfirmasiHapus} disabled={processing}>
                            {processing ? "Menghapus..." : "Ya, Hapus"}
                        </DangerButton>
                    </div>
                </div>
            </Modal>
        </AuthenticatedLayout>
    );
}
