# Desain Basis Data & Rencana Keamanan Basis Data
## Sistem Smart Breeding Domba — Rahayu Agro Farm
### Pemenuhan Luaran Wajib Mata Kuliah Keamanan Basis Data

> **Status dokumen:** Desain + rencana implementasi. Evidence eksekusi nyata (query hasil, screenshot `SHOW GRANTS`, hasil restore, dst) menyusul saat tahap development/pengujian — penilaian belum dilakukan pada tahap ini. Bagian ini melengkapi (bukan menggantikan) `dokumen-desain-smart-breeding-domba.md` yang sudah dibuat sebelumnya — skema tabel inti mengacu ke sana, dokumen ini fokus ke detail kolom/tipe data dan lapisan keamanannya.

---

## 1. Security Scope & Data Asset Identification

| Tabel | Data sensitif? | Klasifikasi C/I/A | Siapa yang mengakses |
|---|---|---|---|
| `User` | Ya — kredensial login | **C: Tinggi** (password), **I: Tinggi** (role menentukan hak akses), A: Sedang | Sistem (autentikasi); Admin (kelola akun) |
| `Domba` | Sedang — dasar seluruh sistem, tapi bukan data pribadi manusia | C: Sedang (nilai bisnis bagi klien), **I: Tinggi** (kesalahan silsilah merusak seluruh hasil analisis), A: Tinggi | Admin (penuh), Peternak (baca + tambah terbatas) |
| `PerformaDomba` | Sedang — data operasional bisnis | C: Sedang, I: Tinggi (dasar Skor Performa), A: Sedang | Admin (penuh), Peternak (milik sendiri) |
| `RiwayatPerkawinan` | Sedang | C: Sedang, **I: Tinggi** (akar kebenaran silsilah baru), A: Sedang | Admin, Peternak (input) |
| `KekerabatanCache` / `SkorPerforma` | Rendah — hasil turunan, bisa dihitung ulang | C: Rendah, I: Sedang (cache, bukan sumber kebenaran), A: Rendah | Admin, Peternak (baca) |
| `AuditLog` | Tinggi — jejak forensik | **C: Tinggi** (bisa membocorkan pola aktivitas internal), **I: Tinggi** (tidak boleh bisa diubah/dihapus pengguna biasa), A: Sedang | Hanya Admin (baca), sistem (tulis) |

**Klasifikasi keseluruhan proyek:** tidak ada data pribadi manusia sensitif (tidak ada KTP, data kesehatan manusia, data finansial pribadi) — aset paling sensitif adalah **kredensial pengguna** (poin 10-11) dan **integritas silsilah** (karena kesalahan di sana menjalar ke seluruh hasil Modul 7). Ini yang mengarahkan prioritas kontrol di bagian-bagian berikutnya, bukan enkripsi data ternak.

---

## 2. Arsitektur Akses Basis Data & Titik Kontrol Keamanan

```
┌────────────────┐  HTTPS + Token   ┌──────────────────────┐  Query via ORM   ┌──────────────┐
│  Flutter Client │ ───────────────▶ │  Laravel REST API     │ ───────────────▶ │  MySQL 8+    │
│  (Admin/Peternak)│ ◀─────────────── │  (Sanctum + Middleware │ ◀─────────────── │  Database    │
└────────────────┘                   │   otorisasi role)      │                  └──────────────┘
                                       └──────────────────────┘
        ▲ Titik kontrol 1                    ▲ Titik kontrol 2              ▲ Titik kontrol 3
   Autentikasi token (Sanctum);        Middleware role-based;         Akun DB non-root,
   koneksi wajib HTTPS                 query CRUD standar via         privilege terbatas
                                        Eloquent (parameter binding     (least privilege,
                                        otomatis); traversal silsilah   lihat Bagian 3-5)
                                        (Modul 2) via recursive CTE —
                                        wajib binding manual (`DB::select`
                                        + bindings), tidak pernah string
                                        interpolation
```

