# AGENTS.md

Panduan utama untuk agent AI ada di `CLAUDE.md` (konteks project, perintah, arsitektur, aturan kode, dan guideline Laravel Boost). Baca file itu sebelum mengerjakan apa pun.

Catatan penting:

- **Jangan memasang PHP atau Composer di host.** PHP 8.3 dan Composer berjalan di container Docker `app` (`ldp_app`).
- Jalankan perintah PHP/artisan/composer lewat container, misalnya `docker compose exec -T app php artisan <perintah>` atau `docker exec -i ldp_app php artisan <perintah>`.
- Laravel Boost sudah terpasang (`laravel/boost` di `require-dev`). Jangan jalankan ulang `composer require laravel/boost` atau `boost:install` tanpa persetujuan.
