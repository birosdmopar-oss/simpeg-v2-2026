# Modul F — Dashboard & News (Fase 7)

Controller REST API modul ini (`App\Controllers\Api\Dashboard\*`). Semua controller extends `App\Controllers\Api\ApiController`, route di-group `api/v1/...` dengan filter `jwt` + `role:*` di `Config\RoutesDashboard` (dimuat lewat `Config\Routing::$routeFiles`). Acuan: `docs/fase7/PRD_Fase7_Statistik-GeneratorDokumen.md`.

Dokumentasi endpoint (method, path, payload, role akses) ditulis di sini per task — SOP Bagian 2 langkah 4.

## F-03 Widget Statistik Kepegawaian (MAKE-036) — `StatistikController`

Padanan legacy `hr/chart/*` (`ChartController` di spek). Role **1, 3, 4, 5, 8** (Matriks v2); role 3 (Admin Satker) hanya satker/unit akunnya (`PegawaiScope`, PRD F7-3) dan hanya boleh memilih lingkup miliknya. Format respons ADR-001; parameter lewat `ListQuery` (bentuk array → 422).

| Method | Path | Keterangan |
|---|---|---|
| GET | `api/v1/statistik/lingkup` | Lingkup yang boleh dipilih akun: `{ kementerian: { nama } \| null, unit: [{ id, nama, satker: [{ id, nama }] }] }` (unit/satker status 1 urut `order`, lalu id) |
| GET | `api/v1/statistik/kop` | CR-238: kop halaman cetak Laporan untuk lingkup `lingkup`/`id` (role/lingkup sama dengan statistik; Admin Satker lintas lingkup 403): `{ lingkup: {tipe,id,nama}, kop: { baris1, baris2, alamat: [baris…], logo_kiri, logo_kanan } }` — isi SAMA dengan kop PDF statistik (`KopDokumen::data` dari sumber `KopDokumen::html`): teks huruf besar seperti tercetak, `baris2` kosong untuk kementerian, logo `data:image/png|jpeg;base64,…` (logo `web_config` atau bawaan repo; tanpa path server) atau `null` |
| GET | `api/v1/statistik/{jenis}` | Statistik; `jenis` ∈ `unit-kerja`, `jenis-kelamin`, `jabatan`, `eselon`, `pendidikan`, `usia`, `golongan`, `fungsional`, `agama`, `kinerja`, `detail-jf` (CR-224) |
| GET | `api/v1/statistik/{jenis}/xlsx` | Unduh XLSX statistik yang sama; dicatat di `audit_logs` (`entity` `dokumen_unduhan`, `entity_id` `statistik_{jenis}`, `event` `create`) |
| GET | `api/v1/statistik/{jenis}/pdf` | CR-224: PDF satu statistik (A4 potret, kop `KopDokumen`, tanpa grafik), **hanya** `unit-kerja`, `jenis-kelamin`, `eselon`, `pendidikan`, `jabatan`, `detail-jf`, `agama`, `kinerja` (8 laporan ber-PDF di legacy); jenis lain → 404. Audit `format` `pdf` |
| GET | `api/v1/statistik/semua/xlsx` | CR-224: unduh semua — satu XLSX 11 sheet urutan legacy (`Unit Kerja`, `Jabatan`, `Struktural`, `JF`, `Gol`, `Strata`, `Agama`, `Gender`, `Usia`, `Detail JF`, `Kinerja`) untuk lingkup yang sama; berkas `statistik_semua_{lingkup}{id}_{YmdHis}.xlsx`; audit `entity_id` `statistik_semua` |

Query `statistik/{jenis}` dan `/xlsx`:

| Parameter | Nilai | Keterangan |
|---|---|---|
| `lingkup` | `kementerian` \| `unit` \| `satker` | Tanpa `lingkup` = `kementerian` (role 1/4/5/8) atau satker/unit akun (role 3). `kementerian` dirinci per unit eselon I; `unit` dirinci per satker di bawah unit; `satker` = satu baris |
| `id` | angka | Wajib untuk `unit`/`satker`; unit/satker harus ada dan status 1 (selain itu 404) |

Kode galat: 401 tanpa token; 403 role di luar matriks atau `Lingkup di luar hak akses.`; 404 jenis tidak dikenal / unit / satker tidak ada; 422 `lingkup` tidak dikenal, `id` bukan angka, parameter berbentuk array.

