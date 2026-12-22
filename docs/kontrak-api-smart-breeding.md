# Kontrak API — Smart Breeding Domba
## Repo: server-laravel (dokumen otoritatif)

> **Status:** Dokumen ini adalah **satu-satunya sumber kebenaran** untuk kontrak API. Repo client-flutter tidak menduplikasi isi lengkap dokumen ini — cukup merujuk ke sini (lihat `README.md` client repo). Setiap PR yang mengubah/menambah endpoint **wajib** memperbarui dokumen ini di PR yang sama.

---

## 1. Konvensi Umum

### 1.1 Base URL & Versioning
```
https://<host>/api/v1/...
```
Prefix `/v1` dipasang sejak awal di semua route — perubahan breaking di masa depan memakai `/v2`, bukan mengubah `/v1` yang sudah dipakai client.

### 1.2 Autentikasi
- Header wajib di semua endpoint kecuali `POST /auth/login`: `Authorization: Bearer <token>` (token dari Laravel Sanctum)
- Endpoint yang gagal autentikasi → `401 Unauthorized`
- Endpoint yang berhasil autentikasi tapi role tidak diizinkan → `403 Forbidden`
- **Rate limiting login:** `POST /auth/login` dibatasi dua lapis (Laravel `throttle` middleware): **20 percobaan/menit per IP** dan **5 percobaan/menit per kombinasi email+IP**. Batas per IP wajib ada — batas email+IP saja bisa dilewati dengan mengganti-ganti email dari IP yang sama.
- Masa berlaku token: token Sanctum berlaku tetap sejak login (tidak diperpanjang saat dipakai): admin 7 hari, peternak 30 hari. Token yang lewat batas ditolak 401 "Tidak terautentikasi" di endpoint terautentikasi mana pun. Tidak ada endpoint refresh token; klien login ulang dengan kredensial.

### 1.3 Response Envelope

**Sukses:**
```json
{
  "success": true,
  "data": { ... },
  "meta": { ... }
}
```

**Error:**
```json
{
  "success": false,
  "message": "Ringkasan error dalam bahasa manusia",
  "errors": {
    "field_x": ["Pesan validasi spesifik"]
  }
}
```

### 1.4 Kode Status HTTP

| Kode | Dipakai untuk |
|---|---|
| 200 | Sukses (GET, PUT/PATCH, aksi tanpa membuat resource baru) |
| 201 | Sukses membuat resource baru (POST) |
| 400 | Request tidak valid (format salah) |
| 401 | Tidak terautentikasi |
| 403 | Terautentikasi tapi tidak diizinkan (role salah) |
| 404 | Resource tidak ditemukan |
| 409 | Konflik (mis. `tag_id` duplikat) |
| 422 | Gagal validasi field |
| 429 | Rate limit terlampaui |
| 500 | Error server |

### 1.5 Pagination (Cursor-Based)

Dipakai di semua endpoint daftar (`GET` collection). Asumsi UI Flutter: **infinite scroll**, bukan navigasi halaman bernomor.

**Query parameter:**
- `cursor` (opsional, base64 — kosong berarti dari awal)
- `limit` (opsional, default 20, maksimum 100)

**Response `meta`:**
```json
"meta": {
  "next_cursor": "aWQ6MTIz",
  "has_more": true
}
```

Cursor bersifat **opaque** — client tidak boleh mengasumsikan format internalnya, hanya meneruskan nilai `next_cursor` apa adanya. Server memakai `cursorPaginate()` bawaan Laravel: urutan `id ASC` untuk daftar umum, `id DESC` untuk `AuditLog` (entri terbaru dulu).

### 1.6 Konvensi Penamaan
- URL path: `kebab-case`, jamak untuk collection (`/domba` — pengecualian karena "domba" sudah bentuk jamak dalam Bahasa Indonesia, tetap dipakai apa adanya tanpa akhiran)
- Field JSON: `snake_case`, konsisten dengan nama kolom database (memudahkan mapping Eloquent, mengurangi transformasi manual di kedua sisi)
- Idempotency key: endpoint yang ditulis dari alur offline-sync (lihat 3.3) wajib menerima `client_uuid` yang dibuat di sisi Flutter saat data pertama kali disimpan lokal — dipakai server untuk mencegah duplikasi saat retry sync setelah koneksi terputus di tengah request.

---

## 2. Modul 5 — Autentikasi

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| POST | `/auth/login` | Publik | Login, mengembalikan token Sanctum beserta waktu kedaluwarsanya |
| POST | `/auth/logout` | Admin, Peternak | Mencabut token yang sedang dipakai |
| GET | `/auth/me` | Admin, Peternak | Data pengguna yang sedang login (termasuk `role`) |
| POST | `/auth/change-password` | Admin, Peternak | Ganti password sendiri (lihat Bagian 9) |
 
### POST /auth/login
```json
// Request
{ "email": "...", "password": "..." }
// Response 200
{
  "success": true,
  "data": {
    "token": "1|abc...",
    "expires_at": "2026-12-22T09:15:00+00:00",
    "user": { "id": 1, "nama": "...", "email": "...", "role": "admin", "kandang_tugas": null }
  }
}
```
 
| Field `data` | Arti |
|---|---|
| `token` | Token Bearer; kirim di header `Authorization: Bearer <token>` |
| `expires_at` | Waktu kedaluwarsa token, ISO 8601 (zona UTC, `+00:00`). Sama dengan waktu login + masa berlaku role |
| `user` | `id, nama, email, role, kandang_tugas` (tidak berubah) |
 
| Status | Kondisi |
|---|---|
| 200 | sukses |
| 401 | kredensial salah ("Kredensial tidak valid") |
| 403 | password benar tetapi akun non_aktif ("Akun dinonaktifkan") |
| 422 | email/password tidak diisi atau format salah |
| 429 | batas laju login terlampaui |
 
### Masa berlaku token
 
| Role | Masa berlaku | Keterangan |
|---|---|---|
| `peternak` | 30 hari | tetap sejak login |
| `admin` | 7 hari | tetap sejak login |
 
