# Prompt Implementasi — Import Data Domba (XLSX/CSV) · Sisi Laravel

> Repo: `server-laravel` (Laravel 13, PHP ≥ 8.3, MySQL 8+). Berkas ini self-contained.
> Kontrak API otoritatif: `docs/kontrak-api-smart-breeding.md`. Konvensi: `docs/konvensi-proyek-server-laravel.md`.
> Semua keputusan di bagian 2 sudah DISETUJUI pemilik proyek. Jangan diubah tanpa bertanya.

---

## 0. Cara kerja (wajib)

1. Baca dulu kode yang disebut di bagian 1 sebelum menulis apa pun. Jangan berasumsi isi berkas; buka.
2. Bila menemukan ketidaksesuaian antara berkas ini dan kode nyata, **berhenti dan laporkan**, jangan memutuskan sendiri.
3. Setiap asumsi baru yang kamu buat
 dicatat di `docs/serah-terima-import-domba.md`, bagian "Asumsi".
4. Jangan menyentuh modul lain. Perubahan di luar daftar berkas bagian 4 harus dilaporkan dulu.
5. Jangan mengarang API library. Setelah `composer require`, baca kode/README versi yang terpasang di `vendor/` sebelum memakainya.
6. Kerjakan berurutan sesuai bagian 8, jalankan tes di tiap checkpoint, dan lapor bila ada yang tidak bisa dijalankan.
7. Seluruh pesan ke pengguna, nama kelas domain, komentar, dan dokumen memakai Bahasa Indonesia (mengikuti gaya repo).

---

## 1. Kondisi kode saat ini (sudah diverifikasi)

- `app/Http/Controllers/Api/V1/DombaController.php` memuat `import()`, `importStatus()`, `importErrors()`.
- `app/Jobs/ImportDombaCsvJob.php`: `fgetcsv`, header dilewati tanpa dicek, `exists()` + `save()` per baris, semua baris dipaksa `breeding_stock` + `terverifikasi`, `strtotime` untuk tanggal (tanggal invalid jadi `1970-01-01`), `$e->getMessage()` disimpan ke `detail_gagal` (kebocoran teks SQL), tanpa `$timeout`/`failed()`/transaksi per chunk, file hanya dihapus di jalur sukses, audit `bulk_import` tidak ditulis.
- `app/Http/Requests/Domba/ImportDombaRequest.php`: `mimes:csv,txt`, `max:5120`.
- `routes/api.php` mengarahkan `domba/import*` ke `DombaController` (param `{job_id}`).
- `app/Policies/ImportJobPolicy.php` (`view`: admin), `app/Models/ImportJob.php` (UUID), enum `StatusImportJob` (`queued|processing|completed|failed`) sudah ada.
- `app/Services/AuditLogger.php::log()` sudah memetakan `bulk_import` → `BULK_IMPORT` dan aman dipanggil dari worker (tanpa request).
- Tes lama: `tests/Feature/ImportDombaTest.php` (mengasumsikan CSV, status awal `processing`, konstruktor `ImportDombaCsvJob($jobId, $path)`).
- Pola yang harus ditiru: `AturanPerkawinan`/`AturanUser` (kelas `Support` murni PHP, bisa diuji unit tanpa Laravel), exception yang merender dirinya sendiri (`TagIdBentrokException`), `app/Queries/*` sebagai satu-satunya tempat `DB::table`/raw SQL, `ApiResponse` untuk semua respons.

---

## 2. Keputusan final (jangan diubah)

