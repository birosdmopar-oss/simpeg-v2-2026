# DB Validator Review: DBV-503, `indikasi_pidana` NULL dan usulan tingkat "Tidak terbukti"

**Key review:** `DBV-503` (modul Disiplin Terintegrasi; kode `MAKE-506`, PRD §7.5).
**Branch:** `fitur/disiplin-make-506` (dari `fitur/disiplin` @`56bea86`). Migration + test skema sudah ada; kode bisnis MAKE-506
(BE Tahap 3–5) **ditahan** sampai DBV-503 disetujui DB Validator.

**Status:** ✅ APPROVE WS-2 (DB Validator) @`c568bb9`, 14-12-2026. CI hijau @`cfbabf7` (kode sama). Digabung ke `fitur/disiplin`
(merge commit); ke `main` bersama seluruh modul (M8, PR #49). Keputusan K-42 = **A** untuk keduanya (Sahisnu, 14-12-2026).

**Migration:** `backend/app/Database/Migrations/2026-12-14-100000_AlterDisPemeriksaanAnalisisDbv503.php`
(`AlterDisPemeriksaanAnalisisDbv503`). **Test:** `backend/tests/database/Disiplin/SkemaPemeriksaanAnalisisTest.php`.

**Penulis:** pelaksana modul Disiplin, 11-12-2026.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501) · **[P]** prototipe v28 · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah 1 | `dis_pemeriksaan.indikasi_pidana TINYINT NOT NULL DEFAULT 0` [K]. Prototipe mewajibkan pilihan eksplisit "Tidak ada"/"Ada" tanpa nilai bawaan [P `needs()` t=3: `if(!f.pidana) m.push("indikasi pidana")`]; PRD §7.5 menyebut indikasi pidana **wajib**. Dengan DEFAULT 0, "belum dijawab" tersimpan sebagai "tidak ada", sehingga kelengkapan Tahap 3 tidak dapat mewajibkan jawaban. Kasusnya sama dengan `dis_verifikasi.benturan` (K-29, DBV-502). |
| Masalah 2 | `dis_analisis.usulan_tingkat` CHECK `('ringan','sedang','berat')` [K]. Prototipe dan PRD §7.5 Tahap 4 punya pilihan keempat **"Tidak terbukti"** [P `selF(c,"usul",["Ringan","Sedang","Berat","Tidak terbukti"])`]. Nilai itu tidak dapat disimpan; `NULL` sudah berarti "belum diisi". |
| Tidak bermasalah | `dis_ketentuan`, `dis_keputusan` (hasil `terbukti`/`tidak_terbukti`, snapshot FD-17), `dis_kasus.itikad_buruk*` (K-31 Tahap 5), parameter P02 (tenggat Tahap 5) sudah cukup untuk MAKE-506. |

## 1. Keadaan sekarang [K]

```sql
-- dis_pemeriksaan (DBV-501)
`indikasi_pidana` TINYINT NOT NULL DEFAULT 0,
CONSTRAINT `chk_dis_pemeriksaan_indikasi_pidana` CHECK (`indikasi_pidana` IN (0, 1))

-- dis_analisis (DBV-501)
`usulan_tingkat` VARCHAR(8) NULL DEFAULT NULL COMMENT 'ringan | sedang | berat',
CONSTRAINT `chk_dis_analisis_usulan_tingkat` CHECK (`usulan_tingkat` IS NULL OR `usulan_tingkat` IN ('ringan', 'sedang', 'berat'))
```

## 2. Usulan perubahan [V2]

