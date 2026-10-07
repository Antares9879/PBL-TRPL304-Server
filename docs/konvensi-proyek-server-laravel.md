# Konvensi & Struktur Proyek — Server (Laravel 13)
## Smart Breeding Domba

> Dokumen ini fokus ke konvensi kode & struktur proyek sisi server. Kontrak API otoritatif: `docs/kontrak-api-smart-breeding.md` (di repo ini). Desain skema & kontrol keamanan basis data: `desain-basis-data-keamanan-smart-breeding.md`. Logika bisnis modul: `dokumen-desain-smart-breeding-domba.md`.

---

## 1. Ringkasan Stack & Versi

| Komponen | Pilihan | Catatan |
|---|---|---|
| Framework | **Laravel 13** (`laravel/framework:^13.0`) | Mensyaratkan **PHP 8.3 atau lebih baru** (didukung 8.3–8.5). PHP 8.2 tidak bisa dipakai |
| Database | MySQL 8+ (≥ 8.0.1, wajib untuk recursive CTE) | |
| Autentikasi API | Laravel Sanctum | Dipasang lewat `php artisan install:api` (cek dokumentasi resmi 13.x jika perintahnya berbeda); versi paket di-resolve otomatis oleh Composer agar kompatibel dengan Laravel 13 |
| Antrian | Queue driver `database` | Tidak butuh Redis; konsisten dengan stack MySQL |
| Gaya penulisan | **Klasik (properti kelas)**, bukan PHP Attributes | Laravel 13 mendukung Attributes secara opsional, tapi sebagian besar tutorial/contoh masih memakai gaya klasik — untuk konsistensi tim, pakai satu gaya saja di seluruh repo |

**Cek sebelum mulai (Windows + Laragon):** pastikan PHP aktif di Laragon ≥ 8.3 (`php -v`) dan MySQL ≥ 8.0.1 — dua hal ini penyebab paling umum `composer create-project` atau migrasi gagal di awal. Lingkungan deployment nanti (Docker/Railway atau lainnya) juga harus memakai PHP 8.3+.

---

## 2. Struktur Folder & File

> **Legenda:** ✅ sudah ada di skeleton Laravel (cukup diedit) · 🆕 dibuat manual / lewat `php artisan make:*` · ⚙️ dihasilkan perintah atau paket (mis. `install:api`).
> Status "default" mengacu pada skeleton Laravel 11+ yang sudah disederhanakan. Cocokkan dengan hasil `composer create-project laravel/laravel:^13.0` — bila ada perbedaan, hasil di mesin Anda yang benar.

### 2.1 Perbedaan dengan Proyek E-Outsourcing (jangan salin mentah)

Struktur ini mengikuti pola `STRUKTUR-FOLDER.md` proyek E-Outsourcing (per-folder, per-file, dengan keterangan fungsi), tapi arsitekturnya berbeda:

| Aspek | E-Outsourcing | Smart Breeding (server ini) |
|---|---|---|
| Rendering | Blade sebagai HTML shell + jQuery AJAX | **API-only** (client = Flutter). Tidak ada Blade, `web.php`, CSS/JS, Tailwind, Vite |
| Autentikasi | Session + CSRF token | **Sanctum token** (`Authorization: Bearer`), tanpa CSRF |
| Field envelope JSON | `status`, `message`, `data` | `success`, `data`, `meta` (sukses) · `success`, `message`, `errors` (error). ⚠️ **Nama field beda** — jangan terbawa kebiasaan lama |
| Model pengguna | `Pengguna` → tabel `pengguna` | `User` → tabel `users` |
| Penanganan error | `app/Exceptions/Handler.php` | `bootstrap/app.php` → `withExceptions(...)` (skeleton Laravel 11+ tidak lagi menyertakan `Handler.php`) |
| Paginasi | `paginate(20)` + nomor halaman | `cursorPaginate()` + infinite scroll |
| Controller | Page Controller + API Controller per role | **Hanya API Controller, dikelompokkan per resource**; pembatasan role lewat middleware + policy |
| Penamaan controller | `*ApiController` | `*ApiController` (konvensi tim dipertahankan) |
| Audit log | Ditulis di Service | Sama — lewat `AuditLogger` |

### 2.2 Struktur Root

```
server-laravel/
├── app/
│   ├── Console/
│   │   └── Commands/                   🆕 Artisan command kustom
│   ├── Enums/                          🆕 Backed enum (hindari magic string)
│   ├── Exceptions/                     🆕 Exception domain — BUKAN Handler.php
│   ├── Http/
│   │   ├── Controllers/                ✅ Controller.php dasar  +  🆕 Api/V1/
│   │   ├── Middleware/                 🆕
│   │   ├── Requests/                   🆕 FormRequest untuk validasi
│   │   └── Resources/                  🆕 API Resource (bentuk response)
│   ├── Jobs/                           🆕 Proses antrian
│   ├── Models/                         ✅ User.php (diedit)  +  🆕 model lain
│   ├── Policies/                       🆕 Otorisasi level-record
│   ├── Providers/                      ✅ AppServiceProvider.php (diedit)
│   ├── Queries/                        🆕 SATU-SATUNYA tempat raw SQL
│   ├── Services/                       🆕 Logika bisnis
│   └── Support/                        🆕 Helper lintas-fitur
├── bootstrap/
│   ├── app.php                         ✅ diedit: routing API, alias middleware, renderer exception
│   └── providers.php                   ✅
├── config/                             ✅ database.php diedit (koneksi mysql_migrate); sanctum.php ⚙️
├── database/
│   ├── factories/
│   ├── migrations/
│   ├── seeders/
│   └── sql/                            🆕 Skrip DBA (akun, GRANT, baseline) — dijalankan manual, bukan lewat artisan
├── docs/                               🆕 Kontrak API & dokumen desain
├── public/                             ✅ hanya index.php — tidak ada aset statis
├── routes/
│   ├── api.php                         ⚙️ dibuat `install:api`, lalu diedit
│   └── console.php                     ✅ jadwal recompute
├── scripts/                            🆕 Backup & verifikasi restore
├── storage/
│   └── app/private/import-domba/       🆕 CSV upload sementara (lihat 2.18)
├── tests/
├── .github/
│   └── pull_request_template.md        🆕
├── .env  /  .env.example  /  composer.json  /  phpunit.xml  /  artisan
└── README.md
```

