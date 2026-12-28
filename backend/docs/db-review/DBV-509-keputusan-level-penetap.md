# DB Validator Review: DBV-509, snapshot level pejabat penetap di `dis_keputusan`

**Key review:** `DBV-509` (modul Disiplin Terintegrasi; keputusan Sahisnu 28-12-2026 atas asumsi 1 CR-270: level pejabat penetap harus
snapshot seperti `pejabat_penetap`/`pemutus_keberatan`, FD-17; PRD §7.5 Tahap 5, §7.7 Keputusan Saya).
**Branch:** `fitur/disiplin-dbv-509` (dari `fitur/disiplin` @`d5eb76ff`). Commit ini berisi migration, test skema, dan dokumen ini; kode
yang memakai kolom ini ada di commit sesudahnya (`CR-405`, digabung sesudah persetujuan DBV-509). Tidak menahan MAKE-510.

**Status:** ✅ APPROVE WS-2 (DB Validator) @`789672d0`, 28-12-2026. Asumsi backfill dari matriks saat migration dan level NULL → kalimat keberatan tetap memakai tembusan: disetujui. Digabung ke `fitur/disiplin` bersama CR-405; ke `main` bersama seluruh modul (M8, PR #49). Review migration + dokumen @`4d2ad2c7`; test skema diperbaiki @`789672d0` (nilai uji di luar domain sebelumnya melebihi VARCHAR(4) → galat 1406, bukan CHECK). CI hijau run 52225992500 @`789672d0`.

**Migration:** `backend/app/Database/Migrations/2026-12-28-100000_AlterDisKeputusanLevelPenetapDbv509.php`
(`AlterDisKeputusanLevelPenetapDbv509`). **Test:** `backend/tests/database/Disiplin/SkemaKeputusanLevelPenetapTest.php`.

**Penulis:** pelaksana modul Disiplin, 28-12-2026.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501..508) · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | CR-270 menambah `keputusan.level_penetap` di `saya/keputusan` untuk aturan tembusan v31 (penetap PPK → kalimat keberatan tanpa tembusan). Nilainya dibaca langsung dari baris matriks yang dipilih di Tahap 4 (`dis_analisis.id_matriks` → `dis_matriks_kewenangan.level`) [K]. Bila Super Admin mengubah level baris matriks sesudah keputusan diambil, kalimat hak upaya di keputusan lama ikut berubah, padahal `pejabat_penetap` dan `pemutus_keberatan` sudah snapshot (FD-17). |
| Keputusan | Sahisnu (28-12-2026): level disimpan sebagai snapshot di `dis_keputusan`, diisi saat snapshot Tahap 5, baris lama di-backfill dari matriks. |
| Usulan | Satu kolom `level_penetap` + CHECK domain yang sama dengan `dis_matriks_kewenangan.level`, backfill satu pernyataan `UPDATE … JOIN`. |

## 1. Keadaan sekarang [K]

```sql
-- dis_matriks_kewenangan (DBV-501)
`penetap` VARCHAR(150) NOT NULL,
`level` VARCHAR(4) NOT NULL COMMENT 'ppk | jptm | jptp | adm | pgw | dir',
`pemutus` VARCHAR(255) NOT NULL COMMENT 'pemutus keberatan',
CONSTRAINT `chk_dis_matriks_kewenangan_level` CHECK (`level` IN ('ppk', 'jptm', 'jptp', 'adm', 'pgw', 'dir')),

-- dis_analisis (DBV-501): `id_matriks` INT NULL COMMENT 'pejabat penetap' (FK ke dis_matriks_kewenangan)

-- dis_keputusan (DBV-501, DBV-504)
`pejabat_penetap` VARCHAR(150) NULL DEFAULT NULL COMMENT 'snapshot matriks',
`pemutus_keberatan` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot matriks',
`penandatangan` VARCHAR(150) NULL, `penandatangan_sebagai` VARCHAR(3) NULL,   -- DBV-504
```

