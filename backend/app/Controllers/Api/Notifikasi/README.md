# Modul F-08 — Pusat Notifikasi & Inbox (`api/v1/notifikasi*`)

Fase 7 Jalur C, MAKE-085. Acuan: PRD Fase 7 v2.0 §5.9, §6, §7 (`docs/fase7/PRD_Fase7_v2_Dashboard-Konten-Notifikasi.md`).
Padanan legacy: `hr/notification/{index,need_approval,ah,delete}` (`controllers/hr/Notification.php` = `NC`,
`libraries/hr/L_notification.php` = `LN`) dan penghitung lonceng `core/MY_Controller.php:20-175`.

Kode: controller `NotifikasiController`, route `Config/RoutesNotifikasi.php`, logika `Libraries/Notifikasi/Pusat/`,
antarmuka `Interfaces/Notifikasi/`.

## Prinsip
- **Agregator baca-saja.** Modul ini tidak membuat notifikasi. Ia membaca sumber yang sudah ditulis modul lain dan hanya
  menulis penanda baca/hapus pada kolom yang sudah ada.
- **Sumber:**
  - S1 `inbox`/`inbox_msg` v2: layanan cuti/TB/IB/PMK (Fase 4), termasuk tembusan Ketua Tim (Q7-32).
  - S2 `show_notif` tabel sumber: riwayat, biodata (`pegawai_hist`), LKH (`riwayat_lckh`), Konket (`absen_ijin`).
  - S3 antrean approval.
  - S4 histori approval.
  - Sumber modul lain lewat `SumberNotifikasiInterface`: berita F-07, binding `Services::sumberNotifikasiBerita()`
    (`SumberBerita`, aktif sejak DBV-032 + F-07; `berita_belum_dibaca` = angka, bukan null).
- **BP8-1:** tiket Halo Simpeg hanya angka lewat `RingkasanTiketInterface` (`Services::ringkasanTiket()` =
  `HaloSimpeg\RingkasanTiket`, MAKE-071). Kode modul ini dilarang memuat nama tabel tiket atau tabel berita (`PusatNotifikasiArsitekturTest`).
- **Waktu** dikirim UTC ISO `YYYY-MM-DDTHH:MM:SSZ`.

## Endpoint
| Method & path | Role | Isi |
|---|---|---|
| `GET notifikasi/ringkasan` | semua role login [K `MY_Controller:27-28,117-123`] | Kontrak lonceng. Lihat bagian di bawah |
| `GET notifikasi?status=belum\|semua&page=&per_page=` | 2, 3, 6, 7 [K `NC:12`] | Daftar gabungan, terbaru dulu (`per_page` maks 50). Respons `{ items, total, belum_dibaca, page, per_page }` |
| `POST notifikasi/baca` | 2, 3, 6, 7 | Body `{ ids: ["<sumber>:<id>", ...] }` (1–100) atau `{ semua: true }` → `{ diubah }` |
| `DELETE notifikasi/{sumber}/{id}` | 1, 2, 6, 7 [K `NC:120`] | S2 → `show_notif` 2 [K] → `{ dihapus: true }`. S1 layanan / bukan milik / tidak ada → 404 (Q7-33) |
| `GET notifikasi/butuh-approval?page=&per_page=` | 1, 2, 3 [K `NC:39`] | `{ total, grup, riwayat }`. Rincian di bawah tabel |
| `GET notifikasi/histori-approval?bulan=YYYY-MM&page=&per_page=` | 1, 2, 3 [K `NC:68`] | `{ bulan, pilihan_bulan (12 bulan terakhir, bulan ini dulu), items, total, page, per_page }`. Bulan di luar daftar → 422 |

Rincian `GET notifikasi`:
- Bentuk item: `{ id: "<sumber>:<id>", sumber, judul, keterangan, status_label, reason_note, url_fe, dibaca, waktu, dapat_dihapus }`.
- Nilai `sumber`: `layanan` (S1), slug jenis riwayat (`alamat`, `kp`, …), `konket`, `lkh`, `biodata`, `berita`.
- Gabungan dibatasi 500 notifikasi terbaru [V2].

Rincian `GET notifikasi/butuh-approval`:
- `grup`: daftar `{ kode, label, jumlah, url_fe }`. Grup bernilai 0 tidak dikirim.
- `riwayat`: daftar item riwayat lintas pegawai yang menunggu proses (role 1/3; `null` untuk role 2). Bentuk item = item
  daftar + `nip`, `nama`.

