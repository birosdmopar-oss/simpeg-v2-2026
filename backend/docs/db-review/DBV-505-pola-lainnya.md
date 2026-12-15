# DB Validator Review: DBV-505, uraian pola "Di luar Tabel 1 (lainnya)" dan keterkaitan "Tidak terkait Tabel 1"

**Key review:** `DBV-505` (modul Disiplin Terintegrasi; PRD §7.3 Tahap 2 dan §7.4 Tahap 3; keputusan K-46, masukan PIC SDMO).
**Branch:** `fitur/disiplin-dbv-505` (bercabang dari `fitur/disiplin` @`0f6a814c`). Isi: migration, test skema, dan dokumen ini.
Kode aplikasi BE/FE untuk pola lainnya dikerjakan di MAKE-514 sesudah persetujuan ini.

**Status:** ✅ APPROVE WS-2 (DB Validator) @`85571c47`, 15-12-2026. Digabung ke `fitur/disiplin`; ke `main` bersama seluruh modul (M8, PR #49). CI hijau run 49274809047 @`aded14ea`.

**Migration:** `backend/app/Database/Migrations/2026-12-14-120000_AlterDisPolaLainnyaDbv505.php`
(`AlterDisPolaLainnyaDbv505`). **Test:** `backend/tests/database/Disiplin/SkemaPolaLainnyaTest.php`.

**Penulis:** pelaksana modul Disiplin, 14-12-2026.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501/503) · **[SK]** SK Sesmen 116/2026 · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | Kode pola `0` ("Tidak terkait Tabel 1") sudah ada di `dis_verifikasi.pola_perkiraan` dan `dis_pemeriksaan.pola_utama` [K], tetapi perbuatannya tidak tercatat. Laporan/dashboard tidak dapat menampilkan "Di luar Tabel 1" beserta daftar uraiannya. `dis_pemeriksaan.keterkaitan` hanya menerima `sangat_kuat`, `kuat`, `pendukung` [K], sehingga kasus pola lainnya terpaksa diberi kategori keterkaitan Tabel 1 yang tidak berlaku. |
| Keputusan (K-46) | Pertahankan 13 pola; label kode 0 menjadi **"Di luar Tabel 1 (lainnya)"**; bila dipilih, **uraian perbuatan wajib** (teks, maks. 200 karakter), di Tahap 2 (perkiraan pola) dan Tahap 3 (pola utama). Saran Tabel 1 tidak ditampilkan, ketentuan diisi manual, dan kategori keterkaitan = **"Tidak terkait Tabel 1"**. |
| Dasar | SK 116 Lampiran huruf B dan huruf C angka 2 huruf a–b [SK]: Tabel 1 hanya alat bantu identifikasi awal. Modul menangani **semua** pelanggaran disiplin, tidak hanya yang terkait perdagangan pengaruh. |
| Kode pola | tidak berubah: `TINYINT` 0..13 dan CHECK `BETWEEN 0 AND 13` [K] tetap; hanya label kode 0 (aplikasi) yang berubah. |

## 1. Keadaan sekarang [K]

```sql
-- dis_verifikasi (DBV-501)
`pola_perkiraan` TINYINT NULL DEFAULT NULL COMMENT '0 = tidak terkait, 1..13 pola SK',
CONSTRAINT `chk_dis_verifikasi_pola_perkiraan` CHECK (`pola_perkiraan` IS NULL OR `pola_perkiraan` BETWEEN 0 AND 13),

-- dis_pemeriksaan (DBV-501)
`pola_utama` TINYINT NULL DEFAULT NULL,
`pola_pendukung` VARCHAR(40) NULL DEFAULT NULL COMMENT 'kode pola dipisah koma (Q3)',
`keterkaitan` VARCHAR(12) NULL DEFAULT NULL COMMENT 'sangat_kuat | kuat | pendukung',
CONSTRAINT `chk_dis_pemeriksaan_pola_utama` CHECK (`pola_utama` IS NULL OR `pola_utama` BETWEEN 0 AND 13),
CONSTRAINT `chk_dis_pemeriksaan_keterkaitan` CHECK (`keterkaitan` IS NULL OR `keterkaitan` IN ('sangat_kuat', 'kuat', 'pendukung')),
```

