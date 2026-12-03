import { useEffect, useMemo, useRef, useState } from "react";
import { Check, ChevronDown, Search, X } from "lucide-react";

/** Urutan jenjang, sama dengan Jabatan::LEVEL_JENJANG di backend (tertinggi dulu). */
const URUTAN_JENJANG = { CEO: 1, MD: 2, MGR: 3, WKM: 4, SPV: 5, STF: 6 };

const normal = (teks) => (teks || "").toString().toLowerCase();

/**
 * Pilihan atasan langsung yang bisa dicari (nama / NIK / jabatan / departemen).
 * Karyawan di departemen yang sedang dipilih tampil paling atas, lalu departemen lain,
 * masing-masing diurutkan dari jenjang tertinggi. Atasan tetap boleh dari departemen lain.
 */
export default function PilihAtasan({
    id,
    value,
    onChange,
    atasans = [],
    departemens = [],
    jabatans = [],
    departemenId,
    invalid = false,
}) {
    const [buka, setBuka] = useState(false);
    const [kata, setKata] = useState("");
    const [aktif, setAktif] = useState(0);
    const wadahRef = useRef(null);
    const cariRef = useRef(null);
    const daftarRef = useRef(null);

    const namaDept = useMemo(
        () => Object.fromEntries(departemens.map((d) => [String(d.id), d.nama_departemen])),
        [departemens],
    );
    const infoJabatan = useMemo(
        () => Object.fromEntries(jabatans.map((j) => [String(j.id), j])),
        [jabatans],
    );

    const opsi = useMemo(
        () =>
            atasans.map((a) => {
                const jabatan = infoJabatan[String(a.jabatan_id)];
                return {
                    id: String(a.id),
                    nama: a.nama_lengkap,
                    nik: a.nik_internal,
                    jabatan: a.nama_posisi || jabatan?.nama_jabatan || "",
                    urutan: URUTAN_JENJANG[jabatan?.kode_jabatan] ?? 99,
                    deptId: String(a.departemen_id ?? ""),
                    dept: namaDept[String(a.departemen_id)] || "Tanpa departemen",
                };
            }),
        [atasans, infoJabatan, namaDept],
    );

    const terpilih = opsi.find((o) => o.id === String(value ?? ""));

    const kelompok = useMemo(() => {
        const q = normal(kata).trim();
        const cocok = opsi.filter(
            (o) => !q || [o.nama, o.nik, o.jabatan, o.dept].some((t) => normal(t).includes(q)),
        );
        const urut = (a, b) =>
            a.urutan - b.urutan || a.dept.localeCompare(b.dept) || a.nama.localeCompare(b.nama);
        const deptIni = String(departemenId ?? "");
        const sama = deptIni ? cocok.filter((o) => o.deptId === deptIni).sort(urut) : [];
        const lain = cocok.filter((o) => !deptIni || o.deptId !== deptIni).sort(urut);

        const hasil = [];
        if (sama.length) {
            hasil.push({ judul: `Departemen ${namaDept[deptIni] || ""}`.trim(), item: sama });
        }
        if (lain.length) {
            hasil.push({ judul: deptIni ? "Departemen lain" : "Semua karyawan aktif", item: lain });
        }
        return hasil;
    }, [opsi, kata, departemenId, namaDept]);

    const datar = kelompok.flatMap((k) => k.item);

    useEffect(() => {
        if (!buka) {
            return undefined;
        }
        const klikLuar = (e) => {
            if (wadahRef.current && !wadahRef.current.contains(e.target)) {
                setBuka(false);
            }
        };
        document.addEventListener("mousedown", klikLuar);
        cariRef.current?.focus();
        return () => document.removeEventListener("mousedown", klikLuar);
    }, [buka]);

    useEffect(() => {
        setAktif(0);
    }, [kata]);

    useEffect(() => {
        daftarRef.current
            ?.querySelector(`[data-indeks="${aktif}"]`)
            ?.scrollIntoView({ block: "nearest" });
    }, [aktif]);

    const pilih = (idBaru) => {
        onChange(idBaru);
        setBuka(false);
        setKata("");
    };

    const tombolKeyboard = (e) => {
        if (e.key === "ArrowDown") {
            e.preventDefault();
            setAktif((i) => Math.min(i + 1, datar.length - 1));
        } else if (e.key === "ArrowUp") {
            e.preventDefault();
            setAktif((i) => Math.max(i - 1, 0));
        } else if (e.key === "Enter") {
            e.preventDefault();
            if (datar[aktif]) {
                pilih(datar[aktif].id);
            }
        } else if (e.key === "Escape") {
            e.preventDefault();
            setBuka(false);
        }
    };

    let indeks = -1;

    return (
        <div ref={wadahRef} className="relative">
            <button
                type="button"
                id={id}
                aria-haspopup="listbox"
                aria-expanded={buka}
                aria-invalid={invalid || undefined}
                onClick={() => setBuka((b) => !b)}
                className={
                    "flex min-h-[42px] w-full items-center gap-2 rounded-md border bg-white px-3 py-2 text-left text-sm shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-1 focus:ring-indigo-500 " +
                    (invalid ? "border-red-400" : "border-gray-300")
                }
            >
                <span className="min-w-0 flex-1">
                    {terpilih ? (
                        <>
                            <span className="block truncate font-medium text-gray-900">
                                {terpilih.nama}
                            </span>
                            <span className="block truncate text-xs text-gray-500">
                                {terpilih.jabatan} · {terpilih.dept}
                            </span>
                        </>
                    ) : (
                        <span className="text-gray-500">Tanpa atasan (CEO / Direksi)</span>
                    )}
                </span>
                <ChevronDown className="h-4 w-4 shrink-0 text-gray-400" />
            </button>
            {terpilih && (
                <button
                    type="button"
                    onClick={() => pilih("")}
                    className="mt-1 inline-flex items-center gap-1 text-xs text-gray-500 hover:text-red-600"
                >
                    <X className="h-3 w-3" /> Kosongkan atasan
                </button>
            )}

            {buka && (
                <div className="absolute left-0 right-0 z-30 mt-1 overflow-hidden rounded-md border border-gray-200 bg-white shadow-lg">
                    <div className="flex items-center gap-2 border-b border-gray-100 px-3">
                        <Search className="h-4 w-4 shrink-0 text-gray-400" />
                        <input
                            ref={cariRef}
                            type="text"
                            value={kata}
                            onChange={(e) => setKata(e.target.value)}
                            onKeyDown={tombolKeyboard}
                            placeholder="Cari nama, NIK, jabatan, departemen…"
                            aria-label="Cari atasan"
                            className="w-full border-0 px-0 py-2.5 text-sm focus:ring-0"
                        />
                    </div>
                    <ul ref={daftarRef} role="listbox" className="max-h-72 overflow-y-auto py-1">
                        <li>
                            <button
                                type="button"
                                onClick={() => pilih("")}
                                className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-gray-600 hover:bg-gray-50"
                            >
                                <span className="flex-1">Tanpa atasan (CEO / Direksi)</span>
                                {!terpilih && <Check className="h-4 w-4 text-indigo-600" />}
                            </button>
                        </li>
                        {kelompok.map((k) => (
                            <li key={k.judul}>
                                <p className="sticky top-0 bg-gray-50 px-3 py-1 text-[11px] font-semibold uppercase tracking-wide text-gray-500">
                                    {k.judul}
                                </p>
                                <ul>
                                    {k.item.map((o) => {
                                        indeks += 1;
                                        const iniAktif = indeks === aktif;
                                        const dipilih = terpilih?.id === o.id;
                                        return (
                                            <li key={o.id} role="option" aria-selected={dipilih}>
                                                <button
                                                    type="button"
                                                    data-indeks={indeks}
                                                    onClick={() => pilih(o.id)}
                                                    className={
                                                        "flex w-full items-center gap-2 px-3 py-2 text-left " +
                                                        (iniAktif ? "bg-indigo-50" : "hover:bg-gray-50")
                                                    }
                                                >
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block truncate text-sm font-medium text-gray-900">
                                                            {o.nama}
                                                        </span>
                                                        <span className="block truncate text-xs text-gray-500">
                                                            {o.jabatan} · {o.dept} · {o.nik}
                                                        </span>
                                                    </span>
                                                    {dipilih && <Check className="h-4 w-4 shrink-0 text-indigo-600" />}
                                                </button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </li>
                        ))}
                        {datar.length === 0 && (
                            <li className="px-3 py-4 text-center text-sm text-gray-500">
                                Tidak ada karyawan yang cocok dengan "{kata}".
                            </li>
                        )}
                    </ul>
                </div>
            )}
        </div>
    );
}
