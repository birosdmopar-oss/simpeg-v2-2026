# Fitur Laporan (statistik kepegawaian)

Padanan legacy `hr/chart/*`. Kontrak API: `backend/app/Controllers/Api/Dashboard/README.md` (F-03, CR-224).

## Halaman

| Rute | Berkas | Keterangan |
|---|---|---|
| `/laporan/:tipe` | `views/LaporanPage.vue` | 11 tipe (`LAPORAN_TIPE`, urutan menu legacy); Detil JF = tabel pohon |
| `/laporan/:tipe/cetak?lingkup=&id=` | `views/LaporanCetakPage.vue` | Halaman cetak terpisah (tanpa layout aplikasi), hanya 8 tipe `LAPORAN_CETAK` |

## Tombol per tipe (CR-225, putusan Horii 08-12 K-1)

- **Unduh semua (Excel)** — semua tipe → `GET statistik/semua/xlsx` (lingkup yang dipilih).
- **Ekspor** — Excel semua tipe; PDF hanya `LAPORAN_PDF` (8 tipe legacy). Golongan, Usia, Fungsional tanpa PDF.
- **Cetak** — `LAPORAN_CETAK` (8 tipe yang sama), membuka halaman cetak di tab baru.

## Halaman cetak

- Ikut legacy `views/hr/chart/print/<v>.php`: judul + lingkup, "Periode: <tanggal>", grafik batang hanya `CETAK_BERGRAFIK`,
  tabel + Subtotal (Kinerja + Persentase), Detil JF pohon + Grand Total. A4 potret; Strata Pendidikan lanskap
  (`CETAK_LANSKAP`, `@page lanskap`).
- Cetak otomatis sekali setelah data/grafik siap, kecuali `CETAK_TANPA_OTOMATIS` (Detil JF, ikut legacy).

### Kop (CR-238)

Kop seragam CR-191 dari `GET statistik/kop?lingkup=&id=` (lingkup sama dengan statistik): `laporanService.kop(pilihan)` →
`components/LaporanKop.vue` (logo kiri | baris 1 · baris 2 · alamat | logo kanan, garis 1 pt, lebar kolom ikut
`KopResmi`; lanskap untuk Strata Pendidikan). Kop dimuat bersamaan dengan data; gagal dimuat → halaman dicetak tanpa kop
(tanpa teks tambahan). Cetak otomatis menunggu kop + data (logo didekode) + grafik.
