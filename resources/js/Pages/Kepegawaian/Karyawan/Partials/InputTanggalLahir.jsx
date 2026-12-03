import { useEffect, useState } from "react";

const NAMA_BULAN = [
    "Januari",
    "Februari",
    "Maret",
    "April",
    "Mei",
    "Juni",
    "Juli",
    "Agustus",
    "September",
    "Oktober",
    "November",
    "Desember",
];

const kelasSelect =
    "block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500";

const pecah = (nilai) => {
    const cocok = /^(\d{4})-(\d{2})-(\d{2})/.exec(nilai || "");
    return cocok
        ? { tahun: cocok[1], bulan: String(Number(cocok[2])), tanggal: String(Number(cocok[3])) }
        : { tahun: "", bulan: "", tanggal: "" };
};

const jumlahHari = (tahun, bulan) =>
    bulan ? new Date(Number(tahun) || 2000, Number(bulan), 0).getDate() : 31;

/**
 * Input tanggal lahir berupa 3 dropdown (Tanggal / Bulan / Tahun) agar tidak ambigu
 * seperti format mm/dd/yyyy bawaan browser. Nilai yang dikirim tetap "YYYY-MM-DD";
 * selama belum lengkap, nilai dikirim kosong (server menolak dengan pesan wajib diisi).
 */
export default function InputTanggalLahir({ id, value, onChange, invalid = false }) {
    const [bagian, setBagian] = useState(() => pecah(value));

    // Sinkron bila nilai dari luar berubah (mis. reset form)
    useEffect(() => {
        const dariLuar = pecah(value);
        if (value) {
            setBagian(dariLuar);
        }
    }, [value]);

    const tahunSekarang = new Date().getFullYear();
    const daftarTahun = [];
    for (let t = tahunSekarang - 15; t >= 1940; t--) {
        daftarTahun.push(String(t));
    }
    if (bagian.tahun && !daftarTahun.includes(bagian.tahun)) {
        daftarTahun.push(bagian.tahun);
    }

    const ubah = (kunci, isi) => {
        const baru = { ...bagian, [kunci]: isi };
        const maks = jumlahHari(baru.tahun, baru.bulan);
        if (baru.tanggal && Number(baru.tanggal) > maks) {
            baru.tanggal = String(maks);
        }
        setBagian(baru);

        const lengkap = baru.tahun && baru.bulan && baru.tanggal;
        onChange(
            lengkap
                ? `${baru.tahun}-${baru.bulan.padStart(2, "0")}-${baru.tanggal.padStart(2, "0")}`
                : "",
        );
    };

    const hari = jumlahHari(bagian.tahun, bagian.bulan);
    const kelas = kelasSelect + (invalid ? " border-red-400" : "");

    return (
        <div className="grid grid-cols-[5rem_minmax(0,1fr)_6.75rem] gap-2">
            <select
                id={id}
                aria-label="Tanggal"
                aria-invalid={invalid || undefined}
                className={kelas}
                value={bagian.tanggal}
                onChange={(e) => ubah("tanggal", e.target.value)}
            >
                <option value="">Tgl</option>
                {Array.from({ length: hari }, (_, i) => String(i + 1)).map((t) => (
                    <option key={t} value={t}>
                        {t}
                    </option>
                ))}
            </select>
            <select
                aria-label="Bulan"
                aria-invalid={invalid || undefined}
                className={kelas}
                value={bagian.bulan}
                onChange={(e) => ubah("bulan", e.target.value)}
            >
                <option value="">Bulan</option>
                {NAMA_BULAN.map((nama, i) => (
                    <option key={nama} value={String(i + 1)}>
                        {nama}
                    </option>
                ))}
            </select>
            <select
                aria-label="Tahun"
                aria-invalid={invalid || undefined}
                className={kelas}
                value={bagian.tahun}
                onChange={(e) => ubah("tahun", e.target.value)}
            >
                <option value="">Tahun</option>
                {daftarTahun.map((t) => (
                    <option key={t} value={t}>
                        {t}
                    </option>
                ))}
            </select>
        </div>
    );
}
