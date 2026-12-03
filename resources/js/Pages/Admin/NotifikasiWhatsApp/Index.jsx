import React, { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router, usePage } from "@inertiajs/react";
import { Send, SearchX } from "lucide-react";
import PrimaryButton from "@/Components/PrimaryButton";
import SecondaryButton from "@/Components/SecondaryButton";
import TableToolbar, { FilterSelect } from "@/Components/TableToolbar";
import Pagination from "@/Components/Pagination";

const LABEL_STATUS = {
    antri: "Antri",
    terkirim: "Terkirim",
    gagal: "Gagal",
    dilewati: "Dilewati",
};

const WARNA_STATUS = {
    antri: "bg-amber-100 text-amber-800",
    terkirim: "bg-green-100 text-green-800",
    gagal: "bg-red-100 text-red-800",
    dilewati: "bg-gray-100 text-gray-700",
};

const formatWaktu = (iso) =>
    iso
        ? new Date(iso).toLocaleString("id-ID", {
              day: "2-digit",
              month: "short",
              year: "numeric",
              hour: "2-digit",
              minute: "2-digit",
          })
        : "-";

function KartuStatus({ label, nilai, keterangan, warna = "text-gray-900" }) {
    return (
        <div className="rounded-lg border bg-gray-50 p-4">
            <div className="text-xs font-bold uppercase tracking-wider text-gray-500">{label}</div>
            <div className={`mt-1 text-lg font-semibold ${warna}`}>{nilai}</div>
            {keterangan && <div className="mt-1 text-xs text-gray-500">{keterangan}</div>}
        </div>
    );
}

