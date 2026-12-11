# Ringkasan Keputusan — Modul Sistem Disiplin Terintegrasi (SIMPEG v2)

Status per 9 Desember 2026. Dokumen ini menjadi konteks awal untuk sesi pengembangan (Claude Code). Bila ada yang bertentangan dengan prototipe, dokumen ini yang berlaku; bila bertentangan dengan arahan pemilik produk terbaru, arahan terbaru yang berlaku.

## 1. Identitas pekerjaan

| Hal | Nilai |
|---|---|
| Pemilik produk dan reviewer (CR + DB Validator) | Sahisnu (Biro SDMO) |
| Repo | `birosdmopar-oss/simpeg-v2-2026` |
| Branch kerja | `fitur/disiplin`, dibuat dari `main`; tidak digabung ke `main` sampai siap direview |
| Blok nomor pekerjaan | `MAKE-501` s.d. `MAKE-599`, `DBV-501` s.d. `DBV-549` (nomor tim saat ini: MAKE-100, DBV-037, CR-235 di repo; Trello tertinggal) |
| Desain | Tidak ada Figma. Acuan alur dan isi: prototipe. Tampilan mengikuti pola halaman SIMPEG v2 dan komponen `frontend/src/shared/ui`; dicatat di laporan sesuai `AGENTS.md` |
| Prototipe | https://claude.ai/artifact/89KFxVdNjM8CcPRc4qqTBj (versi data v28) |
| Backlog terpisah | https://claude.ai/artifact/LQJyowHrC894LHTQHXKvuG |
| Lingkungan kerja | Sesi Claude Code cloud (Network: Limited + Allow package managers). MySQL tidak ada di sesi; PHPUnit berjalan di CI (workflow Quality gate berjalan pada push ke semua branch) |
| Aturan commit | Ikuti `AGENTS.md`: Bahasa Indonesia, tanpa menyebut AI dan tanpa trailer `Co-Authored-By` |
| Alur penggabungan | Ikuti alur tim (CR-only: diuji di branch, lalu SHA yang sama di-push ke `main` setelah disetujui reviewer). Jangan menambah proteksi branch |

## 2. Dasar hukum dan ruang lingkup

- **Acuan lingkup utama:** SK Sesmen No. SK/116/2026 tentang Kepatuhan Integritas (perdagangan pengaruh, Diktum KEDUA a–f, Lampiran huruf C, E, F). Fitur yang tidak diminta SK masuk backlog.
- **Rujukan pendukung:** PP 94/2021 (Disiplin PNS), PerBKN 6/2022, PP 79/2021 (upaya administratif), PP 53/2010 (hukuman sedang PNS yang masih berlaku sampai ada PP Gaji dan Tunjangan), Permenparekraf 10/2024 (Disiplin PPPK), Permenpar 4/2026 (tunkin), Kepmen SK/44/KP.06.00/MK/2022 (Kode Etik; diterapkan sementara, menunggu arahan pimpinan).
- **Jalur penanganan:** (1) Disiplin ASN; (2) Kode Etik dan Kode Perilaku (alur Majelis, sementara).
- **Pengaduan pegawai tidak lewat modul ini:** pegawai melapor lewat WBS Kemenpar. Semua laporan dan temuan diregistrasi oleh PIC Disiplin di "Registrasi Temuan".
- **Pertanyaan pegawai seputar disiplin** tetap lewat Halo Simpeg (bukan bagian modul ini).

## 3. Peran dan hak akses

| Peran | Siapa | Cara mendapat akses | Menu |
|---|---|---|---|
| Pegawai (terlapor) | Semua pegawai | Otomatis dari akun SIMPEG | Keputusan Saya, Koreksi Data, Notifikasi, Dashboard (angka < 5 disamarkan) |
| PIC Disiplin | Pegawai biasa (UserLevel 2) yang ditugaskan | Ditambahkan Super Admin di Pengaturan › Petugas dan peran; aktif/nonaktif | Tugas Saya, Daftar Kasus, Registrasi Temuan, Validasi Promosi/Mutasi, Notifikasi, Dashboard (+ Unduh laporan), Laporan Semester |
| Petugas Biro Keuangan (hanya baca) | Pegawai biasa yang ditugaskan | Sama seperti PIC Disiplin | Daftar Kasus (hanya baca), Notifikasi, Dashboard |
| Super Admin | Pengelola aplikasi | Role SIMPEG yang ada | Pengaturan (petugas, jenis hukuman, parameter tenggat, matriks kewenangan), Jejak Audit |