**Tidak dipakai di proyek ini** (boleh dihapus agar tidak membingungkan): `routes/web.php` (jika dihapus, hapus juga baris `web:` di `bootstrap/app.php`; endpoint health `/up` bawaan boleh dipertahankan), `resources/` (views, css, js), `vite.config.js`, `package.json`.

---

### 2.3 `app/Http/Controllers/Api/V1/`

Controller **tipis**: terima request tervalidasi → panggil Service → kembalikan Resource lewat `ApiResponse`. Tidak ada logika bisnis dan tidak ada query langsung di sini.

```
app/Http/Controllers/
├── Controller.php                           ✅ default (abstract)
└── Api/V1/
    ├── AuthApiController.php                → login, logout, me                                     (Modul 5)
    ├── DombaApiController.php               → index, show, store, update,
    │                                          verify, bulkVerify, deactivate                         (Modul 1)
    ├── DombaImportApiController.php         → store (upload CSV, 202), status, errors               (Modul 1)
    ├── PedigreeApiController.php            → show                                                  (Modul 2)
    ├── PerformaApiController.php            → index, store                                          (Modul 3)
    ├── PerkawinanApiController.php          → index, store, laporkanKelahiran                       (Modul 4)
    ├── KekerabatanApiController.php         → check (Mode 1), recommend (Mode 2 & 3)                (Modul 7)
    ├── DashboardApiController.php           → summary                                               (Modul 6)
    ├── UserApiController.php                → index, store, update                                  (Modul 8)
    └── AuditLogApiController.php            → index
```

> Controller dasar di skeleton Laravel 11+ tidak lagi menyertakan trait `AuthorizesRequests`. Jika `$this->authorize()` tidak tersedia, pakai `Gate::authorize()` atau tambahkan trait tersebut ke `Controller.php`.

---

### 2.4 `app/Http/Requests/`

Satu FormRequest per aksi yang membutuhkan validasi. `authorize()` cukup `return true` — pembatasan role sudah ditangani middleware `role:` dan Policy.

```
app/Http/Requests/
├── Concerns/
│   └── CursorPaginationRules.php            → trait: aturan `cursor` (string, nullable) & `limit` (integer, 1–100)
├── Auth/
│   └── LoginRequest.php                     → email, password
├── Domba/
│   ├── IndexDombaRequest.php                → filter: status, status_verifikasi, jenis_kelamin, ras, search + cursor/limit
│   ├── StoreDombaRequest.php                → TIDAK menerima sire_id/dam_id/is_foundation_stock dari peternak
│   ├── UpdateDombaRequest.php               → admin; boleh sire_id/dam_id (harus ada di tabel domba, tidak boleh dirinya sendiri)
│   ├── VerifyDombaRequest.php               → tag_id (unique), sire_id, dam_id, is_foundation_stock
│   ├── BulkVerifyDombaRequest.php           → ids: array integer, min 1, maks. sesuai batas yang ditetapkan
│   ├── DeactivateDombaRequest.php           → alasan (opsional)
│   └── ImportDombaRequest.php               → file: csv/txt, ukuran maks. (nilai ditetapkan, lihat Hal Terbuka)
├── Pedigree/
│   └── ShowPedigreeRequest.php              → arah ∈ {leluhur, keturunan}; kedalaman integer 1–6   ← validasi ini bagian dari pertahanan SQL injection
├── Performa/
│   ├── IndexPerformaRequest.php             → domba_id wajib + cursor/limit
│   └── StorePerformaRequest.php             → client_uuid (uuid), domba_id, tanggal_catat, berat, bcs_score, catatan_kesehatan
├── Perkawinan/
│   ├── IndexPerkawinanRequest.php
│   ├── StorePerkawinanRequest.php           → sire_id (jantan), dam_id (betina), tanggal_kawin, blok_kandang
│   └── LaporkanKelahiranRequest.php         → tanggal_kelahiran, kondisi_induk, anak[] (min 1: jenis_kelamin, kondisi, bobot_lahir)
├── Kekerabatan/
│   ├── CheckKekerabatanRequest.php          → domba_a, domba_b (berbeda)
│   └── RecommendKekerabatanRequest.php      → mode ∈ {kekerabatan, gabungan}; profil ∈ {konservatif, seimbang, fokus_mutu} (wajib jika gabungan)
├── User/
│   ├── IndexUserRequest.php
│   ├── StoreUserRequest.php                 → password min. panjang sesuai kebijakan
│   └── UpdateUserRequest.php
└── AuditLog/
    └── IndexAuditLogRequest.php             → action, object_table, actor_user_id, tanggal_dari, tanggal_sampai
```

---

### 2.5 `app/Http/Resources/`

Satu Resource per bentuk response di kontrak API — memastikan field yang keluar **persis** sesuai kontrak (field internal seperti `password` tidak mungkin bocor karena tidak pernah dipetakan).

```
app/Http/Resources/
├── DombaResource.php                        → bentuk detail & item daftar domba
├── PedigreeNodeResource.php                 → simpul pohon silsilah bersarang (sire/dam) + kelengkapan_data
├── PerformaResource.php
├── PerkawinanResource.php
├── KekerabatanCheckResource.php             → nilai_f, label_risiko, tingkat_kepercayaan_data
├── KekerabatanRecommendationResource.php    → item ranking (nilai_f, skor_performa, indeks_gabungan, label)
├── DashboardSummaryResource.php
├── UserResource.php                         → termasuk jumlah_entri (nilai turunan)
├── AuditLogResource.php
└── ImportJobResource.php                    → status, total_baris, berhasil, gagal
```

> Panggil `JsonResource::withoutWrapping()` di `AppServiceProvider::boot()` supaya Resource tidak menambah pembungkus `data` sendiri — pembungkus envelope sepenuhnya dikendalikan `ApiResponse`.

---

### 2.6 `app/Models/`

