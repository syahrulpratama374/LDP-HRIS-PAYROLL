import { ArrowDown, ArrowUp, ArrowUpDown } from "lucide-react";

/**
 * Judul kolom tabel yang bisa diklik untuk sorting.
 * `activeSort`/`activeDir`: sort yang sedang berlaku; `onSort(column)` dipanggil saat diklik.
 */
export default function SortableHeader({
    column,
    activeSort,
    activeDir,
    onSort,
    className = "",
    children,
}) {
    const aktif = activeSort === column;
    const Ikon = !aktif ? ArrowUpDown : activeDir === "desc" ? ArrowDown : ArrowUp;

    return (
        <th
            className={className}
            aria-sort={aktif ? (activeDir === "desc" ? "descending" : "ascending") : "none"}
        >
            <button
                type="button"
                onClick={() => onSort(column)}
                className={`group inline-flex items-center gap-1 uppercase hover:text-indigo-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 rounded ${aktif ? "text-indigo-600" : ""}`}
            >
                {children}
                <Ikon
                    className={`h-3.5 w-3.5 ${aktif ? "" : "text-gray-400 group-hover:text-indigo-500"}`}
                    aria-hidden="true"
                />
            </button>
        </th>
    );
}
