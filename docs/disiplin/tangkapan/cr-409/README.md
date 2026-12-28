# Tangkapan layar CR-409 — prinsip peringatan (aturan peraturan sebagai peringatan, bukan penolakan)

Tangkapan 1x JPEG (1440×900, kualitas 75). Semua data **fiktif**. API **di-mock** di browser sesuai kontrak
`backend/app/Controllers/Api/Disiplin/README.md` (bagian CR-409); `kelengkapan.kurang` dan `kelengkapan.peringatan` tiruan sama
dengan hasil BE (`PemeriksaanKeputusan::peringatan()`, `PenyampaianPenutupan::peringatan()`) untuk isian yang tampil. Acuan
visual: prototipe `docs/disiplin/prototipe/prototipe-disiplin-v31.html` (berkas `p…`, data bawaan prototipe). Widget asisten
virtual milik seluruh SIMPEG dan tidak diubah.

| Aplikasi | Isi | Prototipe v31 |
|---|---|---|
| 01 | Tahap 5: Plt + hukuman sedang → peringatan SE Kepala BKN di bawah "Menandatangani sebagai"; kolom tidak merah, selesaikan tetap dapat dipakai | p01 (v31: galat merah `pltErr`, menahan selesai) |
| 02 | Tahap 6 masa keberatan lewat tanpa pengajuan: PIC tetap dapat mencatat pengajuan, dengan peringatan "pemutus dapat menetapkan tidak dapat diterima" | p02 (v31: tanpa kotak catat sesudah batas) |
| 03 | Tahap 6: pengajuan sesudah batas + tanggal putusan lebih awal dari pengajuan → ringkasan "Peringatan" di atas tombol; isian lengkap, tombol aktif | — (v31 tidak punya ringkasan peringatan) |
| 04 | Keputusan Saya (pegawai): masa keberatan lewat, tombol catat tetap ada dengan peringatan | p04 |
| 05 | Catat Pengajuan (pegawai) sesudah batas: peringatan di atas form, pengajuan tetap dapat dikirim | p05 |

Perbedaan dengan v31 (disengaja, keputusan Sahisnu 28-12-2026 "aplikasi mencatat kenyataan sesuai dokumen"): v31 menolak Plt/Plh
+ hukuman sedang/berat dan pengajuan sesudah batas; aplikasi mencatatnya dengan peringatan.