- **Fixed, bukan sliding:** memakai token tidak memperpanjang `expires_at`. Setelah lewat, klien wajib login ulang.
- Nilai ini bisa diubah lewat konfigurasi server dan hanya berlaku untuk token yang diterbitkan setelah perubahan; klien **jangan** menanam angka hari, gunakan `expires_at` dari respons login.
- Batas atas global 30 hari sejak token dibuat juga berlaku untuk semua token (termasuk token terbitan sebelum fitur ini, yang tidak punya `expires_at`).
- Baris token kedaluwarsa dihapus dari database oleh job terjadwal (>24 jam setelah kedaluwarsa). Bagi klien, token kedaluwarsa dan token tidak dikenal sama-sama 401.
### Perilaku klien yang diwajibkan
- Simpan `token` dan `expires_at` di penyimpanan aman.
- Saat aplikasi dibuka, panggil `GET /auth/me`. Bila **401** → anggap sesi berakhir, arahkan ke login.
- Respons **401** dipakai untuk tiga kasus: tanpa token / token tidak valid, token kedaluwarsa, dan akun dinonaktifkan ("Akun dinonaktifkan"). Ketiganya diperlakukan sama: sesi berakhir.
- **Antrean sinkronisasi lokal (Modul 3) tidak boleh dihapus saat 401.** Tahan antrean, login ulang, lalu lanjutkan sinkron; `client_uuid` mencegah duplikasi.
### POST /auth/logout
Mencabut token yang dipakai. Respons 200 `{ "success": true, "data": { "message": "Logout berhasil" } }`. 401 bila token tidak valid atau kedaluwarsa.
 
### GET /auth/me
Respons 200: `{ "success": true, "data": { "id", "nama", "email", "role", "kandang_tugas" } }`. 401 bila token tidak valid, kedaluwarsa, atau akun dinonaktifkan. Dipakai klien sebagai pemeriksaan sesi saat aplikasi dibuka.
 
---


## 3. Modul 1 — Manajemen Data Domba

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/domba` | Admin, Peternak | Daftar domba (cursor pagination, filter, pencarian) |
| GET | `/domba/{id}` | Admin, Peternak | Detail satu domba |
| POST | `/domba` | Admin, Peternak | Tambah domba baru (peternak → status pending) |
| PUT | `/domba/{id}` | Admin | Edit data domba (termasuk sire_id/dam_id/is_foundation_stock) |
| POST | `/domba/{id}/verify` | Admin | Verifikasi entri pending |
| POST | `/domba/bulk-verify` | Admin | Verifikasi massal (array id) |
| POST | `/domba/{id}/deactivate` | Admin | Nonaktifkan domba (bukan hapus fisik) |
| GET | `/domba/import/template` | Admin | Unduh template XLSX impor data domba (sheet `Data` & `Panduan`) |
| POST | `/domba/import` | Admin | Upload XLSX/CSV (maks 10 MB, 5.000 baris), memicu job async |
| GET | `/domba/import/{job_id}/status` | Admin | Polling status job import |
| GET | `/domba/import/{job_id}/errors` | Admin | Daftar baris yang gagal diimpor + alasan |

**PUT /domba/{id}** menerima field yang dikenal saja dan minimal satu field yang dapat diubah. Field tidak dikenal atau payload kosong menghasilkan `422` dan tidak dicatat sebagai update sukses.
Field `is_foundation_stock` dapat diubah pada endpoint ini. Kombinasi `is_foundation_stock=true` dengan `sire_id` atau `dam_id` tidak diperbolehkan; pada update valid yang menetapkan tetua, flag dinormalkan menjadi `false`. Tetua domba dengan `sumber_entri=kelahiran_tercatat` tidak dapat diubah lewat update. Penetapan tetua juga menolak pembentukan siklus silsilah. Perubahan `sire_id`, `dam_id`, atau `is_foundation_stock` memicu recompute kekerabatan penuh.

**GET /domba** — query params: `cursor`, `limit`, `status` (aktif/breeding_stock/non_aktif), `status_verifikasi`, `jenis_kelamin`, `ras`, `search` (cocok ke `tag_id`/`nama`)

**POST /domba** (oleh peternak atau admin)
```json
// Request peternak — tetua dan foundation stock tidak diterima
{ "tag_id": "D-2001", "nama": "...", "jenis_kelamin": "betina", "tanggal_lahir": "2026-01-10", "ras": "Dorper", "kandang": "Kandang A" }
// Request admin — tetua dapat ditetapkan saat pembuatan
{ "tag_id": "D-2002", "nama": "...", "jenis_kelamin": "betina", "sire_id": 12, "dam_id": 34, "is_foundation_stock": false }
// Response 201 — peternak selalu tanpa tetua; admin dapat menerima tetua yang dikirim saat create
{ "success": true, "data": { "id": 501, "status_verifikasi": "pending", "sire_id": null, "dam_id": null, "is_foundation_stock": false } }
```
Admin dapat membuat domba dengan `sire_id`, `dam_id`, dan `is_foundation_stock`. Tetua harus berjenis kelamin sesuai. Kombinasi foundation stock dengan tetua menghasilkan `422`. Peternak tidak boleh mengirim `sire_id`, `dam_id`, atau `is_foundation_stock` saat membuat domba.

**POST /domba/{id}/verify** (khusus admin)
```json
// Request — is_foundation_stock=true jika sire_id/dam_id sengaja tidak diisi (ternak dari luar)
{ "tag_id": "RA-1206", "sire_id": 12, "dam_id": 34, "is_foundation_stock": false }
// Response 200
{ "success": true, "data": { "id": 501, "status_verifikasi": "terverifikasi" } }
```
Saat verifikasi, `is_foundation_stock=true` tidak boleh dipadukan dengan `sire_id` atau `dam_id`; kombinasi tersebut menghasilkan `422` dan tidak mengubah status verifikasi maupun tetua. Untuk domba bukan kelahiran tercatat, tetua yang sudah tersimpan dipertahankan jika `sire_id` atau `dam_id` dikirim sebagai `null`; tetua hanya dikosongkan secara sengaja bila verifikasi menetapkan `is_foundation_stock=true`. Perubahan `sire_id`, `dam_id`, atau `is_foundation_stock` memicu recompute kekerabatan penuh.

**POST /domba/bulk-verify**
```json
// Request
{ "ids": [501, 502, 503] }
// Response 200 — dibungkus transaction, all-or-nothing per baris yang gagal validasi dilaporkan terpisah
{ "success": true, "data": { "berhasil": [501, 502], "gagal": [{ "id": 503, "alasan": "tag_id duplikat" }] } }
```

**POST /domba/{id}/deactivate** (khusus admin) — "hapus" dalam sistem ini selalu berarti **penonaktifan**, bukan hapus fisik
```json
// Request (alasan opsional)
{ "alasan": "dijual" }
// Response 200
{ "success": true, "data": { "id": 501, "status": "non_aktif" } }
```
> Tidak ada endpoint `DELETE`. Data tetap tersimpan (menjaga integritas silsilah) dan aksi tercatat di audit log. Reaktivasi dilakukan admin lewat `PUT /domba/{id}` dengan `status` baru.

**GET /domba/import/template**
Mengembalikan berkas `template-import-domba.xlsx` (`Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`) berisi sheet `Data` (header saja) dan sheet `Panduan`.

**POST /domba/import**
```
Content-Type: multipart/form-data
file: <xlsx|csv> (maks 10 MB, maks 5.000 baris data)
```
```json
// Response 202 (Accepted — job berjalan async, bukan langsung selesai)
{ "success": true, "data": { "job_id": "abc-123", "status": "queued", "total_baris": 123 } }
```
> File tidak valid (ekstensi/magic bytes, ukuran > 10 MB, sheet `Data` tidak ada, header salah, 0 atau > 5.000 baris) mengembalikan `422` dengan `message: "File import tidak valid"` dan `errors.file`.

**GET /domba/import/{job_id}/status**
```json
{ "success": true, "data": { "job_id": "abc-123", "status": "completed", "total_baris": 2000, "berhasil": 1985, "gagal": 15, "baris_diproses": 2000, "detail_gagal_url": "/domba/import/abc-123/errors" } }
```

**GET /domba/import/{job_id}/errors**
```json
{ "success": true, "data": { "job_id": "abc-123", "gagal": 15, "errors": [{ "baris": 5, "tag_id": "RA-1", "kolom": "jenis_kelamin", "alasan": "jenis_kelamin harus jantan atau betina" }] } }
```
> Maksimal 1.000 item error pertama disimpan; bila terpotong, item ke-1.000 berisi ringkasan jumlah total error.

---

## 4. Modul 2 — Pedigree Viewer  *(pengganti Bagian 4 di `docs/kontrak-api-smart-breeding.md`)*

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/domba/{id}/pedigree` | Admin, Peternak | Pohon silsilah satu individu (`{id}` wajib angka; selain itu 404) |

