# DB Validator Review: DBV-511, seed jenis hukuman b1/b2/b3/pb2/pb3 berdampak keuangan

**Key review:** `DBV-511` (modul Disiplin Terintegrasi; K-45 diputuskan Sahisnu 28-12-2026, K-58 butir A; PRD §7.7 Tahap 8 dan §7.9
Kasus Berdampak Keuangan). **Seed saja**, tanpa ubah struktur (pola DBV-507).
**Branch:** `fitur/disiplin-dbv-511` (dari `fitur/disiplin` @`aa886dcf`). Commit ini berisi migration, test, dan dokumen ini.

**Status:** ✅ APPROVE WS-2 (DB Validator) @`01310461`, 28-12-2026, dengan syarat CI commit itu hijau: run 52329517468 @`01310461` ✅. Digabung ke `fitur/disiplin`; ke `main` bersama seluruh modul (M8, PR #49). Syarat persetujuan: baris yang dilewati karena nama/nilai sudah diubah ditulis ke log migration — ditambahkan sesudah persetujuan di `69cc9253` (CI hijau run 52329761071; migration @`01310461` tidak berubah selain penambahan log dan test-nya).

**Migration:** `backend/app/Database/Migrations/2026-12-28-120000_SeedDisJenisHukumanKeuanganDbv511.php`
(`SeedDisJenisHukumanKeuanganDbv511`). **Test:** `backend/tests/database/Disiplin/SkemaJenisHukumanKeuanganTest.php`.

**Penulis:** pelaksana modul Disiplin, 28-12-2026.

**Label sumber:** **[K]** DDL/seed yang sudah ada (DBV-501..510) · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | Seed DBV-501 (dari prototipe) menandai lima jenis hukuman berat **tanpa** dampak keuangan (`berdampak_keuangan = 0`, `keterangan_keuangan` NULL) [K], padahal kelimanya mengubah tunjangan atau menghentikan gaji. Akibatnya kasus dengan jenis itu melewati Tahap 8 dan tidak masuk cakupan Biro Keuangan (K-45). |
| Keputusan | Sahisnu (28-12-2026): b1, b2, b3, pb2, pb3 berdampak keuangan, dengan teks dampak yang ditetapkan (§2). |
| Usulan | Migration seed baru (migration DBV-501 tidak diedit) yang hanya mengubah baris yang masih bernilai seed lama. |

## 1. Keadaan sekarang [K]

Seed `dis_jenis_hukuman` DBV-501 (`SeedMasterDisiplin::JENIS_HUKUMAN`), kunci unik `uk_dis_jenis_hukuman_untuk_nama` (`untuk`, `nama`):

| Kode | `untuk` | `nama` | `berdampak_keuangan` | `keterangan_keuangan` |
|---|---|---|---|---|
| b1 | PNS | Penurunan jabatan setingkat lebih rendah selama 12 bulan | 0 | NULL |
| b2 | PNS | Pembebasan dari jabatan menjadi pelaksana selama 12 bulan | 0 | NULL |
| b3 | PNS | Pemberhentian dengan hormat tidak atas permintaan sendiri sebagai PNS | 0 | NULL |
| pb2 | PPPK | Pemutusan hubungan perjanjian kerja dengan hormat tidak atas permintaan sendiri | 0 | NULL |
| pb3 | PPPK | Pemutusan hubungan perjanjian kerja tidak dengan hormat | 0 | NULL |

## 2. Usulan perubahan [V2]

```sql
-- Untuk setiap baris di bawah, HANYA bila masih bernilai seed lama:
UPDATE `dis_jenis_hukuman`
   SET `berdampak_keuangan` = 1, `keterangan_keuangan` = :teks, `updated_at` = UTC_NOW
 WHERE `untuk` = :untuk AND `nama` = :nama AND `berdampak_keuangan` = 0 AND `keterangan_keuangan` IS NULL;
```

| Kode | `keterangan_keuangan` baru (teks keputusan Sahisnu) |
|---|---|
| b1 | Tunjangan kinerja disesuaikan dengan kelas jabatan yang lebih rendah selama 12 bulan |
| b2 | Tunjangan jabatan dihentikan dan tunjangan kinerja disesuaikan dengan jabatan pelaksana selama 12 bulan |
| b3 | Gaji dan tunjangan dihentikan sejak pemberhentian berlaku |
| pb2 | Gaji dan tunjangan dihentikan sejak pemutusan hubungan perjanjian kerja berlaku |
| pb3 | Gaji dan tunjangan dihentikan sejak pemutusan hubungan perjanjian kerja berlaku |

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-28-120000_SeedDisJenisHukumanKeuanganDbv511.php` (sesudah DBV-510 `2026-12-28-110000`); migration DBV-501..510 tidak diedit. Kelima UPDATE dalam satu transaksi |
| Pengenal baris | kunci unik `untuk` + `nama` seed DBV-501 (tabel tidak punya kolom kode); id tidak dipakai karena bisa berbeda antarlingkungan |
| Ubahan Super Admin | baris yang `berdampak_keuangan` atau `keterangan_keuangan`-nya sudah diubah (atau `nama`-nya diganti) **dilewati**, tidak ditimpa (pola DBV-507) |
| `up()` | idempoten: menjalankan ulang tidak mengubah apa pun karena syarat nilai lama tidak terpenuhi lagi |
| `down()` | mengembalikan `0`/NULL hanya pada baris yang masih bernilai DBV-511 persis. **Ditolak** (fail-closed) bila ada `dis_keputusan` (snapshot FD-17) atau `dis_upaya_administratif` (simpanan semula DBV-506) yang memakai salah satu jenis itu dengan dampak keuangan = 1: kasus itu sudah dialirkan ke Tahap 8 dan cakupan Biro Keuangan menurut nilai baru, sehingga master tidak boleh diam-diam kembali bertentangan |
| Snapshot kasus | tidak diubah: `dis_keputusan.hk_berdampak_keuangan`/`dampak_keuangan` diambil saat snapshot Tahap 5 (FD-17). Kasus yang sudah melewati Tahap 5 sebelum DBV-511 tetap memakai snapshot lamanya; PIC dapat menyesuaikan lewat isian "Berdampak keuangan?" Tahap 5 (K-58 butir E) atau koreksi FD-21 [I] |
| Teks bawaan Tahap 5 | `PemeriksaanKeputusan::dampakBawaan()` sudah memakai `keterangan_keuangan` untuk jenis tanpa persen tunkin, jadi teks di atas langsung menjadi isian awal "Dampak keuangan" tanpa ubah kode |
| Data | modul belum di `main`; belum ada kasus nyata |

## 3. Pilihan rancangan [I]

| Opsi | Penilaian |
|---|---|
| **A (dipilih):** migration seed bersyarat nilai lama | Ubahan Super Admin aman; dapat dijalankan di lingkungan yang sudah berisi data; tercatat di riwayat migration |
| B: edit seed DBV-501 | Dilarang (migration di `fitur/disiplin`/`main` tidak diedit); lingkungan yang sudah migrate tidak ikut berubah |
| C: biarkan Super Admin mengubah lewat Pengaturan | Bergantung langkah manual per lingkungan; keputusan K-45 tidak tercatat di skema |
| D: `down()` tanpa syarat | Dapat membuat master bertentangan dengan kasus yang sudah dialirkan ke Tahap 8; tidak dipilih |

## 4. Dampak ke kode

- Tidak ada perubahan kode untuk seed ini. Kasus baru dengan jenis b1/b2/b3/pb2/pb3 masuk Tahap 8 dan cakupan Biro Keuangan sesudah
  migration dijalankan.
- Istilah status Biro Keuangan menurut atribut jenis (persen tunkin → "Potongan berjalan"; bermasa tanpa persen → "Penyesuaian
  berjalan"; tanpa masa → "Gaji dan tunjangan dihentikan") dikerjakan STREAM 2 (K-58 butir B), bukan bagian DBV ini.

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Kunci unik `untuk` + `nama` | ✅ `uk_dis_jenis_hukuman_untuk_nama` [K]; satu UPDATE mengenai paling banyak satu baris |
| Panjang teks | ✅ teks terpanjang 103 karakter ≤ `keterangan_keuangan` VARCHAR(255) |
| CHECK `berdampak_keuangan` IN (0, 1) | ✅ nilai 1 dalam domain |
| Urutan versi | ✅ `2026-12-28-120000` sesudah DBV-510 `2026-12-28-110000`; `lepasSejak()` test DBV-501..510 ikut melepas DBV-511 lebih dulu (down() lolos selama tidak ada kasus bergantung) |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaJenisHukumanKeuanganTest` (kelima baris bernilai baru; teguran tidak tersentuh; `up()` idempoten; ubahan Super Admin tidak ditimpa saat `up()` maupun `down()`; `down()` ditolak bila keputusan kasus bergantung dan lolos bila PIC menandai tanpa dampak; siklus `down()`/`up()`) | ✅ lolos (run 52302647118 @`f1605b43`) |
| Test skema DBV-501..510 (siklus ikut melepas dan memasang ulang DBV-511) | ✅ lolos (run 52302647118 @`f1605b43`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 52302647118 @`f1605b43`) |

## 7. Checklist DB Validator

- [x] Kelima baris b1/b2/b3/pb2/pb3 → `berdampak_keuangan = 1` + teks keputusan Sahisnu, hanya bila masih bernilai seed lama.
- [x] Ubahan Super Admin tidak ditimpa; `up()` idempoten.
- [x] `down()` hanya mengembalikan baris bernilai DBV-511 dan fail-closed bila ada kasus bergantung.
- [x] Migration DBV-501..510 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4.
