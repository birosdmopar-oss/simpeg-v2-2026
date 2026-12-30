# Tangkapan perbandingan sebelum/sesudah sinkron `main` (MAKE-513)

Tangkapan 1x JPEG (1440×900, kualitas 75), data **fiktif**, API **di-mock** di browser (skrip yang SAMA dijalankan pada kedua
versi; tiruan diambil dari skrip tangkapan CR-268, CR-411, CR-409, MAKE-511, CR-410). Tidak ada endpoint baru yang dipanggil kerangka
`main` sesudah sinkron (daftar request API sama di kedua versi) dan tidak ada `pageerror`.

- **Sebelum** = `fitur/disiplin` @`2aefe6e6` (belum memuat `main` sesudah merge-base `16c4d557`).
- **Sesudah** = `fitur/disiplin-make-513` @`759a0f90` (kode = sinkron `b9888cca` + perbaikan integrasi `f54125da` + test CR-413).

| No | Layar | Sebelum | Sesudah |
|---|---|---|---|
| 01 | Tugas Saya (PIC) | `01-sebelum-tugas-saya.jpg` | `01-sesudah-tugas-saya.jpg` |
| 02 | Detail Kasus, Tahap 6 fase masa (peringatan masa upaya) | `02-sebelum-detail-kasus-tahap6-masa.jpg` | `02-sesudah-detail-kasus-tahap6-masa.jpg` |
| 03 | Keputusan Saya (pegawai, sesudah batas upaya) | `03-sebelum-keputusan-saya.jpg` | `03-sesudah-keputusan-saya.jpg` |
| 04 | Dashboard Disiplin (PIC) | `04-sebelum-dashboard-pic.jpg` | `04-sesudah-dashboard-pic.jpg` |
| 05 | Kasus Berdampak Keuangan (Biro Keuangan) | `05-sebelum-kasus-berdampak-keuangan.jpg` | `05-sesudah-kasus-berdampak-keuangan.jpg` |

## Hasil perbandingan

Isi halaman modul Disiplin (judul, KPI, tabel, kartu, panel tahap, teks, warna, urutan) **sama** di kelima layar. Semua perbedaan
berasal dari perubahan kerangka/gaya milik `main`; tidak ada perbedaan tampilan yang berasal dari perbaikan integrasi Disiplin
`f54125da` (rute Disiplin menjadi anak langsung layout CR-310, view dibungkus `RedesignShell`, pesan tabel kosong `.isi-kosong` —
pesan kosong tidak tampil di kelima layar ini).

| Perbedaan | Layar | Asal |
|---|---|---|
| Menu samping lebih sempit (±22 px), logo/profil sedikit berubah, tombol **Keluar** menempel di bawah menu; isi halaman bergeser ke kiri dan sedikit lebih lebar | semua | `main` CR-388 (`75a3e97e`, menu samping) di kerangka CR-310 |
| Item menu Kepegawaian berbeda: "Konfirmasi Ketidakhadiran" (baru), "Usulan Konket" dan "Verifikasi LKH" tidak tampil | semua | `main` (menu Kepegawaian; CR-404..406 dan sebelumnya) |
| Tabel di halaman `page-fill` (Tugas Saya, Kasus Berdampak Keuangan) berhenti ±72 px lebih tinggi; ada ruang kosong di bawah tabel | 01, 05 | `main` CR-373 (`bad010ff`, `--ruang-vanya` 4.5rem agar ikon Vanya tidak menutupi paginasi) dan CR-388 |
| Gelembung sapaan Vanya sedikit berbeda posisi/bentuk | semua | `main` (widget Vanya, CR-373/CR-388) |
| Konten Disiplin | semua | tidak berubah |

Pixel diff (ambang 40) menandai hampir seluruh area karena pergeseran horizontal akibat lebar menu samping; pemeriksaan visual per
pasangan memastikan isinya identik. Skrip, log request, dan berkas selisih: scratchpad sesi (`sinkron-shots/`), tidak disimpan di repo.
Widget asisten virtual milik seluruh SIMPEG dan tidak diubah.

**Keputusan Sahisnu (30-12-2026, K-62):** perbedaan tampilan di atas (kerangka `main`: CR-388, CR-373, menu Kepegawaian, widget
Vanya) **DITERIMA**; isi Disiplin identik. Sesudahnya `fitur/disiplin-make-513` digabung fast-forward ke `fitur/disiplin` @`a72155eb`.
