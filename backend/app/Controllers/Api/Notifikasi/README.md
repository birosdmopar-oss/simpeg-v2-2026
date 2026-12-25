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
| `GET notifikasi/butuh-approval/antrean?jenis=&unit=\|satker=&search=&page=&per_page=` | 1, 3 | **CR-240** antrean terpadu. Lihat bagian CR-240 |
| `GET notifikasi/butuh-approval/antrean/xlsx?jenis=&unit=\|satker=&search=` | 1, 3 | **CR-240** XLSX antrean (K-6 [V2]) |
| `GET notifikasi/histori-approval?bulan=YYYY-MM&page=&per_page=` | 1, 2, 3 [K `NC:68`] | `{ bulan, pilihan_bulan (12 bulan terakhir, bulan ini dulu), items, total, page, per_page }`. Bulan di luar daftar → 422. **CR-241** item aditif: lihat bagian CR-241. **CR-296** (aditif): saringan `jenis` (kode dari `opsi_jenis`, lain → 422), `status` (`Disetujui`\|`Ditolak`\|`Revisi`\|`Ditangguhkan`, lain → 422), `unit`\|`satker` (role 1/3, lingkup proses = `opsi_lingkup`; keduanya → 422; di luar lingkup → 403; role 2 → 422), `tgl_mulai`+`tgl_akhir` (`YYYY-MM-DD`, ≤ 366 hari, menggantikan `bulan`); respons + `jumlah_per_jenis` (saringan lain kecuali jenis), `opsi_jenis` [{kode,label}], `opsi_lingkup` (role 1/3, sama dengan antrean). Cuti (lanjutan, putusan Horii b) berlabel keputusan pemanggil — PyB yang sudah memutus `status_pyb`, selain itu AL `status_al` (1 Disetujui, 2 Ditolak, 4 Ditangguhkan) — dan ikut saringan status; berita (sumber eksternal) hanya ikut bila tanpa saringan status/unit/satker/rentang. **CR-312:** periode bulan/rentang dibandingkan sebagai rentang `>= awal AND < akhir+1` pada `notif_date`/`updated_at` (sargable; hasil sama), skema tabel sumber dibaca satu kueri `information_schema` per permintaan |
| `GET notifikasi/approval/{jenis}/{id}` | 1, 3 | **CR-241** Detail Review / detail History hanya-baca. Lihat bagian CR-241 |
| `GET notifikasi/approval/{jenis}/{id}/berkas/{kunci}` | 1, 3 | **CR-241 K-10** unduh berkas pengajuan berlingkup proses |

Rincian `GET notifikasi`:
- Bentuk item: `{ id: "<sumber>:<id>", sumber, judul, keterangan, status_label, reason_note, url_fe, dibaca, waktu, dapat_dihapus }`.
- Nilai `sumber`: `layanan` (S1), slug jenis riwayat (`alamat`, `kp`, …), `konket`, `lkh`, `biodata`, `berita`.
- Gabungan dibatasi 500 notifikasi terbaru [V2].

Rincian `GET notifikasi/butuh-approval`:
- `grup`: daftar `{ kode, label, jumlah, url_fe }`. Grup bernilai 0 tidak dikirim.
  - CR-240: role 1/3 = grup `antrean` ("Butuh Approval", `url_fe` `/notifikasi/butuh-approval`, jumlah = Σ hitungan antrean
    terpadu) + `konket` + `berita` (role 1). Grup `riwayat`, `karpeg`/`kariskarsu`, dan `biodata` lama digabung ke `antrean`.
  - Role 2: `lkh`, `cuti`, `tb`, `ib`, `pmk` (tetap).
- `riwayat`: daftar item riwayat lintas pegawai yang menunggu proses (role 1/3; `null` untuk role 2). Bentuk item = item
  daftar + `nip`, `nama`. **Usang (CR-240)** — dipertahankan selama transisi sampai FE CR-240 di main, lalu dibuang.

### CR-240 — antrean Butuh Approval terpadu (P-5, putusan Horii 09-12-2026 K-1..K-12)
Spesifikasi `0912_cr240_spesifikasi.md` R1. Legacy `need_approval` (`L_notification.php:1634-2362`, `list_na.php`).

