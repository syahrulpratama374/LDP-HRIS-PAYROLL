import { useEffect, useRef, useState } from "react";
import { Link, router } from "@inertiajs/react";
import {
    AlertCircle,
    ArrowLeft,
    ChevronRight,
    Info,
    Loader2,
    Lock,
    Plus,
    Save,
    Trash2,
} from "lucide-react";
import SecondaryButton from "@/Components/SecondaryButton";
import TextInput from "@/Components/TextInput";
import NilaiSensitif from "@/Components/NilaiSensitif";
import { useConfirmDialog } from "@/Components/ConfirmDialog";
import InputTanggalLahir from "./InputTanggalLahir";
import PilihAtasan from "./PilihAtasan";

/** Label tiap field, dipakai di label, ringkasan error, dan penerjemah pesan validasi. */
const LABEL = {
    nik_internal: "NIK Internal",
    nama_lengkap: "Nama Lengkap",
    jenis_kelamin: "Jenis Kelamin",
    tempat_lahir: "Tempat Lahir",
    tgl_lahir: "Tanggal Lahir",
    agama: "Agama",
    status_pernikahan: "Status Pernikahan",
    alamat_ktp: "Alamat Sesuai KTP",
    alamat_domisili: "Alamat Domisili",
    email_kantor: "Email Kantor",
    no_telp: "No. HP / WhatsApp",
    nama_kontak_darurat: "Nama Kontak Darurat",
    no_telp_darurat: "No. Telepon Darurat",
    departemen_id: "Departemen",
    jabatan_id: "Jabatan",
    nama_posisi: "Nama Posisi",
    atasan_id: "Atasan Langsung",
    golongan_id: "Golongan Gaji",
    ptkp_id: "Status PTKP",
    tgl_bergabung: "Tanggal Bergabung",
    status_aktif: "Status Karyawan",
    tgl_non_aktif: "Tanggal Non-Aktif",
    alasan_non_aktif: "Alasan Non-Aktif",
    no_ktp: "No. KTP",
    npwp: "NPWP",
    no_rek_bca: "No. Rekening BCA",
    no_bpjs_kesehatan: "No. BPJS Kesehatan",
    no_bpjs_ketenagakerjaan: "No. BPJS Ketenagakerjaan",
};

const LABEL_KELUARGA = {
    jenis_relasi: "Relasi",
    nama_anggota: "Nama Lengkap",
    nik_keluarga: "NIK",
    tgl_lahir: "Tanggal Lahir",
    jenis_kelamin: "Jenis Kelamin",
    status_tanggungan_bpjs: "Tanggungan BPJS",
};

/** Ubah kunci error ("keluargas.0.nama_anggota") jadi label yang dibaca pengguna. */
const labelError = (kunci) => {
    const cocok = /^keluargas\.(\d+)\.(\w+)$/.exec(kunci);
    if (cocok) {
        return `Anggota keluarga #${Number(cocok[1]) + 1}: ${LABEL_KELUARGA[cocok[2]] || cocok[2]}`;
    }
    return LABEL[kunci] || kunci;
};

const idField = (kunci) => "f-" + kunci.replace(/\./g, "-");

const formatTanggalPanjang = (nilai) => {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(nilai || "")) {
        return null;
    }
    const [t, b, h] = nilai.split("-").map(Number);
    return new Intl.DateTimeFormat("id-ID", {
        weekday: "long",
        day: "numeric",
        month: "long",
        year: "numeric",
    }).format(new Date(t, b - 1, h));
};

const kelasSelect =
    "mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500";

/** Pembungkus satu field: label (terhubung ke input), tanda wajib, bantuan, dan pesan error. */
function Field({ name, label, wajib = false, bantuan = null, error, className = "", children }) {
    return (
        <div className={className} data-field-error={error ? name : undefined}>
            <label htmlFor={idField(name)} className="block text-sm font-medium text-gray-700">
                {label}
                {wajib && (
                    <span className="ml-0.5 text-red-500" aria-hidden="true">
                        *
                    </span>
                )}
            </label>
            {children}
            {error ? (
                <p className="mt-1 text-sm text-red-600">{error}</p>
            ) : (
                bantuan && <p className="mt-1 text-xs text-gray-500">{bantuan}</p>
            )}
        </div>
    );
}