| File | Tabel | Catatan |
|---|---|---|
| `User.php` | `users` | ✅ default → diedit: trait `HasApiTokens`, `$fillable` tanpa `role` (lihat 2.19 poin 2), cast `role` ke enum, `password` hashed |
| `Domba.php` | `domba` | Self-relation `sire()`/`dam()`; relasi `riwayatPerkawinan()`, `performa()`, `skorPerforma()`; cast enum |
| `PerformaDomba.php` | `performa_domba` | Append-only; tanpa jalur update/delete di kode |
| `RiwayatPerkawinan.php` | `riwayat_perkawinan` | Relasi `sire()`, `dam()`, `anak()` (hasMany Domba) |
| `SkorPerforma.php` | `skor_performa` | `$primaryKey = 'domba_id'`, `$incrementing = false`, `$timestamps = false` |
| `AuditLog.php` | `audit_log` | `$timestamps = false`; append-only |
| `ImportJob.php` | `import_job` | UUID: trait `HasUuids` (atau `$keyType = 'string'`, `$incrementing = false`) |

**Tidak ada model untuk `kekerabatan_cache`** (composite primary key tidak didukung baik oleh Eloquent) — diakses lewat `Queries/KekerabatanCacheQuery.php` memakai `DB::table()` + `upsert()`.

> Semua model **wajib** mendeklarasikan `protected $table` secara eksplisit (kecuali `User`) — lihat Bagian 3.2.

---

### 2.7 `app/Enums/`

Backed enum PHP, dipakai sebagai cast di model dan sebagai aturan `Rule::enum()` di FormRequest.

```
app/Enums/
├── RoleUser.php                  → admin, peternak
├── JenisKelamin.php              → jantan, betina
├── StatusDomba.php               → aktif, breeding_stock, non_aktif
├── StatusVerifikasi.php          → pending, terverifikasi
├── SumberEntri.php               → admin, peternak, kelahiran_tercatat
├── LabelRisiko.php               → aman, waspada, berisiko
├── TingkatKepercayaan.php        → rendah, sedang, tinggi
├── StatusDataPerforma.php        → cukup, tidak_cukup
├── CatatanAgregasi.php           → langsung, tidak_langsung
├── ModeRekomendasi.php           → kekerabatan, gabungan
├── ProfilBobot.php               → konservatif (0.7/0.3), seimbang (0.5/0.5), fokus_mutu (0.3/0.7)
└── StatusImportJob.php           → queued, processing, completed, failed
```

---

### 2.8 `app/Policies/`

Otorisasi level-record. Nama `{Model}Policy` otomatis dikenali Laravel.

```
app/Policies/
├── DombaPolicy.php               → viewAny/view/create (semua role), update/verify/deactivate (admin saja)
├── UserPolicy.php                → semua aksi: admin saja
├── AuditLogPolicy.php            → viewAny: admin saja
└── ImportJobPolicy.php           → view: admin
```

---

### 2.9 `app/Services/`

> ⚠️ **Buat folder ini manual.** Semua transaksi (`DB::transaction`) dan locking dilakukan di sini, bukan di controller.

```
app/Services/
├── DombaService.php              → store (peternak → pending), update, verify (lockForUpdate + cek ulang status),
│                                   bulkVerify, deactivate; memicu recompute inkremental setelah verifikasi
├── DombaImportService.php        → validasi skema CSV segera saat upload; proses per-chunk (1 transaksi per chunk);
│                                   catat baris gagal ke import_job
├── PedigreeService.php           → panggil PedigreeQuery lalu susun hasil datar menjadi pohon bersarang + kelengkapan_data
├── PerformaService.php           → store idempoten berdasarkan client_uuid
├── PerkawinanService.php         → store; laporkanKelahiran: SATU transaksi untuk N baris Domba anak
│                                   + N entri performa_domba awal (bobot lahir)
├── KekerabatanService.php        → tabular method + memoization (urutan topologis); hitung F untuk pasangan
│                                   / semua kandidat jantan×betina; is_foundation_stock → F=0, kepercayaan tinggi
├── PerformaScoreService.php      → normalisasi trait (min-max), skor per individu; agregasi jumlah_anak
│                                   induk vs pejantan (pejantan = tidak_langsung, bobot lebih rendah)
├── RekomendasiService.php        → Mode 2 (ranking F) & Mode 3 (indeks gabungan berbobot profil, dihitung saat request
│                                   dari nilai cache)
├── DashboardService.php          → agregat ringkasan populasi & kelengkapan silsilah
├── UserService.php               → buat akun (hash password), hitung jumlah_entri (turunan)
└── AuditLogger.php               → SATU-SATUNYA pintu penulisan audit_log; tidak pernah menyimpan password/hash/token
```

---

### 2.10 `app/Queries/`

**Satu-satunya tempat boleh ada raw SQL / `DB::table`.** Controller dan Service dilarang menulis SQL mentah.

```
app/Queries/
├── PedigreeQuery.php             → recursive CTE dua-parent, parameter binding wajib (lihat Bagian 6)
├── KekerabatanCacheQuery.php     → find(jantanId, betinaId), rankingUntuk(dombaId), upsertBatch(rows), hapusUntuk(dombaId)
└── ReproduksiQuery.php           → rata-rata jumlah anak per kelahiran per induk / per pejantan
                                    (COUNT domba GROUP BY riwayat_perkawinan_id)
```

---

### 2.11 `app/Jobs/`

```
app/Jobs/
├── ImportDombaJob.php            → proses CSV per-chunk; ubah status import_job; dispatch recompute penuh di akhir
├── RecomputeKekerabatanJob.php   → parameter: penuh | inkremental(dombaId); ShouldBeUnique (uniqueId berbasis dombaId / "penuh"; set `$uniqueFor` agar lock tidak menggantung jika worker mati di tengah job)
└── RecomputeSkorPerformaJob.php  → renormalisasi penuh; ShouldBeUnique
```

---

### 2.12 `app/Console/Commands/` & `routes/console.php`

```
app/Console/Commands/
├── RecomputeKekerabatanCommand.php     → php artisan kekerabatan:recompute {--full} {--domba=}
└── RecomputeSkorPerformaCommand.php    → php artisan skor-performa:recompute
```
`routes/console.php`: jadwalkan `RecomputeSkorPerformaJob` penuh (mis. harian dini hari) sebagai pengaman bila renormalisasi tidak terpicu oleh import. Scheduler membutuhkan `php artisan schedule:work` (dev) atau cron/Task Scheduler (server).

---

### 2.13 Middleware, Exceptions, Support, Providers, Bootstrap

