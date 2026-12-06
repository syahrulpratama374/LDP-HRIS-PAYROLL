/**
 * Penanda jatuh tempo pajak/STNK/lisensi aset (SRS 22 A8). `sisaHari` dihitung server per tanggal Jakarta:
 * < 0 = sudah lewat (merah), 0 = hari ini (merah), 1–30 = segera (kuning, sama dengan rentang pengingat),
 * > 30 = masih jauh (abu-abu).
 */
export default function PenandaJatuhTempo({ tanggal, sisaHari }) {
    if (!tanggal) return null;

    const [tahun, bulan, hari] = String(tanggal).slice(0, 10).split("-");
    const teksTanggal = `${Number(hari)}/${Number(bulan)}/${tahun}`;

    let kelas = "text-gray-500";
    let keterangan = `${sisaHari} hari lagi`;
    if (sisaHari < 0) {
        kelas = "text-red-700 font-bold";
        keterangan = `lewat ${Math.abs(sisaHari)} hari`;
    } else if (sisaHari === 0) {
        kelas = "text-red-700 font-bold";
        keterangan = "hari ini";
    } else if (sisaHari <= 30) {
        kelas = "text-amber-700 font-bold";
    }

    return (
        <div className={`text-xs mt-1 whitespace-nowrap ${kelas}`}>
            Jatuh tempo pajak: {teksTanggal}
            <span className="block text-[11px] font-semibold">({keterangan})</span>
        </div>
    );
}
