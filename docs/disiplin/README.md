# Modul Sistem Disiplin Terintegrasi — SIMPEG v2

Folder ini memuat dokumen modul disiplin pegawai di SIMPEG v2: PRD, keputusan, prototipe acuan, tangkapan layar, checklist QA,
laporan akhir, dan draf deskripsi PR akhir.

## Tujuan modul

Menyediakan satu alur kerja terintegrasi bagi PIC Disiplin untuk menangani laporan dan temuan pelanggaran disiplin pegawai,
mulai dari registrasi temuan, verifikasi, pemeriksaan, analisis, keputusan, penyampaian, eksekusi SDM dan keuangan, sampai
penutupan dan pengarsipan kasus. Modul ini juga:

- mencatat riwayat hukuman disiplin ke SIMPEG secara otomatis dari data keputusan;
- memblokir KGB, kenaikan pangkat, dan promosi/mutasi selama hukuman berjalan, lalu membukanya otomatis (job harian);
- menyediakan validasi promosi/mutasi/penugasan berisiko, dashboard, laporan anonim dan semester, serta jejak audit;
- memberi pegawai (terlapor) akses ke keputusan yang menyangkut dirinya, pencatatan upaya administratif, dan koreksi data.

## Dasar dan ruang lingkup

Acuan lingkup utama adalah **SK Sesmen No. SK/116/2026 tentang Kepatuhan Integritas** (perdagangan pengaruh, Diktum KEDUA
a–f, Lampiran huruf C, E, F), dengan PP 94/2021, Permenparekraf 10/2024 (PPPK), PP 79/2021 (upaya administratif), dan
PerBKN 6/2022. Tabel 1 SK 116 hanya alat bantu identifikasi awal: modul menangani **semua** pelanggaran disiplin (K-46).
Rujukan lengkap: [PRD_Disiplin.md](PRD_Disiplin.md) "Cara pakai" butir 5 dan [RINGKASAN_KEPUTUSAN.md](RINGKASAN_KEPUTUSAN.md).

## Status