function Bagian({ nomor, judul, keterangan = null, aksi = null, children, nada = "biasa" }) {
    const warnaNomor = {
        biasa: "bg-indigo-50 text-indigo-700",
        sensitif: "bg-red-50 text-red-700",
    }[nada];
    return (
        <section className="rounded-xl border border-gray-100 bg-white p-4 shadow-sm sm:p-6">
            <div className="mb-5 flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 pb-3">
                <div className="flex min-w-0 items-start gap-3">
                    <span
                        className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full text-sm font-bold ${warnaNomor}`}
                    >
                        {nomor}
                    </span>
                    <div className="min-w-0">
                        <h3 className="text-base font-bold text-gray-800">{judul}</h3>
                        {keterangan && <p className="mt-0.5 text-xs text-gray-500">{keterangan}</p>}
                    </div>
                </div>
                {aksi}
            </div>
            {children}
        </section>
    );
}

/**
 * Form karyawan bersama untuk halaman Tambah dan Edit.
 * Hanya tampilan: aturan validasi dan penyimpanan tetap di KaryawanController.
 */
export default function FormKaryawan({
    mode,
    form,
    onSubmit,
    departemens = [],
    jabatans = [],
    golongans = [],
    ptkps = [],
    atasans = [],
    kembaliUrl,
    namaKaryawan = null,
    dataSensitif = {},
    urlDataSensitif = null,
}) {
    const { data, setData, errors, processing, isDirty, clearErrors } = form;
    const isEdit = mode === "edit";
    const urlKembali = kembaliUrl || route("karyawan.index");
    const [dialogKonfirmasi, mintaKonfirmasi] = useConfirmDialog();
    const lewatiPeringatan = useRef(false);
    const ringkasanRef = useRef(null);

    const [domisiliSama, setDomisiliSama] = useState(
        () => isEdit && !!data.alamat_ktp && data.alamat_ktp === data.alamat_domisili,
    );

    // Bila "sama dengan KTP" dicentang, alamat domisili mengikuti alamat KTP
    useEffect(() => {
        if (domisiliSama && data.alamat_domisili !== data.alamat_ktp) {
            setData("alamat_domisili", data.alamat_ktp);
        }
    }, [domisiliSama, data.alamat_ktp]);

    // Peringatan meninggalkan halaman bila ada isian yang belum disimpan
    const adaPerubahan = isDirty && !processing;
    useEffect(() => {
        if (!adaPerubahan) {
            return undefined;
        }
        const sebelumTutup = (e) => {
            e.preventDefault();
            e.returnValue = "";
        };
        window.addEventListener("beforeunload", sebelumTutup);
        const lepas = router.on("before", (event) => {
            const visit = event.detail.visit;
            if (
                lewatiPeringatan.current ||
                visit.method !== "get" ||
                visit.prefetch ||
                (visit.only && visit.only.length > 0)
            ) {
                return;
            }
            event.preventDefault();
            mintaKonfirmasi({
                title: "Tinggalkan halaman ini?",
                message: "Isian yang sudah Anda ubah belum disimpan dan akan hilang.",
                confirmLabel: "Ya, Tinggalkan",
                cancelLabel: "Tetap di Sini",
                variant: "danger",
                onConfirm: () => {
                    lewatiPeringatan.current = true;
                    router.visit(visit.url);
                },
            });
        });
        return () => {
            window.removeEventListener("beforeunload", sebelumTutup);
            lepas();
        };
    }, [adaPerubahan]);

    const ubah = (kunci, nilai) => {
        setData(kunci, nilai);
        if (errors[kunci]) {
            clearErrors(kunci);
        }
    };

    const kunciError = Object.keys(errors).filter((k) => k !== "error");
    const jumlahError = kunciError.length;

    const fokusKe = (elemen) => {
        if (!elemen) {
            return;
        }
        elemen.scrollIntoView({ behavior: "smooth", block: "center" });
        const target = elemen.matches("input,select,textarea,button")
            ? elemen
            : elemen.querySelector("input,select,textarea,button");
        target?.focus({ preventScroll: true });
    };

    /**
     * Setelah server menolak: gulir ke field pertama yang salah (urutan sesuai tampilan).
     * Dijalankan lewat effect agar pesan error sudah ter-render di DOM.
     */
    const [permintaanGulir, setPermintaanGulir] = useState(0);
    useEffect(() => {
        if (permintaanGulir === 0) {
            return;
        }
        const pertama = document.querySelector("[data-field-error]");
        if (pertama) {
            fokusKe(pertama);
        } else {
            ringkasanRef.current?.scrollIntoView({ behavior: "smooth", block: "start" });
        }
    }, [permintaanGulir]);

    const kirim = (e) => {
        e.preventDefault();
        onSubmit({ onError: () => setPermintaanGulir((n) => n + 1) });
    };

    // ----- Data keluarga -----
    const tambahKeluarga = () => {
        setData("keluargas", [
            ...data.keluargas,
            {
                jenis_relasi: "",
                nama_anggota: "",
                nik_keluarga: "",
                tgl_lahir: "",
                jenis_kelamin: "",
                status_tanggungan_bpjs: false,
            },
        ]);
    };
    const hapusKeluarga = (index) => {
        setData(
            "keluargas",
            data.keluargas.filter((_, i) => i !== index),
        );
        clearErrors();
    };
    const ubahKeluarga = (index, kunci, nilai) => {
        setData(
            "keluargas",
            data.keluargas.map((item, i) => (i === index ? { ...item, [kunci]: nilai } : item)),
        );
        if (errors[`keluargas.${index}.${kunci}`]) {
            clearErrors(`keluargas.${index}.${kunci}`);
        }
    };

    // ----- Peringatan lembut PTKP vs status pernikahan (tidak memblokir) -----
    const ptkpTerpilih = ptkps.find((p) => String(p.id) === String(data.ptkp_id));
    let peringatanPtkp = null;
    if (ptkpTerpilih && data.status_pernikahan) {
        const ptkpKawin = /^K\//.test(ptkpTerpilih.kode_ptkp);
        if (data.status_pernikahan === "Kawin" && !ptkpKawin) {
            peringatanPtkp = "Status pernikahan Kawin biasanya memakai PTKP K/…. Periksa kembali.";
        } else if (data.status_pernikahan !== "Kawin" && ptkpKawin) {
            peringatanPtkp = `Status pernikahan ${data.status_pernikahan} biasanya memakai PTKP TK/…. Periksa kembali.`;
        }
    }

    const tglBergabungTerbaca = formatTanggalPanjang(data.tgl_bergabung);
    const digitKtp = (data.no_ktp || "").replace(/\D/g, "").length;

    /** Edit: placeholder & bantuan untuk field sensitif (nomor lengkap tidak pernah dikirim server). */
    const placeholderSensitif = (info) =>
        info?.status === "ada" ? info.tersamar : info?.status === "tidak_terbaca" ? "Tidak terbaca" : "Belum diisi";
    const bantuanSensitif = (info, teksDasar = null, params = {}) =>
        isEdit ? (
            <>
                Tersimpan: <NilaiSensitif data={info} url={urlDataSensitif} params={params} />. Kosongkan bila tidak
                diubah.
                {teksDasar ? ` ${teksDasar}` : ""}
            </>
        ) : (
            teksDasar
        );

    /** Centang "Hapus nilai ini" (Edit, field opsional yang sudah berisi): nilai lama dikosongkan saat simpan. */
    const dihapus = (jenis) => (data.hapus_sensitif || []).includes(jenis);
    const kontrolHapus = (jenis) =>
        isEdit && (dataSensitif[jenis]?.status ?? "kosong") !== "kosong" ? (
            <label className="mt-1.5 inline-flex items-center gap-2 text-xs text-red-700">
                <input
                    type="checkbox"
                    checked={dihapus(jenis)}
                    onChange={(e) => {
                        const lain = (data.hapus_sensitif || []).filter((j) => j !== jenis);
                        setData((lama) => ({
                            ...lama,
                            [jenis]: "",
                            hapus_sensitif: e.target.checked ? [...lain, jenis] : lain,
                        }));
                    }}
                    className="rounded border-gray-300 text-red-600 focus:ring-red-500"
                />
                Hapus nilai ini saat disimpan
            </label>
        ) : null;
    const ktpWajib = !isEdit || (dataSensitif.no_ktp?.status ?? "kosong") === "kosong";

    const props = (kunci, extra = {}) => ({
        id: idField(kunci),
        value: data[kunci] ?? "",
        onChange: (e) => ubah(kunci, e.target.value),
        "aria-invalid": errors[kunci] ? true : undefined,
        ...extra,
    });
    const kelasInput = (kunci) =>
        "mt-1 block w-full" + (errors[kunci] ? " border-red-400" : "");
    const kelasPilih = (kunci, tambahan = "") =>
        kelasSelect + (errors[kunci] ? " border-red-400" : "") + (tambahan ? " " + tambahan : "");

    const pilihanKosong = (teks) => (
        <option value="">
            — Pilih {teks} —
        </option>
    );

    return (
        <div className="mx-auto max-w-6xl px-4 py-5 sm:px-6 sm:py-6 lg:px-8">
            {dialogKonfirmasi}

            {/* ===== HEADER: breadcrumb + kembali ===== */}
            <div className="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <nav aria-label="Breadcrumb" className="min-w-0">
                    <ol className="flex min-w-0 flex-wrap items-center gap-x-1 gap-y-0.5 text-sm text-gray-500">
                        <li className="shrink-0">Kepegawaian</li>
                        <li className="shrink-0">
                            <ChevronRight className="h-4 w-4 text-gray-300" />
                        </li>
                        <li className="shrink-0">
                            <Link href={urlKembali} className="hover:text-indigo-600 hover:underline">
                                Data Karyawan
                            </Link>
                        </li>
                        <li className="shrink-0">
                            <ChevronRight className="h-4 w-4 text-gray-300" />
                        </li>
                        {isEdit && namaKaryawan && (
                            <>
                                <li className="min-w-0 truncate">{namaKaryawan}</li>
                                <li className="shrink-0">
                                    <ChevronRight className="h-4 w-4 text-gray-300" />
                                </li>
                            </>
                        )}
                        <li className="shrink-0 font-semibold text-[#2A164E]" aria-current="page">
                            {isEdit ? "Edit" : "Tambah Karyawan"}
                        </li>
                    </ol>
                </nav>
                <Link href={urlKembali} className="shrink-0 self-start sm:self-auto">
                    <SecondaryButton className="gap-1.5 !px-3">
                        <ArrowLeft className="h-3.5 w-3.5" /> Kembali
                    </SecondaryButton>
                </Link>
            </div>

            <form onSubmit={kirim} noValidate className="space-y-5">
                {/* ===== RINGKASAN ERROR ===== */}
                <div ref={ringkasanRef} className="space-y-3 scroll-mt-4">
                    {errors.error && (
                        <div
                            role="alert"
                            data-field-error="error"
                            tabIndex={-1}
                            className="flex gap-3 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700"
                        >
                            <AlertCircle className="mt-0.5 h-5 w-5 shrink-0" />
                            <p>
                                <strong>Gagal menyimpan.</strong> {errors.error}
                            </p>
                        </div>
                    )}
                    {jumlahError > 0 && (
                        <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700">
                            <p className="flex items-center gap-2 font-semibold">
                                <AlertCircle className="h-5 w-5 shrink-0" />
                                {jumlahError} isian perlu diperbaiki
                            </p>
                            <ul className="mt-2 grid gap-x-6 gap-y-1 pl-7 sm:grid-cols-2">
                                {kunciError.map((k) => (
                                    <li key={k}>
                                        <button
                                            type="button"
                                            onClick={() => fokusKe(document.getElementById(idField(k)))}
                                            className="text-left underline decoration-red-300 underline-offset-2 hover:text-red-900"
                                        >
                                            {labelError(k)}
                                        </button>
                                        <span className="text-red-600">: {errors[k]}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    <p className="text-xs text-gray-500">
                        Isian bertanda <span className="text-red-500">*</span> wajib diisi.
                    </p>
                </div>

                {/* ===== 1. BIODATA ===== */}
                <Bagian nomor={1} judul="Biodata">
                    <div className="grid grid-cols-1 gap-x-5 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
                        <Field
                            name="nik_internal"
                            label="NIK Internal"
                            wajib
                            error={errors.nik_internal}
                            bantuan={
                                isEdit
                                    ? "Mengubah NIK juga mengubah username login karyawan."
                                    : "Format LDP-TTnnn (TT = 2 digit tahun). Juga menjadi username dan password awal akun."
                            }
                        >
                            <TextInput
                                {...props("nik_internal")}
                                className={kelasInput("nik_internal")}
                                placeholder="Contoh: LDP-26036"
                                autoComplete="off"
                            />
                        </Field>
                        <Field
                            name="nama_lengkap"
                            label="Nama Lengkap"
                            wajib
                            error={errors.nama_lengkap}
                            className="xl:col-span-2"
                        >
                            <TextInput
                                {...props("nama_lengkap")}
                                className={kelasInput("nama_lengkap")}
                                placeholder="Sesuai KTP"
                                autoComplete="off"
                            />
                        </Field>
                        <Field name="jenis_kelamin" label="Jenis Kelamin" wajib={!isEdit} error={errors.jenis_kelamin}>
                            <select {...props("jenis_kelamin")} className={kelasPilih("jenis_kelamin")}>
                                {pilihanKosong("jenis kelamin")}
                                <option value="Laki-laki">Laki-laki</option>
                                <option value="Perempuan">Perempuan</option>
                            </select>
                        </Field>
                        <Field name="tempat_lahir" label="Tempat Lahir" wajib error={errors.tempat_lahir}>
                            <TextInput
                                {...props("tempat_lahir")}
                                className={kelasInput("tempat_lahir")}
                                placeholder="Mis. Yogyakarta"
                            />
                        </Field>
                        <Field
                            name="tgl_lahir"
                            label="Tanggal Lahir"
                            wajib
                            error={errors.tgl_lahir}
                            className="sm:col-span-2 lg:col-span-1"
                        >
                            <div className="mt-1">
                                <InputTanggalLahir
                                    id={idField("tgl_lahir")}
                                    value={data.tgl_lahir}
                                    onChange={(nilai) => ubah("tgl_lahir", nilai)}
                                    invalid={!!errors.tgl_lahir}
                                />
                            </div>
                        </Field>
                        <Field name="agama" label="Agama" wajib error={errors.agama}>
                            <select {...props("agama")} className={kelasPilih("agama")}>
                                {pilihanKosong("agama")}
                                {["Islam", "Kristen", "Katolik", "Hindu", "Buddha", "Konghucu"].map((a) => (
                                    <option key={a} value={a}>
                                        {a}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            name="status_pernikahan"
                            label="Status Pernikahan"
                            wajib
                            error={errors.status_pernikahan}
                        >
                            <select {...props("status_pernikahan")} className={kelasPilih("status_pernikahan")}>
                                {pilihanKosong("status")}
                                {["Belum Kawin", "Kawin", "Cerai Hidup", "Cerai Mati"].map((s) => (
                                    <option key={s} value={s}>
                                        {s}
                                    </option>
                                ))}
                            </select>
                        </Field>
                    </div>
                    <div className="mt-4 grid grid-cols-1 gap-x-5 gap-y-4 md:grid-cols-2">
                        <Field name="alamat_ktp" label="Alamat Sesuai KTP" wajib={!isEdit} error={errors.alamat_ktp}>
                            <textarea
                                {...props("alamat_ktp")}
                                rows={3}
                                className={kelasPilih("alamat_ktp", "text-sm")}
                                placeholder="Jalan, RT/RW, kelurahan, kecamatan, kota"
                            />
                        </Field>
                        <Field
                            name="alamat_domisili"
                            label="Alamat Domisili"
                            error={errors.alamat_domisili}
                            bantuan={isEdit ? null : "Kosongkan bila sama dengan alamat KTP."}
                        >
                            <textarea
                                {...props("alamat_domisili")}
                                rows={3}
                                readOnly={domisiliSama}
                                className={kelasPilih(
                                    "alamat_domisili",
                                    "text-sm" + (domisiliSama ? " bg-gray-50 text-gray-500" : ""),
                                )}
                            />
                            <label className="mt-1.5 inline-flex items-center gap-2 text-xs text-gray-600">
                                <input
                                    type="checkbox"
                                    checked={domisiliSama}
                                    onChange={(e) => setDomisiliSama(e.target.checked)}
                                    className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                />
                                Sama dengan alamat KTP
                            </label>
                        </Field>
                    </div>
                </Bagian>

                {/* ===== 2. KONTAK ===== */}
                <Bagian nomor={2} judul="Kontak & Kontak Darurat">
                    <div className="grid grid-cols-1 gap-x-5 gap-y-4 sm:grid-cols-2">
                        <Field
                            name="email_kantor"
                            label="Email Kantor"
                            wajib
                            error={errors.email_kantor}
                            bantuan="Email @ldp.co.id. Juga dipakai sebagai email akun login."
                        >
                            <TextInput
                                {...props("email_kantor")}
                                type="email"
                                className={kelasInput("email_kantor")}
                                placeholder="nama@ldp.co.id"
                                autoComplete="off"
                            />
                        </Field>
                        <Field
                            name="no_telp"
                            label="No. HP / WhatsApp"
                            error={errors.no_telp}
                            bantuan="Diawali 62 tanpa + atau 0, mis. 6281234567890. Dipakai untuk notifikasi WhatsApp."
                        >
                            <TextInput
                                {...props("no_telp")}
                                type="tel"
                                inputMode="tel"
                                className={kelasInput("no_telp")}
                                placeholder="62812xxxxxxxx"
                            />
                        </Field>
                        <Field
                            name="nama_kontak_darurat"
                            label="Nama Kontak Darurat"
                            wajib={!isEdit}
                            error={errors.nama_kontak_darurat}
                            bantuan="Keluarga/kerabat yang bisa dihubungi saat keadaan darurat."
                        >
                            <TextInput {...props("nama_kontak_darurat")} className={kelasInput("nama_kontak_darurat")} />
                        </Field>
                        <Field
                            name="no_telp_darurat"
                            label="No. Telepon Darurat"
                            wajib={!isEdit}
                            error={errors.no_telp_darurat}
                            bantuan="Mis. 6281234567890."
                        >
                            <TextInput
                                {...props("no_telp_darurat")}
                                type="tel"
                                inputMode="tel"
                                className={kelasInput("no_telp_darurat")}
                            />
                        </Field>
                    </div>
                </Bagian>

                {/* ===== 3. PENEMPATAN & HAK AKSES ===== */}
                <Bagian nomor={3} judul="Penempatan & Hak Akses">
                    <div className="grid grid-cols-1 gap-x-5 gap-y-4 lg:grid-cols-2 xl:grid-cols-3">
                        <Field name="departemen_id" label="Departemen" wajib error={errors.departemen_id}>
                            <select {...props("departemen_id")} className={kelasPilih("departemen_id")}>
                                {pilihanKosong("departemen")}
                                {departemens.map((d) => (
                                    <option key={d.id} value={d.id}>
                                        {d.nama_departemen}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field name="jabatan_id" label="Jabatan" wajib error={errors.jabatan_id}>
                            <select {...props("jabatan_id")} className={kelasPilih("jabatan_id")}>
                                {pilihanKosong("jabatan")}
                                {jabatans.map((j) => (
                                    <option key={j.id} value={j.id}>
                                        {j.nama_jabatan}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            name="nama_posisi"
                            label="Nama Posisi (sesuai bagan)"
                            error={errors.nama_posisi}
                            bantuan="Dipakai di dokumen (mis. PDF SPJ). Kosong = memakai nama jabatan."
                        >
                            <TextInput
                                {...props("nama_posisi")}
                                className={kelasInput("nama_posisi")}
                                placeholder="Mis. Head of Artistic - Creative Team"
                            />
                        </Field>
                        <Field
                            name="atasan_id"
                            label="Atasan Langsung"
                            error={errors.atasan_id}
                            className="lg:col-span-2 xl:col-span-3"
                            bantuan="Karyawan di departemen terpilih tampil paling atas. Atasan boleh dari departemen lain (mis. Manager melapor ke MD). Kosongkan untuk CEO/Direksi."
                        >
                            <div className="mt-1 xl:max-w-xl">
                                <PilihAtasan
                                    id={idField("atasan_id")}
                                    value={data.atasan_id}
                                    onChange={(nilai) => ubah("atasan_id", nilai)}
                                    atasans={atasans}
                                    departemens={departemens}
                                    jabatans={jabatans}
                                    departemenId={data.departemen_id}
                                    invalid={!!errors.atasan_id}
                                />
                            </div>
                        </Field>
                        <Field
                            name="golongan_id"
                            label="Golongan Gaji"
                            wajib
                            error={errors.golongan_id}
                            bantuan="Menentukan gaji pokok saat payroll dibuat."
                        >
                            <select {...props("golongan_id")} className={kelasPilih("golongan_id")}>
                                {pilihanKosong("golongan")}
                                {golongans.map((g) => (
                                    <option key={g.id} value={g.id}>
                                        {g.kode_golongan} - {g.nama_golongan}
                                    </option>
                                ))}
                            </select>
                        </Field>
                        <Field
                            name="ptkp_id"
                            label="Status PTKP (PPh 21)"
                            wajib
                            error={errors.ptkp_id}
                            bantuan="Sesuaikan dengan status pernikahan dan jumlah tanggungan."
                        >
                            <select {...props("ptkp_id")} className={kelasPilih("ptkp_id")}>
                                {pilihanKosong("PTKP")}
                                {ptkps.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.kode_ptkp} - {p.deskripsi}
                                    </option>
                                ))}
                            </select>
                            {peringatanPtkp && !errors.ptkp_id && (
                                <p className="mt-1 flex gap-1 text-xs text-amber-700">
                                    <AlertCircle className="mt-px h-3.5 w-3.5 shrink-0" />
                                    {peringatanPtkp}
                                </p>
                            )}
                        </Field>
                        <Field name="tgl_bergabung" label="Tanggal Bergabung" wajib error={errors.tgl_bergabung}>
                            <TextInput {...props("tgl_bergabung")} type="date" className={kelasInput("tgl_bergabung")} />
                            {tglBergabungTerbaca && !errors.tgl_bergabung && (
                                <p className="mt-1 text-xs text-gray-600">{tglBergabungTerbaca}</p>
                            )}
                        </Field>
                        {isEdit && (
                            <Field
                                name="status_aktif"
                                label="Status Karyawan"
                                wajib
                                error={errors.status_aktif}
                                bantuan="Non-aktif ditolak bila karyawan masih memegang aset atau punya kasbon berjalan."
                            >
                                <select
                                    id={idField("status_aktif")}
                                    className={kelasPilih(
                                        "status_aktif",
                                        "font-semibold " + (data.status_aktif ? "text-green-700" : "text-red-700"),
                                    )}
                                    value={data.status_aktif ? "true" : "false"}
                                    onChange={(e) => ubah("status_aktif", e.target.value === "true")}
                                >
                                    <option value="true">Aktif Bekerja</option>
                                    <option value="false">Non-Aktif / Resign</option>
                                </select>
                            </Field>
                        )}
                        {isEdit && !data.status_aktif && (
                            <>
                                <Field
                                    name="tgl_non_aktif"
                                    label="Tanggal Non-Aktif (hari terakhir bekerja)"
                                    wajib
                                    error={errors.tgl_non_aktif}
                                    bantuan="Gaji bulan terakhir dihitung per hari kalender sampai tanggal ini."
                                >
                                    <TextInput {...props("tgl_non_aktif")} type="date" className={kelasInput("tgl_non_aktif")} />
                                </Field>
                                <Field name="alasan_non_aktif" label="Alasan Non-Aktif" wajib error={errors.alasan_non_aktif}>
                                    <TextInput {...props("alasan_non_aktif")} maxLength={255} className={kelasInput("alasan_non_aktif")} />
                                </Field>
                            </>
                        )}
                    </div>
                    <div className="mt-5 flex gap-3 rounded-lg border border-blue-100 bg-blue-50 p-3 text-xs text-blue-800 sm:text-sm">
                        <Info className="mt-0.5 h-4 w-4 shrink-0" />
                        {isEdit ? (
                            <p>
                                Hak akses (role) akun login tidak diubah dari form ini. Email kantor ikut memperbarui
                                email akun. Username hanya ikut NIK bila username masih sama dengan NIK lama; username
                                buatan manual tidak diubah.
                            </p>
                        ) : (
                            <p>
                                Akun login dibuat otomatis dengan hak akses <strong>Karyawan</strong>. Username dan
                                password awal = <strong>NIK Internal</strong>; minta karyawan menggantinya setelah
                                login pertama.
                            </p>
                        )}
                    </div>
                </Bagian>

                {/* ===== 4. KELUARGA ===== */}
                <Bagian
                    nomor={4}
                    judul="Anggota Keluarga & Tanggungan BPJS"
                    keterangan="Opsional. Tambahkan suami/istri, anak, atau orang tua yang ditanggung."
                    aksi={
                        <button
                            type="button"
                            onClick={tambahKeluarga}
                            className="inline-flex items-center gap-1.5 rounded-md border border-indigo-200 bg-white px-3 py-1.5 text-sm font-semibold text-indigo-700 transition hover:bg-indigo-50"
                        >
                            <Plus className="h-4 w-4" /> Tambah Anggota
                        </button>
                    }
                >
                    {data.keluargas.length === 0 ? (
                        <p className="rounded-md border border-dashed border-gray-200 bg-gray-50 p-4 text-center text-sm text-gray-500">
                            Belum ada anggota keluarga.
                        </p>
                    ) : (
                        <div className="space-y-3">
                            {data.keluargas.map((kel, idx) => {
                                const err = (k) => errors[`keluargas.${idx}.${k}`];
                                const nama = (k) => `keluargas.${idx}.${k}`;
                                return (
                                    <div key={idx} className="rounded-lg border border-gray-200 bg-gray-50/60 p-4">
                                        <div className="mb-3 flex items-center justify-between">
                                            <p className="text-sm font-semibold text-gray-700">
                                                Anggota #{idx + 1}
                                                {kel.nama_anggota ? ` · ${kel.nama_anggota}` : ""}
                                            </p>
                                            <button
                                                type="button"
                                                onClick={() => hapusKeluarga(idx)}
                                                className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-semibold text-red-600 hover:bg-red-50"
                                                aria-label={`Hapus anggota keluarga #${idx + 1}`}
                                            >
                                                <Trash2 className="h-4 w-4" /> Hapus
                                            </button>
                                        </div>
                                        <div className="grid grid-cols-1 gap-x-4 gap-y-3 sm:grid-cols-2 xl:grid-cols-3">
                                            <Field name={nama("jenis_relasi")} label="Relasi" wajib error={err("jenis_relasi")}>
                                                <select
                                                    id={idField(nama("jenis_relasi"))}
                                                    className={kelasSelect + " text-sm" + (err("jenis_relasi") ? " border-red-400" : "")}
                                                    value={kel.jenis_relasi}
                                                    onChange={(e) => ubahKeluarga(idx, "jenis_relasi", e.target.value)}
                                                >
                                                    <option value="" disabled>
                                                        — Pilih relasi —
                                                    </option>
                                                    {["Suami", "Istri", "Anak", "Orang Tua"].map((r) => (
                                                        <option key={r} value={r}>
                                                            {r}
                                                        </option>
                                                    ))}
                                                </select>
                                            </Field>
                                            <Field
                                                name={nama("nama_anggota")}
                                                label="Nama Lengkap"
                                                wajib
                                                error={err("nama_anggota")}
                                                className="xl:col-span-2"
                                            >
                                                <TextInput
                                                    id={idField(nama("nama_anggota"))}
                                                    className={"mt-1 block w-full text-sm" + (err("nama_anggota") ? " border-red-400" : "")}
                                                    value={kel.nama_anggota}
                                                    onChange={(e) => ubahKeluarga(idx, "nama_anggota", e.target.value)}
                                                />
                                            </Field>
                                            <Field name={nama("jenis_kelamin")} label="Jenis Kelamin" wajib error={err("jenis_kelamin")}>
                                                <select
                                                    id={idField(nama("jenis_kelamin"))}
                                                    className={kelasSelect + " text-sm" + (err("jenis_kelamin") ? " border-red-400" : "")}
                                                    value={kel.jenis_kelamin}
                                                    onChange={(e) => ubahKeluarga(idx, "jenis_kelamin", e.target.value)}
                                                >
                                                    <option value="" disabled>
                                                        — Pilih —
                                                    </option>
                                                    <option value="Laki-laki">Laki-laki</option>
                                                    <option value="Perempuan">Perempuan</option>
                                                </select>
                                            </Field>
                                            <Field
                                                name={nama("nik_keluarga")}
                                                label="NIK (KTP/KK)"
                                                error={err("nik_keluarga")}
                                                bantuan={
                                                    kel.id
                                                        ? bantuanSensitif(dataSensitif.keluarga?.[kel.id], null, {
                                                              jenis: "nik_keluarga",
                                                              keluarga_id: kel.id,
                                                          })
                                                        : "Disimpan terenkripsi."
                                                }
                                            >
                                                <TextInput
                                                    id={idField(nama("nik_keluarga"))}
                                                    inputMode="numeric"
                                                    placeholder={
                                                        kel.id ? placeholderSensitif(dataSensitif.keluarga?.[kel.id]) : undefined
                                                    }
                                                    className="mt-1 block w-full text-sm"
                                                    value={kel.nik_keluarga || ""}
                                                    disabled={!!kel.hapus_nik}
                                                    onChange={(e) => ubahKeluarga(idx, "nik_keluarga", e.target.value)}
                                                />
                                                {kel.id &&
                                                    (dataSensitif.keluarga?.[kel.id]?.status ?? "kosong") !== "kosong" && (
                                                        <label className="mt-1.5 inline-flex items-center gap-2 text-xs text-red-700">
                                                            <input
                                                                type="checkbox"
                                                                checked={!!kel.hapus_nik}
                                                                onChange={(e) => {
                                                                    ubahKeluarga(idx, "hapus_nik", e.target.checked);
                                                                }}
                                                                className="rounded border-gray-300 text-red-600 focus:ring-red-500"
                                                            />
                                                            Hapus NIK ini saat disimpan
                                                        </label>
                                                    )}
                                            </Field>
                                            <Field name={nama("tgl_lahir")} label="Tanggal Lahir" error={err("tgl_lahir")}>
                                                <TextInput
                                                    id={idField(nama("tgl_lahir"))}
                                                    type="date"
                                                    className="mt-1 block w-full text-sm"
                                                    value={kel.tgl_lahir || ""}
                                                    onChange={(e) => ubahKeluarga(idx, "tgl_lahir", e.target.value)}
                                                />
                                                {formatTanggalPanjang(kel.tgl_lahir) && (
                                                    <p className="mt-1 text-xs text-gray-600">
                                                        {formatTanggalPanjang(kel.tgl_lahir)}
                                                    </p>
                                                )}
                                            </Field>
                                        </div>
                                        <label className="mt-3 inline-flex items-center gap-2 text-sm text-gray-700">
                                            <input
                                                type="checkbox"
                                                checked={!!kel.status_tanggungan_bpjs}
                                                onChange={(e) =>
                                                    ubahKeluarga(idx, "status_tanggungan_bpjs", e.target.checked)
                                                }
                                                className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                            />
                                            Ditanggung BPJS Kesehatan karyawan
                                        </label>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                </Bagian>

                {/* ===== 5. DATA SENSITIF ===== */}
                <Bagian
                    nomor={5}
                    nada="sensitif"
                    judul="Data Sensitif & Asuransi"
                    keterangan="No. KTP, NPWP, dan rekening disimpan terenkripsi."
                >
                    <div className="grid grid-cols-1 gap-x-5 gap-y-4 sm:grid-cols-2 xl:grid-cols-3">
                        <Field
                            name="no_ktp"
                            label="No. KTP (NIK)"
                            wajib={ktpWajib}
                            error={errors.no_ktp}
                            bantuan={
                                isEdit && !data.no_ktp
                                    ? bantuanSensitif(dataSensitif.no_ktp, null, { jenis: "no_ktp" })
                                    : `16 digit sesuai KTP. Terisi ${digitKtp}/16 digit.`
                            }
                        >
                            <div className="relative">
                                <TextInput
                                    {...props("no_ktp")}
                                    inputMode="numeric"
                                    autoComplete="off"
                                    placeholder={isEdit ? placeholderSensitif(dataSensitif.no_ktp) : undefined}
                                    className={kelasInput("no_ktp") + " pr-9"}
                                />
                                <Lock className="pointer-events-none absolute right-3 top-1/2 mt-0.5 h-4 w-4 -translate-y-1/2 text-gray-300" />
                            </div>
                        </Field>
                        <Field
                            name="npwp"
                            label="NPWP"
                            error={errors.npwp}
                            bantuan={bantuanSensitif(dataSensitif.npwp, "15 atau 16 digit, boleh dengan titik/strip.", { jenis: "npwp" })}
                        >
                            <div className="relative">
                                <TextInput
                                    {...props("npwp")}
                                    autoComplete="off"
                                    placeholder={isEdit ? placeholderSensitif(dataSensitif.npwp) : undefined}
                                    disabled={dihapus("npwp")}
                                    className={kelasInput("npwp") + " pr-9"}
                                />
                                <Lock className="pointer-events-none absolute right-3 top-1/2 mt-0.5 h-4 w-4 -translate-y-1/2 text-gray-300" />
                            </div>
                            {kontrolHapus("npwp")}
                        </Field>
                        <Field
                            name="no_rek_bca"
                            label="No. Rekening BCA"
                            error={errors.no_rek_bca}
                            bantuan={bantuanSensitif(dataSensitif.no_rek_bca, "Rekening tujuan transfer gaji.", { jenis: "no_rek_bca" })}
                        >
                            <div className="relative">
                                <TextInput
                                    {...props("no_rek_bca")}
                                    inputMode="numeric"
                                    autoComplete="off"
                                    placeholder={isEdit ? placeholderSensitif(dataSensitif.no_rek_bca) : undefined}
                                    disabled={dihapus("no_rek_bca")}
                                    className={kelasInput("no_rek_bca") + " pr-9"}
                                />
                                <Lock className="pointer-events-none absolute right-3 top-1/2 mt-0.5 h-4 w-4 -translate-y-1/2 text-gray-300" />
                            </div>
                            {kontrolHapus("no_rek_bca")}
                        </Field>
                        <Field
                            name="no_bpjs_kesehatan"
                            label="No. BPJS Kesehatan"
                            error={errors.no_bpjs_kesehatan}
                            bantuan={bantuanSensitif(dataSensitif.no_bpjs_kesehatan, null, { jenis: "no_bpjs_kesehatan" })}
                        >
                            <TextInput
                                {...props("no_bpjs_kesehatan")}
                                inputMode="numeric"
                                autoComplete="off"
                                placeholder={isEdit ? placeholderSensitif(dataSensitif.no_bpjs_kesehatan) : undefined}
                                disabled={dihapus("no_bpjs_kesehatan")}
                                className={kelasInput("no_bpjs_kesehatan")}
                            />
                            {kontrolHapus("no_bpjs_kesehatan")}
                        </Field>
                        <Field
                            name="no_bpjs_ketenagakerjaan"
                            label="No. BPJS Ketenagakerjaan"
                            error={errors.no_bpjs_ketenagakerjaan}
                            bantuan={bantuanSensitif(dataSensitif.no_bpjs_ketenagakerjaan, null, { jenis: "no_bpjs_ketenagakerjaan" })}
                        >
                            <TextInput
                                {...props("no_bpjs_ketenagakerjaan")}
                                inputMode="numeric"
                                autoComplete="off"
                                placeholder={isEdit ? placeholderSensitif(dataSensitif.no_bpjs_ketenagakerjaan) : undefined}
                                disabled={dihapus("no_bpjs_ketenagakerjaan")}
                                className={kelasInput("no_bpjs_ketenagakerjaan")}
                            />
                            {kontrolHapus("no_bpjs_ketenagakerjaan")}
                        </Field>
                    </div>
                </Bagian>

                {/* ===== BAR BAWAH MENEMPEL ===== */}
                <div className="sticky bottom-0 z-20 -mx-4 border-t border-gray-200 bg-white/95 px-4 py-3 shadow-[0_-4px_12px_rgba(0,0,0,0.04)] backdrop-blur sm:-mx-6 sm:px-6 lg:mx-0 lg:rounded-t-xl lg:border-x">
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <p className="text-sm" aria-live="polite">
                            {jumlahError > 0 || errors.error ? (
                                <span className="inline-flex items-center gap-1.5 font-semibold text-red-600">
                                    <AlertCircle className="h-4 w-4" />
                                    {jumlahError > 0
                                        ? `${jumlahError} isian perlu diperbaiki`
                                        : "Gagal menyimpan, lihat pesan di atas"}
                                </span>
                            ) : isDirty ? (
                                <span className="text-amber-700">Ada perubahan yang belum disimpan</span>
                            ) : (
                                <span className="text-gray-400">
                                    {isEdit ? "Belum ada perubahan" : "Lengkapi isian bertanda *"}
                                </span>
                            )}
                        </p>
                        <div className="flex gap-2">
                            <Link href={urlKembali} className="flex-1 sm:flex-none">
                                <SecondaryButton className="w-full justify-center" disabled={processing}>
                                    Batal
                                </SecondaryButton>
                            </Link>
                            <button
                                type="submit"
                                disabled={processing}
                                aria-busy={processing}
                                className="inline-flex flex-[2] items-center justify-center gap-2 rounded-md bg-indigo-600 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 sm:flex-none"
                            >
                                {processing ? (
                                    <>
                                        <Loader2 className="h-4 w-4 animate-spin" /> Menyimpan…
                                    </>
                                ) : (
                                    <>
                                        <Save className="h-4 w-4" />
                                        {isEdit ? "Simpan Perubahan" : "Simpan Karyawan"}
                                    </>
                                )}
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    );
}