### Kontrak lonceng (Jalur D dan FE)
`{ notifikasi_belum_dibaca: int, butuh_approval: int, berita_belum_dibaca: int|null, tiket_belum_dibaca: int|null, diperbarui_at }`.
- `null` = sumber belum tersedia, bukan 0.
- `tiket_belum_dibaca` (MAKE-071, PRD Fase 8 v1.3 §6.2, AC-E06.9) = `total` `GET halo-simpeg/tiket/ringkasan`: tiket milik sendiri
  `is_read = 2` + (bila petugas aktif) tiket kategori yang dipegang `is_read_off = 2` yang bukan milik sendiri. Role 1–7 berupa
  angka; role 8 selalu 0. Sumber: `App\Libraries\HaloSimpeg\RingkasanTiket` lewat `RingkasanTiketInterface` (BP8-1: modul
  notifikasi tetap tidak membaca tabel tiket).
- `notifikasi_belum_dibaca` hanya untuk role 2/3/6/7 dan `butuh_approval` hanya untuk role 1/2/3; role lain bernilai 0
  [K `MY_Controller:127-171`].
- Field baru hanya aditif.

## History Pengajuan pegawai (CR-242, putusan Horii 09-12-2026 K-1..K-13)

Tab "History Pengajuan" di halaman Notifikasi untuk role 2/6/7 [V2] (legacy tidak punya halaman ini; padanan terdekat
daftar notifikasi `LN:3052-3300`). Kode: `PengajuanSayaController`, logika `Libraries/Notifikasi/Pengajuan/`. Tanpa skema.

| Method & path | Role | Isi |
|---|---|---|
| `GET notifikasi/pengajuan?jenis=&status=&q=&page=&per_page=` | 2, 6, 7 | `{ items, total, page, per_page, jumlah_per_status: { menunggu, disetujui, ditolak } }` |
| `GET notifikasi/pengajuan/{jenis}/{id}` | 2, 6, 7 | item + `approver`, `nilai_diajukan`, `perubahan`, `berkas`, `url_kelola_data`. Bukan milik / bukan pengajuan / status 10 → 404 |

- Jenis (K-1): `biodata` (`pegawai_hist`), riwayat self-service `alamat`, `diklat`, `keluarga`, `organisasi`, `pendidikan`,
  `seminar`, `skp`, usulan `karpeg`, `kariskarsu` (label Karis/Karsu menurut jenis kelamin, K-7). Filter `jenis` juga
  menerima `semua` dan `riwayat`. Role 6 hanya `biodata`, `pendidikan`, `alamat` (K-6). Jenis lain → 422.
- Pengajuan riwayat/usulan (K-2): `status IN (0,2,3) OR approved_by IS NOT NULL OR notif_date IS NOT NULL`, status
  NULL/10 tidak tampil. Biodata: `flag_update` 1/2/3, `status` baris ≠ 10; pengaju tidak dibedakan (K-11).
- Status kontrak: 0 Menunggu, 1 Disetujui, 2 Ditolak, 3 Diproses (hanya bila flag Diproses aktif; bila tidak → 0). Biodata
  `flag_update` 1→0, 3→1, 2→2. Satu baris = status terkini (K-13).
- `tanggal_pengajuan`: biodata `created_at`; riwayat Menunggu `updated_at` (pengajuan ulang terakhir), selain itu `created_at`.
  `tanggal_diproses`: `notif_date`, cadangan `updated_at`; `null` untuk Menunggu. Urut `tanggal_pengajuan DESC, jenis, id DESC`.
- `q` (≤ 100 karakter, escape LIKE) dicari di ringkasan per jenis + label jenis. `per_page` 1–50 (default 10).
- `dibaca` (K-10) = `show_notif != 1` untuk Disetujui/Ditolak, `null` untuk Menunggu; tandai lewat `POST notifikasi/baca`
  dengan id yang sama (`<jenis>:<id>`). Tidak disaring `show_notif`; tidak ada aksi hapus di History.
- Detail biodata: `nilai_diajukan` per `kolom_diajukan` (NULL = semua kelompok); `perubahan` ("Data saat ini" vs diajukan)
  hanya untuk Menunggu, selain itu `null` (P-6 tanpa snapshot). Detail riwayat: `perubahan` `null` (K-8).