| Hal | Status |
|---|---|
| Irisan 1–4 (MAKE-503..511, MAKE-516) + CR + DBV-501..513 | Selesai di `fitur/disiplin`; CI hijau |
| Prinsip "aplikasi mencatat kenyataan" (FD-35, K-58) | Selesai (CR-409..412, DBV-511..513) |
| Penutup (MAKE-513) | Dokumen siap: [Checklist QA](Checklist_QA_Disiplin.md), [Laporan Akhir](Laporan_Akhir_Disiplin.md), catatan deploy (`README-deploy.md` §1p), [draf PR #49](PR49_deskripsi.md). Menunggu sinkron dengan `main` dan review Sahisnu |
| Jalur Kode Etik (MAKE-512) | Ditunda sampai arahan pimpinan (K-3 = B) |
| Titik sambung blokir untuk modul layanan (`StatusBlokirDisiplin`, K-12) | Tertunda; bukan penghalang merge |

## Alur kasus (jalur Disiplin ASN, 9 tahap)

| Tahap | Nama | Isi utama | Dokumen wajib |
|---|---|---|---|
| 1 | Registrasi | terlapor (PNS/PPPK; tidak aktif = peringatan), sumber, pelapor (pegawai/manual/anonim), uraian | D1.2, D1.3 |
| 2 | Verifikasi | hasil (lanjut/hentikan/alihkan/gabung), kewenangan, perkiraan pola Tabel 1 (0 = di luar Tabel 1 + uraian), benturan kepentingan, itikad buruk | D2.1; D2.2 bila lanjut; D2.3 bila tidak lanjut |
| 3 | Pemeriksaan | BAP/tanpa pemeriksaan, indikasi pidana, pola utama + pendukung, keterkaitan, ketentuan yang dilanggar (saran Tabel 1) | D3.1–D3.5 (D3.3 kecuali tanpa pemeriksaan) |
| 4 | Analisis Kepegawaian dan Hukum | usulan tingkat, pejabat penetap dari matriks kewenangan | D4.1 opsional |
| 5 | Keputusan | hasil terbukti/tidak terbukti, jenis hukuman, berdampak keuangan Ya/Tidak, penandatangan sebenarnya (Plt/Plh/definitif lain) | D5.1 |
| 6 | Penyampaian | fase berita acara (diterima) lalu fase masa upaya: keberatan/banding, putusan, hukuman pengganti, tanggal efektif | D6.1; D6.2 + D6.5 + D6.3 bila ada upaya |
| 7 | Eksekusi SDM | riwayat hukdis (atomik), blokir | — |
| 8 | Eksekusi Keuangan | hanya bila berdampak keuangan: periode seharusnya (P09), realisasi, nilai potongan/penyesuaian | D8.1, D8.2 |
| 9 | Penutupan | daftar periksa per jalur (berhukuman/pemulihan), tabel pencocokan, nomor arsip `ARS-DIS-…` | — |

Hasil tidak terbukti, atau putusan mencabut/membatalkan, langsung ke Tahap 9 jalur pemulihan. Koreksi/pemulihan FD-21 (DK.1, DK.2)
dapat dibuka pada kasus yang sudah efektif/selesai. Hasil Tahap 2 selain lanjut menutup kasus sebagai "tidak dilanjutkan" (dapat dibuka
kembali).

## Peran dan menu (grup "Disiplin Terintegrasi")

| Peran | Siapa | Menu (urutan v31) |
|---|---|---|
| Pegawai (G) | akun role 2/6/7 ber-NIP | Beranda Disiplin, Keputusan Saya, Koreksi Data, Notifikasi, Dashboard Disiplin (anonim) |
| PIC (P) | petugas aktif peran PIC | Tugas Saya, Daftar Kasus, Registrasi Temuan, Validasi Promosi/Mutasi, Notifikasi, Dashboard Disiplin, Laporan Semester (+ Unduh Laporan) |
| Biro Keuangan (K) | petugas aktif peran keuangan | Kasus Berdampak Keuangan, Daftar Kasus (hanya baca, Tahap ≥ 6), Notifikasi, Dashboard Disiplin (anonim) |
| Super Admin (A) | role 1 | Pengaturan (Parameter tenggat, Petugas dan peran, Jenis hukuman, Matriks kewenangan, Kode alasan dan jenis dokumen), Jejak Audit |

Rute dan detail layar: PRD §6.2. Penugasan petugas dikelola Super Admin di Pengaturan › Petugas dan peran.

## Endpoint

Semua endpoint di bawah `api/v1/disiplin/`. Kontrak lengkap (metode, peran, parameter, contoh JSON, galat, audit) ada di
[`backend/app/Controllers/Api/Disiplin/README.md`](../../backend/app/Controllers/Api/Disiplin/README.md) per task (MAKE-503..516,
CR); ringkasan matriks di PRD §6.1. Pola galat: 409 `tahap_berubah`; 422 `tahap_belum_lengkap` + `kurang{isian,dokumen}`; 422
`isian_tidak_konsisten`; peringatan non-blokir di `kelengkapan.peringatan[]` (CR-409).

## Parameter tenggat (Pengaturan › Parameter tenggat)

| Kode | Nama | Nilai awal | Acuan |
|---|---|---|---|
| P02 | Input keputusan terverifikasi sejak diterima SDMO (tenggat Tahap 5) | 3 HK | SK 116 Lamp. E.1.f |
| P03 | Koreksi data sejak permohonan lengkap | 5 HK | SK 116 Lamp. E.1.f |
| P04 | Pemulihan sejak keputusan pembatalan/koreksi diterima | 5 HK | SK 116 Lamp. E.1.g |
| P05 | Unggah dokumen sejak tanggal dokumen | 3 HK | kebijakan internal |
| P07 | Batas pengajuan keberatan/banding sejak keputusan diterima | 14 HK | PP 79/2021 Ps 4(2), 7(2), 11(3) |
| P08 | Lama setiap tahap penanganan | 10 HK | kebijakan internal |
| P09 | Tanggal batas kelengkapan administrasi tunkin (efektif sesudahnya → dipotong bulan berikutnya) | 20 | Permenpar 4/2026 Ps 30(2) |

P01, P06 (persetujuan verifikator, gugur bersama FD-04), dan P10 tidak dipakai. Hari kerja melewati Sabtu, Minggu, dan hari libur
berstatus 1 di Master Hari Libur.

## Job harian

`php spark disiplin:harian [--dry-run] [--tanggal=YYYY-MM-DD]` — membuka blokir yang masa hukumannya berakhir, mengirim N11
(terlapor, PIC; Biro Keuangan untuk kasus berdampak keuangan saat `tgl_akhir` tercapai, terlepas dari ada/tidaknya blokir), sekali per
kasus dan aman diulang. Run nyata memakai akun sistem integrasi dan kunci `GET_LOCK`. Jadwal crontab: `README-deploy.md` §1p.

## Notifikasi

| Kode | Pemicu | Penerima |
|---|---|---|
| N03 | Pegawai mengajukan koreksi data | PIC aktif |
| N06 | Tahap 6 fase berita acara selesai | Terlapor |
| N08 | Terlapor mencatat upaya administratif | PIC aktif |
| N09 | Putusan upaya dicatat | Terlapor |
| N10 | Tanggal efektif ditetapkan (terbukti) | Terlapor; Biro Keuangan bila berdampak keuangan |
| N11 | Masa hukuman berakhir (job) | Terlapor, PIC; Biro Keuangan bila berdampak keuangan |
| N12 | Tidak terbukti/dibatalkan; koreksi/pemulihan selesai; koreksi data selesai/ditolak | Terlapor/pemohon; Biro Keuangan untuk koreksi keputusan berdampak keuangan |

N01, N02, N04, N05, N07, N14 tidak dipakai; N13 (itikad buruk) tidak dikirim (K-14). Isi notifikasi tanpa isi kasus (BPD-8); N10
memuat dasar pemblokiran, tanggal mulai, jangka waktu, dan mekanisme koreksi data (SK E.2.f). Katalog: PRD §7.12.

## Skema (DB Validator)

| DBV | Isi | APPROVE WS-2 |
|---|---|---|
| [DBV-501](../../backend/docs/db-review/DBV-501-skema-disiplin.md) | skema `dis_*`, ALTER `inbox`, seed master | @`a332033` (10-12-2026) |
| [DBV-502](../../backend/docs/db-review/DBV-502-benturan-null.md) | `dis_verifikasi.benturan` NULL | @`ffebabf` (11-12-2026) |
| [DBV-503](../../backend/docs/db-review/DBV-503-pemeriksaan-analisis-usulan.md) | indikasi pidana NULL, usulan `tidak_terbukti` | @`c568bb9` (14-12-2026) |
| [DBV-504](../../backend/docs/db-review/DBV-504-ketentuan-angka-penandatangan.md) | angka ketentuan, penandatangan sebenarnya | @`d65cb0a7` (14-12-2026) |
| [DBV-505](../../backend/docs/db-review/DBV-505-pola-lainnya.md) | uraian pola di luar Tabel 1, keterkaitan `tidak_terkait` | @`85571c47` (15-12-2026) |
| [DBV-506](../../backend/docs/db-review/DBV-506-upaya-snapshot-semula.md) | snapshot hukuman semula di baris upaya | @`37edf6db` (15-12-2026) |
| [DBV-507](../../backend/docs/db-review/DBV-507-jenis-dokumen-tanda-terima.md) | seed D6.5, nama D6.2 | @`88373f7f` (24-12-2026) |
| [DBV-508](../../backend/docs/db-review/DBV-508-koreksi-dibatalkan.md) | penanda koreksi dibatalkan | @`f4a423d6` (24-12-2026) |
| [DBV-509](../../backend/docs/db-review/DBV-509-keputusan-level-penetap.md) | snapshot `level_penetap` | @`789672d0` (28-12-2026) |
| [DBV-510](../../backend/docs/db-review/DBV-510-validasi-jenis-usulan.md) | `jenis_usulan` + `penugasan_berisiko` | @`fbcdf4e1` (28-12-2026) |
| [DBV-511](../../backend/docs/db-review/DBV-511-jenis-hukuman-dampak-keuangan.md) | seed b1/b2/b3/pb2/pb3 berdampak keuangan (K-45) | @`01310461` (28-12-2026) |
| [DBV-512](../../backend/docs/db-review/DBV-512-penandatangan-definitif.md) | penandatangan `definitif` | @`de3fc287` (28-12-2026) |
| [DBV-513](../../backend/docs/db-review/DBV-513-alasan-tanggal-efektif.md) | alasan tanggal efektif | @`f1605b43` (28-12-2026) |

## Prinsip FD-35 (K-58)

"Aplikasi mencatat kenyataan sesuai dokumen yang diunggah, bukan menilai keabsahannya. Aturan peraturan ditampilkan sebagai
PERINGATAN yang tidak menghalangi. Penolakan (422) hanya untuk kelengkapan, format, konsistensi data, tanggal kejadian di masa depan,
atau batas teknis." Tetap ditolak: riwayat hukdis gagal ditulis di Tahap 7; batas berkas D5.1/DK.1 untuk lampiran riwayat; kunci
jenis hukuman yang sudah dipakai (K-5); daftar periksa Tahap 9; DK.1 wajib untuk koreksi; pelapor = terlapor; tanggal kejadian di masa
depan. Daftar uji lengkap: [Checklist QA](Checklist_QA_Disiplin.md) §3.

## Tertunda (bukan penghalang merge)

- **MAKE-512 jalur Kode Etik** (Kepmen SK/44/2022; dokumen D4.3, D6.4, D7.1 jalur Kode Etik, sanksi moral) — menunggu arahan
  pimpinan (K-3 = B).
- **K-12 titik sambung blokir untuk modul layanan** (`StatusBlokirDisiplin`): blokir disimpan dan ditampilkan di modul ini; modul
  usulan KGB/KP/promosi lain belum membacanya.

## Identitas pekerjaan

| Hal | Nilai |
|---|---|
| Pemilik produk dan reviewer (CR + DB Validator) | Sahisnu (Biro SDMO) |
| Branch kerja | `fitur/disiplin` (dari `main`; digabung ke `main` lewat PR #49 `[CR][DBV]` sesudah disetujui) |
| Blok nomor pekerjaan | `MAKE-501` s.d. `MAKE-599` |
| Blok nomor skema (DB Validator) | `DBV-501` s.d. `DBV-549` |
| Nomor CR | CR tertinggi di semua branch remote + 1, dihitung ulang tepat sebelum commit (K-57); padanan nomor bentrok di PRD §12 |
| Aturan commit, quality gate, dan alur merge | Mengikuti [`AGENTS.md`](../../AGENTS.md) |

## Isi folder

| Berkas | Keterangan |
|---|---|
| [README.md](README.md) | Berkas ini |
| [PRD_Disiplin.md](PRD_Disiplin.md) | PRD modul v1.15 BERLAKU (register keputusan §12, AC per task §7) |
| [RINGKASAN_KEPUTUSAN.md](RINGKASAN_KEPUTUSAN.md) | Ringkasan keputusan modul per 9 Desember 2026 |
| [M0_Laporan_Pemahaman.md](M0_Laporan_Pemahaman.md) | Laporan pemahaman M0 |
| [Checklist_QA_Disiplin.md](Checklist_QA_Disiplin.md) | Checklist QA Lapis 1 (per AC, per peran, FD-35) |
| [Laporan_Akhir_Disiplin.md](Laporan_Akhir_Disiplin.md) | Laporan akhir modul (task, SHA, cakupan AC, asumsi, tertunda, risiko) |
| [PR49_deskripsi.md](PR49_deskripsi.md) | Draf deskripsi PR #49 (belum diposting) |
| [prototipe/prototipe-disiplin-v31.html](prototipe/prototipe-disiplin-v31.html) | Prototipe acuan v31 (K-47); v28 disimpan sebagai riwayat |
| [tangkapan/](tangkapan/) | Tangkapan layar per task (1x JPEG, data fiktif) berpasangan dengan prototipe |
| [`backend/docs/db-review/`](../../backend/docs/db-review/) | Dokumen review skema DBV-501..513 |

Desain: tidak ada Figma; tampilan mengikuti pola halaman SIMPEG v2 dan komponen `frontend/src/shared/ui`.