**Jenis per role** (`opsi_jenis`, urut abjad label `LN:2387`; label legacy K-3):

| Kode | Label | Role 1 | Role 3 |
|---|---|---|---|
| `biodata` | Data Umum | ✓ | ✓ |
| `pendidikan`, `diklat`, `seminar`, `organisasi`, `keluarga`, `alamat`, `skp` | Pendidikan, Pelatihan, Kursus / Seminar, Organisasi, Keluarga, Alamat, Sasaran Kerja | ✓ | ✓ |
| `kp`, `jabatan`, `kgb`, `tanda-jasa` (K-2, alur Admin yang masih menunggu) | Kenaikan Pangkat, Jabatan, KGB, Tanda Jasa | ✓ | ✓ |
| `ak` (K-2, status 0 saja `LN:1700`) | Angka Kredit | ✓ | — |
| `karpeg`, `kariskarsu` (K-1 [V2]; legacy: petugas layanan role 2) | Kartu Pegawai, Karis/Karsu (istilah baku, CR-397) | ✓ | — |

- **Status (K-11 [V2]):** `StatusRiwayat::berlaku()` ∩ {0, 3} ∩ pemetaan Definisi; role 3 dan AK hanya 0. Selama
  `Config\Kepegawaian::$statusDiprosesAktif` = false hanya 0 (baris 3 tidak bisa diproses). Legacy SA `NOT IN (1,2,10)`
  (`LN:1709`) menampilkan 3. Biodata = `pegawai_hist.flag_update` 1.
- **Lingkup:** jalur PROSES `PegawaiScope::terapkanKeQueryProses` per cabang. Scope tanpa `PegawaiScopeProsesInterface` →
  tidak ada baris (fail-closed, bukan jalur DAFTAR). Catatan: grup Konket dan `riwayat` (usang) di `butuh-approval` masih
  jatuh ke `terapkanKeQuery` bila scope tanpa interface proses; dibersihkan saat `riwayat` dibuang.
- Jenis tanpa status menunggu yang berlaku → cabang kosong (`1 = 0`), bukan `IN ()`.
- **Query:**
  - `jenis` = kode (boleh dipisah koma) dari `opsi_jenis`, selain itu 422;
  - `unit` **atau** `satker` = id dari `opsi_lingkup` (keduanya → 422, di luar → 403);
  - `search` = nama/NIP (biodata: `pegawai_hist.nama`);
  - `per_page` 20, maks 50.
- **Respons:**
  - `{ items, total, page, per_page, jumlah_per_jenis, opsi_jenis, opsi_lingkup }`.
  - `total` = setelah semua filter.
  - `jumlah_per_jenis` = lingkup + unit/satker + search **tanpa** filter `jenis` (jenis tanpa baris tidak dikirim).
  - `opsi_lingkup` = `[{ tipe: "unit", id, label, satker: [{ id, label }] }]`:
    - role 1: semua unit + satker aktif;
    - admin bersatker: `[]`;
    - admin unit: unitnya + satkernya; Destinasi + satker BPO 37/38/41 ([V2]: legacy menambah unit 7 + BPO untuk semua admin
      unit `LN:2407-2413`).
- **Item:**
  `{ ref: "<jenis>:<id>", jenis, label_jenis, id, nip, nama, satker, id_unit, id_satker, keterangan, status, status_label, waktu, versi, milik_sendiri, tautan: { fe, api_detail, api_proses } }`.
  - `waktu` = ISO UTC dari `updated_at`; Data Umum dan AK `COALESCE(updated_at, created_at)` (`LN:1844`, `LN:1811`).
    Ekspresi statis per jenis (tanpa SHOW COLUMNS per request).
  - `versi` = `updated_at` mentah — kirim ke `api_proses` (409 `pengajuan_berubah` / `pengajuan_sudah_diproses`, 404 ditarik).
  - `nama` bergelar (biodata dari `pegawai_hist` `LN:1855`).
  - `keterangan` ikut legacy per jenis (K-4, `LN:1738-1819`, `LN:1604, 1609`, Data Umum `LN:1860` + kelompok isian
    CR-228 [V2]); sumber satu kelas `Libraries/Notifikasi/Pusat/KeteranganAntrean`.
  - `milik_sendiri` = NIP baris = NIP akun (P-13; proses tetap boleh, aktor tercatat di `audit_logs` lewat `withActor`).
  - `tautan`:
    - riwayat `fe` = `/pegawai/{nip}?tab={jenis}`;
    - usulan `/karpeg-karis?jenis={jenis}`;
    - biodata `fe` = `null` (FE membuka `PengajuanBiodataDialog`), `api_detail` = `biodata/pengajuan/{id}`;
    - riwayat/usulan `api_detail` = `pegawai/{nip}/riwayat/{jenis}/{id}`, `api_proses` = `…/process`.
