# DB Validator Review: DBV-503 (USULAN), `indikasi_pidana` NULL dan usulan tingkat "Tidak terbukti"

**Key review:** `DBV-503` (modul Disiplin Terintegrasi; kode `MAKE-506`, PRD §7.5).
**Branch:** `fitur/disiplin-make-506` (dari `fitur/disiplin-cr-262`). Dokumen ini **usulan**: belum ada migration, belum ada
perubahan kode. MAKE-506 (BE Tahap 3–5) **ditahan** sampai usulan ini diputuskan Sahisnu dan disetujui DB Validator.

**Status:** ⏳ USULAN, menunggu keputusan Sahisnu (opsi di §3) lalu review DB Validator.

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
| Migration | satu berkas baru `2026-12-1x-100000_AlterDisPemeriksaanAnalisisDbv503.php`; migration DBV-501/502 tidak diedit |
| CHECK `indikasi_pidana` | tetap `IN (0, 1)`; `NULL` lolos CHECK di MySQL 8.0 dan MariaDB 10.4 (sama dengan DBV-502) |
| Nama CHECK usulan | dipertahankan `chk_dis_analisis_usulan_tingkat` (drop lalu add ulang, nama sama) |
| `down()` | ditolak bila ada `indikasi_pidana IS NULL` atau `usulan_tingkat = 'tidak_terbukti'` (pola DBV-502 §3) |
| Data | tidak ada migrasi data; modul belum di `main`, belum ada baris nyata |
| Test | `tests/database/Disiplin/SkemaPemeriksaanAnalisisTest.php` (`#[Group('db-isolasi-penuh')]`): NULL diterima, nilai di luar domain ditolak CHECK, `down()` menolak data yang tidak bisa dikembalikan, `up()` ulang idempoten |

## 3. Keputusan yang diminta (register PRD §12, usulan K-42)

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
