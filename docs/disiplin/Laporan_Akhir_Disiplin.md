# Laporan Akhir — Modul Disiplin Terintegrasi (MAKE-513)

| Butir | Isi |
|---|---|
| Tanggal | 28-12-2026 (diperbarui 29-12-2026) |
| Basis | `fitur/disiplin` @`2aefe6e6` (merge CR-412); sinkron `main` di `fitur/disiplin-make-513` (`b9888cca` + `f54125da`); PRD v1.16 |
| Status | Irisan 1–4 + K-58 selesai, CI hijau. Sinkron `main` di `fitur/disiplin-make-513` (CI hijau, §8); uji manual oleh Sahisnu di app demo lokal sebelum PR #49 digabung (§8). PR #49 (draft) belum dibuka/di-ready-kan |
| Pemilik produk, reviewer CR, DB Validator | Sahisnu (Biro SDMO) |

## 1. Ringkasan

Modul Sistem Disiplin Terintegrasi menyediakan alur 9 tahap jalur Disiplin ASN (registrasi → verifikasi → pemeriksaan → analisis →
keputusan → penyampaian → eksekusi SDM → eksekusi keuangan → penutupan), koreksi/pemulihan FD-21, menu pegawai (Beranda Disiplin,
Keputusan Saya, Catat Pengajuan, Koreksi Data), Kasus Berdampak Keuangan untuk Biro Keuangan, dashboard operasional dan anonim, laporan
anonim dan semester, validasi promosi/mutasi/penugasan berisiko, pengaturan, jejak audit, serta job harian pembuka blokir. Skema
tambahan dari 13 DBV (DBV-501..513), semuanya APPROVE WS-2. Prinsip FD-35 (K-58): aplikasi mencatat kenyataan; aturan peraturan
menjadi peringatan, penolakan hanya untuk kelengkapan, format, konsistensi, tanggal masa depan, atau batas teknis.

Jalur Kode Etik (MAKE-512) ditunda (K-3 = B); titik sambung blokir untuk modul layanan (K-12) tertunda. Keduanya bukan penghalang merge.

## 2. Pekerjaan dan SHA di `fitur/disiplin`

SHA = commit terakhir/merge pekerjaan itu yang ada di riwayat `origin/fitur/disiplin` (`git log --first-parent` atau, untuk
pekerjaan yang masuk lewat sinkron/merge, commit yang dapat dijangkau).

### 2a. MAKE

| Key | Isi | SHA |
|---|---|---|
| MAKE-501 | Folder dokumen modul | `da0925f5` |
| MAKE-502 | PRD v1.0 + laporan pemahaman M0 | `116124bf` |
| MAKE-503 | Fondasi BE (petugas, pengaturan, referensi, hari kerja, penomoran, dokumen) | `19df30c5` |
| MAKE-504 | Registrasi & Verifikasi BE | `13dbfd1d` |
| MAKE-505 | Registrasi & Verifikasi FE | `736b2dd3` |
| MAKE-506 | Pemeriksaan–Keputusan BE | `370328ac` (+ `6373bb05` angka/penandatangan) |
| MAKE-507 | Pemeriksaan–Keputusan FE | `0f6a814c` |
| MAKE-508 | Penyampaian–Penutupan BE (Tahap 6–9) | merge `3a7648ad` |
| MAKE-514 | Pola "Di luar Tabel 1" BE + FE | merge `8c534c07` |
| MAKE-515 | Prototipe v31 + PRD v1.10 | `56111f37` |
| MAKE-516 | Sisa BE irisan 3 (Keputusan Saya, Koreksi Data, koreksi/pemulihan, Beranda, job harian) | `1349360b` |
| MAKE-509 | Penyampaian–Penutupan FE + menu pegawai | `056db566` |
| MAKE-510 | Dashboard, laporan, validasi, Kasus Berdampak Keuangan, Jejak Audit BE | `98698e87` |
| MAKE-511 | Dashboard, laporan, validasi, keuangan, Pengaturan, Jejak Audit FE | `71250abd` |
| MAKE-517 | PRD v1.13 (FD-35, K-58) | `aebe16d5` |
| MAKE-513 | Dokumen penutup (branch `fitur/disiplin-make-513`, belum digabung) | lihat laporan MAKE-513 |

### 2b. CR

