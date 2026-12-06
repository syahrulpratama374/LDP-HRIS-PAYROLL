import { Link } from "@inertiajs/react";

/**
 * Form pengumuman yang dipakai halaman Tambah dan Edit (SRS 22 A7). Sasaran: Global atau satu departemen
 * (label "KODE – Nama"); batas panjang judul dan isi dari server.
 */
export default function FormPengumuman({ data, setData, errors, processing, departemens, batas, onSubmit, labelTombol }) {
    return (
        <form onSubmit={onSubmit} className="space-y-6">
            {/* Baris 1: Judul & Tipe Banner */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label className="block text-sm font-medium text-gray-700">
                        Judul Pengumuman
                    </label>
                    <input
                        type="text"
                        value={data.judul}
                        maxLength={batas?.judul}
                        onChange={(e) =>
                            setData("judul", e.target.value)
                        }
                        className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        placeholder="Contoh: Libur Nasional / Maintenance Server"
                        required
                    />
                    {errors.judul && (
                        <span className="text-red-500 text-xs">
                            {errors.judul}
                        </span>
                    )}
                </div>
                <div>
                    <label className="block text-sm font-medium text-gray-700">
                        Tipe Banner (Warna Notifikasi)
                    </label>
                    <select
                        value={data.tipe_banner}
                        onChange={(e) =>
                            setData(
                                "tipe_banner",
                                e.target.value,
                            )
                        }
                        className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 font-bold"
                    >
                        <option
                            value="Penting"
                            className="text-red-600"
                        >
                            Penting (Merah - Selalu Paling Atas)
                        </option>
                        <option
                            value="Info"
                            className="text-blue-600"
                        >
                            Info (Biru - Standar)
                        </option>
                        <option
                            value="Peringatan"
                            className="text-orange-600"
                        >
                            Peringatan (Oranye - Perhatian)
                        </option>
                        <option
                            value="Sukses"
                            className="text-green-600"
                        >
                            Sukses (Hijau - Pencapaian/Bonus)
                        </option>
                    </select>
                    {errors.tipe_banner && (
                        <span className="text-red-500 text-xs">
                            {errors.tipe_banner}
                        </span>
                    )}
                </div>
            </div>

            {/* Baris 2: Konten */}
            <div>
                <label className="block text-sm font-medium text-gray-700">
                    Isi Pengumuman
                </label>
                <textarea
                    rows="5"
                    value={data.konten}
                    onChange={(e) =>
                        setData("konten", e.target.value)
                    }
                    className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                    placeholder="Tuliskan isi pesan secara lengkap di sini..."
                    maxLength={batas?.isi}
                    required
                ></textarea>
                <span className="block text-right text-xs text-gray-400">
                    {data.konten.length.toLocaleString("id-ID")} /{" "}
                    {(batas?.isi ?? 5000).toLocaleString("id-ID")} karakter
                </span>
                {errors.konten && (
                    <span className="text-red-500 text-xs">
                        {errors.konten}
                    </span>
                )}
            </div>

            {/* Baris 3: Target Audiens */}
            <div className="bg-gray-50 p-4 rounded-lg border border-gray-200">
                <label className="block text-sm font-bold text-gray-800 mb-2">
                    Target Siaran (Audiens)
                </label>
                <select
                    value={String(data.target_audiens)}
                    onChange={(e) =>
                        setData(
                            "target_audiens",
                            e.target.value,
                        )
                    }
                    className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                >
                    <option value="Global">
                        🌎 Global (Semua Karyawan PT LDP)
                    </option>
                    {departemens &&
                        departemens.map((dept) => (
                            <option
                                key={dept.id}
                                value={dept.id}
                            >
                                🏢 Hanya Departemen:{" "}
                                {dept.kode_departemen} – {dept.nama_departemen}
                            </option>
                        ))}
                </select>
                {errors.target_audiens && (
                    <span className="text-red-500 text-xs">
                        {errors.target_audiens}
                    </span>
                )}
            </div>

            {/* Baris 4: Masa Tayang */}
            <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label className="block text-sm font-medium text-gray-700">
                        Tanggal Mulai Tayang
                    </label>
                    <input
                        type="date"
                        value={data.tgl_mulai}
                        onChange={(e) =>
                            setData("tgl_mulai", e.target.value)
                        }
                        className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        required
                    />
                    {errors.tgl_mulai && (
                        <span className="text-red-500 text-xs">
                            {errors.tgl_mulai}
                        </span>
                    )}
                </div>
                <div>
                    <label className="block text-sm font-medium text-gray-700">
                        Tanggal Selesai Tayang
                    </label>
                    <input
                        type="date"
                        value={data.tgl_selesai}
                        onChange={(e) =>
                            setData(
                                "tgl_selesai",
                                e.target.value,
                            )
                        }
                        className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        required
                    />
                    {errors.tgl_selesai && (
                        <span className="text-red-500 text-xs">
                            {errors.tgl_selesai}
                        </span>
                    )}
                </div>
            </div>

            <div className="flex justify-end space-x-3 pt-6 border-t border-gray-200">
                <Link
                    href={route("pengumuman.index")}
                    className="px-4 py-2 bg-gray-100 text-gray-700 font-bold rounded-lg hover:bg-gray-200 transition"
                >
                    Batal
                </Link>
                <button
                    type="submit"
                    disabled={processing}
                    className="px-6 py-2 bg-indigo-600 text-white font-bold rounded-lg shadow-lg hover:bg-indigo-700 disabled:opacity-50 transition"
                >
                    {labelTombol}
                </button>
            </div>
        </form>
    );
}
