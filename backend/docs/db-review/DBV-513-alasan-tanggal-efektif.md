# DB Validator Review: DBV-513, alasan tanggal efektif yang berbeda dari hitungan

**Key review:** `DBV-513` (modul Disiplin Terintegrasi; K-58 butir F, keputusan Sahisnu 28-12-2026; PRD §7.7 Tahap 6).
**Branch:** `fitur/disiplin-dbv-511` (DBV-511..513 ditumpuk berurutan, dari `fitur/disiplin` @`aa886dcf`). Commit ini berisi
migration, test skema, dan dokumen ini; kode Tahap 6 yang memakai kolom ini dikerjakan sesudah DBV ini disetujui (STREAM 3).

**Status:** ⏳ Menunggu review WS-2 (DB Validator). Review migration + test + dokumen @`f1605b43`; CI hijau run 52302647118 @`f1605b43` (DBV-511..513 ditumpuk; migration tidak berubah sesudah commit review masing-masing).

**Migration:** `backend/app/Database/Migrations/2026-12-28-140000_AlterDisPenyampaianAlasanEfektifDbv513.php`
(`AlterDisPenyampaianAlasanEfektifDbv513`). **Test:** `backend/tests/database/Disiplin/SkemaAlasanTanggalEfektifTest.php`.

**Penulis:** pelaksana modul Disiplin, 28-12-2026.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501..512) · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | "Tetapkan tanggal efektif" (Tahap 6) selama ini memakai hasil hitungan apa adanya: hari kerja ke-15 (PNS) / ke-10 (PPPK) sejak diterima (`rencana_efektif`), atau tanggal berlaku putusan upaya administratif [K]. Prinsip K-58: aplikasi mencatat kenyataan sesuai dokumen, sehingga PIC dapat menetapkan tanggal lain; bila berbeda dari hitungan, alasan wajib dan tercatat. `dis_penyampaian` belum punya kolom alasan. |
| Keputusan | Sahisnu (28-12-2026, K-58 butir F): tanggal efektif terisi hasil hitungan, dapat diubah PIC sesuai dokumen; bila berbeda → alasan wajib + peringatan, tercatat di audit; bila butuh kolom alasan → DBV terpisah. |
| Usulan | `dis_penyampaian.alasan_tgl_efektif` VARCHAR(500) NULL sesudah `tgl_efektif`. |

## 1. Keadaan sekarang [K]

```sql
-- dis_penyampaian (DBV-501)
`rencana_efektif` DATE NULL DEFAULT NULL,
`tgl_efektif` DATE NULL DEFAULT NULL,
`tgl_akhir` DATE NULL DEFAULT NULL COMMENT 'efektif + masa',
```

Tanggal berlaku putusan ada di `dis_upaya_administratif.tgl_berlaku` [K], sehingga nilai hitungan selalu dapat diturunkan ulang.

## 2. Usulan perubahan [V2]

```sql
ALTER TABLE `dis_penyampaian`
  ADD COLUMN `alasan_tgl_efektif` VARCHAR(500) NULL DEFAULT NULL
    COMMENT 'alasan bila tanggal efektif yang ditetapkan PIC berbeda dari hitungan' AFTER `tgl_efektif`;
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-28-140000_…Dbv513.php` (sesudah DBV-512 `2026-12-28-130000`); migration DBV-501..512 tidak diedit |
| Panjang | VARCHAR(500), sama dengan kolom alasan/catatan lain modul (`dis_eksekusi.alasan_terlambat`, `dis_penutupan.catatan`) |
| Arti NULL | tanggal efektif sama dengan hitungan, atau belum ditetapkan |
| Wajib isi | ditegakkan aplikasi saat "Tetapkan tanggal efektif": bila tanggal berbeda dari hitungan, alasan wajib (kelengkapan, 422 `tahap_belum_lengkap`), disertai peringatan "pastikan sesuai dokumen" |
| Nilai hitungan | **tidak** disimpan sebagai kolom baru: diturunkan dari `rencana_efektif` atau `dis_upaya_administratif.tgl_berlaku` [I]; jejak perubahan (hitungan vs ditetapkan) tercatat di audit `dis_penyampaian` |
| Turunan | `tgl_akhir`, blokir (`dis_blokir`), riwayat hukdis (TMT), dan periode seharusnya (P09) mengikuti tanggal yang ditetapkan (kode, STREAM 3) |
| CHECK/indeks | tidak ada (teks bebas; dibaca per `id_kasus`) |
| `down()` | ditolak bila ada nilai non-NULL (fail-closed, pola DBV-504) |
| Data | tanpa migrasi data; modul belum di `main` |
| Collation | kolom baru mengikuti tabel (`utf8mb4_unicode_ci`) |

