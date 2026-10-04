# Dokumen Desain Sistem
## AI-Based Selective Mating: Smart Breeding untuk Meningkatkan Mutu Genetik Domba
### Mitra: Rahayu Agro Farm (Batam)

---

## 1. Ringkasan Konteks Proyek

| Item | Keterangan |
|---|---|
| Judul proyek | AI-Based Selective Mating: Smart Breeding untuk Meningkatkan Mutu Genetik Domba |
| Konteks | Proyek tim mata kuliah (PBL), tim di semester 3 |
| Pendekatan teknis | **Rule-based** (koefisien kekerabatan/inbreeding, metode tabular) — bukan AI/ML |
| Alasan bukan AI/ML | (1) Klien tidak bersedia membagikan data eksisting karena alasan bisnis — data sudah ada di sistem klien sendiri, tapi dianggap sensitif/rahasia perusahaan; (2) Materi AI/ML/DL baru diajarkan semester 5-6, belum ada capaian kurikulum ke arah itu di semester 3 |
| Sumber data pengembangan | Data simulasi, sementara PM melakukan diskusi ulang dengan klien soal kemungkinan akses data (mis. data agregat/tersamarkan) |
| Skala referensi dari klien | ±2000 ekor domba total, ±1000 ekor breeding stock aktif — data simulasi dirancang mendekati skala dan kondisi nyata ini (termasuk rasio pejantan-induk timpang dan sebagian silsilah tidak lengkap), bukan data "bersih" |
| Keputusan arsitektur bisnis | Aplikasi pencatatan + analisis dibangun mandiri dari nol (bukan integrasi ke sistem klien), untuk memenuhi capaian pembelajaran kurikulum |
| Catatan penting | Klien sudah memiliki sistem sendiri — sistem ini kemungkinan besar tidak menggantikan sistem operasional klien; nilai utamanya adalah pembuktian konsep & pemenuhan capaian akademik. Ekspektasi ini perlu dikomunikasikan eksplisit ke klien |

---

## 2. Aktor Sistem & Hak Akses

| Aktor | Deskripsi |
|---|---|
| **Admin** (tim mahasiswa) | Mengelola data secara penuh, memverifikasi entri silsilah baru, bulk import, mengelola pengguna |
| **Peternak** | Pengguna lapangan — mencatat data performa, melihat silsilah & hasil rekomendasi, mengajukan entri domba baru |

| Aksi | Admin | Peternak |
|---|---|---|
| Tambah domba baru (biodata dasar) | ✅ | ✅ (status *pending verifikasi* sampai sire/dam dikonfirmasi admin) |
| Edit/set sire_id, dam_id (silsilah) | ✅ | ❌ (read-only) |
| Verifikasi entri domba baru dari peternak | ✅ | ❌ |
| Input & edit data performa | ✅ | ✅ (tersimpan sebagai riwayat/histori, bukan overwrite) |
| Lihat pedigree viewer | ✅ | ✅ |
| Lihat hasil kalkulasi kekerabatan & rekomendasi | ✅ | ✅ (tidak bisa memicu recompute manual) |
| Bulk import data (CSV) | ✅ | ❌ |
| Nonaktifkan data (bukan hapus fisik) | ✅ | ❌ |

---

## 3. Arsitektur Aplikasi

### 3.1 Gambaran Umum
Arsitektur **client-server**, aplikasi mobile multi-platform (Android & iOS).

```
┌─────────────────────────┐        REST API (JSON)        ┌──────────────────────────┐
│   Client — Flutter      │ ─────────────────────────────▶ │   Server — Laravel (API) │
│   (Android & iOS)       │ ◀───────────────────────────── │   + Laravel Sanctum      │
│                          │                                 │   + Laravel Queue        │
│   - Admin UI             │                                │                          │
│   - Peternak UI          │                                │  ┌────────────────────┐  │
│   - Local DB (offline)   │                                │  │  MySQL 8+ Database │  │
│     sqflite/Hive         │                                │  └────────────────────┘  │
└─────────────────────────┘                                 └──────────────────────────┘
```

### 3.2 Stack Teknologi

