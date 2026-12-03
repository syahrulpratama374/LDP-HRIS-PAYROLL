import React from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, useForm, usePage } from "@inertiajs/react";
import InputRupiah from "@/Components/InputRupiah";
import InputLabel from "@/Components/InputLabel";
import TextInput from "@/Components/TextInput";
import PrimaryButton from "@/Components/PrimaryButton";
import InputError from "@/Components/InputError";

const BPJS_PERSEN = [
    ["Karyawan (dipotong dari gaji)", [
        ["bpjs_jht_karyawan", "JHT"],
        ["bpjs_jp_karyawan", "JP"],
        ["bpjs_kes_karyawan", "BPJS Kesehatan"],
    ]],
    ["Perusahaan (tidak memotong gaji)", [
        ["bpjs_jht_perusahaan", "JHT"],
        ["bpjs_jp_perusahaan", "JP (0 = tidak dihitung)"],
        ["bpjs_kes_perusahaan", "BPJS Kesehatan"],
        ["bpjs_jkk_perusahaan", "JKK"],
        ["bpjs_jkm_perusahaan", "JKM"],
    ]],
];

const BPJS_BATAS = [
    ["bpjs_batas_upah_jp", "Batas Upah JP (Rp)"],
    ["bpjs_batas_upah_kes", "Batas Upah BPJS Kesehatan (Rp)"],
];

const KUNCI_BPJS = [...BPJS_PERSEN.flatMap(([, daftar]) => daftar.map(([kunci]) => kunci)), ...BPJS_BATAS.map(([kunci]) => kunci)];

