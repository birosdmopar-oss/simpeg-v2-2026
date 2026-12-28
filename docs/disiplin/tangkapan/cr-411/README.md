# Tangkapan layar CR-411 — tanggal efektif ditetapkan PIC, masa upaya berjalan, pemutus upaya, selisih periode (K-58 butir F dan H)

Tangkapan 1x JPEG (1440×900, kualitas 75). Semua data **fiktif**. API **di-mock** di browser sesuai kontrak
`backend/app/Controllers/Api/Disiplin/README.md` (bagian CR-411); `kelengkapan.kurang` dan `kelengkapan.peringatan` tiruan sama dengan
hasil BE untuk isian yang tampil (`PenyampaianPenutupan::kelengkapan()`/`peringatan()`/`peringatanKeuangan()`). Jam tiruan
15 Januari 2027. Figma halaman ini belum ada; pembanding = prototipe v31 `docs/disiplin/prototipe/prototipe-disiplin-v31.html`
(berkas `p…`, salinan dari `docs/disiplin/tangkapan/make-509/`).

| Aplikasi | Isi | Prototipe v31 |
|---|---|---|
| 01 | Tahap 6 fase masa (masa upaya lewat, tanpa pengajuan): dialog "Tetapkan tanggal efektif?" — tanggal terisi hasil hitungan (14 Jan 2027) diubah ke 20 Jan 2027 → peringatan "Tanggal efektif berbeda dari hitungan …" + alasan wajib | p01 (v31 tanpa dialog; tanggal efektif tidak dapat diubah) |
| 02 | Tahap 6 fase masa, masa upaya masih berjalan tanpa pengajuan: peringatan "Masa pengajuan keberatan belum berakhir …" di ringkasan (bukan galat), "Tandai tidak ada upaya administratif" tersedia, "Tetapkan tanggal efektif" aktif (penyisiran 1–2) | p01 |
| 03 | Pengajuan keberatan dicatat terlapor: "Diajukan kepada" dapat disesuaikan PIC sesuai dokumen (asumsi 1 CR-409 diubah) | p03 |
| 04 | Tahap 8: periode realisasi Desember 2026 lebih awal dari bulan efektif (Januari 2027) → peringatan + "Alasan selisih periode" wajib (bukan ditolak seperti CR-270); daftar "Lengkapi" memuat alasan selisih periode | p04 |
| 05 | Tahap 9: baris baru "Realisasi keuangan" berstatus **Periksa** karena realisasi berselisih periode, beserta alasannya | p05 (v31 tanpa baris realisasi tersendiri) |

Perbedaan dengan v31: v31 menetapkan tanggal efektif tanpa isian (selalu hasil hitungan), memblokir penetapan sebelum masa upaya
berakhir, tidak punya isian pemutus yang dapat diubah, dan menolak periode realisasi sebelum bulan efektif. Aplikasi mengikuti
K-58 (aplikasi mencatat kenyataan sesuai dokumen; aturan = peringatan). Widget asisten virtual milik seluruh SIMPEG dan tidak diubah.
