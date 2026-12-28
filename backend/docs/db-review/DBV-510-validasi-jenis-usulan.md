# DB Validator Review: DBV-510, `dis_validasi.jenis_usulan` menerima `penugasan_berisiko`

**Key review:** `DBV-510` (modul Disiplin Terintegrasi; MAKE-510 Validasi Promosi/Mutasi, PRD §7.9; rancangan disetujui Sahisnu
28-12-2026, asumsi 7b MAKE-510: penugasan berisiko = peringatan sebagai bahan pertimbangan, SK Sesmen 116/2026 Lampiran huruf D
angka 2).
**Branch:** `fitur/disiplin-dbv-510` (ditumpuk di `fitur/disiplin-make-510` sesudah revisi review). Commit ini berisi migration, test
skema, dan dokumen ini; kode `POST validasi` yang menyimpan `penugasan_berisiko` ada di commit sesudahnya di branch yang sama.
`fitur/disiplin-make-510` sendiri tidak memuat DBV-510 (`POST validasi` tetap menolak `penugasan_berisiko` dengan 422).

**Status:** ✅ APPROVE WS-2 (DB Validator) @`fbcdf4e1`, 28-12-2026. Digabung ke `fitur/disiplin` bersama `e7613675` (POST validasi mencatat penugasan berisiko); ke `main` bersama seluruh modul (M8, PR #49). Asumsi `hasil = memenuhi` + `alasan` disetujui dengan teks alasan diawali "Peringatan: " (dikerjakan bersama CR asumsi 12). Review migration + test skema + dokumen @`fbcdf4e1`; CI hijau run 52241603308 @`e7613675` (migration tidak berubah sesudah `fbcdf4e1`).

**Migration:** `backend/app/Database/Migrations/2026-12-28-110000_AlterDisValidasiJenisUsulanDbv510.php`
(`AlterDisValidasiJenisUsulanDbv510`). **Test:** `backend/tests/database/Disiplin/SkemaValidasiJenisUsulanTest.php`.

**Penulis:** pelaksana modul Disiplin, 28-12-2026.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501..509) · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | `GET validasi` menerima jenis `promosi`, `mutasi`, dan `penugasan_berisiko` (PRD §6.1, [P `vValidasi()`]), tetapi `dis_validasi.jenis_usulan` VARCHAR(7) dengan CHECK `IN ('promosi', 'mutasi')` [K] tidak dapat menyimpan `penugasan_berisiko` (18 karakter), sehingga hasil validasi penugasan berisiko tidak dapat dicatat. |
| Keputusan | Sahisnu (28-12-2026): rancangan disetujui — kolom diperlebar ke VARCHAR(18), CHECK menambah `penugasan_berisiko`. |
| Usulan | Pola DBV-503/505: lepas CHECK, `MODIFY` panjang kolom (tetap NOT NULL), pasang ulang CHECK dengan nama sama. |

## 1. Keadaan sekarang [K]

```sql
-- dis_validasi (DBV-501)
`jenis_usulan` VARCHAR(7) NOT NULL COMMENT 'promosi | mutasi',
`hasil` VARCHAR(14) NOT NULL COMMENT 'memenuhi | tidak_memenuhi',
CONSTRAINT `chk_dis_validasi_jenis_usulan` CHECK (`jenis_usulan` IN ('promosi', 'mutasi')),
CONSTRAINT `chk_dis_validasi_hasil` CHECK (`hasil` IN ('memenuhi', 'tidak_memenuhi'))
```

## 2. Usulan perubahan [V2]