Catatan:
- **Tidak ada peran Verifikator.** PIC Disiplin menyelesaikan setiap tahap sendiri (tanpa ajukan/setujui/kembalikan).
- **Tidak ada peran Monitoring/Inspektorat.** Inspektorat cukup melihat dashboard.
- Penugasan petugas meniru pola Petugas Layanan (`petugas_layanan`) / petugas Halo Simpeg (`support_officer` + `officer_category`), tetapi memakai tabel modul sendiri. Tidak mengubah `Role.php`.
- PIC disiplin saat ini di SIMPEG lama: 2 orang (UserLevel 2) yang bertugas sebagai petugas Halo Simpeg; mereka tidak punya akses menu Hukdis (`hr/rwy/hukdis`, khusus Super Admin).

## 4. Alur 9 tahap (jalur Disiplin ASN)

1. **Registrasi** — PIC mengisi sumber (7 jenis sesuai SK C.1.a; WBS hanya keterangan pada sumber pertama), nomor dokumen sumber, pelapor, terlapor, uraian, ketentuan yang dilanggar; unggah D1.2 dan D1.3. Tidak ada konfirmasi "data sudah sesuai" dan tidak ada isian kondisi berkas (berkas diunggah sendiri oleh PIC). Tanpa persetujuan, langsung ke Tahap 2.
2. **Verifikasi** — hasil (lanjut / dihentikan / dialihkan), kewenangan menangani, pernyataan benturan kepentingan. Tidak ada tabel nama tim pemeriksa: susunan tim ada di D2.2 Surat tugas pemeriksaan. Bila tim berubah, unggah versi baru D2.2 (alasan K04) di Tahap 2 atau 3.
3. **Pemeriksaan** — pelaksanaan pemeriksaan dan indikasi pidana.
4. **Analisis Kepegawaian dan Hukum** — hanya kolom catatan (tanpa pilihan sesuai/belum); D4.1 opsional.
5. **Keputusan** — jenis hukuman dari daftar yang dikelola Super Admin; ketentuan yang dilanggar terstruktur (saran dari SK Tabel 1).
6. **Penyampaian** — tanggal efektif: hari kerja ke-15 (PNS) / ke-10 (PPPK) sejak diterima; masa keberatan 14 hari kerja (PP 79/2021). Upaya administratif: keberatan dan banding administratif.
7. **Eksekusi SDM** — riwayat hukuman disiplin **dicatat otomatis oleh sistem** ke riwayat hukdis SIMPEG dari data keputusan saat tahap diselesaikan (tanpa centang manual, D7.1 tidak wajib untuk jalur Disiplin ASN). Koreksi riwayat tetap lewat menu Hukuman Disiplin oleh Super Admin. Pemblokiran KGB/kenaikan pangkat/promosi-mutasi otomatis saat efektif. Tabel dampak hanya menampilkan kondisi setelah dijatuhi hukuman.
8. **Eksekusi Keuangan** — bila ada dampak keuangan.
9. **Penutupan** — kasus diarsipkan dengan nomor arsip. **Tidak ada retensi atau penghapusan arsip di aplikasi**; bila perlu dihapus, Super Admin menghapus entri dari database.

Lain-lain:
- Setiap tombol yang menyimpan atau melanjutkan menampilkan dialog konfirmasi (`ConfirmDialog`), kecuali bila isian belum lengkap.
- Buka kembali kasus dan koreksi/pemulihan dilakukan langsung oleh PIC (tanpa persetujuan).
- Jalur Kode Etik: alur Majelis sementara; centang manual riwayat dan D7.1 tetap ada.

## 5. Data dan pengaturan

