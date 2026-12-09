# DB Validator Review: DBV-038, indeks `(status)` antrean Butuh Approval (CR-240)

**Key review:** `DBV-038` (kode `CR-240`).
**Branch:** `feat/cr-240-antrean-be` dari `main`.

**Alur `[CR]+[DBV]`:**
1. Reviewer CR membuka PR dengan izin Horii.
2. DB Validator (WS-2) me-review dan memberi approve.
3. Reviewer CR me-merge dengan izin Horii.

**Status:** menunggu review WS-2.

**Penulis:** coder Handling Case, 09-12-2026.

**Dasar:**
- putusan Horii 09-12-2026 CR-240 K-1..K-12;
- "DBV-038 jalan" atas spesifikasi `0912_cr240_spesifikasi.md` R1 §4.

**Label sumber:**
- **[K]**: perilaku kode/DDL yang sudah ada.
- **[V2]**: keputusan v2 di PR ini.
- **[I]**: inferensi coder; perlu konfirmasi DB Validator.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | Antrean Butuh Approval terpadu (CR-240) dan badge `ringkasan.butuh_approval` (**dihitung setiap poll lonceng**) menyaring `WHERE status = 0` pada 14 tabel riwayat. Tujuh tabel tidak punya indeks yang bisa dipakai untuk saring `status` saja, sehingga setiap poll memindai tabel itu penuh. |
| Skema berubah | **7 indeks sekunder tunggal `(status)`, aditif.** Tanpa kolom baru, tanpa FK/CHECK, tanpa migrasi data. |
| Migration | `2026-12-09-100000_AlterRiwayatIndeksStatusAntrean.php` (`up` ADD INDEX ×7, `down` DROP INDEX ×7). Migration lama tidak diedit. |
| Bukti | EXPLAIN ANALYZE data sintetis: badge SA 195 ms / ±210 rb baris dibaca → **22 ms / ±13,5 rb baris** (§3). |

## 1. Keadaan sekarang [K]

| Tabel | Indeks yang memuat `status` | Akibat untuk `WHERE status = 0` |
|---|---|---|
| `riwayat_organisasi` | — | table scan |
| `riwayat_seminar` | — | table scan |
| `riwayat_kp` | — | table scan |
| `riwayat_mutasi_jabatan` | — | table scan |
| `riwayat_ak` | — | table scan |
| `riwayat_karpeg` | `nip_status_rated_notif_date (nip, status, …)` | kolom kiri `nip` → index scan penuh |
| `riwayat_kariskarsu` | `nip_status_rated_notif_date (nip, status, …)` | sama |
| `riwayat_alamat`, `_diklat`, `_keluarga`, `_pendidikan`, `_skp`, `_kgb`, `_tanda_jasa`, `pegawai_hist` (`flag_update`) | `status` / `flag_update` | covering lookup (sudah baik) |

`status` = `TINYINT NOT NULL` dengan CHECK `(0,1,2[,3],10)`.

## 2. Perubahan skema [V2]

```sql
ALTER TABLE `riwayat_organisasi`     ADD INDEX `idx_rorganisasi_status` (`status`);
ALTER TABLE `riwayat_seminar`        ADD INDEX `idx_rseminar_status` (`status`);
ALTER TABLE `riwayat_kp`             ADD INDEX `idx_rkp_status` (`status`);
ALTER TABLE `riwayat_mutasi_jabatan` ADD INDEX `idx_rmj_status` (`status`);
ALTER TABLE `riwayat_ak`             ADD INDEX `idx_rak_status` (`status`);
ALTER TABLE `riwayat_karpeg`         ADD INDEX `idx_rkarpeg_status` (`status`);
ALTER TABLE `riwayat_kariskarsu`     ADD INDEX `idx_rkariskarsu_status` (`status`);
-- down(): DROP INDEX ketujuhnya (urutan terbalik).
```

**Bentuk tunggal `(status)`, bukan komposit** [I], dari hasil EXPLAIN (§3):
- **Badge** (`SELECT jenis, COUNT(*) … GROUP BY jenis`) hanya membaca `status`. Indeks tunggal sudah **covering** (PK InnoDB ikut
  di indeks sekunder).
- **Halaman** antrean memakai `status` untuk saring. Tujuh tabel lain yang sudah ber-indeks `(status)` dipakai dengan pola
  yang sama dan cepat.
  - Pengurutan global (`waktu DESC` lintas 14 cabang UNION) tetap butuh materialize + filesort hasil union. Indeks komposit
    `(status, updated_at)` per tabel tidak menghapusnya [I].
  - Lingkup role 3 / filter satker memakai jalur `pmj.id_satker → FK nip` (sudah ada), bukan indeks ini.

**Kegagalan di tengah:** `up()` gagal → indeks yang sempat dibuat pada run itu di-DROP, indeks yang sudah ada tidak
disentuh (pola DBV-028).

**Indeks lama `nip_status_rated_notif_date` (karpeg/kariskarsu)** tetap; dipakai jalur per-NIP (halaman usulan saya).

## 3. EXPLAIN sebelum/sesudah (data sintetis — indikatif, bukan pengganti ukur gladi)

**Lingkungan dan data:**
- MySQL 8.0.30, DB scratch (DBPrefix `t_`); data sintetis di dalam test `db-isolasi-penuh` lalu dipulihkan.
- 5.000 pegawai + `pegawai_mutasi_jabatan` (10 unit, 60 satker).
- 14 tabel antrean × 30.000 baris (6/NIP), ±955 baris status 0 per tabel; `pegawai_hist` 5.000 (89 menunggu).
- Total antrean 13.459.
- Indeks pembanding dibuat sementara (`ix_c240_status`) lalu di-DROP (sisa 0).
- Saat ukur CPU mesin 100 % (proses test lain), jadi ms membengkak. **Pembanding utama = baris dibaca.**

