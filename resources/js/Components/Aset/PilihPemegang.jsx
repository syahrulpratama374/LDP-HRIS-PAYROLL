/**
 * Pilihan pemegang aset yang mengikuti aturan status (SRS 22 K2):
 * Tersedia = di gudang (pemegang dikosongkan dan dikunci), Dipakai = wajib pemegang aktif,
 * Rusak/Maintenance = opsional. Daftar karyawan hanya karyawan aktif; bila pemegang tersimpan
 * sudah nonaktif, ia tampil sebagai pilihan bertanda agar petugas sadar harus menggantinya.
 */
export default function PilihPemegang({ data, setData, errors, karyawans, pemegangNonaktif = null }) {
    const diGudang = data.status === "Tersedia";
    const wajib = data.status === "Dipakai";
    const masihNonaktif =
        pemegangNonaktif && String(data.penanggung_jawab_id) === String(pemegangNonaktif.id);

    let keterangan = "Opsional untuk aset Rusak atau Maintenance.";
    if (diGudang) {
        keterangan = "Aset berstatus Tersedia berada di gudang, jadi tidak punya pemegang.";
    } else if (wajib) {
        keterangan = "Aset berstatus Dipakai wajib punya pemegang (karyawan aktif).";
    }

    return (
        <div className="border-t border-gray-200 pt-6">
            <label
                htmlFor="penanggung_jawab_id"
                className="block text-sm font-bold text-gray-800 mb-2"
            >
                Ditugaskan Kepada / Pemegang Aset{" "}
                {wajib ? <span className="text-red-600">*</span> : !diGudang && "(Opsional)"}
            </label>
            <select
                id="penanggung_jawab_id"
                value={diGudang ? "" : data.penanggung_jawab_id}
                disabled={diGudang}
                onChange={(e) => setData("penanggung_jawab_id", e.target.value)}
                aria-invalid={errors.penanggung_jawab_id ? "true" : "false"}
                className={`block w-full rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100 disabled:text-gray-500 ${errors.penanggung_jawab_id ? "border-red-500" : "border-gray-300"}`}
            >
                <option value="">
                    {diGudang ? "Di gudang (tidak ditugaskan)" : "-- Tidak Ditugaskan Ke Siapapun --"}
                </option>
                {pemegangNonaktif && (
                    <option value={pemegangNonaktif.id}>
                        {pemegangNonaktif.nama_lengkap} (nonaktif, harus diganti)
                    </option>
                )}
                {karyawans.map((k) => (
                    <option key={k.id} value={k.id}>
                        {k.nama_lengkap} ({k.departemen?.nama_departemen || "N/A"})
                    </option>
                ))}
            </select>
            <p className="mt-1 text-xs text-gray-500">{keterangan}</p>
            {masihNonaktif && !diGudang && (
                <p className="mt-1 text-xs font-semibold text-amber-700">
                    Pemegang tersimpan sudah nonaktif. Pilih karyawan aktif atau kosongkan
                    sebelum menyimpan.
                </p>
            )}
            {errors.penanggung_jawab_id && (
                <p className="mt-1 text-xs text-red-600">{errors.penanggung_jawab_id}</p>
            )}
        </div>
    );
}
