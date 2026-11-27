import React, { useEffect, useRef, useState } from "react";
import AuthenticatedLayout from "@/Layouts/AuthenticatedLayout";
import { Head, Link, useForm, router, usePage } from "@inertiajs/react";
import {
    ArrowLeft,
    Briefcase,
    Camera,
    ChevronRight,
    Eye,
    EyeOff,
    FileText,
    Lock,
    Mail,
    MessageCircle,
    Network,
    Pencil,
    Phone,
    ShieldCheck,
    Upload,
    User,
    Users,
} from "lucide-react";
import InputRupiah from "@/Components/InputRupiah";
import SecondaryButton from "@/Components/SecondaryButton";
import PrimaryButton from "@/Components/PrimaryButton";
import InputLabel from "@/Components/InputLabel";
import TextInput from "@/Components/TextInput";
import InputError from "@/Components/InputError";

/* ================= HELPER TAMPILAN ================= */

const TABS = [
    { id: "biodata", label: "Biodata", icon: User },
    { id: "keluarga", label: "Keluarga & BPJS", icon: Users },
    { id: "sensitif", label: "Sensitif & Bank", icon: ShieldCheck },
    { id: "riwayat", label: "Karir & Gaji", icon: Briefcase },
    { id: "tim", label: "Tim", icon: Network },
    { id: "dokumen", label: "Dokumen", icon: FileText },
];

// Kelas ditulis lengkap (bukan dirangkai) agar tidak terbuang saat build Tailwind
const WARNA_AVATAR = [
    "bg-indigo-100 text-indigo-700",
    "bg-purple-100 text-purple-700",
    "bg-violet-100 text-violet-700",
    "bg-fuchsia-100 text-fuchsia-700",
    "bg-sky-100 text-sky-700",
    "bg-emerald-100 text-emerald-700",
    "bg-amber-100 text-amber-700",
    "bg-rose-100 text-rose-700",
];

const NAMA_BULAN = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember",
];

const kosong = (v) => v === null || v === undefined || String(v).trim() === "" || v === "-";

function inisial(nama = "") {
    const kata = nama.trim().split(/\s+/).filter(Boolean);
    if (kata.length === 0) return "?";
    return (kata[0][0] + (kata.length > 1 ? kata[kata.length - 1][0] : "")).toUpperCase();
}

function warnaAvatar(nama = "") {
    let h = 0;
    for (const c of nama) h = (h * 31 + c.charCodeAt(0)) >>> 0;
    return WARNA_AVATAR[h % WARNA_AVATAR.length];
}

/** Parse "YYYY-MM-DD" (atau ISO) tanpa geser zona waktu. */
function parseTanggal(v) {
    if (kosong(v)) return null;
    const m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) return null;
    return { y: +m[1], m: +m[2], d: +m[3] };
}

function formatTanggal(v) {
    const t = parseTanggal(v);
    return t ? `${t.d} ${NAMA_BULAN[t.m - 1]} ${t.y}` : null;
}

function masaKerja(v) {
    const t = parseTanggal(v);
    if (!t) return null;
    const now = new Date();
    let bulan = (now.getFullYear() - t.y) * 12 + (now.getMonth() + 1 - t.m);
    if (now.getDate() < t.d) bulan -= 1;
    if (bulan < 0) return null;
    const th = Math.floor(bulan / 12);
    const bl = bulan % 12;
    if (th === 0 && bl === 0) return "< 1 bulan";
    return [th ? `${th} th` : null, bl ? `${bl} bln` : null].filter(Boolean).join(" ");
}

/** Normalisasi nomor HP Indonesia ke format 62xxxx. */
function nomorInternasional(v) {
    if (kosong(v)) return null;
    let d = String(v).replace(/\D/g, "");
    if (d.startsWith("0")) d = "62" + d.slice(1);
    else if (d.startsWith("8")) d = "62" + d;
    return d.length >= 9 ? d : null;
}

function formatTelepon(v) {
    const d = nomorInternasional(v);
    if (!d || !d.startsWith("62")) return v;
    const r = d.slice(2);
    return `+62 ${[r.slice(0, 3), r.slice(3, 7), r.slice(7)].filter(Boolean).join("-")}`;
}

function samarkan(v) {
    const s = String(v);
    return s.length <= 4 ? "****" : `****${s.slice(-4)}`;
}

/** Cek apakah role user punya menu berprefix tertentu (sama dengan aturan DynamicRolePermission). */
function punyaMenu(menus = [], prefix) {
    return menus.some(
        (m) =>
            (m.route_name && m.route_name.startsWith(prefix)) ||
            punyaMenu(m.children || [], prefix),
    );
}

/* ================= KOMPONEN KECIL ================= */

function Kosong({ teks = "Belum diisi" }) {
    return <span className="italic font-normal text-gray-400">{teks}</span>;
}

function Field({ label, value, children, className = "" }) {
    return (
        <div className={`min-w-0 ${className}`}>
            <dt className="text-xs font-medium text-gray-500">{label}</dt>
            <dd className="mt-0.5 break-words text-sm font-medium text-gray-900">
                {children ?? (kosong(value) ? <Kosong /> : value)}
            </dd>
        </div>
    );
}

