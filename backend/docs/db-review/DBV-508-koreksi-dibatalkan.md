# DB Validator Review: DBV-508, penanda koreksi/pemulihan yang dibatalkan

**Key review:** `DBV-508` (modul Disiplin Terintegrasi; `MAKE-516`, keputusan Sahisnu 24-12-2026 butir 12 atas kontrak beku MAKE-516:
aksi "Batalkan koreksi" selama DK.1 belum diunggah; PRD §7.7 koreksi/pemulihan FD-21).
**Branch:** `fitur/disiplin-make-516` (sesudah DBV-507). Commit ini berisi migration, test skema, dan dokumen ini; kode bisnis yang
memakai kolom ini ada di commit sesudahnya (digabung sesudah persetujuan DBV-508).

**Status:** ✅ APPROVE WS-2 (DB Validator) @`f4a423d6`, 24-12-2026. Keputusan WS-2: keadaan sebelum koreksi tetap diturunkan dari data yang ada (§3), **tanpa kolom snapshot**. Digabung ke `fitur/disiplin` bersama MAKE-516; ke `main`
bersama seluruh modul (M8, PR #49).

**Migration:** `backend/app/Database/Migrations/2026-12-24-110000_AlterDisKoreksiBatalDbv508.php`
(`AlterDisKoreksiBatalDbv508`). **Test:** `backend/tests/database/Disiplin/SkemaKoreksiBatalTest.php`.

**Penulis:** pelaksana modul Disiplin, 24-12-2026.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501) · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | Sahisnu menambah aksi **"Batalkan koreksi"** (selama DK.1 belum diunggah): kasus kembali ke keadaan sebelum koreksi, dicatat di audit. `dis_koreksi` hanya punya `mulai_at` dan `selesai_at` [K]; koreksi yang dibatalkan tidak dapat dibedakan dari koreksi yang masih berjalan atau tertinggal. Menghapus baris fisik bukan pengganti penanda (baris sudah dirujuk `dis_dokumen.id_koreksi` bila DK.2 diunggah, dan jejaknya hilang). |
| Usulan | Dua kolom penanda di `dis_koreksi` + satu CHECK. |
| Tidak ditambah | Keadaan kasus sebelum koreksi (`keadaan`, `batas_tahap`): dapat diturunkan dari data yang ada, lihat §3. Butir 14 (Tahap 9 jalur pemulihan dengan butir "Pengembalian potongan oleh Biro Keuangan"): memakai `dis_penutupan.cek_keuangan` yang sudah ada [I]. |

## 1. Keadaan sekarang [K]

```sql
-- dis_koreksi (DBV-501)
`hasil` VARCHAR(7) NOT NULL COMMENT 'ubah | tanggal | batal',
`cek_riwayat` TINYINT NOT NULL DEFAULT 0, `cek_blokir` TINYINT NOT NULL DEFAULT 0, `cek_keuangan` TINYINT NOT NULL DEFAULT 0,
`mulai_at` DATETIME NULL DEFAULT NULL,
`selesai_at` DATETIME NULL DEFAULT NULL,
`dibuat_oleh` INT UNSIGNED NOT NULL,   -- FK fk_dibuat_oleh_dkr_to_pengguna
```

## 2. Usulan perubahan [V2]

```sql
ALTER TABLE `dis_koreksi`
  ADD COLUMN `dibatalkan_at` DATETIME NULL DEFAULT NULL COMMENT 'UTC; koreksi dibatalkan sebelum DK.1 diunggah' AFTER `selesai_at`,
  ADD COLUMN `dibatalkan_oleh` INT UNSIGNED NULL DEFAULT NULL AFTER `dibatalkan_at`,
  ADD KEY `fk_dibatalkan_oleh_dkr_to_pengguna` (`dibatalkan_oleh`),
  ADD CONSTRAINT `fk_dibatalkan_oleh_dkr_to_pengguna` FOREIGN KEY (`dibatalkan_oleh`)
    REFERENCES `pengguna` (`id_pengguna`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  ADD CONSTRAINT `chk_dis_koreksi_selesai_batal` CHECK (`selesai_at` IS NULL OR `dibatalkan_at` IS NULL);
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-24-110000_AlterDisKoreksiBatalDbv508.php` (sesudah DBV-507 `2026-12-24-100000`); migration DBV-501..507 tidak diedit. Satu `ALTER TABLE` (atomik per pernyataan) |
| `dibatalkan_at` | DATETIME NULL UTC, pola `mulai_at`/`selesai_at` |
| `dibatalkan_oleh` | INT UNSIGNED NULL + FK RESTRICT ke `pengguna.id_pengguna`, tipe sama dengan `dibuat_oleh` (pola nama FK DBV-501) |
| CHECK | koreksi tidak dapat sekaligus selesai dan dibatalkan. Pasangan `dibatalkan_at`/`dibatalkan_oleh` diisi bersama oleh aplikasi (satu UPDATE) |
| Koreksi aktif | = baris `dis_koreksi` kasus itu dengan `selesai_at IS NULL AND dibatalkan_at IS NULL` (kasus `mode = koreksi`). Aplikasi menjamin paling banyak satu (kunci baris kasus, 409 `koreksi_berjalan`) |
| `down()` | ditolak bila ada `dibatalkan_at`/`dibatalkan_oleh` terisi (fail-closed); CHECK dan FK dilepas lebih dulu (MySQL 8.0/MariaDB menolak DROP COLUMN atas kolom yang dirujuk) |
| Indeks | hanya indeks FK; `dis_koreksi` dibaca per `id_kasus` (indeks FK yang ada) |
| Data | tidak ada migrasi data; modul belum di `main` |

