# DB Validator Review: DBV-506, snapshot lengkap hukuman semula di baris upaya administratif

**Key review:** `DBV-506` (modul Disiplin Terintegrasi; `CR-266` butir b, review Sahisnu atas asumsi 7 MAKE-508, 15-12-2026;
PRD §7.6 Tahap 6 fase masa upaya administratif, AC-D07.4–AC-D07.5).
**Branch:** `fitur/disiplin-cr-266` (dari merge MAKE-508 @`3a7648ad`). Commit pertama branch berisi migration, test skema, dan
dokumen ini. Kode bisnis butir b (memakai kolom ini) ada di commit sesudahnya dan berlaku sesudah persetujuan DBV-506 (APPROVE WS-2 @`37edf6db`, 15-12-2026).

**Status:** ✅ APPROVE WS-2 (DB Validator) @`37edf6db`, 15-12-2026. Digabung ke `fitur/disiplin` bersama CR-266; ke `main` bersama seluruh modul (M8, PR #49). CI hijau run 49430022096 @`24299415`.

**Migration:** `backend/app/Database/Migrations/2026-12-15-100000_AlterDisUpayaSemulaDbv506.php`
(`AlterDisUpayaSemulaDbv506`). **Test:** `backend/tests/database/Disiplin/SkemaUpayaSemulaTest.php`.

**Penulis:** pelaksana modul Disiplin, 15-12-2026.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501) · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | Putusan keberatan/banding Memperingan, Memperberat, atau Mengubah memasang **hukuman pengganti**: `dis_keputusan.id_jenis_hukuman` + snapshot FD-17 (`hk_*`) + `dampak_keuangan` diganti. Baris upaya hanya menyimpan `id_jenis_hukuman_semula` dan `hk_semula_nama` [K]. Bila pengganti dikosongkan (salah pilih/putusan dikoreksi), MAKE-508 memulihkan jenis semula dengan snapshot **diambil ulang dari master** (asumsi 7) — hasilnya bisa berbeda dari keputusan yang ditetapkan bila master sudah diubah Super Admin (dasar, masa, blokir, dampak keuangan; lihat juga K-45), dan `dampak_keuangan` yang disunting PIC di Tahap 5 hilang. |
| Keputusan (Sahisnu, 15-12-2026) | Saat pengganti dipasang, simpan snapshot jenis semula **lengkap** (semua kolom `hk_*` + `dampak_keuangan` semula) di baris upaya; bila pengganti dikosongkan, pulihkan **persis** dari simpanan itu, bukan dari master. Kolom baru lewat DBV terpisah. |

## 1. Keadaan sekarang [K]

```sql
-- dis_upaya_administratif (DBV-501)
`id_jenis_hukuman_semula` INT NULL DEFAULT NULL COMMENT 'hukuman sebelum putusan (Q9)',
`hk_semula_nama` VARCHAR(255) NULL DEFAULT NULL,

-- dis_keputusan (DBV-501): snapshot FD-17 yang diganti hukuman pengganti
`hk_nama` VARCHAR(255), `hk_dasar` VARCHAR(255), `hk_untuk` VARCHAR(16), `hk_tingkat` VARCHAR(16), `hk_upaya` VARCHAR(16),
`hk_masa_bulan` TINYINT UNSIGNED, `hk_persen_tunkin` TINYINT UNSIGNED, `hk_blokir_kgb_pangkat` TINYINT,
`hk_blokir_promosi` TINYINT, `hk_berdampak_keuangan` TINYINT, `hk_pemberhentian` TINYINT,   -- semua NULL
`dampak_keuangan` VARCHAR(500) NULL,
```

## 2. Usulan perubahan [V2]

```sql
ALTER TABLE `dis_upaya_administratif`
  ADD COLUMN `hk_semula_dasar` VARCHAR(255) NULL DEFAULT NULL AFTER `hk_semula_nama`,
  ADD COLUMN `hk_semula_untuk` VARCHAR(16) NULL DEFAULT NULL AFTER `hk_semula_dasar`,
  ADD COLUMN `hk_semula_tingkat` VARCHAR(16) NULL DEFAULT NULL AFTER `hk_semula_untuk`,
  ADD COLUMN `hk_semula_upaya` VARCHAR(16) NULL DEFAULT NULL AFTER `hk_semula_tingkat`,
  ADD COLUMN `hk_semula_masa_bulan` TINYINT UNSIGNED NULL DEFAULT NULL AFTER `hk_semula_upaya`,
  ADD COLUMN `hk_semula_persen_tunkin` TINYINT UNSIGNED NULL DEFAULT NULL AFTER `hk_semula_masa_bulan`,
  ADD COLUMN `hk_semula_blokir_kgb_pangkat` TINYINT NULL DEFAULT NULL AFTER `hk_semula_persen_tunkin`,
  ADD COLUMN `hk_semula_blokir_promosi` TINYINT NULL DEFAULT NULL AFTER `hk_semula_blokir_kgb_pangkat`,
  ADD COLUMN `hk_semula_berdampak_keuangan` TINYINT NULL DEFAULT NULL AFTER `hk_semula_blokir_promosi`,
  ADD COLUMN `hk_semula_pemberhentian` TINYINT NULL DEFAULT NULL AFTER `hk_semula_berdampak_keuangan`,
  ADD COLUMN `dampak_keuangan_semula` VARCHAR(500) NULL DEFAULT NULL
    COMMENT 'salinan dis_keputusan.dampak_keuangan sebelum pengganti' AFTER `hk_semula_pemberhentian`;
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-15-100000_AlterDisUpayaSemulaDbv506.php` (sesudah DBV-505 `2026-12-14-120000`); migration DBV-501..505 tidak diedit. Satu `ALTER TABLE` (atomik per pernyataan), jadi tidak perlu langkah pemulihan |
| Nama kolom | `hk_semula_<x>` mengikuti `hk_semula_nama` yang sudah ada [K] dan `dis_keputusan.hk_<x>`; `dampak_keuangan_semula` untuk `dis_keputusan.dampak_keuangan` |
| Tipe | sama persis dengan kolom sumbernya di `dis_keputusan` (diuji `SkemaUpayaSemulaTest`), supaya salin bolak-balik tanpa konversi/terpotong |
| CHECK | tidak ada, sama dengan `dis_keputusan.hk_*` [K]: nilai berasal dari snapshot, bukan isian pengguna. Kelengkapan "semua kolom semula terisi bersama `id_jenis_hukuman_semula`" ditegakkan aplikasi (opsi B §3) |
| Indeks | tidak ada: dibaca per `id_kasus` (PK) |
| `down()` | ditolak bila ada nilai non-NULL di salah satu kolom baru (fail-closed, pola DBV-502..505) |
| Data | tidak ada migrasi data; modul belum di `main`. Baris uji/dev yang sudah punya `id_jenis_hukuman_semula` tanpa snapshot baru dipulihkan dari master (perilaku lama) sebagai cadangan [I] |
| Collation | kolom VARCHAR baru mengikuti tabel (`utf8mb4_unicode_ci`, DBV-501) |

