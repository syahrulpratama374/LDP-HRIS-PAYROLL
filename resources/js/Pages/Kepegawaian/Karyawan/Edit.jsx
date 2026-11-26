import React from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, useForm } from "@inertiajs/react";
import PrimaryButton from "@/Components/PrimaryButton";
import SecondaryButton from "@/Components/SecondaryButton";
import InputLabel from "@/Components/InputLabel";
import TextInput from "@/Components/TextInput";
import InputError from "@/Components/InputError";

export default function Edit({
    karyawan,
    departemens = [],
    jabatans = [],
    golongans = [],
    ptkps = [],
    roles = [],
    atasans = [],
    kembaliUrl,
}) {
    const { data, setData, put, processing, errors } = useForm({
        nik_internal: karyawan.nik_internal || "",
        nama_lengkap: karyawan.nama_lengkap || "",
        tempat_lahir: karyawan.tempat_lahir || "",
        tgl_lahir: karyawan.tgl_lahir || "",
        agama: karyawan.agama || "Islam",
        status_pernikahan: karyawan.status_pernikahan || "Belum Kawin",
        email_kantor: karyawan.email_kantor || "",
        no_telp: karyawan.no_telp || "",
        tgl_bergabung: karyawan.tgl_bergabung || "",
        departemen_id: karyawan.departemen_id || "",
        jabatan_id: karyawan.jabatan_id || "",
        nama_posisi: karyawan.nama_posisi || "",
        golongan_id: karyawan.golongan_id || "",
        ptkp_id: karyawan.ptkp_id || "",
        jenis_kelamin: karyawan.jenis_kelamin || "Laki-laki",
        alamat_ktp: karyawan.alamat_ktp || "",
        alamat_domisili: karyawan.alamat_domisili || "",
        nama_kontak_darurat: karyawan.nama_kontak_darurat || "",
        no_telp_darurat: karyawan.no_telp_darurat || "",
        atasan_id: karyawan.atasan_id || "",
        no_ktp: karyawan.no_ktp || "",
        npwp: karyawan.npwp || "",
        no_rek_bca: karyawan.no_rek_bca || "",
        no_bpjs_kesehatan: karyawan.no_bpjs_kesehatan || "",
        no_bpjs_ketenagakerjaan: karyawan.no_bpjs_ketenagakerjaan || "",
        status_aktif:
            karyawan.status_aktif === 1 || karyawan.status_aktif === true,

        // Normalisasi data boolean untuk tanggungan BPJS
        keluargas: (karyawan.keluargas || []).map((k) => ({
            ...k,
            status_tanggungan_bpjs:
                k.status_tanggungan_bpjs === 1 ||
                k.status_tanggungan_bpjs === true,
        })),
    });

    const addKeluarga = () => {
        setData("keluargas", [
            ...data.keluargas,
            {
                jenis_relasi: "Istri",
                nama_anggota: "",
                nik_keluarga: "",
                tgl_lahir: "",
                jenis_kelamin: "Perempuan",
                status_tanggungan_bpjs: false,
            },
        ]);
    };

    const removeKeluarga = (index) => {
        setData(
            "keluargas",
            data.keluargas.filter((_, i) => i !== index),
        );
    };

    const handleKeluargaChange = (index, field, value) => {
        const updatedKeluargas = data.keluargas.map((item, i) => {
            if (i === index) {
                return { ...item, [field]: value };
            }
            return item;
        });
        setData("keluargas", updatedKeluargas);
    };

    const submit = (e) => {
        e.preventDefault();
        put(route("karyawan.update", karyawan.id));
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 leading-tight">
                    Edit Data Karyawan
                </h2>
            }
        >
            <Head title="Edit Karyawan" />

            <div className="py-12">
                <div className="max-w-7xl mx-auto sm:px-6 lg:px-8">
                    <div className="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6">
                        {errors.error && (
                            <div className="mb-4 p-4 bg-red-100 text-red-700 rounded-md border border-red-200">
                                <strong>Gagal!</strong> {errors.error}
                            </div>
                        )}

                        <form onSubmit={submit} className="space-y-8">
                            {/* SECTION 1: Biodata Diri */}
                            <div>
                                <h3 className="text-lg font-bold text-gray-700 border-b pb-2 mb-4">
                                    Biodata Diri
                                </h3>
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <InputLabel value="NIK Internal" />
                                        <TextInput
                                            className="mt-1 block w-full bg-gray-50"
                                            value={data.nik_internal}
                                            onChange={(e) =>
                                                setData(
                                                    "nik_internal",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={errors.nik_internal}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Nama Lengkap" />
                                        <TextInput
                                            className="mt-1 block w-full"
                                            value={data.nama_lengkap}
                                            onChange={(e) =>
                                                setData(
                                                    "nama_lengkap",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={errors.nama_lengkap}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Jenis Kelamin" />
                                        <select
                                            className="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                            value={data.jenis_kelamin}
                                            onChange={(e) =>
                                                setData(
                                                    "jenis_kelamin",
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="Laki-laki">
                                                Laki-laki
                                            </option>
                                            <option value="Perempuan">
                                                Perempuan
                                            </option>
                                        </select>
                                        <InputError
                                            message={errors.jenis_kelamin}
                                        />
                                    </div>
                                    <div className="grid grid-cols-2 gap-4">
                                        <div>
                                            <InputLabel value="Tempat Lahir" />
                                            <TextInput
                                                className="mt-1 block w-full"
                                                value={data.tempat_lahir}
                                                onChange={(e) =>
                                                    setData(
                                                        "tempat_lahir",
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={errors.tempat_lahir}
                                            />
                                        </div>
                                        <div>
                                            <InputLabel value="Tanggal Lahir" />
                                            <TextInput
                                                type="date"
                                                className="mt-1 block w-full"
                                                value={data.tgl_lahir}
                                                onChange={(e) =>
                                                    setData(
                                                        "tgl_lahir",
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <InputError
                                                message={errors.tgl_lahir}
                                            />
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-2 gap-4">
                                        <div>
                                            <InputLabel value="Agama" />
                                            <select
                                                className="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                                value={data.agama}
                                                onChange={(e) =>
                                                    setData(
                                                        "agama",
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                <option value="Islam">
                                                    Islam
                                                </option>
                                                <option value="Kristen">
                                                    Kristen
                                                </option>
                                                <option value="Katolik">
                                                    Katolik
                                                </option>
                                                <option value="Hindu">
                                                    Hindu
                                                </option>
                                                <option value="Buddha">
                                                    Buddha
                                                </option>
                                                <option value="Konghucu">
                                                    Konghucu
                                                </option>
                                            </select>
                                            <InputError
                                                message={errors.agama}
                                            />
                                        </div>
                                        <div>
                                            <InputLabel value="Status Pernikahan" />
                                            <select
                                                className="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                                value={data.status_pernikahan}
                                                onChange={(e) =>
                                                    setData(
                                                        "status_pernikahan",
                                                        e.target.value,
                                                    )
                                                }
                                            >
                                                <option value="Belum Kawin">
                                                    Belum Kawin
                                                </option>
                                                <option value="Kawin">
                                                    Kawin
                                                </option>
                                                <option value="Cerai Hidup">
                                                    Cerai Hidup
                                                </option>
                                                <option value="Cerai Mati">
                                                    Cerai Mati
                                                </option>
                                            </select>
                                            <InputError
                                                message={
                                                    errors.status_pernikahan
                                                }
                                            />
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 col-span-1 md:col-span-2">
                                        <div>
                                            <InputLabel value="Alamat Sesuai KTP" />
                                            <textarea
                                                className="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                                rows="3"
                                                value={data.alamat_ktp}
                                                onChange={(e) =>
                                                    setData(
                                                        "alamat_ktp",
                                                        e.target.value,
                                                    )
                                                }
                                            ></textarea>
                                            <InputError
                                                message={errors.alamat_ktp}
                                            />
                                        </div>
                                        <div>
                                            <InputLabel value="Alamat Domisili" />
                                            <textarea
                                                className="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                                rows="3"
                                                value={data.alamat_domisili}
                                                onChange={(e) =>
                                                    setData(
                                                        "alamat_domisili",
                                                        e.target.value,
                                                    )
                                                }
                                            ></textarea>
                                            <InputError
                                                message={errors.alamat_domisili}
                                            />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            {/* SECTION 2: Penempatan & Hak Akses */}
                            <div>
                                <h3 className="text-lg font-bold text-gray-700 border-b pb-2 mb-4">
                                    Penempatan & Hak Akses
                                </h3>
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <InputLabel value="Email Kantor" />
                                        <TextInput
                                            type="email"
                                            className="mt-1 block w-full"
                                            value={data.email_kantor}
                                            onChange={(e) =>
                                                setData(
                                                    "email_kantor",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={errors.email_kantor}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="No. Telepon" />
                                        <TextInput
                                            className="mt-1 block w-full"
                                            value={data.no_telp}
                                            onChange={(e) =>
                                                setData(
                                                    "no_telp",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError message={errors.no_telp} />
                                    </div>
                                    <div>
                                        <InputLabel value="Melapor Kepada (Atasan Langsung)" />
                                        <select
                                            className="mt-1 block w-full border-blue-300 bg-blue-50 rounded-md font-semibold text-blue-900 shadow-sm"
                                            value={data.atasan_id}
                                            onChange={(e) =>
                                                setData(
                                                    "atasan_id",
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                -- Kosongkan Jika CEO / BOD --
                                            </option>
                                            {atasans
                                                .filter(
                                                    (a) => a.id !== karyawan.id,
                                                )
                                                .map((a) => (
                                                    <option
                                                        key={a.id}
                                                        value={a.id}
                                                    >
                                                        {a.nik_internal} -{" "}
                                                        {a.nama_lengkap}
                                                    </option>
                                                ))}
                                        </select>
                                        <InputError
                                            message={errors.atasan_id}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Departemen" />
                                        <select
                                            className="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                            value={data.departemen_id}
                                            onChange={(e) =>
                                                setData(
                                                    "departemen_id",
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            {departemens.map((d) => (
                                                <option key={d.id} value={d.id}>
                                                    {d.nama_departemen}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <InputLabel value="Jabatan" />
                                        <select
                                            className="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                            value={data.jabatan_id}
                                            onChange={(e) =>
                                                setData(
                                                    "jabatan_id",
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            {jabatans.map((j) => (
                                                <option key={j.id} value={j.id}>
                                                    {j.nama_jabatan}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <InputLabel value="Nama Posisi (sesuai bagan)" />
                                        <TextInput
                                            className="mt-1 block w-full"
                                            value={data.nama_posisi}
                                            onChange={(e) =>
                                                setData("nama_posisi", e.target.value)
                                            }
                                            placeholder="Mis. Head of Artistic - Creative Team"
                                        />
                                        <p className="text-xs text-gray-400 mt-1">
                                            Dipakai di dokumen (mis. PDF SPJ). Kosong = memakai nama jabatan.
                                        </p>
                                        <InputError message={errors.nama_posisi} />
                                    </div>
                                    <div>
                                        <InputLabel value="Golongan Gaji" />
                                        <select
                                            className="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                            value={data.golongan_id}
                                            onChange={(e) =>
                                                setData(
                                                    "golongan_id",
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            {golongans.map((g) => (
                                                <option key={g.id} value={g.id}>
                                                    {g.kode_golongan} -{" "}
                                                    {g.nama_golongan}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <InputLabel value="Status PTKP (Pajak PPh 21)" />
                                        <select
                                            className="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                            value={data.ptkp_id}
                                            onChange={(e) =>
                                                setData(
                                                    "ptkp_id",
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            {ptkps.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.kode_ptkp} -{" "}
                                                    {p.deskripsi}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div>
                                        <InputLabel value="Tanggal Bergabung" />
                                        <TextInput
                                            type="date"
                                            className="mt-1 block w-full"
                                            value={data.tgl_bergabung}
                                            onChange={(e) =>
                                                setData(
                                                    "tgl_bergabung",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="Status Karyawan" />
                                        <select
                                            className="mt-1 block w-full border-gray-300 rounded-md font-bold shadow-sm"
                                            value={data.status_aktif.toString()}
                                            onChange={(e) =>
                                                setData(
                                                    "status_aktif",
                                                    e.target.value === "true",
                                                )
                                            }
                                        >
                                            <option
                                                value="true"
                                                className="text-green-600"
                                            >
                                                Aktif Bekerja
                                            </option>
                                            <option
                                                value="false"
                                                className="text-red-600"
                                            >
                                                Non-Aktif / Resign
                                            </option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            {/* SECTION 3: Data Anggota Keluarga */}
                            <div className="pt-6 border-t border-gray-200">
                                <div className="flex justify-between items-center mb-4">
                                    <h3 className="text-lg font-bold text-gray-700">
                                        Data Anggota Keluarga & Tanggungan BPJS
                                    </h3>
                                    <button
                                        type="button"
                                        onClick={addKeluarga}
                                        className="px-3 py-1 bg-green-600 text-white rounded-md text-sm font-semibold hover:bg-green-700 transition"
                                    >
                                        + Tambah Anggota Keluarga
                                    </button>
                                </div>

                                {data.keluargas.length === 0 ? (
                                    <p className="text-sm text-gray-500 italic bg-gray-50 p-4 rounded-md border text-center">
                                        Belum ada data anggota keluarga yang
                                        ditambahkan.
                                    </p>
                                ) : (
                                    <div className="space-y-4">
                                        {data.keluargas.map((kel, idx) => (
                                            <div
                                                key={idx}
                                                className="p-4 border border-gray-200 rounded-md bg-gray-50 grid grid-cols-1 md:grid-cols-6 gap-3 items-end"
                                            >
                                                <div>
                                                    <InputLabel value="Relasi" />
                                                    <select
                                                        className="mt-1 block w-full border-gray-300 rounded-md text-sm shadow-sm"
                                                        value={kel.jenis_relasi}
                                                        onChange={(e) =>
                                                            handleKeluargaChange(
                                                                idx,
                                                                "jenis_relasi",
                                                                e.target.value,
                                                            )
                                                        }
                                                    >
                                                        <option value="Suami">
                                                            Suami
                                                        </option>
                                                        <option value="Istri">
                                                            Istri
                                                        </option>
                                                        <option value="Anak">
                                                            Anak
                                                        </option>
                                                        <option value="Orang Tua">
                                                            Orang Tua
                                                        </option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <InputLabel value="Nama Lengkap" />
                                                    <TextInput
                                                        className="mt-1 block w-full text-sm"
                                                        value={kel.nama_anggota}
                                                        onChange={(e) =>
                                                            handleKeluargaChange(
                                                                idx,
                                                                "nama_anggota",
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div>
                                                    <InputLabel value="NIK Keluarga" />
                                                    <TextInput
                                                        className="mt-1 block w-full text-sm"
                                                        value={
                                                            kel.nik_keluarga ||
                                                            ""
                                                        }
                                                        onChange={(e) =>
                                                            handleKeluargaChange(
                                                                idx,
                                                                "nik_keluarga",
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </div>
                                                <div>
                                                    <InputLabel value="Jenis Kelamin" />
                                                    <select
                                                        className="mt-1 block w-full border-gray-300 rounded-md text-sm shadow-sm"
                                                        value={
                                                            kel.jenis_kelamin
                                                        }
                                                        onChange={(e) =>
                                                            handleKeluargaChange(
                                                                idx,
                                                                "jenis_kelamin",
                                                                e.target.value,
                                                            )
                                                        }
                                                    >
                                                        <option value="Laki-laki">
                                                            Laki-laki
                                                        </option>
                                                        <option value="Perempuan">
                                                            Perempuan
                                                        </option>
                                                    </select>
                                                </div>
                                                <div className="flex items-center space-x-2 pb-3">
                                                    <input
                                                        type="checkbox"
                                                        checked={
                                                            kel.status_tanggungan_bpjs
                                                        }
                                                        onChange={(e) =>
                                                            handleKeluargaChange(
                                                                idx,
                                                                "status_tanggungan_bpjs",
                                                                e.target
                                                                    .checked,
                                                            )
                                                        }
                                                        className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                                    />
                                                    <span className="text-xs text-gray-700 font-medium">
                                                        Tanggungan BPJS
                                                    </span>
                                                </div>
                                                <div>
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            removeKeluarga(idx)
                                                        }
                                                        className="px-3 py-2 bg-red-600 text-white rounded-md text-xs font-semibold hover:bg-red-700 w-full transition"
                                                    >
                                                        Hapus
                                                    </button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}
                            </div>

                            {/* SECTION 4: Kontak Darurat */}
                            <div>
                                <h3 className="text-lg font-bold text-orange-600 border-b pb-2 mb-4">
                                    Kontak Darurat (Emergency Contact)
                                </h3>
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 bg-orange-50 p-4 rounded-md border border-orange-100">
                                    <div>
                                        <InputLabel value="Nama Kontak Darurat" />
                                        <TextInput
                                            className="mt-1 block w-full border-orange-300"
                                            value={data.nama_kontak_darurat}
                                            onChange={(e) =>
                                                setData(
                                                    "nama_kontak_darurat",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={errors.nama_kontak_darurat}
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="No. Telepon Darurat" />
                                        <TextInput
                                            className="mt-1 block w-full border-orange-300"
                                            value={data.no_telp_darurat}
                                            onChange={(e) =>
                                                setData(
                                                    "no_telp_darurat",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={errors.no_telp_darurat}
                                        />
                                    </div>
                                </div>
                            </div>

                            {/* SECTION 5: Data Sensitif */}
                            <div>
                                <h3 className="text-lg font-bold text-red-600 border-b pb-2 mb-4">
                                    Data Sensitif & Asuransi (Ter-Enkripsi)
                                </h3>
                                <div className="grid grid-cols-1 md:grid-cols-2 gap-6 bg-red-50 p-4 rounded-md border border-red-100">
                                    <div>
                                        <InputLabel value="No. KTP" />
                                        <TextInput
                                            className="mt-1 block w-full border-red-300"
                                            value={data.no_ktp}
                                            onChange={(e) =>
                                                setData(
                                                    "no_ktp",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError message={errors.no_ktp} />
                                    </div>
                                    <div>
                                        <InputLabel value="NPWP" />
                                        <TextInput
                                            className="mt-1 block w-full border-red-300"
                                            value={data.npwp}
                                            onChange={(e) =>
                                                setData("npwp", e.target.value)
                                            }
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="No. Rekening BCA" />
                                        <TextInput
                                            className="mt-1 block w-full border-red-300"
                                            value={data.no_rek_bca}
                                            onChange={(e) =>
                                                setData(
                                                    "no_rek_bca",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="No. BPJS Kesehatan" />
                                        <TextInput
                                            className="mt-1 block w-full border-red-300"
                                            value={data.no_bpjs_kesehatan}
                                            onChange={(e) =>
                                                setData(
                                                    "no_bpjs_kesehatan",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                    <div>
                                        <InputLabel value="No. BPJS Ketenagakerjaan" />
                                        <TextInput
                                            className="mt-1 block w-full border-red-300"
                                            value={data.no_bpjs_ketenagakerjaan}
                                            onChange={(e) =>
                                                setData(
                                                    "no_bpjs_ketenagakerjaan",
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                </div>
                            </div>

                            {/* Action Buttons */}
                            <div className="flex justify-end space-x-3 pt-4 border-t">
                                <Link href={kembaliUrl || route("karyawan.index")}>
                                    <SecondaryButton>Batal</SecondaryButton>
                                </Link>
                                <PrimaryButton
                                    disabled={processing}
                                    className="bg-indigo-600 hover:bg-indigo-700"
                                >
                                    {processing
                                        ? "Menyimpan..."
                                        : "Perbarui Data Karyawan"}
                                </PrimaryButton>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