**Query params**

| Param | Nilai | Default | Keterangan |
|---|---|---|---|
| `arah` | `leluhur` \| `keturunan` | `leluhur` | di luar enum → 422 |
| `kedalaman` | integer 1–6 | `4` | di luar rentang / bukan integer → 422. Dibatasi karena traversal rekursif mahal |

**Semua status domba** (termasuk `pending` dan `non_aktif`) boleh menjadi akar dan simpul. Simpul `pending` bisa membawa
tetua yang belum diverifikasi admin dan `tag_id` null — client wajib menampilkan `status_verifikasi`.

**Field simpul** (sama untuk kedua arah): `id, tag_id, nama, jenis_kelamin, tanggal_lahir, ras, status, status_verifikasi, kelengkapan_data, terpotong`
- `arah=leluhur` menambah `sire` dan `dam` (objek simpul, atau `null`).
- `arah=keturunan` menambah `anak` (array simpul, `[]` bila tidak ada).

**`kelengkapan_data`** — per simpul, dihitung dari kolom `sire_id`/`dam_id`/`is_foundation_stock` simpul itu sendiri (bukan agregat pohon):

| Nilai | Arti |
|---|---|
| `lengkap` | sire dan dam keduanya tercatat |
| `sebagian` | hanya salah satu tercatat |
| `foundation` | keduanya NULL **secara disengaja** (`is_foundation_stock = true`, ternak dari luar) |
| `tidak_diketahui` | keduanya NULL tanpa flag foundation = data silsilah hilang |

**`terpotong`** — per simpul: `true` bila simpul itu masih punya tetua (leluhur) / anak (keturunan) yang **tidak ikut ditampilkan**,
karena batas `kedalaman` atau batas jumlah simpul. `sire: null` / `anak: []` **hanya** berarti "tidak ada" bila `terpotong = false`.

**Pedigree collapse:** individu yang sama muncul di setiap cabang yang memuatnya (mis. kakek yang sama lewat jalur ayah dan ibu).

**`meta`:** `arah`, `kedalaman`, `jumlah_simpul` (dihitung per kemunculan), `batas_simpul` (500), `terpotong` (true bila ada simpul terpotong).
Batas simpul berlaku untuk kedua arah, tetapi praktis hanya kena pada `keturunan`; simpul diisi per level (level dangkal utuh lebih dulu).

```json
// GET /domba/501/pedigree?arah=leluhur&kedalaman=2
{
  "success": true,
  "data": {
    "id": 501, "tag_id": "D-2001", "nama": null, "jenis_kelamin": "betina", "tanggal_lahir": "2026-01-10",
    "ras": "Dorper", "status": "aktif", "status_verifikasi": "terverifikasi",
    "kelengkapan_data": "lengkap", "terpotong": false,
    "sire": { "id": 12, "tag_id": "...", "...": "...", "kelengkapan_data": "lengkap", "terpotong": false,
              "sire": { "id": 3, "kelengkapan_data": "foundation", "terpotong": false, "sire": null, "dam": null, "...": "..." },
              "dam":  { "id": 4, "kelengkapan_data": "tidak_diketahui", "terpotong": false, "sire": null, "dam": null, "...": "..." } },
    "dam":  { "id": 34, "kelengkapan_data": "lengkap", "terpotong": true, "sire": null, "dam": null, "...": "..." }
  },
  "meta": { "arah": "leluhur", "kedalaman": 2, "jumlah_simpul": 5, "batas_simpul": 500, "terpotong": true }
}
```
```json
// GET /domba/12/pedigree?arah=keturunan&kedalaman=1
{
  "success": true,
  "data": { "id": 12, "...": "...", "kelengkapan_data": "lengkap", "terpotong": false,
            "anak": [ { "id": 501, "...": "...", "terpotong": true, "anak": [] } ] },
  "meta": { "arah": "keturunan", "kedalaman": 1, "jumlah_simpul": 2, "batas_simpul": 500, "terpotong": true }
}
```

