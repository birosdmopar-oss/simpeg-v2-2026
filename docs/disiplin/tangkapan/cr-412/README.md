# Tangkapan layar CR-412 — penandatangan definitif, terlapor tidak aktif, D2.2 selain K04, peringatan di log penyelesaian tahap

Tangkapan 1x JPEG (1440×900, kualitas 75). Semua data **fiktif**. API **di-mock** di browser sesuai kontrak
`backend/app/Controllers/Api/Disiplin/README.md` (bagian CR-412); `kelengkapan.kurang`/`peringatan` tiruan sama dengan hasil BE untuk
isian yang tampil (`RegistrasiKasus::peringatan()`, `KasusDisiplin::peringatanSuratTugas()`, `PemeriksaanKeputusan::peringatan()`,
`dis_tahap_log.catatan` dari `AlurKasus::catatanPeringatan()`). Figma halaman ini belum ada; pembanding = prototipe v31
`docs/disiplin/prototipe/prototipe-disiplin-v31.html` (berkas `p…`, data bawaan prototipe).

| Aplikasi | Isi | Prototipe v31 |
|---|---|---|
| 01 | Registrasi: pencarian terlapor menampilkan pegawai tidak aktif dengan penanda "Tidak aktif di SIMPEG · jabatan · unit" (K-58 butir K) | p01 (v31 hanya pegawai aktif, tanpa penanda) |
| 02 | Registrasi: kartu terlapor tidak aktif — lencana "Tidak aktif di SIMPEG" + peringatan "Pegawai ini berstatus tidak aktif di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin."; tetap dapat diregistrasi | p01 |
| 03 | Detail Tahap 1: peringatan terlapor tidak aktif di ringkasan "Peringatan" (tidak menghalangi selesaikan; tombol nonaktif karena D1.3 belum) | p03 |
| 04 / 04b | Tahap 5: "Menandatangani sebagai" = "Pejabat definitif lain" + hukuman sedang tanpa peringatan SE BKN; daftar opsi Plt/Plh/Pejabat definitif lain (K-58 butir J) | p04 (v31 hanya Plt/Plh) |
| 05 / 05b | Tahap 3: D2.2 versi 2 beralasan K02 → peringatan "Surat tugas pemeriksaan (D2.2) diganti di Tahap 3 dengan alasan selain K04 …"; dialog ganti versi D2.2 menawarkan K02–K04 (penyisiran 4) | p05 (v31: D2.2 hanya K04) |
| 06 | Tab Riwayat: Tahap 5 yang diselesaikan saat peringatan Plt aktif mencatat "Diselesaikan dengan peringatan: …" (asumsi 4 CR-409); judul baris kini "Tahap 5 · Keputusan" (spasi diperbaiki) | — (v31 tanpa riwayat catatan) |

Perbedaan dengan v31 mengikuti K-58 (aplikasi mencatat kenyataan sesuai dokumen; aturan = peringatan). Widget asisten virtual milik
seluruh SIMPEG dan tidak diubah.