| Komponen | Pilihan | Alasan |
|---|---|---|
| Client | **Flutter** (Android & iOS) | Sesuai rekomendasi akademik/kurikulum |
| State management (Flutter) | **Riverpod atau Bloc** | Dibutuhkan karena ada percabangan UI signifikan antar role (admin vs peternak); menghindari logic bercampur di setState manual |
| Local storage offline (Flutter) | **sqflite / Hive** | Mendukung kebutuhan offline-first (lihat Bagian 3.4) |
| Server | **Laravel** (API-only, bukan Blade) | Konsisten dengan pengalaman tim sebelumnya (proyek E-Outsourcing), mengurangi kurva belajar di tengah keterbatasan waktu semester |
| Autentikasi API | **Laravel Sanctum** | Dirancang untuk autentikasi token mobile/SPA; lebih ringan dari Passport yang overkill untuk kasus ini |
| Antrian proses berat | **Laravel Queue** | Dibutuhkan untuk bulk import & recompute kekerabatan (lihat Bagian 3.5), agar tidak memblokir request/timeout di jaringan mobile |
| Database | **MySQL 8+** | Mendukung *recursive CTE* untuk traversal silsilah secara efisien; konsisten dengan stack Laravel+MySQL yang sudah familiar. **Wajib pastikan versi server ≥8.0.1**, versi lama tidak mendukung CTE rekursif |
| Notifikasi status proses async | **Firebase Cloud Messaging (opsional)** | Memberi tahu admin saat proses bulk import/recompute selesai, tanpa perlu polling terus-menerus |

### 3.3 Keputusan Desain: Fungsi Admin Tetap di Mobile
Fungsi admin (bulk import, verifikasi, dashboard) **tetap diakses lewat Flutter** (tidak dipisah ke panel web), sesuai keputusan tim. Konsekuensi teknis dari keputusan ini ditangani di Bagian 3.5 (proses async untuk bulk import) agar tidak membebani UI mobile dengan proses berat secara sinkron.

### 3.4 Offline-First (Prioritas Sejak Versi Awal)
Offline-first diterapkan **khusus untuk Modul 3 (Pencatatan Performa oleh peternak)** — bukan untuk seluruh fitur:

- Setiap entri performa baru dari peternak disimpan dulu ke local DB (`sqflite`/`Hive`) dengan status `pending_sync`
- Background sync berjalan otomatis saat koneksi tersedia kembali (deteksi konektivitas + retry berkala)
- Entri dihapus dari antrian lokal setelah server mengonfirmasi diterima
- **Kenapa ini relatif sederhana:** karena Modul 3 dirancang append-only/riwayat (bukan overwrite), tidak ada logika resolusi konflik yang dibutuhkan — setiap entri baru berdiri sendiri, tidak ada dua device yang berebut mengubah record yang sama

Fungsi admin (bulk import, verifikasi) **tetap mensyaratkan koneksi aktif** — tidak dirancang offline, karena secara realistis dilakukan admin dari lokasi dengan konektivitas lebih stabil (kantor/rumah), dan membangun offline-sync untuk proses bulk data akan jauh lebih kompleks tanpa manfaat sepadan.

### 3.5 Penanganan Proses Berat (Bulk Import & Recompute Kekerabatan)

| Proses | Mekanisme |
|---|---|
| Validasi struktur file CSV | Dilakukan **segera saat upload**, sebelum masuk antrian — admin tahu ada kesalahan format dalam hitungan detik |
| Proses bulk import (setelah validasi lolos) | Dijalankan sebagai **job asinkron via Laravel Queue** — tidak diproses sinkron dalam satu request HTTP yang rawan timeout |
| Status proses | Admin memantau lewat endpoint status (polling) atau notifikasi push (FCM) saat job selesai |
| Recompute kekerabatan setelah import | Dipicu otomatis setelah job import selesai — recompute penuh seluruh matriks |
| Recompute setelah verifikasi entri individu | Dipicu otomatis setelah admin memverifikasi sire/dam baru — recompute **inkremental**, hanya individu baru tersebut |
| Permintaan lihat hasil kekerabatan (Mode 1 & 2, Modul 7) | **Membaca dari tabel cache**, tidak pernah menghitung ulang seluruh populasi on-demand. **Pengecualian:** Mode 1 untuk pasangan yang tidak ada di cache (mis. salah satu bukan breeding stock aktif) dihitung langsung untuk satu pasangan itu saja |

---

## 4. Model Data (Skema Inti)