| Kode | Kondisi |
|---|---|
| 200 | sukses |
| 401 | tanpa/tidak valid token |
| 404 | domba tidak ada, atau `{id}` bukan angka murni |
| 422 | `arah` / `kedalaman` tidak valid |

> Implementasi: raw SQL recursive CTE terparameterisasi hanya di `app/Queries/PedigreeQuery.php`; pohon dirakit di PHP (`app/Support/PedigreeTreeBuilder.php`).
> Catatan keamanan di dokumen `desain-basis-data-keamanan-smart-breeding.md` Bagian 2 & 6.

---

## 5. Modul 3 — Pencatatan Performa

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/performa?domba_id=` | Admin, Peternak | Riwayat performa satu individu |
| POST | `/performa` | Admin, Peternak | Tambah entri performa (append-only) |

**POST /performa**
```json
// Request — client_uuid wajib untuk idempotency saat retry offline-sync
{ "client_uuid": "f3a1...", "domba_id": 501, "tanggal_catat": "2026-09-20", "berat": 24.5, "bcs_score": 3.5, "catatan_kesehatan": "..." }
// Response 201, atau 200 jika client_uuid sudah pernah diterima sebelumnya (bukan dianggap error, dianggap sukses idempoten)
{ "success": true, "data": { "id": 9001, ... } }
```
> `bcs_score` murni informasional — tidak ikut dihitung sebagai trait di Skor Performa Mode 3 (Bagian 7).

# Kontrak API — Modul 3 Performa (Pembaruan)

Berlaku untuk semua role terautentikasi (`auth:sanctum`). Tabel **append-only**: tidak ada endpoint ubah/hapus;
koreksi data dikirim sebagai entri baru.

## POST /api/v1/performa

| Field | Tipe | Wajib | Aturan |
|---|---|---|---|
| `client_uuid` | string (UUID) | ya | dibuat klien, dipakai untuk idempotency; huruf besar/kecil dianggap sama |
| `domba_id` | integer | ya | harus ada; domba **terverifikasi** dan **tidak non_aktif** |
| `tanggal_catat` | string `YYYY-MM-DD` | ya | tidak sebelum `tanggal_lahir`; maksimal besok (toleransi zona waktu) |
| `berat` | number (kg, maks. 2 desimal) | salah satu dari tiga | 0,5–200 |
| `bcs_score` | number (maks. 1 desimal) | salah satu dari tiga | 1–5 |
| `catatan_kesehatan` | string | salah satu dari tiga | maks. 2000 karakter |

`dicatat_oleh` diambil dari token, **bukan** dari body.

| Status | Kondisi |
|---|---|
| 201 | entri baru tersimpan |
| 200 | `client_uuid` sudah pernah diterima **dengan isi yang sama** → entri lama dikembalikan (aman untuk retry sync) |
| 422 | validasi gagal; domba pending/non_aktif; tanggal sebelum lahir; `client_uuid` sama tetapi isi **berbeda** |
| 401 | tanpa/tidak valid token |

Response `data`: `id, client_uuid, domba_id, tanggal_catat, berat, bcs_score, catatan_kesehatan, dicatat_oleh, created_at`.

## GET /api/v1/performa?domba_id={id}&limit={1-100}&cursor={opaque}

`domba_id` wajib. Urutan: `tanggal_catat` terbaru dulu, lalu `id` terbaru. `meta.next_cursor` dan `meta.has_more` seperti endpoint lain.
Bila satu domba punya lebih dari satu entri pada tanggal yang sama (koreksi), perhitungan skor memakai entri dengan `id` terbesar.

---

## 6. Modul 4 — Riwayat Perkawinan

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/perkawinan` | Admin, Peternak | Daftar record perkawinan |
| POST | `/perkawinan` | Admin, Peternak | Deklarasi perkawinan baru |
| POST | `/perkawinan/{id}/laporkan-kelahiran` | Admin, Peternak | Lapor kelahiran (multi-anak) |

**POST /perkawinan**
```json
{ "sire_id": 12, "dam_id": 34, "tanggal_kawin": "2026-06-01", "blok_kandang": "Kandang A" }
```

**POST /perkawinan/{id}/laporkan-kelahiran**
```json
// Request — array anak, mendukung kembar/triplet; bobot_lahir per anak otomatis jadi entri pertama PerformaDomba
{
  "tanggal_kelahiran": "2026-11-05",
  "kondisi_induk": "sehat",
  "anak": [
    { "jenis_kelamin": "jantan", "kondisi": "hidup", "bobot_lahir": 3.2 },
    { "jenis_kelamin": "betina", "kondisi": "hidup", "bobot_lahir": 2.9 },
    { "jenis_kelamin": "jantan", "kondisi": "mati", "bobot_lahir": null }
  ]
}
// Response 201 — seluruh insert dibungkus DB::transaction(), all-or-nothing
{
  "success": true,
  "data": { "anak_tercatat": [ { "id": 601, "status_verifikasi": "pending" }, { "id": 602, "status_verifikasi": "pending" } ] }
}
```
> Anak dengan `kondisi: mati` tetap dicatat untuk keakuratan `jumlah_anak_per_kelahiran`, tapi tidak masuk populasi aktif (`status = non_aktif` otomatis).