## 3. Pilihan rancangan [I]

| Opsi | Penilaian |
|---|---|
| **A (dipilih):** satu kolom alasan di `dis_penyampaian` | Minimal; alasan menempel pada tanggal efektif yang dijelaskannya |
| B: kolom alasan + kolom `tgl_efektif_hitungan` | Nilai hitungan dapat diturunkan dari kolom yang ada; menyimpannya menambah risiko tidak sinkron |
| C: simpan alasan hanya di `dis_tahap_log.catatan` | Catatan log bersifat ringkas dan untuk perpindahan tahap; tidak terbaca sebagai isian Tahap 6 |
| D: pakai `alasan_terlambat` di `dis_eksekusi` | Kolom itu milik Tahap 8 (periode realisasi); mencampur arti dua tahap |

## 4. Dampak ke kode (sesudah disetujui, STREAM 3)

- `PenyampaianPenutupan` "Tetapkan tanggal efektif": isian tanggal efektif terisi hitungan, dapat diubah; beda dari hitungan → alasan
  wajib + peringatan; `tgl_akhir`, blokir, riwayat, periode seharusnya mengikuti tanggal yang ditetapkan; audit mencatat nilai
  hitungan dan nilai yang ditetapkan. Model `DisPenyampaianModel::$allowedFields` + `alasan_tgl_efektif`. DTO dan README kontrak.
- FE panel Tahap 6: isian tanggal efektif yang dapat diubah, peringatan, dan isian alasan.

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Nama kolom tidak bentrok | ✅ `alasan_tgl_efektif` belum ada di `dis_penyampaian` |
| `ADD COLUMN … AFTER` | ✅ MySQL 8.0 dan MariaDB 10.4 (preseden DBV-504/505) |
| Urutan versi | ✅ `2026-12-28-140000` sesudah DBV-512; `lepasSejak()` test DBV-501..512 ikut melepas DBV-513 lebih dulu |
| Test DBV-501 | ✅ collation kolom string `dis_penyampaian` tetap `utf8mb4_unicode_ci` (kolom baru mengikuti tabel) |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaAlasanTanggalEfektifTest` (struktur + urutan `AFTER tgl_efektif`; NULL tanpa bawaan; 500 karakter multibyte; `down()` fail-closed; siklus `down()`/`up()`) | ✅ lolos (run 52302647118 @`f1605b43`) |
| Test skema DBV-501..512 | ✅ lolos (run 52302647118 @`f1605b43`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 52302647118 @`f1605b43`) |

## 7. Checklist DB Validator

- [ ] `dis_penyampaian.alasan_tgl_efektif` VARCHAR(500) NULL sesudah `tgl_efektif`, tanpa CHECK.
- [ ] Nilai hitungan tidak disimpan (diturunkan dari kolom yang ada); wajib alasan ditegakkan aplikasi.
- [ ] Tanpa migrasi data; `down()` fail-closed.
- [ ] Migration DBV-501..512 tidak diedit; urutan versi benar.
- [ ] CI hijau di MySQL 8.0 dan MariaDB 10.4.