| Key | Isi | SHA |
|---|---|---|
| CR-259 | Atasan langsung tidak jatuh ke terlapor (K-29..K-34) | `49853a5c` |
| CR-260 (Disiplin) | Layar dalam RedesignShell, pencarian pegawai, ubah isian Tahap 1 (K-35..K-38) | `b8099046` |
| CR-261 (Disiplin) | Konfirmasi Registrasi, saringan terlapor termasuk CPNS | `851da743` |
| CR-262 (Disiplin) | Perbaikan visual MAKE-505 (K-41) | `56bea866` |
| CR-263 | Status CPNS dari `pangkat.cpns` | `5caf2ce2` |
| CR-264 (Disiplin) | Catatan itikad buruk Tahap 2, D2.2 K04 (K-43) | `fe91d11a` |
| CR-265 (Disiplin) | Plt/Plh hanya hukuman ringan (diubah K-58 D) | `cf6f3197` |
| CR-266 (Disiplin) | Menunggu putusan, snapshot semula, batas D5.1 | `2d64b98c` |
| CR-267 (Disiplin) | Golongan riwayat hukdis tidak wajib untuk PPPK | merge `43afdcab` |
| CR-268 (Disiplin) | KPI Mendekati tenggat | `ed0d669a` |
| CR-269 (Disiplin) | Pola pendukung + catatan pelapor anonim (v31) | merge `384cd866` |
| CR-270 (Disiplin) | Data Biro Keuangan, level penetap + P07, `GET saya/keputusan/{id}`, rujukan tidak ganda | `9d8dddd2` |
| CR-404 (Disiplin) | Aturan penomoran CR dan tabel padanan (K-57) | `d5eb76ff` |
| CR-405 (Disiplin) | `level_penetap` dari snapshot (DBV-509) | `29c4a027` (via `3c637ae8`) |
| CR-407 (Disiplin) | DTO Petugas nama/jabatan/unit terpisah | `dcc6103b` |
| CR-408 | Peringatan penugasan berisiko untuk hukuman yang masanya berjalan | merge `aa886dcf` |
| CR-409 | Peringatan, bukan penolakan (D, G, I, susulan CR-408) | merge `bbee7348` |
| CR-410 | Dampak keuangan per kasus, istilah Biro Keuangan, N11 (E, B, C) | merge `9370b482` |
| CR-411 | Tanggal efektif ditetapkan PIC, selisih periode, masa upaya/pemutus, N11 Biro Keuangan (F, H, penyisiran 1–2) | merge `1b176962` |
| CR-412 | Penandatangan definitif, terlapor tidak aktif, D2.2 selain K04, peringatan di log tahap (J, K, penyisiran 4) | merge `2aefe6e6` |

### 2c. DBV (DB Validator)

| Key | Isi | Migration (commit) | APPROVE WS-2 | Catat persetujuan |
|---|---|---|---|---|
| DBV-501 | Skema `dis_*`, ALTER `inbox`, seed master | `96f1de32` | @`a332033` 10-12 | `8602d643` |
| DBV-502 | `benturan` NULL | `5b42299c` | @`ffebabf` 11-12 | `d10a7e75` |
| DBV-503 | Indikasi pidana NULL, usulan `tidak_terbukti` | `80a433d3` | @`c568bb9` 14-12 | merge `5d70b05f` |
| DBV-504 | Angka ketentuan, penandatangan sebenarnya | `e14d02ee` | @`d65cb0a7` 14-12 | `28ce5e2a` |
| DBV-505 | Uraian pola lainnya, `tidak_terkait` | `85571c47` | @`85571c47` 15-12 | `c51e10a0` |
| DBV-506 | Snapshot hukuman semula | `37edf6db` | @`37edf6db` 15-12 | `edd850a4` |
| DBV-507 | Seed D6.5, nama D6.2 | `88373f7f` | @`88373f7f` 24-12 | `dcce0e1c` |
| DBV-508 | Penanda koreksi dibatalkan | `f4a423d6` | @`f4a423d6` 24-12 | `dcce0e1c` |
| DBV-509 | Snapshot `level_penetap` + backfill | `4d2ad2c7` | @`789672d0` 28-12 | `3c637ae8` |
| DBV-510 | `jenis_usulan` + `penugasan_berisiko` | `fbcdf4e1` | @`fbcdf4e1` 28-12 | `b32a9c22` |
| DBV-511 | Seed b1/b2/b3/pb2/pb3 berdampak keuangan (+ log baris dilewati `69cc9253`) | `01310461` | @`01310461` 28-12 (CI 52329517468) | `bc0bef49` |
| DBV-512 | Penandatangan `definitif` | `de3fc287` | @`de3fc287` 28-12 (CI 52329521210) | `bc0bef49` |
| DBV-513 | Alasan tanggal efektif | `f1605b43` | @`f1605b43` 28-12 (CI 52302647118) | `bc0bef49` |

