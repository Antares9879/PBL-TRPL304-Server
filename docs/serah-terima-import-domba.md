# Serah Terima Implementasi — Import Data Domba (XLSX/CSV)

## 1. Ringkasan Perubahan
Implementasi ulang fitur impor data domba dari CSV sederhana menjadi pipeline impor XLSX/CSV yang terstruktur:
- **Template XLSX dinamis** (`GET /api/v1/domba/import/template`) dari satu sumber skema (`DombaImportSchema`) berisi sheet `Data` (header saja, freeze row 1) dan sheet `Panduan` (tabel kolom, aturan umum, dan contoh pengisian).
- **Validasi upload sinkron & streaming** (`DombaImportService::validasiUpload`): cek ekstensi (`xlsx`/`csv`), batas ukuran 10 MB, magic bytes, pengaman zip bomb untuk XLSX, keberadaan sheet `Data`, kecocokan header berdasarkan nama (urutan bebas, trim, lowercase, buang BOM), batas 1–5.000 baris data (mengabaikan baris kosong dan berhenti setelah 100 baris kosong berturut-turut).
- **Pemrosesan asinkron dua fase** (`ImportDombaJob` → `DombaImportService::proses`):
  - Fase A: streaming seluruh baris data.
  - Fase B (`PerencanaImportDomba` + `AturanImportDomba`, murni PHP): validasi kolom per baris, deteksi duplikat dalam file & DB, resolusi tetua (di file atau DB, urutan bebas), propagasi penolakan, deteksi siklus silsilah (DFS), dan perhitungan level topologis.
  - Fase C (`DombaImportQuery`): insert bertahap per level naik dalam chunk 100 baris per transaksi, dengan fallback baris-per-baris saat terjadi `UniqueConstraintViolationException` (balapan unik).
- **Keamanan & Audit**: tanpa `strtotime`, tanpa membocorkan `$e->getMessage()` / SQL ke klien, file sementara selalu dihapus di blok `finally` / `failed()`, audit `bulk_import` ditulis untuk hasil sukses maupun gagal, dan `RecomputeKekerabatanJob` + `RecomputeSkorPerformaJob` hanya didispatch bila `berhasil > 0`.

## 2. Daftar Berkas

### Dibuat
- `app/Support/DombaImportSchema.php`
- `app/Support/AturanImportDomba.php`
- `app/Support/PerencanaImportDomba.php`
- `app/Support/PembacaBerkasImport.php`
- `app/Services/DombaImportService.php`
- `app/Services/DombaImportTemplateService.php`
- `app/Queries/DombaImportQuery.php`
- `app/Jobs/ImportDombaJob.php`
- `app/Exceptions/ImportFileInvalidException.php`
- `app/Http/Controllers/Api/V1/DombaImportApiController.php`
- `app/Http/Resources/ImportJobResource.php`
- `tests/Unit/Support/AturanImportDombaTest.php`
- `tests/Unit/Support/PerencanaImportDombaTest.php`
- `tests/Unit/Support/PembacaBerkasImportTest.php`
- `tests/Feature/Domba/ImportDombaTest.php`
- `docs/serah-terima-import-domba.md`

### Diubah
- `app/Http/Requests/Domba/ImportDombaRequest.php`
- `app/Http/Controllers/Api/V1/DombaController.php` (menghapus method impor lama dan `use` tak terpakai)
- `routes/api.php` (memindahkan rute impor ke `DombaImportApiController` + menambah `GET domba/import/template`)
- `composer.json` / `composer.lock` (`openspout/openspout` `v4.32.0`)
- `docs/kontrak-api-smart-breeding.md` (Bagian 3, Bagian 11, dan menghapus butir ukuran file impor dari Hal yang Masih Terbuka)
- `README.md` (catatan `php.ini` dan `queue:work`)

### Dihapus
- `app/Jobs/ImportDombaCsvJob.php`
- `tests/Feature/ImportDombaTest.php`

### Catatan Berkas Lain
- `.env.example` sudah berisi `DB_QUEUE_RETRY_AFTER=600` sebelum tugas ini dikerjakan, sehingga tidak memerlukan perubahan.

