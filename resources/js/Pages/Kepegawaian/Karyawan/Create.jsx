import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, useForm } from "@inertiajs/react";
import FormKaryawan from "./Partials/FormKaryawan";

export default function Create({
    departemens = [],
    jabatans = [],
    golongans = [],
    ptkps = [],
    atasans = [],
}) {
    // Dropdown wajib sengaja dimulai kosong agar pengguna memilih sendiri (bukan otomatis item pertama)
    const form = useForm({
        nik_internal: "",
        nama_lengkap: "",
        tempat_lahir: "",
        tgl_lahir: "",
        agama: "",
        status_pernikahan: "",
        email_kantor: "",
        no_telp: "",
        tgl_bergabung: "",
        departemen_id: "",
        jabatan_id: "",
        nama_posisi: "",
        golongan_id: "",
        ptkp_id: "",
        jenis_kelamin: "",
        alamat_ktp: "",
        alamat_domisili: "",
        nama_kontak_darurat: "",
        no_telp_darurat: "",
        atasan_id: "",
        no_ktp: "",
        npwp: "",
        no_rek_bca: "",
        no_bpjs_kesehatan: "",
        no_bpjs_ketenagakerjaan: "",
        status_aktif: true,
        keluargas: [],
    });

    const simpan = (opsi) => form.post(route("karyawan.store"), opsi);

    return (
        <AuthenticatedLayout header={<span className="truncate">Tambah Karyawan</span>}>
            <Head title="Tambah Karyawan" />
            <FormKaryawan
                mode="create"
                form={form}
                onSubmit={simpan}
                departemens={departemens}
                jabatans={jabatans}
                golongans={golongans}
                ptkps={ptkps}
                atasans={atasans}
            />
        </AuthenticatedLayout>
    );
}
