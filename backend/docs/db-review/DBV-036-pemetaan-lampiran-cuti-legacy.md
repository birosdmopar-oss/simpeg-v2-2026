# DB Validator Review: DBV-036, pemetaan lampiran cuti legacy ke `document_attachment`

**Key review:** `DBV-036` (kode `CR-180b`). Judul PR: `[CR][DBV] CR-180b / DBV-036 pemetaan lampiran cuti legacy`.
Branch `feat/cr-180b-lampiran-cuti-legacy` dibuat dari `main` `94e0ab7c`.

Alur `[CR]+[DBV]`:
1. Coder membuka PR.
2. DB Validator (WS-2) me-review dengan checklist §7 dan memberi approve.
3. Reviewer CR me-merge dengan izin Horii.

**Status:** ✅ APPROVE WS-2 @`cd639700` (cek ulang R1), 01-12-2026; sebelumnya APPROVE @`79b6564b` (lihat "Keputusan DB
Validator"). R2 (INFO-5 nama kunci `GET_LOCK`, INFO-6 label ambang) menyentuh `GET_LOCK`; WS-2 melihat sekilas lagi.
Angka gladi D-1..D-10 (§6) belum ada.
Merge oleh reviewer CR hanya dengan izin Horii.

**Penulis:** Handling Case (izin #20.5, cakupan K2), 01-12-2026. Acuan: kerangka WS-2 "DBV-036 — KERANGKA review"
30-11-2026 (di luar repo) dan keputusan Horii 30-11-2026 "setuju semua usulan WS-2" (Q1–Q12).

Dokumen ini dirujuk dari repo publik: tanpa IP, host, path server, NIP, atau kredensial. Alamat ditulis
`<ALAMAT_ARSIP_LAMA>` / `<ALAMAT_V2>`, NIP ditulis `<nip>`.

**Label sumber:**
- **[K]**: perilaku kode/DDL legacy atau v2 yang sudah ada.
- **[V2]**: keputusan v2 di PR ini.
- **[I]**: inferensi coder; perlu konfirmasi DB Validator.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Perubahan | Command baru `impor:lampiran-cuti` (`App\Commands\ImporLampiranCuti` + `App\Libraries\Lampiran\PemetaLampiranCuti`). Label manifest per kode lampiran cuti (`ManifestLampiran`). `lampiran:periksa` mendapat `--sha256-sumber`, `persen_hilang`, dan (R1) `--ambang-hilang=<kode>:<persen>` dengan kode keluar 2. README Impor dan runbook `docs/migrasi/MAKE-069-rencana.md` §4a/§6 |
| Skema berubah? | **Tidak.** Tanpa migration, tanpa DDL. `riwayat_cuti` [K] (DBV-022), `document_attachment` [K], `surat_cuti_token` [V2] (DBV-030) tidak diubah |
| Aplikasi berubah? | Tidak. Jalur baca v2 (`SuratCutiService::tte()`/`adaTte()`, `VerifikasiSuratCutiService::pdfTte()`, pagar `EsignCutiService`, Arsip F-10) dan FE tidak disentuh |
| Data ditulis | Baris `document_attachment` kode 45/44/43 saja. `riwayat_cuti` tidak diubah |
| Data nyata | Tidak ada. Test memakai NIP sintetis `0000…` dan path contoh |

## 1. Putusan Q1–Q12 (Horii 30-11-2026) dan penerapannya

| Q | Putusan | Penerapan di PR ini |
|---|---|---|
| Q1 | Kode 45 = `file_sc_signed_bef` + `file_surat_cuti`; kode 44 = hanya `file_surat_cuti`. Pemeriksaan silang (akhiran `_signed.pdf`, `esign_hist` status 1) dilaporkan, bukan syarat | `SuratCutiService::tteLegacy($baris)` **dipanggil** (bukan disalin), jadi pagar CR-180a dan pemetaan tidak bisa berbeda. Keluaran: `kode 45 tanpa akhiran _signed.pdf: n`, `kode 45 tanpa esign_hist status 1: n` (`esign_hist.modul = 'Cuti Online'`, `status = '1'`, `id_rw`) |
| Q2 | Baris `document_attachment`; kolom `riwayat_cuti.file_*` tidak diubah | `NIP` = `riwayat_cuti.nip`, `id_riwayat` ∈ {45, 44, 43}, `id_entri` = `(string) id_riwayat_cuti`, `path` = nilai kolom sumber **apa adanya** (sudah `stripslashes` oleh impor, DBV-029 §5.2) |
| Q3 | Command tersendiri sesudah `impor:legacy`, sebelum `lampiran:manifest`, `--dry-run`, idempoten | `php spark impor:lampiran-cuti --konfirmasi=<db> [--dry-run]`; runbook MAKE-069 §6 langkah 5 |
| Q4 | `file_sc_unsign` / `file_sc_signed_bef` tanpa baris lampiran | Tidak dibuat baris. Keduanya tetap di `ManifestLampiran::KOLOM`, jadi berkasnya ikut disalin |
| Q5 | `file_bukti` → kode 43 dalam command yang sama | Ya. Ekstensi = `CutiService::aturanLampiran()` (`jpg`, `jpeg`, `png`, `gif`, `pdf`) |
| Q6 | Semua status yang kolomnya terisi; laporan per status | Ya. Jalur publik menyaring status final sendiri [K] |
| Q7 | Tanpa token untuk cuti legacy | `surat_cuti_token` tidak ditulis. QR lama berisi URL path langsung, dilayani lewat Q11 |
| Q8 | Metadata: nama dari path, `file_type` PDF, `file_size` NULL, `created_at` = `updated_at` (WIB → UTC) | `filename` = `basename` = `display_name` = segmen terakhir path ternormalisasi; `file_ext` = ekstensi (huruf kecil); `file_type` = `application/pdf` (44/45), untuk 43 dari `PenyajiUrlBerkas::tipe()`; `file_size` NULL; `nama_riwayat` = `jenis_rwy.jenis_rwy` (sama dengan unggahan v2); `updated_at` NULL. `created_at` lihat §4 catatan N1 |
| Q9 | rsync tim server untuk salin massal; verifikasi `lampiran:manifest` + `lampiran:periksa` (sha256); `lampiran:tarik` untuk delta kecil (**K-M4 03-11 diperbarui**) | `lampiran:periksa --sha256-sumber=<daftar>`: daftar format `sha256sum` (path relatif) dari tim server di sumber dipakai untuk path yang belum punya sha256 di manifest → `beda_checksum` terdeteksi. Runbook MAKE-069 §4a |
| Q10 | Cakupan rsync seluruh subtree `arsip/` dan `assets/upload/` | Runbook MAKE-069 §4a (tim server) |
| Q11 | Host arsip lama → redirect 301 ke `/berkas/…`; server lama baca-saja sebagai rollback | Runbook MAKE-069 §4a S4/S5 dan README Impor langkah 7; setelan Nginx/DNS di luar repo |
| Q12 | Cutover berhenti bila kode 45 hilang > 0,5 % atau ada sampel §5 gagal | Manifest memberi label `document_attachment.path#43/#44/#45`. R1 (review CR P-2): `lampiran:periksa --ambang-hilang=45:0.5` menghitung (hilang + beda_checksum) / (ada + hilang + beda_checksum) tanpa pembulatan (bilangan bulat) dan **keluar 2** bila terlewati atau (R2) bila label `#45` tidak ada di manifest (ambang tidak dapat dibuktikan); 1 = ada yang hilang di bawah ambang (bukan keputusan berhenti); 0 = lengkap. Runbook S3 memakai opsi ini |

## 2. Aturan pemetaan A1–A13

Normalisasi path = `PathLegacy::normalisasi()` (fungsi yang sama dengan `ManifestLampiran` dan `PenyajiUrlBerkas`,
dipanggil, bukan disalin) lalu `PenyajiUrlBerkas::polaLegacy()` (dua regex ADR-038 di `Config\Arsip`).

| # | Kasus | Perlakuan | Kategori keluaran |
|---|---|---|---|
| A1 | `file_surat_cuti` NULL / `''` / hanya spasi atau karakter tak terlihat (`\p{C}`, `\p{Z}`) | Tidak dipetakan | `tanpa_surat(A1)` per status (bukan galat) |
| A2 | `tteLegacy` = true | Kode 45 | `kode45` |
| A3 | Hanya `file_surat_cuti` terisi | Kode 44 | `kode44` |
| A4 | `file_sc_signed_bef` terisi, `file_surat_cuti` kosong | Tidak dipetakan | **galat** `A4 … (file_sc_signed_bef)` |
| A5 | Path tidak sah (`..`, `:`/huruf drive/skema, `%` ter-encode, byte kontrol, NUL, NBSP, UTF-8 rusak) atau tidak cocok dua regex ADR-038 (termasuk segmen berawalan titik); juga path > 200 karakter (`document_attachment.path` VARCHAR(200), kolom sumber 250/256) | Tidak dipetakan | **galat** `A5 …` per kolom |
| A6 | `arsip/<segmen>/…` dengan segmen ≠ `riwayat_cuti.nip` | Tidak dipetakan | **galat** `A6 …` per kolom |
| A7 | Ekstensi bukan `pdf` (44/45) / di luar daftar lampiran pengajuan (43) | Tidak dipetakan | **galat** `A7 …` per kolom |
| A8 | Satu path ternormalisasi dirujuk >1 `id_riwayat_cuti` (lintas kolom surat/bukti) | Semua rujukannya tidak dipetakan | **galat** `A8 …` per kolom |
| A9 | Sudah ada tepat satu baris kode sama untuk `id_entri` itu, dengan `path` dan `NIP` sama | Dilewati | `sudah_ada(A9)` per kode |
| A10 | Sudah ada baris kelompok sama (surat = 44/45, bukti = 43) untuk `id_entri` itu dengan kode, path, atau NIP berbeda, atau lebih dari satu baris | Tidak dipetakan | **galat** `A10 …` per kolom |
| A11 | `riwayat_cuti.nip` tidak ada di `pegawai` (JOIN memakai collation kolom, sama dengan pemeriksaan FK) | Tidak dipetakan (mencegah MySQL 1452) | **galat** `A11 …` per kolom |
| A12 | NIP dengan NBSP/karakter tak terlihat (normalisasi `kode()` impor [K] tidak membuang NBSP) | R1: collation `utf8mb4_unicode_ci` (dan FK) **mencocokkan** NIP berakhiran NBSP dengan `pegawai.nip`, jadi kasus ini tidak jatuh ke A11. Kini dibandingkan byte dengan `pegawai.nip` padanannya: beda → tidak dipetakan | **galat** `A12 …` per kolom (cek `HEX()` saat gladi) |
| A13 | Berkas hilang / ukuran 0 / bukan PDF di storage | Tidak diperiksa saat pemetaan | `lampiran:periksa` per kode + sampel §5 (ambang Q12) |

Aturan umum:
- **Fail-closed:** semua baris diperiksa dulu. Bila ada satu galat, **tidak ada baris yang ditulis** dan command keluar 1.
- **Satu transaksi** per jalan (`transBegin` → `insertBatch` per 2.000 → `transCommit`; galat → `transRollback`, pesan DB
  diganti pesan umum karena bisa memuat nilai baris). R1: gagal **di tengah** penulisan (sesudah potongan pertama
  `insertBatch` CI4 per 100 baris) diuji dengan trigger `SIGNAL` → 0 baris, keluar 1.
- **Kunci bernama** (R1, review CR C-3): `GET_LOCK(<nama>, 0)` di awal jalan, dilepas di `finally`. Nama (R2, INFO-5):
  `simpeg:ilc:` + sha1(nama DB) = 51 karakter, di bawah batas 64 karakter user-lock untuk nama DB berapa pun panjangnya. Jalan kedua yang paralel langsung gagal ("Pemetaan lampiran cuti lain sedang berjalan …"), sehingga
  pemeriksaan A9/A10 di luar transaksi tulis tidak bisa berujung tulis ganda.
- `--dry-run` menjalankan pemeriksaan yang sama dan menghasilkan angka yang sama, tanpa tulis.
- Keluaran (layar) hanya jumlah per status/kode/kategori/kolom, **tanpa NIP, path, atau nama berkas** (diuji).
- Info tambahan (bukan galat): jumlah path `assets/upload/` dan path `arsip/` di luar bentuk `arsip/<nip>/cuti/<nama>`.

## 3. Rekonsiliasi dan keluaran

Per status `riwayat_cuti`:

```
surat status <s>: sumber=<n> kode45=<n> kode44=<n> tanpa_surat(A1)=<n> galat=<n> [cocok]
file_bukti status <s>: terisi=<n> kode43=<n> kosong=<n> galat=<n>
kode 45: baru=<n> sudah_ada(A9)=<n>      (juga kode 44, kode 43)
kode 45 tanpa akhiran _signed.pdf: <n>
kode 45 tanpa esign_hist status 1: <n>
path assets/upload/: <n>
path arsip/ di luar arsip/<nip>/cuti/: <n>
GALAT <kategori> (<kolom>): <n>           (bila ada; jalan ditahan)
```

`sumber = kode45 + kode44 + tanpa_surat(A1) + galat`. Pada jalan yang lolos, `galat = 0`, sehingga
`sumber = 45 + 44 + A1` sesuai kerangka §4.

## 4. Catatan untuk DB Validator

- **N1 [K]/[I] `created_at` tanpa konversi ulang.** Q8 meminta `created_at` = `riwayat_cuti.updated_at` (WIB → UTC,
  R1a). Command membaca `riwayat_cuti` **v2 hasil impor**, dan `impor:legacy` sudah mengonversi DATETIME legacy WIB → UTC
  (`Transformasi::waktuUtc`, aturan umum R1a). Jadi nilainya disalin tanpa konversi; konversi kedua akan menggeser 7 jam.
  Cadangan bila `updated_at` NULL: `riwayat_cuti.created_at` (juga sudah UTC). Test mengunci nilai disalin persis.
  Syarat (review CR C-1, WS-2): `riwayat_cuti.updated_at` ber-`ON UPDATE CURRENT_TIMESTAMP`, jadi pemetaan dijalankan
  langsung sesudah impor, sebelum aplikasi/cron aktif dan tanpa perbaikan manual di antaranya (urutan MAKE-069 §6 sudah
  begitu); N1 juga bergantung pada `impor:legacy --zona-sumber=WIB` yang benar. Bila `updated_at` dan `created_at` sumber
  sama-sama NULL, `created_at` lampiran NULL (INFO-2 WS-2; dihitung saat gladi).
- **N2 [V2] berkas keputusan untuk A4/A6 belum dibuat.** Kerangka menyebut A4/A6 "kecuali lewat berkas keputusan".
  Karena D-1/D-3 belum ada, PR ini hanya fail-closed. Bila angka gladi menunjukkan A4/A6 > 0 (G-4/G-5), jalur keputusan
  (daftar `id_riwayat_cuti` di folder kerja) dibuat sebagai CR lanjutan **dan dijadwalkan sebelum gladi akhir** (review
  CR C-7); sampai itu ada, cutover tertahan oleh fail-closed.
- **N3 [V2] A1 mencakup karakter tak terlihat**, sedangkan `tteLegacy` memakai `trim` biasa. Akibatnya: `file_surat_cuti`
  berisi U+200B saja + `file_sc_signed_bef` terisi → A4 (galat), bukan 45. Pagar CR-180a tetap mengunci TTE ulang untuk
  baris itu (arah aman). Kasus tepi lain (review CR C-2, INFO-1 WS-2): (i) `file_sc_signed_bef` hanya karakter tak
  terlihat + surat sah → kode 45 (ikut pagar), terlihat di pemeriksaan silang bila tanpa `_signed.pdf`/`esign_hist` —
  cek `HEX(file_sc_signed_bef)` baris itu saat gladi; (ii) kedua kolom hanya karakter tak terlihat → A1, sementara pagar
  menganggapnya TTE (TTE ulang terkunci, tidak ada surat tampil). Arah aman; jumlahnya diminta di D-1.
- **N4 [V2] path > 200 karakter** digolongkan A5 (`A5 path lebih dari 200 karakter`), supaya tidak terpotong/ditolak
  MySQL di tengah transaksi.
- **N5 [K] tanpa `audit_logs`.** Baris ditulis lewat query builder (seperti `impor:legacy`), bukan
  `DocumentAttachmentModel`, sehingga tidak ada satu baris audit per lampiran.
- **N6 [V2] label manifest.** Rujukan `document_attachment` kode 43/44/45 berlabel `document_attachment.path#<kode>`;
  rujukan kode lain tetap `document_attachment.path`. `riwayat_cuti.file_*` tetap berlabel per kolom.
- **N7 [K]** kode 43/44/45 adalah [V2] (`SeedJenisRwyLayananFase4`, tidak ada di legacy), jadi `document_attachment`
  hasil impor legacy tidak memuat kode itu; A10 hanya terpicu bila v2 sudah dipakai sebelum pemetaan (D-10) atau
  bila pemetaan diulang sesudah data berubah. Prasyarat: bila kode 43/44/45 tidak ada di `jenis_rwy`, command gagal.
- **N8 [V2] (R1) A12 eksplisit** — lihat tabel §2.
- **N9 [K] (review CR C-4)** — saat insert gagal, CI4 (`MySQLi\Connection`) menulis pesan galat MySQL ke `writable/logs`
  sebelum exception diganti pesan umum; pesan 1062/1366 bisa memuat potongan nilai. Sama dengan `impor:legacy`; log di
  server, tidak di repo.
- **N10 (review CR C-6)** — angka per status (`kode45`/`kode44`) adalah **klasifikasi**; baris yang kemudian kena A8/A10
  tetap terhitung di sana. Angka yang benar-benar ditulis ada di `kode N: baru=`.
- **N11 (INFO-4 WS-2)** — `file_bukti` dan `file_surat_cuti` pada cuti yang **sama** yang menunjuk path sama bukan A8; dua
  baris (43 + 44/45) ditulis. Tidak terjadi menurut pola nama legacy (`ss_…` vs `co_…`).

## 5. Sampel PDF dan uji URL QR lama

Rencana sampel (±80 berkas + semua anomali, seed acak tetap, kriteria lolos 1–6) dan uji URL QR lama (positif 20 URL,
negatif di luar regex/folder/traversal) mengikuti kerangka WS-2 §5–§6 tanpa perubahan. Pelaksana: Horii / tim server
(D-9). Daftar sampel dan hasilnya disimpan di folder kerja di luar repo; ringkasan hasil uji URL di `README-deploy.md`
§1l tanpa host.

## 6. Angka gladi yang diharapkan (slot, diisi dari data D-1..D-10)

**Data D-1..D-10 belum ada** (menunggu tim server). Slot di bawah sengaja kosong; tidak ada angka perkiraan.

| # | Angka | Sumber | Harapan | Hasil gladi |
|---|---|---|---|---|
| G-1 | `riwayat_cuti` per status × kategori (pasangan / hanya surat / hanya bef / kosong) | D-1 | `kode45` + `kode44` + `tanpa_surat(A1)` = sumber per status; status 1/4 `tanpa_surat` = 0 (QA-30) | _belum_ |
| G-2 | Kriteria angka QA-30 (21.085) | D-1 | Sama dengan G-1 status 1/4 kode 45 + 44 | _belum_ |
| G-3 | Kode 45 tanpa `_signed.pdf` / tanpa `esign_hist` status 1 | D-2 | Dilaporkan; semua masuk sampel §5 | _belum_ |
| G-4 | A5/A6/A7/A8 per kolom | D-3 | 0 (bila > 0: putusan N2) | _belum_ |
| G-5 | A4 | D-1 | 0 (bila > 0: putusan N2) | _belum_ |
| G-6 | `file_bukti` terisi dan ekstensinya | D-4 | `kode43` = terisi; A7 `file_bukti` = 0 | _belum_ |
| G-7 | A10 / A11 | D-10 / impor | 0 | _belum_ |
| G-8 | `--dry-run` = jalan sungguhan | gladi | Identik | _belum_ |
| G-9 | Inventaris S0 dan laju salin | D-5 | Durasi delta S2 < jendela cutover | _belum_ |
| G-10 | `lampiran:periksa --ambang-hilang=45:0.5` untuk `document_attachment.path#45` (hilang + beda_checksum) | gladi | Kode keluar ≠ 2 (≤ 0,5 %, D-8) | _belum_ |
| G-11 | Sampel §5 lolos | D-9 | 100 % kode 45 kriteria 1–5 | _belum_ |
| G-12 | Uji URL QR lama (positif/negatif) | D-7 | Semua lolos | _belum_ |

## 7. Checklist review (kerangka §7) dan bukti

| # | Butir | Bukti |
|---|---|---|
| 1 | Kriteria 44/45 = `tteLegacy` (dipanggil); test A2/A3/A4 | `PemetaLampiranCuti::jalankan`; `PemetaLampiranCutiTest::testKode45Dan44Dan43DitulisApaAdanya`, kasus `A4 hanya file_sc_signed_bef` |
| 2 | Normalisasi sama dengan `ManifestLampiran`; test traversal, absolut, byte kontrol, ter-encode, di luar regex | `PathLegacy::normalisasi` + `PenyajiUrlBerkas::polaLegacy`; provider `kasusGalat` (A5 ×12) |
| 3 | A6, A7, A8, A10, A11 gagal dengan jumlah; pesan tanpa NIP/path | provider `kasusGalat`, `testPathDirujukDuaCutiGagal`, `testNipTidakAdaDiPegawaiGagalSebelumFk`, `testIdempotenDanSudahAdaBerbedaGagal`; R1: `testLampiranPengajuanSudahAdaBerbedaGagal` (A10 kode 43), `testNipBerNbspGagalA12`, `testKonfirmasiSalahTanpaTulis`; `assertBebasDataPribadi` |
| 4 | Idempoten; `--dry-run` angka sama tanpa tulis | `testIdempotenDanSudahAdaBerbedaGagal`, `testDryRunAngkaSamaTanpaTulis` |
| 5 | Satu transaksi; fail-closed → 0 baris; `DatabaseTestCase` | provider `kasusGalat` (baris sah ikut tertahan; `SET FOREIGN_KEY_CHECKS` sesi hanya untuk menyusun data A11/A12, tanpa tanda). R1: `PemetaLampiranCutiTransaksiTest` `#[Group('db-isolasi-penuh')]` (trigger DDL + koneksi kedua): gagal di tengah penulisan 150 baris → 0 baris, pesan umum, keluar 1 (mutasi tanpa `transBegin`/`transRollback` merah); jalan paralel ditolak kunci |
| 6 | Isi baris; `riwayat_cuti` tidak diubah | `testKode45Dan44Dan43DitulisApaAdanya` |
| 7 | Jalur baca end-to-end | `tests/Layanan/Esign/LampiranCutiLegacyJalurBacaTest.php`: `tte()`, `pdfTte()`, `adaTte`, pagar TTE tetap mengunci walau `file_sc_signed_bef` dikosongkan, Arsip `url_berkas` = `/berkas/<path>` |
| 8 | Rekonsiliasi per status tanpa data pribadi | `testTanpaSuratDibuangTercatatDanRekonsiliasiPerStatus` |
| 9 | `created_at` (Q8) | §4 N1; `testKode45Dan44Dan43DitulisApaAdanya` (nilai disalin, cadangan `created_at`) |
| 10 | Tanpa migration/DDL/FE; runbook + README | `docs/migrasi/MAKE-069-rencana.md` §4a/§6; `backend/app/Libraries/Impor/README.md` |
| 11 | Data uji sintetis; tanpa host/IP/path server | Semua test |
| 12 | Dokumen ini memuat Q1–Q12 dan angka gladi | §1, §6 |

Q9/Q12 tambahan: `tests/unit/Lampiran/PemeriksaLampiranSha256Test.php` (daftar `sha256sum`, beda checksum, cakupan daftar
dan peringatan 0, daftar rusak/tidak ada ditolak tanpa path, ambang di bawah / tepat / di atas 0,5 % (0,504 %), kode
keluar 0/1/2/7) dan `PemetaLampiranCutiTest::testManifestMemberiLabelPerKodeCuti`.

## Keputusan DB Validator

**✅ APPROVE WS-2 @`79b6564b` (01-12-2026).** Ringkasan putusan (dokumen kerja WS-2 di luar repo):

- Checklist §7 butir 1–12 terpenuhi; skema tidak berubah; tidak ada data nyata.
- **N1 BENAR** (bukti: `DaftarTabel` `riwayat_cuti` tanpa `waktuBisnis`; `PengimporLegacy` memanggil
  `Transformasi::waktuUtc` untuk kolom `datetime`; konversi kedua menggeser 7 jam). Syarat: pemetaan sebelum aplikasi/cron
  aktif (`updated_at` ber-`ON UPDATE`); urutan MAKE-069 §6 memenuhi.
- **N2 SETUJU** (berkas keputusan A4/A6 = CR lanjutan hanya bila G-4/G-5 > 0; sampai itu fail-closed menahan cutover).
- **N3 SETUJU.** **N4 SETUJU** (`mb_strlen` tepat untuk VARCHAR(200)).
- `SET FOREIGN_KEY_CHECKS` di test A11 aman tanpa `db-isolasi-penuh` (variabel sesi, bukan DDL; dipulihkan di `finally`).
- `--sha256-sumber` dan `persen_hilang` benar; label `#43/#44/#45` lolos MySQL 8.0 dan MariaDB 10.4 (CI #1081).
- Slot gladi G-1..G-12 kosong diterima; bukan syarat merge, tetapi wajib diisi di gladi sebelum cutover.
- Catatan non-blok: **INFO-1** (kebalikan N3, cek `HEX(file_sc_signed_bef)` saat gladi), **INFO-2** (`created_at` NULL bila
  sumber NULL), **INFO-3** (daftar `sha256sum` dari akar berisi `arsip/` dan `assets/upload/`, path relatif; contoh perintah
  di runbook §4a), **INFO-4** (bukti dan surat satu cuti dengan path sama bukan A8). Semuanya sudah dicatat di §4 / runbook.

**✅ APPROVE WS-2 @`cd639700` (cek ulang R1, 01-12-2026).** Test `db-isolasi-penuh` aman (tanda kelas, trigger di-drop
sebelum DB dipulihkan, koneksi kedua ditutup); `GET_LOCK` aman di MySQL 8.0 dan MariaDB 10.4 (bukan bagian transaksi,
dilepas otomatis bila sesi putus); A12 hanya menolak beda byte (fail-closed sengaja, harapan gladi 0); ambang tepat.
Catatan non-blok dan penyelesaiannya di R2:

- **INFO-5** — nama user-lock maksimal 64 karakter; awalan lama 27 karakter + nama DB > 37 karakter akan galat. **R2:** nama
  kunci `simpeg:ilc:` + sha1(nama DB) (51 karakter), `PemetaLampiranCuti::namaKunci()`, diuji ≤ 64 untuk nama DB panjang.
- **INFO-6** — label ambang yang tidak ada di manifest hanya PERINGATAN, gerbang Q12 bisa terlewati diam-diam. **R2:**
  `lampiran:periksa --ambang-hilang` dengan label tidak ada → GAGAL, keluar 2 (ambang tidak dapat dibuktikan); diuji.

R2 menyentuh `GET_LOCK`; WS-2 melihat sekilas lagi. _Hasil: belum._
