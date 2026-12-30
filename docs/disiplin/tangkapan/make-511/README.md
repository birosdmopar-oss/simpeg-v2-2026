# Tangkapan layar MAKE-511 — FE irisan 4 (Dashboard, laporan, validasi, Kasus Berdampak Keuangan, Pengaturan, Jejak Audit)

Tangkapan 1x JPEG (1440×900, kualitas 75; layar sempit 820×900). Semua data **fiktif** (nama, NIP, nomor surat, kasus). API **di-mock**
di browser sesuai kontrak `backend/app/Controllers/Api/Disiplin/README.md` (bagian MAKE-510 dan MAKE-503 Pengaturan). Angka tiruan
konsisten dengan hitungan BE: teregistrasi 14 = berjalan 7 + selesai 5 + tidak dilanjutkan 2; per tahap = 7 kasus berjalan; jenis
keputusan 7 = kasus Tahap ≥ 6 (2 berjalan + 5 selesai); pola 11 kasus berpola; KPI Kasus Berdampak Keuangan = jumlah status di daftar;
statistik anonim 0–4 = "<5". Jam tiruan 28 Des 2026 09.00 WIB. Figma halaman ini belum ada; acuan visual adalah prototipe
`docs/disiplin/prototipe/prototipe-disiplin-v31.html` (berkas `p…`, data bawaan prototipe).

| Aplikasi | Isi | Prototipe v31 |
|---|---|---|
| 01 | Dashboard PIC: saringan Periode registrasi + Unit Eselon I + Cakupan, 5 KPI, kasus berjalan per tahap, jenis keputusan, ketepatan waktu | p01 |
| 02 | Dashboard PIC: kasus per pola (1–13 + "Di luar Tabel 1") + uraian, tren 6 bulan, keberatan/banding | p02 |
| 03 | Dashboard PIC: keberatan/banding 4 kategori + belum diputus, kepatuhan eksekusi | p03 |
| 04 | Label pola panjang: tooltip + `aria-label` teks lengkap saat fokus keyboard (AC-D10.7) | — |
| 05 | Unduh Laporan (statistik anonim SK F.6): pratinjau indikator + periode + tombol unduh | p05 |
| 06 | Menu unduh Excel/PDF (`UiExportMenu`) | p05 |
| 07 | Laporan Semester: indikator SK F.3/F.4/C.4.f, rincian per sumber/tahap, catatan indikator luar sistem | p07 |
| 08 | Validasi: pencarian pegawai pola Registrasi (min. 3 huruf, jabatan · unit) | — |
| 09 | Validasi promosi: Diblokir → "Tidak dapat diproses lebih lanjut" + pemberitahuan SK E.2.f | p09 |
| 10 | Konfirmasi "Catat hasil validasi" | — |
| 11 | Validasi penugasan berisiko: Peringatan (SK D.2) → "Dapat diproses dengan catatan" + catatan PIC | p11 |
| 11b | Konfirmasi "Catat hasil validasi?" untuk penugasan berisiko (tombol aktif sesudah DBV-510) | — |
| 12 | Kasus Berdampak Keuangan (Biro Keuangan, menu pertama): 4 KPI + daftar + tombol ikon Buka + tugas Biro Keuangan | p12 |
| 13 | Dashboard Biro Keuangan = versi anonim (tanpa saringan unit, unduh, kartu operasional) | p13 |
| 14 | Beranda Disiplin pegawai: tautan "Lihat Dashboard Disiplin" aktif | p14 |
| 15 | Dashboard pegawai = versi anonim | p15 |
| 16 | Pengaturan › Parameter tenggat: isian per baris + simpan per baris, label "Kebijakan internal" P05/P08 (AC-D10.2) | p16 |
| 17 | Pengaturan › Petugas dan peran: tabel + saringan + ⋮ | p17 |
| 18 | Menu ⋮ petugas: Nonaktifkan → Hapus (nonaktif + alasan "pernah menangani kasus") (AC-D10.1) | p17 |
| 19 | Tambah petugas: pencarian kandidat (bukan input NIP polos, AC-D10.4) | p17 |
| 20 | Tambah petugas: kartu pegawai + "Ganti" | p17 |
| 21 | Pengaturan › Jenis hukuman: tabel + ⋮ (Edit → Aktifkan/Nonaktifkan), "Sudah dipakai kasus" | p21 |
| 22 | Ubah jenis hukuman yang terkunci: isian terkunci nonaktif + tooltip/teks "Sudah dipakai kasus" | p21 |
| 23 | Pengaturan › Matriks kewenangan: tabel + ⋮ (Edit → Aktifkan/Nonaktifkan → Hapus) | p23 |
| 24 | Pengaturan › Kode alasan dan jenis dokumen (hanya baca) | p24 |
| 25 | Jejak Audit: cari + filter + tabel (pelaku, aktivitas, data, perubahan) | p25 |
| 26 | Jejak Audit: panel Filter (`UiDrawer`: tanggal dari/sampai, jenis data, nomor kasus) | p25 |
| 27 | Layar sempit 820 px: Dashboard PIC | — |
| 28 | Layar sempit 820 px: Kasus Berdampak Keuangan | — |