```
Domba
- id (PK)
- tag_id (unique, nullable saat pending)
- nama
- jenis_kelamin
- tanggal_lahir
- ras                // label sederhana (mis. Garut, Dorper, Texel, Cross) — informasional, tidak memengaruhi kalkulasi Modul 7
- kandang            // label sederhana (VARCHAR, bukan entitas relasional terpisah — lihat catatan di bawah)
- status            // aktif / breeding_stock / non_aktif
- sumber_entri       // admin / peternak / kelahiran_tercatat (via Modul 4)
- status_verifikasi  // terverifikasi / pending
- is_foundation_stock  // boolean — true jika sire_id/dam_id NULL secara disengaja (ternak dari luar, tanpa silsilah tercatat), bukan data hilang
- sire_id (FK → Domba.id, nullable)
- dam_id  (FK → Domba.id, nullable)
- riwayat_perkawinan_id (FK → RiwayatPerkawinan.id, nullable) // diisi jika lahir dari jalur pencatatan Modul 4

// Catatan kandang: untuk saat ini kandang disimpan sebagai label teks bebas di Domba, RiwayatPerkawinan,
// dan User — BUKAN entitas/tabel relasional terpisah, dan TIDAK dipakai untuk membatasi akses peternak
// (peternak tetap mengikuti matriks hak akses Bagian 2 apa adanya). Keputusan ini disengaja untuk
// menghindari scope creep sebelum entitas Kandang benar-benar dibutuhkan sebagai relasi penuh.

PerformaDomba          // riwayat, append-only
- id (PK)
- client_uuid (unique, nullable)   // idempotency sinkronisasi offline; NULL untuk entri buatan server
- domba_id (FK → Domba.id)
- tanggal_catat
- berat
- bcs_score          // Body Condition Score — informasional saja, TIDAK ikut dihitung di Skor Performa Mode 3
- catatan_kesehatan
- dicatat_oleh (FK → User.id)
// jumlah_anak_per_kelahiran TIDAK disimpan di sini — dihitung (derived)
// dari COUNT(Domba WHERE riwayat_perkawinan_id = X), lihat Modul 4

RiwayatPerkawinan       // log kejadian — satu individu bisa muncul di banyak baris
- id (PK)
- sire_id (FK → Domba.id)   // index, BUKAN unique — mendukung pejantan kawin berkali-kali
- dam_id (FK → Domba.id)    // index, BUKAN unique — mendukung induk kawin berkali-kali
- blok_kandang       // label sederhana, informasional (lihat catatan kandang di atas)
- tanggal_kawin
- tanggal_kelahiran (nullable, terisi saat kelahiran dilaporkan)
- kondisi_induk (nullable, terisi saat kelahiran dilaporkan)
- dilaporkan_oleh (FK → User.id, nullable)

KekerabatanCache        // hasil precompute Modul 7 (Mode 1 & 2)
- pasangan_id_1 (FK → Domba.id)
- pasangan_id_2 (FK → Domba.id)
- nilai_F
- label_risiko          // Aman / Waspada / Berisiko
- tingkat_kepercayaan_data
- terakhir_dihitung

SkorPerforma            // hasil precompute Mode 3
- domba_id (FK → Domba.id)
- skor_performa         // 0-1, hasil normalisasi trait
- status_data           // cukup / tidak_cukup
- catatan_agregasi      // "langsung" (induk) / "tidak_langsung" (pejantan, lihat Modul 7 Mode 3)
- terakhir_dihitung

User
- id (PK)
- nama
- role                  // admin / peternak
- kandang_tugas         // label sederhana, informasional (mis. "Kandang A, Kandang B") — TIDAK membatasi akses data (lihat catatan kandang di Bagian 4)
```

---

## 5. Detail Modul Fungsional

### Modul 1 — Manajemen Data Domba
**Tujuan:** Basis data induk seluruh individu ternak.

**Fungsi:**
- CRUD data domba (tag, nama, jenis kelamin, tanggal lahir, status)
- Field `sire_id`/`dam_id` self-referencing untuk silsilah
- **Bulk import CSV** (lihat Bagian 3.5 untuk mekanisme async)
- Pencarian & filter (ID, nama, status, rentang tanggal lahir) — penting untuk skala ±2000 record
- Entri dari peternak berstatus *pending* sampai admin verifikasi sire/dam

