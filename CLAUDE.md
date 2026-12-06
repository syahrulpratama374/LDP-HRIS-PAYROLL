# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

LDP HRIS & Payroll — an internal HR/payroll system (Indonesian domain language throughout: *karyawan* = employee, *cuti* = leave, *lembur* = overtime, *pinjaman/kasbon* = loan, *SPJ* = travel expense claim, *surat keluar/masuk* = outgoing/incoming letters, *absensi* = attendance). Code comments, UI text, flash messages and commit messages are in Indonesian; keep new code consistent with that.

Stack: Laravel 13 (PHP 8.3+), Inertia v2 + React 18 (JSX, no TypeScript), Tailwind 3, Vite, Ziggy for named routes in JS, DomPDF for PDFs, simple-qrcode, intervention/image. Scaffolded from Laravel Breeze.

## Commands

```sh
composer setup                 # install, .env, key, migrate, npm build
composer dev                   # runs `php artisan dev` (server + vite etc.)
npm run dev / npm run build    # Vite only
php artisan migrate:fresh --seed
php artisan db:seed                      # DatabaseSeeder runs ALL seeders (incl. MenuSeeder, UserSeeder admin). WARNING: MenuSeeder TRUNCATEs menus + role_has_menus (custom Role Management changes are lost)

composer test                  # config:clear + php artisan test
php artisan test --filter=ProfileTest     # single test class / method
vendor/bin/pint                # PHP formatter (no JS linter configured)

php artisan ldp:daily-automation   # scheduled daily 00:00 (routes/console.php)
php artisan ai:snapshot            # regenerates AI_CONTEXT.md (dir tree, routes, live DB schema)
```

Docker: `docker-compose up` brings up `app` (php-fpm), nginx on :8000, MySQL 8 (`ldp_hris_payroll`, root/root), Redis, and a Vite container on :5173. The local `.env` uses `DB_HOST=mysql`, so artisan commands touching the DB must run inside the `app` container (`docker exec -it ldp_app php artisan ...`). Tests use in-memory SQLite (phpunit.xml). The suite has 910 tests (705 test methods in 103 files, as of 2026-12-06): Breeze auth/profile plus feature tests under `tests/Feature/{Kepegawaian,Keuangan,Persuratan,Sistem,Spj}` (WhatsApp tests in `tests/Feature/Sistem/WhatsApp`), `DashboardTest`, and unit tests in `tests/Unit`.

`AI_CONTEXT.md` contains a generated dump of every table's columns — check it for schema before reading migrations (regenerate with `ai:snapshot` if stale).

## Architecture