## 2. Usulan perubahan [V2]

```sql
-- 1. Uraian perkiraan pola lainnya, Tahap 2
ALTER TABLE `dis_verifikasi`
  ADD COLUMN `pola_lainnya_uraian` VARCHAR(200) NULL DEFAULT NULL
    COMMENT 'uraian perbuatan bila pola = 0 (di luar Tabel 1)' AFTER `pola_perkiraan`,
  ADD CONSTRAINT `chk_dis_verifikasi_pola_lainnya_uraian`
    CHECK (`pola_lainnya_uraian` IS NULL OR (`pola_perkiraan` IS NOT NULL AND `pola_perkiraan` = 0));

-- 2. Uraian pola utama lainnya, Tahap 3
ALTER TABLE `dis_pemeriksaan`
  ADD COLUMN `pola_lainnya_uraian` VARCHAR(200) NULL DEFAULT NULL
    COMMENT 'uraian perbuatan bila pola = 0 (di luar Tabel 1)' AFTER `pola_utama`,
  ADD CONSTRAINT `chk_dis_pemeriksaan_pola_lainnya_uraian`
    CHECK (`pola_lainnya_uraian` IS NULL OR (`pola_utama` IS NOT NULL AND `pola_utama` = 0));

-- 3. Keterkaitan "Tidak terkait Tabel 1" (pola DBV-503: lepas CHECK, perlebar, pasang ulang dengan nama sama)
ALTER TABLE `dis_pemeriksaan` DROP CONSTRAINT `chk_dis_pemeriksaan_keterkaitan`;
ALTER TABLE `dis_pemeriksaan` MODIFY `keterkaitan` VARCHAR(13) NULL DEFAULT NULL
  COMMENT 'sangat_kuat | kuat | pendukung | tidak_terkait';
ALTER TABLE `dis_pemeriksaan` ADD CONSTRAINT `chk_dis_pemeriksaan_keterkaitan`
  CHECK (`keterkaitan` IS NULL OR `keterkaitan` IN ('sangat_kuat', 'kuat', 'pendukung', 'tidak_terkait'));
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-14-120000_AlterDisPolaLainnyaDbv505.php` (sesudah DBV-504 `2026-12-14-110000`); migration DBV-501..504 tidak diedit. Bila langkah berikutnya gagal, langkah sebelumnya dikembalikan sebelum galat dilempar |
| Nama kolom | `pola_lainnya_uraian` di kedua tabel, sesudah kolom pola masing-masing: satu nama untuk satu arti, mudah digabung di laporan |
| Panjang | VARCHAR(200), sesuai keputusan "maks. 200 karakter" (karakter, bukan byte: `utf8mb4`) |
| CHECK uraian | uraian hanya boleh terisi bila pola = 0. `IS NOT NULL` ditulis eksplisit karena CHECK yang bernilai UNKNOWN (pola NULL) dianggap lolos. Nama CHECK 38 dan 39 karakter (< 64) |
| Wajib isi | **tidak** ditegakkan CHECK: isian disimpan per kolom (`PATCH` sebagian: pilih pola 0 dulu, lalu ketik uraian), jadi kewajiban uraian diperiksa aplikasi saat tahap diselesaikan (`kurang.isian`), pola DBV-504 |
| Keterkaitan | `tidak_terkait` (13 karakter) ditambahkan ke domain; kolom diperlebar 12 → 13 |
| Pasangan pola 0 ⇔ `tidak_terkait` | ditegakkan aplikasi: memilih pola utama 0 mengisi keterkaitan `tidak_terkait` otomatis, memilih pola 1..13 mengosongkannya; `tidak_terkait` dengan pola 1..13 ditolak 422. Lihat §3 opsi B |
| Indeks | tidak ada: kedua tabel dibaca per `id_kasus` (PK). Laporan "Di luar Tabel 1" menyaring `pola_utama = 0` atas data modul yang kecil [I] |
| `down()` | ditolak bila ada `pola_lainnya_uraian` terisi atau `keterkaitan = 'tidak_terkait'` (fail-closed, pola DBV-502..504); CHECK dilepas lebih dulu karena MySQL 8.0 dan MariaDB menolak DROP COLUMN atas kolom yang dirujuk CHECK; bila DROP COLUMN gagal, CHECK dipasang kembali |
| Data | tidak ada migrasi data; modul belum di `main`, belum ada baris nyata. Baris pengujian lama dengan pola 0 tanpa uraian tetap sah (CHECK hanya membatasi uraian terisi) |
| Collation | kolom VARCHAR baru mengikuti tabel (`utf8mb4_unicode_ci`, DBV-501) |