**Catatan penting:** klaim "Eloquent mencegah SQL injection by default" **tidak berlaku merata di seluruh sistem**. Modul 2 (Pedigree Viewer) membutuhkan `WITH RECURSIVE` yang tidak didukung Eloquent standar, sehingga memakai raw SQL yang dipusatkan di satu kelas (`PedigreeQuery`) dengan parameter binding wajib — satu titik ini yang perlu diuji, bukan tersebar di banyak controller. Titik ini adalah **satu-satunya bagian sistem yang berpotensi rentan SQL injection** kalau parameter binding tidak diterapkan dengan disiplin, dan karena itu mendapat rencana pengujian khusus di Bagian 6.

**Trust boundary:** client (Flutter) **tidak pernah** terhubung langsung ke MySQL — semua akses lewat Laravel API. Ini penting dicatat eksplisit sebagai keputusan arsitektur keamanan, bukan cuma kebutuhan fungsional: kredensial database tidak pernah ada di sisi client, sehingga permukaan serangan ke database terbatas hanya lewat API yang sudah punya lapisan autentikasi & otorisasi.

---

## 3. Pemisahan Akun Database

| Akun | Fungsi | Digunakan oleh |
|---|---|---|
| `root` / akun DBA | Administrasi penuh (migrasi skema, backup, restore) | **Hanya** developer/admin tim saat development — **tidak pernah** dipakai aplikasi |
| `smartbreeding_app` | Akun operasional aplikasi — dipakai Laravel untuk seluruh query runtime | Laravel `.env` (`DB_USERNAME=smartbreeding_app`) |
| `smartbreeding_report` *(opsional, lihat Bagian 9)* | Akun read-only untuk keperluan pelaporan lewat VIEW | Dashboard/laporan jika dipisah dari akun utama |

**Aturan tegas:** akun Laravel (`smartbreeding_app`) **tidak boleh** memakai `root` atau akun dengan privilege administratif (`CREATE`, `DROP`, `ALTER`, `GRANT`). Migrasi skema (`php artisan migrate`) dijalankan manual oleh developer memakai akun DBA terpisah, bukan akun runtime aplikasi.

---

## 4. Access Control Matrix (Level Aplikasi & Level Database)

### 4.1 Level Aplikasi (role Admin/Peternak) — sudah didefinisikan di dokumen desain utama, dirujuk ulang di sini untuk kelengkapan checklist:

| Aksi | Admin | Peternak |
|---|---|---|
| Tambah domba baru | ✅ | ✅ (pending verifikasi) |
| Edit sire_id/dam_id | ✅ | ❌ |
| Input/edit performa | ✅ | ✅ (milik sendiri) |
| Verifikasi entri | ✅ | ❌ |
| Bulk import | ✅ | ❌ |
| Nonaktifkan data (bukan hapus fisik) | ✅ | ❌ |
| Lihat AuditLog | ✅ | ❌ |

### 4.2 Level Akun Database (User–Role–Privilege Matrix, rencana `GRANT`)

| Akun | SELECT | INSERT | UPDATE | DELETE | CREATE/DROP/ALTER | GRANT |
|---|---|---|---|---|---|---|
| `root`/DBA | ✅ | ✅ | ✅ | ✅ | ✅ | ✅ |
| `smartbreeding_app` | ✅ (semua tabel operasional) | ✅ | ✅ | ✅ (dibatasi ke tabel non-audit, lihat catatan) | ❌ | ❌ |
| `smartbreeding_report` | ✅ (hanya lewat VIEW, lihat Bagian 9) | ❌ | ❌ | ❌ | ❌ | ❌ |

**Catatan penting:** `smartbreeding_app` **tidak diberi `DELETE`** pada tabel `AuditLog` (log tidak boleh bisa dihapus lewat aplikasi sama sekali — konsisten dengan tujuan poin 16) dan **tidak diberi `DELETE`** pada `RiwayatPerkawinan`/`Domba` yang sudah terverifikasi (soft-delete via kolom status, bukan hard delete, supaya jejak silsilah tidak hilang — ini juga mendukung integritas data yang sudah ditekankan sejak desain Modul 1).

