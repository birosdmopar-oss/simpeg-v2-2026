# DB Validator Review: DBV-512, penandatangan sebenarnya Tahap 5 "pejabat definitif lain"

**Key review:** `DBV-512` (modul Disiplin Terintegrasi; K-58 butir J, keputusan Sahisnu 28-12-2026; PRD §7.5 Tahap 5).
**Branch:** `fitur/disiplin-dbv-511` (DBV-511..513 ditumpuk berurutan, dari `fitur/disiplin` @`aa886dcf`). Commit ini berisi
migration, test skema, dan dokumen ini; kode Tahap 5 yang memakai nilai baru dikerjakan sesudah DBV ini disetujui (STREAM 3).

**Status:** ⏳ Menunggu review WS-2 (DB Validator). Review migration + test + dokumen @`de3fc287`; CI hijau run 52302647118 @`f1605b43` (DBV-511..513 ditumpuk; migration tidak berubah sesudah commit review masing-masing).

**Migration:** `backend/app/Database/Migrations/2026-12-28-130000_AlterDisKeputusanPenandatanganDefinitifDbv512.php`
(`AlterDisKeputusanPenandatanganDefinitifDbv512`). **Test:** `backend/tests/database/Disiplin/SkemaPenandatanganDefinitifTest.php`
(+ penyesuaian satu assertion struktur di `SkemaKetentuanKeputusanTest`, karena DBV-504 kini diperlebar DBV-512).

**Penulis:** pelaksana modul Disiplin, 28-12-2026.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501..511) · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | Penandatangan sebenarnya Tahap 5 (DBV-504) hanya mengenal `plt` dan `plh` [K]. Keputusan juga dapat ditandatangani **pejabat definitif lain** yang bukan pejabat penetap hasil snapshot matriks (mis. pejabat definitif yang menjabat saat SK ditetapkan), dan aplikasi harus mencatat kenyataan sesuai SK (prinsip K-58). |
| Keputusan | Sahisnu (28-12-2026, K-58 butir J): tambah pilihan "pejabat definitif lain" selain Plt/Plh; nama dan jabatan sesuai SK. |
| Usulan | `penandatangan_sebagai` menerima `'definitif'`; nama dan jabatan tetap di `penandatangan` VARCHAR(150) yang sudah ada. |

## 1. Keadaan sekarang [K]

```sql
-- dis_keputusan (DBV-504)
`penandatangan` VARCHAR(150) NULL DEFAULT NULL COMMENT 'penandatangan sebenarnya bila bukan pejabat penetap',
`penandatangan_sebagai` VARCHAR(3) NULL DEFAULT NULL COMMENT 'plt | plh',
CONSTRAINT `chk_dis_keputusan_penandatangan_sebagai`
  CHECK (`penandatangan_sebagai` IS NULL OR `penandatangan_sebagai` IN ('plt', 'plh'))
```

## 2. Usulan perubahan [V2]

```sql
ALTER TABLE `dis_keputusan` DROP CONSTRAINT `chk_dis_keputusan_penandatangan_sebagai`;
ALTER TABLE `dis_keputusan` MODIFY `penandatangan_sebagai` VARCHAR(9) NULL DEFAULT NULL COMMENT 'plt | plh | definitif';
ALTER TABLE `dis_keputusan` ADD CONSTRAINT `chk_dis_keputusan_penandatangan_sebagai`
  CHECK (`penandatangan_sebagai` IS NULL OR `penandatangan_sebagai` IN ('plt', 'plh', 'definitif'));
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-28-130000_…Dbv512.php` (sesudah DBV-511 `2026-12-28-120000`); migration DBV-501..511 tidak diedit. Bila `MODIFY` atau `ADD CONSTRAINT` gagal sesudah `DROP`, kolom VARCHAR(3) dan CHECK lama dipasang kembali sebelum galat dilempar (pola DBV-503/505/510) |
| Kode nilai | `definitif` (9 karakter), sejalan dengan kode penuh lain di modul (`tidak_terbukti`, `penugasan_berisiko`) |
| Panjang | VARCHAR(9) = panjang `definitif`; tetap NULL tanpa bawaan (NULL = ditandatangani pejabat penetap hasil snapshot) |
| CHECK | nama tetap `chk_dis_keputusan_penandatangan_sebagai`; domain `plt`, `plh`, `definitif` |
| Pasangan | tetap aplikasi (DBV-504): bila `penandatangan_sebagai` diisi, `penandatangan` (nama dan jabatan sesuai SK) wajib saat Tahap 5 diselesaikan |
| Peringatan K-44 | Plt/Plh + hukuman sedang/berat menjadi **peringatan** (K-58 butir D, STREAM 2), bukan CHECK; `definitif` tidak memunculkan peringatan itu |
| Indeks | tidak ada; dibaca per `id_kasus` (PK) |
| `down()` | ditolak bila ada `penandatangan_sebagai = 'definitif'` (fail-closed); bila tidak ada, kolom dan CHECK kembali ke keadaan DBV-504 |
| Data | tanpa migrasi data; nilai lama (`plt`/`plh`/NULL) tetap sah; modul belum di `main` |
| Collation | kolom tetap mengikuti tabel (`utf8mb4_unicode_ci`) |