```
app/Http/Middleware/
└── EnsureRole.php                → alias `role` → mis. role:admin atau role:admin,peternak; 403 dalam envelope bila tidak sesuai

app/Exceptions/
├── EntriSudahDiverifikasiException.php   → dilempar saat verifikasi ulang → 409 "sudah diverifikasi"
└── ImportFileInvalidException.php        → skema/kolom CSV tidak sesuai → 422 (sebelum job masuk antrian)

app/Support/
└── ApiResponse.php               → success($data, $meta, $status) · error($message, $errors, $status)
                                    · paginated(CursorPaginator, ResourceClass) → mengisi meta.next_cursor & has_more

app/Providers/AppServiceProvider.php   (✅ diedit)
    → RateLimiter::for('login', [20/menit per IP (didaftarkan lebih dulu), 5/menit per email+IP])
    → JsonResource::withoutWrapping()
    → Model::preventLazyLoading(!app()->isProduction())   // mendeteksi N+1 saat development

bootstrap/app.php                       (✅ diedit)
    → withRouting(api: routes/api.php, ...)
    → withMiddleware: alias ['role' => EnsureRole::class]
    → withExceptions:
         shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson())
         + renderer yang memetakan exception → envelope error (daftar pemetaan di Bagian 4.2)
```

---

### 2.14 `routes/api.php`

Dikelompokkan per **hak akses**, bukan per role-prefix (kontrak API mengelompokkan per resource). Daftarkan route statis (`bulk-verify`, `import`) **sebelum** route berparameter `{domba}` dalam grup yang sama.

```php
Route::prefix('v1')->group(function () {

    Route::post('auth/login', [AuthApiController::class, 'login'])->middleware('throttle:login');

    Route::middleware('auth:sanctum')->group(function () {

        // ── Semua role ──────────────────────────────────────────────
        Route::get('auth/me',                 [AuthApiController::class, 'me']);
        Route::post('auth/logout',            [AuthApiController::class, 'logout']);
        Route::get('dashboard/summary',       [DashboardApiController::class, 'summary']);

        Route::get('domba',                   [DombaApiController::class, 'index']);
        Route::post('domba',                  [DombaApiController::class, 'store']);        // peternak → pending
        Route::get('domba/{domba}',           [DombaApiController::class, 'show']);
        Route::get('domba/{domba}/pedigree',  [PedigreeApiController::class, 'show']);

        Route::get('performa',                [PerformaApiController::class, 'index']);
        Route::post('performa',               [PerformaApiController::class, 'store']);

        Route::get('perkawinan',              [PerkawinanApiController::class, 'index']);
        Route::post('perkawinan',             [PerkawinanApiController::class, 'store']);
        Route::post('perkawinan/{perkawinan}/laporkan-kelahiran',
                                              [PerkawinanApiController::class, 'laporkanKelahiran']);

        Route::get('kekerabatan/check',                [KekerabatanApiController::class, 'check']);
        Route::get('kekerabatan/recommend/{domba}',    [KekerabatanApiController::class, 'recommend']);

        // ── Admin saja ──────────────────────────────────────────────
        Route::middleware('role:admin')->group(function () {
            Route::post('domba/bulk-verify',          [DombaApiController::class, 'bulkVerify']);
            Route::post('domba/import',               [DombaImportApiController::class, 'store']);
            Route::get('domba/import/{job}/status',   [DombaImportApiController::class, 'status']);
            Route::get('domba/import/{job}/errors',   [DombaImportApiController::class, 'errors']);
            Route::put('domba/{domba}',               [DombaApiController::class, 'update']);
            Route::post('domba/{domba}/verify',       [DombaApiController::class, 'verify']);
            Route::post('domba/{domba}/deactivate',   [DombaApiController::class, 'deactivate']);

            Route::get('users',                       [UserApiController::class, 'index']);
            Route::post('users',                      [UserApiController::class, 'store']);
            Route::put('users/{user}',                [UserApiController::class, 'update']);

            Route::get('audit-log',                   [AuditLogApiController::class, 'index']);
        });
    });
});
```

> Model binding: parameter `{perkawinan}` cocok dengan argumen `RiwayatPerkawinan $perkawinan` di method controller; `{job}` dengan `ImportJob $job` (UUID).

---

### 2.15 `database/migrations/`

Urutan wajib mengikuti dependensi FK. **Perhatian:** `domba` dan `riwayat_perkawinan` saling merujuk (domba → `riwayat_perkawinan_id`, riwayat_perkawinan → `sire_id`/`dam_id`), jadi FK `domba.riwayat_perkawinan_id` **harus ditambahkan di migrasi terpisah setelah** kedua tabel ada (pola yang sama seperti `add_fk_diubah_oleh_to_konfigurasi_area` di proyek E-Outsourcing).

```
database/migrations/
│
├── — Tahap 0: Bawaan Laravel/paket (EDIT sebelum migrate pertama) —
├── 0001_01_01_000000_create_users_table.php       ✅ → sesuaikan kolom: nama, email, password, role, kandang_tugas;
│                                                       hapus password_reset_tokens & sessions (API-only, tidak dipakai)
├── 0001_01_01_000001_create_cache_table.php       ✅ cache & cache_locks (dibutuhkan ShouldBeUnique bila CACHE_STORE=database)
├── 0001_01_01_000002_create_jobs_table.php        ✅ jobs, job_batches, failed_jobs
├── xxxx_create_personal_access_tokens_table.php   ⚙️ Sanctum (dari install:api)
│
├── — Tahap 1: Tabel inti —
├── xxxx_create_domba_table.php                    ← FK self (sire_id, dam_id) ada; FK riwayat_perkawinan_id BELUM
├── xxxx_create_riwayat_perkawinan_table.php       ← FK ke domba & users
├── xxxx_add_fk_riwayat_perkawinan_to_domba.php    ← menutup referensi melingkar
│
├── — Tahap 2: Tabel turunan —
├── xxxx_create_performa_domba_table.php
├── xxxx_create_skor_performa_table.php
├── xxxx_create_kekerabatan_cache_table.php        ← composite primary key (pasangan_id_1, pasangan_id_2)
│
├── — Tahap 3: Log & proses —
├── xxxx_create_audit_log_table.php
├── xxxx_create_import_job_table.php
│
└── — Tahap 4: View —
    └── xxxx_create_vw_kandidat_pasangan_view.php  ← DB::statement('CREATE VIEW ...'); jalankan dengan akun migrasi
```

---

### 2.16 `database/seeders/`, `factories/`, `sql/`