---

## 5. Least Privilege — Rencana `GRANT` untuk Akun Aplikasi

```sql
-- Dijalankan oleh DBA, bukan oleh aplikasi
CREATE USER 'smartbreeding_app'@'%' IDENTIFIED BY '<password_kuat>';

GRANT SELECT, INSERT, UPDATE ON smartbreeding.domba TO 'smartbreeding_app'@'%';
GRANT SELECT, INSERT ON smartbreeding.performa_domba TO 'smartbreeding_app'@'%'; -- append-only: koreksi = entri baru, tanpa UPDATE/DELETE
GRANT SELECT, INSERT, UPDATE ON smartbreeding.riwayat_perkawinan TO 'smartbreeding_app'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON smartbreeding.kekerabatan_cache TO 'smartbreeding_app'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON smartbreeding.skor_performa TO 'smartbreeding_app'@'%';
GRANT SELECT, INSERT ON smartbreeding.audit_log TO 'smartbreeding_app'@'%'; -- tanpa UPDATE/DELETE
GRANT SELECT, INSERT, UPDATE ON smartbreeding.users TO 'smartbreeding_app'@'%';
GRANT SELECT, INSERT, UPDATE ON smartbreeding.import_job TO 'smartbreeding_app'@'%';

-- Tabel framework Laravel/Sanctum (tanpa ini login & queue gagal setelah least privilege diterapkan)
GRANT SELECT, INSERT, UPDATE, DELETE ON smartbreeding.personal_access_tokens TO 'smartbreeding_app'@'%'; -- DELETE: logout mencabut token
GRANT SELECT, INSERT, UPDATE, DELETE ON smartbreeding.jobs TO 'smartbreeding_app'@'%';
GRANT SELECT, INSERT, DELETE ON smartbreeding.failed_jobs TO 'smartbreeding_app'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON smartbreeding.cache TO 'smartbreeding_app'@'%';       -- dibutuhkan ShouldBeUnique (CACHE_STORE=database)
GRANT SELECT, INSERT, UPDATE, DELETE ON smartbreeding.cache_locks TO 'smartbreeding_app'@'%';
-- Tabel `migrations` hanya diakses akun DBA, bukan akun aplikasi

-- Tidak ada GRANT CREATE, DROP, ALTER, GRANT OPTION untuk akun ini
```

**Evidence yang akan dilampirkan nanti (belum sekarang):** hasil `SHOW GRANTS FOR 'smartbreeding_app'@'%';` setelah database benar-benar di-provision, dibandingkan dengan daftar di atas untuk membuktikan tidak ada privilege berlebih.

---

## 6. Rencana Pengujian Allowed vs Forbidden Access

| # | Skenario | Jenis | Ekspektasi |
|---|---|---|---|
| 1 | `smartbreeding_app` melakukan `SELECT * FROM domba` | Allowed | Berhasil |
| 2 | `smartbreeding_app` melakukan `INSERT INTO performa_domba (...)` | Allowed | Berhasil |
| 3 | `smartbreeding_app` melakukan `DELETE FROM audit_log WHERE id = 1` | **Forbidden** | Gagal — `Access denied` (tidak ada privilege DELETE) |
| 4 | `smartbreeding_app` melakukan `DROP TABLE domba` | **Forbidden** | Gagal — tidak ada privilege DROP |
| 5 | `smartbreeding_app` melakukan `ALTER TABLE domba ADD COLUMN ...` | **Forbidden** | Gagal — tidak ada privilege ALTER |
| 6 | Koneksi ke `smartbreeding_app` dari host selain server aplikasi (lihat Bagian 7) | **Forbidden** | Gagal — host restriction |
| 7 | Endpoint Pedigree Viewer (Modul 2, raw SQL/CTE) menerima input `tag_id` yang mengandung payload SQL injection (mis. `' OR '1'='1`, `'; DROP TABLE domba; --`) | **Forbidden** | Query tetap aman — payload diperlakukan sebagai string biasa (bukti parameter binding bekerja, bukan string interpolation) |

