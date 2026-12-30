# Tangkapan layar MAKE-505 (sesudah CR-262)

Pembanding visual layar irisan 2 (Registrasi, Detail Kasus Tahap 1–2, Tugas Saya, Daftar Kasus) terhadap prototipe v28
(`docs/disiplin/prototipe/prototipe-disiplin-v28.html`). Tangkapan diambil sesudah perbaikan CR-262.

- **Resolusi:** viewport 1440 × 900, skala 1x, JPEG kualitas 75. Berkas `*-penuh` = satu halaman penuh.
- **Data fiktif:** semua nama, NIP, nomor kasus, dan berkas adalah contoh ("Budi Contoh", "Sari Contoh", dst.), bukan data
  pegawai sebenarnya.
- **API tiruan:** layar aplikasi diambil dari server pengembangan frontend dengan respons API tiruan (Playwright `page.route`),
  tanpa backend dan tanpa database. Tanggal hari ini dipatok 11-12-2026 (WIB).
- **Prototipe:** layar `p…` diambil dari berkas prototipe dengan data bawaannya; kasus Tahap 1/Tahap 2 dibuat dengan menyalin
  kasus contoh prototipe karena seed prototipe tidak punya kasus berjalan di tahap itu.

## Daftar layar aplikasi

| Berkas | Isi | Pasangan prototipe |
|---|---|---|
| `01-registrasi-kosong.jpg` | Registrasi Temuan, form kosong | `p01-registrasi.jpg`, `p01b-registrasi-penuh.jpg` |
| `02-registrasi-dropdown-terlapor.jpg` | Hasil pencarian terlapor membuka ke bawah; halaman digulir otomatis agar 6 hasil terlihat (CR-262) | `p02-registrasi-dropdown.jpg` |
| `03-registrasi-terisi-kartu.jpg` | Kartu pelapor dan terlapor; kartu terlapor memuat status kepegawaian, pangkat/golongan, atasan langsung (CR-262) | `p01b-registrasi-penuh.jpg` |
| `03b-registrasi-terisi-penuh.jpg` | Form Registrasi terisi, satu halaman penuh | `p01b-registrasi-penuh.jpg` |
| `03c-registrasi-konfirmasi.jpg` | Dialog konfirmasi "Registrasi temuan?" (K-39) | — |
| `04-detail-tahap1-lengkapi.jpg`, `04b-detail-tahap1-penuh.jpg` | Detail kasus Tahap 1, daftar "Lengkapi" dan dokumen | `p04-detail-tahap1.jpg` |
| `05-detail-tahap1-ubah-isian.jpg`, `05b-…-penuh.jpg` | Ubah isian registrasi selama Tahap 1 (K-36) | `p04-detail-tahap1.jpg` |
| `06-detail-tahap1-konfirmasi-simpan.jpg` | Konfirmasi simpan perubahan isian Tahap 1 | — |
| `07-tahap2-lanjut-benturan-ada.jpg`, `07-…-penuh.jpg` | Tahap 2 hasil lanjut, benturan "Ada"; catatan dasar hukum Jalur/Kewenangan/Benturan; dokumen D2.1, D2.2 (CR-262) | `p07-tahap2-lanjut.jpg` |
| `08-tahap2-hentikan.jpg`, `08-…-penuh.jpg` | Tahap 2 hasil dihentikan; dokumen D2.1, D2.3 | `p08-tahap2-hentikan.jpg` |
| `09-tahap2-alihkan.jpg`, `09-…-penuh.jpg` | Tahap 2 hasil dialihkan (kewenangan "Dialihkan ke instansi lain"); dokumen D2.1, D2.3 | `p09-tahap2-alihkan.jpg` |
| `10-tahap2-gabung.jpg`, `10-…-penuh.jpg` | Tahap 2 hasil digabung (G01 otomatis), catatan "Bukti dan pelapor akan ditautkan ke kasus induk." | `p10-tahap2-gabung.jpg` |
| `11-tahap2-gabung-pilih-induk.jpg` | Pilihan kasus induk terbuka (K-37) | `p10-tahap2-gabung.jpg` |
| `12-selesaikan-konfirmasi.jpg` | Konfirmasi selesaikan Tahap 2 | — |
| `13-tugas-saya.jpg` | Tugas Saya; tenggat "18 Des 2026 · sisa 5 HK" / "9 Des 2026 · Lewat 2 HK" (CR-262) | `p13-tugas.jpg` |
| `14-daftar-kasus.jpg` | Daftar Kasus dengan saringan bawaan "Kasus aktif" dan tenggat + sisa HK (CR-262) | `p14-daftar-kasus.jpg` |

Halaman modul Disiplin belum punya frame Figma; tampilan mengikuti pola halaman lain yang sudah sesuai Figma (PN-D7).