## 3. Cakupan AC

97 AC (AC-D01.1 .. AC-D10.7) pada PRD §7.1–§7.10. Pemetaan per AC ke test otomatis ada di
[Checklist_QA_Disiplin.md](Checklist_QA_Disiplin.md) §1.

| Irisan | Jumlah AC | Tertutup test otomatis | Sebagian/manual |
|---|---|---|---|
| D-01 Skema | 4 | 2 (`SkemaDisiplinTest` + 12 test skema DBV-502..513) | AC-D01.3, AC-D01.4 = tinjauan kode/dokumen |
| D-02 Fondasi | 10 | 9 | AC-D02.6 (registrasi bersamaan): urutan nomor diuji, keserentakan manual |
| D-03 Registrasi & Verifikasi BE | 12 | 12 | — |
| D-04 FE | 8 | 8 | — |
| D-05 Pemeriksaan–Keputusan BE | 13 | 13 | — |
| D-06 FE | 3 | 3 | — |
| D-07 Penyampaian–Penutupan BE | 19 | 18 | AC-D07.14: unduh D5.1 diuji; D8.1/D8.2 oleh Biro Keuangan manual |
| D-08 FE | 8 | 8 | — |
| D-09 Dashboard/laporan/validasi BE | 13 | 13 | — |
| D-10 FE | 7 | 7 | — |

Test modul: 21 berkas PHPUnit database (`backend/tests/database/Disiplin/`), `FondasiDisiplinTest`, baris Disiplin di
`KontrakMatriksRoleTest`, 12 berkas Vitest (`frontend/src/features/disiplin/__tests__/`) + `UiBarHorizontal.spec.ts`. Satu aturan
"tetap ditolak" belum punya test khusus: terlapor mencatat upaya atas jenis tanpa hak upaya (422 `upaya_tidak_tersedia`, penyisiran
3) — uji manual di Checklist §3b R8.

## 4. Keputusan register penting (ringkas; lengkap di PRD §12)

| Kelompok | Keputusan |
|---|---|
| Lingkup | K-3 = B Kode Etik ditunda; K-4 I-DIS BKN backlog; K-23 terlapor hanya PNS/PPPK; K-46 modul menangani semua pelanggaran, pola 0 "Di luar Tabel 1" |
| Peran & akses | FD-04 tanpa Verifikator; K-19 kandidat petugas; K-40 tambah petugas lewat pencarian; K-10 identitas pelapor dirahasiakan, pembukaan diaudit; K-15/K-51 dashboard anonim G/K (0–4 → "<5") |
| Alur | K-20 tenggat lewat hanya menandai; K-22 hasil gabung (G01); K-29 benturan wajib dijawab; K-31 itikad buruk; K-43 tidak terbukti lewat Tahap 6 → 9; K-55/K-56 menu pegawai + koreksi FD-21 (batalkan koreksi, DK.1 sebagai lampiran riwayat) |
| Hukuman & keuangan | K-5 kunci jenis terpakai; K-11 tunkin 25% PNS nonaktif sampai PP terbit; K-28 pemetaan `jenis_hukdis`; K-45 b1/b2/b3/pb2/pb3 berdampak keuangan; K-58 E isian per kasus "Berdampak keuangan?" |
| Blokir | K-12 = A (blokir disimpan/ditampilkan di modul; titik sambung modul layanan tertunda); job harian `disiplin:harian` |
| Prinsip | FD-35/K-58: aturan = peringatan (Plt/Plh SE BKN, upaya lewat batas, urutan tanggal, tanggal efektif beda hitungan, selisih periode, terlapor tidak aktif, D2.2 selain K04) |
| Proses | K-47 prototipe acuan v31; K-57 penomoran CR (tertinggi + 1, dihitung ulang sebelum commit) |

