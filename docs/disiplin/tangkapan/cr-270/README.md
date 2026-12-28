# Tangkapan layar CR-270 — Biro Keuangan, tembusan per level penetap, lama masa upaya (P07), Catat Pengajuan

Tangkapan 1x JPEG (1440×900, kualitas 75). Semua data **fiktif**. API **di-mock** di browser sesuai kontrak
`backend/app/Controllers/Api/Disiplin/README.md` (bagian CR-270 dan MAKE-516). Figma halaman ini belum ada; acuan visual adalah
prototipe `docs/disiplin/prototipe/prototipe-disiplin-v31.html` (berkas `p…`, data bawaan prototipe).

| Aplikasi | Isi | Prototipe v31 |
|---|---|---|
| 01 | Detail Kasus Biro Keuangan (Tahap 8): jenis hukuman + masa, tanggal efektif s.d. akhir, nomor/tanggal keputusan, periode potongan seharusnya/realisasi, dampak keuangan | p01 |
| 02 | Biro Keuangan, hukuman pemotongan tunkin: "… · potongan tunkin 25% · 6 bulan", realisasi belum ada | p01 |
| 03 | Keputusan Saya, penetap non-PPK (`jptp`): keberatan "dengan tembusan kepada pejabat yang menetapkan (Kepala Biro Contoh)" + "Batas dihitung 14 hari kerja sejak …" | p03 |
| 04 | Keputusan Saya, penetap PPK (`level_penetap = ppk`): keberatan tanpa kalimat tembusan | p04 |
| 05 | Catat Pengajuan memakai `GET saya/keputusan/{id}`; "Batas pengajuan 25 Jan 2027 · 14 hari kerja" | p05 |

Catatan: pada 04 teks pemutus matriks PPK sendiri memuat "(PP 79/2021 Ps 3 ayat 2)". Versi pertama tangkapan 04 menampilkan dua
rujukan berurutan seperti v31 (p04); sesuai keputusan Sahisnu (28-12-2026) rujukan "(PP 79/2021 Ps 3–7)" tidak ditampilkan bila teks
pemutus sudah memuat "PP 79/2021" (aturan yang sama untuk banding Ps 10–11), dan tangkapan 04 diambil ulang. Perbedaan lain dengan v31: Biro Keuangan menampilkan periode potongan dan dampak keuangan
(diminta Sahisnu, CR-270), v31 hanya jenis hukuman, tanggal efektif, dan nomor keputusan. Widget asisten virtual milik seluruh SIMPEG
dan tidak diubah.