Skenario 7 khusus menguji titik kontrol raw SQL di Modul 2 (lihat Bagian 2) — satu-satunya bagian sistem yang tidak otomatis terlindungi lewat Eloquent, sehingga wajib dibuktikan aman secara terpisah, bukan diasumsikan aman karena "mayoritas sistem pakai Eloquent".

Skenario 1-2 dan 3-5 sengaja dipasangkan untuk membuktikan baik jalur **yang harus berhasil** maupun **yang harus gagal**, sesuai format checklist poin 6.

---

## 7. Account and Host Restriction

- Akun `smartbreeding_app` **direncanakan dibatasi hostname/IP**, bukan wildcard `%`, begitu topologi deployment final diketahui (mis. `'smartbreeding_app'@'10.x.x.x'` jika server Laravel & MySQL terpisah, atau `'smartbreeding_app'@'localhost'` jika satu server). Di lingkungan development lokal tim, wildcard `%` masih dipakai sementara — ini dicatat eksplisit sebagai gap yang harus ditutup sebelum tahap deployment/pengujian akhir, bukan disembunyikan.
- Akun DBA/root **tidak boleh login remote** — `bind-address` MySQL dibatasi ke localhost untuk akun administratif.

---

## 8. Security Baseline MySQL (Rencana Checklist)

| Item | Status rencana |
|---|---|
| Hapus akun anonymous MySQL (`SELECT User FROM mysql.user WHERE User=''`) | Direncanakan — Comply saat provisioning |
| Nonaktifkan remote login untuk `root` | Direncanakan — Comply |
| `secure-file-priv` diaktifkan (batasi `LOAD DATA INFILE`) | Direncanakan — Comply |
| Password policy MySQL (`validate_password` plugin, minimum panjang) | Direncanakan — Comply |
| Nonaktifkan `LOCAL INFILE` di sisi client jika tidak dipakai | Direncanakan — Comply (bulk import lewat Laravel Queue, bukan `LOAD DATA LOCAL`) |
| SSL/TLS untuk koneksi Laravel↔MySQL | Direncanakan — **Partially Comply**, tergantung dukungan hosting yang dipakai saat deployment (belum diketahui) |

Status "Direncanakan" akan diperbarui jadi Comply/Partially Comply/Not Comply/N/A begitu benar-benar dieksekusi di lingkungan development.

---

## 9. Pembatasan Data dengan VIEW

**VIEW yang direncanakan:**

```sql
CREATE VIEW vw_kandidat_pasangan AS
SELECT
    d.id,
    d.tag_id,
    d.nama,
    d.jenis_kelamin,
    d.tanggal_lahir,
    d.status,
    sp.skor_performa,
    sp.status_data
FROM domba d
LEFT JOIN skor_performa sp ON sp.domba_id = d.id
WHERE d.status = 'breeding_stock' AND d.status_verifikasi = 'terverifikasi';
```

**Tujuan pembatasan:** view ini sengaja **tidak menyertakan** kolom `sumber_entri`, `riwayat_perkawinan_id`, atau relasi `sire_id`/`dam_id` mentah — kolom-kolom itu adalah detail administratif internal yang tidak relevan (dan berisiko disalahgunakan) untuk kebutuhan tampilan daftar kandidat pasangan di Modul 7. Kalau nantinya akun `smartbreeding_report` (Bagian 3) dipakai untuk fitur pelaporan terpisah, akun itu **hanya diberi `GRANT SELECT` pada view ini**, bukan pada tabel `domba` secara langsung — bukti pembatasan data sesuai poin 9.

---