Respons `GET statistik/{jenis}`:

```json
{ "status": "success", "data": {
  "jenis": "unit-kerja", "judul": "Formasi Unit Kerja",
  "lingkup": { "tipe": "kementerian", "id": null, "nama": "<nama_kementerian>" },
  "label_kategori": "Unit Kerja Eselon I",
  "kategori": [ { "id": "3", "label": "Sekretariat Kementerian" } ],
  "seri":     [ { "key": "pns", "label": "PNS" }, { "key": "pppk", "label": "PPPK" } ],
  "baris":    [ { "kategori_id": "3", "label": "Sekretariat Kementerian", "nilai": [120, 15], "total": 135 } ],
  "subtotal": [120, 15], "total": 135,
  "periode": "2026-10-21",
  "cache": { "hit": false, "ttl": 900 } } }
```

Populasi: `pegawai.status = 1` AND `id_jenis_pegawai IN (1 PNS, 6 PPPK)`; sumber = snapshot `pegawai_*`; kategori tanpa data tetap tampil 0; pegawai di unit/satker nonaktif tidak dihitung. Seri per jenis: unit-kerja PNS/PPPK; jenis-kelamin Laki-laki/Perempuan (`jenis_kelamin` 1 = L, selain itu P); jabatan Struktural/Fungsional/Pelaksana/Lain-lain (`id_group_jabatan` 1/2/3/lainnya); eselon = master `sub_group_jabatan` group 1 status 1 urut id; pendidikan = master `jenjang_pendidikan` status 1 urut `order` + "Tanpa data"; usia `≤ 30`, `31–40`, `41–45`, `46–50`, `51–56`, `57–60`, `> 60`; golongan = gol ruang PNS yang muncul (urut `pangkat.order`, CPNS digabung) lalu gol PPPK + "Tanpa data" (CR-386, K-21: total = jumlah pegawai).

Cache (F0-14): key `dashboard_stat_{jenis}_{lingkup}_{id}_{scope}` (scope `all` / `s<id_satker>` / `u<id_unit>` akun role 3), TTL 900 detik; CR-326: dibuang terarah sesudah commit lewat `InvalidasiCacheDomain` (riwayat kp/jabatan/pendidikan/skp-periodik dari `SnapshotSync::sinkronkan`, kolom pegawai yang dibaca, sinkron BKN SKP periodik, koreksi NIP); event riwayat tidak lagi membuang cache; jalur tulis lain basi paling lama TTL (lihat `Libraries/Dashboard/Statistik/StatistikCache.php`). `cache.hit` di respons untuk QA.

XLSX: satu sheet — baris 1 judul (tebal), nama lingkup, `Periode: <d M Y>`, header kolom, data, baris `SUBTOTAL`; nama berkas `statistik_{jenis}_{lingkup}{id}_{YmdHis}.xlsx`, `Content-Disposition: attachment`, `Cache-Control: private, no-store` (persis, CR-151).

CR-224 (spesifikasi `0712_cr224_spesifikasi_laporan.md`, putusan Horii 08-12, mengikuti legacy `L_chart.php`):
- `fungsional`: seri = sub golongan JF (group 2) status 1 urut **nama**; `agama`: seri = master agama status 1 urut `order` (tanpa agama tidak dihitung).
- `kinerja`: selalu **bulan berjalan** (tanpa param); periode BKN `tahun`/`bulan` `jenis_periode` NULL status 1 tanpa id `SKPManual*`, urut id; `hasil_akhir` dinormalisasi `UPPER(TRIM())` ke 5 predikat (`sangat-baik`, `baik`, `butuh-perbaikan`, `kurang`, `sangat-kurang`); nilai lain ikut **total baris** tetapi tanpa kolom (legacy). Tambahan respons: `persentase` (per predikat + total, 2 desimal; 0 bila total 0) dan `periode_bkn` (`{id, nama}` atau `null`). XLSX/PDF menambah baris `PERSENTASE`.
- `detail-jf` (bentuk **pohon**): `{jenis, judul, lingkup, kolom: ["PNS","PPPK","TOTAL"], kelompok: [{label, pns, pppk, total, jabatan: [{label, pns, pppk, total}]}], grand_total: {pns, pppk, total}, periode, cache}`; kelompok per NAMA sub golongan → NAMA jabatan; PNS/PPPK dari teks `pegawai.jenis_pegawai` (legacy); satker status 1 di semua lingkup. XLSX/PDF: `NO | JABATAN FUNGSIONAL | PNS | PPPK | TOTAL`, penutup `GRAND TOTAL`.
- Cache: kunci Kinerja menyertakan bulan berjalan `YYYYMM` (`kinerja202612`), sehingga pergantian bulan tidak menyajikan periode lama; TTL tetap 900 s.
- Format PERSENTASE ikut legacy per keluaran: XLSX `25.00%` (titik, 2 desimal), PDF `25%`/`24,69%` (koma, nol di belakang dibuang); kolom total `100%`.
- PRD Fase 7 F7-11 ("tanpa PDF/print server, tanpa unduh semua") dibalik putusan Horii 03-12.

