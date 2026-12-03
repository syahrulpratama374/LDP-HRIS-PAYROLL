import { useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import ConfirmDialog from "@/Components/ConfirmDialog";
import { Head, useForm, usePage } from "@inertiajs/react";
import PrimaryButton from "@/Components/PrimaryButton";
import InputLabel from "@/Components/InputLabel";
import TextInput from "@/Components/TextInput";
import InputError from "@/Components/InputError";
import InputRupiah from "@/Components/InputRupiah";

const pilihan = "mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500";

function nilaiAwal(aturan) {
    return {
        is_aktif: Boolean(aturan?.is_aktif),
        metode: aturan?.metode ?? "nominal",
        satuan: aturan?.satuan ?? "per_hari",
        nilai: aturan?.nilai !== undefined && aturan?.nilai !== null ? String(Number(aturan.nilai)) : "",
        dasar_persentase: aturan?.dasar_persentase ?? "",
        hitung_terlambat_dari: aturan?.hitung_terlambat_dari ?? "",
        batas_maks_bulanan:
            aturan?.batas_maks_bulanan !== undefined && aturan?.batas_maks_bulanan !== null
                ? String(Math.round(Number(aturan.batas_maks_bulanan)))
                : "",
        keterangan: aturan?.keterangan ?? "",
    };
}

function FormAturan({ status, aturan, opsi }) {
    const bermenit = opsi.status_bermenit.includes(status);
    const { data, setData, transform, post, put, processing, errors } = useForm({
        status_kehadiran: status,
        ...nilaiAwal(aturan),
        ...(bermenit && !aturan ? { hitung_terlambat_dari: "batas_toleransi" } : {}),
    });
    const persen = data.metode === "persentase";
    const tersimpanAktif = Boolean(aturan?.is_aktif);
    const [konfirmasiAktif, setKonfirmasiAktif] = useState(false);
    // Pesan hasil simpan ditampilkan di dekat tombol: pesan flash di atas halaman sering di luar layar
    const [pesanSimpan, setPesanSimpan] = useState(null);

    // Menyalakan aturan berarti memotong gaji: minta konfirmasi dulu. Mematikan tidak perlu konfirmasi.
    const ubahSaklar = () => {
        if (data.is_aktif) {
            setData("is_aktif", false);
        } else {
            setKonfirmasiAktif(true);
        }
    };

    // Kolom yang tidak berlaku dikirim kosong agar tidak ditolak validasi kombinasi
    transform((d) => ({
        ...d,
        satuan: bermenit ? d.satuan : "per_hari",
        dasar_persentase: persen ? d.dasar_persentase || null : null,
        hitung_terlambat_dari: bermenit ? d.hitung_terlambat_dari || null : null,
        batas_maks_bulanan: d.batas_maks_bulanan === "" ? null : d.batas_maks_bulanan,
        keterangan: d.keterangan || null,
    }));

    const simpan = (e) => {
        e.preventDefault();
        const opsiKirim = {
            preserveScroll: true,
            onStart: () => setPesanSimpan(null),
            onSuccess: (halaman) => setPesanSimpan(halaman.props.flash?.success ?? "Tersimpan."),
        };
        if (aturan) {
            put(route("admin.potongan-absensi.update", aturan.id), opsiKirim);
        } else {
            post(route("admin.potongan-absensi.store"), opsiKirim);
        }
    };

    return (
        <form onSubmit={simpan} className="space-y-4 rounded-lg border bg-white p-5 shadow-sm" data-status={status}>
            <div className="flex flex-wrap items-center justify-between gap-3 border-b pb-3">
                <div className="flex items-center gap-3">
                    <h3 className="text-base font-bold text-gray-800">{status}</h3>
                    {aturan && (
                        <span
                            data-lencana-status={tersimpanAktif ? "aktif" : "nonaktif"}
                            className={`rounded-full px-2.5 py-0.5 text-xs font-bold tracking-wide ${
                                tersimpanAktif ? "bg-emerald-100 text-emerald-800 ring-1 ring-emerald-300" : "bg-gray-100 text-gray-600 ring-1 ring-gray-300"
                            }`}
                        >
                            {tersimpanAktif ? "AKTIF" : "NONAKTIF"}
                        </span>
                    )}
                </div>
                <div className="flex items-center gap-2">
                    <span id={`label-aktif-${status}`} className="text-sm font-medium text-gray-700">
                        Aktif
                    </span>
                    <button
                        type="button"
                        role="switch"
                        aria-checked={data.is_aktif}
                        aria-labelledby={`label-aktif-${status}`}
                        data-saklar-aktif={status}
                        onClick={ubahSaklar}
                        className={`relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 ${
                            data.is_aktif ? "bg-emerald-600" : "bg-gray-300"
                        }`}
                    >
                        <span
                            className={`inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform ${
                                data.is_aktif ? "translate-x-5" : "translate-x-0.5"
                            }`}
                        />
                    </button>
                </div>
                {data.is_aktif !== tersimpanAktif && aturan && (
                    <p className="w-full text-xs font-medium text-amber-700">
                        Status belum disimpan: klik "Simpan {status}" agar {data.is_aktif ? "aturan aktif" : "aturan nonaktif"}.
                    </p>
                )}
            </div>

            <ConfirmDialog
                show={konfirmasiAktif}
                title={`Aktifkan potongan ${status}?`}
                message="Aturan ini akan memotong gaji pada payroll Draft berikutnya. Lanjutkan?"
                confirmLabel="Ya, Aktifkan"
                variant="success"
                onConfirm={() => {
                    setData("is_aktif", true);
                    setKonfirmasiAktif(false);
                }}
                onClose={() => setKonfirmasiAktif(false)}
            />

            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <InputLabel htmlFor={`metode-${status}`} value="Metode" />
                    <select id={`metode-${status}`} className={pilihan} value={data.metode} onChange={(e) => setData("metode", e.target.value)}>
                        {Object.entries(opsi.metode).map(([k, label]) => (
                            <option key={k} value={k}>{label}</option>
                        ))}
                    </select>
                    <InputError message={errors.metode} className="mt-1" />
                </div>
                <div>
                    <InputLabel htmlFor={`satuan-${status}`} value="Satuan" />
                    <select
                        id={`satuan-${status}`}
                        className={pilihan}
                        value={bermenit ? data.satuan : "per_hari"}
                        disabled={!bermenit}
                        onChange={(e) => setData("satuan", e.target.value)}
                    >
                        {Object.entries(opsi.satuan)
                            .filter(([k]) => bermenit || k === "per_hari")
                            .map(([k, label]) => (
                                <option key={k} value={k}>{label}</option>
                            ))}
                    </select>
                    {!bermenit && <p className="mt-1 text-[11px] text-gray-500">{status} hanya dihitung per hari.</p>}
                    <InputError message={errors.satuan} className="mt-1" />
                </div>
                <div>
                    <InputLabel htmlFor={`nilai-${status}`} value={persen ? "Nilai (%)" : "Nilai (Rp)"} />
                    {persen ? (
                        <TextInput
                            id={`nilai-${status}`}
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                            className="mt-1 block w-full text-sm"
                            value={data.nilai}
                            onChange={(e) => setData("nilai", e.target.value)}
                        />
                    ) : (
                        <InputRupiah id={`nilai-${status}`} value={data.nilai} onChange={(v) => setData("nilai", v)} wrapperClassName="mt-1" className="text-sm" />
                    )}
                    <InputError message={errors.nilai} className="mt-1" />
                </div>
                {persen && (
                    <div>
                        <InputLabel htmlFor={`dasar-${status}`} value="Dasar persentase" />
                        <select id={`dasar-${status}`} className={pilihan} value={data.dasar_persentase} onChange={(e) => setData("dasar_persentase", e.target.value)}>
                            <option value="">-- Pilih --</option>
                            {Object.entries(opsi.dasar_persentase).map(([k, label]) => (
                                <option key={k} value={k}>{label}</option>
                            ))}
                        </select>
                        <p className="mt-1 text-[11px] text-gray-500">Gaji harian = dasar / jumlah hari kalender bulan itu.</p>
                        <InputError message={errors.dasar_persentase} className="mt-1" />
                    </div>
                )}
                {bermenit && (
                    <div>
                        <InputLabel htmlFor={`hitung-${status}`} value="Keterlambatan dihitung" />
                        <select id={`hitung-${status}`} className={pilihan} value={data.hitung_terlambat_dari} onChange={(e) => setData("hitung_terlambat_dari", e.target.value)}>
                            {Object.entries(opsi.hitung_terlambat_dari).map(([k, label]) => (
                                <option key={k} value={k}>{label}</option>
                            ))}
                        </select>
                        <InputError message={errors.hitung_terlambat_dari} className="mt-1" />
                    </div>
                )}
                <div>
                    <InputLabel htmlFor={`batas-${status}`} value="Batas maksimal per bulan (Rp, opsional)" />
                    <InputRupiah id={`batas-${status}`} value={data.batas_maks_bulanan} onChange={(v) => setData("batas_maks_bulanan", v)} wrapperClassName="mt-1" className="text-sm" />
                    <InputError message={errors.batas_maks_bulanan} className="mt-1" />
                </div>
                <div className="md:col-span-2">
                    <InputLabel htmlFor={`ket-${status}`} value="Keterangan" />
                    <TextInput id={`ket-${status}`} className="mt-1 block w-full text-sm" maxLength={255} value={data.keterangan} onChange={(e) => setData("keterangan", e.target.value)} />
                    <InputError message={errors.keterangan} className="mt-1" />
                </div>
            </div>

            <div className="flex items-center justify-end gap-3">
                {pesanSimpan && (
                    <p role="status" data-pesan-simpan={status} className="text-sm font-medium text-emerald-700">
                        {pesanSimpan}
                    </p>
                )}
                <PrimaryButton disabled={processing}>{processing ? "Menyimpan..." : aturan ? `Simpan ${status}` : `Tambah ${status}`}</PrimaryButton>
            </div>
        </form>
    );
}

export default function Index({ aturan, statusBelumAda, opsi }) {
    const { flash } = usePage().props;

    return (
        <AuthenticatedLayout
            header={<h2 className="text-xl font-semibold leading-tight text-gray-800">Master Data - Potongan Absensi</h2>}
        >
            <Head title="Master Potongan Absensi" />

            <div className="mx-auto max-w-4xl space-y-6 py-8 sm:px-6 lg:px-8">
                <div className="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                    Aturan yang <strong>nonaktif</strong> tidak memotong gaji. Perubahan berlaku pada payroll Draft yang dihitung berikutnya
                    dan dicatat di Audit Trail. Aturan tidak dapat dihapus; nonaktifkan bila tidak dipakai.
                </div>
                {flash?.success && <div className="rounded border border-green-300 bg-green-50 p-3 text-sm text-green-700">{flash.success}</div>}
                {flash?.error && (
                    <div role="alert" className="rounded border border-red-300 bg-red-50 p-3 text-sm text-red-700">
                        {flash.error}
                    </div>
                )}

                {aturan.map((a) => (
                    <FormAturan key={a.id} status={a.status_kehadiran} aturan={a} opsi={opsi} />
                ))}
                {statusBelumAda.map((s) => (
                    <FormAturan key={s} status={s} aturan={null} opsi={opsi} />
                ))}
            </div>
        </AuthenticatedLayout>
    );
}
