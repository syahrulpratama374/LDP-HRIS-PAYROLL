import React, { useEffect, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, router, useForm, usePage } from "@inertiajs/react";
import { SearchX } from "lucide-react";
import PrimaryButton from "@/Components/PrimaryButton";
import SecondaryButton from "@/Components/SecondaryButton";
import DangerButton from "@/Components/DangerButton";
import Modal from "@/Components/Modal";
import TableToolbar, { FilterSelect } from "@/Components/TableToolbar";
import SortableHeader from "@/Components/SortableHeader";
import Pagination from "@/Components/Pagination";

const OPSI_STATUS = [
    { value: "aktif", label: "Aktif" },
    { value: "nonaktif", label: "Nonaktif / Resign" },
];

// Direksi dikenali dari kode jabatan (selaras dengan SuratKeluarController::isDireksi)
const KODE_JABATAN_DIREKSI = ["CEO", "MD"];
const isDireksi = (karyawan) =>
    KODE_JABATAN_DIREKSI.includes(
        String(karyawan.jabatan?.kode_jabatan ?? "").toUpperCase(),
    );

export default function Index({
    karyawans,
    filters = {},
    departemens = [],
    jabatans = [],
    pilihanPerHalaman = [10, 25, 50],
}) {
    const { delete: destroy, processing } = useForm();
    const { errors, flash } = usePage().props; // Menangkap error global dari Controller
    const [akanDihapus, setAkanDihapus] = useState(null);

    const daftar = karyawans?.data ?? [];
    const adaFilterAktif = Boolean(
        filters.search || filters.departemen || filters.jabatan || filters.status,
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

        router.get(route("karyawan.index"), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    // Jika halaman saat ini melebihi halaman terakhir (mis. setelah hapus), pindah ke halaman terakhir
    useEffect(() => {
        if (karyawans && daftar.length === 0 && karyawans.current_page > karyawans.last_page) {
            muatUlang({ page: karyawans.last_page });
        }
    }, [karyawans?.current_page, karyawans?.last_page, daftar.length]); // eslint-disable-line react-hooks/exhaustive-deps

    // Klik judul kolom: naik -> turun -> kembali ke urutan default
    const handleSort = (kolom) => {
        if (filters.sort !== kolom) return muatUlang({ sort: kolom, dir: "asc" });
        if (filters.dir === "asc") return muatUlang({ sort: kolom, dir: "desc" });
        return muatUlang({ sort: "", dir: "" });
    };

    const resetFilter = () =>
        muatUlang({ search: "", departemen: "", jabatan: "", status: "" });

    const konfirmasiHapus = () => {
        if (!akanDihapus) return;
        // Tanpa preserveScroll agar pesan sukses/gagal di atas halaman terlihat
        destroy(route("karyawan.destroy", akanDihapus.id), {
            onFinish: () => setAkanDihapus(null),
        });
    };

    const propsSort = { activeSort: filters.sort, activeDir: filters.dir, onSort: handleSort };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 leading-tight">
                    Kepegawaian - Data Karyawan
                </h2>
            }
        >
            <Head title="Data Karyawan" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">
                    <div className="bg-white overflow-hidden shadow-sm sm:rounded-lg p-4 sm:p-6">
                        {/* ==================================================== */}
                        {/* BLOK PENANGKAP ERROR (EXIT CLEARANCE GATEKEEPER)     */}
                        {/* ==================================================== */}
                        {errors && errors.error && (
                            <div className="mb-6 p-4 bg-red-100 text-red-700 rounded-md border border-red-300 font-bold shadow-sm">
                                🚨 {errors.error}
                            </div>
                        )}

                        {flash?.success && (
                            <div className="mb-6 p-4 bg-green-100 text-green-700 rounded-md border border-green-300 font-bold shadow-sm">
                                ✅ {flash.success}
                            </div>
                        )}
                        {/* ==================================================== */}

                        <div className="flex flex-wrap gap-3 justify-between items-center mb-4 border-b pb-4">
                            <h3 className="text-lg font-bold text-gray-700">
                                Daftar Karyawan Terdaftar
                            </h3>
                            <Link href={route("karyawan.create")}>
                                <PrimaryButton className="bg-indigo-600 hover:bg-indigo-700">
                                    + Tambah Karyawan
                                </PrimaryButton>
                            </Link>
                        </div>

                        <TableToolbar
                            search={filters.search}
                            onSearch={(search) => muatUlang({ search })}
                            searchPlaceholder="Cari nama, NIK, atau email..."
                            hasActiveFilters={adaFilterAktif}
                            onReset={resetFilter}
                        >
                            <FilterSelect
                                label="Filter departemen"
                                placeholder="Semua departemen"
                                value={filters.departemen}
                                onChange={(departemen) => muatUlang({ departemen })}
                                options={departemens.map((d) => ({
                                    value: String(d.id),
                                    label: d.nama_departemen,
                                }))}
                            />
                            <FilterSelect
                                label="Filter jabatan"
                                placeholder="Semua jabatan"
                                value={filters.jabatan}
                                onChange={(jabatan) => muatUlang({ jabatan })}
                                options={jabatans.map((j) => ({
                                    value: String(j.id),
                                    label: j.nama_jabatan,
                                }))}
                            />
                            <FilterSelect
                                label="Filter status"
                                placeholder="Semua status"
                                value={filters.status}
                                onChange={(status) => muatUlang({ status })}
                                options={OPSI_STATUS}
                            />
                        </TableToolbar>

                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[56rem] text-sm text-left text-gray-500 border">
                                <thead className="text-xs text-gray-700 uppercase bg-gray-100 border-b">
                                    <tr>
                                        <SortableHeader column="nik" className="px-6 py-3 border-r whitespace-nowrap" {...propsSort}>
                                            NIK
                                        </SortableHeader>
                                        <SortableHeader column="nama" className="px-6 py-3 border-r whitespace-nowrap" {...propsSort}>
                                            Nama Lengkap
                                        </SortableHeader>
                                        <SortableHeader column="departemen" className="px-6 py-3 border-r whitespace-nowrap" {...propsSort}>
                                            Departemen
                                        </SortableHeader>
                                        <th className="px-6 py-3 border-r whitespace-nowrap">
                                            Atasan Langsung
                                        </th>
                                        <th className="px-6 py-3 border-r text-center">
                                            Status
                                        </th>
                                        <th className="px-6 py-3 text-center">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {daftar.length > 0 ? (
                                        daftar.map((karyawan) => (
                                            <tr
                                                key={karyawan.id}
                                                className="bg-white border-b hover:bg-gray-50"
                                            >
                                                <td className="px-6 py-4 border-r font-medium text-gray-900 whitespace-nowrap">
                                                    {karyawan.nik_internal}
                                                </td>
                                                <td className="px-6 py-4 border-r font-bold text-indigo-600">
                                                    {karyawan.nama_lengkap}
                                                </td>
                                                <td className="px-6 py-4 border-r">
                                                    {
                                                        karyawan.departemen
                                                            ?.nama_departemen
                                                    }{" "}
                                                    <br />
                                                    <span className="text-xs text-gray-400">
                                                        {
                                                            karyawan.jabatan
                                                                ?.nama_jabatan
                                                        }
                                                    </span>
                                                </td>
                                                <td className="px-6 py-4 border-r text-gray-700 font-medium">
                                                    {karyawan.atasan ? (
                                                        karyawan.atasan
                                                            .nama_lengkap
                                                    ) : isDireksi(karyawan) ? (
                                                        <span className="text-gray-700">
                                                            BOD
                                                        </span>
                                                    ) : (
                                                        <span className="text-gray-400 italic font-normal">
                                                            Belum diatur
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-6 py-4 border-r text-center">
                                                    <span
                                                        className={`px-2 py-1 rounded text-xs text-white font-bold ${karyawan.status_aktif ? "bg-green-500" : "bg-red-500"}`}
                                                    >
                                                        {karyawan.status_aktif
                                                            ? "Aktif"
                                                            : "Resign"}
                                                    </span>
                                                </td>
                                                <td className="px-6 py-4 text-center space-x-2 whitespace-nowrap">
                                                    <Link
                                                        href={route(
                                                            "karyawan.show",
                                                            karyawan.id,
                                                        )}
                                                    >
                                                        <PrimaryButton className="!bg-blue-600 hover:!bg-blue-700 !py-1 !px-2">
                                                            Detail
                                                        </PrimaryButton>
                                                    </Link>
                                                    <Link
                                                        href={route(
                                                            "karyawan.edit",
                                                            karyawan.id,
                                                        )}
                                                    >
                                                        <SecondaryButton className="!py-1 !px-2">
                                                            Edit
                                                        </SecondaryButton>
                                                    </Link>
                                                    <DangerButton
                                                        onClick={() =>
                                                            setAkanDihapus(karyawan)
                                                        }
                                                        className="!py-1 !px-2"
                                                    >
                                                        Hapus
                                                    </DangerButton>
                                                </td>
                                            </tr>
                                        ))
                                    ) : (
                                        <tr>
                                            <td colSpan="6" className="px-6 py-12 text-center">
                                                {adaFilterAktif ? (
                                                    <div className="flex flex-col items-center gap-3 text-gray-500">
                                                        <SearchX className="h-10 w-10 text-indigo-300" aria-hidden="true" />
                                                        <p className="font-semibold text-gray-700">
                                                            Karyawan tidak ditemukan.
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
                                                        Belum ada data karyawan.
                                                    </span>
                                                )}
                                            </td>
                                        </tr>
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <Pagination
                            paginator={karyawans}
                            itemLabel="karyawan"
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
                    <h2 className="text-lg font-bold text-gray-800">
                        Hapus karyawan?
                    </h2>
                    <p className="mt-3 text-sm text-gray-600">
                        Data karyawan{" "}
                        <span className="font-bold text-indigo-600">
                            {akanDihapus?.nama_lengkap}
                        </span>{" "}
                        ({akanDihapus?.nik_internal}) beserta akun loginnya akan
                        dihapus secara permanen. Tindakan ini tidak dapat
                        dibatalkan.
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