## 5. Tabel padanan CR (nomor yang juga dipakai di luar modul)

| CR | Modul Disiplin | Di luar modul (`main`) |
|---|---|---|
| CR-264 | Catatan itikad buruk Tahap 2 + D2.2 K04 | Kolom File popup/banner bertooltip |
| CR-265 | Plt/Plh hanya hukuman ringan | /notifikasi bisa digulir, item Ekspor dua baris |
| CR-266 | Menunggu putusan, snapshot semula, batas D5.1 | Pesan hasil aksi jadi toast seragam |
| CR-267 | Golongan riwayat hukdis tidak wajib PPPK | Pesan kosong sebelum daftar dimuat |
| CR-268 | KPI Mendekati tenggat | Filter status antrean Usulan Karpeg/Karis |
| CR-269 | Pola pendukung + catatan pelapor anonim | Kotak cari tab Riwayat |
| CR-270 | Data Biro Keuangan, level penetap + P07 | Struktur Organisasi keadaan memuat |
| CR-404 | Aturan penomoran CR | Tugas Belajar/PMK tanpa Admin Satker (`8fbac6e7`) |
| CR-405 | `level_penetap` snapshot | Akun PTT dinonaktifkan (`16ba2248`) |
| CR-407 | DTO Petugas nama/jabatan/unit | Email pegawai tanpa akun, rapikan tampilan antrean/LKH/slip gaji (`d329a3f0`, **baru ditemukan saat MAKE-513**) |

CR-406 hanya dipakai `main`. CR-408..412 tidak bentrok saat diperiksa (28-12-2026). Rujuk dengan akhiran "(Disiplin)".

## 6. Asumsi [I] yang masih berlaku

### 6a. Disetujui Sahisnu 29-12-2026 (sebelumnya belum diputuskan)

Semua butir di bawah **disetujui** Sahisnu pada 29-12-2026 (register PRD K-60). Tambahan: arti `pegawai.status` untuk terlapor (CR-412
butir 1) dijelaskan di README kontrak bagian CR-412 — status 1 dan 2 dapat dipilih (2 dengan peringatan), status 10 (dihapus) **ditolak**;
test backend R8 ditambahkan (CR-413).

| Asal | No. | Asumsi |
|---|---|---|
| MAKE-516 (sesudah keputusan 8) | 1 | Koreksi `ubah`/`tanggal` melepas semua lampiran SK lama baris riwayat sesudah DK.1 terlampir (metadata lama di audit; D5.1 tetap di dokumen kasus) |
| MAKE-516 | 2 | Batas lampiran riwayat untuk DK.1 tidak diperiksa bila hasil koreksi `batal` |
| CR-411 | 1 | Tanggal efektif dikirim lewat body `selesaikan` (bukan `PATCH isian`) karena `tgl_efektif` terisi dibaca modul lain sebagai "sudah efektif" |
| CR-411 | 2 | Alasan tanggal efektif diabaikan (NULL) bila tanggalnya sama dengan hitungan |
| CR-411 | 3 | "Tepat periode" mensyaratkan realisasi tidak lebih awal dari bulan efektif |
| CR-411 | 4 | Tahap 9 menandai "Periksa" untuk semua selisih periode, termasuk terlambat |
| CR-411 | 5 | Penanda N11 Biro Keuangan di `audit_logs`; kasus yang `tgl_akhir`-nya sudah lewat sebelum run pertama menerima N11 sekali |
| CR-411 | 6 | Peringatan masa upaya tetap tampil sesudah ditandai "tidak ada upaya" selama batas belum lewat |
| CR-412 | 1 | "Tidak aktif" = `pegawai.status` 2; status di luar 1/2/10 tidak dianggap terlapor |
| CR-412 | 2 | Peringatan terlapor tidak aktif hanya di Tahap 1, dari status saat ini |
| CR-412 | 3 | Aturan pelapor tidak berubah (pencarian pelapor hanya pegawai aktif) |
| CR-412 | 4 | Validasi promosi/mutasi menampilkan pegawai tidak aktif dengan lencana saja |
| CR-412 | 5 | Peringatan D2.2 dinilai dari versi aktif yang diunggah sejak Tahap 3 dimulai (UTC) |
| CR-412 | 6 | Catatan peringatan memakai `dis_tahap_log.catatan` yang ada |