| # | Keputusan |
|---|---|
| 1 | Format: **XLSX dan CSV**. `.xls` lama **tidak** didukung. CSV: delimiter `,` atau `;` terdeteksi otomatis, UTF-8 (BOM boleh), fallback Windows-1252 bila bukan UTF-8 valid. |
| 2 | Ukuran maks **10 MB** dan maks **5.000 baris data** (baris kosong total tidak dihitung). |
| 3 | Kolom (urutan template): `tag_id*`, `nama`, `jenis_kelamin*`, `tanggal_lahir*`, `ras`, `kandang`, `status`, `sire_tag_id`, `dam_tag_id`, `is_foundation_stock`. Wajib (`*`): `tag_id`, `jenis_kelamin`, `tanggal_lahir`. |
| 4 | Status hasil impor dari kolom `status` (`aktif` \| `breeding_stock` \| `non_aktif`), kosong → `aktif`. Selalu `status_verifikasi = terverifikasi`, `sumber_entri = admin`. |
| 5 | Silsilah lewat tag (`sire_tag_id`/`dam_tag_id`), boleh merujuk baris di file yang sama (urutan baris bebas) atau domba yang sudah ada di DB. Tetua tidak ditemukan → baris gagal. |
| 6 | **Partial**: baris valid masuk, baris gagal dilaporkan. `tag_id` yang sudah ada (DB atau duplikat dalam file) → baris gagal dengan alasan jelas (bukan di-skip). |
| 7 | Tanggal: `YYYY-MM-DD`, sel tanggal native Excel, atau `dd/mm/yyyy`. Diparse eksplisit; tanpa `strtotime`; selain itu ditolak. |
| 8 | Header dicocokkan **berdasarkan nama** (urutan bebas, tidak peka huruf besar/kecil, trim). Kolom wajib hilang → 422. Kolom asing → 422. |
| 9 | Untuk XLSX data dibaca dari sheet bernama **`Data`** (bukan urutan). Sheet **`Panduan`** diabaikan. Baris contoh hanya di `Panduan`; sheet `Data` hanya berisi header. |
| 10 | Library: **`openspout/openspout`** (v4) untuk baca dan tulis. Tanpa dropdown data validation. |
| 11 | Template diunduh lewat `GET /api/v1/domba/import/template`, dibuat server dari satu skema (bagian 5). |
| 12 | Rapikan sesuai konvensi: `DombaImportApiController`, `DombaImportService`, `ImportDombaJob` (ganti nama dari `ImportDombaCsvJob`), `ImportFileInvalidException`. Tes lama diperbarui. |

Aturan nilai per kolom (dipakai validator, template, dan panduan):

| Kolom | Wajib | Aturan |
|---|---|---|
| `tag_id` | Ya | trim, maks **50** (kolom DB `VARCHAR(50)`; jangan pakai 100). Sel numerik dikonversi ke string tanpa `.0`. Unik tak peka huruf besar/kecil (collation `utf8mb4_unicode_ci`). |
| `nama` | Tidak | maks 100 |
| `jenis_kelamin` | Ya | `jantan` \| `betina` (tak peka huruf besar/kecil, trim) |
| `tanggal_lahir` | Ya | lihat keputusan 7; tidak boleh lebih dari besok (toleransi zona waktu seperti request lain) |
| `ras` | Tidak | teks bebas maks 50 (Garut, Dorper, Texel, Cross, Lokal hanya saran di panduan) |
| `kandang` | Tidak | maks 100 |
| `status` | Tidak | normalisasi spasi/hyphen → underscore, tak peka huruf; kosong → `aktif` |
| `sire_tag_id`, `dam_tag_id` | Tidak | maks 50 |
| `is_foundation_stock` | Tidak | `ya`/`tidak` (juga `iya`, `y`, `n`, `true`, `false`, `1`, `0`); kosong → `tidak`. Bila `ya`, `sire_tag_id` dan `dam_tag_id` **harus kosong**. |

Catatan semantik yang harus ditulis di sheet `Panduan`: baris tanpa tetua dan tanpa `is_foundation_stock=ya` tersimpan sebagai **silsilah belum diketahui** (kepercayaan data Modul 7 rendah), berbeda dari foundation stock yang sengaja tanpa tetua.

---

## 3. Kontrak API (hasil akhir)

Semua endpoint admin saja (`role:admin`), di dalam grup `auth:sanctum` + `aktif` yang sudah ada.

### `GET /api/v1/domba/import/template`
- 200, `Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`, unduhan berkas `template-import-domba.xlsx` (file sementara dihapus setelah terkirim).
- Dua sheet: `Data` (header saja) lalu `Panduan`.

### `POST /api/v1/domba/import` (multipart, field `file`)
- 202: `{"success":true,"data":{"job_id":"<uuid>","status":"queued","total_baris":123}}`
- 422 (envelope error standar, `errors.file` berisi daftar pesan Bahasa Indonesia), contoh:
  ```json
  {"success":false,"message":"File import tidak valid","errors":{"file":["Kolom wajib tidak ditemukan: tag_id","Kolom tidak dikenal: kandnag"]}}
  ```
  Penyebab 422: ukuran > 10 MB, ekstensi bukan `xlsx`/`csv`, isi tidak cocok ekstensi (magic bytes), sheet `Data` tidak ada, header salah (wajib hilang / kolom asing / kolom ganda), tidak ada baris data, baris data > 5.000, arsip XLSX terlalu besar setelah di-unzip.