## 6. Modul 4 — Riwayat Perkawinan  *(pengganti Bagian 6 di `docs/kontrak-api-smart-breeding.md`)*

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/perkawinan` | Admin, Peternak | Daftar record perkawinan (cursor pagination, `id ASC`) |
| POST | `/perkawinan` | Admin, Peternak | Deklarasi perkawinan baru |
| POST | `/perkawinan/{id}/laporkan-kelahiran` | Admin, Peternak | Lapor kelahiran (multi-anak), sekali per record |

`{id}` wajib angka murni; selain itu atau tidak ada → 404. Tidak ada endpoint ubah/hapus: record perkawinan tidak bisa dihapus, dan laporan kelahiran **tidak bisa dikoreksi lewat API** (lihat Keterbatasan).

### GET /perkawinan
Query: `cursor`, `limit` (1–100, default 20), `sire_id`, `dam_id`, `sudah_melahirkan` (`true|false|1|0`). Parameter tidak valid → 422.
Item: `id, sire_id, dam_id, blok_kandang, tanggal_kawin, tanggal_kelahiran, kondisi_induk, dilaporkan_oleh, created_at, updated_at`.

### POST /perkawinan
```json
{ "sire_id": 12, "dam_id": 34, "tanggal_kawin": "2026-06-01", "blok_kandang": "Blok 2" }
```
| Field | Aturan |
|---|---|
| `sire_id` | wajib, ada, individu **jantan**, terverifikasi, **tidak non_aktif** |
| `dam_id` | wajib, ada, individu **betina**, terverifikasi, **tidak non_aktif** |
| `tanggal_kawin` | wajib `YYYY-MM-DD`, maksimal besok (toleransi zona waktu), tidak sebelum tanggal lahir kedua tetua (bila diketahui) |
| `blok_kandang` | opsional, maks. 100 |

`tanggal_kelahiran`, `kondisi_induk`, `dilaporkan_oleh` **tidak diterima** (diabaikan). `dilaporkan_oleh` baru terisi saat kelahiran dilaporkan; pembuat deklarasi tercatat di audit log (`create`).
Perkawinan berulang pada tanggal berbeda sah. Deklarasi dengan `sire_id`+`dam_id`+`tanggal_kawin` yang sama persis → 409.

| Status | Kondisi |
|---|---|
| 201 | tersimpan; `data` = item seperti di GET |
| 401 | tanpa/tidak valid token |
| 409 | perkawinan identik sudah tercatat ("Perkawinan yang sama sudah tercatat") |
| 422 | validasi gagal (termasuk jenis kelamin salah, tetua pending/non_aktif, tanggal tidak wajar) |

### POST /perkawinan/{id}/laporkan-kelahiran
```json
{
  "tanggal_kelahiran": "2026-11-05",
  "kondisi_induk": "baik",
  "anak": [
    { "jenis_kelamin": "jantan", "kondisi": "hidup", "bobot_lahir": 3.2 },
    { "jenis_kelamin": "betina", "kondisi": "hidup", "bobot_lahir": 2.9, "tag_id": "LHR-002" },
    { "jenis_kelamin": "jantan", "kondisi": "mati",  "bobot_lahir": null }
  ]
}
```
| Field | Aturan |
|---|---|
| `tanggal_kelahiran` | wajib `YYYY-MM-DD`, tidak sebelum `tanggal_kawin`, maksimal besok. **Tidak ada** jendela masa bunting |
| `kondisi_induk` | wajib: `baik` \| `cukup` \| `lemah` |
| `anak` | wajib, 1–8 item (batas 8 = asumsi tim) |
| `anak[].jenis_kelamin` | wajib: `jantan` \| `betina` |
| `anak[].kondisi` | wajib: `hidup` \| `mati` |
| `anak[].bobot_lahir` | opsional, kg, 0,5–10, maks. 2 desimal (asumsi tim) |
| `anak[].tag_id` | opsional, maks. 50, tidak boleh kembar dalam payload (tak peka huruf besar/kecil); **dilarang** untuk anak `mati` |

Atribut lain (`sire_id`, `dam_id`, `status`, `status_verifikasi`, `sumber_entri`, `riwayat_perkawinan_id`, `dicatat_oleh`, `dilaporkan_oleh`) **tidak diterima dari request**.

**Semua dalam satu transaksi (all-or-nothing)** dengan baris perkawinan dikunci. Efeknya:
- baris perkawinan: `tanggal_kelahiran`, `kondisi_induk`, `dilaporkan_oleh` (dari token) terisi;
- satu baris `domba` per anak (hidup **dan** mati): `sire_id`/`dam_id`/`riwayat_perkawinan_id` dari perkawinan, `sumber_entri = kelahiran_tercatat`, `tanggal_lahir = tanggal_kelahiran`, `kandang` = kandang induk, `ras` = ras tetua bila sama, `Cross` bila keduanya terisi dan berbeda, kosong bila salah satu tidak diketahui;
- anak **hidup**: `status = aktif`, `status_verifikasi = pending`, `tag_id` NULL kecuali dikirim — admin melengkapi `tag_id` lewat `POST /domba/{id}/verify`;
- anak **mati**: `status = non_aktif`, `status_verifikasi = terverifikasi` (tidak masuk antrean verifikasi), tetap dihitung dalam jumlah anak per kelahiran (Modul 7);
- satu entri `performa_domba` per anak yang `bobot_lahir`-nya ada (`tanggal_catat` = tanggal lahir, `client_uuid` NULL, `dicatat_oleh` dari token);
- audit log `laporkan_kelahiran` (sukses di dalam transaksi; kegagalan karena `tag_id` bentrok dicatat dengan `result = failed`).

```json
// Response 201 — urutan sama dengan array `anak` di request
{ "success": true, "data": { "anak_tercatat": [
  { "id": 601, "tag_id": null,       "jenis_kelamin": "jantan", "kondisi": "hidup", "status": "aktif",     "status_verifikasi": "pending",       "bobot_lahir": 3.2 },
  { "id": 602, "tag_id": "LHR-002",  "jenis_kelamin": "betina", "kondisi": "hidup", "status": "aktif",     "status_verifikasi": "pending",       "bobot_lahir": 2.9 },
  { "id": 603, "tag_id": null,       "jenis_kelamin": "jantan", "kondisi": "mati",  "status": "non_aktif", "status_verifikasi": "terverifikasi", "bobot_lahir": null }
] } }
```
```json
// Response 409 — tag_id bentrok dengan domba lain; SELURUH laporan dibatalkan, tidak ada yang tersimpan
{ "success": false, "message": "tag_id sudah digunakan", "errors": { "anak.2.tag_id": ["tag_id sudah digunakan"] } }
```

| Status | Kondisi |
|---|---|
| 201 | seluruh anak tersimpan |
| 401 | tanpa/tidak valid token |
| 404 | perkawinan tidak ada atau `{id}` bukan angka murni |
| 409 | kelahiran sudah dilaporkan ("Kelahiran sudah dilaporkan"), atau `tag_id` anak bentrok (rollback total) |
| 422 | validasi gagal; `tanggal_kelahiran` sebelum `tanggal_kawin`; `tag_id` kembar dalam payload / pada anak mati |

> Dampak ke Modul 7: laporan kelahiran **tidak** memicu recompute (anak baru pending/mati bukan kandidat). Rata-rata jumlah anak induk/pejantan berubah pada recompute skor performa terjadwal berikutnya (harian 02:00 WIB).
> Keterbatasan: laporan hanya bisa dikirim sekali per perkawinan dan belum ada endpoint koreksi; pengiriman ulang setelah sukses (mis. respons hilang di jaringan) dijawab 409, bukan replay.

Tambahan untuk Bagian 11 (Referensi Error):

| `message` | Kode | Konteks |
|---|---|---|
| "Kelahiran sudah dilaporkan" | 409 | Laporan kelahiran kedua pada perkawinan yang sama |
| "Perkawinan yang sama sudah tercatat" | 409 | Deklarasi identik (sire, dam, tanggal_kawin) |
| "tag_id sudah digunakan" | 409 | (sudah ada) kini juga untuk `anak[].tag_id` pada laporan kelahiran |
| "Data bertabrakan dengan data yang sudah ada" | 409 | Pelanggaran unique lain yang tidak ditangani spesifik |

---

## 7. Modul 7 — Kekerabatan & Rekomendasi

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/kekerabatan/check` | Admin, Peternak | Mode 1 — cek pasangan spesifik |
| GET | `/kekerabatan/recommend/{domba_id}` | Admin, Peternak | Mode 2 & 3 — rekomendasi ranking |