**Implementasi:** Endpoint REST standar (`GET/POST/PUT /domba`), endpoint khusus `POST /domba/import` (menerima file, memicu job queue), endpoint `POST /domba/{id}/verify` (khusus admin), endpoint `POST /domba/bulk-verify` (verifikasi massal, menerima array id — tetap dibungkus transaction agar tidak ada verifikasi separuh jalan jika salah satu id gagal validasi), endpoint `POST /domba/{id}/deactivate` (penonaktifan — bukan hapus fisik; `status = non_aktif`, tercatat di audit log).

---

### Modul 2 — Pedigree Viewer
**Tujuan:** Visualisasi pohon silsilah individu.

**Fungsi:**
- Cari domba → tampilkan pohon silsilah hingga kedalaman N generasi (dikonfigurasi)
- Selalu berbasis pencarian individu (tidak menampilkan seluruh populasi sekaligus — tidak praktis untuk ±2000 individu)
- Menandai status kelengkapan data di tiap simpul

**Implementasi:** Query rekursif (recursive CTE MySQL 8+) untuk traversal naik (leluhur) dan turun (keturunan) dari satu titik individu; hasil di-cache sisi client untuk navigasi cepat antar simpul.

**Catatan pendekatan query (relevan ke keamanan — lihat dokumen `desain-basis-data-keamanan-smart-breeding.md` Bagian 2 & 6):** Eloquent standar tidak mendukung `WITH RECURSIVE` secara native, sehingga traversal silsilah di modul ini **tidak** memakai Eloquent seperti modul CRUD lainnya. Dua opsi:
- **Dipilih:** raw SQL recursive CTE yang menelusuri dua parent (`sire_id` + `dam_id`) sekaligus, dipusatkan di satu kelas `PedigreeQuery` dengan parameter binding wajib. Paket `staudenmeir/laravel-adjacency-list` **tidak dipakai**: mode tree-nya mengasumsikan satu parent per node, sedangkan silsilah domba punya dua parent (graf); mode graph-nya butuh tabel pivot tambahan yang harus dijaga sinkron dengan `sire_id`/`dam_id` (risiko dua sumber data). Detail di `konvensi-proyek-server-laravel.md` Bagian 6.
- **Alternatif:** raw SQL manual via `DB::select($query, $bindings)` dengan parameter binding wajib — **tidak boleh** string interpolation langsung ke query.

Karena ini satu-satunya titik di sistem yang berpotensi tidak memakai proteksi otomatis Eloquent, endpoint ini wajib masuk rencana pengujian SQL injection secara eksplisit (checklist keamanan basis data, poin 6).

---

### Modul 3 — Pencatatan Data Performa
**Tujuan:** Mencatat performa individu dari waktu ke waktu.

**Fungsi:**
- Input performa: berat lahir/sapih, riwayat kesehatan
- **Append-only** (riwayat, bukan overwrite) — mendukung audit trail dan offline-sync sederhana (Bagian 3.4)
- Peternak: input & edit milik sendiri; Admin: akses penuh
- Catatan: `jumlah_anak_per_kelahiran` **tidak** diinput manual di sini — dihitung otomatis dari data Modul 4 (jumlah anak yang tercatat per `RiwayatPerkawinan`), untuk mencegah dua sumber data yang bisa saling tidak sinkron

**Implementasi:** Local-first write (sqflite/Hive) → sync queue → endpoint `POST /performa` di server, idempoten (memakai UUID lokal untuk mencegah duplikasi saat retry sync).

---

### Modul 4 — Riwayat Perkawinan
**Tujuan:** Mencatat histori perkawinan aktual (termasuk perkawinan berulang per individu) dan hasil kelahirannya, termasuk kelahiran kembar/multipel.

**Alur proses:**