- 401/403 seperti endpoint admin lain.

### `GET /api/v1/domba/import/{job}/status`
```json
{"success":true,"data":{"job_id":"...","status":"processing","total_baris":500,"berhasil":200,"gagal":3,"baris_diproses":203,"detail_gagal_url":"/domba/import/<job>/errors"}}
```
`status` ∈ `queued|processing|completed|failed`. `baris_diproses = berhasil + gagal`.

### `GET /api/v1/domba/import/{job}/errors`
```json
{"success":true,"data":{"job_id":"...","gagal":15,"errors":[{"baris":5,"tag_id":"RA-1","kolom":"jenis_kelamin","alasan":"jenis_kelamin harus jantan atau betina"}]}}
```
- `baris` = nomor baris pada spreadsheet (header = baris 1, data mulai baris 2).
- `kolom` boleh `null`; `tag_id` boleh `null`.
- Maksimal **1.000** item disimpan. Bila terpotong, item terakhir: `{"baris":null,"tag_id":null,"kolom":null,"alasan":"Hanya 1.000 error pertama yang ditampilkan (total N)."}`.
- Kegagalan fatal job: satu item `{"baris":null,...,"alasan":"Import gagal diproses. Hubungi admin sistem."}` dan `status = failed`. **Jangan pernah** menaruh `$e->getMessage()` di respons atau `detail_gagal`.

Param route `{job}` memakai `->whereUuid('job')` dan route-model-binding `ImportJob`; otorisasi `Gate::authorize('view', $job)`.

---

## 4. Berkas yang dibuat / diubah

Dibuat:
- `app/Support/DombaImportSchema.php`: satu sumber kebenaran kolom (nama, wajib, batas panjang, nilai diterima, contoh, deskripsi) + konstanta `SHEET_DATA='Data'`, `SHEET_PANDUAN='Panduan'`, `MAKS_BARIS=5000`, `MAKS_UKURAN_KB=10240`, `MAKS_ERROR_TERSIMPAN=1000`, `UKURAN_CHUNK=100`.
- `app/Support/AturanImportDomba.php`: murni PHP (tanpa Laravel/DB): normalisasi header, parse tanggal/bool/status/jenis kelamin, validasi satu baris → nilai ternormalisasi atau daftar galat.
- `app/Support/PerencanaImportDomba.php`: murni PHP; fase validasi seluruh file di memori (bagian 6, fase B).
- `app/Support/PembacaBerkasImport.php`: pembungkus OpenSpout (XLSX + CSV), mengeluarkan baris sebagai array sel; deteksi delimiter dan encoding CSV.
- `app/Services/DombaImportService.php`: `validasiUpload()`, `mulai()`, `proses()`.
- `app/Services/DombaImportTemplateService.php`: membuat XLSX template ke file sementara.
- `app/Queries/DombaImportQuery.php`: satu-satunya tempat akses DB untuk impor (tag yang sudah ada, tetua di DB, insert batch, peta tag→id).
- `app/Jobs/ImportDombaJob.php` (menggantikan `ImportDombaCsvJob`).
- `app/Exceptions/ImportFileInvalidException.php` (merender dirinya sendiri → 422 lewat `ApiResponse::error`, `report(): false`, memuat `errors`).
- `app/Http/Controllers/Api/V1/DombaImportApiController.php`: `store`, `status`, `errors`, `template` (tipis).
- `app/Http/Resources/ImportJobResource.php`.
- `tests/Unit/Support/AturanImportDombaTest.php`, `tests/Unit/Support/PerencanaImportDombaTest.php`, `tests/Unit/Support/PembacaBerkasImportTest.php`, `tests/Feature/Domba/ImportDombaTest.php`.
- `docs/serah-terima-import-domba.md`.

