const NAMA_BULAN = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni",
    "Juli", "Agustus", "September", "Oktober", "November", "Desember",
];

/** Periode bulan/tahun jadi teks, mis. (11, 2026) → "November 2026". */
export default function formatPeriode(bulan, tahun) {
    const nama = NAMA_BULAN[Number(bulan) - 1];
    if (!nama) {
        return `${bulan}/${tahun}`;
    }
    return `${nama} ${tahun}`;
}
