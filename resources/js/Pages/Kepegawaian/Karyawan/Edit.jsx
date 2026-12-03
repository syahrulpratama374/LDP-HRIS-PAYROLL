import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, useForm } from "@inertiajs/react";
import FormKaryawan from "./Partials/FormKaryawan";

export default function Edit({
    karyawan,
    departemens = [],
    jabatans = [],
    golongans = [],
    ptkps = [],
    atasans = [],
    kembaliUrl,
    data_sensitif: dataSensitifProp,
}) {
    const dataSensitif = dataSensitifProp || {};
    const form = useForm({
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
        jenis_kelamin: karyawan.jenis_kelamin || "", // #61: opsional; jangan isi diam-diam
        alamat_ktp: karyawan.alamat_ktp || "",
        alamat_domisili: karyawan.alamat_domisili || "",
        nama_kontak_darurat: karyawan.nama_kontak_darurat || "",
        no_telp_darurat: karyawan.no_telp_darurat || "",
        atasan_id: karyawan.atasan_id || "",
        // Data sensitif mulai kosong: server hanya mengirim versi tersamar; kosong saat simpan = nilai lama tetap
        no_ktp: "",
        npwp: "",
        no_rek_bca: "",
        no_bpjs_kesehatan: "",
        no_bpjs_ketenagakerjaan: "",
        hapus_sensitif: [],
        status_aktif: karyawan.status_aktif === 1 || karyawan.status_aktif === true,
        tgl_non_aktif: karyawan.tgl_non_aktif ? String(karyawan.tgl_non_aktif).substring(0, 10) : "",
        alasan_non_aktif: karyawan.alasan_non_aktif || "",

        // Hanya field form yang dikirim; id dipakai server untuk meng-update baris lama di tempat
        keluargas: (karyawan.keluargas || []).map((k) => ({
            id: k.id,
            jenis_relasi: k.jenis_relasi || "",
            nama_anggota: k.nama_anggota || "",
            nik_keluarga: "",
            hapus_nik: false,
            tgl_lahir: k.tgl_lahir || "",
            jenis_kelamin: k.jenis_kelamin || "",
            status_tanggungan_bpjs: k.status_tanggungan_bpjs === 1 || k.status_tanggungan_bpjs === true,
        })),
    });

    const simpan = (opsi) => form.put(route("karyawan.update", karyawan.id), opsi);

    return (
        <AuthenticatedLayout header={<span className="truncate">Edit Data Karyawan</span>}>
            <Head title={`Edit - ${karyawan.nama_lengkap}`} />
            <FormKaryawan
                mode="edit"
                form={form}
                onSubmit={simpan}
                departemens={departemens}
                jabatans={jabatans}
                golongans={golongans}
                ptkps={ptkps}
                atasans={atasans.filter((a) => a.id !== karyawan.id)}
                kembaliUrl={kembaliUrl}
                namaKaryawan={karyawan.nama_lengkap}
                dataSensitif={dataSensitif}
                urlDataSensitif={route("karyawan.dataSensitif", karyawan.id)}
            />
        </AuthenticatedLayout>
    );
}
