# Tangkapan layar MAKE-507 — Panel Tahap 3–5 (Pemeriksaan, Analisis, Keputusan)

Tangkapan 1x JPEG (1440×900, kualitas 75). Semua data **fiktif** (nama, NIP, nomor surat, kasus). API **di-mock**
di browser sesuai kontrak `backend/app/Controllers/Api/Disiplin/README.md` (detail kasus, `referensi`, PATCH isian,
`selesaikan` termasuk 422 `isian_tidak_konsisten` CR-265). Figma halaman ini belum ada; acuan visual adalah prototipe
`docs/disiplin/prototipe/prototipe-disiplin-v28.html` (berkas `p…`).

| Aplikasi | Isi | Prototipe |
|---|---|---|
| 01–03 | Tahap 3 dengan BAP (PNS): indikasi pidana K-42 tanpa default, pola, ketentuan dengan angka + saran PNS | p01, p01b |
| 04 | Ganti D2.2 di Tahap 3, alasan versi hanya K04 | p01b |
| 05–06 | Tahap 3 tanpa pemeriksaan (PPPK): catatan, saran ketentuan PPPK | p01 |
| 07 | Konfirmasi selesaikan Tahap 3 | — |
| 08–10 | Tahap 4: ringkasan, usulan (termasuk Tidak terbukti), pejabat penetap dari matriks, konfirmasi | p02 |
| 11–13 | Tahap 5 terbukti, Plt + hukuman berat: galat K-44 di field "Menandatangani sebagai" | p03, p03b |
| 14–15 | Konfirmasi selesaikan, lalu 422 dari server ditampilkan di field | p04 |
| 16 | Plt + hukuman ringan: boleh | p03 |
| 17–19 | Tahap 5 tidak terbukti + itikad buruk (pelapor pegawai, catatan wajib), konfirmasi | p05, p06 |

Perbedaan dengan prototipe: prototipe belum punya field penandatangan Plt/Plh (K-43/K-44), dan itikad buruk di
prototipe muncul setelah kasus ditutup, sedangkan di aplikasi diisi di Tahap 5 (hasil tidak terbukti).
