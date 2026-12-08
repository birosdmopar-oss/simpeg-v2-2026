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

### Kop (Q1 bertahap — BELUM TERSAMBUNG)

Endpoint kop belum ada; menyusul lewat **CR-238 BE** (ReadOne). Sementara halaman cetak **tanpa kop**.

Yang sudah disiapkan:
- tipe `KopLaporan` di `types.ts`: `{ nama_kementerian, nama_unit, alamat, logo_kiri_url, logo_kanan_url }` = usulan
  `0812_cr225_usulan_cetak.md` §3, dari `KopDokumen`/`KopResmi` yang sama dengan PDF;
- komponen `components/LaporanKop.vue` merender kop bila tidak null;
- `laporanService.kop()` sekarang selalu mengembalikan `null` (dipanggil halaman cetak bersama data statistik).

Saat CR-238 di main: isi `laporanService.kop()` dengan `GET` endpoint kop, tambahkan parameter lingkup (`pilihan`, sama dengan statistik) dan teruskan `pilihan.value` dari `LaporanCetakPage`, sesuaikan
`KopLaporan` dengan kontrak final, dan tambahkan test. Galat kop tidak menggagalkan halaman (ditangkap → tanpa kop).