## F-09 Generator Dokumen (MAKE-037) — `DokumenController`

Padanan legacy `hr/document/*` (`DocumentController` di spek): DUK, Nominatif, Proyeksi Pensiun, Baperjakat. Role **1, 3, 4, 5, 8** (Matriks v2) di filter route; role 3 hanya satker/unit akunnya (`PegawaiScope`, PRD F7-22). **CR-223** (putusan Horii 03-12 + 08-12 opsi (a)): hak per jenis ikut legacy `controllers/hr/Document.php` userAuth (`DokumenService::ROLE_PER_JENIS`) — **DUK** (:12), **Nominatif** (:36), **Baperjakat** (:237) hanya role **1, 4, 5, 8**; **Proyeksi Pensiun** (:84, legacy juga 7) role **1, 3, 4, 5, 8** (role 7 tidak dibuka). Role lain → 403 untuk daftar, PDF, XLSX, dan POST Baperjakat; urutan: role umum (403) → jenis tidak dikenal (404) → role per jenis (403). Jenis legacy lain (KP :60, KGB :108, Tanda Jasa :132, Alamat Struktural :180, Ulang Tahun :204) menyusul CR-226. Lingkup `lingkup`/`id` sama dengan statistik (F-03 di atas). Sumber = snapshot `pegawai_*`; tanpa cache (selalu kueri langsung).

| Method | Path | Keterangan |
|---|---|---|
| GET | `api/v1/dokumen/{jenis}` | Daftar JSON berhalaman; `jenis` ∈ `duk`, `nominatif`, `pensiun`, `baperjakat` (+ 5 jenis CR-226 di bawah). CR-320: populasi `pensiun` dan jenis CR-226 (disaring/diurut di PHP) di-cache `ttlDokumenDetik` (bawaan 900) per jenis + lingkup + segmen scope + filter + cari + tanggal; kunci `dokumen_populasi_*` (CR-326) dibuang lewat `InvalidasiCacheDomain` (riwayat kp/jabatan/pendidikan/kgb/diklat/tanda jasa/alamat, kolom pegawai yang dibaca, koreksi NIP). Unduhan PDF/XLSX tidak memakai cache |
| GET | `api/v1/dokumen/{jenis}/pdf` | PDF lanskap A4 sinkron (`?inline=1` → `inline`, selain itu `attachment`); `jenis` ∈ `duk`, `nominatif`, `pensiun` |
| GET | `api/v1/dokumen/{jenis}/xlsx` | XLSX seluruh kolom legacy; `jenis` ∈ `duk`, `nominatif`, `pensiun` |
| POST | `api/v1/dokumen/baperjakat/pdf`, `api/v1/dokumen/baperjakat/xlsx` | Body JSON `{ nip: string[1..2000] unik, judul: ≤150 (wajib), subjudul?: ≤150, teks?: ≤1000 }` |

Query: `lingkup`, `id` (seperti F-03), `search` (nama/NIP), JSON `page` / `per_page` (default 20, maks 100); Pensiun + `tahun` (default tahun berjalan) dan `sampai` (≥ `tahun`, maks `tahun + 4`).