## 3. Pilihan rancangan [I]

| Opsi | Penilaian |
|---|---|
| **A (dipilih):** kolom uraian per tabel + CHECK "uraian hanya bila pola 0"; pasangan pola 0 ⇔ keterkaitan di aplikasi | Minimal; integritas uraian dijaga DB; urutan `PATCH` sebagian tetap leluasa |
| B: tambah CHECK `keterkaitan = 'tidak_terkait'` ⇔ `pola_utama = 0` | Lebih ketat, tetapi `PATCH` yang mengganti pola dan keterkaitan harus selalu dikirim bersamaan; mudah ditambahkan lewat DBV baru bila DB Validator menghendaki |
| C: satu kolom uraian di `dis_kasus` | Perkiraan Tahap 2 dan pola utama Tahap 3 bisa berbeda (Tahap 3 dapat mengoreksi perkiraan); satu kolom menghapus jejak perkiraan |
| D: tabel master pola lainnya | Uraian bebas per kasus, bukan daftar tetap; tabel master menambah pengelolaan tanpa manfaat |
| E: kode pola 14 "lainnya" | Mengubah domain `BETWEEN 0 AND 13` di dua tabel dan arti kode 0 yang sudah dipakai [K]; keputusan K-46 mempertahankan kode 0 |

## 4. Dampak ke kode (sesudah disetujui) dan ke MAKE-505/507 yang sudah jadi

Skema baru tidak mengubah perilaku kode yang ada: kolom baru NULL dan belum ditulis aplikasi, sedangkan `tidak_terkait` baru
diterima CHECK. Penyesuaian berikut dikerjakan sesudah DBV-505 disetujui (satu CR, BE + FE + tangkapan layar):

- **Referensi (`ReferensiDisiplin`)**: label kode 0 → "Di luar Tabel 1 (lainnya)"; `KETERKAITAN` + `tidak_terkait` "Tidak terkait
  Tabel 1". Test `PengaturanDisiplinTest` (daftar kode keterkaitan) ikut diperbarui.
- **Tahap 2 (`AlurKasus`, BE MAKE-504; FE MAKE-505)**: isian `pola_lainnya_uraian` (≤ 200, dirapikan; kosong → NULL). Mengganti
  `pola_perkiraan` dari 0 ke 1..13 atau NULL ikut mengosongkan uraian dalam satu `UPDATE` (bila tidak, CHECK menolak);
  `kosongkanVerifikasi` (ganti hasil) ikut mengosongkan uraian. Selesaikan Tahap 2 dengan hasil `lanjut` dan pola 0 tanpa uraian →
  `kurang.isian` `pola_lainnya_uraian`. FE: `UiTextField` uraian (penghitung 0/200) muncul di bawah pilihan pola bila kode 0.