```
database/seeders/
├── DatabaseSeeder.php               → urutan: UserSeeder → DombaSimulasiSeeder → PerformaSimulasiSeeder
│                                      → recompute kekerabatan & skor performa (dispatchSync)
├── UserSeeder.php                   → 1 admin + beberapa peternak (akun uji; ABORT bila environment = production)
├── DombaSimulasiSeeder.php          → ±2000 domba + riwayat_perkawinan + silsilah (memakai PedigreeGenerator)
├── PerformaSimulasiSeeder.php       → riwayat performa dengan kelengkapan bervariasi
└── Support/
    └── PedigreeGenerator.php        → parameter: rasio pejantan:induk, kedalaman generasi, % foundation stock,
                                       % induk NULL tanpa flag (data hilang), % kelahiran kembar; seed acak tetap

database/factories/
├── UserFactory.php                  ✅ diedit (kolom sesuai skema)
├── DombaFactory.php
├── PerformaDombaFactory.php
└── RiwayatPerkawinanFactory.php

database/sql/                        (skrip DBA — dijalankan manual, bukan lewat artisan)
├── 01-akun-dan-grant.sql            → CREATE USER smartbreeding_app / smartbreeding_report + GRANT
│                                      (HARUS sinkron dengan dokumen keamanan Bagian 5)
└── 02-security-baseline.sql         → hardening MySQL (hapus akun anonymous, dsb — dokumen keamanan Bagian 8)
```
> `migrate:fresh --seed` membutuhkan `DROP`, jadi jalankan dengan `--database=mysql_migrate`. `db:seed` biasa cukup memakai akun aplikasi — sekaligus menjadi bukti kecil bahwa `GRANT` akun aplikasi cukup untuk operasi normal.

---

### 2.17 `tests/`

```
tests/
├── Unit/
│   └── Services/
│       ├── KekerabatanServiceTest.php        → kasus buku teks: saudara kandung 0,25 · induk×anak 0,25 · saudara tiri 0,125
│       │                                       · sepupu pertama 0,0625 · tanpa kekerabatan 0 · foundation stock F=0 kepercayaan tinggi
│       ├── PerformaScoreServiceTest.php      → normalisasi, "data tidak cukup", agregasi induk vs pejantan
│       └── RekomendasiServiceTest.php        → indeks gabungan per profil bobot
└── Feature/
    ├── Auth/
    │   └── LoginTest.php                     → kredensial salah 401; rate limit 429
    ├── Authorization/
    │   └── RoleAccessTest.php                → peternak di endpoint admin → 403
    ├── Domba/
    │   ├── DombaCrudTest.php
    │   ├── VerifyDombaTest.php               → verifikasi ganda/konkuren hanya sekali berhasil
    │   ├── BulkVerifyTest.php
    │   ├── DeactivateDombaTest.php           → status non_aktif, tercatat di audit_log, tidak ada hapus fisik
    │   └── ImportDombaTest.php               → CSV valid / skema salah ditolak cepat / baris gagal tidak menggagalkan chunk lain
    ├── Pedigree/
    │   └── PedigreeTest.php                  → struktur pohon; payload SQL injection diperlakukan sebagai string
    ├── Performa/
    │   └── PerformaIdempotencyTest.php       → client_uuid sama dikirim ulang → tidak duplikat
    ├── Perkawinan/
    │   └── LaporkanKelahiranTest.php         → COMMIT 3 anak berhasil; ROLLBACK bila satu tag_id duplikat (tak ada baris tersimpan)
    ├── Kekerabatan/
    │   └── KekerabatanEndpointTest.php       → Mode 1 (cache & fallback pasangan tak ter-cache), Mode 2, Mode 3
    └── AuditLog/
        └── AuditLogTest.php                  → aksi kritis tercatat; endpoint hanya admin
```
> **Database uji:** `phpunit.xml` memakai koneksi `mysql_test`, bukan SQLite in-memory. Database target harus khusus uji—mis. `smartbreeding_test`—karena `RefreshDatabase` menjalankan `migrate:fresh` dan dapat menghapus seluruh tabel serta VIEW sebelum membuatnya ulang. Jangan pernah mengarahkan `DB_TEST_DATABASE` ke database development atau production.
>
> MySQL 8+ wajib dipakai untuk test yang menggunakan database, khususnya test constraint, transaksi, `lockForUpdate()`, VIEW, dan query recursive CTE. SQLite tidak dipakai sebagai workaround karena tidak meniru perilaku MySQL yang menjadi platform resmi proyek. Test murni yang tidak memakai Laravel/database tetap tidak memerlukan database.
>
> Variabel `DB_TEST_*` diisi hanya pada `.env` lokal atau secret CI. Akun test wajib berbeda dari akun runtime dan hanya diberi privilege schema pada database uji; akun ini membutuhkan hak DDL karena `RefreshDatabase`, tetapi tidak boleh memiliki akses ke database lain atau memakai `root`.

---

### 2.18 `docs/`, `scripts/`, `storage/`, `.github/`

```
docs/
├── kontrak-api-smart-breeding.md                 → SUMBER KEBENARAN kontrak API
├── desain-basis-data-keamanan-smart-breeding.md  → skema, GRANT, checklist Keamanan Basis Data
└── dokumen-desain-smart-breeding-domba.md        → desain fungsional per modul

scripts/                                          (jalankan lewat Git Bash/WSL di Windows)
├── backup-db.sh                                  → mysqldump terjadwal (checklist poin 17); kredensial lewat login-path/.my.cnf, bukan argumen perintah
└── restore-verify.sh                             → restore ke DB uji + bandingkan COUNT per tabel (poin 18)

storage/app/private/import-domba/
└── {import_job_id}.csv                           → file CSV sementara; dihapus setelah job selesai (data minimization)

.github/
└── pull_request_template.md                      → checklist: kontrak API diperbarui · GRANT/sql dicek bila skema berubah · test lulus
```

---

### 2.19 Catatan Penting Khusus Proyek Ini

