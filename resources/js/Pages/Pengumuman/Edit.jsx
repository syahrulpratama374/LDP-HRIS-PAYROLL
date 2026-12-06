import React from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, useForm } from "@inertiajs/react";
import FormPengumuman from "./Partials/FormPengumuman";

/** Ubah pengumuman (hanya pembuat dan Admin, selama belum dicabut; diperiksa server). */
export default function Edit({ pengumuman, departemens, batas }) {
    const { data, setData, put, processing, errors } = useForm({
        judul: pengumuman.judul ?? "",
        konten: pengumuman.konten ?? "",
        target_audiens: String(pengumuman.target_audiens ?? "Global"),
        tgl_mulai: pengumuman.tgl_mulai ?? "",
        tgl_selesai: pengumuman.tgl_selesai ?? "",
        tipe_banner: pengumuman.tipe_banner ?? "Info",
    });

    const submit = (e) => {
        e.preventDefault();
        put(route("pengumuman.update", pengumuman.id));
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 leading-tight">
                    Ubah Pengumuman
                </h2>
            }
        >
            <Head title="Ubah Pengumuman" />

            <div className="py-12">
                <div className="max-w-4xl mx-auto sm:px-6 lg:px-8">
                    <div className="bg-white overflow-hidden shadow-sm sm:rounded-lg p-8">
                        <FormPengumuman
                            data={data}
                            setData={setData}
                            errors={errors}
                            processing={processing}
                            departemens={departemens}
                            batas={batas}
                            onSubmit={submit}
                            labelTombol="💾 Simpan Perubahan"
                        />
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