- **Tahap 3 (`PemeriksaanKeputusan`, BE MAKE-506; FE MAKE-507)**: sama untuk `pola_utama`; pola 0 → keterkaitan diisi
  `tidak_terkait` dan pilihan keterkaitan dikunci, saran Tabel 1 disembunyikan (sudah: Config pola 0 tanpa saran), ketentuan diisi
  manual lewat "Tambah ketentuan lain". Bila pola utama Tahap 3 diturunkan dari perkiraan Tahap 2, uraiannya ikut disalin sebagai
  isian awal [I].
- **Tahap 4 (FE MAKE-507)**: ringkasan menampilkan pola "Di luar Tabel 1 (lainnya): <uraian>" dan keterkaitan "Tidak terkait
  Tabel 1".
- **DTO detail kasus / README API**: `isian.verifikasi.pola_lainnya_uraian`, `isian.pemeriksaan.pola_lainnya_uraian`.
- **Laporan/dashboard (MAKE-51x)**: kelompok "Di luar Tabel 1" (`pola_utama = 0`, atau `pola_perkiraan = 0` bila Tahap 3 belum
  diisi) beserta daftar uraiannya.
- **Tangkapan layar**: Tahap 2 dan Tahap 3 dengan pola lainnya, untuk dibandingkan Sahisnu sebelum digabung.

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Nama kolom tidak bentrok | ✅ `pola_lainnya_uraian` belum ada di `dis_verifikasi` / `dis_pemeriksaan` |
| Nama CHECK unik di skema | ✅ `chk_dis_verifikasi_pola_lainnya_uraian`, `chk_dis_pemeriksaan_pola_lainnya_uraian` baru; `chk_dis_pemeriksaan_keterkaitan` dipasang ulang dengan nama sama |
| `ADD COLUMN … AFTER` + `ADD CONSTRAINT CHECK` multi-kolom dalam satu ALTER | ✅ MySQL ≥ 8.0.16, MariaDB ≥ 10.2 (preseden DBV-501/504) |
| `DROP CONSTRAINT` | ✅ MySQL ≥ 8.0.19, MariaDB ≥ 10.2 (preseden DBV-503) |
| Urutan versi | ✅ `2026-12-14-120000` sesudah DBV-504 `2026-12-14-110000`; `lepasSejak()` test DBV-501..504 ikut melepas DBV-505 lebih dulu |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaPolaLainnyaTest` (struktur + urutan kolom `AFTER`, NULL tanpa bawaan, uraian 200 karakter multibyte, CHECK menolak uraian dengan pola 1..13 dan pola NULL, keterkaitan `tidak_terkait` diterima dan `lemah` ditolak, `down()` fail-closed untuk ketiga nilai, siklus `down()`/`up()`) | ✅ lolos (run 49274809047 @`aded14ea`, tree sama dengan @`e7d3fe7d`) |
| `SkemaDisiplinTest`, `SkemaBenturanDisiplinTest`, `SkemaPemeriksaanAnalisisTest`, `SkemaKetentuanKeputusanTest` (siklus DBV-501..504 ikut melepas dan memasang ulang DBV-505) | ✅ lolos (run 49274809047 @`aded14ea`, tree sama dengan @`e7d3fe7d`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 49274809047 @`aded14ea`, tree sama dengan @`e7d3fe7d`) |

## 7. Checklist DB Validator

- [x] `dis_verifikasi.pola_lainnya_uraian` dan `dis_pemeriksaan.pola_lainnya_uraian` VARCHAR(200) NULL sesudah kolom pola masing-masing.
- [x] CHECK "uraian hanya bila pola = 0" dengan `IS NOT NULL` eksplisit.
- [x] `dis_pemeriksaan.keterkaitan` VARCHAR(13) dengan domain + `tidak_terkait`, nama CHECK tetap.
- [x] Kewajiban uraian dan pasangan pola 0 ⇔ `tidak_terkait` ditegakkan aplikasi (opsi A), bukan CHECK.
- [x] Tanpa migrasi data; `down()` fail-closed; `up()` gagal tidak meninggalkan skema setengah jadi.
- [x] Migration DBV-501..504 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4 (developer: run 49274809047 ✅).
