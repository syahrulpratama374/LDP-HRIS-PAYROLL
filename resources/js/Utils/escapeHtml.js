/** Ubah teks biasa menjadi aman untuk disisipkan ke string HTML (mis. nama karyawan di isi surat). */
export default function escapeHtml(teks) {
    return String(teks ?? "")
        .replace(/&/g, "&amp;")
        .replace(/</g, "&lt;")
        .replace(/>/g, "&gt;")
        .replace(/"/g, "&quot;")
        .replace(/'/g, "&#39;");
}