## 10-11. Perlindungan Password, Hashing & Salting

- Password pengguna **tidak pernah** disimpan plaintext di kolom manapun.
- Laravel menyimpan password lewat `Hash::make()` — default menggunakan **bcrypt** (algoritma dengan salt otomatis tertanam per-hash, tidak perlu kolom salt terpisah).
- Kolom `password` di tabel `User` bertipe `VARCHAR(255)` untuk menampung hash bcrypt (60 karakter + margin).
- Verifikasi login memakai `Hash::check()` — membandingkan hash, bukan membuka/mendekripsi password asli (bcrypt satu arah, tidak reversibel).
- **Evidence yang akan dilampirkan nanti:** contoh isi kolom `password` di database (hash, bukan plaintext) dan potongan kode `Hash::make()`/`Hash::check()` dari implementasi.

---

## 12. Encryption Data Sensitif

**Pernyataan eksplisit: tidak ada field yang memerlukan enkripsi reversibel pada skema ini.**

**Justifikasi:**
1. Tidak ada data pribadi manusia sensitif dalam skema (tidak ada nomor identitas, data finansial, data kesehatan manusia). Satu-satunya kredensial (password) sudah ditangani lewat hashing satu arah (Bagian 10-11), yang secara sengaja **bukan** enkripsi reversibel — password tidak boleh bisa didekripsi kembali oleh siapa pun, termasuk admin.
2. Seluruh data ternak (silsilah, performa, riwayat kawin) — meskipun dianggap sensitif secara bisnis oleh klien — **harus tetap dalam bentuk queryable/plaintext** di database, karena inti fungsional sistem (traversal silsilah via recursive CTE, agregasi Skor Performa, kalkulasi koefisien kekerabatan) bergantung pada operasi relasional langsung terhadap nilai-nilai ini. Mengenkripsi kolom seperti `sire_id`, `berat`, atau `jumlah_anak_per_kelahiran` akan membuat query rekursif dan agregasi di Modul 7 tidak bisa berjalan tanpa proses dekripsi masif di level aplikasi untuk setiap baris — kontraproduktif terhadap keandalan sistem, dan tidak sepadan dengan tingkat kepekaan datanya (data operasional peternakan, bukan data pribadi manusia).
3. Perlindungan terhadap kekhawatiran bisnis klien (data dianggap sensitif/rahasia) **ditangani di level akses & kontrol akun** (Bagian 3-7: pemisahan akun, least privilege, host restriction) dan di level aplikasi (autentikasi, otorisasi role), bukan di level enkripsi kolom — pendekatan yang lebih sesuai untuk kelas data ini.

Jika di kemudian hari data agregat/tersamarkan dari klien benar-benar masuk ke sistem dan ternyata memuat field yang lebih sensitif dari yang saat ini didesain (misalnya data finansial peternakan), bagian ini akan ditinjau ulang.

---

## 13-14. Transaction, COMMIT & ROLLBACK

| Proses | Kenapa butuh transaction | Rencana implementasi |
|---|---|---|
| Pelaporan kelahiran multi-anak (Modul 4) | Insert beberapa baris `Domba` sekaligus (kembar/triplet) — kalau satu gagal (misal `tag_id` duplikat), semua harus batal, tidak boleh ada anak "separuh tercatat" | `DB::transaction()` di Laravel membungkus seluruh insert per laporan kelahiran |
| Bulk import CSV (Modul 1) | Import ribuan baris — kegagalan di tengah proses tidak boleh meninggalkan data setengah jadi | Job queue memproses per-batch (mis. 100 baris) di dalam `DB::transaction()` per batch, dengan log baris yang gagal untuk ditinjau ulang (bukan seluruh file gagal total hanya karena satu baris bermasalah) |
| Recompute `KekerabatanCache`/`SkorPerforma` (Modul 7) | Update banyak baris cache sekaligus — tidak boleh ada kondisi cache "separuh terupdate" yang terbaca pengguna lain di tengah proses | `DB::transaction()` membungkus seluruh update batch recompute |