## 3. Asumsi
- **Tetua di DB tanpa batasan status**: Domba yang sudah ada di database dengan `tag_id` cocok dan `jenis_kelamin` sesuai (`jantan` untuk sire, `betina` untuk dam) diterima sebagai tetua tanpa membatasi `status` (`aktif`/`breeding_stock`/`non_aktif`).
- **Pengaman zip bomb XLSX**: Batas arsip XLSX ditetapkan maksimal 100 MB total ukuran tak terkompresi (`ZipArchive::statIndex`) dan maksimal 200 entri file di dalam arsip.
- **Batas baris kosong berturut-turut**: Bila ditemukan ≥ 100 baris kosong berturut-turut setelah header, pembacaan file dihentikan dan dianggap akhir data.
- **Toleransi zona waktu tanggal lahir**: `tanggal_lahir` diperbolehkan hingga tanggal "besok" (`new DateTimeImmutable('tomorrow')`), konsisten dengan request tanggal lain di aplikasi.
- **Konfigurasi PHP lokal**: Atas persetujuan pengguna, `php.ini` Laragon (`C:\laragon\bin\php\php-8.4.12-nts-Win32-vs17-x64\php.ini`) diperbarui untuk mengaktifkan `extension=zip`, `upload_max_filesize = 10M`, dan `post_max_size = 12M` (backup tersimpan di `php.ini.bak-import-domba`).

## 4. Versi OpenSpout & Fitur yang Dilewati
- **Versi terpasang**: `openspout/openspout` `v4.32.0`.
- **Fitur yang dijalankan**: penamaan sheet `Data` & `Panduan`, gaya header tebal + warna latar, lebar kolom (`Sheet::setColumnWidth`), freeze header baris 1 (`SheetView::setFreezeRow(2)`), pembacaan XLSX per nama sheet dan CSV dengan deteksi delimiter `,`/`;` serta encoding `UTF-8`/`Windows-1252`.
- **Fitur yang dilewati**: format sel kolom teks (`@`) untuk `tag_id`, `nama`, `ras`, `kandang`, `sire_tag_id`, `dam_tag_id` dan format `yyyy-mm-dd` untuk `tanggal_lahir` pada baris data kosong di bawah header sheet `Data` dilewati karena `OpenSpout\Writer\Common\Entity\Sheet` pada `v4.32.0` tidak menyediakan API gaya per kolom (`setColumnStyle`) untuk sel kosong yang belum ditulis.

## 5. Konfirmasi Skema & GRANT Database
Tidak ada perubahan skema database maupun migrasi baru. `database/sql/01-akun-dan-grant.sql` tidak diubah karena tabel `import_job`, `domba`, dan `audit_log` sudah memiliki hak akses yang cukup.

## 6. Cara Menjalankan
1. Pastikan `extension=zip`, `upload_max_filesize = 10M`, dan `post_max_size = 12M` aktif di `php.ini` (dan restart Apache/Laragon bila mengubahnya).
2. Pastikan `.env` memiliki `DB_QUEUE_RETRY_AFTER=600` (lebih besar dari `ImportDombaJob::$timeout = 300`).
3. Jalankan worker antrean: `php artisan queue:work`.

## 7. Hasil Pengujian
- **Lulus seluruhnya (`php artisan test`)**: **359 tes (1.537 asersi)** lulus di koneksi `mysql_test` (`smartbreeding_test`), mencakup:
  - `tests/Unit/Support/AturanImportDombaTest.php`
  - `tests/Unit/Support/PerencanaImportDombaTest.php`
  - `tests/Unit/Support/PembacaBerkasImportTest.php` (termasuk pengujian `DombaImportTemplateService`)
  - `tests/Feature/Domba/ImportDombaTest.php` (10 tes, 68 asersi)
  - Seluruh suite regresi (`Domba`, `Auth`, `Perkawinan`, `Kekerabatan`, `Pedigree`, `Performa`, `User`).

## 8. Keterbatasan
- Impor hanya **menambah** data domba baru; tidak menimpa atau memperbarui domba yang sudah ada.
- Belum ada mekanisme pembersihan otomatis untuk `import_job` yang menggantung di status `processing` bila worker mati mendadak di luar `failed()`.
- Belum ada pembatasan satu proses impor aktif per waktu tertentu (beberapa admin dapat mengunggah impor secara bersamaan).