Diubah:
- `app/Http/Requests/Domba/ImportDombaRequest.php`.
- `app/Http/Controllers/Api/V1/DombaController.php`: **hapus** `import`, `importStatus`, `importErrors` dan `use` yang jadi tak terpakai (`ImportDombaCsvJob`, `ImportDombaRequest`, `ImportJob`, `StatusImportJob`, `Storage` bila ada). Jangan ubah method lain.
- `routes/api.php`: pindahkan rute impor ke `DombaImportApiController`; tambah `GET domba/import/template`.
- `composer.json`/`composer.lock`: `composer require openspout/openspout`.
- `.env.example`: `DB_QUEUE_RETRY_AFTER=600` (lihat 6.5).
- `docs/kontrak-api-smart-breeding.md`: ganti bagian impor di Bagian 3; hapus butir "ukuran file import" dari "Hal yang Masih Terbuka"; tambah pesan error baru ke Bagian 11.

Dihapus: `app/Jobs/ImportDombaCsvJob.php`, `tests/Feature/ImportDombaTest.php` (diganti versi baru di `Feature/Domba/`).

Tidak ada perubahan skema DB, jadi `database/sql/01-akun-dan-grant.sql` tidak perlu diubah (`import_job`, `domba`, `audit_log` sudah punya privilege yang cukup). Konfirmasi ini di serah terima.

---

## 5. Template XLSX

Dibuat runtime oleh `DombaImportTemplateService` dari `DombaImportSchema`.

- Sheet 1 `Data`: hanya baris header (nama kolom persis dari skema, urutan sesuai bagian 2), tebal + warna latar, lebar kolom wajar. Bila versi OpenSpout terpasang mendukung: format sel kolom teks (`@`) untuk `tag_id`, `nama`, `ras`, `kandang`, `sire_tag_id`, `dam_tag_id` agar `001` tidak jadi angka; kolom `tanggal_lahir` berformat `yyyy-mm-dd`; freeze header. Fitur yang tidak ada di versi terpasang **dilewati dan dilaporkan**, bukan dipalsukan.
- Sheet 2 `Panduan` berisi tiga bagian:
  1. Tabel kolom: Kolom, Wajib, Format, Nilai yang diterima, Contoh, Catatan (dihasilkan dari skema).
  2. Aturan umum: maks 10 MB dan 5.000 baris; jangan ubah nama kolom atau nama sheet `Data`; urutan kolom bebas tetapi disarankan mengikuti template; tag_id unik (duplikat dalam file atau yang sudah ada di sistem ditolak); impor hanya **menambah** data, tidak menimpa; urutan baris bebas (tetua boleh di baris mana pun); kolom tetua diisi dengan **tag_id** tetua; semantik foundation vs silsilah belum diketahui (bagian 2); baris yang gagal dilaporkan per baris dan tidak menggagalkan baris lain.
  3. Contoh pengisian (3–4 baris, hanya di sini): foundation stock jantan, foundation stock betina, anak dengan kedua tetua, entri tanpa silsilah.
- Tidak ada baris contoh di sheet `Data`.

---

## 6. Perilaku pemrosesan

### 6.1 Validasi sinkron saat upload (`DombaImportService::validasiUpload`)
Urutan, berhenti di galat pertama kelompoknya, kumpulkan pesan untuk `errors.file`:
1. `ImportDombaRequest`: `required|file|extensions:xlsx,csv|max:10240`. Bila `mimes` Laravel bermasalah untuk XLSX, **jangan pakai `mimes`**; andalkan ekstensi + magic bytes di langkah 2.
2. Magic bytes: XLSX harus diawali `PK\x03\x04`; CSV tidak boleh diawali `PK`, tidak boleh mengandung byte `NUL`.
3. XLSX: jumlah byte tak terkompresi seluruh entri arsip (`ZipArchive::statIndex`) ≤ 100 MB dan jumlah entri ≤ 200 (pengaman zip bomb). Gagal → 422.
4. Buka dengan `PembacaBerkasImport`. XLSX: cari sheet bernama `Data` (tak peka huruf besar/kecil); tidak ada → 422. CSV: tidak ada konsep sheet.
5. Baca header (baris 1): normalisasi (trim, lowercase, buang BOM), cek kolom wajib, kolom asing, kolom ganda.
6. Hitung baris data **streaming**: abaikan baris yang seluruh selnya kosong; bila ada ≥ 100 baris kosong berturut-turut, anggap data berakhir (Excel sering membawa ribuan baris kosong terformat). Lebih dari 5.000 baris data → 422 (hentikan baca segera). Nol baris data → 422.
7. Sukses → kembalikan `total_baris`.

Jangan membaca seluruh file ke memori di tahap ini.