## 3. Pilihan rancangan [I]

| Opsi | Penilaian |
|---|---|
| **A (dipilih):** perlebar kolom + `definitif` di CHECK | Minimal; satu kolom status penandatangan untuk ketiga kemungkinan; mudah dilaporkan |
| B: kode pendek `def` tanpa perlebar kolom | Hanya ubah CHECK, tetapi kode tidak terbaca dan berbeda dari gaya kode modul |
| C: kolom terpisah `penandatangan_jabatan` | Nama dan jabatan sudah satu teks bebas di `penandatangan` (DBV-504); memisahkannya mengubah isian yang sudah disetujui tanpa kebutuhan |
| D: tanpa pilihan, cukup isi `penandatangan` dengan `penandatangan_sebagai` NULL | NULL berarti "pejabat penetap snapshot" (DBV-504); memakai NULL untuk pejabat lain mencampur dua arti |

## 4. Dampak ke kode (sesudah disetujui, STREAM 3)

- `PemeriksaanKeputusan`: domain isian `penandatangan_sebagai` + `definitif`; pasangan wajib tetap; peringatan Plt/Plh (K-58 butir D)
  tidak berlaku untuk `definitif`. DTO keputusan dan README kontrak diperbarui.
- FE Tahap 5: pilihan "Pejabat definitif lain" di samping Plt/Plh; label isian "Nama dan jabatan penandatangan (sesuai SK)".

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Nama CHECK tetap unik | ✅ dilepas lalu dipasang ulang dengan nama sama |
| `DROP CONSTRAINT` dan `MODIFY` kolom ber-CHECK | ✅ MySQL ≥ 8.0.19, MariaDB ≥ 10.2 (preseden DBV-503/505/510) |
| Data lama lolos CHECK baru | ✅ `plt`/`plh`/NULL tetap dalam domain |
| Test DBV-504 | ✅ assertion struktur "sesudah up" di `SkemaKetentuanKeputusanTest` kini VARCHAR(9) (keadaan penuh sesudah DBV-512); siklus DBV-504 tetap lolos karena `lepasSejak()` melepas DBV-512 lebih dulu |
| Urutan versi | ✅ `2026-12-28-130000` sesudah DBV-511 |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaPenandatanganDefinitifTest` (struktur VARCHAR(9) NULL + CHECK; `plt`/`plh`/`definitif`/NULL diterima; `pj` dan `penjabat` ditolak CHECK; `down()` fail-closed; siklus `down()`/`up()`) | ✅ lolos (run 52302647118 @`f1605b43`) |
| `SkemaKetentuanKeputusanTest` (DBV-504) dan test skema lain | ✅ lolos (run 52302647118 @`f1605b43`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 52302647118 @`f1605b43`) |

## 7. Checklist DB Validator

- [ ] `dis_keputusan.penandatangan_sebagai` VARCHAR(9) NULL, CHECK nama sama dengan domain `plt | plh | definitif`.
- [ ] Nama dan jabatan tetap di `penandatangan` VARCHAR(150); pasangan diperiksa aplikasi.
- [ ] Tanpa migrasi data; `down()` fail-closed; `up()` gagal tidak meninggalkan skema setengah jadi.
- [ ] Migration DBV-501..511 tidak diedit; urutan versi benar.
- [ ] CI hijau di MySQL 8.0 dan MariaDB 10.4.