**GET /kekerabatan/check?domba_a=12&domba_b=34**
> Urutan `domba_a`/`domba_b` bebas (server menormalisasi berdasarkan jenis kelamin). Jika pasangan belum ada di cache (mis. salah satu bukan breeding stock aktif), server menghitung langsung untuk pasangan itu saja.
```json
{
  "success": true,
  "data": { "nilai_f": 0.0625, "label_risiko": "waspada", "tingkat_kepercayaan_data": "sedang" }
}
```

**GET /kekerabatan/recommend/{domba_id}?mode=gabungan&profil=seimbang&cursor=&limit=20**
- `mode`: `kekerabatan` (Mode 2, urut F saja) atau `gabungan` (Mode 3, indeks gabungan)
- `profil` (hanya jika `mode=gabungan`): `konservatif` / `seimbang` / `fokus_mutu`
```json
{
  "success": true,
  "data": [
    { "domba_id": 34, "tag_id": "D-1998", "nilai_f": 0.0, "skor_performa": 0.82, "status_data_performa": "cukup", "indeks_gabungan": 0.91, "label_risiko": "aman" }
  ],
  "meta": { "next_cursor": "...", "has_more": true }
}
```

## 7. Modul 7 — Kekerabatan & Rekomendasi  *(pengganti Bagian 7 di `docs/kontrak-api-smart-breeding.md`)*

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/kekerabatan/check?domba_a=&domba_b=` | Admin, Peternak | Mode 1 — cek pasangan spesifik |
| GET | `/kekerabatan/recommend/{domba_id}` | Admin, Peternak | Mode 2 & 3 — rekomendasi ranking (`{domba_id}` wajib angka; selain itu 404) |

Semua nilai F adalah F **anak hipotetik** dari pasangan jantan × betina. Label (dibandingkan pada F yang sudah dibulatkan 5 desimal):
`aman` F < 0,03125 · `waspada` 0,03125 ≤ F ≤ 0,0625 · `berisiko` F > 0,0625.
Setiap response sukses membawa `meta.batasan` (daftar kalimat yang **wajib ditampilkan** klien).

### GET /kekerabatan/check
| Param | Aturan |
|---|---|
| `domba_a`, `domba_b` | wajib, integer ≥ 1, ada di tabel `domba`, **berbeda**. Urutan bebas (server menormalisasi menurut jenis kelamin) |

Kedua individu harus berjenis kelamin berbeda dan **terverifikasi** (pending → 422). Status `aktif`/`non_aktif` boleh.
Pasangan di cache → baca cache; selain itu dihitung langsung untuk pasangan itu saja (`meta.sumber`: `cache` | `hitung_langsung`).

```json
{ "success": true,
  "data": { "nilai_f": 0.0625, "label_risiko": "waspada", "tingkat_kepercayaan_data": "sedang" },
  "meta": { "sumber": "cache", "batasan": ["..."] } }
```
`tingkat_kepercayaan_data` = nilai yang **lebih rendah** dari kedua individu. Per individu: pecahan slot leluhur yang diketahui pada 3 generasi (14 slot);
`tinggi` ≥ 0,9 · `sedang` ≥ 0,5 · `rendah` selain itu. `is_foundation_stock` dihitung lengkap (F=0, bukan "tidak cukup data"); NULL tanpa flag = slot tidak diketahui.
Individu dengan siklus pada silsilah (data buruk) dianggap tanpa tetua, kepercayaan `rendah`.

### GET /kekerabatan/recommend/{domba_id}
| Param | Nilai | Default | Keterangan |
|---|---|---|---|
| `mode` | `kekerabatan` \| `gabungan` | `kekerabatan` | di luar enum → 422 |
| `profil` | `konservatif` \| `seimbang` \| `fokus_mutu` | `seimbang` | hanya dipakai bila `mode=gabungan`; di luar enum → 422 |
| `limit` | integer 1–100 | 20 | |
| `cursor` | opaque | — | **terikat mode+profil**; dipakai di mode lain → 422 |

Basis boleh individu apa saja yang terverifikasi (tidak harus breeding stock). Kandidat = lawan jenis berstatus `breeding_stock` terverifikasi.
Paginasi memakai **kursor keyset** (bukan `cursorPaginate()` bawaan); `meta.next_cursor`/`has_more` tetap sama seperti endpoint lain; kursor tetap opaque.

**Mode 2** — urut `nilai_f` naik, lalu `domba_id` naik. Item: `domba_id, tag_id, nilai_f, label_risiko, tingkat_kepercayaan_data`.

**Mode 3** — `indeks_gabungan = w1·(1 − F_normalized) + w2·skor_performa`, `F_normalized = min(F / 0,25, 1)`, `skor_performa` = rata-rata skor basis dan kandidat.
Profil (w1/w2): konservatif 0,7/0,3 · seimbang 0,5/0,5 · fokus_mutu 0,3/0,7.
Urutan: yang **berindeks** dulu (indeks turun, seri → F naik → id naik), baru yang **tanpa indeks** (F naik → id naik).
`indeks_gabungan` = `null` bila basis **atau** kandidat berstatus `tidak_cukup`; tidak pernah diisi 0 atau 0,5.

| Field tambahan Mode 3 | Arti |
|---|---|
| `skor_performa` | rata-rata skor basis & kandidat (0–1), `null` bila salah satu tidak cukup |
| `skor_basis`, `skor_kandidat` | skor masing-masing (0–1) atau `null` |
| `status_data_performa` / `status_data_basis` / `status_data_kandidat` | `cukup` \| `tidak_cukup` |
| `agregasi_tidak_langsung` | `true` bila skor salah satu pihak (pejantan) memakai sinyal tidak langsung (rata-rata jumlah anak) |
| `indeks_gabungan` | 0–1, 4 desimal, atau `null` |

```json
{ "success": true,
  "data": [ { "domba_id": 34, "tag_id": "D-1998", "nilai_f": 0.0, "label_risiko": "aman", "tingkat_kepercayaan_data": "tinggi",
              "skor_performa": 0.82, "skor_basis": 0.7, "skor_kandidat": 0.94, "status_data_performa": "cukup",
              "status_data_basis": "cukup", "status_data_kandidat": "cukup", "agregasi_tidak_langsung": false, "indeks_gabungan": 0.91 } ],
  "meta": { "next_cursor": "...", "has_more": true, "mode": "gabungan", "profil": "seimbang",
            "sumber": "cache", "total_kandidat": 731, "batasan": ["..."] } }