### 6b. Sudah disetujui dan masih membentuk perilaku (pilihan)

Asumsi lain per task tercatat "disetujui" di README kontrak (`backend/app/Controllers/Api/Disiplin/README.md`, bagian status review
tiap MAKE/CR) dan register K-43, K-53, K-54, K-56, K-59. Contoh yang paling berpengaruh: hasil upaya 4 kategori (K-54 butir 6);
G/K `periode=semua`/`unit` → 422 (K-54 butir 9); "Potongan dimulai tepat periode" dan istilah Biro Keuangan (K-58 B); H memakai ulang
`dis_eksekusi.alasan_terlambat` sebagai "Alasan selisih periode"; DBV-511 mengenali baris lewat `untuk` + `nama`.

## 7. Deviasi dari prototipe v31

| Area | Prototipe v31 | Aplikasi | Dasar |
|---|---|---|---|
| Peran Verifikator | ada | tidak ada; PIC menyelesaikan langsung | FD-04 |
| Plt/Plh hukuman sedang/berat | ditolak | peringatan SE BKN | K-58 D |
| Upaya lewat batas | tidak dapat dicatat | dicatat dengan peringatan | K-58 G |
| Penandatangan | Plt/Plh saja | + pejabat definitif lain | K-58 J (DBV-512) |
| Isian Berdampak keuangan | ada (t=5) | ada, terisi dari jenis, dapat diubah PIC, diaudit | K-58 E |
| Tanggal efektif | hitungan | hitungan, dapat diubah PIC dengan alasan | K-58 F |
| Koreksi Data PIC | kartu di bawah tabel | tab "Permohonan koreksi data" di Tugas Saya; tolak wajib alasan | MAKE-509 asumsi 3, MAKE-516 keputusan 10 |
| Koreksi FD-21 | tanpa batalkan | aksi "Batalkan koreksi" selama DK.1 belum diunggah | MAKE-516 keputusan 12 |
| Validasi penugasan berisiko | blokir | peringatan "dapat diproses dengan catatan" | MAKE-510 asumsi 7b, CR-408 |
| Unduhan laporan | CSV | XLSX/PDF | MAKE-511 |
| Tahap 9 | semua butir | hanya butir wajib per jalur | MAKE-509 asumsi 9 |
| Pembelajaran Integritas | angka | "Data belum tersedia" | K-13 = C |
| Pola di luar Tabel 1 | — | kode 0 + uraian wajib, keterkaitan "Tidak terkait Tabel 1" | K-46 |

Tangkapan berpasangan (aplikasi ↔ `p…` prototipe) per task: `docs/disiplin/tangkapan/<task>/README.md`.

## 8. Hal tertunda dan sinkron dengan `main`

- **MAKE-512 jalur Kode Etik** — menunggu arahan pimpinan (K-3 = B). Bukan penghalang merge.
- **K-12 titik sambung blokir untuk modul layanan** (`StatusBlokirDisiplin`) — tertunda. Bukan penghalang merge.
- **Sinkron dengan `main` sudah dilakukan (disetujui Sahisnu 29-12-2026)** di branch `fitur/disiplin-make-513`: merge `origin/main`
  @`d329a3f0` (merge-base `16c4d557`; `main` maju 339 commit, `fitur/disiplin` 206 commit) = commit `b9888cca`, lalu perbaikan
  integrasi `f54125da` (CI run 52470670226 ✅; merge `b9888cca` run 52469503993: backend ✅, frontend ✘ pada 3 test penjaga CR-310/CR-366
  yang diperbaiki di `f54125da`). Test R8 `14fe903f` (CR-413) run 52471805987 ✅. Hasil QA ulang: `Hasil_QA_Lapis1_f54125da.md`.
  Perubahan pada berkas bersama: bagian 10. Penyelesaian konflik, FASE 8, dan `f54125da` disetujui Sahisnu 29-12-2026.
