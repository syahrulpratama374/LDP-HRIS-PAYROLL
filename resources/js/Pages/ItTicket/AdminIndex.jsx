import React, { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, router, useForm } from "@inertiajs/react";
import PesanFlash from "@/Components/PesanFlash";
import Pagination from "@/Components/Pagination";
import TableToolbar, { FilterSelect } from "@/Components/TableToolbar";
import LencanaStatus, { BilahProgres, GAYA_STATUS } from "@/Components/ItTicket/LencanaStatus";
import TimelineRiwayat from "@/Components/ItTicket/TimelineRiwayat";

/** Status tujuan per status tiket (sama dengan ItTicket::TRANSISI di server). */
const TRANSISI = {
    Pending: ["Diproses", "Selesai", "Ditolak"],
    Diproses: ["Diproses", "Selesai", "Ditolak"],
};

const LABEL_STATUS = {
    Diproses: "Diproses (Sedang Dikerjakan)",
    Selesai: "Selesai (Sudah Diperbaiki, 100%)",
    Ditolak: "Ditolak (Tidak Valid)",
};

const GAYA_PRIORITAS = {
    Darurat: "bg-rose-600 text-white",
    Tinggi: "bg-rose-100 text-rose-700",
    Sedang: "bg-amber-100 text-amber-700",
    Rendah: "bg-emerald-100 text-emerald-700",
};

const STATUS_FINAL = ["Selesai", "Ditolak", "Dibatalkan"];