export default function Index({
    konfigurasi,
    ringkasan = {},
    logs,
    filters = {},
    pilihanPerHalaman = [20, 50, 100],
    pilihanStatus = [],
    pilihanTemplate = [],
}) {
    const { flash } = usePage().props;
    const [mengirim, setMengirim] = useState(false);
    const daftar = logs?.data ?? [];
    const adaFilterAktif = Boolean(
        filters.search || filters.status || filters.template || filters.dari || filters.sampai,
    );

    const muatUlang = (perubahan) => {
        const params = { ...filters, ...perubahan };
        if (Number(params.per_page) === pilihanPerHalaman[0]) delete params.per_page;
        Object.keys(params).forEach((k) => {
            if (params[k] === "" || params[k] === null || params[k] === undefined) delete params[k];
        });
        router.get(route("admin.whatsapp.index"), params, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const resetFilter = () => muatUlang({ search: "", status: "", template: "", dari: "", sampai: "" });

    const kirimUji = () => {
        router.post(route("admin.whatsapp.uji"), {}, {
            preserveScroll: true,
            onStart: () => setMengirim(true),
            onFinish: () => setMengirim(false),
        });
    };

    const penjelasanMode = konfigurasi.mode_uji
        ? konfigurasi.tujuan_uji_valid
            ? `Semua pesan dialihkan ke ${konfigurasi.tujuan_uji}.`
            : "WA_TEST_RECIPIENT kosong: pesan hanya dicatat, tidak dikirim."
        : "Production: pesan dikirim ke nomor karyawan.";

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 leading-tight">
                    Notifikasi WhatsApp
                </h2>
            }
        >
            <Head title="Notifikasi WhatsApp" />

            <div className="py-8">
                <div className="max-w-7xl mx-auto space-y-6 sm:px-6 lg:px-8">
                    {flash?.success && (
                        <div className="mx-4 sm:mx-0 p-4 bg-green-100 border border-green-400 text-green-700 rounded">
                            {flash.success}
                        </div>
                    )}
                    {flash?.error && (
                        <div className="mx-4 sm:mx-0 p-4 bg-amber-50 border border-amber-300 text-amber-800 rounded">
                            {flash.error}
                        </div>
                    )}

                    <section className="bg-white shadow-sm sm:rounded-lg p-4 sm:p-6">
                        <div className="mb-4 flex flex-col gap-3 border-b pb-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h3 className="text-sm text-gray-500 font-bold uppercase tracking-wider">
                                    Status Konfigurasi
                                </h3>
                                <p className="mt-1 text-xs text-gray-500">
                                    Diatur lewat file <code>.env</code> server. Token tidak pernah ditampilkan.
                                </p>
                            </div>
                            <PrimaryButton
                                type="button"
                                onClick={kirimUji}
                                disabled={mengirim}
                                className="justify-center gap-2 self-start sm:self-auto"
                            >
                                <Send className="h-4 w-4" aria-hidden="true" />
                                {mengirim ? "Mengirim..." : "Kirim pesan uji"}
                            </PrimaryButton>
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <KartuStatus
                                label="Status"
                                nilai={konfigurasi.aktif ? "Aktif" : "Nonaktif"}
                                warna={konfigurasi.aktif ? "text-green-700" : "text-gray-600"}
                                keterangan={konfigurasi.aktif ? "WA_ENABLED=true" : "WA_ENABLED=false: pesan hanya dicatat."}
                            />
                            <KartuStatus
                                label="Driver"
                                nilai={konfigurasi.driver}
                                keterangan={`Queue: ${konfigurasi.queue}`}
                            />
                            <KartuStatus
                                label="Mode"
                                nilai={konfigurasi.mode_uji ? "Mode uji" : "Production"}
                                warna={konfigurasi.mode_uji ? "text-amber-700" : "text-indigo-700"}
                                keterangan={`APP_ENV=${konfigurasi.lingkungan}. ${penjelasanMode}`}
                            />
                            <KartuStatus
                                label="Token Fonnte"
                                nilai={konfigurasi.token_terisi ? "Terisi" : "Belum diisi"}
                                warna={konfigurasi.token_terisi ? "text-green-700" : "text-red-600"}
                                keterangan={`Riwayat disimpan ${konfigurasi.retensi_hari} hari.`}
                            />
                        </div>

                        <div className="mt-4 flex flex-wrap gap-2 text-xs">
                            {pilihanStatus.map((s) => (
                                <span key={s} className={`rounded-full px-2.5 py-1 font-semibold ${WARNA_STATUS[s]}`}>
                                    {LABEL_STATUS[s]}: {ringkasan[s] ?? 0}
                                </span>
                            ))}
                        </div>
                    </section>

                    <section className="bg-white shadow-sm sm:rounded-lg p-4 sm:p-6">
                        <div className="mb-4 border-b pb-4">
                            <h3 className="text-sm text-gray-500 font-bold uppercase tracking-wider">
                                Riwayat Pengiriman
                            </h3>
                        </div>

                        <TableToolbar
                            search={filters.search}
                            onSearch={(search) => muatUlang({ search })}
                            searchPlaceholder="Cari nama karyawan..."
                            hasActiveFilters={adaFilterAktif}
                            onReset={resetFilter}
                        >
                            <FilterSelect
                                label="Filter status"
                                placeholder="Semua status"
                                value={filters.status}
                                onChange={(status) => muatUlang({ status })}
                                options={pilihanStatus.map((s) => ({ value: s, label: LABEL_STATUS[s] ?? s }))}
                            />
                            <FilterSelect
                                label="Filter jenis pesan"
                                placeholder="Semua jenis"
                                value={filters.template}
                                onChange={(template) => muatUlang({ template })}
                                options={pilihanTemplate}
                            />
                            <input
                                type="date"
                                aria-label="Dari tanggal"
                                value={filters.dari ?? ""}
                                onChange={(e) => muatUlang({ dari: e.target.value })}
                                className="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <input
                                type="date"
                                aria-label="Sampai tanggal"
                                value={filters.sampai ?? ""}
                                onChange={(e) => muatUlang({ sampai: e.target.value })}
                                className="w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                            />
                        </TableToolbar>

                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[56rem] divide-y divide-gray-200">
                                <thead className="bg-gray-900 text-white">
                                    <tr>
                                        <th className="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider">Waktu</th>
                                        <th className="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider">Tujuan</th>
                                        <th className="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider">Jenis & Isi</th>
                                        <th className="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider">Status</th>
                                        <th className="px-4 py-3 text-left text-xs font-bold uppercase tracking-wider w-1/4">Respons</th>
                                    </tr>
                                </thead>
                                <tbody className="bg-white divide-y divide-gray-200 text-sm">
                                    {daftar.length === 0 ? (
                                        <tr>
                                            <td colSpan="5" className="px-6 py-12 text-center">
                                                {adaFilterAktif ? (
                                                    <div className="flex flex-col items-center gap-3 text-gray-500">
                                                        <SearchX className="h-10 w-10 text-indigo-300" aria-hidden="true" />
                                                        <p className="font-semibold text-gray-700">Riwayat tidak ditemukan.</p>
                                                        <SecondaryButton onClick={resetFilter}>Reset filter</SecondaryButton>
                                                    </div>
                                                ) : (
                                                    <span className="text-gray-500">Belum ada pesan WhatsApp tercatat.</span>
                                                )}
                                            </td>
                                        </tr>
                                    ) : (
                                        daftar.map((log) => (
                                            <tr key={log.id} className="align-top hover:bg-gray-50">
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    <div className="font-semibold text-gray-800">{formatWaktu(log.dibuat_pada)}</div>
                                                    <div className="text-xs text-gray-500">#{log.id}</div>
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    <div className="font-semibold text-indigo-600">{log.karyawan ?? "Tanpa karyawan"}</div>
                                                    <div className="font-mono text-xs text-gray-500">{log.nomor_tersamar ?? "-"}</div>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="font-semibold text-gray-800">{log.judul_template}</div>
                                                    <p className="mt-1 whitespace-pre-line break-words text-xs text-gray-600">{log.isi_pesan}</p>
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-bold ${WARNA_STATUS[log.status] ?? ""}`}>
                                                        {LABEL_STATUS[log.status] ?? log.status}
                                                    </span>
                                                    <div className="mt-1 text-xs text-gray-500">
                                                        {log.driver}
                                                        {log.mode_uji ? " · uji" : ""} · {log.percobaan}x
                                                    </div>
                                                    {log.dikirim_pada && (
                                                        <div className="text-xs text-gray-500">Dikirim {formatWaktu(log.dikirim_pada)}</div>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 break-words text-xs text-gray-600">
                                                    {log.respons_ringkas ?? "-"}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        <Pagination
                            paginator={logs}
                            itemLabel="pesan"
                            perPageOptions={pilihanPerHalaman}
                            onPerPageChange={(per_page) => muatUlang({ per_page })}
                        />
                    </section>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