- **Penggabungan ke `fitur/disiplin` (30-12-2026, K-62).** Perbedaan tampilan sesudah sinkron (kerangka `main`: CR-388, CR-373,
  menu Kepegawaian, widget Vanya) **diterima** Sahisnu; isi Disiplin identik. Digabung: make-513 fast-forward @`a72155eb`, lalu make-518
  merge @`0875af11` (tree non-dokumen identik dengan `a5e74224`, CI run 52531552634 ✅). `0875af11` = head untuk uji lokal Sahisnu.
  MAKE-518 (panduan uji lokal + `DisiplinDemoSeeder`) disetujui beserta asumsi 1–4 (asumsi 4: lembar uji mengikuti perilaku
  sebenarnya — tanggal berakhir riwayat hukdis dihitung otomatis untuk jenis bermasa di master). MAKE-519 menambah kasus demo
  DEMO-DIS-15 (lewat tenggat) dan DEMO-DIS-16 (mendekati tenggat) untuk uji visual kartu KPI Tugas Saya; tidak menahan uji lokal.
  Tangkapan sebelum/sesudah sinkron (Tugas Saya, Detail Kasus, Keputusan Saya, Dashboard PIC, Kasus Berdampak Keuangan):
  `docs/disiplin/tangkapan/sinkron-main/` — isi Disiplin sama; perbedaan hanya dari kerangka `main` (menu samping CR-388, ruang
  ikon Vanya CR-373, item menu Kepegawaian).
- **Rencana uji manual (keputusan Sahisnu 29-12-2026).** Butir checklist yang perlu uji manual (27 butir menurut `Hasil_QA_Lapis1_f54125da.md`, ditambah skenario fungsi perubahan di luar modul §10 a–b) diuji **Sahisnu** di **app demo lokal** (pola `docs/fase8/Checklist_QA_Lapis1_Fase8.md` bagian "Lingkungan & persiapan": DB demo, captcha mock, driver integrasi mock, `.env` demo minimal, **data sintetis**, **tanpa tunnel**) pada `fitur/disiplin` **sebelum PR #49 digabung**. Langkah dan data contoh: `docs/disiplin/Panduan_Uji_Lokal_Disiplin.md` (MAKE-518). Temuan diperbaiki lewat CR (nomor K-57) sebelum PR #49 digabung.

## 9. Risiko dan catatan operasional

| # | Hal | Catatan |
|---|---|---|
| O1 | Log DBV-511 tidak tertulis di produksi | `Config\Logger::$threshold` produksi = 4 (hanya `error`); baris `warning` "DBV-511: … dilewati" tidak muncul. Operator memakai query verifikasi `README-deploy.md` §1p langkah 2 |
| O2 | Penugasan petugas awal | Tanpa PIC aktif, N03/N08/N11 PIC tidak punya penerima; tunjuk lewat Pengaturan sebelum go-live |
| O3 | Pemetaan `jenis_hukdis` (K-28) | Jenis tanpa pemetaan menahan Tahap 7 (`isian_tidak_konsisten`) |
| O4 | Matriks kewenangan | Seed hanya baris PPK; Biro Hukum mengisi baris lain (K-2) sebelum kasus nyata |
| O5 | Hari libur | Tenggat, tanggal efektif, dan batas upaya bergantung Master Hari Libur status 1 |
| O6 | Job harian | Wajib akun sistem integrasi; run pertama `--dry-run`; N11 Biro Keuangan sekali untuk kasus lama (asumsi 5 CR-411) |
| O7 | Kerahasiaan | Repo publik: tangkapan dan contoh memakai data fiktif; dashboard G/K anonim "<5"; identitas pelapor dirahasiakan |
| O8 | Tunkin 25% PNS | Jenis potongan tunkin PNS nonaktif sampai PP Gaji dan Tunjangan terbit (K-11); Super Admin mengaktifkan |
| O9 | Penomoran CR | Bentrok nomor dapat terulang bila dua tim memilih nomor bersamaan; tambahkan ke tabel padanan (K-57), jangan tulis ulang commit |
| O10 | Akun/pegawai PTT (K-61) | Tidak ada perubahan kode: PTT di Kemenpar sudah beralih ke PPPK. Akun PTT (role 6) yang tersisa melihat menu pegawai Disiplin yang kosong. Pegawai yang masih tercatat PTT tidak dapat menjadi terlapor (Registrasi hanya PNS/PPPK, K-23) sampai datanya diperbarui di Kepegawaian |

## 10. Perubahan di luar modul Disiplin

