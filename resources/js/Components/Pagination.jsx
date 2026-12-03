import { Link } from "@inertiajs/react";
import { ChevronLeft, ChevronRight } from "lucide-react";

/**
 * Info jumlah + pilihan per halaman + link halaman untuk paginator Laravel
 * (`paginate()->withQueryString()`). `itemLabel` mis. "karyawan".
 */
export default function Pagination({
    paginator,
    itemLabel = "data",
    perPageOptions = [],
    onPerPageChange,
}) {
    if (!paginator) return null;

    const { from, to, total, per_page: perPage, links = [] } = paginator;

    return (
        <div className="mt-4 flex flex-col gap-3 text-sm text-gray-600 md:flex-row md:items-center md:justify-between">
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                <span>
                    {total > 0 ? (
                        <>
                            Menampilkan <span className="font-semibold text-gray-800">{from}–{to}</span> dari{" "}
                            <span className="font-semibold text-gray-800">{total}</span> {itemLabel}
                        </>
                    ) : (
                        <>Tidak ada {itemLabel}</>
                    )}
                </span>
                {perPageOptions.length > 0 && onPerPageChange && (
                    <label className="inline-flex items-center gap-2">
                        Per halaman
                        <select
                            value={perPage}
                            onChange={(e) => onPerPageChange(Number(e.target.value))}
                            className="rounded-md border-gray-300 py-1 pl-2 pr-8 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            {perPageOptions.map((n) => (
                                <option key={n} value={n}>
                                    {n}
                                </option>
                            ))}
                        </select>
                    </label>
                )}
            </div>

            {links.length > 3 && (
                <nav className="flex flex-wrap items-center gap-1" aria-label="Navigasi halaman">
                    {links.map((link, index) => {
                        const pertama = index === 0;
                        const terakhir = index === links.length - 1;
                        const isi = pertama ? (
                            <ChevronLeft className="h-4 w-4" aria-label="Sebelumnya" />
                        ) : terakhir ? (
                            <ChevronRight className="h-4 w-4" aria-label="Berikutnya" />
                        ) : (
                            <span dangerouslySetInnerHTML={{ __html: link.label }} />
                        );
                        const kelas = `inline-flex min-w-[2rem] items-center justify-center rounded border px-2.5 py-1 text-sm ${
                            link.active
                                ? "border-indigo-600 bg-indigo-600 font-bold text-white"
                                : "bg-white text-gray-700 hover:bg-gray-50"
                        }`;

                        return link.url ? (
                            <Link
                                key={index}
                                href={link.url}
                                preserveState
                                preserveScroll
                                className={kelas}
                                aria-current={link.active ? "page" : undefined}
                            >
                                {isi}
                            </Link>
                        ) : (
                            <span key={index} className={`${kelas} cursor-not-allowed opacity-50`}>
                                {isi}
                            </span>
                        );
                    })}
                </nav>
            )}
        </div>
    );
}