- **Urutan:** `waktu` DESC, `jenis`, `id` DESC (legacy `krsort` `LN:1823-1828`). Paginasi + total di server, tanpa batas
  500 (K-9).
- **Badge (§3.3):** grup `antrean` di `butuh-approval` dan bagian antrean `ringkasan.butuh_approval` diturunkan dari hitungan
  UNION yang sama (`AntreanApproval::hitung()` = Σ `jumlah_per_jenis` tanpa filter).
- **XLSX (K-6 [V2], CSV tidak dibawa):**
  - filter dan urutan sama, tanpa paginasi;
  - kolom ekspor `DIPERBARUI` (legacy `UPDATED AT`; WIB "25 Des 2026, 08:00", CR-397), `JENIS DATA`, `KETERANGAN`, `NIP`, `NAMA`, `SATUAN KERJA`
    (`list_na.php:154-186`);
  - lebih dari 20.000 baris → 422;
  - urutan F-09: hitung → > 20.000 → 422 → throttle 6/menit per akun (kunci sama dengan Dokumen F-09) → 429 → baru ambil
    data (permintaan 422 tidak memakan jatah);
  - audit `dokumen_unduhan` (`entity_id` `butuh-approval`, `parameter` = filter dengan `search` mentah);
  - berkas `butuh_approval_{YmdHis}.xlsx`.
- **Indeks:** DBV-038 `(status)` pada `riwayat_organisasi`, `riwayat_seminar`, `riwayat_kp`, `riwayat_mutasi_jabatan`,
  `riwayat_ak`, `riwayat_karpeg`, `riwayat_kariskarsu` (badge dihitung per poll lonceng).

### Kontrak lonceng (Jalur D dan FE)
`{ notifikasi_belum_dibaca: int, butuh_approval: int, akses_approval: bool, berita_belum_dibaca: int|null, tiket_belum_dibaca: int|null, diperbarui_at }`.
- `akses_approval` (CR-240 K-5, aditif) = menu Butuh/Histori Approval tampil:
  - role 1/3 `true`;
  - role 2 `true` bila atasan LKH (ada `riwayat_lckh.nip_atasan` = NIP sendiri, status apa pun) **atau** petugas layanan aktif
    (`petugas_layanan` status 1 dengan `jenis_layanan` status 1) [K `MY_Controller:46-62`]; cuti tidak ikut;
  - role lain `false` (role 7 tidak: legacy hanya mengisi penanda untuk UserLevel 2).
- **R2 (putusan Horii 09-12-2026):** role 2 dengan `akses_approval = false` (mis. atasan yang hanya menyetujui cuti) →
  `butuh_approval = 0` dan `GET notifikasi/butuh-approval` = `{ total: 0, grup: [], riwayat: null }`, walau antrean
  cuti/TB/IB/PMK-nya berisi. Badge selalu = isi halaman Butuh Approval yang tertutup baginya (legacy menghitung `tna` hanya
  untuk petugas, [K `MY_Controller:127-165`]). Begitu penanda petugas ada, semua grup role 2 (LKH, cuti, TB, IB, PMK)
  terhitung seperti sebelumnya.
- `null` = sumber belum tersedia, bukan 0.
- `tiket_belum_dibaca` (MAKE-071, PRD Fase 8 v1.3 §6.2, AC-E06.9) = `total` `GET halo-simpeg/tiket/ringkasan`: tiket milik sendiri
  `is_read = 2` + (bila petugas aktif) tiket kategori yang dipegang `is_read_off = 2` yang bukan milik sendiri. Role 1–7 berupa
  angka; role 8 selalu 0. Sumber: `App\Libraries\HaloSimpeg\RingkasanTiket` lewat `RingkasanTiketInterface` (BP8-1: modul
  notifikasi tetap tidak membaca tabel tiket).