Bagian ini merangkum perubahan modul Disiplin pada berkas milik modul lain (berkas bersama). Catatan istilah: WS-1/WS-2 adalah
*workstream* Fase 3 (`docs/fase3/WS1.md`, `WS2.md`) tempat berkas itu dibangun, **bukan** peran DB Validator; peninjau tiap butir
ditulis di butir itu. Semua
perubahan `main` pada berkas itu dipertahankan utuh saat sinkron; perubahan Disiplin ditambahkan di atasnya.

**(a) Riwayat hukdis (berkas mesin riwayat B-14, dibangun di workstream WS-1 Fase 3 — `docs/fase3/WS1.md` §M3, MAKE-006). Review: fungsi oleh Sahisnu (Biro SDMO) + kode oleh reviewer CR.**
- `backend/app/Libraries/Kepegawaian/Riwayat/Definisi/Hukdis.php` (MAKE-508 `fa1acbfd`, K-26): `id_pangkat` (Golongan) **tidak wajib
  untuk pegawai PPPK** (`id_jenis_pegawai` = 6, tidak berpangkat) dan tetap wajib untuk PNS/CPNS. Aturan ini berlaku di **semua jalur
  penulisan riwayat hukdis, termasuk isian manual Super Admin/pengelola** di tab riwayat Kepegawaian, bukan hanya penulisan oleh modul
  Disiplin. FE form riwayat hukdis (`frontend/src/features/kepegawaian/riwayat/jenis/hukdis.ts`, CR-267 `177bf171`): Golongan tidak lagi
  ditandai wajib di form; wajibnya bagi PNS/CPNS ditegakkan backend (422 tampil di isian) dengan petunjuk "Wajib untuk PNS/CPNS; tidak
  wajib untuk PPPK."
- Pengecualian **tanggal berakhir boleh kosong** untuk jenis tanpa masa (mis. teguran, pemberhentian) **hanya** untuk penulisan oleh
  modul Disiplin: konteks sistem ber-claim `sumber = disiplin` (`Hukdis::SUMBER_DISIPLIN`, `Hukdis::dariModulDisiplin()`). Isian
  manual tetap mengikuti aturan lama (tanggal berakhir dihitung/wajib seperti sebelumnya).
- Test: `backend/tests/Kepegawaian/Riwayat/HukdisTest.php` (diperluas MAKE-508), `frontend/src/features/kepegawaian/__tests__/registry.spec.ts` (CR-267).

**(b) Registri koreksi NIP (berkas B-06 Koreksi NIP, dibangun di workstream WS-2 Fase 3 — `docs/fase3/WS2.md` §M2, MAKE-010). Review: kode oleh reviewer CR + uji fungsi (koreksi NIP pegawai yang punya kasus, di app demo lokal).**
- `backend/app/Libraries/Kepegawaian/Nip/TabelAnakNip.php` (DBV-501 `9dbccf8c`): 5 kolom tabel modul didaftarkan sebagai
  `JenisRujukanNip::NonFkFkV2` (FK `RESTRICT` di CREATE DBV-501): `dis_kasus.nip_terlapor`, `dis_kasus.nip_pelapor` (NULL-able: pelapor
  manual/anonim), `dis_blokir.nip`, `dis_koreksi_data.nip_pemohon`, `dis_validasi.nip`. Registri menjadi 103 entri.
- **Nilai FASE akhir:** entri `dis_*` = **fase 8**; `NipCascadeService::FASE` = **8**; `TabelAnakNip::FASE_MAX` = **8**. Semua entri dan
  nilai fase dari `main` dipertahankan (entri `main` maksimal fase 7, `main` `FASE = 7`, `FASE_MAX = 8`), sehingga fase 8 dipakai modul
  Disiplin tanpa menggeser fase milik modul lain.
- Test: `backend/tests/unit/Kepegawaian/Nip/TabelAnakNipTest.php` (jumlah entri), `backend/tests/Kepegawaian/NipCascadeTest.php`
  (koreksi NIP memindahkan baris `dis_*`), `backend/tests/database/Kepegawaian/NipReferenceRegistryTest.php` (FK DBV-501 terdaftar).