Snapshot `pejabat_penetap`/`pemutus_keberatan` ditulis sekali saat baris `dis_keputusan` dibuat (Tahap 5 dimulai,
`PemeriksaanKeputusan::awali()`), dari baris matriks Tahap 4. Jalur lain (hukuman pengganti, koreksi FD-21) hanya mengubah snapshot
jenis hukuman (`hk_*`), tidak menyentuh pejabat penetap.

## 2. Usulan perubahan [V2]

```sql
ALTER TABLE `dis_keputusan`
  ADD COLUMN `level_penetap` VARCHAR(4) NULL DEFAULT NULL
    COMMENT 'snapshot level matriks (ppk | jptm | jptp | adm | pgw | dir)' AFTER `pejabat_penetap`,
  ADD CONSTRAINT `chk_dis_keputusan_level_penetap`
    CHECK (`level_penetap` IS NULL OR `level_penetap` IN ('ppk', 'jptm', 'jptp', 'adm', 'pgw', 'dir'));

-- Backfill (baris yang sudah ada): sumber sama dengan snapshot pejabat_penetap/pemutus_keberatan
UPDATE `dis_keputusan` k
  INNER JOIN `dis_analisis` a ON a.`id_kasus` = k.`id_kasus`
  INNER JOIN `dis_matriks_kewenangan` m ON m.`id_matriks` = a.`id_matriks`
SET k.`level_penetap` = m.`level`
WHERE k.`level_penetap` IS NULL;
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-28-100000_AlterDisKeputusanLevelPenetapDbv509.php` (sesudah DBV-508 `2026-12-24-110000`); migration DBV-501..508 tidak diedit |
| Nama, tipe | `level_penetap` VARCHAR(4) NULL, tipe dan domain sama dengan `dis_matriks_kewenangan.level` [K]; ditempatkan sesudah `pejabat_penetap` (pasangannya) |
| CHECK | `chk_dis_keputusan_level_penetap` (31 karakter), domain sama dengan `chk_dis_matriks_kewenangan_level`. Bila kelak domain level matriks diperluas, kedua CHECK diubah dalam DBV yang sama (test `testDomainSamaDenganMatriks` menjaga keduanya tetap sama) |
| Pengisian | aplikasi mengisi bersama `pejabat_penetap`/`pemutus_keberatan` saat Tahap 5 dimulai; NULL = Tahap 4 tanpa pejabat penetap terpilih (tidak terjadi pada alur normal, pejabat wajib di Tahap 4) |
| Backfill | baris yang sudah ada diisi level baris matriks Tahap 4 **saat migration dijalankan** [I] (tidak ada riwayat level matriks; modul belum di `main`, jadi belum ada keputusan nyata). Baris tanpa `dis_analisis` atau tanpa `id_matriks` tetap NULL. Bila backfill gagal, kolom + CHECK dilepas kembali sebelum galat dilempar |
| `down()` | ditolak selama ada `level_penetap` yang **tidak dapat diturunkan kembali** dari matriks: nilai berbeda dari level matriks Tahap 4 saat ini, atau tanpa rujukan matriks (snapshot menjadi satu-satunya jejak level saat keputusan diambil). Snapshot yang sama dengan matriks boleh dilepas karena up() mengisinya kembali. CHECK dilepas lebih dulu; bila DROP COLUMN gagal, CHECK dipasang kembali |
| Indeks | tidak ada: `dis_keputusan` dibaca per `id_kasus` (PK) |
| Collation | mengikuti tabel (`utf8mb4_unicode_ci`, DBV-501) |

## 3. Opsi lain [I]