export default function Index({ auth, pengaturan }) {
    const { flash } = usePage().props;

    const { data, setData, post, processing, errors } = useForm({
        koordinat_kantor: pengaturan.koordinat_kantor || "",
        radius_absensi: pengaturan.radius_absensi || "",
        jam_masuk_operasional: pengaturan.jam_masuk_operasional || "",
        toleransi_keterlambatan: pengaturan.toleransi_keterlambatan || "",
        buka_absen_menit: pengaturan.buka_absen_menit ?? "60",
        batas_approval_finance: pengaturan.batas_approval_finance || "",
        maksimal_kasbon_finance:
            pengaturan.maksimal_kasbon_finance || "5000000",
        maksimal_kasbon_divisi: pengaturan.maksimal_kasbon_divisi || "1000000",
        nama_hc_manager: pengaturan.nama_hc_manager ?? "",
        ...Object.fromEntries(KUNCI_BPJS.map((kunci) => [kunci, pengaturan[kunci] ?? ""])),
    });

    const handleSubmit = (e) => {
        e.preventDefault();
        post(route("admin.pengaturan.store"), { preserveScroll: true });
    };

    return (
        <AuthenticatedLayout
            user={auth.user}
            header={
                <h2 className="font-semibold text-xl text-gray-800">
                    Pengaturan Parameter Sistem
                </h2>
            }
        >
            <Head title="Pengaturan Sistem" />

            <div className="py-8">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8">
                    {flash?.success && (
                        <div className="mb-4 p-4 bg-green-100 border border-green-400 text-green-700 rounded">
                            {flash.success}
                        </div>
                    )}
                    {flash?.error && (
                        <div role="alert" className="mb-4 p-4 bg-red-50 border border-red-300 text-red-700 rounded">
                            {flash.error}
                        </div>
                    )}

                    <form
                        onSubmit={handleSubmit}
                        className="bg-white p-6 shadow sm:rounded-lg border-t-4 border-indigo-600 space-y-6"
                    >
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            {/* BLOK ABSENSI & LOKASI */}
                            <div className="space-y-4 p-4 bg-gray-50 rounded-lg border">
                                <h3 className="font-bold text-gray-700 border-b pb-2">
                                    Konfigurasi Absensi & Lokasi
                                </h3>
                                <div>
                                    <InputLabel value="Koordinat Kantor (Lat, Long)" />
                                    <TextInput
                                        type="text"
                                        className="mt-1 block w-full text-sm"
                                        value={data.koordinat_kantor}
                                        onChange={(e) =>
                                            setData(
                                                "koordinat_kantor",
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <p className="text-[10px] text-gray-500 mt-1">
                                        Contoh: -7.795580, 110.369490
                                    </p>
                                    <InputError message={errors.koordinat_kantor} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel value="Radius Absensi (Meter)" />
                                    <TextInput
                                        type="number"
                                        className="mt-1 block w-full text-sm"
                                        value={data.radius_absensi}
                                        onChange={(e) =>
                                            setData(
                                                "radius_absensi",
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={errors.radius_absensi} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel value="Jam Masuk Standar (Reguler)" />
                                    <TextInput
                                        type="time"
                                        className="mt-1 block w-full text-sm"
                                        value={data.jam_masuk_operasional}
                                        onChange={(e) =>
                                            setData(
                                                "jam_masuk_operasional",
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={errors.jam_masuk_operasional} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel value="Toleransi Terlambat (Menit)" />
                                    <TextInput
                                        type="number"
                                        className="mt-1 block w-full text-sm"
                                        value={data.toleransi_keterlambatan}
                                        onChange={(e) =>
                                            setData(
                                                "toleransi_keterlambatan",
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={errors.toleransi_keterlambatan} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel value="Buka Absen Shift (Menit sebelum jam masuk)" />
                                    <TextInput
                                        type="number"
                                        min="0"
                                        max="240"
                                        className="mt-1 block w-full text-sm"
                                        value={data.buka_absen_menit}
                                        onChange={(e) =>
                                            setData(
                                                "buka_absen_menit",
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <p className="text-[10px] text-gray-500 mt-1">
                                        Hanya untuk departemen shift (roster). 0–240 menit; contoh 60 = Shift Pagi 07:00 bisa clock-in mulai 06:00.
                                    </p>
                                    <InputError message={errors.buka_absen_menit} className="mt-1" />
                                </div>
                            </div>

                            {/* BLOK FINANCE & HR */}
                            <div className="space-y-4 p-4 bg-gray-50 rounded-lg border">
                                <h3 className="font-bold text-gray-700 border-b pb-2">
                                    Konfigurasi Finance & HR
                                </h3>
                                <div>
                                    <InputLabel value="Limit Maksimal Kasbon Finance (Rp)" />
                                    <InputRupiah value={data.maksimal_kasbon_finance} onChange={(v) => setData("maksimal_kasbon_finance", v)} wrapperClassName="mt-1" className="text-sm" />
                                    <InputError message={errors.maksimal_kasbon_finance} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel value="Limit Maksimal Kasbon Divisi (Rp)" />
                                    <InputRupiah value={data.maksimal_kasbon_divisi} onChange={(v) => setData("maksimal_kasbon_divisi", v)} wrapperClassName="mt-1" className="text-sm" />
                                    <InputError message={errors.maksimal_kasbon_divisi} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel value="Batas Approval Direktur SPJ / Finance (Rp) (belum dipakai)" />
                                    <p className="text-[10px] text-gray-500 mt-1">Belum dibaca sistem; akan diputuskan bersama alur approval Direktur.</p>
                                    <InputRupiah value={data.batas_approval_finance} onChange={(v) => setData("batas_approval_finance", v)} wrapperClassName="mt-1" className="text-sm" />
                                    <InputError message={errors.batas_approval_finance} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel htmlFor="nama_hc_manager" value="Nama HC Manager (tanda tangan slip gaji)" />
                                    <TextInput
                                        id="nama_hc_manager"
                                        type="text"
                                        maxLength={100}
                                        className="mt-1 block w-full text-sm"
                                        value={data.nama_hc_manager}
                                        onChange={(e) => setData("nama_hc_manager", e.target.value)}
                                    />
                                    <p className="text-[10px] text-gray-500 mt-1">Kosongkan bila slip ditandatangani basah tanpa nama tercetak.</p>
                                    <InputError message={errors.nama_hc_manager} className="mt-1" />
                                </div>
                                <div>
                                    <InputLabel value="Jatah Cuti Tahunan Default (Hari)" />
                                    <p className="mt-1 text-sm text-gray-600">
                                        Diatur oleh HC di halaman{" "}
                                        <Link
                                            href={route("hc.cuti.index")}
                                            className="font-semibold text-indigo-600 underline hover:text-indigo-800"
                                        >
                                            Cuti Default &amp; Hari Libur
                                        </Link>
                                        .
                                    </p>
                                </div>
                            </div>
                        </div>

                        {/* BLOK BPJS */}
                        <div className="space-y-4 p-4 bg-gray-50 rounded-lg border">
                            <h3 className="font-bold text-gray-700 border-b pb-2">
                                Iuran BPJS
                            </h3>
                            <p className="text-[11px] text-gray-500">
                                Persen dari upah (maks. 2 angka di belakang titik, contoh 0.54). Iuran JP dan BPJS Kesehatan dihitung dari upah setinggi-tingginya batas upah.
                            </p>
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                {BPJS_PERSEN.map(([judul, daftar]) => (
                                    <div key={judul} className="space-y-3">
                                        <p className="text-sm font-semibold text-gray-600">{judul}</p>
                                        {daftar.map(([kunci, label]) => (
                                            <div key={kunci}>
                                                <InputLabel htmlFor={kunci} value={`${label} (%)`} />
                                                <TextInput
                                                    id={kunci}
                                                    type="number"
                                                    min="0"
                                                    max="100"
                                                    step="0.01"
                                                    className="mt-1 block w-full text-sm"
                                                    value={data[kunci]}
                                                    onChange={(e) => setData(kunci, e.target.value)}
                                                />
                                                <InputError message={errors[kunci]} className="mt-1" />
                                            </div>
                                        ))}
                                    </div>
                                ))}
                            </div>
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                {BPJS_BATAS.map(([kunci, label]) => (
                                    <div key={kunci}>
                                        <InputLabel value={label} />
                                        <InputRupiah value={data[kunci]} onChange={(v) => setData(kunci, v)} wrapperClassName="mt-1" className="text-sm" />
                                        <InputError message={errors[kunci]} className="mt-1" />
                                    </div>
                                ))}
                            </div>
                        </div>

                        <div className="flex justify-end pt-4 border-t">
                            <PrimaryButton
                                disabled={processing}
                                className="!bg-indigo-600 hover:!bg-indigo-700"
                            >
                                {processing
                                    ? "Menyimpan..."
                                    : "Simpan Pengaturan"}
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
