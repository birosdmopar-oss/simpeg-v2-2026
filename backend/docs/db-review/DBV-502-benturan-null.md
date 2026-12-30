# DB Validator Review: DBV-502, `dis_verifikasi.benturan` menjadi NULL (K-29)

**Key review:** `DBV-502` (modul Disiplin Terintegrasi; kode `MAKE-504`, keputusan register PRD K-29).
**Branch:** `fitur/disiplin-dbv-502` dari `fitur/disiplin-cr-259` → `fitur/disiplin` (bukan `main`; modul digabung ke `main` bersama seluruh irisan, M8).

**Alur:** PR akhir modul `[CR][DBV] Modul Disiplin Terintegrasi` (PR #49, draft). DB Validator me-review dokumen dan migration
di branch ini; sesudah approve, branch digabung ke `fitur/disiplin` dan status di bawah diperbarui.

**Status:** ✅ APPROVE WS-2 (DB Validator) @`ffebabf`, 11-12-2026. CI hijau @`72f5024` (kode sama; `ffebabf` hanya dokumen).
Digabung ke `fitur/disiplin`; ke `main` bersama seluruh modul (M8, PR #49).

**Penulis:** pelaksana modul Disiplin, 11-12-2026.

**Dasar:** keputusan Sahisnu 11-12-2026 atas asumsi [I] MAKE-504 poin 1: "Benturan kepentingan wajib dipilih eksplisit, seperti
prototipe (pilihan tanpa nilai bawaan, Tahap 2 tidak bisa diselesaikan sebelum dijawab)" → PRD v1.2 §12 K-29.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501) · **[V2]** keputusan v2 di perubahan ini · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | DBV-501 §3.3 membuat `dis_verifikasi.benturan TINYINT NOT NULL DEFAULT 0` [K]. Baris verifikasi dibuat saat Tahap 2 dimulai, sehingga pernyataan "belum dijawab" tersimpan sebagai 0 = "tidak". Kelengkapan Tahap 2 tidak dapat mewajibkan jawaban eksplisit. |
| Skema berubah | **Satu kolom:** `benturan` → `TINYINT NULL DEFAULT NULL`, COMMENT `'0: tidak, 1: ada, NULL: belum dijawab (K-29)'`. Tanpa kolom/tabel baru, tanpa perubahan CHECK/FK/indeks. |
| Migration | `2026-12-11-100000_AlterDisVerifikasiBenturanNull.php` (`up` MODIFY NULL; `down` MODIFY NOT NULL DEFAULT 0, **ditolak** bila ada baris NULL). Migration DBV-501 tidak diedit. |
| Data | Tidak ada migrasi data. Baris yang sudah ada tetap 0/1 (arti tidak berubah). Lingkungan nyata belum menjalankan DBV-501 (modul belum di `main`), jadi tidak ada baris lama yang terdampak. |

## 1. Keadaan sekarang [K]

```sql
`benturan` TINYINT NOT NULL DEFAULT 0,
CONSTRAINT `chk_dis_verifikasi_benturan` CHECK (`benturan` IN (0, 1))
```

Layanan `AlurKasus` mengisi `benturan = 0` saat membuat/mengosongkan baris verifikasi (Tahap 2 dimulai, buka kembali FD-20).

## 2. Perubahan [V2]

```sql
ALTER TABLE `dis_verifikasi` MODIFY `benturan` TINYINT NULL DEFAULT NULL
  COMMENT '0: tidak, 1: ada, NULL: belum dijawab (K-29)';
```

| Pokok | Keputusan |
|---|---|
| Domain | `NULL` belum dijawab · `0` tidak ada benturan · `1` ada benturan |
| CHECK | `chk_dis_verifikasi_benturan` `IN (0, 1)` **tetap**; `NULL` lolos CHECK (UNKNOWN ≠ FALSE) di MySQL 8.0 dan MariaDB 10.4 |
| Nilai bawaan | `NULL` (tanpa bawaan); layanan menulis `NULL` saat Tahap 2 dimulai dan saat buka kembali |
| Kelengkapan | `selesaikan` Tahap 2 → 422 `tahap_belum_lengkap` dengan `kurang.isian` memuat `benturan` selama `NULL` |
| API | `isian.verifikasi.benturan` = `null` / `"tidak"` / `"ada"`; PATCH `isian` menerima `null` untuk mengosongkan |
| Tipe kolom | Tetap `TINYINT` (bukan `TINYINT(1)`/BOOLEAN) mengikuti konvensi DBV-501 §1 |

## 3. down() [V2]

`down()` mengembalikan `TINYINT NOT NULL DEFAULT 0` **hanya bila tidak ada baris `benturan IS NULL`**; selain itu ditolak dengan
`RuntimeException`, agar "belum dijawab" tidak diam-diam berubah menjadi "tidak" (pola DBV-501 `AlterInboxModulDisiplin::down()`).
Bila rollback memang diperlukan, PIC menjawab pernyataan pada kasus terkait lebih dulu, atau DB Validator memutuskan pengisian
manual.

## 4. Dampak & risiko

| Hal | Penilaian |
|---|---|
| Lock / durasi | MODIFY NULL-ability pada InnoDB = rebuild tabel (MySQL 8.0 `ALGORITHM=INPLACE`; MariaDB 10.4 dapat memakai COPY). Tabel baru, nol atau sangat sedikit baris → sesaat |
| Kode lain | Hanya modul Disiplin yang membaca `dis_verifikasi` (MAKE-504 `AlurKasus`, `KasusDisiplin`) |
| Laporan (MAKE-510) | Agregat benturan menghitung `benturan = 1`; `NULL` hanya mungkin pada kasus Tahap 2 yang masih berjalan [I] |
| Urutan migration | Sesudah `2026-12-10-100200_SeedMasterDisiplin` (DBV-501) dan sesudah migration terakhir di `main` saat ini (`2026-12-09-100000`) |

## 5. Pra-cek baca-saja (sebelum migration di lingkungan nyata)

```sql
SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'dis_verifikasi' AND COLUMN_NAME = 'benturan';
-- harapan sebelum: tinyint, NO, 0

SELECT benturan, COUNT(*) FROM dis_verifikasi GROUP BY benturan;   -- informasi saja; tidak ada data yang diubah
```

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaBenturanDisiplinTest::testBenturanNullTanpaNilaiBawaanDanCheckTetap` (IS_NULLABLE YES, bawaan NULL, CHECK tetap) | ✅ lolos (run 48709555445 @`72f5024`) |
| `SkemaBenturanDisiplinTest::testDownLaluUpKembali` (`db-isolasi-penuh`) | ✅ lolos (run 48709555445 @`72f5024`) |
| `SkemaDisiplinTest` (siklus down/up DBV-501 ikut melepas dan memasang ulang DBV-502) | ✅ lolos (run 48709555445 @`72f5024`) |
| `KasusDisiplinTest` (K-29: Tahap 2 dimulai dengan `benturan` null; selesaikan tanpa jawaban → `kurang.isian` `benturan`; buka kembali mengosongkan) | ✅ lolos (run 48709555445 @`72f5024`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 48709555445 @`72f5024`) |

## 7. Checklist DB Validator

- [x] Kolom NULL tanpa bawaan sesuai K-29; COMMENT menjelaskan domain.
- [x] CHECK `IN (0, 1)` dipertahankan.
- [x] Tanpa migrasi data; arti 0/1 lama tidak berubah.
- [x] `down()` fail-closed bila ada NULL.
- [x] Migration DBV-501 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4 (run 48709555445).