1. **Folder `Services/`, `Queries/`, `Enums/`, `Policies/`, `Support/`, `Exceptions/`, `Jobs/` wajib dibuat manual** — tidak ada di skeleton.
2. **Model `User` tetap `User` → `users`.** Tambahkan trait `HasApiTokens`. **Jangan** masukkan `role`, `status_verifikasi`, `sire_id`, `dam_id`, atau `is_foundation_stock` ke `$fillable` yang bisa diisi langsung dari request — set field ini secara eksplisit di Service (mencegah *mass assignment*, mis. peternak mengirim `role: admin`).
3. **Semua model (kecuali `User`) wajib `protected $table`** — lihat Bagian 3.2.
4. **Semua response lewat `ApiResponse`; semua error lewat renderer di `bootstrap/app.php`.** Field envelope: `success` (bukan `status`).
5. **Raw SQL hanya di `app/Queries/`.** Controller dan Service tidak boleh menulis SQL mentah.
6. **`kekerabatan_cache` bukan model Eloquent** — tulis via `upsert()` per batch dalam satu transaksi.
7. **Penulisan `audit_log` hanya lewat `AuditLogger`**, dipanggil dari Service (bukan Controller).
8. **Tidak ada `delete()` pada `Domba`, `RiwayatPerkawinan`, `PerformaDomba`, dan `AuditLog`** di kode. "Hapus" = penonaktifan (`status = non_aktif`) — selaras dengan `GRANT` yang tidak memberi `DELETE` pada tabel-tabel ini.
9. **Migration yang sudah dijalankan tidak diedit** — buat migration `ALTER` baru. Satu-satunya pengecualian: file Tahap 0 sebelum `migrate` pertama kali.
10. **Migrasi dijalankan akun DBA** (`--database=mysql_migrate`); runtime memakai akun `smartbreeding_app`. Setiap tabel/kolom baru → perbarui `database/sql/01-akun-dan-grant.sql` dan dokumen keamanan.
11. **Endpoint daftar wajib `cursorPaginate()`** — bukan `get()`, `all()`, atau `paginate()`.
12. **`UserSeeder` tidak boleh berjalan di production.** Data simulasi tidak boleh berisi data nyata klien.

---

## 3. Aturan Penamaan

### 3.1 Umum
| Elemen | Konvensi | Contoh |
|---|---|---|
| API Controller | `PascalCase` + `ApiController`, namespace `Api\V1` | `DombaApiController` |
| Model | `PascalCase` tunggal | `Domba`, `PerformaDomba` |
| Service / Job / Policy | `PascalCase` + suffix peran | `KekerabatanService`, `ImportDombaJob` |
| FormRequest | `Aksi` + `Entitas` + `Request` | `StoreDombaRequest` |
| Resource | `Entitas` + `Resource` | `DombaResource` |
| Route path | `kebab-case` | `/domba/bulk-verify` |
| Kolom DB & field JSON | `snake_case` | `status_verifikasi` |

### 3.2 ⚠️ Nama Tabel — override `$table` WAJIB
Eloquent otomatis menebak nama tabel dengan **mem-pluralkan nama model berbahasa Inggris** (`Domba` → `dombas`, `AuditLog` → `audit_logs`). Skema proyek ini (dan seluruh `GRANT` di dokumen keamanan) memakai nama tabel **tanpa pluralisasi otomatis**, jadi setiap model wajib mendeklarasikannya eksplisit:

| Model | `protected $table` |
|---|---|
| `User` | `users` (default, tidak perlu override) |
| `Domba` | `domba` |
| `PerformaDomba` | `performa_domba` |
| `RiwayatPerkawinan` | `riwayat_perkawinan` |
| `KekerabatanCache` | `kekerabatan_cache` |
| `SkorPerforma` | `skor_performa` |
| `AuditLog` | `audit_log` |
| `ImportJob` | `import_job` |

**Kenapa ini bukan detail kosmetik:** akun `smartbreeding_app` hanya diberi privilege pada nama-nama tabel di atas. Kalau satu model lupa override dan Eloquent mencari `dombas`/`audit_logs`, hasilnya `table not found` di development, atau — lebih buruk — query ke tabel yang tidak tercakup `GRANT` setelah least privilege diterapkan. Migrasi juga harus membuat tabel dengan nama persis ini.

### 3.3 Model tanpa timestamp standar / composite key
- `SkorPerforma` (`terakhir_dihitung`) dan `AuditLog` (`timestamp`) tidak memakai `created_at/updated_at` → `public $timestamps = false;`
- `KekerabatanCache` punya **composite primary key** `(pasangan_id_1, pasangan_id_2)` — Eloquent tidak mendukung composite key dengan baik. **Jangan dibuat sebagai model Eloquent biasa**; tulis/baca lewat `DB::table('kekerabatan_cache')` dan **`upsert()`** per batch (jauh lebih efisien untuk recompute puluhan ribu baris dibanding save satu per satu).
- `AuditLog` bersifat append-only: model tidak boleh punya jalur `update`/`delete` di kode (konsisten dengan grant `SELECT, INSERT` saja).

---

## 4. Konvensi API

### 4.1 Routing & Middleware
Daftar route lengkap ada di **Bagian 2.14** (`routes/api.php`).
- Alias middleware `role` didaftarkan di `bootstrap/app.php` → `EnsureRole` (Bagian 2.13).
- Rate limit login: `RateLimiter::for('login', ...)` di `AppServiceProvider::boot()` mengembalikan dua `Limit`: **20/menit per IP** (urutan pertama) dan **5/menit per kombinasi email+IP**. Batas per IP mencegah penyerang mengganti-ganti email tanpa henti dari satu IP, sekaligus membatasi pertumbuhan baris di tabel `cache` (lihat 5.1). Uji dengan feature test: 21 request dengan email berbeda dari IP yang sama harus berujung 429.

### 4.2 Envelope Response & Penanganan Error Seragam
- Semua response sukses lewat `ApiResponse::success($data, $meta, $status)`.
- Error **tidak** ditangani try/catch di tiap controller. Daftarkan renderer terpusat di `bootstrap/app.php` (`withExceptions`) yang memetakan: `ValidationException`→422, `AuthenticationException`→401, `AuthorizationException`→403, `ModelNotFoundException`→404, pelanggaran unique (`tag_id`)→409, throttle→429, sisanya→500, **semuanya dalam envelope `{success:false, message, errors}`** sesuai kontrak Bagian 1.3.
- Mode production: pesan error 500 tidak boleh membocorkan detail internal (stack trace, query) — `APP_DEBUG=false`.