```sql
-- 1. Indikasi pidana wajib dijawab (pola DBV-502)
ALTER TABLE `dis_pemeriksaan` MODIFY `indikasi_pidana` TINYINT NULL DEFAULT NULL
  COMMENT '0: tidak ada, 1: ada, NULL: belum dijawab';

-- 2. Usulan tingkat "Tidak terbukti" (VARCHAR(8) tidak muat 'tidak_terbukti' = 14 karakter)
ALTER TABLE `dis_analisis` DROP CHECK `chk_dis_analisis_usulan_tingkat`;   -- MariaDB: DROP CONSTRAINT
ALTER TABLE `dis_analisis` MODIFY `usulan_tingkat` VARCHAR(14) NULL DEFAULT NULL
  COMMENT 'ringan | sedang | berat | tidak_terbukti';
ALTER TABLE `dis_analisis` ADD CONSTRAINT `chk_dis_analisis_usulan_tingkat`
  CHECK (`usulan_tingkat` IS NULL OR `usulan_tingkat` IN ('ringan', 'sedang', 'berat', 'tidak_terbukti'));
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-14-100000_AlterDisPemeriksaanAnalisisDbv503.php`; migration DBV-501/502 tidak diedit. Bila langkah sesudah DROP CHECK gagal, kolom VARCHAR(8) + CHECK lama dipasang kembali; bila langkah 2 gagal, langkah 1 dikembalikan |
| CHECK `indikasi_pidana` | tetap `IN (0, 1)`; `NULL` lolos CHECK di MySQL 8.0 dan MariaDB 10.4 (sama dengan DBV-502) |
| Nama CHECK usulan | dipertahankan `chk_dis_analisis_usulan_tingkat` (drop lalu add ulang, nama sama) |
| `down()` | ditolak bila ada `indikasi_pidana IS NULL` atau `usulan_tingkat = 'tidak_terbukti'` (pola DBV-502 §3) |
| Data | tidak ada migrasi data; modul belum di `main`, belum ada baris nyata |
| Test | `tests/database/Disiplin/SkemaPemeriksaanAnalisisTest.php` (`#[Group('db-isolasi-penuh')]`): struktur sesudah `up()`, NULL tanpa bawaan dan domain CHECK ditegakkan (`indikasi_pidana` 2 dan `usulan_tingkat` 'bebas' ditolak, keempat tingkat diterima), `down()` menolak NULL / `tidak_terbukti`, siklus `down()`/`up()` |

## 3. Keputusan (register PRD §12, K-42): **A** untuk keduanya (Sahisnu, 14-12-2026)

| No | Pertanyaan | Opsi | Saran |
|---|---|---|---|
| 1 | Indikasi pidana Tahap 3: wajib dijawab eksplisit? | **A** seperti prototipe: tanpa nilai bawaan, Tahap 3 tidak bisa diselesaikan sebelum dijawab (perubahan 1). **B** bawaan "Tidak ada" (tanpa perubahan skema) | **A** (konsisten dengan K-29; indikasi pidana menentukan arah APIP/APH) |
| 2 | Usulan tingkat Tahap 4 "Tidak terbukti" | **A** tambah nilai `tidak_terbukti` (perubahan 2). **B** tanpa perubahan skema: usulan tingkat tidak wajib bila rekomendasi Tahap 3 "Tidak terbukti" dan disimpan `NULL` | **A** (sesuai prototipe dan PRD; `NULL` tetap berarti "belum diisi") |

Bila kedua jawaban **B**, MAKE-506 dapat dikerjakan tanpa DBV-503.

## 4. Dampak ke MAKE-506 sesudah disetujui [I]

- `AlurKasus` Tahap 3: baris `dis_pemeriksaan` dibuat dengan `indikasi_pidana = NULL`; `kurang.isian` memuat `indikasi_pidana`
  selama `NULL`; API `isian.pemeriksaan.indikasi_pidana` = `null` / `"tidak"` / `"ada"`.
- Tahap 4: `usulan_tingkat` ∈ `ringan|sedang|berat|tidak_terbukti`, wajib; Tahap 5 `hasil` tidak dibatasi oleh usulan (keputusan
  pejabat dapat berbeda dari usulan) [I].
- Buka kembali tidak berlaku untuk Tahap 3–5 (FD-20 hanya untuk kasus Tidak dilanjutkan).

## 5. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaPemeriksaanAnalisisTest` (struktur, domain CHECK, `down()` fail-closed, siklus `down()`/`up()`) | ✅ lolos (run 49199891684 @`cfbabf7`) |
| `SkemaDisiplinTest` dan `SkemaBenturanDisiplinTest` (siklus DBV-501/502 ikut melepas dan memasang ulang DBV-503) | ✅ lolos (run 49199891684 @`cfbabf7`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 49199891684 @`cfbabf7`) |

## 6. Checklist DB Validator

- [x] `indikasi_pidana` NULL tanpa bawaan; CHECK `IN (0, 1)` dipertahankan.
- [x] `usulan_tingkat` VARCHAR(14) + CHECK `chk_dis_analisis_usulan_tingkat` (nama sama) dengan `tidak_terbukti`.
- [x] Tanpa migrasi data; `down()` fail-closed.
- [x] Migration DBV-501/502 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4 (run 49199891684).