### Authorization is database-driven (menus ↔ roles)
- All app routes live in `routes/web.php` inside one `['auth', 'verified', 'dynamic.role']` group. Public exceptions: asset QR scan (`/scan-aset/{kode}`) and letter verification (`/verifikasi/surat/{uuid}`, `/v/{uuid}`).
- `App\Http\Middleware\DynamicRolePermission` allows a request only if the current **route name** exists in the `menus` table and is attached to the user's role (`role_has_menus` pivot). If no exact match, it falls back to the menu route's **full resource prefix** (the menu route name minus its last segment): menu `admin.payroll.index` grants `admin.payroll.*` (e.g. `admin.payroll.generate`) but NOT `admin.komponen.*` or `admin.pinjaman.*`. The prefix fallback applies only to routes that have **no menu row of their own**: a route registered in `menus` (e.g. `absensi.index` Monitor Absensi) opens only for roles attached to that exact menu, even if another menu they own shares its prefix (e.g. `absensi.create`). Unnamed routes, `dashboard` and `profile.*` bypass the check; `role_id === 1` (Admin) bypasses everything. The same logic is exposed as `DynamicRolePermission::bolehAkses($user, $routeName)` (used by the dashboard to hide links that would 403) — reuse it instead of re-implementing the check.
- Consequence: **every new route must be named**, and needs a menu row (via `MenuSeeder` or the Role Management UI at `admin.role.index`) sharing its resource prefix, or non-admins get 403. To check a role's access: `role_has_menus` joined to `menus.route_name` for that `role_id` (read-only query), or log in as a test account of that role.
- `MenuSeeder` **truncates** `menus` and `role_has_menus` and rebuilds them. Do not run it (or a full `db:seed`) to sync a single menu/access change on an existing DB; insert the specific `menus`/`role_has_menus` rows instead (with a DB backup first).
- IT Ticket handling has one rule: `ItTicket::bolehDitanganiOleh($user)` (role 1 Admin or 3 HC, or a karyawan in the departemen set by `pengaturans.it_ticket_departemen_petugas`, default `HC`), exposed as Gate `tangani-it-ticket`. Status flow and handling rules live in `App\Services\ItTicket\PenangananItTicket` (`ItTicket::TRANSISI`; a petugas cannot handle a ticket they reported). `ItTicketController` (`adminIndex`/`update`) checks the Gate, and `HandleInertiaRequests::saringMenuTiket` hides the "Monitoring IT Ticket" menu (`admin.ticket.index`) from users who fail it, even if their role has the menu row. Employees submit tickets via `ticket.*`.
- `HandleInertiaRequests` shares `auth.user` (with `role`, `karyawan.departemen`, `karyawan.jabatan`) and `auth.menus` (the role's active menu tree) to every page; the layout sidebar renders from `auth.menus`. Flash keys: `success`, `error`.
- Role IDs are hard-coded in controllers (from `UserRoleSeeder`): 1 Admin, 2 Direktur, 3 HC, 4 Finance, 5 Supervisor, 6 Karyawan. A common pattern is `if ($user->role_id == 5)` to scope lists to the supervisor's subordinates (`karyawans.atasan_id`). For the whole subordinate tree (direct and indirect) plus subordinates of active `DelegasiWewenang` givers, use `App\Services\Kepegawaian\BawahanKaryawan` (`bawahanDari`, `cakupanAtasan`; used by Monitor Absensi). There is no other role middleware (`CheckRole`/`IsAdmin` were removed as unused).

### Users vs. employees
`User` (login, `role_id`) has one `Karyawan` (HR profile: departemen, jabatan, golongan, PTKP, atasan). Most business tables key on `karyawan_id`, not `user_id`; Admin users may have no karyawan, and controllers special-case that.

### Request/approval flows
- ESS routes (`cuti`, `lembur`, `pinjaman`, `spj`, `it-ticket`, `logbook-shift`, `absensi/karyawan`) are employee-facing; the matching `admin.*` routes under `/admin` are the approval side, usually `adminIndex` + `updateStatus` in the **same controller**.
- `Approval` is polymorphic (`approvable` morph to Cuti/Lembur/SPJ). `DelegasiWewenang` lets an approver delegate authority.
- E-letter (`Persuratan/SuratKeluarController`) has its own multi-step approval chain (`ApprovalSuratKeluar`, `RuteApprovalTemplate`, `RiwayatSuratApproval`) with signature images, QR verification by UUID, templates (`MasterTemplateSurat`) and print layout settings (`PengaturanSuratLayout`), rendered to PDF via DomPDF Blade views.
- Changes are logged to `AuditTrail` from controllers explicitly (no observer).

### Payroll
`PayrollController@generate` delegates to `App\Services\Payroll\PayrollCalculator`, which builds `Payroll` + `DetailPayroll` rows per active karyawan per month/year inside a transaction, from `MasterKomponenPayroll`, PTKP, `MasterPotonganAbsensi` (`PotonganAbsensiCalculator`), BPJS (`BpjsCalculator`), PPh 21 TER (`Pph21TerCalculator`), approved overtime (`LemburCalculator`) and loan installments (`CicilanPinjaman`); employees leaving mid-month are prorated. Only `Draft` payrolls are regenerated; `finalize` (`PayrollFinalizer`) makes them immutable. The PDF slip layout comes from `SusunanSlipGaji`.
- Overtime method is the `lembur_metode` setting: `flat`, `kepmenaker`, or `tarif_tetap` (company rates per `pengajuan_lemburs.jenis_hari`, set by `JenisHariLembur` and correctable by the approver). `tarif_tetap` pays in month N the approved overtime up to the end of month N−1 that is not yet paid; `pengajuan_lemburs.payroll_id` marks which payroll paid it (every method sets it) so regenerating or switching methods never pays twice. `lembur_mulai_periode` (YYYY-MM) is the cut-over month and must be set before switching to `tarif_tetap` in production.

### Runtime settings
`Pengaturan` is a key/value table (`kunci`/`nilai`) read at runtime for business parameters (e.g. `denda_terlambat`, `tarif_lembur_per_jam`). `PengaturanController@index` sends **all** rows to props, so never store secrets there.

### WhatsApp (Fonnte)
`config/whatsapp.php` (env `WA_ENABLED`, `WA_DRIVER` log|fonnte|fake, `FONNTE_TOKEN`, `WA_TEST_RECIPIENT`, `WA_LOG_RETENSI_HARI`). Entry point `App\Services\WhatsApp\WhatsApp::antrekan($nomor, $template, $data, $karyawanId)`: writes a `whatsapp_logs` row (masked number, encrypted `isi_pesan`, status antri/terkirim/gagal/dilewati) and dispatches `App\Jobs\KirimPesanWhatsApp` (3 tries, backoff 60/300/900 s, encrypted payload). Outside `production` every message is redirected to `WA_TEST_RECIPIENT`; if empty it is only logged (`dilewati`). All message text lives in `App\Services\WhatsApp\TemplatePesan`. For Notifications use `WhatsAppChannel::class` in `via()` and return `PesanWhatsApp` from `toWhatsApp()`; `User::routeNotificationForWhatsApp()` returns `karyawan->no_telp`. Legacy `App\Services\WhatsAppService::sendNotification($nomor, $template, $data, $karyawanId)` (used by `PinjamanController` for kasbon) delegates to it; the old `pengaturans.fonnte_api_key` is no longer read.

### Frontend
Pages resolve from `resources/js/Pages/**/{Name}.jsx` via `Inertia::render('Folder/Name')`. Layouts in `resources/js/Layouts` (`AuthenticatedLayout` for every logged-in page, `GuestLayout` for most auth pages); shared components in `resources/js/Components`; icons from `lucide-react`; `Utils/formatRupiah.js` for currency. Use Ziggy's `route('name')` for URLs.

## Aturan kode
- Jangan mengirim prop bernama `auth` dari controller ke `Inertia::render`. Prop itu menimpa shared props (`auth.user` dan `auth.menus`) sehingga sidebar kosong. Di frontend, ambil data user dari `usePage().props.auth`.

## Catatan Project

Bagian ini **mengalahkan** guideline umum di blok `<laravel-boost-guidelines>` di bawah bila bertentangan (mis. "jalankan `php artisan` langsung", "`npm run build` atau minta `composer run dev`", saran deploy ke Laravel Cloud).

### Docker (PHP hanya ada di container)
- Host WSL **tidak punya PHP/Composer**. Jangan memasangnya di host.
- Start: `docker compose up -d` · Stop: `docker compose stop` · Status: `docker compose ps` (peringatan `version is obsolete` tidak berbahaya).
- Artisan/Composer: `docker compose exec -T app php artisan <perintah>` atau `docker exec -i ldp_app php artisan <perintah>`; Composer: `docker compose exec -T app composer <perintah>`.
- Test: `docker compose exec -T app php artisan test` (SQLite in-memory, tidak menyentuh DB MySQL).
  - **Jangan jalankan `php artisan config:cache` di container development.** Config ter-cache membuat nilai `phpunit.xml` diabaikan sehingga test bisa memakai MySQL asli (RefreshDatabase = `migrate:fresh`). Jika terlanjur, jalankan `docker compose exec -T app php artisan config:clear` sebelum test. `tests/TestCase::createApplication()` menghentikan test bila config ter-cache atau DB bukan sqlite `:memory:`.
  - `phpunit.xml` memaksa (`force="true"`, sebagai `<env>` **dan** `<server>`, karena Laravel membaca `$_SERVER` lebih dulu dan env container ada di sana) `APP_ENV=testing`, DB sqlite `:memory:`, `LOG_CHANNEL=null`, `WA_ENABLED=false`, `WA_DRIVER=fake`, token/nomor uji kosong. `Http::preventStrayRequests()` aktif di semua test: setiap HTTP keluar wajib `Http::fake()`.
- Build frontend: **dari host** dengan `npm run build`. Jangan build di container `ldp_vite` (jalan sebagai root, membuat `public/build` milik root lalu build dari host gagal `EACCES`).
- **Container harus sudah jalan sebelum membuka `claude`**, karena MCP `laravel-boost` dijalankan lewat `docker exec -i ldp_app php artisan boost:mcp` (scope local, tersimpan di `~/.claude.json`, tidak ada `.mcp.json`).
- URL aplikasi: `http://localhost:8000` (nginx). Vite dev server: `:5173`.
- Worker queue: service `queue` (container `ldp_queue`, user `www-data`) menjalankan `php artisan queue:work --tries=3` dengan driver `database` dan restart otomatis. **Setelah kode PHP berubah, jalankan `docker compose exec -T app php artisan queue:restart`** agar worker memuat kode baru (worker juga berhenti sendiri tiap jam lalu dihidupkan ulang). Log worker: `docker compose logs -f queue`.
- Scheduler **sengaja tidak** ditambahkan ke docker-compose (keputusan 2026-11-29), jadi jadwal di `routes/console.php` tidak berjalan otomatis di lokal.
  - **Server produksi WAJIB menjalankan scheduler** (cron `* * * * * php artisan schedule:run` atau `schedule:work`): `ldp:daily-automation` (00:00) dan pembersihan `whatsapp_logs` lewat `model:prune` (01:00).
  - Di lokal, bersihkan riwayat WhatsApp secara manual: `docker compose exec -T app php artisan model:prune --model="App\Models\WhatsappLog"`.

### Akun uji
- Daftar akun uji per role ada di `docs_la/10_progres_dan_antrean.md` §5. Login memakai **username**. Password **tidak** ditulis di file ini.

### Tool Boost & browser
- Tool database dan tinker dari Boost (`database-query`, `tinker`, dll.) **hanya untuk membaca** (SELECT, hitung, cek versi). Dilarang INSERT/UPDATE/DELETE, migrate, seed, atau membuat model lewat tool itu tanpa persetujuan dan backup DB.
- Playwright: jalankan `playwright-cli` **dari root project**. `.playwright/cli.config.json` menjadikan Chromium (`chrome-for-testing`, ada di `~/.cache/ms-playwright`) sebagai default; tanpa file itu CLI mencari Google Chrome dan gagal. Dari folder lain, tambahkan `--browser=chromium`. Output CLI ada di `.playwright-cli/` (di-ignore, bisa berisi kredensial). Jangan menyimpan password atau state login ke file yang di-commit.
- Boost menyuntikkan browser logger ke halaman saat lokal (`/_boost/browser-logs`); log itu bisa dibaca lewat tool `browser-logs`.

### Konvensi laporan
- Tandai temuan yang sudah dicek langsung (menjalankan perintah, membaca file/DB) dengan **[dicek]**, dan yang berupa dugaan dengan **(belum terverifikasi)**.

### Dokumen kerja `docs_la/` (di-`.gitignore`, backup manual)
- **`docs_la/` hanya ada di mesin lokal pengembang (Syahrul), tidak ada di repo.** Bila folder ini tidak ada, abaikan rujukan ke `docs_la/` di file ini.
- `docs_la/10_progres_dan_antrean.md`: progres, antrean kerja, aturan kerja, akun uji. **Baca di awal sesi.**
- `docs_la/11_setup_ai_tools.md`: audit dan log setup Laravel Boost + Playwright CLI.
- `docs_la/09_cek_struktur_organisasi.md`: cek data karyawan vs bagan organisasi LDP 2026.
- `docs_la/00`–`02`: audit awal, analisis & perancangan, implementasi & pengujian.
- `docs_la/03_*` (bahan bab 3, paket konteks, panduan test), `04` inventaris data dinamis, `05` status menu & pertanyaan perusahaan, `06` data uji, `07` inventaris fitur & menu, `08` progres SPJ. Sebagian perlu diperbarui (lihat antrean doc 10).
- `docs_la/backup_awal.sql`: backup DB awal (jangan dibaca ke konteks; bisa berisi data pribadi).

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.3. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain—don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/Pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v2

- Use all Inertia features from v1 and v2. Check the documentation before making changes to ensure the correct approach.
- New features: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>
