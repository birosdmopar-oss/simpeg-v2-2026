# DB Validator Review: DBV-040, indeks Histori Approval & Status Layanan (Q3 optimasi, CR-331)

**Key review:** `DBV-040` (kode terkait `CR-331`).
**Branch:** `perf/dbv-040-indeks-histori-layanan` dari `main` 9ced1b26.

**Alur `[CR]+[DBV]`:**
1. PR ke `main`.
2. DB Validator (WS-2) me-review dan memberi approve.
3. Reviewer CR me-merge dengan izin Horii.

**Status:** ✅ APPROVE WS-2 @`1a3bf6f9` (20-12-2026): Q1–Q6 setuju, catatan non-blok C-1..C-3 (§9). Di `main` @`1a3bf6f9`
(20-12-2026, PR #51). EXPLAIN ANALYZE di salinan data volume nyata dijalankan reviewer 20-12-2026 (§3).

**Penulis:** coder Handling Case, 20-12-2026.

**Dasar:**
- perintah Horii 20-12-2026 "Jalankan Q3 optimasi";
- brief `2012_brief_q3_optimasi.md` §1;
- pemetaan Langkah 0 `2012_dbv040_langkah0_pemetaan.md`;
- hasil ukur reviewer `2012_dbv040_explain_hasil.md`.

**Label sumber:**
- **[K]**: perilaku kode/DDL yang sudah ada.
- **[V2]**: keputusan v2 di PR ini.
- **[I]**: inferensi coder; perlu konfirmasi DB Validator.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Migration | `2026-12-20-100000_AlterIndeksOptimasiDbv040.php` (`AlterIndeksOptimasiDbv040`) |
| Indeks baru | 8 × `(notif_date)` Histori Approval + 1 × `riwayat_cuti (created_at, id_riwayat_cuti)` Status Layanan |
| Indeks dilepas | `disiplin_ticket.idx_dticket_sender_diubah`, `idx_dticket_kategori_diubah` (DBV-039, tidak terpakai) |
| Kode | CR-331: Status Layanan ditulis ulang top-N per cabang agar indeks `created_at` terpakai (hasil identik) |
| Kolom / FK / CHECK | tidak berubah |

## 1. Keadaan sekarang [K]

**Histori Approval** (`Libraries/Notifikasi/Pusat/HistoriApproval.php`, `sumberTabel`):
- Per sumber jalan 1 `COUNT(*)` (selalu) dan 1 `SELECT … ORDER BY notif_date DESC, pk DESC LIMIT 20` (bila COUNT > 0).
- Saringan: `show_ua_{biro|upt|deputi} = 1`, `notif_date >= awal AND notif_date < akhir` (sargable, CR-312), dan `status != '10'`.
  Role 3 ditambah `nip IN (SELECT nip FROM pegawai_mutasi_jabatan WHERE id_satker|id_unit = ?)`.
- Role 1 membaca 16 tabel, role 3 membaca 15 (tanpa `riwayat_ak`).
- Tidak ada indeks yang diawali `notif_date`. Indeks `show_notif*` dan `nip_status_rated_notif_date` yang ada berawalan kolom
  lain, sehingga setiap COUNT memindai seluruh tabel.

**Status Layanan** (`Libraries/Layanan/LayananDashboardService.php`, `status`/`ekspor`):
- `SELECT u.*, COUNT(*) OVER () … FROM (UNION ALL cuti/tb/ib/pmk) u ORDER BY created_at DESC, jenis, id DESC LIMIT/OFFSET` (CR-321).
- Window count dan ORDER BY di luar UNION memaksa seluruh baris dimaterialisasi dan di-filesort.

**Halo:** DBV-039 memasang `idx_dticket_sender_diubah (sender, updated_at)` dan `idx_dticket_kategori_diubah (id_question_category,
updated_at)` untuk rencana urut daftar tiket per `updated_at`. Daftar tiket akhirnya tetap diurut `lm.created_at`
(`TiketService.php:178-179`).

Pemeriksaan semua kueri `disiplin_ticket` di `app/` (TiketService, RingkasanTiket, EksporTiketService, KategoriService,
PetugasService) menunjukkan tidak ada yang menyaring atau mengurutkan `updated_at`; kolom itu hanya ditulis.

## 2. Perubahan skema [V2]

```sql
ALTER TABLE `absen_ijin`             ADD INDEX `idx_absen_ijin_notif` (`notif_date`);
ALTER TABLE `riwayat_mutasi_jabatan` ADD INDEX `idx_rmj_notif`        (`notif_date`);
ALTER TABLE `riwayat_kp`             ADD INDEX `idx_rkp_notif`        (`notif_date`);
ALTER TABLE `riwayat_pendidikan`     ADD INDEX `idx_rpend_notif`      (`notif_date`);
ALTER TABLE `riwayat_diklat`         ADD INDEX `idx_rdiklat_notif`    (`notif_date`);
ALTER TABLE `riwayat_kgb`            ADD INDEX `idx_rkgb_notif`       (`notif_date`);
ALTER TABLE `riwayat_seminar`        ADD INDEX `idx_rseminar_notif`   (`notif_date`);
ALTER TABLE `riwayat_skp`            ADD INDEX `idx_rskp_notif`       (`notif_date`);
ALTER TABLE `riwayat_cuti`           ADD INDEX `idx_rcuti_dibuat_id`  (`created_at`, `id_riwayat_cuti`);
-- sesudah semua ADD:
ALTER TABLE `disiplin_ticket` DROP INDEX `idx_dticket_sender_diubah`;
ALTER TABLE `disiplin_ticket` DROP INDEX `idx_dticket_kategori_diubah`;
```

- Prefiks tabel dari koneksi (`prefixTable`), identifier di-escape (`escapeIdentifiers`); pola DBV-039.
- Satu indeks `(notif_date)` per tabel melayani role 1 dan 3 sekaligus. Rentang bulan dipotong lewat indeks, dan
  `ORDER BY notif_date DESC, pk DESC` terlayani tanpa filesort karena PK ikut di indeks sekunder InnoDB [K].
  Alternatif `(show_ua_x, notif_date)` butuh 3 indeks per tabel; tidak diambil (D1-alt, putusan reviewer: tidak perlu).
- Indeks `show_notif*` lama tidak disentuh: dipakai lonceng (`SumberShowNotif`).
- `riwayat_cuti (created_at, id_riwayat_cuti)` hanya berguna bersama tulis ulang CR-331 (§3).
- FK `disiplin_ticket` tidak bergantung pada indeks yang dilepas: kategori punya `fk_id_question_category_i_qc`, dan `sender`
  tercakup `idx_dticket_sender_status (sender, status)` [K].

**Tanpa indeks [V2]:**
- `pegawai_hist` (8 baris di volume nyata);
- tabel histori < ±6 ribu baris (keluarga, alamat, tanda_jasa, organisasi, ak, kariskarsu, karpeg);
- `riwayat_tb`, `riwayat_ib`, `riwayat_pmk_req` (≤ 160 baris).

**CR-331 (kode, hasil identik):**
- Halaman Status Layanan = per cabang `ORDER BY created_at DESC, pk DESC LIMIT offset + per_page`, lalu diurut ulang di luar dengan
  `ORDER BY created_at DESC, jenis ASC, id DESC LIMIT per_page OFFSET offset`. Di dalam satu jenis urutan luar sama dengan
  urutan cabang, jadi top-(offset + per_page) per cabang sudah memuat semua baris halaman itu. NULL `created_at` paling akhir di
  kedua tingkat [K MySQL/MariaDB].
- Total = jumlah `COUNT(*)` per cabang, satu kueri (`SELECT (SELECT COUNT(*) …) + … AS n`).
- Ekspor: maks+1 teratas per cabang, lalu urut ulang (ambang maks tidak berubah).

## 3. EXPLAIN sebelum/sesudah — data volume nyata

Diukur reviewer 20-12-2026 di salinan data volume nyata (data s.d. 2024/2025), cache hangat (run ke-2). Nilai contoh: bulan
2023-11 (terpadat `absen_ijin`, 6.160 baris), satker terpadat (389 pegawai). Indeks dipasang sementara lalu di-DROP lagi.

**Ukuran tabel:**

| Tabel | Baris |
|---|---|
| `absen_ijin` | ±300 rb (85,6 MB) |
| `riwayat_diklat` | 25 rb |
| `riwayat_cuti` | 21,5 rb |
| `riwayat_mutasi_jabatan` | 19,7 rb |
| `riwayat_kp` | 19,2 rb |
| `riwayat_pendidikan` | 18,4 rb |
| `riwayat_kgb` | 16,9 rb |
| `riwayat_seminar` | 15 rb |
| `riwayat_skp` | 14,5 rb |
| tabel histori lain | < 6 rb |
| `pegawai_hist` | 8 |
| `disiplin_ticket` | 0 |

**Histori Approval (ms, COUNT / SELECT):**

| Tabel | Role | Sebelum | Sesudah | Rencana sesudah |
|---|---|---|---|---|
| `absen_ijin` | 1 | 126,4 / 238,2 | 11,9 / 1,3 | Index range scan `idx_absen_ijin_notif` |
| `absen_ijin` | 3 | 110,0 / 113,2 | 28,4 / 17,3 | Index range scan `idx_absen_ijin_notif` |
| `riwayat_mutasi_jabatan` | 1 | 13,4 / 20,0 | 0,020 / 0,019 | Index range scan `idx_rmj_notif` |
| `riwayat_mutasi_jabatan` | 3 | 4,9 / 4,6 | 0,020 / 0,021 | Index range scan `idx_rmj_notif` |
| `riwayat_kp` | 1 | 7,0 / 13,7 | 0,024 / 0,024 | Index range scan `idx_rkp_notif` |
| `riwayat_kp` | 3 | 3,9 / 4,9 | 0,018 / 0,020 | Index range scan `idx_rkp_notif` |
| `riwayat_pendidikan` | 1 | 6,8 / 16,7 | 0,15 / 0,36 | Index range scan `idx_rpend_notif` |
| `riwayat_pendidikan` | 3 | 3,0 / 3,4 | 0,52 / 0,40 | Index range scan `idx_rpend_notif` |
| `riwayat_diklat` | 1 | 9,0 / 17,7 | belum diukur (indeks belum dipasang) | Table scan |
| `riwayat_kgb` | 1 | ? / 15,8 | belum diukur | Table scan |
| `riwayat_seminar` | 1 | 5,2 / 12,3 | belum diukur | Table scan |
| `riwayat_skp` | 1 | 7,3 / 14,2 | belum diukur | Table scan |

- Total Histori per permintaan: role 1 **545,2 → 112,7 ms**; role 3 **317,7 → 115,9 ms**. Role 1 dengan cache dingin sebelum:
  1.047,8 ms.
- `riwayat_diklat`, `riwayat_kgb`, `riwayat_seminar`, `riwayat_skp` (14,5–25 rb baris, masih table scan 15–25 ms per
  COUNT+SELECT role 1) **diturunkan dari pola yang sama**, bukan diukur satu per satu (putusan reviewer). Bentuk kueri dan
  distribusi `notif_date` setara dengan tabel yang terbukti [I]. Ukur ulang saat gladi.
- Role 3 pada tabel kecil memilih jalur `nip IN pmj` → indeks FK `nip`. Di sana indeks `notif_date` tidak dibutuhkan.

**Status Layanan (ms):**

| Kueri | Sebelum | Sesudah indeks |
|---|---|---|
| C1 kueri lama (CR-321), role 1 | 40,6 | 32,7 (hampir tidak terbantu) |
| C1 role 3 | 13,2 | 13,6 |
| **C2 tulis ulang CR-331, role 1** | 20,7 | **0,3** (Covering index scan `idx_rcuti_dibuat_id`) |
| C2 role 3 | 13,8 | 9,4 |
| C2 total (jumlah COUNT per cabang) | 0,0 | 0,0 |

→ Indeks `riwayat_cuti (created_at, id)` hanya bermakna bersama CR-331; tanpa tulis ulang tidak dipasang.

## 4. Dampak tulis, ukuran, dan risiko kunci [I]

- Satu entri indeks tambahan per INSERT di sembilan tabel, dan per UPDATE `notif_date` / `created_at` (jarang; `notif_date` diisi
  saat pengajuan/proses).
- `absen_ijin` adalah tabel tulis terbesar (konket harian): +1 indeks satu kolom DATETIME, ukuran kecil dibanding 85,6 MB data.
- `disiplin_ticket` −2 indeks → tulis tiket sedikit lebih ringan.
- **Lama ALTER ADD INDEX di volume nyata:**

  | Tabel | Lama |
  |---|---|
  | `riwayat_mutasi_jabatan` | 196 ms |
  | `riwayat_kp` | 171 ms |
  | `riwayat_pendidikan` | 158 ms |
  | `absen_ijin` | 464 ms (terlama) |
  | `pegawai_hist` | 159 ms (tidak dipasang) |
  | `riwayat_cuti` | 186 ms |

  Empat tabel turunan (14,5–25 rb baris) diperkirakan setara 150–200 ms [I].
- `ADD INDEX` InnoDB online (ALGORITHM INPLACE, MySQL 8.0 / MariaDB 10.4): tulis tetap berjalan; hanya kunci metadata singkat di
  awal/akhir. Risiko kunci rendah; tetap jalankan migrate di luar jam sibuk [I].
- DROP dua indeks `disiplin_ticket`: tabel 0 baris di volume nyata, instan.

## 5. Rollback

- `down()` membuat lagi dua indeks `disiplin_ticket` (kolom DBV-039), lalu men-DROP kesembilan indeks baru (urutan terbalik).
- `up()` gagal di tengah → langkah run itu dibalik: indeks baru yang sempat dibuat di-DROP, indeks yang sempat dilepas dibuat
  lagi. Galat asli tetap dilempar.
- Kode CR-331 tetap benar tanpa indeks (hasil identik, hanya lebih lambat). Tidak ada data yang hilang.
- **Urutan rollback DBV-039 ↔ DBV-040 (C-1):** sesudah DBV-040, `down()` DBV-039 tidak bisa dijalankan sendirian karena ia
  men-DROP indeks `disiplin_ticket` yang sudah dilepas DBV-040. Rollback DBV-039 **wajib didahului** rollback DBV-040; jangan
  menjalankan `down()` per kelas secara parsial. `php spark migrate:rollback` membalik migration dalam urutan terbalik, jadi
  DBV-040 selalu dibalik lebih dulu dan aman.

## 6. Keputusan untuk DB Validator

| No | Pertanyaan | Usulan coder |
|---|---|---|
| Q1 | `(notif_date)` satu kolom vs `(show_ua_x, notif_date)`. | **Satu kolom** [V2]: 1 indeks melayani 3 kolom UA × role 1/3; terbukti index range scan (§3). D1-alt tidak perlu (reviewer). |
| Q2 | Empat tabel turunan (diklat, kgb, seminar, skp) tanpa ukur per tabel. | Pasang [V2] (putusan reviewer); ukur ulang saat gladi. |
| Q3 | `riwayat_cuti (created_at, id_riwayat_cuti)`: kolom PK eksplisit. | Eksplisit [V2] mengikuti brief dan pola `idx_rcuti_mulai_id` DBV-039; secara fisik sama dengan `(created_at)` + PK implisit InnoDB. |
| Q4 | DROP dua indeks DBV-039 `disiplin_ticket`. | **DROP** [V2]: tidak ada kueri yang memakai (§1); FK punya indeks sendiri; tabel kosong. |
| Q5 | Indeks `riwayat_tb/ib/pmk_req (created_at)`. | Tidak [V2]: ≤ 160 baris. |
| Q6 | Migration lama DBV-039 tidak diedit; test DBV-039 kini menguji keadaan sesudah DBV-040 `down()`. | Sesuai aturan "migration di main tidak diedit". |

## 7. Test

| Test | Isi |
|---|---|
| `tests/database/Optimasi/IndeksOptimasiDbv040MigrationTest.php` (`#[Group('db-isolasi-penuh')]`) | Sembilan indeks ada dengan kolom benar; dua indeks dilepas hilang; indeks FK kategori dan `idx_dticket_sender_status` tetap; `down()` mengembalikan indeks dilepas; `down()` → `up()` berulang; `up()` gagal saat ADD (indeks terakhir sudah ada) melepas hanya indeks yang dibuat run itu dan belum men-DROP; `up()` gagal saat DROP membalik semua indeks baru dan membuat lagi indeks yang sudah dilepas. |
| `tests/database/Optimasi/IndeksOptimasiDbv039MigrationTest.php` | Kini dijalankan pada keadaan sesudah DBV-040 `down()` (= skema DBV-039), dan DBV-040 `up()` dijalankan lagi di tearDown. |
| `tests/database/Kepegawaian/RiwayatSchemaTest.php` | Spesifikasi D1 B-02 + deviasi [V2] DBV-038 + DBV-039 + DBV-040. |
| `tests/Layanan/Dashboard/LayananStatusParitasTest.php` | CR-331: urutan + total identik dengan UNION penuh lama di setiap halaman (per_page 1/2/4/7/15/20, pertama, tengah, terakhir parsial, di luar jangkauan); `created_at` kembar di dalam dan lintas jenis; `created_at` NULL paling akhir; filter status/jenis/search; role 3 lingkup satker; ekspor memuat semua baris. Terbukti gagal bila N per cabang tidak memuat offset (uji mutasi). |
| Test Status Layanan & ekspor yang ada (`tests/Layanan/Dashboard/`) | Lolos tanpa perubahan. |

## 8. Yang tidak diubah

Kolom, FK, CHECK, indeks lain, migration lama tidak disentuh. Tidak ada migrasi data. Kueri Histori Approval tidak diubah (sudah
sargable sejak CR-312).

## 9. Putusan DB Validator

✅ **APPROVE WS-2 @`1a3bf6f9`** (20-12-2026). Q1–Q6 disetujui sesuai usulan coder di §6. Catatan non-blok:

- **C-1 — urutan rollback DBV-039 ↔ DBV-040.** Dicatat di §5 (MAKE-102).
- **C-2 — ukur ulang saat gladi.** Catat EXPLAIN Histori role 1 dan 3 untuk diklat, kgb, seminar, dan skp (di §3 diturunkan
  dari pola, belum diukur per tabel). Untuk `absen_ijin` role 3 (masih terberat), catat apakah optimizer memilih
  `idx_absen_ijin_notif` atau FK `nip` untuk satker padat. Bila tetap berat, buka DBV lanjutan sesudah ada bukti; jangan
  memakai `FORCE INDEX`.
- **C-3 — biaya halaman dalam Status Layanan.** Biaya top-N per cabang tumbuh dengan `offset` (setiap cabang membaca
  `offset + per_page` baris). Volume sekarang kecil, jadi diterima. Bila kelak halaman sangat dalam lambat, pertimbangkan
  pagination keyset lewat CR terpisah.