1. **Deklarasi perkawinan** — Admin/peternak mencatat `sire_id`, `dam_id`, `tanggal_kawin`, `blok_kandang` (opsional, label) → baris baru di `RiwayatPerkawinan`. Baik pejantan maupun induk boleh muncul di banyak baris (perkawinan berulang sepanjang masa produktif) — **tidak ada unique constraint** pada `sire_id`/`dam_id`.
2. **Pelaporan kelahiran** — Admin/peternak melaporkan `tanggal_kelahiran`, `kondisi_induk`, dan **daftar anak** (bisa lebih dari satu — kembar/triplet), masing-masing dengan jenis kelamin, kondisi (hidup/mati), dan **bobot lahir**.
3. **Sistem otomatis membuat satu baris `Domba` per anak yang lahir hidup — saat itu juga**, bukan ditunda ke tahap verifikasi:
   - `sire_id`, `dam_id` → otomatis dari `RiwayatPerkawinan` terkait (tidak diketik ulang)
   - `riwayat_perkawinan_id` → tertaut ke record perkawinan asal (dasar hitung `jumlah_anak_per_kelahiran` di Modul 3 dan agregasi trait di Modul 7)
   - `sumber_entri` = `kelahiran_tercatat`
   - `status_verifikasi` = **pending** (sama seperti jalur entri manual peternak — satu mekanisme verifikasi untuk semua jalur masuk data, tidak ada jalur pintas)
   - **Sistem juga otomatis membuat satu baris `PerformaDomba` awal** per anak (`tanggal_catat` = tanggal lahir, `berat` = bobot lahir yang dilaporkan) — supaya bobot lahir tidak jadi field terpisah yang tidak konsisten dengan riwayat performa, melainkan entri pertama dari riwayat append-only yang sama
4. **Verifikasi admin** — admin meninjau entri pending (lewat Dashboard Modul 6), melengkapi `tag_id` jika belum diisi, mengecek kewajaran data, lalu menekan verifikasi → `status_verifikasi` jadi **terverifikasi**. Ini hanya mengubah status, bukan input ulang data.
5. Baru setelah terverifikasi, individu ikut dihitung dalam populasi aktif dan masuk perhitungan Modul 7.

**Implementasi:** Endpoint `POST /perkawinan`, `POST /perkawinan/{id}/laporkan-kelahiran` (menerima array anak, membuat multiple baris `Domba` sekaligus berstatus pending), `POST /domba/{id}/verify` (endpoint yang sama seperti Modul 1 — tidak ada endpoint verifikasi terpisah).

**Prioritas:** Dikerjakan setelah Modul 1-3 selesai.

**Pertanyaan terbuka (belum divalidasi ke klien):** apakah perkawinan dilakukan terkontrol (satu pejantan × satu induk yang diketahui pasti) atau kawin alami/kelompok (satu pejantan dilepas ke banyak induk sekaligus)? Kalau yang kedua, `sire_id` saat pelaporan kelahiran bisa jadi dugaan, bukan fakta pasti — melemahkan akurasi Modul 7 dari akar datanya. Perlu ditambahkan ke daftar pertanyaan wawancara mitra.

---

### Modul 5 — Autentikasi & Manajemen Akses
**Tujuan:** Login dan pembatasan akses sesuai peran.

**Fungsi:**
- Login berbasis role (Admin/Peternak) via Laravel Sanctum
- Middleware otorisasi di setiap endpoint sesuai matriks Bagian 2

**Prioritas:** Dibangun **bersamaan dengan Modul 1** (bukan belakangan) — menghindari refactor endpoint yang sudah terlanjur dibuat tanpa proteksi akses.

---

### Modul 6 — Dashboard & Laporan
**Tujuan:** Ringkasan kondisi data dan hasil analisis.

**Fungsi:**
- Ringkasan populasi (total domba, breeding stock aktif, entri pending verifikasi)
- Indikator kelengkapan data silsilah (% individu dengan silsilah lengkap N generasi)
- Ringkasan hasil Modul 7 (jumlah pasangan berisiko tinggi terdeteksi)

---

### Modul 7 — Kalkulasi Kekerabatan & Rekomendasi Pasangan

**Tujuan:** Inti fungsional "smart breeding" — deteksi risiko inbreeding & rekomendasi pasangan.

**Metode teknis:** Tabular method (rekursif + memoization) untuk koefisien kekerabatan `a(X,Y)` dan koefisien inbreeding `F`, berbasis data silsilah Modul 1.

**Formula inti:**
- `a(X,X) = 1 + F(X)`
- `a(X,Y) = ½ × [a(sire(X), Y) + a(dam(X), Y)]`
- `F_anak = ½ × a(sire, dam)`

#### Mode 1 — Cek Pasangan Spesifik
- **Input:** dua individu (kandidat pejantan + kandidat induk)
- **Output:** nilai F, label risiko (Aman/Waspada/Berisiko berdasarkan threshold, contoh F > 6,25% → Berisiko), indikator kepercayaan data (berdasarkan kelengkapan silsilah)