## 3. Pilihan rancangan [I]

| Opsi | Penilaian |
|---|---|
| **A (dipilih):** sebelas kolom bertipe sama dengan sumbernya | Eksplisit, bertipe, mudah diaudit dan dibandingkan dengan `dis_keputusan`; pola snapshot FD-17 yang sudah ada |
| B: A + CHECK "kolom semula terisi bersama" (`(id_jenis_hukuman_semula IS NULL) = (hk_semula_untuk IS NULL)` dst.) | Lebih ketat, tetapi kolom `dasar`/`persen_tunkin` sah NULL pada snapshot; CHECK perlu daftar pengecualian. Dapat ditambahkan lewat DBV baru bila dikehendaki |
| C: satu kolom `snapshot_semula` JSON | Ringkas, tetapi MariaDB 10.4 menyimpan JSON sebagai LONGTEXT, tanpa tipe per nilai; menyimpang dari pola kolom snapshot modul |
| D: tabel riwayat penggantian terpisah | Upaya administratif 1:1 per kasus [K] dan pengganti hanya satu per putusan; tabel tambahan tidak memberi manfaat |

## 4. Dampak ke kode (commit sesudah commit DBV-506 di branch yang sama)

- `PenyampaianPenutupan::gantiHukuman()`: saat pengganti pertama kali dipasang, salin `dis_keputusan.hk_*` + `dampak_keuangan` ke
  `hk_semula_*` + `dampak_keuangan_semula` (bersama `id_jenis_hukuman_semula`, `hk_semula_nama`). Pengganti diganti lagi → simpanan
  semula tetap (jenis semula = yang ditetapkan Tahap 5). Pengganti dikosongkan → `dis_keputusan` dipulihkan persis dari simpanan, lalu
  kolom semula dikosongkan. Cadangan: baris tanpa snapshot semula (sebelum DBV-506) dipulihkan dari master seperti MAKE-508.
- `DisUpayaAdministratifModel::$allowedFields` ditambah.
- DTO `isian.upaya.hukuman_semula` ditambah `dampak_keuangan` dan `tingkat` (untuk tampilan "Hukuman semula" di MAKE-509) [I].

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Nama kolom tidak bentrok | ✅ kesebelas kolom belum ada di `dis_upaya_administratif` |
| `ADD COLUMN … AFTER` berantai dalam satu ALTER | ✅ MySQL 8.0, MariaDB 10.2+ (preseden DBV-504) |
| Urutan versi | ✅ `2026-12-15-100000` sesudah DBV-505 `2026-12-14-120000`; `lepasSejak()` test DBV-501..505 ikut melepas DBV-506 lebih dulu (kolom kosong → down() lolos) |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaUpayaSemulaTest` (struktur + urutan kolom `AFTER`, tipe sama dengan `dis_keputusan`, NULL tanpa bawaan, nilai tersimpan termasuk 500 karakter multibyte, `down()` fail-closed, siklus `down()`/`up()`) | ✅ lolos (run 49430022096 @`24299415`) |
| `SkemaDisiplinTest`, `SkemaBenturanDisiplinTest`, `SkemaPemeriksaanAnalisisTest`, `SkemaKetentuanKeputusanTest`, `SkemaPolaLainnyaTest` (siklus DBV-501..505 ikut melepas dan memasang ulang DBV-506) | ✅ lolos (run 49430022096 @`24299415`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 49430022096 @`24299415`) |

## 7. Checklist DB Validator

- [x] Sebelas kolom NULL sesudah `hk_semula_nama`, tipe sama dengan `dis_keputusan.hk_*` / `dampak_keuangan`.
- [x] Tanpa CHECK (opsi A); kelengkapan snapshot semula ditegakkan aplikasi.
- [x] Pemulihan pengganti dari simpanan, bukan master; cadangan master hanya untuk baris tanpa simpanan.
- [x] Tanpa migrasi data; `down()` fail-closed.
- [x] Migration DBV-501..505 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4.