- `berkas[].url_unduh` = path endpoint yang sudah ada, RELATIF terhadap `api/v1` (baseURL axios FE; tanpa prefiks ganda):
  `/pegawai/{nip}/lampiran/{id}/unduh`, `/pegawai/{nip}/riwayat/{jenis}/{id}/berkas/{kolom}`, `/biodata/pengajuan/{id}/foto`.
  Label berkas usulan dari `Karpeg::BERKAS` / `Kariskarsu::BERKAS` (cadangan nama kolom).
- Catatan:
  - `tanggal_pengajuan` status 3 (flag Diproses aktif) = `updated_at`, sama seperti Menunggu.
  - Kueri lampiran (`document_attachment` per NIP + kode + `id_entri`) ditulis ulang di service ini, sejajar dengan
    `AttachmentService::daftar()`, supaya satu kueri per detail tanpa otorisasi lampiran ganda; ubah keduanya bersamaan.
  - `updated_at` beberapa tabel riwayat ikut bergeser saat `POST notifikasi/baca` (ON UPDATE, perilaku lama F-08), sehingga
    `tanggal_diproses` cadangan (`notif_date` NULL) dapat berubah setelah dibaca.
- `approver.nama` [V2]: nama pegawai akun `approved_by` (cadangan username); `null` bila tidak ditemukan.
- Lonceng (K-5 c): `notifikasi/ringkasan` TIDAK berubah; panel lonceng memanggil `GET notifikasi/pengajuan?per_page=5` saat dibuka.

## Role & sumber per role
- **Daftar notifikasi:**
  - UL 2/7: jenis riwayat daftar legacy (`LN:2464-2482`).
  - UL 6: jabatan, pendidikan, alamat (`LN:2765`).
  - Semua role di atas juga mendapat Konket, LKH, biodata, dan S1 (bila akun ber-NIP).
  - Role 3: berita (adapter) [K `LN:2886-3050`].
- **Butuh approval:**
  - Role 1: riwayat self-service status 0/3, usulan Karpeg/Karis, biodata, Konket `W` induk, berita.
  - Role 3: riwayat status 0, biodata, Konket, dalam lingkup jalur proses PegawaiScope.
  - Role 2: LKH atasan, cuti AL/PyB, TB/IB/PMK PIC, dihitung lewat service antrean modul masing-masing (kondisi tunggal
    dengan halaman modul).
- **Histori approval:**
  - Role 1/3: kolom `show_ua_biro` / `show_ua_upt` / `show_ua_deputi` + bulan `notif_date` [K].
  - Role 2: LKH yang diverifikasi dan cuti yang diputus sebagai AL/PyB.

## Deviasi [V2]
| # | Legacy | v2 |
|---|---|---|
| 1 | Membuka halaman daftar menandai semua dibaca (`LN:3247-3266`) | Dibaca saat item dibuka / "Tandai dibaca" (Q7-31) |
| 2 | Angka lonceng (preview) berbeda kondisi dengan halaman (`LN:183-239`) | Satu kondisi untuk angka dan daftar |
| 3 | OR tanpa kurung di histori (`LN:4002,4241`) | Diperbaiki |
| 4 | UL 7 memakai whitelist PTT untuk hapus (`NC:153-160`) | UL 7 = daftar UL 2 untuk daftar dan hapus |
| 5 | Cuti/TB/IB/PMK lewat `show_notif` tabel layanan | Lewat `inbox` v2 (S1, Fase 4) |
| 6 | Notifikasi layanan bisa dihapus | Tanpa hapus (Q7-33) |
| 7 | Histori cuti difilter `notif_date` | Bulan `updated_at` (alur cuti v2 tidak mengisi `notif_date`) |
| 8 | Histori PIC TB/IB (`show_pl`) / PMK | Belum: alur v2 tidak mengisi penanda pemroses (tindak lanjut adapter) |
| 9 | `pegawai_hist` histori admin satker memakai `show_ua_deputi` (`LN:3812`, bug) | Kolom sesuai admin (`show_ua_upt`/`show_ua_deputi`) |
| 10 | Baris dihapus fisik | Baris status 10 (hapus lunak v2) tidak tampil |
