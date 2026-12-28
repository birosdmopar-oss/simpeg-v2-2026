# Tangkapan layar MAKE-509 — FE irisan 3 (Tahap 6–9, koreksi/pemulihan, menu pegawai, Koreksi Data, Biro Keuangan)

Tangkapan 1x JPEG (1440×900, kualitas 75; 21–22 lebar 820 px). Semua data **fiktif** (nama, NIP, nomor surat, kasus). API **di-mock**
di browser sesuai kontrak `backend/app/Controllers/Api/Disiplin/README.md` (MAKE-508, CR-266, CR-268, MAKE-516). Hari ini tiruan
15 Jan 2027. `kelengkapan.kurang`/`galat` tiruan diisi sama dengan hasil BE untuk isian yang tampil (`PenyampaianPenutupan`,
`KoreksiKasus`; pelajaran CR-269). Figma halaman ini belum ada; acuan visual prototipe `docs/disiplin/prototipe/prototipe-disiplin-v31.html`
(berkas `p…`, kasus disalin dari seed prototipe; data dan tanggalnya bawaan prototipe).

| Aplikasi | Isi | Prototipe v31 |
|---|---|---|
| 01 | Tahap 6 fase `ba`: tanggal penyampaian, kehadiran, D6.1 wajib | p01 |
| 02, 02b | Tahap 6 fase `masa`: keberatan dicatat terlapor (D6.2 + D6.5), putusan Memperingan + hukuman pengganti, "Tetapkan tanggal efektif" | p02 |
| 03 | Tahap 6 fase `masa` tanpa pengajuan: masa berjalan, PIC dapat mencatat pengajuan, galat `batas_upaya` | p03 |
| 04 | Tahap 7 Eksekusi SDM: tabel dampak + butir otomatis | p04 |
| 05 | Tahap 8 Eksekusi Keuangan: periode seharusnya, realisasi terlambat → alasan wajib | p05 |
| 06 | Tahap 9 jalur berhukuman: pencocokan + 4 butir (label keuangan review MAKE-508) | p06 |
| 07 | Tahap 9 jalur pemulihan sesudah koreksi batal dengan potongan berjalan (keputusan 14): butir "Pengembalian potongan …" | p07 (tidak terbukti) |
| 08, 08b | Mode koreksi `ubah`: dasar, hasil, hukuman pengganti, daftar pemulihan, DK.1 (petunjuk lampiran SK riwayat) + DK.2 | p08 |
| 09 | Dialog Batalkan koreksi (alasan wajib; keputusan 12) | — (tambahan dari v31) |
| 10, 11 | Kasus selesai + riwayat koreksi; dialog Ajukan koreksi/pemulihan | p10 |
| 12 | Biro Keuangan: hanya baca, dokumen D5.1/D8.1/D8.2, tanpa tab Pihak/Riwayat (AC-D08.4) | p12 |
| 13, 14 | Tugas Saya tab "Permohonan koreksi data" + dialog Proses (Tolak beralasan, keputusan 10) | p13 |
| 15 | Beranda Disiplin (pegawai): tombol "Buka WBS Kemenpar" aktif ke `https://wbs.kemenpar.go.id/` (tab baru), statistik "<5" (AC-D08.6) | p15 |
| 16 | Keputusan Saya masa upaya: kalimat pemutus + jabatan pejabat penetap (keputusan 5), batas + sisa HK | p16 |
| 17 | Keputusan Saya efektif: dampak keuangan + blokir, ajakan Koreksi Data | p17 |
| 18 | Keputusan Saya dicabut melalui keberatan | p18 |
| 19 | Catat Pengajuan: dua berkas + pernyataan wajib (AC-D08.2) | p19 |
| 20 | Koreksi Data pegawai: form + permohonan sebelumnya (alasan penolakan tampil) | p20 |
| 21 | Layar sempit (820 px): Keputusan Saya | — |
| 22 | Layar sempit (820 px): Tahap 6 menunggu putusan (tenggat "Menunggu putusan", CR-266) | — |

Perbedaan dengan prototipe v31:

- Tugas Saya: permohonan koreksi data di tab kedua (bukan kartu di bawah tabel) agar halaman tetap `page-fill`; aksi tombol ikon
  Unduh bukti/Proses; penolakan beralasan (keputusan 10, v31 hanya "Tandai selesai").
- Tahap 6 fase `masa` tanpa pengajuan: PIC dapat mencatat pengajuan (K-7); v31 hanya tombol prototipe "Anggap masa keberatan sudah berakhir".
- Mode koreksi: nomor/tanggal dasar (opsional) dan "Batalkan koreksi" (keputusan 12); DK.1 diberi petunjuk batas lampiran riwayat (keputusan 8).
- Tahap 9 hanya menampilkan butir wajib dari server; jalur pemulihan sesudah koreksi batal menambah butir pengembalian potongan (keputusan 14).
- Keputusan Saya: pejabat yang menetapkan (jabatan) tampil dan selalu disebut di kalimat keberatan (keputusan 5); teks tidak menyebut angka
  P07/P03 (tidak ada di DTO pegawai).
- Biro Keuangan: jenis hukuman dan tanggal efektif tidak ditampilkan (tidak ada di DTO K); nomor/tanggal keputusan dari metadata D5.1.
- Beranda: tautan Dashboard Disiplin menyusul (MAKE-511).
- Widget asisten virtual milik seluruh SIMPEG dan tidak diubah.

Ralat 28-12-2026 (review Sahisnu): menu pegawai "Beranda" menjadi **"Beranda Disiplin"**, dan alamat WBS Kemenpar
`https://wbs.kemenpar.go.id/` menjadi nilai bawaan `Config\Disiplin::$wbsUrl`. Tangkapan 15 diambil ulang dengan tombol aktif;
tangkapan lain yang memuat menu samping pegawai (01–08b, 10, 12, 13, 16–20) diambil ulang hanya karena label menu berubah. Bila
alamat dikosongkan, tombol nonaktif dengan tooltip "Tautan kanal WBS Kemenpar segera tersedia." (diuji Vitest). Tidak ada tangkapan
yang memuat kalimat banding; kalimat banding merujuk PP 79/2021 Ps 10–11 dan diuji Vitest.