Cakupan per jenis (F7-19): DUK & Pensiun = PNS aktif (`id_jenis_pegawai = 1`, termasuk CPNS); Nominatif = semua pegawai aktif; Baperjakat = pegawai aktif. Urutan: DUK `pangkat.order` DESC → TMT pangkat → TMT CPNS → tanggal lahir → NIP (F7-17); Nominatif dan Baperjakat F7-18; Pensiun urut TMT pensiun (F7-20).

Respons `GET dokumen/{jenis}`:

```json
{ "status": "success", "data": {
  "jenis": "duk", "judul": "Daftar Urut Kepangkatan",
  "lingkup": { "tipe": "satker", "id": 12, "nama": "<satker>" },
  "parameter": {},
  "kolom": { "nama": "NAMA", "nip": "NIP", "…": "…" },
  "items": [ { "no": 1, "nama": "…", "nip": "…", "…": "…" } ],
  "total": 120, "page": 1, "per_page": 20, "periode": "2026-10-21" } }
```

`kolom` = 37 kolom legacy (DUK/Nominatif/Baperjakat) atau 11 kolom Pensiun; `parameter` Pensiun = `{tahun, sampai}`.

**PDF — fallback F7-15 (ADR-034).** PDF hanya untuk lingkup `unit`/`satker` dan maksimal **1.700 baris** (`DokumenService::PDF_MAKS_BARIS`, hasil uji volume M3); XLSX tanpa batas lingkup.

| Kondisi | Respons |
|---|---|
| PDF `lingkup` kementerian (termasuk tanpa `lingkup` untuk role 1/4/5/8) | 422 `errors.lingkup: ["PDF hanya tersedia per unit/satker."]` |
| PDF unit/satker dengan > 1.700 baris | 422 `errors.lingkup: ["Persempit lingkup atau unduh XLSX."]` |
| Baperjakat PDF dengan > 1.700 NIP | 422 `errors.nip: ["Terlalu banyak NIP untuk PDF (maksimal 1700); kurangi pilihan atau unduh XLSX."]` |

Penolakan lingkup dan batas baris terjadi sebelum throttle dan sebelum render (kecuali batas baris Pensiun, yang baru diketahui sesudah kueri), jadi tidak memakan jatah unduhan dan tidak diaudit.

Kop PDF (`Libraries/Pdf/KopDokumen.php`): nama kementerian dari `web_config` (`pdf_header_nama_kementerian`, lalu `nama_kementerian`), nama unit/satker lingkup, alamat `satker.alamat_pdf_header` / `unit.alamat_pdf_header` bila terisi, selain itu `pdf_header_alamat_kementerian`. **[CATAT] Kop seragam (keputusan Horii 24-11-2026, acuan gambar; CR-191):** tata letak dan logo lewat `Libraries/Pdf/KopResmi.php` (logo kiri/kanan `web_config` atau bawaan repo, garis tipis 1pt) — menggantikan F7-15 "tanpa logo"; `marginAtasKop` 32 → 40; sumber teks tidak berubah (rincian di `Libraries/Kepegawaian/README.md`). Kaki: "Dicetak <d M Y H:i> oleh <NIP/akun> — SIMPEG v2".

Nama berkas `{jenis}_{lingkup}{id}_{YmdHis}.{pdf|xlsx}`; header `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store`.

**Throttle:** unduhan PDF/XLSX maks 6 per menit per akun (key `dok_unduh_<id_pengguna>`) → 429; JSON tidak dibatasi.

### CR-226 — lima dokumen legacy berikutnya (`DokumenLanjutan`)

Putusan Horii 08-12-2026 atas spesifikasi `0812_cr226_spesifikasi_dokumen.md` R1 (K-1..K-10). Endpoint sama dengan
di atas (`GET dokumen/{jenis}`, `GET dokumen/{jenis}/xlsx`). Filter route `$laporan` dan `KontrakMatriksRoleTest` tidak
berubah; hak per jenis lewat `DokumenService::ROLE_PER_JENIS`.