## 3. Kenapa keadaan semula tidak disimpan [I]

| Data sebelum koreksi | Sumber turunan |
|---|---|
| `dis_kasus.keadaan` | koreksi hanya untuk kasus bertanggal efektif (Tahap ≥ 7 atau selesai) dan tidak dibatalkan; kasus selesai ⇔ `dis_penutupan.ditutup_at` terisi (koreksi tidak mengubah `dis_penutupan` sampai diselesaikan) |
| `dis_kasus.batas_tahap` | kasus selesai = NULL; kasus berjalan = `mulai` + `batas_hari` (hari kerja) baris `dis_tahap_log` jenis `tahap` yang masih terbuka untuk tahap berjalan (nilai yang sama dengan yang ditulis saat tahap dimulai) |
| `dis_kasus.tahap`, `tahap_mulai` | tidak diubah saat koreksi dimulai |

Alternatif snapshot eksplisit (`keadaan_semula` VARCHAR(18), `batas_tahap_semula` DATE) **tidak dipakai**: WS-2 (24-12-2026) memutuskan
keadaan sebelum koreksi tetap diturunkan dari data yang ada.

## 4. Dampak ke kode sesudah disetujui (MAKE-516)

- `POST kasus/{id}/koreksi/batal` (P): hanya selama koreksi aktif dan belum ada dokumen **DK.1** untuk koreksi itu; mengisi
  `dibatalkan_at`/`dibatalkan_oleh`, kasus `mode = normal` dengan keadaan dan tenggat semula, log `koreksi` ditutup (catatan
  "dibatalkan"), audit.
- Kelengkapan/penyelesaian koreksi dan DTO `isian.koreksi` hanya membaca koreksi aktif; riwayat koreksi (`isian.koreksi_riwayat`)
  menandai yang dibatalkan.

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Nama kolom tidak bentrok di `dis_koreksi` | ✅ |
| Nama FK/CHECK unik (< 64 karakter) | ✅ `fk_dibatalkan_oleh_dkr_to_pengguna` (34), `chk_dis_koreksi_selesai_batal` (29) |
| `ADD COLUMN … AFTER` + `ADD KEY` + `ADD CONSTRAINT FK/CHECK` dalam satu ALTER | ✅ MySQL ≥ 8.0.16, MariaDB ≥ 10.2 (preseden DBV-501/504) |
| Jumlah FK modul di `SkemaDisiplinTest` | 39 → 40 (test disesuaikan) |
| Urutan versi | ✅ `2026-12-24-110000` sesudah DBV-507; `lepasSejak()` test DBV-501..507 ikut melepas DBV-508 lebih dulu |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaKoreksiBatalTest` (struktur + urutan kolom, FK RESTRICT ke `pengguna`, NULL tanpa bawaan, CHECK selesai+dibatalkan ditolak, FK akun tidak ada ditolak, `down()` fail-closed, siklus `down()`/`up()`) | ✅ lolos (run 51569975391 @`f4a423d6`; ulang bersama kode MAKE-516 run 51574529925 @`cab81b1d`) |
| `SkemaDisiplinTest` (40 FK, semua RESTRICT, nama CHECK berawalan `chk_dis_koreksi_`) | ✅ lolos (run 51569975391 @`f4a423d6`; ulang bersama kode MAKE-516 run 51574529925 @`cab81b1d`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 51569975391 @`f4a423d6`; ulang bersama kode MAKE-516 run 51574529925 @`cab81b1d`) |

## 7. Checklist DB Validator

- [x] `dis_koreksi.dibatalkan_at` DATETIME NULL + `dibatalkan_oleh` INT UNSIGNED NULL (FK RESTRICT `pengguna`) sesudah `selesai_at`.
- [x] CHECK `chk_dis_koreksi_selesai_batal` (tidak sekaligus selesai dan dibatalkan).
- [x] Keadaan semula diturunkan dari data yang ada (§3), tanpa kolom snapshot (diputuskan WS-2, 24-12-2026).
- [x] Butir 14 memakai `dis_penutupan.cek_keuangan` yang ada, tanpa kolom baru.
- [x] Tanpa migrasi data; `down()` fail-closed; migration DBV-501..507 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4 (developer: run 51569975391 ✅, run 51574529925 ✅).