#### Mode 2 — Rekomendasi Ranking
- **Input:** satu individu (basis)
- **Proses:** hitung F terhadap seluruh kandidat lawan jenis berstatus breeding stock aktif
- **Output:** daftar kandidat diurutkan dari F terendah, dengan label risiko per baris (bukan seluruh kombinasi mentah tanpa urutan)

**Batasan yang wajib ditampilkan ke pengguna:**
- Akurasi bergantung pada kedalaman silsilah tercatat (silsilah dangkal → F bisa lebih rendah dari kemungkinan sebenarnya)
- Nilai F adalah estimasi berbasis data tersedia, bukan hasil uji genetik molekuler
- **Foundation stock (`is_foundation_stock = true`)** diperlakukan berbeda dari data hilang biasa: `sire_id`/`dam_id` NULL pada individu ini dianggap **F=0 dengan tingkat kepercayaan tinggi** (karena memang tidak punya tetua tercatat secara sengaja — dibeli dari luar), bukan "tidak cukup data" seperti individu yang NULL karena silsilahnya belum sempat dicatat. Dashboard & laporan harus membedakan dua kondisi ini secara eksplisit, supaya tidak salah menampilkan seolah seluruh individu tanpa tetua tercatat berarti datanya kurang lengkap.

#### Mode 3 — Rekomendasi Gabungan (Kekerabatan + Mutu Genetik) *(baru)*

**Latar belakang:** Mode 1 & 2 hanya menjawab tujuan "menurunkan risiko inbreeding". Deskripsi proyek juga menyebut tujuan "meningkatkan mutu genetik secara terukur" — dua hal yang berbeda secara teknis (F mengukur kemiripan gen, bukan kualitas individu). Mode 3 menambahkan komponen kualitas berbasis data performa (Modul 3), tanpa perlu model estimasi nilai genetik penuh (EBV/BLUP) yang di luar scope waktu & kurikulum tim.

**Skor Performa (per individu):**
- Ambil trait performa yang tercatat di Modul 3 (berat sapih, dst) dan trait turunan dari Modul 4 (`jumlah_anak_per_kelahiran`, dihitung dari `COUNT(Domba WHERE riwayat_perkawinan_id = X)`)
- Normalisasi tiap trait ke skala 0–1 (min-max terhadap populasi breeding stock aktif)
- `Skor_performa(individu) = rata-rata tertimbang trait yang dinormalisasi`
- Individu dengan riwayat performa minim/kosong diberi label **"data tidak cukup"**, bukan skor rendah yang menyesatkan (paralel dengan indikator kepercayaan data pada F)

**Penanganan khusus trait `jumlah_anak_per_kelahiran` — agregasi berbeda untuk induk vs pejantan:**

| Peran | Cara agregasi | Keandalan |
|---|---|---|
| Induk (dam) | Rata-rata jumlah anak dari seluruh `RiwayatPerkawinan` di mana dia berperan sebagai `dam_id` | Sinyal langsung (fekunditas individu itu sendiri) |
| Pejantan (sire) | Rata-rata jumlah anak dari seluruh `RiwayatPerkawinan` di mana dia berperan sebagai `sire_id`, lintas induk berbeda-beda | **Tidak langsung/noisy** — tercampur fekunditas masing-masing induk pasangannya, bukan murni kontribusi pejantan. Ditandai `catatan_agregasi = tidak_langsung` di tabel `SkorPerforma` dan diberi bobot lebih rendah dalam kalkulasi skor, agar tidak diklaim setara akurasinya dengan versi induk |

**Indeks Gabungan (untuk satu kandidat pasangan):**
```
Skor_performa_pasangan = (Skor_performa(sire) + Skor_performa(dam)) / 2
Indeks_gabungan = (w1 × (1 − F_normalized)) + (w2 × Skor_performa_pasangan)
```
- `w1 + w2 = 1`, dengan profil bobot yang bisa dipilih pengguna (bukan slider bebas, supaya sederhana):

| Profil | w1 (hindari kekerabatan) | w2 (utamakan mutu) |
|---|---|---|
| Konservatif | 0.7 | 0.3 |
| Seimbang (default) | 0.5 | 0.5 |
| Fokus Mutu | 0.3 | 0.7 |