**Skenario pengujian yang direncanakan (poin 14):**
- **COMMIT:** laporkan kelahiran 3 anak dengan data valid → verifikasi ketiga baris `Domba` baru muncul sekaligus dengan `riwayat_perkawinan_id` yang sama
- **ROLLBACK:** laporkan kelahiran 3 anak, salah satu diberi `tag_id` yang sudah dipakai individu lain (melanggar constraint unique) → verifikasi **tidak ada satu pun** dari ketiga baris yang tersimpan (bukan 2 dari 3)

---

## 15. Concurrent Access / Locking

**Skenario konkurensi yang teridentifikasi:**

1. **Dua admin memverifikasi entri pending yang sama secara bersamaan** — berisiko keduanya berhasil, menyebabkan proses verifikasi berjalan dua kali (misal notifikasi terkirim ganda, atau race condition pada status). Mitigasi: query verifikasi memakai `SELECT ... FOR UPDATE` untuk mengunci baris selama transaksi verifikasi berlangsung, admin kedua akan menunggu atau menerima state terbaru (`status_verifikasi` sudah berubah) sehingga tidak memverifikasi ulang.
2. **Job recompute `KekerabatanCache` berjalan dua kali bersamaan** (misal terpicu dua kali dari dua event berdekatan) — berisiko duplikasi kerja/inkonsistensi cache sementara. Mitigasi: job queue memakai `ShouldBeUnique` (fitur Laravel Queue) berdasarkan `domba_id` yang sedang diproses, mencegah job kedua berjalan sebelum job pertama selesai.

**Rencana pengujian:** simulasikan dua request verifikasi bersamaan (mis. via dua request paralel dalam skrip pengujian) terhadap entri pending yang sama, verifikasi hanya satu yang benar-benar mengubah status dan yang kedua menerima respons "sudah diverifikasi".

---

## 16. Audit Trail

**Tabel baru:**
```
AuditLog
- id (PK)
- actor_user_id (FK → User.id, nullable jika aksi sistem otomatis)
- action           // create / update / delete / verify / login / login_failed / bulk_import
- object_table      // nama tabel yang terdampak
- object_id         // id baris yang terdampak
- timestamp
- result            // success / failed
- detail            // JSON ringkas (before/after untuk field kritikal, disanitasi — tidak menyimpan password meski dalam bentuk hash)
```

**Aksi yang wajib dicatat (minimal):**
- Login (berhasil & gagal)
- Verifikasi entri domba baru (siapa, kapan, hasil)
- Edit sire_id/dam_id oleh admin
- Bulk import (siapa, jumlah baris berhasil/gagal)
- Penghapusan data (meski dibatasi soft-delete, tetap dicatat siapa yang melakukan)

**Catatan sanitasi:** `detail` tidak pernah menyimpan isi kolom password, bahkan dalam bentuk hash — cukup mencatat "password diubah" tanpa nilai apa pun, sesuai prinsip minimum necessary logging.

---

## 17-18. Backup & Restore Verification

| Item | Rencana |
|---|---|
| Jadwal backup | `mysqldump` harian (cron job) selama masa development aktif; sebelum setiap migrasi skema besar dilakukan backup manual tambahan |
| Lokasi penyimpanan | Disimpan terpisah dari server database utama (mis. storage tim/cloud terenkripsi saat transit) |
| Rencana verifikasi restore | Setiap 2 minggu, backup terbaru di-restore ke database staging/uji terpisah, lalu dibandingkan jumlah baris per tabel (`SELECT COUNT(*)`) dan checksum sampel data terhadap database asal, untuk memastikan backup benar-benar bisa dipulihkan (bukan cuma file yang "ada" tapi tidak pernah diuji) |

---

## 19. CIA Control Mapping