### 6.2 `mulai()` (dipanggil `store`)
1. Buat `ImportJob` dengan `status = queued`, `total_baris` terisi, `user_id` dari token. (Ini **mengubah** perilaku lama yang langsung `processing`; sesuai kontrak.)
2. Simpan file ke disk `local` sebagai `import-domba/{job_id}.{xlsx|csv}` (`putFileAs`; **nama file pengguna tidak pernah dipakai dalam path**). Gagal simpan → hapus `ImportJob` dan lempar galat umum.
3. `ImportDombaJob::dispatch($job->id, $path)`.
4. Kembalikan 202.

### 6.3 `ImportDombaJob`
`implements ShouldQueue`; properti publik `string $jobId`, `string $filePath`; `public int $timeout = 300`, `public int $tries = 1`.
- `handle(DombaImportService $service)`: `$service->proses($this->jobId, $this->filePath)`.
- `failed(Throwable $e)`: set `status=failed`, `detail_gagal=[item fatal generik]` (tanpa pesan exception), `Log::error` lengkap ke log (boleh memuat exception), hapus file, tulis audit `bulk_import` dengan `result=failed`.
- File selalu dihapus di `finally` pada `proses()` (sukses maupun gagal).

### 6.4 `DombaImportService::proses` — dua fase di memori + insert bertahap
Transisi awal atomik: `ImportJob::where('id',..)->where('status','queued')->update(['status'=>'processing'])`; 0 baris terpengaruh → return (cegah proses ganda).

**Fase A — baca.** Stream semua baris data ke array di memori (maks 5.000 baris; kecil). Tiap elemen: nomor baris spreadsheet, sel per kolom.

**Fase B — validasi seluruh file (murni, di `PerencanaImportDomba` + `AturanImportDomba`).** Masukan: baris ternormalisasi, serta dua peta dari DB yang disediakan `DombaImportQuery` (dua query ber-binding, `whereIn` + lowercase):
- `tagAda`: tag dari file yang sudah ada di DB.
- `tetuaDb`: untuk tag tetua yang dirujuk tapi tidak ada di file → `{id, jenis_kelamin}`.

Langkah:
1. Validasi kolom per baris (aturan bagian 2). Galat → baris ditolak dengan `kolom` + `alasan` Bahasa Indonesia.
2. Duplikat `tag_id` dalam file (tak peka huruf besar/kecil): kemunculan pertama dipertahankan, berikutnya ditolak (`tag_id duplikat dengan baris N`).
3. `tag_id` sudah ada di DB → ditolak (`tag_id sudah terdaftar`).
4. Resolusi tetua (hanya untuk baris yang masih valid): rujukan ke baris lain di file (valid) atau ke `tetuaDb`; tidak ketemu → ditolak (`tetua '<tag>' tidak ditemukan`). Jenis kelamin: sire harus `jantan`, dam `betina`. Merujuk diri sendiri → ditolak. Tidak ada pembatasan status tetua di DB (**ASUMSI**; catat di serah terima).
5. Propagasi penolakan sampai stabil (fixpoint): bila tetua di file ditolak, anak ditolak (`tetua '<tag>' (baris N) ditolak`).
6. Deteksi siklus antar baris di file (DFS): semua baris pada siklus ditolak (`siklus silsilah`).
7. Hitung **level** tiap baris yang diterima: 0 bila tanpa tetua di file; selain itu `1 + max(level tetua di file)`.
8. Keluaran: daftar diterima (dengan level), daftar ditolak (baris, tag, kolom, alasan). Fungsi ini **tidak menyentuh DB** sehingga dapat diuji unit.

Setelah fase B, set `import_job.gagal` = jumlah ditolak dan simpan error (dipotong 1.000, lihat bagian 3).