| `jenis` | Legacy | Role | Parameter tambahan | Kolom (XLSX = JSON) |
|---|---|---|---|---|
| `kp` | `hr/document/kp` (Document.php:60) | 1, 3, 4, 5, 8 | `periode_kp` = `april` \| `oktober` | NAMA, NIP, KP (GOL), KP (TMT), PERIODE KP, PANGKAT, JABATAN, SATKER, STRATA |
| `kgb` | `hr/document/kgb` (:108, legacy juga 7) | 1, 3, 4, 5, 8 (role 7 tidak dibuka, putusan (a)) | `jenis_pegawai` = `1` \| `6` | NAMA, NIP, TMT KGB, KGB (TH), KGB (BL), NO SK KGB TERAKHIR, TMT KGB TERAKHIR, GAJI KGB TERAKHIR, ESELON, JABATAN, SATKER, KP (GOL), JENIS PEGAWAI |
| `tanda-jasa` | `hr/document/tj` (:132) | 1, 3, 4, 5, 8 | — | NAMA, NIP, TMT CPNS, LAMA BEKERJA, TANDA JASA TERAKHIR, TGL. PENGHARGAAN TERAKHIR, TANDA JASA BERIKUTNYA, JABATAN, SATKER |
| `alamat-struktural` | `hr/document/alamat_st` (:180) | 1, 4, 5, 8 | `eselon` = `1`..`4` (3 Koordinator, 4 Subkoordinator) | NAMA, NIP, JABATAN, ALAMAT KANTOR, ALAMAT RUMAH, NO. HP, EMAIL (+ `ada_foto` di JSON) |
| `ulang-tahun` | `hr/document/bday` (:204) | 1, 3, 4, 5, 8 | `bulan` = `1`..`12` (bawaan bulan berjalan) | NAMA, NIP, TGL. LAHIR, USIA (TH), SATKER, ESELON, JABATAN |

- **K-1/K-2:** legacy hanya Excel + CSV → **XLSX saja**; `GET dokumen/{jenis}/pdf` untuk kelima jenis → **404**
  "PDF tidak tersedia untuk dokumen ini; unduh XLSX." CSV tidak dibawa.
- **K-3:** kolom = kolom yang tampil/diekspor legacy (`exportOptions ':visible'`); Alamat 7 kolom tanpa FOTO [V2].
- **XLSX mengikuti filter** yang sama dengan daftar (filter per jenis + `search` + lingkup, tanpa paginasi). Baris atas:
  judul, subjudul legacy, nama lingkup, lalu filter aktif ("Periode: Oktober", "Jenis Pegawai: PPPK", "Eselon: …",
  "Bulan: Februari", "Pencarian: …"). Nama berkas `dokumen_{jenis}[_{filter}]_{lingkup}{id}_{YmdHis}.xlsx`, mis.
  `dokumen_kp_oktober_satker12_…`, `dokumen_ulang-tahun_02_kementerian_…` (pencarian tidak masuk nama berkas). Throttle
  dan audit `dokumen_unduhan` sama dengan F-09 (`parameter` = filter + `search`).
- Respons JSON = bentuk F-09 ditambah `subjudul` (aditif; Tanda Jasa menyebut tahun acuan). `parameter` = filter kanonik
  (`{"periode_kp": "oktober"}`, `{"bulan": "2"}`, …); `total` = jumlah baris sesudah filter + `search`.