**Output Mode 3:** daftar kandidat diurutkan berdasarkan indeks gabungan, **menampilkan F dan skor performa secara terpisah di samping indeks gabungan** — bukan hanya satu angka akhir yang menyembunyikan alasan di baliknya. Admin/peternak harus bisa melihat kenapa suatu pasangan diranking tinggi (karena aman dari kekerabatan, karena performanya bagus, atau keduanya).

**Batasan tambahan yang wajib ditampilkan:**
- Skor performa adalah indeks sederhana berbasis riwayat tercatat, **bukan estimasi nilai genetik tervalidasi** (bukan EBV/BLUP) — akurasinya bergantung kelengkapan data Modul 3, sama seperti F bergantung kedalaman silsilah
- Skor performa pasangan dihitung dari performa induknya sendiri, bukan prediksi performa aktual keturunan (keterbatasan yang sama seperti pendekatan rule-based lain — estimasi berdasarkan data tersedia, bukan hasil uji genetik)

**Implementasi:** Service tambahan `PerformaScoreService` menghitung skor per individu dan menyimpannya di kolom baru pada tabel cache (lihat Bagian 4, `KekerabatanCache` diperluas). Indeks gabungan **dihitung saat request** (Mode 3) dari nilai F dan skor performa yang sudah di-cache — operasi ringan (aritmatika sederhana), tidak perlu precompute per kombinasi bobot.

**Trigger recompute skor performa:**
| Trigger | Aksi |
|---|---|
| Entri performa baru tersinkron (Modul 3) | Update skor individu terkait (tanpa renormalisasi penuh populasi — normalisasi ulang cukup di trigger batch di bawah) |
| Setelah bulk import / recompute terjadwal | Renormalisasi penuh skor performa seluruh populasi breeding stock aktif |

**Implementasi Mode 1 & 2 (existing):** Service class di Laravel (`KekerabatanService`), hasil disimpan ke tabel `KekerabatanCache`. Endpoint `GET /kekerabatan/check` (Mode 1), `GET /kekerabatan/recommend/{domba_id}` (Mode 2), dan `GET /kekerabatan/recommend/{domba_id}?mode=gabungan&profil=seimbang` (Mode 3) membaca dari cache, tidak menghitung ulang saat request.

---

---

### Modul 8 — Manajemen Pengguna *(baru, dari hasil pemetaan desain UI)*
**Tujuan:** Admin mengelola akun tim (admin lain & peternak).

**Fungsi:**
- CRUD akun pengguna (nama, email, role, `kandang_tugas`)
- Pencarian & filter (nama/email, role, status aktif)
- Ringkasan jumlah entri per pengguna — **dihitung dari `AuditLog`/tabel operasional terkait** (mis. `COUNT(Domba WHERE sumber_entri terkait user)`), bukan kolom counter tersimpan terpisah — konsisten dengan prinsip derived value yang sudah diterapkan di `jumlah_anak_per_kelahiran`, menghindari data yang bisa tidak sinkron

**Aktor:** Admin saja (peternak tidak mengelola pengguna lain)

## 6. Urutan Pengerjaan

1. Modul 1 (Data Domba + bulk import) bersamaan dengan Modul 5 (Auth & Role)
2. Modul 3 (Pencatatan Performa + offline-sync)
3. Modul 2 (Pedigree Viewer)
4. Modul 7 (Kalkulasi Kekerabatan & Rekomendasi) — begitu Modul 1 punya data silsilah cukup untuk diuji
5. Modul 6 (Dashboard & Laporan)
6. Modul 4 (Riwayat Perkawinan) — menyusul terakhir

---

## 7. Hal yang Masih Terbuka

- Hasil diskusi ulang PM dengan klien soal akses data — menentukan apakah data simulasi tetap dipakai sepanjang proyek atau bisa diganti data agregat/tersamarkan dari klien
- Desain data simulasi harus sengaja meniru kondisi realistis (rasio pejantan-induk timpang, silsilah tidak lengkap), bukan data "bersih"
- Konfirmasi ekspektasi ke klien bahwa sistem ini proyek akademik mandiri, bukan pengganti sistem pencatatan mereka
- Konfirmasi kondisi konektivitas internet riil di lokasi kandang (masih asumsi, belum divalidasi langsung ke klien)
- Konfirmasi pola perkawinan di lapangan (terkontrol satu-satu vs kawin alami/kelompok) — menentukan seberapa dapat dipercaya `sire_id` yang tercatat di Modul 4, dan akurasi agregasi trait pejantan di Modul 7 Mode 3