```

**Skor performa (per individu, breeding stock aktif terverifikasi).** Trait: berat sapih (entri berberat pada umur 90–120 hari, paling dekat hari ke-105;
seri/koreksi → `id` terbesar) dan rata-rata jumlah anak per kelahiran (induk = `langsung`; pejantan = `tidak_langsung`, bobot 0,5 dibanding 1).
Normalisasi = **persentil per jenis kelamin** di antara individu yang punya trait itu; kelompok < 10 individu → trait dianggap tidak tersedia.
`status_data = cukup` bila ≥ 1 trait tersedia (pejantan dengan hanya sinyal tidak langsung tetap `cukup`, ditandai `tidak_langsung`).

| Kode | Kondisi |
|---|---|
| 200 | sukses (daftar kosong bila tidak ada kandidat) |
| 401 | tanpa/tidak valid token |
| 404 | `{domba_id}` bukan angka murni atau domba tidak ada |
| 422 | parameter tidak valid; kursor tidak valid / milik mode lain; domba pending; pasangan sejenis (check) |

> Implementasi: `app/Support/KekerabatanCalculator.php` (murni PHP), `app/Services/{Kekerabatan,Rekomendasi,PerformaScore}Service.php`, `app/Queries/{KekerabatanCache,Reproduksi,SkorPerforma}Query.php`.
> Cache `kekerabatan_cache` hanya berisi jantan × betina breeding stock aktif terverifikasi; dipicu ulang lewat `RecomputeKekerabatanJob` (penuh/inkremental) dan `php artisan kekerabatan:recompute {--full|--domba=}`.

---

## 8. Modul 6 — Dashboard

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/dashboard/summary` | Admin, Peternak | Ringkasan populasi & status data |

```json
{
  "success": true,
  "data": {
    "total_domba": 1850, "breeding_stock_aktif": 980, "pending_verifikasi": 12,
    "kelengkapan_silsilah_persen": 64, "pasangan_berisiko_terdeteksi": 7
  }
}
```

---

## 9. Modul 8 — Manajemen Pengguna  *(pengganti Bagian 9 di `docs/kontrak-api-smart-breeding.md`)*