### 4.3 Cursor Pagination
Pakai `cursorPaginate()` bawaan Laravel dengan `orderBy('id')` (atau `id DESC` untuk audit log); petakan `nextCursor()?->encode()` → `meta.next_cursor` dan `hasMorePages()` → `meta.has_more`. Bagi client, cursor tetap **opaque** — format internalnya tidak boleh diasumsikan (kontrak Bagian 1.5 sudah diselaraskan dengan ini).

### 4.4 Transaksi & Locking
| Proses | Aturan |
|---|---|
| Laporkan kelahiran (insert N anak + N entri `performa_domba` awal) | `DB::transaction()` di `PerkawinanService`, all-or-nothing |
| Verifikasi entri | Dalam transaksi, ambil baris dengan `lockForUpdate()`, cek ulang `status_verifikasi` sebelum mengubah; jika sudah terverifikasi kembalikan respons "sudah diverifikasi" (bukan error 500) |
| Bulk verify | Satu transaksi per request; baris yang gagal validasi dilaporkan di `data.gagal`, tidak membatalkan yang berhasil (sesuai kontrak) |
| Import CSV | `ImportDombaJob` memproses per-chunk (mis. 100 baris), **satu transaksi per chunk**; baris gagal dicatat, bukan menggagalkan seluruh file |
| Job recompute | Implementasikan `ShouldBeUnique` dengan `uniqueId()` berbasis `domba_id` (atau penanda "penuh" untuk recompute total) |

### 4.5 Audit Log
Semua penulisan lewat `AuditLogger` (tidak ada `AuditLog::create` bertebaran). Aksi minimal yang dicatat: login berhasil/gagal, verify (satu/massal), edit `sire_id`/`dam_id`, bulk import, penghapusan/penonaktifan. Kolom `detail` **tidak boleh** memuat password/hash/token.

---

## 5. Konfigurasi Database & Pemisahan Akun (Implementasi Checklist Keamanan Poin 3, 5)

Laravel runtime memakai akun `smartbreeding_app` (tanpa `CREATE/DROP/ALTER`), sedangkan **migrasi dijalankan memakai akun DBA terpisah** lewat koneksi kedua di `config/database.php`:

```php
// config/database.php → 'connections'
'mysql' => [ /* DB_USERNAME=smartbreeding_app */ ],
'mysql_migrate' => [ /* DB_MIGRATION_USERNAME / DB_MIGRATION_PASSWORD — akun DBA */ ],
```
```
php artisan migrate --database=mysql_migrate
```

**`.env.example` minimal:**
```
APP_ENV=local
APP_DEBUG=true
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=smartbreeding
DB_USERNAME=smartbreeding_app
DB_PASSWORD=
DB_MIGRATION_USERNAME=
DB_MIGRATION_PASSWORD=
DB_TEST_HOST=127.0.0.1
DB_TEST_PORT=3306
DB_TEST_DATABASE=smartbreeding_test
DB_TEST_USERNAME=
DB_TEST_PASSWORD=
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=array
```
Akun `root` tidak boleh dipakai Laravel di koneksi manapun yang jalan saat runtime. `.env` di-gitignore; hanya `.env.example` yang dikomit.

### 5.1 Tabel Framework yang Ikut Butuh Privilege
Dengan pendekatan least privilege, tabel bawaan Laravel/Sanctum juga harus tercakup `GRANT`, kalau tidak login dan queue langsung gagal begitu hak akses diperketat: `personal_access_tokens`, `jobs`, `failed_jobs` (dan `cache`/`cache_locks` bila cache driver `database`). Tabel `migrations` hanya diakses akun DBA. Daftar `GRANT` lengkap ada di dokumen keamanan Bagian 5 (sudah diperbarui).

**Keputusan cache driver: `database`** (`CACHE_STORE=database`). Di proyek ini Laravel Cache hanya dipakai untuk dua hal: *lock* `ShouldBeUnique` pada job recompute dan *rate limiter* login (hasil kalkulasi kekerabatan disimpan di tabel `kekerabatan_cache`, bukan lewat Laravel Cache). Alasan memilih `database`:
- Proses web dan proses `queue:work` berjalan terpisah. Driver `file` hanya benar bila keduanya memakai filesystem yang sama; jika nanti di-deploy sebagai dua container/service terpisah, lock dan rate limit akan diam-diam tidak berlaku lintas proses. `database` selalu dibagi bersama.
- Konsisten dengan antrian (`QUEUE_CONNECTION=database`) — tidak menambah dependensi baru.
- `GRANT` untuk `cache` dan `cache_locks` sudah tercakup (dokumen keamanan Bagian 5).

Driver `file` baru masuk akal bila dipastikan satu host/satu filesystem dan ingin menghindari tabel tambahan. Driver `array` tidak boleh dipakai di production (hanya hidup selama satu proses) — hanya untuk test.

---

## 6. Pedigree Viewer — Keputusan Implementasi Query (Koreksi)

Rekomendasi sebelumnya memakai paket `staudenmeir/laravel-adjacency-list`. Setelah dicek terhadap skema nyata, **paket itu bukan pilihan yang pas untuk skema `sire_id` + `dam_id`**:

- Mode *tree* paket mengasumsikan **satu parent per node** (satu kolom parent).
- Silsilah domba punya **dua parent per individu** (jantan & betina) → itu graf, bukan pohon. Mode *graph* paket butuh **tabel pivot** (relasi many-to-many), artinya harus ada tabel `domba_parent` tambahan yang dijaga sinkron dengan `sire_id`/`dam_id` — menambah risiko dua sumber data yang bisa tidak konsisten.

**Keputusan:** satu kelas `Queries/PedigreeQuery.php` berisi recursive CTE yang menelusuri dua parent sekaligus, dengan **parameter binding** dan `kedalaman` divalidasi sebagai integer terbatas (maks 6):

```sql
WITH RECURSIVE leluhur AS (
    SELECT id, sire_id, dam_id, 0 AS depth FROM domba WHERE id = ?
    UNION ALL
    SELECT d.id, d.sire_id, d.dam_id, l.depth + 1
    FROM domba d
    JOIN leluhur l ON d.id = l.sire_id OR d.id = l.dam_id
    WHERE l.depth < ?
)
SELECT * FROM leluhur;
```
Dijalankan lewat `DB::select($sql, [$id, $kedalaman])` — **tidak pernah** string interpolation. Karena seluruh raw SQL terkonsentrasi di satu file, pengujian SQL injection (checklist poin 6, skenario 7) cukup menyasar satu titik ini.