function Bagian({ judul, aksi, children }) {
    return (
        <section>
            <div className="mb-3 flex items-center justify-between gap-3 border-b border-gray-100 pb-2">
                <h4 className="text-sm font-bold uppercase tracking-wide text-[#2A164E]">
                    {judul}
                </h4>
                {aksi}
            </div>
            {children}
        </section>
    );
}

function Avatar({ nama, foto, size = "h-16 w-16 text-xl" }) {
    if (foto) {
        return (
            <img
                src={foto}
                alt={`Foto ${nama}`}
                className={`${size} shrink-0 rounded-full border-2 border-white object-cover shadow`}
            />
        );
    }
    return (
        <div
            className={`${size} ${warnaAvatar(nama)} flex shrink-0 items-center justify-center rounded-full font-bold shadow-inner`}
        >
            {inisial(nama)}
        </div>
    );
}

function Telepon({ nomor }) {
    const intl = nomorInternasional(nomor);
    if (kosong(nomor)) return <Kosong />;
    if (!intl) return <span>{nomor}</span>;
    return (
        <span className="flex flex-wrap items-center gap-2">
            <a href={`tel:+${intl}`} className="text-indigo-700 hover:underline">
                {formatTelepon(nomor)}
            </a>
            <a
                href={`tel:+${intl}`}
                title="Telepon"
                aria-label="Telepon"
                className="rounded-md border border-gray-200 p-1 text-gray-500 hover:bg-gray-50 hover:text-indigo-600"
            >
                <Phone className="h-3.5 w-3.5" />
            </a>
            <a
                href={`https://wa.me/${intl}`}
                target="_blank"
                rel="noreferrer"
                title="Chat WhatsApp"
                aria-label="Chat WhatsApp"
                className="rounded-md border border-gray-200 p-1 text-gray-500 hover:bg-emerald-50 hover:text-emerald-600"
            >
                <MessageCircle className="h-3.5 w-3.5" />
            </a>
        </span>
    );
}

function Terenkripsi({ ada }) {
    if (!ada) return <Kosong />;
    return (
        <span className="inline-flex items-center gap-1.5 text-gray-700">
            <Lock className="h-3.5 w-3.5 text-gray-400" />
            Tersimpan (terenkripsi)
        </span>
    );
}

function NomorTersamar({ nomor }) {
    const [tampil, setTampil] = useState(false);
    if (kosong(nomor)) return <Kosong />;
    return (
        <span className="inline-flex items-center gap-2">
            <span className="font-mono tracking-wide">
                {tampil ? nomor : samarkan(nomor)}
            </span>
            <button
                type="button"
                onClick={() => setTampil(!tampil)}
                className="inline-flex items-center gap-1 rounded-md border border-gray-200 px-1.5 py-0.5 text-xs font-medium text-gray-500 hover:bg-gray-50 hover:text-indigo-600"
            >
                {tampil ? <EyeOff className="h-3.5 w-3.5" /> : <Eye className="h-3.5 w-3.5" />}
                {tampil ? "Sembunyikan" : "Tampilkan"}
            </button>
        </span>
    );
}

/* ================= HALAMAN ================= */