```sql
ALTER TABLE `dis_validasi` DROP CONSTRAINT `chk_dis_validasi_jenis_usulan`;
ALTER TABLE `dis_validasi` MODIFY `jenis_usulan` VARCHAR(18) NOT NULL COMMENT 'promosi | mutasi | penugasan_berisiko';
ALTER TABLE `dis_validasi` ADD CONSTRAINT `chk_dis_validasi_jenis_usulan`
  CHECK (`jenis_usulan` IN ('promosi', 'mutasi', 'penugasan_berisiko'));
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-28-110000_AlterDisValidasiJenisUsulanDbv510.php` (sesudah DBV-509 `2026-12-28-100000`); migration DBV-501..509 tidak diedit. Bila `MODIFY` atau `ADD CONSTRAINT` gagal sesudah `DROP`, kolom VARCHAR(7) dan CHECK lama dipasang kembali sebelum galat dilempar |
| Panjang | VARCHAR(18) = panjang `penugasan_berisiko`; tetap NOT NULL tanpa nilai bawaan (setiap catatan validasi wajib berjenis) |
| CHECK | nama tetap `chk_dis_validasi_jenis_usulan`; domain = tiga nilai kode `ValidasiDisiplin::JENIS` |
| `hasil` | tidak berubah (`memenuhi` \| `tidak_memenuhi`). Penugasan berisiko dengan hukuman aktif = peringatan, usulan tetap dapat diproses dengan catatan PIC → dicatat `memenuhi` dengan `alasan` = sebab peringatan [I] |
| Indeks | tidak berubah (`idx_dis_validasi_nip` (`nip`, `created_at`)); tidak ada indeks yang memuat `jenis_usulan` |
| `down()` | ditolak bila ada `jenis_usulan = 'penugasan_berisiko'` (fail-closed, pola DBV-503/505); bila tidak ada, kolom dan CHECK kembali ke keadaan DBV-501 |
| Data | tidak ada migrasi data: nilai lama (`promosi`/`mutasi`) tetap sah; modul belum di `main` |
| Collation | kolom tetap mengikuti tabel (`utf8mb4_unicode_ci`, DBV-501) |

## 3. Pilihan rancangan [I]

| Opsi | Penilaian |
|---|---|
| **A (dipilih, disetujui Sahisnu):** perlebar kolom + tambah nilai di CHECK | Minimal; kode jenis sama dengan API (`GET validasi?jenis=`), satu tabel untuk semua catatan validasi |
| B: kode pendek (mis. `risiko`, ≤ 7 karakter) tanpa perlebar kolom | Kode tabel berbeda dari kode API, perlu pemetaan di aplikasi; tidak dipilih |
| C: tabel terpisah untuk catatan penugasan berisiko | Duplikasi struktur `dis_validasi` tanpa manfaat |
| D: kolom `hasil` ditambah `memenuhi_dengan_catatan` | Di luar rancangan yang disetujui; `alasan` sudah cukup untuk catatan PIC. Dapat diajukan lewat DBV baru bila laporan memerlukan pemisahan |

## 4. Dampak ke kode

- `ValidasiDisiplin::JENIS_SIMPAN` + `penugasan_berisiko`: `POST validasi` menyimpan hasil penugasan berisiko (`hasil` `memenuhi` dengan
  `alasan` peringatan bila ada hukuman aktif, selain itu `memenuhi` tanpa alasan). Commit kode terpisah sesudah commit DBV ini; README
  kontrak bagian MAKE-510 diperbarui.
- Tidak ada kode lain yang membaca `jenis_usulan` dengan asumsi panjang 7.

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Nama CHECK tetap unik | ✅ `chk_dis_validasi_jenis_usulan` dilepas lalu dipasang ulang dengan nama sama |
| `DROP CONSTRAINT` dan `MODIFY` kolom ber-CHECK | ✅ MySQL ≥ 8.0.19, MariaDB ≥ 10.2 (preseden DBV-503/505); CHECK dilepas sebelum `MODIFY` |
| Data lama lolos CHECK baru | ✅ `promosi`/`mutasi` tetap dalam domain |
| Urutan versi | ✅ `2026-12-28-110000` sesudah DBV-509 `2026-12-28-100000`; `lepasSejak()` test DBV-501..509 ikut melepas DBV-510 lebih dulu (down() lolos selama tidak ada `penugasan_berisiko`) |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaValidasiJenisUsulanTest` (struktur VARCHAR(18) NOT NULL + CHECK, ketiga jenis diterima, `kenaikan_jabatan` ditolak CHECK, `down()` fail-closed, siklus `down()`/`up()`) | ✅ lolos (run 52241603308 @`e7613675`) |
| Test skema DBV-501..509 (siklus ikut melepas dan memasang ulang DBV-510) | ✅ lolos (run 52241603308 @`e7613675`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 52241603308 @`e7613675`) |

## 7. Checklist DB Validator

- [x] `dis_validasi.jenis_usulan` VARCHAR(18) NOT NULL, CHECK nama sama dengan domain `promosi | mutasi | penugasan_berisiko`.
- [x] `hasil` tidak berubah; peringatan penugasan berisiko dicatat `memenuhi` + `alasan` [I].
- [x] Tanpa migrasi data; `down()` fail-closed; `up()` gagal tidak meninggalkan skema setengah jadi.
- [x] Migration DBV-501..509 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4.