**Fase C — insert.** Per level naik, per chunk 100 baris, **satu transaksi per chunk**:
- Isi `sire_id`/`dam_id` dari `tetuaDb` atau peta `tag→id` hasil insert sebelumnya. Peta diperbarui setelah tiap chunk dengan satu query `whereIn(tag_id)` (id tidak diambil dari `lastInsertId` batch).
- Nilai tetap: `status_verifikasi='terverifikasi'`, `sumber_entri='admin'`, `riwayat_perkawinan_id=null`, `is_foundation_stock` dari kolom. Insert lewat `DombaImportQuery` (`DB::table('domba')->insert`), bukan Eloquent (tanpa event, cepat). `created_at/updated_at` mengikuti `DEFAULT CURRENT_TIMESTAMP` bila kolom dilewati.
- Bila chunk melempar `UniqueConstraintViolationException` (balapan dengan input lain): rollback chunk itu, ulangi **baris per baris**; baris yang bentrok dicatat gagal (`tag_id sudah digunakan oleh domba lain`). Galat lain pada satu baris: catat gagal generik (`Gagal menyimpan baris`) + `Log::warning` lengkap. Anak dari baris yang gagal di tahap ini ikut gagal (`tetua '<tag>' gagal disimpan`).
- Setelah tiap chunk: `update` `berhasil` dan `gagal` pada `ImportJob` (agar polling menampilkan progres).

**Akhir.** `status=completed` (juga bila `berhasil=0`), `total_baris`, `berhasil`, `gagal`, `detail_gagal` final. Jika `berhasil > 0`: `dispatch(RecomputeKekerabatanJob::penuh())` dan `dispatch(new RecomputeSkorPerformaJob)` (perilaku lama dipertahankan). Audit: `AuditLogger::log('bulk_import','domba',null,'success',['job_id'=>..,'format'=>'xlsx|csv','total_baris'=>..,'berhasil'=>..,'gagal'=>..], actorUserId: $importJob->user_id)`. Jangan masukkan nama file pengguna atau isi baris ke audit.

### 6.5 Pengaturan antrean dan PHP
- `ImportDombaJob::$timeout (300)` harus **< `retry_after`**. Set `DB_QUEUE_RETRY_AFTER=600` di `.env.example` dan dokumentasikan; bila tidak, job yang masih berjalan akan diambil worker lain dan ditandai gagal.
- PHP (Laragon dan deployment): `upload_max_filesize=10M`, `post_max_size=12M`. Jika terlalu kecil, PHP membuang body sebelum Laravel dan pengguna melihat "file wajib diisi" yang menyesatkan. Tulis di serah terima dan README.
- Worker wajib jalan (`php artisan queue:work`), seperti impor lama.

### 6.6 Parse tanggal (`AturanImportDomba`)
- Sel `DateTimeInterface` (sel tanggal Excel) → `Y-m-d`.
- String `^\d{4}-\d{2}-\d{2}$` → `checkdate`.
- String `^\d{1,2}/\d{1,2}/\d{4}$` → **d/m/Y** dengan `checkdate`.
- Selain itu (angka mentah, `13/13/2025`, teks bebas) → galat `tanggal_lahir harus berformat YYYY-MM-DD atau dd/mm/yyyy`.
- Dilarang `strtotime`, `Carbon::parse`, atau parser longgar lain.

---

## 7. Aturan keras (jangan dilanggar)

- Raw SQL / `DB::table` hanya di `app/Queries/DombaImportQuery.php`.
- Respons selalu lewat `ApiResponse`; error format lewat `ImportFileInvalidException`.
- Tidak boleh ada `delete()` pada `Domba`. Impor hanya menambah baris.
- Pesan galat tidak boleh memuat teks exception, SQL, path server, atau nama file pengguna.
- `role`, `status_verifikasi`, `sire_id`, `dam_id`, `is_foundation_stock`, `sumber_entri` diatur eksplisit oleh service; tidak pernah dari input mentah tanpa validasi.
- Sel diperlakukan murni sebagai data; tidak ada evaluasi rumus.
- Tes yang butuh DB hanya berjalan di `mysql_test`, bukan SQLite.

---

## 8. Urutan kerja dan checkpoint