export default function Show({ karyawan, jabatans = [], bawahans = [], kembaliUrl }) {
    const { auth } = usePage().props;
    const bolehEdit =
        auth?.user?.role_id === 1 || punyaMenu(auth?.menus || [], "karyawan.");

    const [activeTab, setActiveTab] = useState("biodata");
    const [showFormJabatan, setShowFormJabatan] = useState(false);
    const [showFormGaji, setShowFormGaji] = useState(false);

    const formJabatan = useForm({ jabatan_id: "", effective_date_start: "" });
    const formGaji = useForm({
        nominal_gaji_pokok: "",
        effective_date_start: "",
    });

    const formFoto = useForm({ foto_profil: null });
    const formDokumen = useForm({
        jenis_dokumen: "",
        nama_dokumen: "",
        file_dokumen: null,
    });

    const [previewUrl, setPreviewUrl] = useState(null);

    /* --- Tab bar: indikator scroll horizontal di layar kecil --- */
    const tabBarRef = useRef(null);
    const [fade, setFade] = useState({ kiri: false, kanan: false });

    const hitungFade = () => {
        const el = tabBarRef.current;
        if (!el) return;
        setFade({
            kiri: el.scrollLeft > 4,
            kanan: el.scrollLeft + el.clientWidth < el.scrollWidth - 4,
        });
    };

    useEffect(() => {
        hitungFade();
        window.addEventListener("resize", hitungFade);
        return () => window.removeEventListener("resize", hitungFade);
    }, []);

    useEffect(() => {
        const el = tabBarRef.current?.querySelector(`[data-tab="${activeTab}"]`);
        if (el && tabBarRef.current.scrollWidth > tabBarRef.current.clientWidth) {
            el.scrollIntoView({ behavior: "smooth", block: "nearest", inline: "center" });
        }
    }, [activeTab]);

    /* --- Handler (tidak diubah) --- */
    const handleUploadFoto = (e) => {
        const file = e.target.files[0];
        if (file) {
            formFoto.setData("foto_profil", file);
            formFoto.post(route("karyawan.foto.store", karyawan.id), {
                preserveScroll: true,
                onSuccess: () => formFoto.reset(),
            });
        }
    };

    const handleFileChange = (e) => {
        const file = e.target.files[0];
        formDokumen.setData("file_dokumen", file);

        if (file) {
            if (file.size > 5 * 1024 * 1024) {
                alert("Ukuran file maksimal 5MB!");
                handleBatalkanFile();
                return;
            }

            if (file.type.startsWith("image/")) {
                setPreviewUrl(URL.createObjectURL(file));
            } else if (file.type === "application/pdf") {
                setPreviewUrl("pdf");
            } else {
                setPreviewUrl(null);
            }
        }
    };

    const handleBatalkanFile = () => {
        formDokumen.setData("file_dokumen", null);
        setPreviewUrl(null);
        const fileInput = document.getElementById("file-upload-input");
        if (fileInput) fileInput.value = "";
    };

    const submitJabatan = (e) => {
        e.preventDefault();
        formJabatan.post(route("karyawan.updateJabatan", karyawan.id), {
            onSuccess: () => {
                setShowFormJabatan(false);
                formJabatan.reset();
            },
        });
    };

    const submitGaji = (e) => {
        e.preventDefault();
        formGaji.post(route("karyawan.updateGaji", karyawan.id), {
            onSuccess: () => {
                setShowFormGaji(false);
                formGaji.reset();
            },
        });
    };

    const submitDokumen = (e) => {
        e.preventDefault();
        formDokumen.post(route("karyawan.dokumen.store", karyawan.id), {
            preserveScroll: true,
            onSuccess: () => {
                formDokumen.reset();
                setPreviewUrl(null);
                const fileInput = document.getElementById("file-upload-input");
                if (fileInput) fileInput.value = "";
            },
        });
    };

    const handleDeleteDokumen = (dokumenId) => {
        if (confirm("Yakin ingin menghapus dokumen ini?")) {
            router.delete(
                route("karyawan.dokumen.destroy", {
                    id: karyawan.id,
                    dokumen_id: dokumenId,
                }),
                { preserveScroll: true },
            );
        }
    };

    /* --- Data turunan untuk tampilan --- */
    const urlDaftar = kembaliUrl || route("karyawan.index");
    const tglMasuk = karyawan.tgl_bergabung || karyawan.tgl_mulai_kerja;
    const golongan = karyawan.golongan
        ? [karyawan.golongan.kode_golongan, karyawan.golongan.nama_golongan]
              .filter(Boolean)
              .join(" · ")
        : null;
    const subjudul = karyawan.nama_posisi || karyawan.jabatan?.nama_jabatan;
    const ttl = [karyawan.tempat_lahir, formatTanggal(karyawan.tgl_lahir)]
        .filter((v) => !kosong(v))
        .join(", ");
    const tahunPendidikan =
        kosong(karyawan.tahun_masuk_pendidikan) && kosong(karyawan.tahun_lulus_pendidikan)
            ? null
            : `${karyawan.tahun_masuk_pendidikan || "?"} – ${karyawan.tahun_lulus_pendidikan || "?"}`;
    const keluargas = karyawan.keluargas || [];
    const dokumens = karyawan.dokumens || [];
    const riwayatJabatans = karyawan.riwayat_jabatans || [];

    const labelAtasan = karyawan.atasan ? (
        <Link
            href={route("karyawan.show", karyawan.atasan.id)}
            className="font-semibold text-indigo-700 hover:underline"
        >
            {karyawan.atasan.nama_lengkap}
        </Link>
    ) : karyawan.is_direksi ? (
        <span className="font-medium text-gray-600">— (Pimpinan tertinggi)</span>
    ) : (
        <span className="italic text-gray-400">Belum diatur</span>
    );

    const ringkasan = [
        { label: "NIK", value: karyawan.nik_internal },
        { label: "Departemen", value: karyawan.departemen?.nama_departemen },
        { label: "Jabatan", value: karyawan.jabatan?.nama_jabatan },
        { label: "Golongan", value: golongan },
        { label: "Atasan", node: labelAtasan },
        { label: "Tanggal Masuk", value: formatTanggal(tglMasuk) },
        { label: "Masa Kerja", value: masaKerja(tglMasuk) },
    ];

    return (
        <AuthenticatedLayout
            header={<span className="truncate">Profil Karyawan</span>}
        >
            <Head title={`Profil - ${karyawan.nama_lengkap}`} />

            <div className="mx-auto max-w-7xl px-4 py-5 sm:px-6 sm:py-6 lg:px-8">
                {/* ===== HEADER HALAMAN: breadcrumb + aksi ===== */}
                <div className="mb-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <nav aria-label="Breadcrumb" className="min-w-0">
                        <ol className="flex min-w-0 flex-wrap items-center gap-x-1 gap-y-0.5 text-sm text-gray-500 sm:flex-nowrap">
                            <li className="shrink-0">Kepegawaian</li>
                            <li className="shrink-0">
                                <ChevronRight className="h-4 w-4 text-gray-300" />
                            </li>
                            <li className="shrink-0">
                                <Link href={urlDaftar} className="hover:text-indigo-600 hover:underline">
                                    Data Karyawan
                                </Link>
                            </li>
                            <li className="shrink-0">
                                <ChevronRight className="h-4 w-4 text-gray-300" />
                            </li>
                            <li className="min-w-0 font-semibold text-[#2A164E] sm:truncate" aria-current="page">
                                {karyawan.nama_lengkap}
                            </li>
                        </ol>
                    </nav>
                    <div className="flex shrink-0 items-center gap-2">
                        {bolehEdit && (
                            <Link
                                href={route("karyawan.edit", karyawan.id)}
                                className="inline-flex items-center gap-1.5 rounded-md bg-indigo-600 px-3 py-2 text-xs font-semibold uppercase tracking-widest text-white shadow-sm transition hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2"
                            >
                                <Pencil className="h-3.5 w-3.5" /> Edit
                            </Link>
                        )}
                        <Link href={urlDaftar}>
                            <SecondaryButton className="gap-1.5 !px-3">
                                <ArrowLeft className="h-3.5 w-3.5" /> Kembali
                            </SecondaryButton>
                        </Link>
                    </div>
                </div>

                <div className="grid grid-cols-1 gap-5 lg:grid-cols-3 lg:items-start">
                    {/* ===== KARTU RINGKASAN ===== */}
                    <aside className="overflow-hidden rounded-xl border border-gray-100 bg-white shadow-sm lg:sticky lg:top-6">
                        <div className="h-1.5 bg-gradient-to-r from-[#2A164E] via-indigo-600 to-purple-500" />
                        <div className="p-5">
                            <div className="flex items-start gap-4">
                                <Avatar
                                    nama={karyawan.nama_lengkap}
                                    foto={karyawan.foto_profil}
                                    size="h-16 w-16 text-xl sm:h-20 sm:w-20 sm:text-2xl"
                                />
                                <div className="min-w-0 flex-1 pt-1">
                                    <h3 className="break-words text-lg font-bold leading-tight text-gray-900">
                                        {karyawan.nama_lengkap}
                                    </h3>
                                    <p className="mt-0.5 text-sm text-gray-500">
                                        {kosong(subjudul) ? <Kosong /> : subjudul}
                                    </p>
                                    <span
                                        className={`mt-2 inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                                            karyawan.status_aktif
                                                ? "bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200"
                                                : "bg-red-50 text-red-700 ring-1 ring-red-200"
                                        }`}
                                    >
                                        <span
                                            className={`h-1.5 w-1.5 rounded-full ${karyawan.status_aktif ? "bg-emerald-500" : "bg-red-500"}`}
                                        />
                                        {karyawan.status_aktif ? "Aktif" : "Non-aktif"}
                                    </span>
                                    <div className="mt-2">
                                        <input
                                            type="file"
                                            id="upload-foto"
                                            className="hidden"
                                            accept="image/png, image/jpeg, image/jpg"
                                            onChange={handleUploadFoto}
                                        />
                                        <label
                                            htmlFor="upload-foto"
                                            className="inline-flex cursor-pointer items-center gap-1 rounded-full border border-indigo-200 bg-indigo-50 px-2.5 py-0.5 text-[11px] font-bold text-indigo-600 transition hover:bg-indigo-100"
                                        >
                                            <Camera className="h-3 w-3" />
                                            {formFoto.processing ? "Mengunggah..." : "Ubah Foto"}
                                        </label>
                                    </div>
                                </div>
                            </div>
                            <InputError message={formFoto.errors.foto_profil} className="mt-2" />

                            <dl className="mt-5 grid grid-cols-2 gap-x-4 gap-y-3 border-t border-gray-100 pt-4 text-sm lg:grid-cols-1 lg:gap-y-0 lg:divide-y lg:divide-gray-100 lg:pt-1">
                                {ringkasan.map((r) => (
                                    <div
                                        key={r.label}
                                        className="min-w-0 lg:flex lg:items-baseline lg:justify-between lg:gap-3 lg:py-2.5"
                                    >
                                        <dt className="text-xs text-gray-500 lg:shrink-0 lg:text-sm">
                                            {r.label}
                                        </dt>
                                        <dd className="mt-0.5 break-words font-medium text-gray-900 lg:mt-0 lg:text-right">
                                            {r.node ?? (kosong(r.value) ? <Kosong /> : r.value)}
                                        </dd>
                                    </div>
                                ))}
                            </dl>
                        </div>
                    </aside>

                    {/* ===== KARTU DETAIL ===== */}
                    <div className="min-w-0 overflow-hidden rounded-xl border border-gray-100 bg-white shadow-sm lg:col-span-2 lg:self-stretch">
                        {/* Tab bar: scroll horizontal (scrollbar tersembunyi) di layar kecil, wrap di desktop */}
                        <div className="relative border-b border-gray-100">
                            <div
                                ref={tabBarRef}
                                onScroll={hitungFade}
                                role="tablist"
                                className="flex gap-1 overflow-x-auto p-2 [scrollbar-width:none] lg:flex-wrap lg:overflow-visible [&::-webkit-scrollbar]:hidden"
                            >
                                {TABS.map((tab) => {
                                    const Icon = tab.icon;
                                    const aktif = activeTab === tab.id;
                                    return (
                                        <button
                                            key={tab.id}
                                            data-tab={tab.id}
                                            role="tab"
                                            aria-selected={aktif}
                                            onClick={() => setActiveTab(tab.id)}
                                            className={`inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium transition ${
                                                aktif
                                                    ? "bg-indigo-50 text-indigo-700 ring-1 ring-indigo-200"
                                                    : "text-gray-500 hover:bg-gray-50 hover:text-gray-800"
                                            }`}
                                        >
                                            <Icon className="h-4 w-4" />
                                            {tab.label}
                                        </button>
                                    );
                                })}
                            </div>
                            {fade.kiri && (
                                <div className="pointer-events-none absolute inset-y-0 left-0 w-8 bg-gradient-to-r from-white to-transparent lg:hidden" />
                            )}
                            {fade.kanan && (
                                <div className="pointer-events-none absolute inset-y-0 right-0 flex w-10 items-center justify-end bg-gradient-to-l from-white via-white/80 to-transparent pr-1 lg:hidden">
                                    <ChevronRight className="h-4 w-4 text-gray-400" />
                                </div>
                            )}
                        </div>

                        <div className="p-4 sm:p-6">
                            {/* ----- BIODATA ----- */}
                            {activeTab === "biodata" && (
                                <div className="space-y-6">
                                    <Bagian judul="Data Pribadi">
                                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <Field label="Tempat, Tanggal Lahir" value={ttl} />
                                            <Field label="Jenis Kelamin" value={karyawan.jenis_kelamin} />
                                            <Field label="Agama" value={karyawan.agama} />
                                            <Field label="Status Pernikahan" value={karyawan.status_pernikahan} />
                                        </dl>
                                    </Bagian>
                                    <Bagian judul="Kontak">
                                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <Field label="Email Kantor (Login)">
                                                {kosong(karyawan.email_kantor) ? (
                                                    <Kosong />
                                                ) : (
                                                    <a
                                                        href={`mailto:${karyawan.email_kantor}`}
                                                        className="inline-flex items-center gap-1.5 text-indigo-700 hover:underline"
                                                    >
                                                        <Mail className="h-3.5 w-3.5 shrink-0" />
                                                        <span className="break-all">{karyawan.email_kantor}</span>
                                                    </a>
                                                )}
                                            </Field>
                                            <Field label="No. Telepon">
                                                <Telepon nomor={karyawan.no_telp} />
                                            </Field>
                                            <Field label="Nama Kontak Darurat" value={karyawan.nama_kontak_darurat} />
                                            <Field label="No. Telepon Darurat">
                                                <Telepon nomor={karyawan.no_telp_darurat} />
                                            </Field>
                                        </dl>
                                    </Bagian>
                                    <Bagian judul="Pendidikan Terakhir">
                                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <Field label="Jenjang" value={karyawan.pendidikan_terakhir} />
                                            <Field label="Sekolah / Perguruan Tinggi" value={karyawan.nama_sekolah} />
                                            <Field label="Jurusan" value={karyawan.jurusan} />
                                            <Field label="Tahun Masuk – Lulus" value={tahunPendidikan} />
                                        </dl>
                                    </Bagian>
                                    <Bagian judul="Alamat">
                                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <Field label="Alamat KTP" value={karyawan.alamat_ktp} />
                                            <Field label="Alamat Domisili" value={karyawan.alamat_domisili} />
                                        </dl>
                                    </Bagian>
                                </div>
                            )}

                            {/* ----- KELUARGA ----- */}
                            {activeTab === "keluarga" && (
                                <Bagian judul="Anggota Keluarga">
                                    {keluargas.length > 0 ? (
                                        <>
                                            {/* Desktop: tabel */}
                                            <div className="hidden overflow-hidden rounded-lg border border-gray-100 sm:block">
                                                <table className="w-full text-left text-sm">
                                                    <thead className="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                                                        <tr>
                                                            <th className="px-4 py-2.5">Relasi</th>
                                                            <th className="px-4 py-2.5">Nama Lengkap</th>
                                                            <th className="px-4 py-2.5">NIK</th>
                                                            <th className="px-4 py-2.5">Jenis Kelamin</th>
                                                            <th className="px-4 py-2.5 text-center">Tanggungan BPJS</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y divide-gray-100">
                                                        {keluargas.map((k, i) => (
                                                            <tr key={i} className="hover:bg-gray-50">
                                                                <td className="px-4 py-2.5 font-medium">{k.jenis_relasi}</td>
                                                                <td className="px-4 py-2.5">{k.nama_anggota}</td>
                                                                <td className="px-4 py-2.5">
                                                                    {k.nik_keluarga ? k.nik_keluarga : <Terenkripsi ada={!!k.nik_keluarga_encrypted} />}
                                                                </td>
                                                                <td className="px-4 py-2.5">{kosong(k.jenis_kelamin) ? <Kosong /> : k.jenis_kelamin}</td>
                                                                <td className="px-4 py-2.5 text-center">
                                                                    <span className={`rounded-full px-2 py-0.5 text-xs font-semibold ${k.status_tanggungan_bpjs ? "bg-emerald-50 text-emerald-700" : "bg-gray-100 text-gray-500"}`}>
                                                                        {k.status_tanggungan_bpjs ? "Ya" : "Tidak"}
                                                                    </span>
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                            {/* HP: kartu */}
                                            <div className="space-y-2 sm:hidden">
                                                {keluargas.map((k, i) => (
                                                    <div key={i} className="rounded-lg border border-gray-100 p-3">
                                                        <div className="flex items-start justify-between gap-2">
                                                            <div className="min-w-0">
                                                                <p className="font-semibold text-gray-900">{k.nama_anggota}</p>
                                                                <p className="text-xs text-gray-500">
                                                                    {k.jenis_relasi}
                                                                    {!kosong(k.jenis_kelamin) && ` · ${k.jenis_kelamin}`}
                                                                </p>
                                                            </div>
                                                            <span className={`shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ${k.status_tanggungan_bpjs ? "bg-emerald-50 text-emerald-700" : "bg-gray-100 text-gray-500"}`}>
                                                                BPJS: {k.status_tanggungan_bpjs ? "Ya" : "Tidak"}
                                                            </span>
                                                        </div>
                                                        <p className="mt-2 text-xs text-gray-500">
                                                            NIK:{" "}
                                                            {k.nik_keluarga ? k.nik_keluarga : <Terenkripsi ada={!!k.nik_keluarga_encrypted} />}
                                                        </p>
                                                    </div>
                                                ))}
                                            </div>
                                        </>
                                    ) : (
                                        <p className="rounded-lg border border-dashed border-gray-200 p-6 text-center text-sm italic text-gray-400">
                                            Belum ada data keluarga.
                                        </p>
                                    )}
                                </Bagian>
                            )}

                            {/* ----- SENSITIF ----- */}
                            {activeTab === "sensitif" && (
                                <div className="space-y-6">
                                    <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                        <ShieldCheck className="mt-0.5 h-4 w-4 shrink-0" />
                                        Data rahasia. Jangan dibagikan atau di-screenshot tanpa keperluan.
                                    </div>
                                    <Bagian judul="Identitas Resmi & Bank">
                                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <Field label="No. KTP">
                                                <Terenkripsi ada={!!karyawan.no_ktp_encrypted} />
                                            </Field>
                                            <Field label="NPWP">
                                                <Terenkripsi ada={!!karyawan.npwp_encrypted} />
                                            </Field>
                                            <Field label="No. Rekening BCA">
                                                <Terenkripsi ada={!!karyawan.no_rek_bca_encrypted} />
                                            </Field>
                                        </dl>
                                    </Bagian>
                                    <Bagian judul="BPJS">
                                        <dl className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                            <Field label="No. BPJS Kesehatan">
                                                <NomorTersamar nomor={karyawan.no_bpjs_kesehatan} />
                                            </Field>
                                            <Field label="No. BPJS Ketenagakerjaan">
                                                <NomorTersamar nomor={karyawan.no_bpjs_ketenagakerjaan} />
                                            </Field>
                                        </dl>
                                    </Bagian>
                                </div>
                            )}

                            {/* ----- RIWAYAT KARIR & GAJI ----- */}
                            {activeTab === "riwayat" && (
                                <div className="space-y-8">
                                    <Bagian
                                        judul="Promosi & Mutasi Jabatan"
                                        aksi={
                                            <button
                                                onClick={() => setShowFormJabatan(!showFormJabatan)}
                                                className="shrink-0 rounded-md bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-700"
                                            >
                                                {showFormJabatan ? "Batal" : "+ Update Jabatan"}
                                            </button>
                                        }
                                    >
                                        {showFormJabatan && (
                                            <form
                                                onSubmit={submitJabatan}
                                                className="mb-5 space-y-3 rounded-lg border border-indigo-100 bg-indigo-50/60 p-4"
                                            >
                                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                    <div>
                                                        <InputLabel value="Jabatan Baru" />
                                                        <select
                                                            className="mt-1 w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                                                            value={formJabatan.data.jabatan_id}
                                                            onChange={(e) => formJabatan.setData("jabatan_id", e.target.value)}
                                                        >
                                                            <option value="">Pilih...</option>
                                                            {jabatans.map((j) => (
                                                                <option key={j.id} value={j.id}>
                                                                    {j.nama_jabatan}
                                                                </option>
                                                            ))}
                                                        </select>
                                                        <InputError message={formJabatan.errors.jabatan_id} className="mt-1" />
                                                    </div>
                                                    <div>
                                                        <InputLabel value="Tanggal Berlaku" />
                                                        <TextInput
                                                            type="date"
                                                            className="mt-1 w-full text-sm"
                                                            value={formJabatan.data.effective_date_start}
                                                            onChange={(e) => formJabatan.setData("effective_date_start", e.target.value)}
                                                        />
                                                        <InputError message={formJabatan.errors.effective_date_start} className="mt-1" />
                                                    </div>
                                                </div>
                                                <PrimaryButton disabled={formJabatan.processing}>
                                                    Simpan Jabatan Baru
                                                </PrimaryButton>
                                            </form>
                                        )}

                                        {riwayatJabatans.length > 0 ? (
                                            <ol className="relative ml-2 space-y-5 border-l-2 border-indigo-100 pl-5">
                                                {riwayatJabatans.map((r, i) => {
                                                    const berjalan = kosong(r.effective_date_end);
                                                    return (
                                                        <li key={r.id ?? i} className="relative">
                                                            <span
                                                                className={`absolute -left-[27px] top-1 h-3 w-3 rounded-full ring-4 ring-white ${berjalan ? "bg-indigo-600" : "bg-gray-300"}`}
                                                            />
                                                            <p className="flex flex-wrap items-center gap-2 font-semibold text-gray-900">
                                                                {r.jabatan?.nama_jabatan || <Kosong teks="Jabatan tidak ditemukan" />}
                                                                {berjalan && (
                                                                    <span className="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-semibold text-indigo-700">
                                                                        Saat ini
                                                                    </span>
                                                                )}
                                                            </p>
                                                            <p className="mt-0.5 text-xs text-gray-500">
                                                                {formatTanggal(r.effective_date_start) || "?"} —{" "}
                                                                {berjalan ? "sekarang" : formatTanggal(r.effective_date_end)}
                                                            </p>
                                                        </li>
                                                    );
                                                })}
                                            </ol>
                                        ) : (
                                            <p className="rounded-lg border border-dashed border-gray-200 p-6 text-center text-sm italic text-gray-400">
                                                Belum ada riwayat perubahan jabatan.
                                                {karyawan.jabatan?.nama_jabatan && (
                                                    <span className="mt-1 block not-italic text-gray-500">
                                                        Jabatan saat ini: <b className="text-gray-700">{karyawan.jabatan.nama_jabatan}</b>
                                                    </span>
                                                )}
                                            </p>
                                        )}
                                    </Bagian>

                                    <Bagian
                                        judul="Penyesuaian Gaji Pokok"
                                        aksi={
                                            <button
                                                onClick={() => setShowFormGaji(!showFormGaji)}
                                                className="shrink-0 rounded-md bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700"
                                            >
                                                {showFormGaji ? "Batal" : "+ Update Gaji"}
                                            </button>
                                        }
                                    >
                                        {showFormGaji ? (
                                            <form
                                                onSubmit={submitGaji}
                                                className="space-y-3 rounded-lg border border-emerald-100 bg-emerald-50/60 p-4"
                                            >
                                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                    <div>
                                                        <InputLabel value="Nominal Gaji Baru" />
                                                        <InputRupiah
                                                            value={formGaji.data.nominal_gaji_pokok}
                                                            onChange={(v) => formGaji.setData("nominal_gaji_pokok", v)}
                                                            className="mt-1 text-sm"
                                                        />
                                                        <InputError message={formGaji.errors.nominal_gaji_pokok} className="mt-1" />
                                                    </div>
                                                    <div>
                                                        <InputLabel value="Tanggal Berlaku" />
                                                        <TextInput
                                                            type="date"
                                                            className="mt-1 w-full text-sm"
                                                            value={formGaji.data.effective_date_start}
                                                            onChange={(e) => formGaji.setData("effective_date_start", e.target.value)}
                                                        />
                                                        <InputError message={formGaji.errors.effective_date_start} className="mt-1" />
                                                    </div>
                                                </div>
                                                <PrimaryButton disabled={formGaji.processing}>
                                                    Simpan Gaji Baru
                                                </PrimaryButton>
                                            </form>
                                        ) : (
                                            <p className="text-sm text-gray-500">
                                                Gunakan <b>+ Update Gaji</b> untuk mencatat gaji pokok baru beserta tanggal berlakunya.
                                            </p>
                                        )}
                                    </Bagian>
                                </div>
                            )}

                            {/* ----- STRUKTUR TIM ----- */}
                            {activeTab === "tim" && (
                                <div className="space-y-6">
                                    <Bagian judul="Atasan Langsung">
                                        {karyawan.atasan ? (
                                            <Link
                                                href={route("karyawan.show", karyawan.atasan.id)}
                                                className="flex items-center gap-3 rounded-lg border border-gray-100 p-3 transition hover:border-indigo-200 hover:bg-indigo-50/40"
                                            >
                                                <Avatar nama={karyawan.atasan.nama_lengkap} foto={karyawan.atasan.foto_profil} size="h-10 w-10 text-sm" />
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-semibold text-gray-900">{karyawan.atasan.nama_lengkap}</p>
                                                    <p className="truncate text-xs text-gray-500">{karyawan.atasan.nama_posisi || karyawan.atasan.nik_internal}</p>
                                                </div>
                                                <ChevronRight className="h-4 w-4 shrink-0 text-gray-300" />
                                            </Link>
                                        ) : (
                                            <p className="text-sm">{labelAtasan}</p>
                                        )}
                                    </Bagian>
                                    <Bagian judul={`Bawahan Langsung (${bawahans?.length || 0})`}>
                                        {bawahans && bawahans.length > 0 ? (
                                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                                {bawahans.map((b) => (
                                                    <Link
                                                        key={b.id}
                                                        href={route("karyawan.show", b.id)}
                                                        className="flex items-center gap-3 rounded-lg border border-gray-100 p-3 transition hover:border-indigo-200 hover:bg-indigo-50/40"
                                                    >
                                                        <Avatar nama={b.nama_lengkap} foto={b.foto_profil} size="h-10 w-10 text-sm" />
                                                        <div className="min-w-0 flex-1">
                                                            <p className="truncate text-sm font-semibold text-gray-900">{b.nama_lengkap}</p>
                                                            <p className="truncate text-xs text-gray-500">
                                                                {[b.nik_internal, b.nama_posisi || b.jabatan?.nama_jabatan].filter(Boolean).join(" · ")}
                                                            </p>
                                                        </div>
                                                        <ChevronRight className="h-4 w-4 shrink-0 text-gray-300" />
                                                    </Link>
                                                ))}
                                            </div>
                                        ) : (
                                            <p className="rounded-lg border border-dashed border-gray-200 p-6 text-center text-sm italic text-gray-400">
                                                Karyawan ini belum memiliki bawahan langsung.
                                            </p>
                                        )}
                                    </Bagian>
                                </div>
                            )}

                            {/* ----- DOKUMEN ----- */}
                            {activeTab === "dokumen" && (
                                <div className="space-y-6">
                                    <Bagian judul={`Dokumen Tersimpan (${dokumens.length})`}>
                                        {dokumens.length > 0 ? (
                                            <div className="space-y-2">
                                                {dokumens.map((doc) => (
                                                    <div
                                                        key={doc.id}
                                                        className="flex flex-col gap-2 rounded-lg border border-gray-100 p-3 sm:flex-row sm:items-center sm:justify-between"
                                                    >
                                                        <div className="flex min-w-0 items-center gap-3">
                                                            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-orange-50 text-orange-600">
                                                                <FileText className="h-4 w-4" />
                                                            </div>
                                                            <div className="min-w-0">
                                                                <p className="truncate text-sm font-semibold text-gray-800">{doc.nama_dokumen}</p>
                                                                <p className="truncate text-xs text-gray-400">{doc.jenis_dokumen}</p>
                                                            </div>
                                                        </div>
                                                        <div className="flex shrink-0 gap-2 pl-12 sm:pl-0">
                                                            <a
                                                                href={doc.file_url}
                                                                target="_blank"
                                                                rel="noreferrer"
                                                                className="rounded-md border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                                                            >
                                                                Lihat
                                                            </a>
                                                            <button
                                                                type="button"
                                                                onClick={() => handleDeleteDokumen(doc.id)}
                                                                className="rounded-md border border-red-200 bg-red-50 px-2.5 py-1 text-xs font-semibold text-red-700 hover:bg-red-100"
                                                            >
                                                                Hapus
                                                            </button>
                                                        </div>
                                                    </div>
                                                ))}
                                            </div>
                                        ) : (
                                            <p className="rounded-lg border border-dashed border-gray-200 p-6 text-center text-sm italic text-gray-400">
                                                Belum ada dokumen terunggah.
                                            </p>
                                        )}
                                    </Bagian>

                                    <Bagian judul="Upload Dokumen Baru">
                                        <form
                                            onSubmit={submitDokumen}
                                            className="space-y-4 rounded-lg border border-gray-100 bg-gray-50/60 p-4"
                                        >
                                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                                <div>
                                                    <InputLabel value="Jenis Dokumen" />
                                                    <TextInput
                                                        className="mt-1 w-full text-sm"
                                                        value={formDokumen.data.jenis_dokumen}
                                                        onChange={(e) => formDokumen.setData("jenis_dokumen", e.target.value)}
                                                        placeholder="KTP / Sertifikat / Ijazah"
                                                    />
                                                    <InputError message={formDokumen.errors.jenis_dokumen} className="mt-1" />
                                                </div>
                                                <div>
                                                    <InputLabel value="Nama Dokumen" />
                                                    <TextInput
                                                        className="mt-1 w-full text-sm"
                                                        value={formDokumen.data.nama_dokumen}
                                                        onChange={(e) => formDokumen.setData("nama_dokumen", e.target.value)}
                                                        placeholder="Scan KTP Asli"
                                                    />
                                                    <InputError message={formDokumen.errors.nama_dokumen} className="mt-1" />
                                                </div>
                                            </div>
                                            <div>
                                                <InputLabel value="File Berkas (PDF/Gambar Max 5MB)" />
                                                <input
                                                    type="file"
                                                    id="file-upload-input"
                                                    onChange={handleFileChange}
                                                    className="mt-1 block w-full text-sm text-gray-500 file:mr-4 file:rounded-md file:border-0 file:bg-indigo-600 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-indigo-700"
                                                />
                                                <InputError message={formDokumen.errors.file_dokumen} className="mt-1" />
                                            </div>
                                            <PrimaryButton disabled={formDokumen.processing} className="gap-1.5">
                                                <Upload className="h-3.5 w-3.5" /> Upload Dokumen
                                            </PrimaryButton>
                                        </form>
                                    </Bagian>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