**(c) Kerangka aplikasi — `GET disiplin/saya`.** Sejak CR-310 `main`, logika kerangka ada di `frontend/src/shared/layouts/ShellKerangka.vue`
(dipasang sekali oleh `AppLayout`; `RedesignShell.vue` hanya meneruskan breadcrumb). Tambahan Disiplin di `ShellKerangka.vue` (MAKE-505,
dipindahkan saat sinkron): bila `buildNav` memuat grup `disiplin` (akun role 1 Super Admin, 2, 6, 7 pada fase aktif) dan sandi tidak wajib diganti,
kerangka memanggil `GET disiplin/saya` sekali saat dipasang; sesudah itu, pada setiap perpindahan PATH (pola CR-310, bukan perubahan
query/hash), `saya` dimuat ulang paksa **hanya untuk akun petugas** (`menu_petugas` = true, badge Tugas Saya); akun pegawai biasa
memakai hasil tersimpan (tidak ada request baru kecuali muatan pertama gagal). Hasilnya menyaring grup menu `disiplin`
(`saringMenuDisiplin`). Akun tanpa grup `disiplin` tidak mengirim request apa pun. `auth.store.ts` `clearSession` memanggil `resetDisiplin()`.

**(d) Komponen `shared/ui` — hanya prop opsional baru; bawaan = perilaku lama.**
- `UiCombobox.vue`: prop `keterangan?: (string|null|undefined)[]` (baris kedua per saran; bawaan `[]` = satu baris) dan
  `tetapDiBawah?: boolean` (daftar selalu membuka ke bawah; bawaan `false` = boleh membalik seperti sebelumnya) — CR-260/261 Disiplin.
- `UiPencarianServer.vue`: item hasil boleh punya `keterangan?: string`; prop `tetapDiBawah?: boolean` (bawaan `false`). Dengan
  `tetapDiBawah`, daftar terbuka menggulir halaman agar hingga 6 hasil terlihat (dan menambah ruang gulir sementara) — hanya aktif bila
  prop itu dipasang (CR-262 Disiplin).
- `UiRadioGroup.vue`: tipe `RadioOption` mendapat `disabledReason?: string` (ikon info + tooltip + `aria-describedby` untuk opsi nonaktif);
  tanpa nilai ini tampilan tidak berubah (MAKE-505).
- `UiBarHorizontal.vue` (baru, MAKE-511) + ekspor di `shared/ui/index.ts`; tidak mengubah komponen lain.
- Test: `UiCombobox.spec.ts`, `UiPencarianServer.spec.ts`, `UiRadioGroup.spec.ts`, `UiBarHorizontal.spec.ts` (`frontend/src/shared/ui/__tests__/`).

**(e) Test modul lain yang disesuaikan dan alasannya.**
- `frontend/src/features/halo-simpeg/__tests__/HaloShellNavAsli.spec.ts`, `frontend/src/features/layanan/__tests__/PengingatCutiShell.spec.ts`,
  `frontend/src/shared/layouts/__tests__/RedesignShell.spec.ts`, `frontend/src/router/__tests__/alurInti.e2e.spec.ts` (alur inti): daftar
  request yang boleh dikirim kerangka ditambah `GET /disiplin/saya`, karena kerangka kini memuat `saya` untuk akun ber-menu Disiplin (lihat c).
  Tidak ada assertion perilaku modul itu yang dilonggarkan.
- `frontend/src/shared/layouts/__tests__/nav.config.spec.ts`: harapan menu per role ditambah item Disiplin (petugas dan pegawai; Super Admin:
  Pengaturan, Jejak Audit); saat sinkron, harapan menu `main` (mis. "Konfirmasi Ketidakhadiran", "Konfigurasi Web", "Petugas") dipertahankan.
- `frontend/src/shared/layouts/__tests__/shellReset.ts`: reset state global kerangka ikut `resetDisiplin()`.
- `backend/tests/feature/KontrakMatriksRoleTest.php`: baris kontrak role route `disiplin/*` ditambahkan; baris `main` (mis. TB/IB/PMK CR-404)
  dipertahankan.
- `backend/tests/Kepegawaian/NipCascadeTest.php`, `backend/tests/database/Kepegawaian/NipReferenceRegistryTest.php`,
  `backend/tests/unit/Kepegawaian/Nip/TabelAnakNipTest.php`: registri koreksi NIP (lihat b).
- `backend/tests/Kepegawaian/Riwayat/HukdisTest.php`, `frontend/src/features/kepegawaian/__tests__/registry.spec.ts`: K-26 (lihat a).