- **Urutan galat** (F-09): role umum 403 → jenis 404 → role per jenis 403 → lingkup (422/404/403) → parameter per jenis 422.
- **Populasi & aturan** [K] (rinci di `Libraries/Dashboard/Dokumen/DokumenLanjutan.php`):
  - KP: PNS aktif, `tgl_kp` (`RekomendasiKp`, port `get_all_kp`) di tahun berjalan. CR-386 (K-23, keputusan
    25-12-2026): PNS tanpa pangkat tidak ikut di semua lingkup, sama dengan kartu beranda.
  - KGB **K-4 = B per lingkup** (= kartu beranda): kementerian PNS + PPPK, unit/satker PNS saja untuk semua role; TMT
    KGB berikutnya (`RekomendasiKgb`) di tahun berjalan. `gol_ruang` PPPK dari `pmj.gol_pppk`. B-8: legacy role 3 hanya
    14 kolom untuk header 16 — v2 13 kolom yang sama untuk semua role.
  - Tanda Jasa: PNS aktif; tahun acuan = tahun berjalan bila bulan < 9, selain itu tahun depan; baris bila tanggal
    penghargaan (`ProyeksiTandaJasa`) ≤ `{acuan}-08-01`, semua lingkup (yang tertunggak ikut). Tanda jasa terakhir =
    `riwayat_tanda_jasa` 26/27/28 status 1 dengan `tgl_sertifikat` terbaru.
  - Alamat Struktural: aktif, jabatan Nomenklatur (`jenis_jabatan` 1), struktural (`id_group_jabatan` 1) atau
    koordinator/subkoordinator (`jenis_jabatan_koord` 1/2), tanpa saring jenis pegawai; urut kelas jabatan DESC,
    golongan DESC, TMT pangkat ASC, urutan unit/satker. Teks alamat tanpa HTML (baris "\n"). Foto lewat `ada_foto` +
    endpoint foto pegawai.
  - Ulang Tahun: aktif, bulan lahir = `bulan`; urut tanggal lalu nama [V2] (legacy tanpa urutan); usia = umur hari ini.
    Subjudul legacy "Daftar pegawai yang berulang tahun per bulan" (Document.php:220; bulan ada di `parameter`/baris
    filter XLSX). Deviasi kecil [V2]: tanggal lahir tidak valid (kosong/`0000-00-00`) dilewati — legacy `new DateTime()`
    akan galat atau memakai tanggal hari ini.
  - Urutan sekunder semua jenis: `nama`, `nip`.
- **K-5 = A (putusan Horii, ikut legacy; berbeda dari rekomendasi spesifikasi):** Ulang Tahun **tidak** dibatasi
  satker/unit akun Admin Satker — bawaan lingkup kementerian, dan Admin Satker boleh memilih unit/satker mana pun
  (`StatistikService::lingkup(..., tanpaBatasAkun: true)`, tanpa `PegawaiScope`). Untuk FE: daftar pilihan lingkup
  `statistik/lingkup` tetap terbatas akun; jenis ini cukup memakai bawaan kementerian.
- **K-10 = B:** tampilan JSON Alamat Struktural (alamat rumah, No. HP, email akun) dicatat di `audit_logs`
  (`entity` `dokumen_tampilan`, `entity_id` `alamat-struktural`, `event` `create`, `after_json` lingkup + parameter +
  jumlah baris halaman), selain audit unduhan XLSX.
- Kartu beranda KP/TJ (kementerian) = `total` dokumen (dikunci test). **Kartu TJ lingkup satker/unit berbeda** dari
  dokumen: kartu menghitung tanggal penghargaan TEPAT `{acuan}-08-01` (`=`, `L_user::dashboard_satker/unit` [K]),
  dokumen memakai `≤ {acuan}-08-01` untuk semua lingkup (LD:346-384), sehingga dokumen satker/unit juga memuat yang
  tertunggak dan bisa lebih banyak dari kartu. KGB: kartu memakai "≤ tahun berjalan", dokumen
  "= tahun berjalan" (legacy), tetapi `RekomendasiKgb` tidak pernah menghasilkan TMT sebelum tahun berjalan, sehingga
  angkanya sama (dikunci test).

**Audit (F7-27):** setiap unduhan berhasil dicatat di `audit_logs` (`entity` `dokumen_unduhan`, `entity_id` = jenis, `event` `create`, `after_json` `{jenis, format, lingkup, id, parameter, jumlah_baris}`); dicatat sesudah berkas dibangun, kegagalan audit → 500 (fail-closed). 401/403/404/422/429 tidak diaudit.

Kode galat: 401 tanpa token; 403 role di luar matriks / lingkup di luar hak; 404 jenis tidak dikenal, `GET dokumen/baperjakat/{pdf|xlsx}` (harus POST), unit/satker tidak ada; 422 parameter tidak sah, rentang pensiun, body Baperjakat (termasuk NIP tidak ada / nonaktif / di luar scope → `errors.nip`, maks 20 NIP ditampilkan), fallback PDF di atas; 429 throttle.

## F-13 Beranda per role (MAKE-087, Jalur D) — `BerandaController`

PRD Fase 7 v2.0 §5.10. Config: `Config\Dashboard`. Logika: `Libraries\Dashboard\Beranda\RingkasanBeranda`.

### `GET api/v1/dashboard/ringkasan` (jwt, role 1–8)

Bentuk respons menurut keluarga role ikut legacy (`User.php:526-567`).

