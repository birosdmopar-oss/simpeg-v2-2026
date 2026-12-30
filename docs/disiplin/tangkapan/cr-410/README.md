# Tangkapan layar CR-410 — dampak keuangan per kasus dan istilah Biro Keuangan (butir E, B)

Tangkapan 1x JPEG (1440×900, kualitas 75). Semua data **fiktif**. API **di-mock** di browser sesuai kontrak
`backend/app/Controllers/Api/Disiplin/README.md` (bagian CR-410); status dan KPI Kasus Berdampak Keuangan tiruan sama dengan hasil
`KeuanganDisiplin` untuk baris yang tampil (DT-2026-0005: bermasa tanpa persen tunkin → "Penyesuaian berjalan", dihitung di KPI
"Potongan/penyesuaian berjalan"). Acuan visual: prototipe `docs/disiplin/prototipe/prototipe-disiplin-v31.html` (berkas `p…`, data
bawaan prototipe). Widget asisten virtual milik seluruh SIMPEG dan tidak diubah.

| Aplikasi | Isi | Prototipe v31 |
|---|---|---|
| 01 | Tahap 5: "Berdampak keuangan?" Ya (terisi dari jenis), kolom Dampak keuangan wajib, jalur 6 → 7 → 8 → 9 | p01 |
| 02 | Tahap 5: PIC memilih Tidak → kolom Dampak keuangan tidak tampil, jalur tanpa Tahap 8 | p01 |
| 03 | Kasus Berdampak Keuangan (Biro Keuangan): KPI "Potongan/penyesuaian berjalan" dan "Tindak lanjut dimulai tepat periode", status "Penyesuaian berjalan" | p03 |
| 04 | Tahap 8: isian "Nilai potongan/penyesuaian per periode (Rp)" | — |

Perbedaan dengan v31: v31 memakai satu istilah "Potongan berjalan"/"Potongan dimulai tepat periode"; aplikasi membedakan potongan
(persen tunkin) dan penyesuaian (bermasa tanpa persen) sesuai keputusan Sahisnu 28-12-2026.
