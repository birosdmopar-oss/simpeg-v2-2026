# Tangkapan layar MAKE-514 — pola "Di luar Tabel 1 (lainnya)" (K-46, DBV-505)

Tangkapan 1x JPEG (1440×900, kualitas 75; berkas `…-penuh` satu halaman penuh). Semua data **fiktif** (nama, NIP, nomor surat,
kasus). API **di-mock** di browser sesuai kontrak `backend/app/Controllers/Api/Disiplin/README.md` (bagian MAKE-514). Figma halaman
ini belum ada; acuan visual adalah prototipe `docs/disiplin/prototipe/prototipe-disiplin-v28.html` (berkas `p…`, pola
"— · Tidak terkait Tabel 1").

| Aplikasi | Isi | Prototipe |
|---|---|---|
| 01 | Tahap 2: perkiraan pola "Di luar Tabel 1 (lainnya)" dengan uraian perbuatan (penghitung n/200, dasar SK 116) | p01, p01b |
| 02 | Tahap 2: daftar pola, kode 0 berlabel "Di luar Tabel 1 (lainnya)" tanpa nomor | p01 |
| 03–04 | Tahap 2: uraian kosong → wajib; "Lengkapi: uraian perbuatan (di luar Tabel 1)", tombol selesai nonaktif | — |
| 05 | Tahap 2: galat 422 server tampil di kolom uraian | — |
| 06 | Tahap 3: pola utama lainnya, keterkaitan terkunci "Tidak terkait Tabel 1", uraian wajib | p02, p02b |
| 07 | Tahap 3: tanpa saran Tabel 1, catatan "Ketentuan diisi manual …", "Tambah ketentuan lain" | p02b |
| 08 | Tahap 3 halaman penuh | p02b |
| 09 | Tahap 3: uraian kosong → wajib | — |
| 10 | Tahap 4: ringkasan "Di luar Tabel 1 (lainnya): <uraian>", keterkaitan "Tidak terkait Tabel 1" | p03 |

Perbedaan dengan prototipe: prototipe belum punya isian uraian perbuatan, kategori keterkaitan tetap dapat dipilih bebas (mis.
"Kuat") untuk pola tidak terkait, dan label kode 0 masih "— · Tidak terkait Tabel 1 (pelanggaran disiplin lain)". Aplikasi mengikuti
K-46. Widget asisten virtual milik seluruh SIMPEG dan tidak diubah.

Review Sahisnu (15-12-2026): tangkapan sesuai; juga sudah dicocokkan dengan prototipe v31, yang memuat fitur ini (berkas `p…` di
atas berasal dari v28, yang belum memuatnya).