| Kontrol | Confidentiality | Integrity | Availability | Risiko yang dimitigasi |
|---|---|---|---|---|
| Pemisahan akun DB + least privilege (Bag. 3-5) | ✅ | ✅ | – | Akun aplikasi yang di-compromise tidak bisa mengubah skema/menghapus data di luar scope-nya |
| Host restriction (Bag. 7) | ✅ | – | – | Mencegah koneksi database dari sumber tak dikenal |
| Password hashing (Bag. 10-11) | ✅ | – | – | Kebocoran database tidak langsung membuka password asli pengguna |
| Transaction (Bag. 13-14) | – | ✅ | – | Mencegah data setengah jadi akibat kegagalan di tengah proses multi-insert |
| Locking (Bag. 15) | – | ✅ | – | Mencegah race condition pada verifikasi & recompute |
| Audit Trail (Bag. 16) | ✅ (akses dibatasi admin) | ✅ (jejak tidak bisa diubah aplikasi) | – | Deteksi & investigasi aktivitas mencurigakan |
| Backup & Restore (Bag. 17-18) | – | – | ✅ | Pemulihan dari kegagalan/kehilangan data |
| VIEW pembatasan data (Bag. 9) | ✅ | – | – | Mengurangi paparan kolom administratif ke akun pelaporan |

---

## 20. Final Security Posture (Template — Diisi Setelah Pengujian)

| Kontrol | Temuan awal | Mitigasi diterapkan | Hasil retest | Status akhir |
|---|---|---|---|---|
| *(diisi setelah implementasi & pengujian nyata dilakukan — bukan pada tahap desain ini)* | | | | |

---

## Lampiran: Skema Tabel Lengkap (Ringkasan Tipe Data)