- `notifikasi_belum_dibaca` hanya untuk role 2/3/6/7 dan `butuh_approval` hanya untuk role 1/2/3; role lain bernilai 0
  [K `MY_Controller:127-171`].
- Field baru hanya aditif.
- **Cache (CR-311):** hasil di-cache per pengguna `Config\Notifikasi::$ttlRingkasanDetik` (bawaan 60 detik, `.env`
  `notifikasi.ttlRingkasanDetik`; 0 = tanpa cache). Dibuang saat pengguna itu mengirim permintaan non-GET (filter `jwt`), dan saat
  ia menerima notifikasi inbox baru; perubahan lain (mis. antrean bertambah dari pengguna lain) terlihat paling lambat sesudah TTL.
  `diperbarui_at` = waktu angka dihitung. Angka grup layanan role 2 dihitung lewat penghitung COUNT modul
  (`jumlahVerifikasiMenunggu`, `jumlahPersetujuan`, `jumlahAntreanPic`) — kondisi sama dengan halaman modul. `GET
  halo-simpeg/tiket/ringkasan` di-cache dengan aturan yang sama (`halosimpeg.ttlRingkasanTiketDetik`, bawaan 30 detik).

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
- `approver.nama` [V2]: nama bergelar pegawai akun `approved_by` (`Layanan\NamaPemroses`); `null` bila akun tidak ada, tanpa
  pegawai, atau nama kosong. **CR-241 K-5 (putusan Horii 09-12-2026):** cadangan username dihapus.
- **CR-241 (aditif / perubahan):** `nilai_diajukan[].nilai_tampil`, `perubahan[].lama_tampil`/`baru_tampil` (teks siap tampil:
  REF → nama master, SELECT → label opsi, BOOLEAN → Ya/Tidak, biodata kolom id → pasangan teks, `jenis_kelamin` → Laki-laki/
  Perempuan, `foto` → null); `berkas[].format` (ekstensi); `nama_berkas` kolom berkas = label + ekstensi (mis. `SK CPNS.pdf`),
  bukan basename path penyimpanan; nilai field yang merupakan kolom path berkas → penanda `{ada, format}` (CR-256(b)). Body
  tidak pernah memuat path/basename berkas.
- Lonceng (K-5 c): `notifikasi/ringkasan` TIDAK berubah; panel lonceng memanggil `GET notifikasi/pengajuan?per_page=5` saat dibuka.

## Detail Approval role 1/3 (CR-241, P-6, putusan Horii 09-12-2026 K-1..K-10)

Detail Review halaman penuh dan detail History Approval hanya-baca. Kode: `DetailApprovalController`,
`Libraries/Notifikasi/Pusat/DetailApproval` (memakai `Pengajuan/PenyajiPengajuan` bersama CR-242). Tanpa skema.

- **Jenis** = `AntreanApproval::jenis(auth)`: `biodata`, riwayat SelfService, usulan `karpeg`/`kariskarsu` (proses role 1), alur
  Admin `kp`/`jabatan`/`kgb`/`tanda-jasa` (role 1/3) dan `ak` (role 1). Jenis lain (cuti/pmk/tb/ib/konket/…) → 404.
- **Hak** = lingkup PROSES (`bolehProses`, sama dengan antrean CR-240). Role 3 di luar lingkup, baris tidak ada / status 10 /
  NULL, atau scope tanpa jalur proses → **404** (K-2, seragam detail CR-242, fail-closed). Detail final role 3 juga lingkup
  proses [V2] (legacy detail memakai jalur detail `validateAccess_AP`; konsisten dengan daftar History).
