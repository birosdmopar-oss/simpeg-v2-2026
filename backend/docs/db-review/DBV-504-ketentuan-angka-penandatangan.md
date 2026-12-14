# DB Validator Review: DBV-504, angka ketentuan dan penandatangan sebenarnya Tahap 5

**Key review:** `DBV-504` (modul Disiplin Terintegrasi; kode `MAKE-506`, PRD §7.1 dan §7.5; keputusan K-43 butir 1 dan 6a).
**Branch:** `fitur/disiplin-dbv-504` (ditumpuk di `fitur/disiplin-cr-264` @`fe91d11a`, yang bercabang dari `fitur/disiplin`
@`370328ac`). Migration, test skema, dan kode BE sudah ada. FE (MAKE-507) **ditahan** sampai DBV-504 disetujui DB Validator.

**Status:** ✅ APPROVE WS-2 (DB Validator) @`d65cb0a7`, 14-12-2026. Digabung ke `fitur/disiplin`; ke `main` bersama seluruh modul (M8, PR #49). CI hijau run 49208167212 @`5b76db77` (kode sama dengan @`6373bb05`).

**Migration:** `backend/app/Database/Migrations/2026-12-14-110000_AlterDisKetentuanKeputusanDbv504.php`
(`AlterDisKetentuanKeputusanDbv504`). **Test:** `backend/tests/database/Disiplin/SkemaKetentuanKeputusanTest.php`.

**Penulis:** pelaksana modul Disiplin, 14-12-2026.

**Label sumber:** **[K]** DDL yang sudah ada (DBV-501) · **[P]** prototipe v28 · **[V2]** usulan v2 · **[I]** inferensi pelaksana.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah 1 (K-43 butir 1) | `dis_ketentuan` hanya punya `pasal`, `ayat`, `huruf` [K]. Prototipe punya isian **Angka** di "Tambah ketentuan lain" dan label `"Pasal … ayat (…) huruf … angka …"` [P `ketLbl()`: `(k.ak?" angka "+k.ak:"")`; form `data-ff="kAk" placeholder="Angka"`]. Contoh pasal PP 94/2021 yang bertingkat sampai angka tidak dapat dicatat terstruktur. |
| Masalah 2 (K-43 butir 6a) | `dis_keputusan` hanya menyimpan `pejabat_penetap` hasil snapshot matriks saat Tahap 4 selesai [K]. Keputusan sering ditandatangani **Plt** atau **Plh** bila pejabat definitif berhalangan; nama dan statusnya tidak dapat dicatat. Sahisnu meminta isian penandatangan sebenarnya di Tahap 5. |
| Tidak dipakai | `dis_dokumen.penandatangan` VARCHAR(150) [K]: metadata per versi berkas yang diunggah (opsional, tanpa status Plt/Plh, bisa berbeda antarversi). Keputusan dipakai sebagai satu catatan oleh Tahap 6, Keputusan Saya, dan riwayat hukdis (MAKE-508), sehingga penandatangan perlu ada di `dis_keputusan` bersama `pejabat_penetap`. |
| Ditunda | Bab/butir Kepmen SK/44/2022 (`ketentuan` jalur Kode Etik [P `kBab`]): menunggu K-3 (jalur Kode Etik). |

## 1. Keadaan sekarang [K]

```sql
-- dis_ketentuan (DBV-501)
`pasal` VARCHAR(10) NOT NULL,
`ayat` VARCHAR(10) NULL DEFAULT NULL,
`huruf` VARCHAR(10) NULL DEFAULT NULL,
`urutan` TINYINT UNSIGNED NOT NULL,

-- dis_keputusan (DBV-501)
`pejabat_penetap` VARCHAR(150) NULL DEFAULT NULL COMMENT 'snapshot matriks',
`pemutus_keberatan` VARCHAR(255) NULL DEFAULT NULL COMMENT 'snapshot matriks',
`id_jenis_hukuman` INT NULL DEFAULT NULL COMMENT 'hukuman yang berlaku',
```

## 2. Usulan perubahan [V2]

```sql
-- 1. Angka ketentuan (K-43 butir 1)
ALTER TABLE `dis_ketentuan` ADD COLUMN `angka` VARCHAR(10) NULL DEFAULT NULL AFTER `huruf`;

-- 2. Penandatangan sebenarnya Tahap 5 (K-43 butir 6a)
ALTER TABLE `dis_keputusan`
  ADD COLUMN `penandatangan` VARCHAR(150) NULL DEFAULT NULL
    COMMENT 'penandatangan sebenarnya bila bukan pejabat penetap' AFTER `pemutus_keberatan`,
  ADD COLUMN `penandatangan_sebagai` VARCHAR(3) NULL DEFAULT NULL COMMENT 'plt | plh' AFTER `penandatangan`,
  ADD CONSTRAINT `chk_dis_keputusan_penandatangan_sebagai`
    CHECK (`penandatangan_sebagai` IS NULL OR `penandatangan_sebagai` IN ('plt', 'plh'));
```

| Pokok | Usulan |
|---|---|
| Migration | satu berkas baru `2026-12-14-110000_AlterDisKetentuanKeputusanDbv504.php` (sesudah DBV-503 `2026-12-14-100000`); migration DBV-501/502/503 tidak diedit. Bila langkah 2 gagal, kolom `angka` dilepas kembali sebelum galat dilempar |
| `angka` | VARCHAR(10) NULL, sama dengan `ayat`/`huruf`; validasi aplikasi huruf-angka ≤ 10 (`POLA_BUTIR`). Tanpa CHECK (sama dengan `ayat`/`huruf`) |
| `penandatangan` | VARCHAR(150) NULL, panjang sama dengan `pejabat_penetap` dan `dis_dokumen.penandatangan`; teks bebas (nama dan/atau jabatan) [I] |
| `penandatangan_sebagai` | VARCHAR(3) NULL + CHECK `IN ('plt', 'plh')`, pola kode pendek modul (status 1/2/10 tidak berlaku untuk kolom ini) |
| Pasangan | **tidak** ditegakkan CHECK: isian disimpan per kolom (`PATCH` sebagian, mis. pilih Plt dulu lalu ketik nama), jadi pasangan diperiksa aplikasi saat Tahap 5 diselesaikan (`kurang.isian`). Keduanya NULL = ditandatangani pejabat penetap |
| `pejabat_penetap` | tidak berubah: tetap snapshot matriks (dasar pemutus keberatan, AC-D05.5) |
| Indeks | tidak ada: kedua tabel dibaca per `id_kasus` (PK / UNIQUE `uk_dis_ketentuan_kasus_urutan`) |
| `down()` | ditolak bila ada `angka`, `penandatangan`, atau `penandatangan_sebagai` yang terisi (fail-closed, pola DBV-502/503); CHECK dilepas lebih dulu karena MySQL 8.0 dan MariaDB menolak DROP COLUMN atas kolom yang dirujuk CHECK; bila DROP COLUMN gagal, CHECK dipasang kembali |
| Data | tidak ada migrasi data; modul belum di `main`, belum ada baris nyata |
| Collation | kolom VARCHAR baru mengikuti tabel (`utf8mb4_unicode_ci`, DBV-501) |

## 3. Pilihan rancangan 6a [I]

| Opsi | Penilaian |
|---|---|
| **Dipilih:** dua kolom `penandatangan` + `penandatangan_sebagai` di `dis_keputusan` | Minimal; status Plt/Plh terstruktur (dapat ditampilkan "Plt. …" dan dilaporkan), snapshot `pejabat_penetap` tetap utuh |
| Satu kolom teks `penandatangan` saja (mis. "Plt. Kepala Biro …") | Status Plt/Plh tidak dapat dibedakan dari Plh/definitif tanpa mengurai teks |
| Pakai `dis_dokumen.penandatangan` D5.1 | Per versi berkas, opsional, tanpa status; bukan bagian catatan keputusan (lihat §0) |
| Timpa `pejabat_penetap` | Menghapus snapshot matriks yang menjadi dasar pemutus keberatan |
| Kolom `pj` (penjabat) ikut | Tidak diminta (Sahisnu: Plt/Plh); dapat ditambah lewat DBV baru bila perlu |

Catatan untuk Biro Hukum [I]: kewenangan Plt/Plh menetapkan keputusan yang mengubah status kepegawaian dibatasi peraturan
(UU 30/2014 Ps 14 ayat (7) dan surat edaran BKN tentang Plt/Plh). Modul hanya **mencatat** penandatangan; tidak ada aturan bisnis
yang membatasi jenis hukuman menurut status penandatangan.

## 4. Dampak ke kode sesudah disetujui

- `PemeriksaanKeputusan` (MAKE-506, sudah di branch ini): `ketentuan[].angka` divalidasi, disimpan, ikut label dan diktum
  ("Pasal 4 huruf f angka 2 …") dan kunci butir ganda; saran Tabel 1 `angka: null`. Tahap 5: isian `penandatangan` (≤ 150) +
  `penandatangan_sebagai` (`plt|plh`, 422 `errors.penandatangan_sebagai`), DTO `isian.keputusan.penandatangan|penandatangan_sebagai`;
  selesaikan: bila salah satu diisi, pasangannya masuk `kurang.isian`.
- Model `DisKetentuanModel`, `DisKeputusanModel`: `allowedFields` ditambah.
- MAKE-507 (FE, sesudah disetujui): isian Angka di editor ketentuan; isian "Ditandatangani oleh" + pilihan Plt/Plh (`UiRadioGroup`)
  di Tahap 5.
- MAKE-508: penandatangan ikut DTO Tahap 6 / Keputusan Saya bila perlu [I].

## 5. Pemeriksaan awal

| Cek | Hasil |
|---|---|
| Nama kolom tidak bentrok di `dis_ketentuan` / `dis_keputusan` | ✅ (`angka`, `penandatangan`, `penandatangan_sebagai` belum ada) |
| Nama CHECK unik di skema | ✅ `chk_dis_keputusan_penandatangan_sebagai` (39 karakter, < 64) |
| `ADD COLUMN … AFTER` + `ADD CONSTRAINT CHECK` dalam satu ALTER | ✅ MySQL ≥ 8.0.16, MariaDB ≥ 10.2 (preseden DBV-501/503) |
| Urutan versi | ✅ `2026-12-14-110000` sesudah DBV-503 `2026-12-14-100000`; `lepasSejak()` test DBV-501/502/503 ikut melepas DBV-504 lebih dulu |

## 6. Verifikasi developer

| Cek | Hasil |
|---|---|
| `SkemaKetentuanKeputusanTest` (struktur + urutan kolom `AFTER`, NULL tanpa bawaan, domain CHECK `plt`/`plh` diterima dan `pj` ditolak, `down()` fail-closed, siklus `down()`/`up()`) | ✅ lolos (run 49208167212 @`5b76db77`) |
| `SkemaDisiplinTest`, `SkemaBenturanDisiplinTest`, `SkemaPemeriksaanAnalisisTest` (siklus DBV-501/502/503 ikut melepas dan memasang ulang DBV-504) | ✅ lolos (run 49208167212 @`5b76db77`) |
| `PemeriksaanKeputusanTest::testKetentuanDenganAngkaDbv504`, `testPenandatanganSebenarnyaTahap5Dbv504` | ✅ lolos (run 49208167212 @`5b76db77`) |
| MySQL 8.0 dan MariaDB 10.4 (workflow quality gate) | ✅ lolos (run 49208167212 @`5b76db77`) |

## 7. Checklist DB Validator

- [x] `dis_ketentuan.angka` VARCHAR(10) NULL sesudah `huruf`, tanpa CHECK (sama dengan `ayat`/`huruf`).
- [x] `dis_keputusan.penandatangan` VARCHAR(150) NULL + `penandatangan_sebagai` VARCHAR(3) NULL dengan CHECK `IN ('plt', 'plh')`.
- [x] Pasangan penandatangan diperiksa aplikasi (bukan CHECK), dengan alasan isian per kolom.
- [x] Tanpa migrasi data; `down()` fail-closed; `up()` gagal tidak meninggalkan skema setengah jadi.
- [x] Migration DBV-501/502/503 tidak diedit; urutan versi benar.
- [x] CI hijau di MySQL 8.0 dan MariaDB 10.4 (developer: run 49208167212 ✅).