Perbedaan dengan prototipe:

- Kartu KPI memakai `UiStatTile` SIMPEG (angka di atas label), bukan kartu bergaris atas v31.
- Dashboard: "Sanksi moral" hanya tampil bila ada (jalur Kode Etik ditunda, K-3); kartu upaya menambah baris **"Tidak dapat
  diterima"** (K-54 butir 6: kategori sendiri, v31 menggabungkannya ke Menguatkan).
- Validasi: "Kelulusan Pembelajaran Integritas" = **"Data belum tersedia"** (K-13 = C); v31 menampilkan data platform contoh.
  Penugasan berisiko = **peringatan, dapat diproses dengan catatan PIC** (MAKE-510 asumsi 7b, keputusan Sahisnu); v31 memblokirnya.
  Kartu pegawai memakai kartu terlapor Registrasi (status, pangkat, atasan).
- Unduh Laporan: periode bisa dipilih (semua, tahun, semester, 2020..sekarang) dan format Excel/PDF (CSV tidak ada di kontrak).
- Kasus Berdampak Keuangan: status "Keputusan dibatalkan" tampil tetapi tidak dihitung KPI (MAKE-510 asumsi 8).
- Pengaturan: tambah/ubah lewat dialog (bukan isian langsung di sel tabel v31) dan setiap simpan lewat `ConfirmDialog`; parameter
  disimpan per baris dengan tombol ikon "Simpan"; jenis hukuman menambah pemetaan jenis hukdis SIMPEG (K-28) dan urutan; matriks
  menambah level dan status penetapan ("Contoh"/"Ditetapkan Biro Hukum").
- Jejak Audit: saringan tanggal, jenis data (entitas `dis_*` dari server), nomor kasus lewat panel Filter + chip; kolom Perubahan
  merangkum before/after (identitas pelapor disamarkan server).
- Menu Super Admin berlabel "Pengaturan" dan "Jejak Audit" di grup "Disiplin Terintegrasi"; menu pegawai "Beranda Disiplin".
- Widget asisten virtual milik seluruh SIMPEG dan tidak diubah.

Ralat 28-12-2026 (pemeriksaan sebelum review): data tiruan KPI "Potongan dimulai tepat periode" dan "Potongan tunjangan tepat periode"
semula 1 / 1, padahal daftar Kasus Berdampak Keuangan memuat dua kasus yang Tahap 8-nya sudah selesai (DT-2026-0005 dan
DT-2026-0002). Data tiruan dikoreksi menjadi 2 / 2 dan tangkapan 03, 12, dan 28 diambil ulang. Tampilan FE tidak berubah.

Pembaruan 28-12-2026 (sesudah DBV-510 digabung): tombol "Catat hasil validasi" untuk penugasan berisiko kini aktif. Tangkapan 11
diambil ulang (tombol aktif) dan `11b-validasi-catat-nonaktif-tooltip.jpg` diganti `11b-validasi-penugasan-berisiko-konfirmasi.jpg`.

CR-407 (28-12-2026): tangkapan 17 dan 18 diambil ulang — kolom Pegawai/Jabatan kini dari kolom `nama`, `jabatan`, `unit` server
(unit tampil sebagai teks kecil di bawah jabatan), tidak lagi diurai dari `label`.
