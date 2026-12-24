# Tangkapan layar CR-269 — pola pendukung untuk pola di luar Tabel 1 dan catatan pelapor anonim (K-53 butir 1 dan 2)

Tangkapan 1x JPEG (1440×900, kualitas 75). Semua data **fiktif** (nama, NIP, nomor surat, kasus). API **di-mock** di browser
sesuai kontrak `backend/app/Controllers/Api/Disiplin/README.md` (bagian CR-269). Figma halaman ini belum ada; acuan visual adalah
prototipe `docs/disiplin/prototipe/prototipe-disiplin-v31.html` (berkas `p…`, data bawaan prototipe).

| Aplikasi | Isi | Prototipe v31 |
|---|---|---|
| 01 | Tahap 3: pola utama "Di luar Tabel 1 (lainnya)" — isian pola pendukung tidak tampil | p01 |
| 02 | Tahap 3: pola utama 1..13 — pola pendukung tetap tampil | p02 |
| 03 | Tahap 2 hasil Dihentikan, pelapor anonim — catatan "Pelapor anonim: penilaian itikad buruk tidak dapat dicatat."; isian kosong seperti kasus p03, daftar "Lengkapi" dari `kelengkapan.kurang` tiruan yang mengikuti `AlurKasus` | p03 |
| 04 | Tahap 5 hasil Tidak terbukti, pelapor anonim — catatan yang sama | p04 |

Perbedaan dengan prototipe: v31 menampilkan catatan bernada abu-abu di bawah subjudul "Penilaian terhadap laporan"; aplikasi memakai
`UiNotice` nada info (komponen bersama belum punya nada abu-abu) tanpa subjudul terpisah. Widget asisten virtual milik seluruh SIMPEG
dan tidak diubah.

Ralat 24-12-2026 (review Sahisnu): versi pertama tangkapan 03 menampilkan "Semua isian dan dokumen wajib sudah lengkap." karena data
tiruan mengirim `kelengkapan.kurang` kosong (dan referensi tiruan tidak memuat kode alasan H01), padahal kewenangan, kode alasan, dan
benturan kosong serta D2.3 belum diunggah. FE hanya membaca `kurang` dari server (`PanelTahap`/`butirLengkapi`), jadi bukan bug.
Tangkapan 03 diambil ulang dengan `kurang` = `{isian: [kewenangan, kode_alasan, benturan], dokumen: [D2.3]}`, yaitu hasil
`AlurKasus::kelengkapan()` untuk isian itu. Urutan butir mengikuti server (dokumen dulu, lalu isian menurut urutan pemeriksaan),
sedangkan v31 menulis "dokumen D2.3; pernyataan benturan kepentingan; kewenangan; kode alasan" (urutan dan pemisah berbeda, perilaku
sejak MAKE-505, bukan bagian CR-269).