*(Hasil query datar kemudian disusun jadi struktur pohon bersarang `sire`/`dam` di PHP sesuai bentuk response kontrak.)*

---

## 7. Modul 7 — Catatan Implementasi `KekerabatanService`

- Muat seluruh data silsilah ke memori (±2000 baris — kecil), urutkan secara **topologis** (induk sebelum anak; jangan mengandalkan urutan `id` atau tanggal lahir karena bulk import bisa menyisipkan anak sebelum induknya), lalu hitung dengan tabular method + memoization array berkunci pasangan ber-urutan tetap.
- **Cache hanya menyimpan pasangan jantan × betina berstatus breeding stock aktif**, dengan `pasangan_id_1` = jantan dan `pasangan_id_2` = betina (urutan dinormalisasi). Ini membatasi ukuran tabel (puluhan ribu baris, bukan jutaan seperti all-vs-all) dan menghindari duplikasi `(a,b)`/`(b,a)`. Controller `check` menormalisasi input `domba_a`/`domba_b` berdasarkan jenis kelamin sebelum membaca cache.
- **Keputusan (disetujui):** bila pasangan tidak ada di cache (mis. salah satu bukan breeding stock), Mode 1 melakukan perhitungan langsung untuk satu pasangan itu saja (murah dengan memoization) — sedikit melonggarkan prinsip "selalu baca dari cache" demi tidak mengembalikan 404 untuk pengecekan yang sah.
- `is_foundation_stock = true` → `F = 0`, kepercayaan **tinggi** (bukan "tidak cukup data").
- Trait `jumlah_anak_per_kelahiran` dihitung dari `COUNT(domba) GROUP BY riwayat_perkawinan_id`, agregasi dipisah induk vs pejantan (pejantan ditandai `tidak_langsung`, bobot lebih rendah) sesuai desain Modul 7.
- `RecomputeKekerabatanJob` full dipicu setelah import selesai; versi inkremental setelah verifikasi. Penulisan cache pakai `upsert()` dalam satu transaksi.

---

## 8. Data Simulasi (`DombaSimulasiSeeder`)

Karena klien tidak membagikan data, seeder ini adalah **sumber data uji utama** — harus sengaja dibuat tidak "bersih":

- Skala mendekati kondisi klien: ±2000 individu, ±1000 breeding stock aktif
- Rasio pejantan:induk dibuat timpang (parameter dikonfigurasi di seeder — angka pastinya asumsi tim, bukan fakta dari klien)
- Kedalaman silsilah bervariasi (1–5 generasi); sebagian individu `is_foundation_stock = true`; sebagian punya induk NULL **tanpa** flag foundation (mensimulasikan data hilang sungguhan) supaya perbedaan dua kondisi itu benar-benar teruji
- Kelahiran kembar/triplet; entri performa dengan variasi kelengkapan (sebagian individu "data tidak cukup")
- Seed acak ditetapkan tetap agar hasil reproducible antar anggota tim

---

## 9. Pengujian (Prioritas)

| Prioritas | Yang diuji | Cara |
|---|---|---|
| Tinggi | Kebenaran `KekerabatanService` | Unit test dengan kasus buku teks: kawin saudara kandung penuh → F = 0,25; induk × anak → F = 0,25; saudara tiri → F = 0,125; sepupu pertama → F = 0,0625; individu tanpa kekerabatan → F = 0 |
| Tinggi | SQL injection di Pedigree | Feature test dengan payload injeksi pada parameter, pastikan diperlakukan sebagai string |
| Tinggi | Rollback `laporkan-kelahiran` | Salah satu anak melanggar unique `tag_id` → tidak ada satu pun baris anak tersimpan |
| Sedang | Verifikasi konkuren | Dua request verifikasi paralel ke entri yang sama → hanya satu yang mengubah status |
| Sedang | Rate limit login, otorisasi role (403 untuk peternak di endpoint admin) | Feature test |
| Manual | Allowed vs Forbidden akses DB (`SHOW GRANTS`, `DROP TABLE` ditolak) | Dijalankan manual, hasilnya jadi evidence mata kuliah Keamanan Basis Data |

---

## 10. Alur Kerja Tim

- **Aturan PR (disepakati sebelumnya):** setiap PR yang mengubah/menambah endpoint **wajib** memperbarui `docs/kontrak-api-smart-breeding.md` di PR yang sama. Masukkan sebagai item di PR template.
- Format kode: Laravel Pint (biasanya sudah termasuk di skeleton) — jalankan sebelum commit.
- Siapa pun yang mengubah skema (migrasi) wajib memeriksa dampaknya ke daftar `GRANT` di dokumen keamanan.

---

## 11. Setup Awal (Laragon / Windows)

1. Pastikan PHP ≥ 8.3 dan MySQL ≥ 8.0.1 aktif di Laragon
2. `git clone <url-repo>` lalu `composer install`
3. `cp .env.example .env` → isi kredensial database (akun app **dan** akun migrasi), lalu `php artisan key:generate`
4. Buat database `smartbreeding` dan akun `smartbreeding_app` sesuai `GRANT` di dokumen keamanan
5. `php artisan migrate --database=mysql_migrate`
6. `php artisan db:seed --class=DombaSimulasiSeeder`
7. `php artisan serve` dan, di terminal terpisah, `php artisan queue:work` (tanpa worker, import CSV & recompute tidak akan berjalan)

---

## Hal yang Masih Terbuka

- **Pagination Mode 3 (indeks gabungan):** urutannya berbasis nilai terhitung saat request, sedangkan `cursorPaginate()` bawaan punya keterbatasan untuk urutan berbasis ekspresi. Putuskan saat implementasi Modul 7: urutan dihitung di SQL dengan alias di `select`, atau cursor kustom berbasis posisi ranking pada hasil yang sudah terurut.
- **Masa berlaku token Sanctum** (`sanctum.expiration`) belum diputuskan.
- Ukuran maksimum file CSV import belum ditentukan.
- Dukungan SSL MySQL & pembatasan host akun tergantung platform deployment (belum dipilih).
- Kompatibilitas seluruh paket pihak ketiga yang nanti ditambahkan dengan Laravel 13 perlu dicek saat instalasi (`composer require` akan menolak versi yang tidak cocok).