- **Jenis hukuman** dikelola Super Admin: tambah, ubah (nama, dasar, masa, persen potongan tunkin, upaya administratif, tanda blokir dan dampak keuangan), nonaktifkan. Jenis yang sudah dipakai kasus terkunci untuk nama/masa/persen. Daftar awal: PNS (PP 94/2021 + pilihan sedang PP 53/2010; pemotongan tunkin 25% 6/9/12 bulan berlabel menunggu PP Gaji dan Tunjangan), PPPK (9 pilihan, Permenparekraf 10/2024), Kode Etik (sanksi moral).
- **Hari libur** memakai Master Data › Hari Libur SIMPEG yang sudah ada (tidak dikelola di modul).
- **Parameter tenggat** tersisa: P02, P03, P04, P05, P07, P08, P09 (P06 dan P10 dihapus). P05 dan P08 masih usulan kebijakan internal.
- **Validasi Promosi/Mutasi**: blokir bila hukuman masih berjalan dan bila belum memenuhi kelulusan Pembelajaran Integritas (SK E.2.a; data dari platform pembelajaran).
- **Dashboard**: tanpa kartu Keadilan dan Konsistensi sanksi; tanpa unsur Pembelajaran Integritas lainnya (ada platform sendiri). Angka < 5 disamarkan untuk pegawai.
- **Laporan Semester** dipegang PIC Disiplin; tanpa indikator kelulusan Pembelajaran Integritas.

## 6. Pemetaan ke SIMPEG v2

| Kebutuhan modul | Di SIMPEG v2 | Rencana |
|---|---|---|
| Jenis/tingkat hukuman | Master `jenis_hukdis`, `tingkat_hukdis` | Pakai master; atribut khusus modul di tabel pelengkap |
| Riwayat hukuman disiplin | Riwayat hukdis pegawai (menu Hukdis, Super Admin) | Ditulis otomatis oleh modul pada Tahap 7 |
| Hari libur | `hari_libur`, `jenis_libur` | Dipakai langsung |
| Jejak audit | `audit_logs` (ADR-011) | Dipakai; halaman filter khusus modul |
| Notifikasi | Inbox v2 + FCM | Dipakai |
| PDF/Excel | TCPDF, PhpSpreadsheet | Dipakai untuk unduhan |
| Tanda tangan elektronik | BSrE | Dipertimbangkan untuk keputusan |
| Penugasan petugas | Pola Petugas Layanan / Halo Simpeg | Tabel penugasan modul sendiri |
| Parameter tenggat, matriks kewenangan, kode alasan | Belum ada | Milik modul |

Catatan penamaan: tabel `disiplin_ticket` adalah tiket Halo Simpeg (bukan kasus disiplin). Tabel baru modul memakai awalan sendiri (mis. `dis_`).

Tech stack: Vue 3.5 + TypeScript + Vite + Tailwind + radix-vue + Pinia; CodeIgniter 4.7 (PHP 8.2+, server 8.4) REST `api/v1`, JWT; MySQL 8.0 / MariaDB 10.4; quality gate `./check.sh` dan CI GitHub Actions.

## 7. Hal yang masih terbuka

1. Nilai parameter P05 dan P08 (usulan kebijakan internal).
2. Isi matriks kewenangan penetap/pemutus keberatan (ditetapkan Biro Hukum).
3. Jalur Kode Etik dan sanksi moral (menunggu arahan pimpinan).
4. Integrasi I-DIS BKN: lingkup sekarang atau backlog.
5. Apakah upaya administratif dan tanda blokir/dampak keuangan pada jenis hukuman yang sudah dipakai kasus perlu dikunci juga.
6. Usulan backlog yang belum dikonfirmasi: permintaan kelengkapan berkas ke pelapor, pemeriksaan oleh orang kedua, tabel nama tim pemeriksa yang bisa diubah dengan riwayat.

## 8. Rencana tahap

0. Persiapan: koordinasi (selesai), jaringan sesi (selesai), izin push, branch `fitur/disiplin` + `docs/disiplin/`.
1. PRD modul (format seperti `docs/fase8/PRD_Fase8_HaloSimpeg.md`), direview Sahisnu.
2. Rancangan database + dokumen DBV (`backend/docs/db-review/`); migration ditahan sampai disetujui.
3. Backend, 4. Frontend, 5. Integrasi, 6. QA, 7. Penggabungan ke `main` mengikuti alur tim setelah review CR/DBV.

Dikerjakan per irisan: (1) registrasi–verifikasi, (2) pemeriksaan–keputusan, (3) penyampaian–penutupan, (4) dashboard, laporan, pengaturan.