- **Bentuk** = datar, sejajar detail CR-242 (`id` `"jenis:id"`, `jenis`, `kelompok`, `label_jenis`, `ringkasan`, `status`,
  `status_label`, `tanggal_pengajuan`, `tanggal_diproses`, `reason_note`, `approver`, `nilai_diajukan`, `perubahan`
  (biodata Menunggu saja, K-3), `berkas`) **tanpa** `dibaca`/`url_fe`/`url_kelola_data`, ditambah:
  - `id_baris`, `nip`, `nama` (bergelar), `satker`, `unit`, `id_satker`, `id_unit`;
  - `milik_sendiri` (P-13), `versi` (= `updated_at` mentah, dikirim balik saat proses — CR-228);
  - `tahap[{kode, label, state, nama_petugas, waktu}]` (K-8): `diajukan` done → (`diproses` current bila status 3) →
    `keputusan`: Menunggu `current` (label "Menunggu Keputusan"), Disetujui `done`, Ditolak **`rejected`** ("Ditolak oleh
    <nama>", tanpa nama "Ditolak");
  - `aksi.proses` = baris ada di antrean pemanggil (`AntreanApproval::dalamAntrean`);
  - `tautan.api_proses` (`/biodata/pengajuan/{id}/process` atau `/pegawai/{nip}/riwayat/{jenis}/{id}/process`) dan
    `tautan.fe_sumber` (halaman data pegawai; `null` bila pemanggil tidak boleh MELIHAT pegawai itu).
- **Data pribadi (R1 F-12):** detail biodata mengirim nilai diajukan (dan nilai aktif selama Menunggu) **utuh** ke pemroses —
  NIK, NPWP, BPJS, no HP, dll. — tanpa masking, setara legacy `views/hr/employee/form_process.php` dan `GET
  biodata/pengajuan/{id}` main. Masking audit CR-243 tidak berlaku di sini.
- **Path** CR-241 relatif `api/v1` dengan `/` di depan (berbeda dari `tautan.api_*` CR-240 yang tanpa `/`).
- **Berkas (K-10)**: `berkas[].url_unduh` = `/notifikasi/approval/{jenis}/{id}/berkas/{kunci}`, kunci `lampiran-{id_attachment}`
  (lampiran Definisi milik NIP & baris itu), `kolom-{nama}` (`kolomBerkas()` terisi), `foto` (biodata; isi gambar sungguhan).
  Otorisasi = gerbang yang SAMA dengan detail (R1 F-1: baris yang detailnya 404 juga 404 di unduh) — termasuk role 3 unit 21
  atas pegawai BPO unit ≠ 7 yang endpoint unduh lama (lingkup lihat) menolaknya. `foto` hanya bila foto memang diajukan
  (`KelompokBiodata::fotoDiajukan`, CR-228 R-4). Path legacy tak sah → 404. Kunci lain / tidak cocok → 404. Header
  `attachment; filename="<ASCII>"; filename*=UTF-8''<nama>` (pola LampiranController), `nosniff`, `no-store`; nama unduhan =
  `nama_berkas` di respons ("Label.ext"; lampiran = `display_name`).
- **`format`** = ekstensi huruf kecil yang cocok `^[a-z0-9]{1,8}$` (sama dengan penanda CR-256), selain itu null — potongan
  nama berkas penyimpanan tidak pernah keluar lewat `format`/`nama_berkas`/nama unduhan. `nama_berkas` foto biodata =
  "Foto.<ext>" (juga di CR-242).
- **History Approval (K-6/K-7)** item aditif: `jenis`, `id_baris`, `approver{nama}` (satu kueri batch), `reason_note`,
  `url_detail_fe` (`/notifikasi/histori-approval/{jenis}/{id}` hanya bila jenis ∈ jenis detail pemanggil, selain itu null —
  mis. Karpeg di History role 3). Role 1/3 juga memuat alur Admin yang boleh diproses (ikut legacy `LN:3351-3364`,
  `LN:3554-3572`, `LN:3770-3788`).

## Role & sumber per role
- **Daftar notifikasi:**
  - UL 2/7: jenis riwayat daftar legacy (`LN:2464-2482`).
  - UL 6: jabatan, pendidikan, alamat (`LN:2765`).
  - Semua role di atas juga mendapat Konket, LKH, biodata, dan S1 (bila akun ber-NIP).
  - Role 3: berita (adapter) [K `LN:2886-3050`].
- **Butuh approval:**
  - Role 1: antrean terpadu CR-240 (biodata, riwayat self-service, Karpeg/Karis, alur Admin K-2), Konket `W` induk, berita.
  - Role 3: antrean terpadu CR-240 (tanpa Karpeg/Karis dan AK), Konket, dalam lingkup jalur proses PegawaiScope.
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