| Kueri | Sebelum | Sesudah |
|---|---|---|
| Badge SA (`COUNT … GROUP BY jenis`, 14 cabang) | **195 ms**. 5 table scan (`organisasi`, `seminar`, `kp`, `mutasi_jabatan`, `ak`) + 2 covering index **scan** penuh (`karpeg`/`kariskarsu`) = **±210 rb baris** | **22 ms**. 14 covering index lookup `status = 0` = **±13,5 rb baris** |
| Halaman 1 SA (union → filesort → join PK `pegawai`/pmj 20 baris) | 275 ms | 98 ms |

**Rencana badge sebelum (ringkas, EXPLAIN ANALYZE):**

```
-> Aggregate using temporary table  (actual rows=15)
   -> Union materialize  (actual rows=13459)
      -> Covering index lookup on r using status (status=0)                  rows=955   [7 tabel ber-indeks]
      -> Table scan on r                                                     rows=30000 [organisasi, seminar, kp, mutasi_jabatan, ak]
      -> Covering index scan on r using nip_status_rated_notif_date         rows=30000 [karpeg, kariskarsu]
      -> Covering index lookup on r using flag_update (flag_update=1)        rows=89    [pegawai_hist]
```

**Sesudah:**

```
-> Aggregate using temporary table  (actual rows=15)
   -> Union materialize  (actual rows=13459)
      -> Covering index lookup on r using <idx status> (status=0)           rows=955   [14 tabel]
      -> Covering index lookup on r using flag_update (flag_update=1)        rows=89
```

**Pertumbuhan:**
- Tanpa indeks, biaya badge tumbuh linear terhadap ukuran tabel riwayat. `riwayat_mutasi_jabatan` dan `riwayat_kp` termasuk
  tabel riwayat terbesar di prod (data sintetis #18.3: 36,5 rb / 21,3 rb baris per 5 rb pegawai).
- Dengan indeks, biaya mengikuti jumlah baris **menunggu** saja.
- **Ukur ulang di data gladi (QB-02) disarankan** sebelum/sesudah merge untuk angka nyata [I].

## 4. Dampak tulis dan ukuran [I]

- **Tulis:**
  - setiap INSERT ke tujuh tabel menambah satu entri indeks sekunder;
  - UPDATE hanya bila `status` berubah (ajukan / setujui / tolak / hapus lunak);
  - frekuensi tulis tabel-tabel ini rendah (input riwayat manusia), jauh di bawah frekuensi baca badge (setiap poll lonceng
    tiap admin), jadi neraca baca/tulis menguntungkan.
- **Ukuran:** entri indeks = `status` (1 byte) + PK INT (4 byte) + overhead InnoDB. Kira-kira < 1 MB per 30 rb baris per
  tabel.
- **Kardinalitas rendah:** nilai `status` hanya 0/1/2/3/10. Baris yang dicari (0) adalah bagian kecil, sehingga lookup
  selektif. Optimizer memilih indeks ini di semua cabang (§3).
- **ALTER:** `ADD INDEX` InnoDB online (MySQL 8.0 / MariaDB 10.4 di CI), tanpa mengunci tulis untuk tabel berukuran ini.

## 5. Rollback

- `down()` men-DROP ketujuh indeks. Kode CR-240 tetap benar tanpa indeks (hanya lebih lambat); tidak ada data yang hilang.
- Bila kode CR-240 di-revert, indeks boleh tetap ada (aditif, tidak dibaca kode lain) atau di-DROP lewat `down()`.

## 6. Keputusan untuk DB Validator

| No | Pertanyaan | Usulan coder |
|---|---|---|
| Q1 | Bentuk indeks: tunggal `(status)` vs komposit `(status, updated_at)` / `(status, nip)`. | **Tunggal** [I]. Badge covering; halaman tetap filesort global atas hasil UNION; lingkup role 3 lewat pmj → FK `nip`. |
| Q2 | Karpeg/Kariskarsu: tambah `(status)` vs ubah urutan indeks lama `(nip, status, …)`. | **Tambah** [V2]. Indeks lama tetap untuk jalur per-NIP; tidak mengedit/menghapus indeks lama (pola DBV-028 Q4). |
| Q3 | Perlu menunggu angka gladi sebelum merge? | **Tidak wajib** [I]. Indeks aditif dan murah; ukur gladi sebagai konfirmasi pascamerge. |

## 7. Test

| Test | Isi |
|---|---|
| `tests/Notifikasi/IndeksStatusAntreanMigrationTest.php` (`#[Group('db-isolasi-penuh')]`) | Ketujuh indeks ada dengan kolom `(status)`; `down()` → `up()` berulang; `up()` gagal (indeks terakhir sudah ada) melepas hanya enam yang dibuat pada run itu dan tidak menyentuh yang sudah ada. |
| `tests/database/Kepegawaian/RiwayatSchemaTest.php` | Spesifikasi D1 B-02 + deviasi [V2] DBV-038 (indeks ikut dicek, termasuk siklus rollback migration B-02). |
| `tests/Notifikasi/AntreanApprovalTest.php` | Kueri antrean/badge yang memakai indeks (fungsional). |

## 8. Yang tidak diubah

Kolom, FK, CHECK, indeks lain, dan migration lama tidak disentuh. Tidak ada migrasi data.