**Admin (role 1/3/4/5/8)** — padanan tile `views/user/dashboard_ad.php:46-200`:

```json
{"status": "success", "data": {
  "keluarga": "admin",
  "lingkup": {"jenis": "kementerian|satker|unit", "id": null},
  "tampilan_komposisi": "donut|angka",
  "tanggal": "2026-11-10",
  "total_aktif": 1200,
  "pengingat": [{"kode": "pensiun", "label": "Pensiun", "jumlah": 12}, {"kode": "kp", "label": "Naik Pangkat", "jumlah": 40}, "..."],
  "tile": [{"kode": "pns", "label": "Total PNS", "kelompok": "komposisi", "jumlah": 1000, "persen": 83}, "..."]
}}
```

- `tile` berurutan seperti view legacy: `pns`, `ptt`, `non_pns`, `staf_khusus`, `tenaga_ahli` (kelompok `komposisi`),
  `tb`, `ib`, `cltn`, `cuti`, `presensi_online` (kelompok `hari_ini`), `pppk` (`komposisi`). `persen` = round(jumlah /
  total_aktif × 100), 0 bila total 0.
- Lingkup: role 1/4/5/8 = kementerian; role 3 = satker akun (bila `id_satker` ada) atau unit akun, lewat
  `pegawai_mutasi_jabatan` persis legacy dashboard. Satker ada tetapi bukan angka kanonik → semua 0 (fail-closed).
- "Hari ini" = tanggal bisnis WIB (`tanggal`). TB kementerian termasuk periode perpanjangan; role 3 tanpa (Q7-41 [K]).
- Pengecualian NIP `dashboard.nipDisembunyikan` (Q7-41) diterapkan di tile yang sama dengan legacy (lihat docblock
  `RingkasanBeranda`); NIP tidak pernah ada di respons.
- `tampilan_komposisi` = saklar `Config\Dashboard::$tampilanKomposisi` (Q7-36): `donut` [V2] / `angka` (persis legacy).
  Data sama untuk kedua mode.
- Cache: angka komposisi/total/CLTN per lingkup `ttlRingkasanDetik` (bawaan 900); TB/IB/cuti/presensi online selalu baru.

- `pengingat` (M2): 4 kartu `dashboard_ad.php:8-37` — `pensiun`, `kp` (Naik Pangkat), `tj` (Tanda Jasa), `kgb` — ikut
  `L_user::dashboard_*` + `L_employee::get_*` per lingkup (rincian `PengingatBeranda`): Pensiun/KP tahun berjalan (PNS); KGB
  ≤ tahun berjalan (kementerian PNS+PPPK, satker/unit PNS); Tanda Jasa ≤ tahun acuan (tahun depan bila bulan ≥ 9) di
  semua lingkup (CR-386, K-19). Tanpa pengecualian NIP. Cache per lingkup + tanggal.

**Pegawai (role 2/6/7)** — `{"keluarga": "pegawai", "tanggal": "2026-11-10", "prediksi": [...], "bawahan": {...},
"kelengkapan": [...]}` (M2b). `prediksi` per kartu
`{kode, label, tanggal|null, teks ("Bulan Tahun")|null, sisa ("N Tahun M Bulan")|null}` + khusus `kp`: `jenis` `ST|JF`,
`pangkat_puncak`, `ak` `{sekarang, target, kurang}` (JF). Role 2: `pensiun` (BUP jabatan), `kp` (port `next_kp`; JF bila
`pmj.id_group_jabatan` = 2 → AK `AkPermenpanrb`), `tj` (port `next_tj`), `kgb` (`next_kgb`); role 7: `pensiun` = `pmj.mhpk_akhir`
+ `kgb`; role 6: `[]`. KP/TJ/KGB `null` bila tidak sebelum tanggal pensiun.

`bawahan` (role 2 saja, ikut `dashboard_pns`): `{atasan, presensi: [{nama, jam_masuk, jam_pulang}], ak: [{order, nama, nip,
gol_ruang, satker, jabatan, ak_now, ak_kp, kurang}]}` — bawahan dari `pmj.id_atasan_es_*` / `*_koord` milik jabatan atasan
(Eselon I tanpa bawahan, cabang mati legacy); presensi `dh_online` hari ini; AK hanya bawahan JF.