```sql
CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(150) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,      -- hash bcrypt, bukan plaintext
    role ENUM('admin','peternak') NOT NULL,
    kandang_tugas VARCHAR(255) NULL,     -- label bebas, informasional, tidak membatasi akses
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE domba (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tag_id VARCHAR(50) UNIQUE NULL,
    nama VARCHAR(100) NULL,
    jenis_kelamin ENUM('jantan','betina') NOT NULL,
    tanggal_lahir DATE NULL,
    ras VARCHAR(50) NULL,
    kandang VARCHAR(100) NULL,           -- label bebas, informasional
    status ENUM('aktif','breeding_stock','non_aktif') DEFAULT 'aktif',
    sumber_entri ENUM('admin','peternak','kelahiran_tercatat') NOT NULL,
    status_verifikasi ENUM('pending','terverifikasi') DEFAULT 'pending',
    is_foundation_stock BOOLEAN DEFAULT FALSE,  -- true = sire/dam NULL disengaja, bukan data hilang
    sire_id BIGINT UNSIGNED NULL,
    dam_id BIGINT UNSIGNED NULL,
    riwayat_perkawinan_id BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sire_id) REFERENCES domba(id),
    FOREIGN KEY (dam_id) REFERENCES domba(id),
    INDEX idx_sire (sire_id),
    INDEX idx_dam (dam_id),
    INDEX idx_riwayat_perkawinan (riwayat_perkawinan_id)
);

CREATE TABLE performa_domba (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    client_uuid CHAR(36) NULL UNIQUE,    -- idempotency sinkronisasi offline; NULL untuk entri yang dibuat server (mis. bobot lahir otomatis)
    domba_id BIGINT UNSIGNED NOT NULL,
    tanggal_catat DATE NOT NULL,
    berat DECIMAL(6,2) NULL,
    bcs_score DECIMAL(3,1) NULL,         -- informasional, tidak dipakai di Skor Performa Mode 3
    catatan_kesehatan TEXT NULL,
    dicatat_oleh BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (domba_id) REFERENCES domba(id),
    FOREIGN KEY (dicatat_oleh) REFERENCES users(id),
    INDEX idx_domba (domba_id)
);

CREATE TABLE riwayat_perkawinan (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sire_id BIGINT UNSIGNED NOT NULL,
    dam_id BIGINT UNSIGNED NOT NULL,
    blok_kandang VARCHAR(100) NULL,      -- label bebas, informasional
    tanggal_kawin DATE NOT NULL,
    tanggal_kelahiran DATE NULL,
    kondisi_induk VARCHAR(100) NULL,
    dilaporkan_oleh BIGINT UNSIGNED NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sire_id) REFERENCES domba(id),
    FOREIGN KEY (dam_id) REFERENCES domba(id),
    FOREIGN KEY (dilaporkan_oleh) REFERENCES users(id),
    INDEX idx_sire (sire_id),
    INDEX idx_dam (dam_id)
);

-- FK melingkar: domba.riwayat_perkawinan_id dipasang SETELAH riwayat_perkawinan dibuat
ALTER TABLE domba
    ADD CONSTRAINT fk_domba_riwayat_perkawinan
    FOREIGN KEY (riwayat_perkawinan_id) REFERENCES riwayat_perkawinan(id);

CREATE TABLE kekerabatan_cache (
    pasangan_id_1 BIGINT UNSIGNED NOT NULL,
    pasangan_id_2 BIGINT UNSIGNED NOT NULL,
    nilai_f DECIMAL(6,5) NOT NULL,
    label_risiko ENUM('aman','waspada','berisiko') NOT NULL,
    tingkat_kepercayaan_data ENUM('rendah','sedang','tinggi') NOT NULL,
    terakhir_dihitung TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (pasangan_id_1, pasangan_id_2),
    FOREIGN KEY (pasangan_id_1) REFERENCES domba(id),
    FOREIGN KEY (pasangan_id_2) REFERENCES domba(id)
);

CREATE TABLE skor_performa (
    domba_id BIGINT UNSIGNED PRIMARY KEY,
    skor_performa DECIMAL(5,4) NULL,
    status_data ENUM('cukup','tidak_cukup') NOT NULL,
    catatan_agregasi ENUM('langsung','tidak_langsung') NULL,
    terakhir_dihitung TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (domba_id) REFERENCES domba(id)
);

CREATE TABLE audit_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_user_id BIGINT UNSIGNED NULL,
    action VARCHAR(50) NOT NULL,
    object_table VARCHAR(50) NOT NULL,
    object_id BIGINT UNSIGNED NULL,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    result ENUM('success','failed') NOT NULL,
    detail JSON NULL,
    FOREIGN KEY (actor_user_id) REFERENCES users(id),
    INDEX idx_actor (actor_user_id),
    INDEX idx_object (object_table, object_id)
);
```

---

### Tabel Tambahan: `import_job` (pelacakan bulk import CSV)

Dibutuhkan oleh endpoint `GET /domba/import/{job_id}/status` — status job harus tersimpan di database agar bisa di-polling client.

```sql
CREATE TABLE import_job (
    id CHAR(36) PRIMARY KEY,              -- UUID, dipakai sebagai job_id di API
    user_id BIGINT UNSIGNED NOT NULL,
    status ENUM('queued','processing','completed','failed') NOT NULL DEFAULT 'queued',
    total_baris INT UNSIGNED NULL,
    berhasil INT UNSIGNED NOT NULL DEFAULT 0,
    gagal INT UNSIGNED NOT NULL DEFAULT 0,
    detail_gagal JSON NULL,               -- daftar baris gagal + alasan (tanpa data sensitif)
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id)
);
```

---

## Hal yang Masih Terbuka (Spesifik Keamanan)

- Host restriction akun `smartbreeding_app` masih wildcard (`%`) di lingkungan development — perlu dipersempit sebelum tahap deployment/pengujian akhir
- Dukungan SSL/TLS untuk koneksi Laravel↔MySQL tergantung platform hosting yang belum dipilih
- Kebijakan retensi `AuditLog` (berapa lama log disimpan, apakah ada rotasi) belum diputuskan — perlu didiskusikan sebelum volume log membesar