1. **Persiapan:** baca berkas bagian 1; `composer require openspout/openspout`. Bila ditolak karena kompatibilitas Laravel 13/PHP 8.3 → **berhenti dan laporkan**. Baca API versi terpasang untuk reader/writer XLSX dan CSV (opsi delimiter, encoding, nama sheet, gaya, lebar kolom, freeze).
2. `DombaImportSchema`, `AturanImportDomba`, `PerencanaImportDomba` + tes unit. **Checkpoint:** `php artisan test --filter=Unit` hijau.
3. `PembacaBerkasImport` + tes (buat berkas uji lewat writer OpenSpout ke file sementara: XLSX dua sheet, CSV `,`, CSV `;`, CSV ber-BOM, CSV Windows-1252, banyak baris kosong di ujung).
4. `DombaImportTemplateService` + endpoint template + tes (baca balik template: sheet `Data` header persis skema, sheet `Panduan` ada).
5. `ImportFileInvalidException`, `ImportDombaRequest`, `DombaImportService::validasiUpload/mulai`, `DombaImportApiController` (`store`, `status`, `errors`, `template`), `ImportJobResource`, rute. Hapus method impor lama dari `DombaController`.
6. `DombaImportQuery`, `ImportDombaJob`, `DombaImportService::proses`. Hapus `ImportDombaCsvJob` dan tes lama.
7. Tes Feature `tests/Feature/Domba/ImportDombaTest.php`. **Checkpoint:** seluruh suite Feature yang menyentuh `Domba`, `Auth`, `Perkawinan` tetap hijau (regresi).
8. Dokumen: `docs/serah-terima-import-domba.md`, patch `docs/kontrak-api-smart-breeding.md` (hanya bagian terkait), `.env.example`, catatan php.ini di README.

---

## 9. Cakupan tes minimal

**Unit (`AturanImportDomba`, `PerencanaImportDomba`):** semua format tanggal valid dan tidak valid (termasuk `13/01/2025` → ditolak, `31/02/2025` → ditolak, regresi 1970 tidak mungkin terjadi); jenis kelamin/status/boolean berbagai variasi; `tag_id` numerik; foundation + tetua → galat; header acak urutan dan huruf besar/kecil; duplikat dalam file; tetua di file setelah anak (urutan terbalik) → level benar; tetua tidak ada; sire betina / dam jantan; merujuk diri sendiri; siklus 2 dan 3 simpul; propagasi penolakan; tetua dari DB.

**Feature:** template (admin 200 + dua sheet; peternak 403; tanpa token 401); upload: terlalu besar, ekstensi salah, isi tidak cocok ekstensi, tanpa sheet `Data`, kolom wajib hilang, kolom asing, kolom ganda, nol baris, 5.001 baris, CSV `;`, 202 + `import_job.status=queued` + `Queue::assertPushed(ImportDombaJob)`; job: impor sukses dengan tetua di file (urutan terbalik) dan tetua di DB, `sire_id/dam_id` benar; status dari kolom dan default `aktif`; partial (sebagian gagal, yang valid tersimpan); duplikat tag di DB; balapan unik (sisipkan baris via `DB::table` tepat sebelum chunk, harus jatuh ke fallback per baris); pesan error tidak memuat `SQLSTATE`; audit `bulk_import` tertulis dengan `actor_user_id` benar; file dihapus (sukses dan gagal); `RecomputeKekerabatanJob` dan `RecomputeSkorPerformaJob` terdorong hanya bila `berhasil>0`; `failed()` menandai `failed` tanpa membocorkan pesan; error dipotong 1.000 dengan item penutup; `status` dan `errors` endpoint (admin 200, peternak 403, uuid tak ada 404, bukan uuid 404); status `baris_diproses`.

Jalankan semua yang bisa. Untuk tes yang tidak bisa dijalankan (mis. butuh MySQL uji), nyatakan eksplisit di serah terima; jangan mengklaim lulus.

---

## 10. Definition of Done

- Semua endpoint bagian 3 berfungsi sesuai kontrak; template terbuka di Excel dengan dua sheet.
- Tidak ada lagi `strtotime`, `getMessage()` ke klien, query per baris, atau file impor yang tertinggal di `storage/app/private/import-domba/`.
- `DombaController` tidak lagi memuat kode impor; `ImportDombaCsvJob` dan tes lama sudah hilang; tidak ada `use` yatim.
- Suite tes lulus (atau daftar yang tidak dijalankan dilaporkan jelas). `./vendor/bin/pint` bersih.
- `docs/serah-terima-import-domba.md` berisi: ringkasan perubahan, daftar berkas, **asumsi** (minimal: tetua DB tanpa batasan status; batas arsip 100 MB/200 entri; ≥100 baris kosong berturut-turut = akhir data), versi OpenSpout terpasang dan fitur yang dilewati, konfirmasi "tidak ada perubahan GRANT/skema", cara menjalankan (`queue:work`, `DB_QUEUE_RETRY_AFTER`, php.ini), tes yang tidak dijalankan, dan keterbatasan (impor hanya menambah; tidak ada pembersihan job `processing` yang menggantung; tidak ada pembatasan satu impor aktif sekaligus).
