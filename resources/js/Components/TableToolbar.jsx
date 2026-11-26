import { useEffect, useRef, useState } from "react";
import { RotateCcw, Search, X } from "lucide-react";

const kelasKontrol =
    "w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500";

/**
 * Kotak pencarian dengan debounce. `onSearch` dipanggil setelah user berhenti mengetik
 * selama `delay` ms, atau langsung saat tombol "x" ditekan.
 */
export function SearchInput({
    value = "",
    onSearch,
    placeholder = "Cari...",
    delay = 350,
    className = "",
}) {
    const [teks, setTeks] = useState(value ?? "");
    const terakhirDikirim = useRef(value ?? "");

    // Sinkron dari luar (mis. Reset filter), tanpa menimpa ketikan yang masih berjalan
    useEffect(() => {
        const nilai = value ?? "";
        if (nilai !== terakhirDikirim.current) {
            terakhirDikirim.current = nilai;
            setTeks(nilai);
        }
    }, [value]);

    useEffect(() => {
        if (teks === terakhirDikirim.current) return;
        const timer = setTimeout(() => {
            terakhirDikirim.current = teks;
            onSearch(teks);
        }, delay);
        return () => clearTimeout(timer);
    }, [teks]); // eslint-disable-line react-hooks/exhaustive-deps

    const kosongkan = () => {
        setTeks("");
        terakhirDikirim.current = "";
        onSearch("");
    };

    return (
        <div className={`relative ${className}`}>
            <Search
                className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400"
                aria-hidden="true"
            />
            <input
                type="search"
                value={teks}
                onChange={(e) => setTeks(e.target.value)}
                placeholder={placeholder}
                aria-label={placeholder}
                className={`${kelasKontrol} pl-9 pr-9 [&::-webkit-search-cancel-button]:hidden`}
            />
            {teks !== "" && (
                <button
                    type="button"
                    onClick={kosongkan}
                    className="absolute right-2 top-1/2 -translate-y-1/2 rounded p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                    aria-label="Kosongkan pencarian"
                >
                    <X className="h-4 w-4" />
                </button>
            )}
        </div>
    );
}

/** Dropdown filter. `options`: [{ value, label }]. Nilai "" berarti "semua". */
export function FilterSelect({
    value = "",
    onChange,
    options = [],
    placeholder = "Semua",
    label,
    className = "",
}) {
    return (
        <select
            value={value ?? ""}
            onChange={(e) => onChange(e.target.value)}
            aria-label={label || placeholder}
            className={`${kelasKontrol} ${value ? "border-indigo-400 text-indigo-700" : "text-gray-700"} ${className}`}
        >
            <option value="">{placeholder}</option>
            {options.map((opt) => (
                <option key={opt.value} value={opt.value}>
                    {opt.label}
                </option>
            ))}
        </select>
    );
}

/**
 * Toolbar tabel: pencarian + slot filter (children) + tombol Reset
 * yang hanya tampil bila ada filter aktif.
 */
export default function TableToolbar({
    search = "",
    onSearch,
    searchPlaceholder = "Cari...",
    hasActiveFilters = false,
    onReset,
    children,
}) {
    return (
        <div className="mb-4 flex flex-col gap-3 md:flex-row md:flex-wrap md:items-center">
            <SearchInput
                value={search}
                onSearch={onSearch}
                placeholder={searchPlaceholder}
                className="w-full md:w-72 lg:w-80"
            />
            {children && (
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3 md:flex md:flex-1 md:flex-wrap md:items-center md:[&>*]:w-48">
                    {children}
                </div>
            )}
            {hasActiveFilters && onReset && (
                <button
                    type="button"
                    onClick={onReset}
                    className="inline-flex items-center justify-center gap-1.5 self-start rounded-md px-3 py-2 text-sm font-medium text-indigo-600 hover:bg-indigo-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 md:ml-auto md:self-auto"
                >
                    <RotateCcw className="h-4 w-4" />
                    Reset filter
                </button>
            )}
        </div>
    );
}
