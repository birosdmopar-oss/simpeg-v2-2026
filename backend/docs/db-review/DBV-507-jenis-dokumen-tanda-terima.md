# DB Validator Review: DBV-507, jenis dokumen tanda terima pengajuan upaya administratif (seed)

**Key review:** `DBV-507` (modul Disiplin Terintegrasi; `MAKE-516`, keputusan Sahisnu 24-12-2026 atas kontrak beku MAKE-516:
opsi A; PRD §6.1 `POST saya/keputusan/{id}/upaya-administratif`, §7.8 AC-D08.1–AC-D08.2).
**Branch:** `fitur/disiplin-make-516` (dari merge CR-269 @`384cd866`). Commit ini berisi migration seed, test, dan dokumen ini;
kode bisnis yang memakai D6.5 ada di commit sesudahnya (digabung sesudah persetujuan DBV-507).

**Status:** ✅ APPROVE WS-2 (DB Validator) @`88373f7f`, 24-12-2026. Digabung ke `fitur/disiplin` bersama MAKE-516; ke `main`
bersama seluruh modul (M8, PR #49).

**Migration:** `backend/app/Database/Migrations/2026-12-24-100000_SeedDisJenisDokumenDbv507.php`
(`SeedDisJenisDokumenDbv507`). **Test:** `backend/tests/database/Disiplin/SkemaJenisDokumenTandaTerimaTest.php`.

**Penulis:** pelaksana modul Disiplin, 24-12-2026.

**Label sumber:** **[K]** seed/DDL yang sudah ada (DBV-501) · **[P]** prototipe v31 · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | Form pengajuan keberatan/banding oleh terlapor memuat **dua berkas terpisah**: salinan surat keberatan/banding (PDF) dan tanda terima pengajuan (PDF/JPG/PNG) [P `vKeberatan()`; PRD §6.1]. Seed `dis_jenis_dokumen` hanya punya satu kode untuk keduanya: **D6.2** "Salinan surat keberatan/banding dan tanda terima" [K]. Dua berkas dengan satu kode akan menjadi "versi 1" dan "versi 2" dari dokumen yang sama, padahal isinya berbeda. |
| Keputusan (Sahisnu, 24-12-2026) | **Opsi A**: tambah **D6.5** "Tanda terima pengajuan upaya administratif"; nama D6.2 menjadi "Salinan surat keberatan/banding". |
| Struktur | Tidak berubah (hanya baris seed). |

## 1. Keadaan sekarang [K]

```sql
-- dis_jenis_dokumen (DBV-501): PK kode VARCHAR(5), nama VARCHAR(255), tahap TINYINT NULL (1..9), jalur VARCHAR(10), order SMALLINT, status
-- seed DBV-501 (urutan `order` 1..23): … D6.1 (14), D6.2 (15), D6.3 (16), D6.4 (17, kode_etik), D7.1 (18) …
('D6.2', 'Salinan surat keberatan/banding dan tanda terima', 6, 'semua')
```

## 2. Usulan perubahan [V2]

```sql
-- up(), satu transaksi; ditolak bila D6.5 sudah ada
INSERT INTO dis_jenis_dokumen (kode, nama, tahap, jalur, `order`, status, created_at)
VALUES ('D6.5', 'Tanda terima pengajuan upaya administratif', 6, 'semua',
        (SELECT MAX(`order`) FROM dis_jenis_dokumen WHERE tahap = 6), 1, UTC_TIMESTAMP());
UPDATE dis_jenis_dokumen SET nama = 'Salinan surat keberatan/banding', updated_at = UTC_TIMESTAMP()
 WHERE kode = 'D6.2' AND nama = 'Salinan surat keberatan/banding dan tanda terima';

-- down(), satu transaksi; ditolak bila D6.5 sudah dipakai dis_dokumen
DELETE FROM dis_jenis_dokumen WHERE kode = 'D6.5';
UPDATE dis_jenis_dokumen SET nama = 'Salinan surat keberatan/banding dan tanda terima', updated_at = UTC_TIMESTAMP()
 WHERE kode = 'D6.2' AND nama = 'Salinan surat keberatan/banding';
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-24-100000_SeedDisJenisDokumenDbv507.php` (sesudah DBV-506 `2026-12-15-100000`); migration seed DBV-501 tidak diedit (konstanta `JENIS_DOKUMEN` tetap 23 baris) |
| `order` D6.5 | = `order` terbesar baris tahap 6 (D6.4 = 17). Daftar jenis dokumen diurut `order`, lalu `kode` (`ReferensiDisiplin`), jadi D6.5 tampil sesudah D6.4 tanpa menggeser `order` baris lain yang dapat sudah diatur Super Admin; tanpa baris tahap 6 = `order` terbesar + 1 |
| Nama D6.2 | diganti **hanya bila** masih nilai seed DBV-501; nama yang sudah diubah Super Admin tidak ditimpa. `down()` mengembalikan nama hanya bila masih nilai DBV-507 |
| Fail-closed | `up()` ditolak bila D6.5 sudah ada (tidak ditimpa diam-diam); `down()` ditolak selama `dis_dokumen.kode = 'D6.5'` ada (FK `fk_kode_ddk_to_dis_jenis_dokumen` juga menolak) |
| Kode lain | tidak berubah. D6.2 tetap dokumen salinan pengajuan (dipakai Tahap 6 fase masa: kelengkapan putusan `D6.2` + `D6.3`, MAKE-508); D6.5 **tidak** menjadi dokumen wajib "Tetapkan tanggal efektif" untuk upaya yang dicatat PIC (asumsi 3 MAKE-516, disetujui) |
| Data | tidak ada migrasi data; modul belum di `main`. Dokumen D6.2 yang sudah diunggah (bila ada di lingkungan uji) tetap D6.2 |
| Collation | baris baru mengikuti tabel (`utf8mb4_unicode_ci`, DBV-501) |

## 3. Pilihan rancangan

| Opsi | Penilaian |
|---|---|
| **A (dipilih Sahisnu):** kode baru D6.5 + ganti nama D6.2 | Dua berkas, dua kode; versi tetap bermakna (FD-09); sesuai form v31 dan PRD §6.1 |
| B: satu berkas gabungan D6.2 | Tanpa DBV, tetapi menyimpang dari dua isian form v31/PRD |
| C: ubah seed DBV-501 | Melanggar aturan "migration yang sudah ada tidak diedit" |
| D: geser `order` D7.1..DK.2 + 1 | Menyentuh 6 baris lain yang dapat sudah diatur Super Admin; tidak perlu karena urutan sekunder `kode` |

## 4. Dampak ke kode sesudah disetujui (MAKE-516)

- `POST saya/keputusan/{id}/upaya-administratif`: `salinan_surat` → D6.2, `tanda_terima` → D6.5 (`diunggah_peran = terlapor`).
- `GET referensi` / `pengaturan/jenis-dokumen`: 24 baris (test `PengaturanDisiplinTest`, `SkemaDisiplinTest` disesuaikan).
- FE (MAKE-509): label D6.2/D6.5 dari `referensi.jenis_dokumen`.

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Kode `D6.5` belum ada di seed DBV-501 | ✅ (D6.1..D6.4) |
| `kode` VARCHAR(5) cukup | ✅ (`D6.5` = 4 karakter) |
| CHECK `tahap` 1..9, `jalur`, `status` | ✅ (6, `semua`, 1) |
| Urutan versi | ✅ `2026-12-24-100000` sesudah DBV-506 `2026-12-15-100000`; `lepasSejak()` test DBV-501..506 ikut melepas DBV-507 lebih dulu (down() lolos karena tanpa dokumen D6.5) |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaJenisDokumenTandaTerimaTest` (seed sesudah up: D6.5 tahap 6/semua/status 1, urutan tampil D6.1..D6.5, nama D6.2 baru, 24 baris; up() kedua ditolak; down() ditolak bila D6.5 dipakai; siklus down()/up(); nama D6.2 buatan Super Admin tidak ditimpa up()/down()) | ✅ lolos (run 51569975391 @`f4a423d6`; ulang bersama kode MAKE-516 run 51574529925 @`cab81b1d`) |
| `SkemaDisiplinTest`, `PengaturanDisiplinTest` (24 jenis dokumen) dan siklus DBV-501..506 | ✅ lolos (run 51569975391 @`f4a423d6`; ulang bersama kode MAKE-516 run 51574529925 @`cab81b1d`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 51569975391 @`f4a423d6`; ulang bersama kode MAKE-516 run 51574529925 @`cab81b1d`) |

## 7. Checklist DB Validator

- [x] D6.5 "Tanda terima pengajuan upaya administratif" (tahap 6, jalur `semua`, status 1), `order` = `order` terbesar tahap 6.
- [x] Nama D6.2 → "Salinan surat keberatan/banding" hanya bila masih nilai seed; nama buatan Super Admin tidak ditimpa.
- [x] up() fail-closed bila D6.5 sudah ada; down() fail-closed bila D6.5 dipakai; keduanya satu transaksi.
- [x] Migration seed DBV-501 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4 (developer: run 51569975391 ✅, run 51574529925 ✅).