const formatTanggal = (iso) =>
    new Date(iso).toLocaleString("id-ID", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit" });

function LencanaPrioritas({ prioritas }) {
    return (
        <span className={`inline-flex rounded px-1.5 py-0.5 text-[10px] font-bold uppercase ${GAYA_PRIORITAS[prioritas] ?? "bg-slate-100 text-slate-600"}`}>
            {prioritas}
        </span>
    );
}

function TombolAksi({ tiket, onBuka, className = "" }) {
    return (
        <button
            type="button"
            onClick={() => onBuka(tiket)}
            className={`${
                tiket.boleh_tangani
                    ? "bg-[#2A164E] text-white hover:bg-[#431D6D]"
                    : "border border-slate-200 bg-white text-slate-700 hover:bg-slate-50"
            } rounded-lg px-4 py-2 text-xs font-semibold shadow-sm transition ${className}`}
        >
            {tiket.boleh_tangani ? "Tindak Lanjut" : "Lihat Riwayat"}
        </button>
    );
}

export default function AdminIndex({
    tickets = [],
    paginasi = null,
    filters = {},
    ringkasan = {},
    daftarStatus = [],
    daftarPrioritas = [],
}) {
    const [selectedTicket, setSelectedTicket] = useState(null);

    const { data, setData, post, processing, reset, errors, clearErrors } = useForm({
        status: "",
        persentase_progress: 0,
        catatan: "",
    });

    const adaFilterAktif = Boolean(filters.cari || filters.status || filters.prioritas);

    // Filter dikirim ke server; parameter kosong dibuang, halaman kembali ke 1
    const muatUlang = (perubahan) => {
        const params = { ...filters, ...perubahan };
        Object.keys(params).forEach((k) => {
            if (!params[k]) delete params[k];
        });
        router.get(route("admin.ticket.index"), params, { preserveState: true, preserveScroll: true, replace: true });
    };

    const openModal = (ticket) => {
        setSelectedTicket(ticket);
        setData({
            status: "Diproses", // Tiket Pending yang baru disentuh otomatis Diproses
            persentase_progress: ticket.persentase_progress,
            catatan: "",
        });
    };

    const closeModal = () => {
        // Langsung dikosongkan: modal tidak beranimasi, dan timeout membuat modal yang dibuka ulang segera tertutup sendiri
        setSelectedTicket(null);
        reset();
        clearErrors();
    };

    // Selesai = 100 %, Ditolak = progres tetap; slider hanya untuk Diproses (tidak boleh turun, maks. 95)
    const pilihStatus = (status) => {
        setData((d) => ({
            ...d,
            status,
            persentase_progress: status === "Selesai" ? 100 : selectedTicket.persentase_progress,
        }));
    };

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route("admin.ticket.update", selectedTicket.id), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    };

    return (
        <AuthenticatedLayout>
            <Head title="Monitoring IT Ticket" />

            <div className="min-h-screen bg-[#F7F7FA]">
                <div className="bg-gradient-to-r from-[#2A164E] to-[#431D6D]">
                    <div className="mx-auto flex min-h-[72px] max-w-7xl items-center justify-center px-4 py-4 sm:min-h-[76px] sm:px-6 lg:px-8">
                        <div className="text-center">
                            <p className="hidden text-[10px] font-semibold uppercase tracking-[0.18em] text-[#F3B817] sm:block">LDP HRIS</p>
                            <h1 className="text-base font-bold leading-tight text-white sm:text-xl">Monitoring IT Ticket</h1>
                        </div>
                    </div>
                </div>

                <div className="mx-auto max-w-7xl space-y-4 px-3 py-4 sm:px-6 sm:py-5 lg:px-8">
                    <PesanFlash />

                    {/* Ringkasan per status: klik untuk menyaring */}
                    <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
                        {daftarStatus.map((status) => {
                            const aktif = filters.status === status;
                            return (
                                <button
                                    key={status}
                                    type="button"
                                    onClick={() => muatUlang({ status: aktif ? "" : status })}
                                    aria-pressed={aktif}
                                    className={`min-w-0 rounded-xl border bg-white px-2 py-2 text-left shadow-sm transition hover:border-[#431D6D] sm:px-3 sm:py-2.5 ${
                                        aktif ? "border-[#431D6D] ring-2 ring-[#431D6D]/20" : "border-slate-200"
                                    }`}
                                >
                                    <span className={`inline-flex max-w-full truncate rounded-full border px-1.5 py-0.5 text-[9px] font-bold uppercase sm:px-2 sm:text-[10px] ${GAYA_STATUS[status]}`}>
                                        {status}
                                    </span>
                                    <span className="mt-1 block text-lg font-bold text-slate-800 sm:text-xl">{ringkasan[status] ?? 0}</span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:p-5">
                        <TableToolbar
                            search={filters.cari}
                            onSearch={(cari) => muatUlang({ cari })}
                            searchPlaceholder="Cari judul atau nama pelapor..."
                            hasActiveFilters={adaFilterAktif}
                            onReset={() => muatUlang({ cari: "", status: "", prioritas: "" })}
                        >
                            <FilterSelect
                                label="Filter status"
                                placeholder="Semua status"
                                value={filters.status}
                                onChange={(status) => muatUlang({ status })}
                                options={daftarStatus.map((s) => ({ value: s, label: s }))}
                            />
                            <FilterSelect
                                label="Filter prioritas"
                                placeholder="Semua prioritas"
                                value={filters.prioritas}
                                onChange={(prioritas) => muatUlang({ prioritas })}
                                options={daftarPrioritas.map((p) => ({ value: p, label: p }))}
                            />
                        </TableToolbar>

                        {tickets.length === 0 ? (
                            <p className="py-10 text-center text-sm font-semibold text-slate-500">
                                {adaFilterAktif ? "Tidak ada tiket yang cocok dengan filter." : "Belum ada tiket masuk."}
                            </p>
                        ) : (
                            <>
                                {/* HP: kartu */}
                                <div className="divide-y divide-slate-100 md:hidden">
                                    {tickets.map((t) => (
                                        <div key={t.id} className="py-4 first:pt-1">
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <p className="break-words text-sm font-bold text-slate-900">{t.judul}</p>
                                                    <p className="mt-0.5 text-[11px] text-slate-500">
                                                        {t.pelapor?.nama}
                                                        {t.pelapor?.departemen ? ` · ${t.pelapor.departemen}` : ""}
                                                    </p>
                                                </div>
                                                <LencanaPrioritas prioritas={t.prioritas} />
                                            </div>
                                            <p className="mt-1 text-[11px] font-semibold text-[#431D6D]">
                                                {t.modul} · {formatTanggal(t.created_at)}
                                            </p>
                                            <div className="mt-3">
                                                <BilahProgres status={t.status} persen={t.persentase_progress} />
                                            </div>
                                            <div className="mt-3 flex items-center justify-between gap-2">
                                                {t.ada_lampiran ? (
                                                    <a href={route("ticket.lampiran", t.id)} target="_blank" rel="noreferrer" className="text-xs font-semibold text-[#431D6D] underline">
                                                        Lihat lampiran
                                                    </a>
                                                ) : (
                                                    <span />
                                                )}
                                                <TombolAksi tiket={t} onBuka={openModal} />
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                {/* Desktop: tabel */}
                                <div className="hidden overflow-x-auto md:block">
                                    <table className="min-w-full text-left text-sm">
                                        <thead className="bg-slate-50 text-[10px] font-bold uppercase tracking-wide text-slate-500">
                                            <tr>
                                                <th className="px-4 py-3">Pelapor</th>
                                                <th className="px-4 py-3">Kendala</th>
                                                <th className="w-56 px-4 py-3">Status & Progres</th>
                                                <th className="px-4 py-3 text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-slate-100">
                                            {tickets.map((t) => (
                                                <tr key={t.id} className="align-top transition hover:bg-[#F7F7FA]">
                                                    <td className="px-4 py-3">
                                                        <p className="font-semibold text-slate-800">{t.pelapor?.nama}</p>
                                                        {t.pelapor?.departemen && <p className="text-xs text-slate-500">{t.pelapor.departemen}</p>}
                                                        <p className="mt-1 text-[11px] text-slate-400">{formatTanggal(t.created_at)} WIB</p>
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <LencanaPrioritas prioritas={t.prioritas} />
                                                            <span className="font-bold text-slate-900">{t.judul}</span>
                                                        </div>
                                                        <p className="mt-0.5 text-xs font-semibold text-[#431D6D]">Kategori: {t.modul}</p>
                                                        <p className="mt-1 line-clamp-2 max-w-md text-xs text-slate-500">{t.deskripsi}</p>
                                                        {t.ada_lampiran && (
                                                            <a href={route("ticket.lampiran", t.id)} target="_blank" rel="noreferrer" className="mt-1 inline-block text-xs font-semibold text-[#431D6D] underline">
                                                                Lihat lampiran
                                                            </a>
                                                        )}
                                                    </td>
                                                    <td className="px-4 py-3">
                                                        <BilahProgres status={t.status} persen={t.persentase_progress} />
                                                    </td>
                                                    <td className="px-4 py-3 text-center">
                                                        <TombolAksi tiket={t} onBuka={openModal} />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </>
                        )}

                        <Pagination paginator={paginasi} itemLabel="tiket" />
                    </div>
                </div>
            </div>

            {selectedTicket && (
                <div className="fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-0 backdrop-blur-sm sm:items-center sm:p-4">
                    <div className="flex max-h-[92vh] w-full max-w-4xl flex-col overflow-y-auto rounded-t-2xl bg-white shadow-2xl sm:rounded-2xl md:flex-row md:overflow-hidden">
                        {/* Detail & riwayat */}
                        <div className="flex-1 border-b border-slate-200 bg-slate-50 p-5 md:overflow-y-auto md:border-b-0 md:border-r">
                            <div className="flex items-start justify-between gap-3">
                                <h3 className="break-words text-lg font-bold text-slate-900">{selectedTicket.judul}</h3>
                                <button type="button" onClick={closeModal} aria-label="Tutup" className="text-2xl leading-none text-slate-400 hover:text-slate-700 md:hidden">
                                    &times;
                                </button>
                            </div>
                            <p className="mt-1 text-xs text-slate-500">
                                {selectedTicket.pelapor?.nama} · {selectedTicket.modul} · <LencanaPrioritas prioritas={selectedTicket.prioritas} />
                            </p>
                            <p className="mt-3 whitespace-pre-line break-words rounded-lg border border-slate-200 bg-white p-3 text-sm text-slate-700">
                                {selectedTicket.deskripsi}
                            </p>
                            <h4 className="mb-3 mt-5 text-xs font-bold uppercase tracking-wide text-slate-500">Riwayat Penanganan</h4>
                            <TimelineRiwayat riwayats={selectedTicket.riwayats} />
                        </div>

                        {/* Form / keterangan */}
                        <div className="flex w-full flex-col p-5 md:w-[400px]">
                            <div className="mb-5 flex items-center justify-between border-b pb-3">
                                <h3 className="text-lg font-bold text-slate-900">{selectedTicket.boleh_tangani ? "Update Tiket" : "Detail Tiket"}</h3>
                                <button type="button" onClick={closeModal} aria-label="Tutup" className="hidden text-2xl leading-none text-slate-400 hover:text-slate-700 md:block">
                                    &times;
                                </button>
                            </div>

                            {!selectedTicket.boleh_tangani ? (
                                <div className="rounded-lg border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                                    <BilahProgres status={selectedTicket.status} persen={selectedTicket.persentase_progress} />
                                    <p className="mt-3">
                                        {STATUS_FINAL.includes(selectedTicket.status)
                                            ? "Tiket sudah final dan tidak dapat diubah lagi. Bila kendala muncul lagi, pelapor membuat tiket baru."
                                            : "Tiket ini Anda laporkan sendiri, jadi ditangani petugas lain."}
                                    </p>
                                    <button type="button" onClick={closeModal} className="mt-4 w-full rounded-lg bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-200">
                                        Tutup
                                    </button>
                                </div>
                            ) : (
                                <form onSubmit={handleSubmit} className="flex flex-1 flex-col space-y-5">
                                    <div>
                                        <label htmlFor="status-tiket" className="mb-1 block text-sm font-bold text-slate-700">Status Kendala</label>
                                        <select
                                            id="status-tiket"
                                            value={data.status}
                                            onChange={(e) => pilihStatus(e.target.value)}
                                            className="block w-full rounded-lg border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-[#431D6D] focus:ring-[#431D6D]"
                                        >
                                            {(TRANSISI[selectedTicket.status] ?? []).map((status) => (
                                                <option key={status} value={status}>{LABEL_STATUS[status]}</option>
                                            ))}
                                        </select>
                                        <p className="mt-1 text-[11px] text-slate-500">Selesai dan Ditolak bersifat final: tiket tidak dapat diubah lagi.</p>
                                        {errors.status && <p className="mt-1 text-xs text-rose-600">{errors.status}</p>}
                                    </div>

                                    <div>
                                        <label htmlFor="progres-tiket" className="mb-2 flex justify-between text-sm font-bold text-slate-700">
                                            <span>Progres Pengerjaan</span>
                                            <span className="text-[#431D6D]">{data.persentase_progress}%</span>
                                        </label>
                                        <input
                                            id="progres-tiket"
                                            type="range"
                                            min="0"
                                            max={data.status === "Diproses" ? 95 : 100}
                                            step="5"
                                            value={data.persentase_progress}
                                            disabled={data.status !== "Diproses"}
                                            onChange={(e) =>
                                                setData("persentase_progress", Math.max(Number(e.target.value), selectedTicket.persentase_progress))
                                            }
                                            className="h-2 w-full cursor-pointer appearance-none rounded-lg bg-slate-200 accent-[#431D6D] disabled:cursor-not-allowed disabled:opacity-50"
                                        />
                                        {errors.persentase_progress && <p className="mt-1 text-xs text-rose-600">{errors.persentase_progress}</p>}
                                    </div>

                                    <div className="flex-1">
                                        <label htmlFor="catatan-tiket" className="mb-1 block text-sm font-bold text-slate-700">
                                            {data.status === "Ditolak" ? "Alasan Penolakan" : "Catatan Teknisi"} <span className="text-rose-500">*</span>
                                        </label>
                                        <textarea
                                            id="catatan-tiket"
                                            rows="4"
                                            maxLength={500}
                                            value={data.catatan}
                                            onChange={(e) => setData("catatan", e.target.value)}
                                            placeholder={data.status === "Ditolak" ? "Tuliskan alasan tiket ditolak..." : "Tuliskan apa yang sudah dikerjakan..."}
                                            className="block w-full resize-none rounded-lg border-slate-300 bg-slate-50 text-sm shadow-sm focus:border-[#431D6D] focus:ring-[#431D6D]"
                                        />
                                        {errors.catatan && <p className="mt-1 text-xs text-rose-600">{errors.catatan}</p>}
                                    </div>

                                    <div className="flex justify-end gap-3 border-t pt-4">
                                        <button type="button" onClick={closeModal} className="rounded-lg bg-slate-100 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-200">
                                            Batal
                                        </button>
                                        <button type="submit" disabled={processing} className="rounded-lg bg-[#2A164E] px-4 py-2 text-sm font-semibold text-white shadow hover:bg-[#431D6D] disabled:opacity-50">
                                            {processing ? "Menyimpan..." : "Simpan Update"}
                                        </button>
                                    </div>
                                </form>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </AuthenticatedLayout>
    );
}