Semua endpoint **Admin saja** kecuali `POST /auth/change-password`. `{id}` wajib angka murni (selain itu / tidak ada → 404).
Tidak ada `DELETE`: akun hanya **dinonaktifkan** (`status = non_aktif`). Reaktivasi lewat `PUT status = aktif`.

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/users` | Admin | Daftar pengguna (cursor pagination, `id ASC`) |
| POST | `/users` | Admin | Buat akun (selalu `aktif`) |
| PUT | `/users/{id}` | Admin | Ubah nama, email, role, kandang_tugas, status |
| POST | `/users/{id}/reset-password` | Admin | Tetapkan password baru untuk akun LAIN |
| POST | `/auth/change-password` | Admin, Peternak | Ganti password akun sendiri |

### Item pengguna
`id, nama, email, role, kandang_tugas, status (aktif|non_aktif), jumlah_entri, rincian_entri, created_at`. Password/hash tidak pernah dikirim.
`rincian_entri` = `{performa, domba_dibuat, perkawinan, kelahiran_dilaporkan}`; `jumlah_entri` = jumlahnya (**nilai turunan**, bukan kolom).
Definisi (ASUMSI TIM): `performa` = entri performa manual (ber-`client_uuid`) milik pengguna; `domba_dibuat`/`perkawinan` = aksi `create` sukses di audit log;
`kelahiran_dilaporkan` = perkawinan yang kelahirannya dilaporkan pengguna. **Bukan metrik kinerja**: impor CSV, data simulasi, dan bobot lahir otomatis tidak terhitung;
bergantung pada retensi audit log.

### GET /users
Query: `cursor`, `limit` (1–100, default 20), `role` (`admin|peternak`), `status` (`aktif|non_aktif`), `search` (nama/email, `%`/`_` dianggap huruf biasa, maks. 100). Tidak valid → 422.

### POST /users
```json
{ "nama": "Budi", "email": "budi@x.test", "role": "peternak", "kandang_tugas": "Kandang A", "password": "Rahasia123" }
```
`nama` ≤150, `email` ≤150 (di-trim & huruf kecil, unik), `role` enum, `kandang_tugas` ≤255 opsional, `password` min. 8 karakter, ada huruf dan angka, maks. 72 **byte**.
`status` di payload diabaikan. Respons 201 = item pengguna.

### PUT /users/{id}
Hanya kolom yang diubah (`nama, email, role, kandang_tugas, status`). Field tak dikenal (termasuk `password`, `id`, `jumlah_entri`) dan payload kosong → 422;
**klien tidak boleh mengirim balik objek respons utuh**. Nilai yang sama dengan sekarang bukan perubahan (200, tanpa audit).
Perubahan role berlaku seketika (role dibaca dari DB tiap request). Menonaktifkan akun mencabut **semua** token akun itu.
Aturan: admin tidak boleh menonaktifkan/menurunkan role **dirinya sendiri** (422 pada `status`/`role`); perubahan yang meninggalkan nol admin aktif → 409.

### POST /users/{id}/reset-password
`{ "password": "Baru12345" }`. Tidak boleh untuk akun sendiri (422). Mencabut semua token akun target. Respons 200 `{ "message": ... }`.

### POST /auth/change-password
`{ "password_lama": "...", "password_baru": "..." }`. Password lama salah → 422 (`password_lama`); baru harus berbeda dari lama. Token lain dicabut, token yang dipakai tetap hidup.
Dibatasi 5 percobaan/menit (429).

### Akun non_aktif (berlaku ke Auth, Bagian 2)
- `POST /auth/login`: password benar tetapi akun nonaktif → **403 "Akun dinonaktifkan"**; password salah tetap 401 "Kredensial tidak valid".
- Token milik akun nonaktif di endpoint terautentikasi mana pun → **401 "Akun dinonaktifkan"** (klien: perlakukan sebagai sesi berakhir → logout).
- Respons `POST /auth/login` dan `GET /auth/me` **tidak berubah** (`id, nama, email, role, kandang_tugas`).

| Status | Kondisi |
|---|---|
| 200/201 | sukses |
| 401 | tanpa/tidak valid token; akun nonaktif |
| 403 | peternak di endpoint admin; login akun nonaktif |
| 404 | `{id}` bukan angka murni atau tidak ada |
| 409 | "Harus tersisa minimal satu admin aktif" |
| 422 | validasi gagal; email ganda; mengubah akun sendiri (status/role); reset password sendiri; payload kosong/field tak dikenal |
| 429 | batas laju (login, change-password) |

Tambahan Bagian 11 (Referensi Error): "Akun dinonaktifkan" (403 login / 401 token), "Harus tersisa minimal satu admin aktif" (409), "Email sudah digunakan." (422, `errors.email`).
Tambahan Bagian 2: endpoint `POST /auth/change-password` dan semantik 401/403 akun nonaktif di atas.

## 10. Audit Log (Bagian 16, dokumen keamanan)

| Method | Path | Role | Deskripsi |
|---|---|---|---|
| GET | `/audit-log` | **Admin saja** (read-only) | Daftar log aktivitas (cursor pagination, `id DESC`) |

**Query params (`GET /audit-log`):**
- `cursor` (opsional, string): cursor opaque dari `meta.next_cursor`.
- `limit` (opsional, integer `1–100`, default `20`): jumlah item per halaman.
- `tanggal_dari`, `tanggal_sampai` (opsional, format `YYYY-MM-DD`, inklusif zona waktu `Asia/Jakarta` / WIB, maksimal rentang 90 hari):
  - Tanpa keduanya → default 7 hari terakhir (hari ini dan 6 hari sebelumnya).
  - Hanya `tanggal_dari` → `tanggal_sampai` otomatis hari ini.
  - Hanya `tanggal_sampai` → `tanggal_dari` otomatis 6 hari sebelum `tanggal_sampai`.
  - `tanggal_dari > tanggal_sampai` atau rentang > 90 hari → `422`.
- `action` (opsional, string maks 50).
- `object_table` (opsional, string maks 50).
- `actor_user_id` (opsional, integer ≥ 1).
- `result` (opsional, `success` | `failed` | `denied`).

**Response `200 OK`:**
```json
{
  "success": true,
  "data": [
    {
      "id": 102,
      "timestamp": "2026-12-07T03:15:00+00:00",
      "event_type": "DATA_INSERT",
      "action": "create",
      "object_table": "domba",
      "object_id": 501,
      "result": "success",
      "status_code": 201,
      "actor_user_id": 1,
      "actor": { "id": 1, "nama": "Admin Utama", "email": "admin@smartbreeding.test" },
      "route": "api/v1/domba",
      "method": "POST",
      "ip_address": "127.0.0.1",
      "request_id": null,
      "detail": { "changed_fields": ["tag_id", "nama"] }
    }
  ],
  "meta": {
    "next_cursor": "eyJpZCI6ODIsIl9wb2ludHNUb05leHRJdGVtcyI6dHJ1ZX0",
    "has_more": true,
    "tanggal_dari": "2026-12-01",
    "tanggal_sampai": "2026-12-07"
  }
}
```
> `actor` bernilai `null` untuk aksi sistem otomatis (`actor_user_id: null`) atau login gagal tanpa akun terkait. Endpoint ini bersifat read-only (`POST`/`PUT`/`DELETE` mengembalikan `405`).

---

## 11. Referensi Error Umum

| `message` | Kode | Konteks |
|---|---|---|
| "Kredensial tidak valid" | 401 | Login gagal |
| "tag_id sudah digunakan" | 409 | Duplikasi saat tambah/verifikasi domba |
| "Anda tidak memiliki akses untuk aksi ini" | 403 | Role tidak sesuai |
| "Field wajib diisi: {field}" | 422 | Validasi |
| "Terlalu banyak percobaan, coba lagi nanti" | 429 | Rate limit login |
| "Tidak terautentikasi" | 401 | Tanpa token, token tidak valid, atau **token kedaluwarsa** |
| "Akun dinonaktifkan" | 403 / 401 | 403 saat login (password benar, akun nonaktif); 401 bila token milik akun nonaktif dipakai |
| "File import tidak valid" | 422 | File unggahan `/domba/import` gagal validasi format, arsip, sheet, header, atau jumlah baris |

---

## Hal yang Masih Terbuka (Spesifik Kontrak API)

- Sliding expiry / refresh token ditunda; ditinjau ulang bila login ulang tiap 7/30 hari terbukti mengganggu pengguna.
- Endpoint untuk mengelola preset bobot Mode 3 (jika nanti perlu dibuat dinamis oleh admin, bukan 3 preset tetap) belum masuk scope