| Opsi | Penilaian |
|---|---|
| **Dipilih:** kolom `level_penetap` di `dis_keputusan` | Sejalan dengan snapshot `pejabat_penetap`/`pemutus_keberatan` (FD-17), satu baris per kasus, tanpa join saat dibaca |
| `id_matriks` snapshot di `dis_keputusan` | Tetap membaca level dari matriks hidup; tidak menyelesaikan masalah |
| Tabel riwayat matriks (versi baris matriks) | Lebih lengkap, tetapi berlebihan untuk satu nilai; snapshot teks lain sudah memakai pola kolom |
| Turunkan level dari teks `pejabat_penetap` (mis. "PPK" di nama) | Rapuh; nama penetap bebas diubah Super Admin |
| `down()` selalu ditolak bila ada nilai (pola DBV-506) | Membuat rollback mustahil sesudah backfill walau tidak ada informasi yang hilang; dipilih aturan "tidak dapat diturunkan" yang tetap fail-closed |

## 4. Dampak ke kode sesudah disetujui (`CR-405`)

- `PemeriksaanKeputusan::awali()` (Tahap 5 dimulai): `level_penetap` diisi dari baris matriks Tahap 4 bersama `pejabat_penetap` dan
  `pemutus_keberatan`. Model `DisKeputusanModel`: `allowedFields` + `level_penetap`.
- `KeputusanSaya` (`GET saya/keputusan`, `GET saya/keputusan/{id}`): `keputusan.level_penetap` dibaca dari snapshot, bukan dari
  matriks hidup. Perubahan level baris matriks sesudah Tahap 5 tidak mengubah kalimat hak upaya keputusan lama.
- Hukuman pengganti (Tahap 6) dan koreksi FD-21 tidak mengubah pejabat penetap, sehingga tidak menyalin/memulihkan level.

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Nama kolom tidak bentrok di `dis_keputusan` | ✅ `level_penetap` belum ada |
| Nama CHECK unik (< 64 karakter) dan berawalan `chk_dis_keputusan_` | ✅ `chk_dis_keputusan_level_penetap` (31) |
| `ADD COLUMN … AFTER` + `ADD CONSTRAINT CHECK` dalam satu ALTER | ✅ MySQL ≥ 8.0.16, MariaDB ≥ 10.2 (preseden DBV-504) |
| `UPDATE … INNER JOIN` multi-tabel | ✅ MySQL 8.0 dan MariaDB 10.4 |
| Urutan versi | ✅ `2026-12-28-100000` sesudah DBV-508; `lepasSejak()` test DBV-501..508 ikut melepas DBV-509 lebih dulu (tanpa data keputusan → `down()` lolos) |
| Kolom `dis_keputusan` dirujuk test lain | ✅ urutan `pemutus_keberatan` → `penandatangan` (DBV-504) tidak berubah karena kolom baru sesudah `pejabat_penetap` |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaKeputusanLevelPenetapTest` (struktur + urutan kolom `AFTER`, domain CHECK sama dengan matriks, NULL tanpa bawaan, nilai di luar domain ditolak, backfill dari matriks Tahap 4 dan NULL tanpa rujukan, `down()` ditolak untuk snapshot yang tidak dapat diturunkan, siklus `down()`/`up()`) | ✅ lolos (run 52225992500 @`789672d0`) |
| `SkemaDisiplinTest`, `SkemaKetentuanKeputusanTest`, `SkemaUpayaSemulaTest`, `SkemaKoreksiBatalTest` (siklus DBV-501..508 ikut melepas dan memasang ulang DBV-509) | ✅ lolos (run 52225992500 @`789672d0`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 52225992500 @`789672d0`) |

## 7. Checklist DB Validator

- [x] `dis_keputusan.level_penetap` VARCHAR(4) NULL sesudah `pejabat_penetap`, domain CHECK sama dengan `dis_matriks_kewenangan.level`.
- [x] Diisi saat snapshot Tahap 5 bersama `pejabat_penetap`/`pemutus_keberatan`; dibaca `saya/keputusan` dari snapshot.
- [x] Backfill dari baris matriks Tahap 4 (nilai saat migration); baris tanpa rujukan matriks tetap NULL.
- [x] `down()` fail-closed untuk snapshot yang tidak dapat diturunkan dari matriks; `up()` gagal tidak meninggalkan kolom setengah jadi.
- [x] Migration DBV-501..508 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4.
