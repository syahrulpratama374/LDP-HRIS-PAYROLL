import React from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, useForm } from "@inertiajs/react";
import FormPengumuman from "./Partials/FormPengumuman";

export default function Create({ departemens, batas }) {
    const { data, setData, post, processing, errors } = useForm({
        judul: "",
        konten: "",
        target_audiens: "Global",
        tgl_mulai: "",
        tgl_selesai: "",
        tipe_banner: "Info",
    });

    const submit = (e) => {
        e.preventDefault();
        post(route("pengumuman.store"));
    };

    return (
        <AuthenticatedLayout
            header={
                <h2 className="font-semibold text-xl text-gray-800 leading-tight">
                    Buat Pengumuman Baru
                </h2>
            }
        >
            <Head title="Broadcast Pengumuman" />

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
                            labelTombol="🚀 Siarkan Pengumuman"
                        />
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