`kelengkapan` (role 2 dengan `pegawai.id_jenis_pegawai = 1`; selain itu `[]`): `[{kode, label, persen}]` hanya kartu < 100%,
urut legacy `L_user.php:647-700` — `data-umum` (Data Umum), `alamat`, `keluarga`, `pendidikan`, `kp` (Data Pangkat), `jabatan`,
`kgb`, `tanda-jasa`. `kode` = tab Detail Pegawai (FE menautkan ke `/pegawai/{nip}?tab=<kode>`). Aturan per kartu dan deviasi
(Q-D13..Q-D17): `app/Libraries/Dashboard/README.md` bagian "Kelengkapan data".

Kode galat: 401 tanpa token.

### `GET api/v1/dashboard/direktur` (role 1, 4)

`{"items": [{"nama": "Dr. Nama, M.Par.", "politeknik": "Politeknik …", "masa_kerja": "2 Tahun 3 Bulan"}]}` — pegawai aktif
dengan `pmj.id_jabatan` ∈ `Config\Dashboard::$idJabatanDirektur` (Q7-38), satu baris per jabatan (TMT terbaru), urut TMT
DESC; masa kerja sampai hari ini WIB ('' bila < 1 bulan). 401/403.

### `GET api/v1/dashboard/ulang-tahun?hari=ini|besok` (jwt, role 1–8) — Q7-45

`{"hari": "ini", "items": [{nip|null, nama, tanggal_lahir ("10 November 1985"), jenis_pegawai|null, jabatan, satker|null,
khusus, ada_foto, foto_kunci}]}`. Aturan pemilihan [K] `helpers/function_helper.php:1419-1475` (getTodayBday/getTomorrowBday):
bulan-hari `tgl_lahir` = hari ini/besok WIB, `pegawai.status = 1`, `pmj.id_satker` ∉ `Config\Dashboard::$idSatkerDikecualikanUlangTahun`
([171]; tanpa snapshot jabatan ikut tersaring), satu baris per NIP, seluruh kementerian; urutan [I] NIP ASC. Field = view
`dashboard_ad.php:250-298`; baris `nip = '1'` → `khusus` (nama, tanggal, `$labelJabatanNipSatu`). `hari` lain → 422.

### `GET api/v1/dashboard/ulang-tahun/{nip}/foto` (jwt, role 1–8) — Q-D19

Foto (`BiodataServiceInterface::fotoSistem`, tanpa cek lingkup PegawaiScope) HANYA bila `{nip}` ada di daftar ulang tahun hari
ini atau besok; selain itu / tanpa foto → 404 seragam. Header sama dengan `pegawai/{nip}/foto` (`no-store`, `nosniff`).

### Butir terbuka

- **Q-D18 (A, Horii 10-11-2026):** pengecualian NIP ulang tahun legacy lewat `.env` rahasia `dashboard.nipDikecualikanUlangTahun`
  (diisi operator dari legacy; kosong = tanpa pengecualian); berlaku untuk daftar dan foto (404).
- **Q-D12 (A, Horii 10-11-2026):** akun di `.env` rahasia `dashboard.penggunaLihatSemua` (daftar `id_pengguna`) tidak memakai
  pengecualian `dashboard.nipDisembunyikan` (persis legacy: `$whereHide_nip` kosong untuk akun tertentu); kosong = semua akun
  memakai pengecualian.
- **Deviasi [V2] Tanda Jasa satker/unit** (Horii 10-11-2026): tahun acuan sama dengan kementerian, sejak CR-386 juga `≤`; rollback
  `Config\Dashboard::$tandaJasaIkutLegacy = true`. Rincian (a)–(d): `app/Libraries/Dashboard/README.md`.
- **[V2] KP tanpa pangkat** (CR-386, K-23, Horii 25-12-2026): PNS dengan `gol_ruang` kosong tidak dihitung di kartu maupun
  daftar, di semua lingkup.
- **Kelengkapan data (Q-D13..Q-D17, semua A, Horii 10-11-2026):** diterapkan; rincian deviasi di README library.
- **M3 (lanjutan MAKE-087):** pemasangan komponen Jalur A (popup, banner, berita) dan Jalur B (ringkasan SKL) setelah komponennya ada di `main`.
