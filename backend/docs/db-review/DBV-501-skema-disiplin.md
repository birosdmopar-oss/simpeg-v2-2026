# DB Validator Review — DBV-501 skema modul Disiplin Terintegrasi (D-01)

**Key review:** `DBV-501` (DBV-502..549 cadangan modul). PR akhir modul: `[CR][DBV]` dari `fitur/disiplin` ke `main` (PRD §2.1, M8).

**Branch:** `fitur/disiplin` (dari `main` `17d6cb0`; sudah memuat `main` `16c4d55`).

**Alur:**
1. Dokumen ini di-review dan disetujui DB Validator (Sahisnu) **sebelum** migration ditulis (PRD §0.1, AC-D01.4).
2. Migration + seeder ditulis sesuai keputusan Bagian 8, diuji di CI (MySQL 8.0 + MariaDB 10.4).
3. Hasil verifikasi diisi di Bagian 7. Penggabungan ke `main` bersama seluruh modul (M8).

**Status:** ✅ APPROVE WS-2 (DB Validator) @`a332033`, 10-12-2026 (review PR #49). PR #49 menjadi PR akhir modul
"[CR][DBV] Modul Disiplin Terintegrasi" (draft); digabung ke `main` bersama seluruh irisan (M8), bukan sekarang.

**Status sebelumnya:** ✔ **DBV SETUJU 09-12-2026** (Sahisnu): Q1–Q12 sesuai usul pelaksana; Q8 daftar satker diberikan (Bagian 8.1); PN-D6
daftar 23 jenis hukuman dikonfirmasi untuk saat ini. Migration ditulis sesuai dokumen ini (Bagian 7 diisi sesudah CI).

**Penulis:** pelaksana modul Disiplin, 09-12-2026.

**Asal kebutuhan:**
- PRD Modul Disiplin **v1.0** (`docs/disiplin/PRD_Disiplin.md`): §7.1 (rancangan awal [I]), FD-09, FD-16..FD-21, FD-29, FD-34,
  §7.3–7.9, §7.12, register §12 (K-1, K-2, K-5, K-9, K-11, K-13, K-14, K-25, K-28).
- Laporan M0 (`docs/disiplin/M0_Laporan_Pemahaman.md`, disetujui Sahisnu 09-12-2026): T-1..T-6, usulan §4, §6.
- Prototipe v28 (`docs/disiplin/prototipe/prototipe-disiplin-v28.html`): konstanta `HUKDEF`, `PARDEF`, `KODE`, `DOCT`, `MKDEF`,
  `KEW`, `POLA`, `KAIT`, `PUT_K`, `SRC`.

**Tidak ada legacy:** SIMPEG lama hanya punya menu Hukdis (`riwayat_hukdis`). Label kolom di dokumen ini:
- **[SK]**: SK Sesmen No. SK/116/2026 dan peraturan yang dirujuknya.
- **[P]**: prototipe v28 (nama konstanta/fungsi).
- **[V2]**: konvensi atau keputusan v2 (pola tabel yang sudah ada, keamanan, integritas).
- **[I]**: inferensi pelaksana, perlu keputusan DB Validator (Bagian 8, Q-n).

---

## 0. Ringkasan

**Tiga migration baru** (nama final menyesuaikan tanggal commit; harus sesudah `2026-12-09-100000_AlterRiwayatIndeksStatusAntrean`):

| Migration | Isi |
|---|---|
| `2026-12-10-100000_CreateDisiplinTerintegrasi` | CREATE 23 tabel `dis_*` (Bagian 2–3) |
| `2026-12-10-100100_AlterInboxModulDisiplin` | `inbox.chk_inbox_modul` + `'disiplin'` (K-25 = A; Bagian 4) |
| `2026-12-10-100200_SeedMasterDisiplin` | seed master modul: parameter, jenis hukuman, matriks, kode alasan, jenis dokumen (Bagian 5) |

**Ditambah satu command (bukan migration):** `php spark disiplin:petakan-hukdis` untuk pemetaan `dis_jenis_hukuman` ↔ master
`jenis_hukdis` (K-28; Bagian 5.6, Q5).

**Tidak diubah:** `jenis_hukdis`, `tingkat_hukdis`, `riwayat_hukdis` (ditulis lewat `RiwayatService`), `inbox_msg`,
`disiplin_ticket*` (Halo Simpeg, AC-D01.3), `penyesuaian_tukin` (K-27), `audit_logs`, `document_attachment`. Migration lama tidak
diedit.

**Selisih terhadap PRD §7.1** (dikoreksi di PRD sesudah dokumen ini disetujui):

| Butir | PRD v1.0 | Dokumen ini | Alasan |
|---|---|---|---|
| Tabel penomoran | tidak ada (`UNIQUE (tahun, urut)`) | **`dis_penomoran`** (+1 tabel, jadi 23) | Penomoran aman saat registrasi bersamaan (Q4) |
| Jumlah seed jenis hukuman | 24 | **23** (PNS 12, PPPK 9, KE 2) | Hitungan ulang `HUKDEF` |
| Jumlah seed jenis dokumen | 24 | **23** | Hitungan ulang `DOCT` (Lampiran A.3 PRD sudah 23 baris) |
| `dis_kasus` | `created_by`/`updated_by` | **`dibuat_oleh`** saja | Pelaku per perubahan dicatat di `dis_tahap_log` dan `audit_logs` (pola DBV-028) |
| `dis_dokumen` | tanpa hash | **+ `sha256`** | Bukti keutuhan berkas, mendeteksi unggahan ganda [I] |
| Snapshot terlapor | nama, jabatan, unit, satker, jenis ASN, penempatan | **+ `pangkat_gol`, `nama_atasan`, `id_unit`, `id_satker`** | Tampilan Tahap 2/5 dan filter dashboard (PRD §6.3, M0 §4) |

## 1. Konvensi

| Butir | Aturan |
|---|---|
| Engine/collation | InnoDB, `utf8mb4` / `utf8mb4_unicode_ci` (AGENTS.md §2, `CollationInvariantTest`) |
| Nama | Tabel berawalan `dis_`; PK `id_<nama tanpa dis_>` INT NOT NULL AI; tabel 1:1 per kasus memakai PK = `id_kasus` (FK). Konstrain `fk_<kolom>_<singkatan>_to_<tabel>`, `chk_<tabel>_<kolom>`, `uk_<tabel>_<kolom>` (pola DBV-028) |
| Status master/penugasan | **1 Aktif / 2 Tidak Aktif / 10 Dihapus**, TINYINT NOT NULL DEFAULT 1 + CHECK `IN (1, 2, 10)`, COMMENT `'1: Aktif, 2: Tidak Aktif, 10: Dihapus'` (AGENTS.md §2; pola master v2). Tabel transaksi kasus **tanpa** `status`; keadaan kasus di `dis_kasus.keadaan` |
| Kode domain | **VARCHAR pendek + CHECK `IN (…)`** (mis. `peran IN ('pic','keuangan')`), bukan angka ajaib, karena dibaca langsung oleh laporan semester dan dashboard (Q1) |
| Boolean | TINYINT NOT NULL DEFAULT 0 + CHECK `IN (0, 1)` |
| FK | RESTRICT/RESTRICT (kebijakan V1). Ke `pegawai(nip)` VARCHAR(30), `pengguna(id_pengguna)` INT UNSIGNED, `jenis_hukdis(id_jenis_hukdis)` INT, `riwayat_hukdis(id_riwayat_hukdis)` INT |
| Waktu | Stempel `*_at` DATETIME **UTC diisi aplikasi**, NULL, tanpa `DEFAULT CURRENT_TIMESTAMP` [V2, pola DBV-028]. Tanggal bisnis (`tgl_*`, `mulai`, `akhir`, `batas_*`) = DATE kalender WIB |
| Teks panjang | `TEXT` untuk uraian/catatan; batas panjang divalidasi aplikasi (mis. uraian ≤ 2.000) |
| Audit | Tulis master lewat `BaseAuditableModel` → `audit_logs`; perubahan kasus juga diaudit (entitas `dis_*`, FD-33). Pelaku langkah kasus di `dis_tahap_log.oleh` |
| Data sensitif | Identitas pelapor hanya di `dis_kasus.pelapor_*` dan dibaca lewat endpoint khusus yang diaudit (K-10); berkas di penyimpanan privat (`storageAdapter`), path relatif, tidak pernah URL publik |
| Rollback `up()` | Gagal → DROP hanya tabel yang dibuat pada run itu (pola `CreateHaloSimpegFase8`); tabel bernama sama yang sudah ada (1050) tidak disentuh. `down()` DROP anak → induk |

## 2. Tabel master dan penugasan

### 2.1 `dis_petugas` (FD-29, K-18, K-19)

| Kolom | Tipe | Label | Catatan |
|---|---|---|---|
| `id_petugas` | INT NOT NULL AI, PK | [V2] | |
| `id_pengguna` | INT UNSIGNED NOT NULL, FK → `pengguna` | [V2] pola `support_officer.id_user` | kandidat = akun aktif role 2 (divalidasi service) |
| `peran` | VARCHAR(10) NOT NULL, CHECK `('pic','keuangan')` | [P `PTGLBL`] | |
| `status` | TINYINT 1/2/10 | [V2] | |
| `created_at`, `updated_at` | DATETIME NULL | [V2] | |

UNIQUE `uk_dis_petugas_pengguna_peran (id_pengguna, peran)`; KEY `(peran, status)` untuk "PIC aktif" (penerima notifikasi).
Menambah lagi pasangan yang pernah berstatus 10 = **mengaktifkan baris lama** (status → 1), bukan INSERT baru (Q10).

### 2.2 `dis_parameter` (FD-18, K-1)

| Kolom | Tipe | Label | Catatan |
|---|---|---|---|
| `kode` | CHAR(3) NOT NULL, PK | [P `PARDEF`] | `P02`..`P09` tanpa `P06` |
| `nama` | VARCHAR(255) NOT NULL | [P] | |
| `nilai` | SMALLINT UNSIGNED NOT NULL, CHECK `nilai >= 1` | [P] | P09 dibatasi 1..28 oleh service |
| `satuan` | VARCHAR(12) NOT NULL, CHECK `('hari_kerja','tanggal')` | [P] | P09 = tanggal dalam bulan |
| `acuan` | VARCHAR(255) NOT NULL | [P] | dasar hukum / "Kebijakan internal" |
| `kebijakan_internal` | TINYINT 0/1 | [P] | P05, P08 = 1 |
| `updated_at` | DATETIME NULL | [V2] | |

Tanpa `status`: baris parameter tetap; hanya `nilai` yang dapat diubah Super Admin (tidak bisa tambah/hapus).

### 2.3 `dis_jenis_hukuman` (FD-16, FD-17, K-5, K-11, K-28)

| Kolom | Tipe | Label | Catatan |
|---|---|---|---|
| `id_jenis_hukuman` | INT NOT NULL AI, PK | [V2] | |
| `id_jenis_hukdis` | INT NULL, FK → `jenis_hukdis` | [V2] K-28 | diisi command pemetaan; NULL untuk sanksi moral KE. Tahap 7 menolak (422) bila masih NULL |
| `untuk` | VARCHAR(4) NOT NULL, CHECK `('PNS','PPPK','KE')` | [P] | |
| `tingkat` | VARCHAR(12) NOT NULL, CHECK `('ringan','sedang','berat','sanksi_moral')` | [P] | |
| `kelompok` | VARCHAR(8) NULL, CHECK `('berlaku','ditunda')` | [P `grup`] | hanya untuk kelompok "Sedang" PNS |
| `nama` | VARCHAR(255) NOT NULL | [P] | |
| `dasar` | VARCHAR(255) NOT NULL | [P] | |
| `masa_bulan` | TINYINT UNSIGNED NOT NULL DEFAULT 0 | [P `masa`] | 0 = tanpa masa |
| `persen_tunkin` | TINYINT UNSIGNED NULL, CHECK `NULL OR 1..100` | [P `pct`] | |
| `upaya` | VARCHAR(16) NOT NULL, CHECK `('keberatan','banding','tidak_ada','belum_ditetapkan')` | [P] | KE = `belum_ditetapkan` |
| `blokir_kgb_pangkat` | TINYINT 0/1 | [P `bkp`] | |
| `blokir_promosi` | TINYINT 0/1 | [P `bpm`] | |
| `berdampak_keuangan` | TINYINT 0/1 | [P `keu`] | memicu Tahap 8 dan N10 ke Biro Keuangan |
| `keterangan_keuangan` | VARCHAR(255) NULL | [P `dk`] | |
| `pemberhentian` | TINYINT 0/1 | [P `ph`] | |
| `order` | SMALLINT NOT NULL DEFAULT 1 | [V2] | |
| `status` | TINYINT 1/2/10 | [V2] | tunkin 25% PNS seed = 2 (K-11) |
| `created_at`, `updated_at` | DATETIME NULL | [V2] | |

UNIQUE `uk_dis_jenis_hukuman_untuk_nama (untuk, nama)`; KEY `(untuk, status, order)` untuk pilihan Tahap 5.
**Kunci K-5 = A** dijaga service, bukan DB: bila sudah dirujuk `dis_keputusan`, hanya `order` dan `status` yang dapat diubah.

### 2.4 `dis_matriks_kewenangan` (K-2 = B)

| Kolom | Tipe | Label | Catatan |
|---|---|---|---|
| `id_matriks` | INT NOT NULL AI, PK | [V2] | |
| `penetap` | VARCHAR(150) NOT NULL | [P `MKDEF`] | pejabat yang menetapkan hukuman |
| `level` | VARCHAR(4) NOT NULL, CHECK `('ppk','jptm','jptp','adm','pgw','dir')` | [P `lvl`] | |
| `pemutus` | VARCHAR(255) NOT NULL | [P] | pemutus keberatan; banding selalu BPASN (aturan kode) |
| `penetapan` | VARCHAR(12) NOT NULL, CHECK `('contoh','ditetapkan')` | [P `status`] | seed PPK = `ditetapkan` |
| `order`, `status`, `created_at`, `updated_at` | seperti 2.3 | [V2] | |

UNIQUE `uk_dis_matriks_penetap (penetap)`. Pilihan Tahap 4 hanya baris `status = 1 AND penetapan = 'ditetapkan'` (AC-D05.5).

### 2.5 `dis_kode_alasan`

| Kolom | Tipe | Label |
|---|---|---|
| `kode` | CHAR(3) NOT NULL, PK | [P `KODE`] |
| `alasan` | VARCHAR(255) NOT NULL | [P] |
| `kelompok` | VARCHAR(8) NOT NULL, CHECK `('hentikan','alihkan','gabung','versi')` | [P] |
| `order`, `status`, `created_at`, `updated_at` | seperti 2.3 | [V2] |

### 2.6 `dis_jenis_dokumen`

| Kolom | Tipe | Label | Catatan |
|---|---|---|---|
| `kode` | VARCHAR(5) NOT NULL, PK | [P `DOCT`] | mis. `D1.2`, `DK.1` |
| `nama` | VARCHAR(255) NOT NULL | [P] | |
| `tahap` | TINYINT NULL, CHECK `NULL OR 1..9` | [P] | NULL = dokumen koreksi (`DK.*`) |
| `jalur` | VARCHAR(10) NOT NULL, CHECK `('semua','disiplin','kode_etik')` | [P] | D4.3, D6.4 = `kode_etik` |
| `order`, `status`, `created_at`, `updated_at` | seperti 2.3 | [V2] | |

Aturan wajib/tidak per tahap ada di kode (`SyaratTahap`, BPD-3), bukan di tabel, karena bergantung isian kasus (mis. D3.3 tidak wajib
bila `pelaksanaan = 'tanpa'`).

## 3. Tabel kasus

### 3.1 `dis_penomoran` (K-9, Q4)

| Kolom | Tipe | Catatan |
|---|---|---|
| `jenis` | VARCHAR(12) NOT NULL, CHECK `('kasus','koreksi_data')` | |
| `tahun` | SMALLINT UNSIGNED NOT NULL | tahun registrasi (WIB) |
| `urut_terakhir` | INT UNSIGNED NOT NULL DEFAULT 0 | |

PK `(jenis, tahun)`. Ambil nomor: `INSERT … ON DUPLICATE KEY UPDATE urut_terakhir = LAST_INSERT_ID(urut_terakhir + 1)` dalam
transaksi registrasi, sehingga aman tanpa kunci tabel dan tidak ada nomor kembar. Format: kasus `DT-YYYY-NNNN`, koreksi data
`KD-YYYY-NNNN` [P], arsip `ARS-DIS-YYYY-NNNN` = tahun dan urut **kasus** (K-9, tanpa penghitung sendiri). Nomor yang sudah
terambil tidak dipakai ulang bila transaksi gagal sesudahnya (celah nomor diterima [I]).

### 3.2 `dis_kasus` (inti)

| Kolom | Tipe | Label | Catatan |
|---|---|---|---|
| `id_kasus` | INT NOT NULL AI, PK | [V2] | dipakai sebagai `inbox.id_rwy` (M0 T-1) |
| `nomor` | VARCHAR(12) NOT NULL, UNIQUE | [P] K-9 | `DT-2026-0001` |
| `tahun`, `urut` | SMALLINT UNSIGNED, INT UNSIGNED NOT NULL | [V2] | UNIQUE `(tahun, urut)` |
| `jalur` | VARCHAR(10) NOT NULL DEFAULT `'disiplin'`, CHECK `('disiplin','kode_etik')` | [P `JALUR`] | `kode_etik` belum dipakai (K-3 = B) |
| `tahap` | TINYINT NOT NULL DEFAULT 1, CHECK `1..9` | [P `ST`] | |
| `keadaan` | VARCHAR(18) NOT NULL DEFAULT `'berjalan'`, CHECK `('berjalan','selesai','tidak_dilanjutkan')` | [P] | |
| `mode` | VARCHAR(8) NOT NULL DEFAULT `'normal'`, CHECK `('normal','koreksi')` | [P] | |
| `tahap_mulai` | DATE NOT NULL | [P `stageStart`] | |
| `batas_tahap` | DATE NULL | [I] | tenggat tahap berjalan (P02/P08/P04), disimpan agar "Tugas Saya" dapat diurutkan di DB |
| `nip_terlapor` | VARCHAR(30) NOT NULL, FK → `pegawai` | [SK] | |
| `terlapor_nama`, `terlapor_jabatan`, `terlapor_unit`, `terlapor_satker` | VARCHAR(255) NULL | [I] snapshot | disalin saat registrasi; tidak berubah bila jabatan berubah (PRD §8) |
| `terlapor_pangkat_gol` | VARCHAR(100) NULL | [I] snapshot | |
| `terlapor_nama_atasan` | VARCHAR(255) NULL | [I] snapshot | dari `pegawai_mutasi_jabatan.id_atasan_es_*` |
| `id_unit`, `id_satker` | INT NULL | [I] snapshot | filter dashboard; tanpa FK (snapshot) |
| `jenis_asn` | VARCHAR(4) NOT NULL, CHECK `('PNS','PPPK')` | [SK] | dari `id_jenis_pegawai` 1/6; CPNS = PNS |
| `penempatan` | VARCHAR(10) NOT NULL DEFAULT `'pusat'`, CHECK `('pusat','bpop','politeknik')` | [P `pen`] | memilih ayat pasal PPPK (BPOP); sumber penentuan = Q8 |
| `sumber` | TINYINT NOT NULL, CHECK `1..7` | [P `SRC`] | urutan `SRC` |
| `nomor_sumber` | VARCHAR(100) NULL | [P] | |
| `tgl_diterima` | DATE NOT NULL | [SK] | |
| `asal_bukti` | TEXT NULL | [P] | wajib bila pelapor anonim (service) |
| `pelapor_jenis` | VARCHAR(8) NOT NULL, CHECK `('pegawai','manual','anonim')` | [P] | |
| `nip_pelapor` | VARCHAR(30) NULL, FK → `pegawai` | [P] | hanya `pegawai` |
| `pelapor_nama`, `pelapor_kontak` | VARCHAR(150) NULL | [P] | hanya `manual`; **sensitif** (K-10) |
| `uraian` | TEXT NOT NULL | [SK] | ≤ 2.000 karakter (service) |
| `id_kasus_induk` | INT NULL, FK → `dis_kasus` | [P] | kasus tujuan bila digabung (G01, K-22) |
| `itikad_buruk` | TINYINT 0/1 | [SK C.4.f] K-14 | |
| `itikad_buruk_catatan` | VARCHAR(500) NULL | [I] | |
| `nomor_arsip` | VARCHAR(18) NULL, UNIQUE | [P] K-9 | diisi saat Tahap 9 selesai |
| `dibatalkan` | TINYINT 0/1 | [P] | hasil koreksi `batal` |
| `dibuat_oleh` | INT UNSIGNED NOT NULL, FK → `pengguna` | [V2] | |
| `created_at`, `updated_at` | DATETIME NULL | [V2] | |

Indeks:
- `(keadaan, batas_tahap)`: Tugas Saya / daftar kasus aktif diurut tenggat.
- `(nip_terlapor, keadaan)`: Keputusan Saya, peringatan "kasus aktif lain" saat registrasi.
- `(tahun, sumber)`, `(tahun, tahap)`: dashboard dan laporan semester.
- KEY FK `nip_pelapor`, `id_kasus_induk`, `dibuat_oleh`.

Kunci baris (BPD-4): setiap transisi `SELECT … FROM dis_kasus WHERE id_kasus = ? FOR UPDATE`, lalu `tahap`/`keadaan`/`mode`
dibandingkan dengan nilai yang dikirim klien; beda → 409 `tahap_berubah`. Tanpa kolom versi (Q2).

### 3.3 Isian tahap (1:1 per kasus, PK = `id_kasus`, FK → `dis_kasus`)

Isian disimpan **berkolom per tahap** (PRD §7.1), satu tabel per tahap agar `dis_kasus` tidak melebar dan baris tahap baru dibuat
saat tahap dimulai.

**`dis_verifikasi` (Tahap 2)**

| Kolom | Tipe | Label |
|---|---|---|
| `hasil` | VARCHAR(10) NULL, CHECK `('lanjut','hentikan','alihkan','gabung')` | [P] |
| `kewenangan` | VARCHAR(10) NULL, CHECK `('atasan','tim','timapip','aph','instansi')` | [P `KEW`] |
| `pola_perkiraan` | TINYINT NULL, CHECK `0..13` | [P `POLA`]; 0 = tidak terkait |
| `kode_alasan` | CHAR(3) NULL, FK → `dis_kode_alasan` | [P] |
| `tujuan_pengalihan` | VARCHAR(255) NULL | [P] |
| `benturan` | TINYINT 0/1 | [P `bk`] |
| `benturan_pihak` | VARCHAR(30) NULL, CHECK `('pic','calon_pemeriksa','pejabat','lainnya')` | [P] |
| `benturan_uraian` | VARCHAR(500) NULL | [P] |
| `benturan_tindak` | VARCHAR(12) NULL, CHECK `('diganti','mundur','dicatat')` | [P] |
| `updated_at` | DATETIME NULL | [V2] |

**`dis_pemeriksaan` (Tahap 3)**

| Kolom | Tipe | Label |
|---|---|---|
| `pelaksanaan` | VARCHAR(5) NULL, CHECK `('bap','tanpa')` | [P] |
| `indikasi_pidana` | TINYINT 0/1 | [P] |
| `pola_utama` | TINYINT NULL, CHECK `0..13` | [P] |
| `pola_pendukung` | VARCHAR(40) NULL | [P]; daftar kode dipisah koma, divalidasi service (Q3) |
| `keterkaitan` | VARCHAR(12) NULL, CHECK `('sangat_kuat','kuat','pendukung')` | [P `KAIT`] |
| `rekomendasi`, `dampak`, `hal_memberatkan`, `hal_meringankan` | TEXT NULL | [P] |
| `diktum_ketentuan` | TEXT NULL | [P `ketDiktum()`] |
| `updated_at` | DATETIME NULL | [V2] |

**`dis_ketentuan`** (banyak per kasus): `id_ketentuan` INT AI PK, `id_kasus` FK, `peraturan` VARCHAR(100), `pasal` VARCHAR(10),
`ayat` VARCHAR(10) NULL, `huruf` VARCHAR(10) NULL, `urutan` TINYINT UNSIGNED; UNIQUE `(id_kasus, urutan)`.

**`dis_analisis` (Tahap 4)**: `usulan_tingkat` VARCHAR(8) NULL CHECK `('ringan','sedang','berat')`; `id_matriks` INT NULL FK →
`dis_matriks_kewenangan`; `catatan_kepegawaian`, `catatan_hukum` TEXT NULL; `updated_at`.

**`dis_keputusan` (Tahap 5)**

| Kolom | Tipe | Label | Catatan |
|---|---|---|---|
| `nomor` | VARCHAR(100) NULL | [P] | nomor keputusan pejabat |
| `tanggal` | DATE NULL | [P] | |
| `hasil` | VARCHAR(14) NULL, CHECK `('terbukti','tidak_terbukti')` | [P] | |
| `pejabat_penetap` | VARCHAR(150) NULL | snapshot dari matriks | |
| `pemutus_keberatan` | VARCHAR(255) NULL | snapshot | |
| `id_jenis_hukuman` | INT NULL, FK → `dis_jenis_hukuman` | [P] | hukuman yang **berlaku** (sesudah upaya/koreksi) |
| `hk_nama`, `hk_dasar` | VARCHAR(255) NULL | **snapshot** FD-17 | |
| `hk_untuk`, `hk_tingkat`, `hk_upaya` | VARCHAR(16) NULL | snapshot | |
| `hk_masa_bulan`, `hk_persen_tunkin` | TINYINT UNSIGNED NULL | snapshot | |
| `hk_blokir_kgb_pangkat`, `hk_blokir_promosi`, `hk_berdampak_keuangan`, `hk_pemberhentian` | TINYINT NULL | snapshot | |
| `pelanggaran` | TEXT NULL | [P] | diktum yang dapat disunting |
| `dampak_keuangan` | VARCHAR(500) NULL | [P] | |
| `diputus_at` | DATETIME NULL | [V2] | saat snapshot diambil |
| `updated_at` | DATETIME NULL | [V2] | |

**`dis_penyampaian` (Tahap 6)**: `fase` VARCHAR(7) NOT NULL DEFAULT `'ba'` CHECK `('ba','masa','selesai')`; `tgl_penyampaian`
DATE; `hadir` TINYINT 0/1 NULL; `tgl_diterima` DATE; `batas_upaya` DATE (P07 hari kerja); `tanpa_upaya` TINYINT 0/1 +
`tanpa_upaya_at` DATETIME; `rencana_efektif` DATE (hari kerja ke-15 PNS / ke-10 PPPK); `tgl_efektif` DATE; `tgl_akhir` DATE
(efektif + masa); `dilihat_at` DATETIME (terlapor membuka Keputusan Saya); `updated_at`. KEY `(fase, tgl_akhir)` untuk job harian
`disiplin:harian`.

**`dis_upaya_administratif`** (1:1, M0 §4)

| Kolom | Tipe | Catatan |
|---|---|---|
| `jenis` | VARCHAR(9) NOT NULL, CHECK `('keberatan','banding')` | |
| `tgl_pengajuan` | DATE NOT NULL | |
| `alasan` | TEXT NULL | |
| `dicatat_peran` | VARCHAR(8) NOT NULL, CHECK `('terlapor','pic')` | K-7 |
| `dicatat_oleh` | INT UNSIGNED NOT NULL, FK → `pengguna` | |
| `pemutus` | VARCHAR(255) NULL | snapshot; banding = BPASN |
| `putusan` | VARCHAR(14) NULL, CHECK `('memperkuat','memperingan','memperberat','mengubah','mencabut','membatalkan','tidak_diterima')` | [P `PUT_K`] |
| `nomor_putusan` | VARCHAR(100) NULL | |
| `tgl_putusan`, `tgl_berlaku` | DATE NULL | |
| `id_jenis_hukuman_semula` | INT NULL, FK → `dis_jenis_hukuman` | hukuman sebelum putusan (Q9) |
| `hk_semula_nama` | VARCHAR(255) NULL | snapshot nama semula |
| `created_at`, `updated_at` | DATETIME NULL | |

**`dis_eksekusi` (Tahap 7–8)**

| Kolom | Tipe | Catatan |
|---|---|---|
| `id_riwayat_hukdis` | INT NULL, FK → `riwayat_hukdis` | baris yang ditulis modul lewat `RiwayatService` (K-24, K-26) |
| `riwayat_ditulis_at` | DATETIME NULL | |
| `sdm_selesai_at` | DATETIME NULL | |
| `periode_seharusnya` | CHAR(7) NULL | `YYYY-MM`, dari tanggal efektif dan P09 |
| `periode_realisasi` | CHAR(7) NULL | diisi Biro Keuangan |
| `nilai_potongan` | DECIMAL(15,2) NULL | |
| `alasan_terlambat` | VARCHAR(500) NULL | wajib bila realisasi > seharusnya |
| `keuangan_selesai_at` | DATETIME NULL | |
| `updated_at` | DATETIME NULL | |

CHECK `periode_*` `REGEXP '^[0-9]{4}-(0[1-9]|1[0-2])$'` (diuji di MySQL 8.0 dan MariaDB 10.4; bila CHECK REGEXP ditolak salah satu
engine, cukup validasi service, Q6).

**`dis_penutupan` (Tahap 9)**: `cek_riwayat`, `cek_keuangan`, `cek_dokumen`, `cek_blokir`, `cek_pemulihan_nama_baik` TINYINT 0/1;
`catatan` VARCHAR(500) NULL; `ditutup_at` DATETIME NULL; `ditutup_oleh` INT UNSIGNED NULL FK → `pengguna`.

### 3.4 `dis_blokir` (K-12 = A)

| Kolom | Tipe | Catatan |
|---|---|---|
| `id_blokir` | INT NOT NULL AI, PK | |
| `id_kasus` | INT NOT NULL, FK → `dis_kasus` | |
| `nip` | VARCHAR(30) NOT NULL, FK → `pegawai` | |
| `jenis` | VARCHAR(11) NOT NULL, CHECK `('kgb_pangkat','promosi')` | |
| `mulai` | DATE NOT NULL | tanggal efektif |
| `akhir` | DATE NOT NULL | efektif + masa |
| `dibuka_at` | DATETIME NULL | |
| `alasan_buka` | VARCHAR(13) NULL, CHECK `('masa_berakhir','koreksi','dibatalkan')` | |

UNIQUE `(id_kasus, jenis)`; KEY `(nip, jenis, dibuka_at, akhir)` untuk `StatusBlokirDisiplin::aktif(nip, jenis, tanggal)`.

### 3.5 `dis_dokumen` (FD-09, K-17)

| Kolom | Tipe | Catatan |
|---|---|---|
| `id_dokumen` | INT NOT NULL AI, PK | |
| `id_kasus` | INT NOT NULL, FK → `dis_kasus` | |
| `kode` | VARCHAR(5) NOT NULL, FK → `dis_jenis_dokumen` | |
| `versi` | SMALLINT UNSIGNED NOT NULL DEFAULT 1 | |
| `id_koreksi` | INT NULL, FK → `dis_koreksi` | dokumen `DK.*` |
| `nomor` | VARCHAR(100) NULL | |
| `tanggal` | DATE NULL | dasar P05 |
| `penandatangan` | VARCHAR(150) NULL | |
| `kode_alasan` | CHAR(3) NULL, FK → `dis_kode_alasan` | wajib bila `versi > 1` (K02/K03/K04, service) |
| `path` | VARCHAR(255) NOT NULL | relatif di penyimpanan privat |
| `nama_berkas` | VARCHAR(255) NOT NULL | |
| `ukuran` | INT UNSIGNED NOT NULL, CHECK `<= 10485760` | 10 MB (K-17) |
| `mime` | VARCHAR(50) NOT NULL, CHECK `('application/pdf','image/jpeg','image/png')` | K-17 |
| `sha256` | CHAR(64) NOT NULL | [I] |
| `diunggah_peran` | VARCHAR(8) NOT NULL, CHECK `('pic','terlapor')` | terlapor = D6.2 |
| `diunggah_oleh` | INT UNSIGNED NOT NULL, FK → `pengguna` | |
| `created_at` | DATETIME NOT NULL | |

UNIQUE `(id_kasus, kode, versi)`. Tanpa `status`/hapus: versi lama tetap (FD-09). Tanpa retensi (PRD §7.7).

### 3.6 `dis_tahap_log` (ketepatan waktu, riwayat kasus)

| Kolom | Tipe | Catatan |
|---|---|---|
| `id_tahap_log` | INT NOT NULL AI, PK | |
| `id_kasus` | INT NOT NULL, FK | |
| `jenis` | VARCHAR(12) NOT NULL, CHECK `('tahap','buka_kembali','koreksi','tidak_lanjut')` | |
| `tahap` | TINYINT NULL, CHECK `NULL OR 1..9` | |
| `mulai`, `selesai` | DATE (`selesai` NULL) | |
| `hari_kerja` | SMALLINT UNSIGNED NULL | dihitung saat selesai (hari libur saat itu) |
| `batas_hari` | SMALLINT UNSIGNED NULL | nilai P02/P08/P04 saat tahap dimulai |
| `lewat` | TINYINT 0/1 | K-20: hanya penanda |
| `oleh` | INT UNSIGNED NOT NULL, FK → `pengguna` | |
| `catatan` | VARCHAR(500) NULL | alasan buka kembali dsb. |
| `created_at` | DATETIME NOT NULL | |

KEY `(id_kasus, id_tahap_log)`, `(jenis, tahap, selesai)` (laporan semester).

### 3.7 `dis_koreksi` (FD-21)

`id_koreksi` INT AI PK; `id_kasus` FK; `dasar` VARCHAR(255) NOT NULL; `nomor_dasar` VARCHAR(100) NULL; `tgl_dasar` DATE NULL;
`hasil` VARCHAR(7) NOT NULL CHECK `('ubah','tanggal','batal')`; `id_jenis_hukuman_pengganti` INT NULL FK; `tgl_mulai_benar` DATE NULL;
`cek_riwayat`, `cek_blokir`, `cek_keuangan` TINYINT 0/1; `mulai_at`, `selesai_at` DATETIME; `dibuat_oleh` INT UNSIGNED FK
`pengguna`. KEY `(id_kasus)`. Satu kasus boleh dikoreksi lebih dari sekali; hanya satu yang terbuka (`selesai_at IS NULL`,
dijaga service di bawah kunci baris kasus).

### 3.8 `dis_koreksi_data` (permohonan pegawai)

| Kolom | Tipe | Catatan |
|---|---|---|
| `id_koreksi_data` | INT NOT NULL AI, PK | `inbox.id_rwy` untuk N03/N12 |
| `nomor` | VARCHAR(12) NOT NULL, UNIQUE | `KD-YYYY-NNNN` |
| `nip_pemohon` | VARCHAR(30) NOT NULL, FK → `pegawai` | |
| `id_kasus` | INT NULL, FK → `dis_kasus` | |
| `data` | VARCHAR(100) NOT NULL | butir yang keliru |
| `tercatat`, `seharusnya` | VARCHAR(500) NOT NULL | |
| `penjelasan` | TEXT NULL | |
| `path_bukti`, `nama_bukti` | VARCHAR(255) NULL | penyimpanan privat |
| `mime_bukti` | VARCHAR(50) NULL; `ukuran_bukti` INT UNSIGNED NULL | aturan K-17 |
| `status` | VARCHAR(8) NOT NULL DEFAULT `'diajukan'`, CHECK `('diajukan','selesai','ditolak')` | |
| `tanggapan` | TEXT NULL | |
| `diajukan_at`, `selesai_at` | DATETIME (`selesai_at` NULL) | P03 dihitung dari `diajukan_at` (WIB) |
| `selesai_oleh` | INT UNSIGNED NULL, FK → `pengguna` | |

KEY `(nip_pemohon, diajukan_at)`, `(status, diajukan_at)`.

### 3.9 `dis_validasi` (Validasi Promosi/Mutasi)

`id_validasi` INT AI PK; `nip` VARCHAR(30) FK `pegawai`; `jenis_usulan` VARCHAR(7) CHECK `('promosi','mutasi')`; `hasil` VARCHAR(14)
CHECK `('memenuhi','tidak_memenuhi')`; `alasan` VARCHAR(500) NULL; `dicatat_oleh` INT UNSIGNED FK `pengguna`; `created_at`.
KEY `(nip, created_at)`. Butir Pembelajaran Integritas tidak disimpan (K-13 = C: "Data belum tersedia").

## 4. ALTER `inbox` (K-25 = A, migration `…100100`)

```sql
ALTER TABLE inbox DROP CONSTRAINT chk_inbox_modul;   -- MySQL >= 8.0.19 dan MariaDB >= 10.2 (preseden CreateIntegrasiKeluarFase6:168-175)
ALTER TABLE inbox ADD CONSTRAINT chk_inbox_modul CHECK (`modul` IN ('cuti','tb','ib','pmk','disiplin'));
ALTER TABLE inbox MODIFY `modul` VARCHAR(20) NOT NULL COMMENT 'cuti | tb | ib | pmk | disiplin';
```

- Nama konstrain tetap `chk_inbox_modul`. Kolom `modul` sudah VARCHAR(20) (`CreateInboxNotifikasiFase4.php:88`), jadi muat
  `'disiplin'`; MODIFY hanya memperbarui COMMENT (tipe dan NULL tidak berubah).
- `down()`: tolak (RuntimeException) bila ada `inbox.modul = 'disiplin'`; selain itu kembalikan daftar lama.
- `NotifikasiService`, `SumberInboxLayanan`, dan `PusatNotifikasiService` tidak berubah (M0 T-4, T-6).
- Test bertanda `#[Group('db-isolasi-penuh')]` (DDL).

## 5. Seed master (migration `…100200`)

Fail-closed: `up()` berhenti bila tabel master modul sudah berisi; INSERT multi-baris per tabel dalam satu transaksi. `down()`
menghapus baris seed; ditolak FK bila sudah dirujuk kasus. AC-D01.2 (idempoten) dipenuhi lewat pemeriksaan "sudah berisi".

### 5.1 `dis_parameter` (7 baris, K-1 = A)

| Kode | Nama | Nilai | Satuan | Kebijakan internal | Acuan |
|---|---|---|---|---|---|
| P02 | Input keputusan terverifikasi sejak diterima SDMO | 3 | hari kerja | 0 | SK 116/2026 Lamp. E.1.f |
| P03 | Koreksi data sejak permohonan lengkap | 5 | hari kerja | 0 | SK 116/2026 Lamp. E.1.f |
| P04 | Pemulihan sejak keputusan pembatalan/koreksi diterima | 5 | hari kerja | 0 | SK 116/2026 Lamp. E.1.g |
| P05 | Unggah dokumen sejak tanggal dokumen | 3 | hari kerja | 1 | Kebijakan internal |
| P07 | Batas pengajuan keberatan/banding sejak keputusan diterima | 14 | hari kerja | 0 | PP 79/2021 Ps 4 (2), Ps 7 (2), Ps 11 (3) |
| P08 | Lama setiap tahap penanganan | 10 | hari kerja | 1 | Kebijakan internal |
| P09 | Batas kelengkapan administrasi tunjangan kinerja (tanggal dalam bulan) | 20 | tanggal | 0 | Permenpar 4/2026 Ps 30 (2) |

### 5.2 `dis_jenis_hukuman` (23 baris; PN-D6 — mohon dikonfirmasi)

| # | Untuk | Tingkat | Nama | Masa | % | Upaya | Blokir KGB/KP | Blokir promosi | Keuangan | Status |
|---|---|---|---|---|---|---|---|---|---|---|
| 1 | PNS | ringan | Teguran lisan | 0 | — | keberatan | 0 | 0 | 0 | 1 |
| 2 | PNS | ringan | Teguran tertulis | 0 | — | keberatan | 0 | 0 | 0 | 1 |
| 3 | PNS | ringan | Pernyataan tidak puas secara tertulis | 0 | — | keberatan | 0 | 0 | 0 | 1 |
| 4 | PNS | sedang (berlaku) | Penundaan kenaikan gaji berkala selama 1 tahun | 12 | — | keberatan | 1 | 1 | 0 | 1 |
| 5 | PNS | sedang (berlaku) | Penundaan kenaikan pangkat selama 1 tahun | 12 | — | keberatan | 1 | 1 | 0 | 1 |
| 6 | PNS | sedang (berlaku) | Penurunan pangkat setingkat lebih rendah selama 1 tahun | 12 | — | keberatan | 1 | 1 | 1 | 1 |
| 7 | PNS | sedang (ditunda) | Pemotongan tunjangan kinerja 25% selama 6 bulan | 6 | 25 | keberatan | 1 | 1 | 1 | **2** (K-11) |
| 8 | PNS | sedang (ditunda) | Pemotongan tunjangan kinerja 25% selama 9 bulan | 9 | 25 | keberatan | 1 | 1 | 1 | **2** |
| 9 | PNS | sedang (ditunda) | Pemotongan tunjangan kinerja 25% selama 12 bulan | 12 | 25 | keberatan | 1 | 1 | 1 | **2** |
| 10 | PNS | berat | Penurunan jabatan setingkat lebih rendah selama 12 bulan | 12 | — | keberatan | 1 | 1 | 0 | 1 |
| 11 | PNS | berat | Pembebasan dari jabatan menjadi pelaksana selama 12 bulan | 12 | — | keberatan | 1 | 1 | 0 | 1 |
| 12 | PNS | berat | Pemberhentian dengan hormat tidak atas permintaan sendiri sebagai PNS | 0 | — | banding | 0 | 0 | 0 | 1 |
| 13 | PPPK | ringan | Teguran lisan | 0 | — | keberatan | 0 | 0 | 0 | 1 |
| 14 | PPPK | ringan | Teguran tertulis | 0 | — | keberatan | 0 | 0 | 0 | 1 |
| 15 | PPPK | ringan | Pernyataan tidak puas secara tertulis | 0 | — | keberatan | 0 | 0 | 0 | 1 |
| 16 | PPPK | sedang | Pemotongan tunjangan kinerja 25% selama 6 bulan | 6 | 25 | keberatan | 0 | 1 | 1 | 1 |
| 17 | PPPK | sedang | Pemotongan tunjangan kinerja 25% selama 9 bulan | 9 | 25 | keberatan | 0 | 1 | 1 | 1 |
| 18 | PPPK | sedang | Pemotongan tunjangan kinerja 25% selama 12 bulan | 12 | 25 | keberatan | 0 | 1 | 1 | 1 |
| 19 | PPPK | berat | Pemotongan tunjangan kinerja 50% selama 12 bulan | 12 | 50 | keberatan | 0 | 1 | 1 | 1 |
| 20 | PPPK | berat | Pemutusan hubungan perjanjian kerja dengan hormat tidak atas permintaan sendiri | 0 | — | banding | 0 | 0 | 0 | 1 |
| 21 | PPPK | berat | Pemutusan hubungan perjanjian kerja tidak dengan hormat | 0 | — | banding | 0 | 0 | 0 | 1 |
| 22 | KE | sanksi moral | Pernyataan secara tertutup | 0 | — | belum ditetapkan | 0 | 0 | 0 | 1 (Q11) |
| 23 | KE | sanksi moral | Pernyataan secara terbuka | 0 | — | belum ditetapkan | 0 | 0 | 0 | 1 (Q11) |

`dasar` dan `keterangan_keuangan` disalin apa adanya dari `HUKDEF` (mis. #6 "Gaji pokok mengikuti pangkat setingkat lebih rendah
selama 12 bulan"); baris 12, 20, 21 `pemberhentian = 1`.

### 5.3 `dis_matriks_kewenangan` (1 baris, K-2 = B)

`Menteri Pariwisata (PPK)` · `ppk` · `Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2)` · `ditetapkan`. Baris lain diisi
Super Admin setelah Biro Hukum menetapkan (PN-D2).

### 5.4 `dis_kode_alasan` (10 baris)

H01 Tidak cukup bukti awal; H02 Bukan pelanggaran disiplin/kode etik; H03 Terlapor bukan pegawai Kemenpar; H04 Kelengkapan bukti
tidak dipenuhi pelapor (`hentikan`) · A01 Kewenangan instansi lain; A02 Bukan pelanggaran disiplin/kode etik; indikasi pidana
diteruskan melalui APIP kepada PPK (`alihkan`) · G01 Duplikat kasus lain (`gabung`) · K02 Kesalahan unggah berkas; K03 Dokumen
diperbarui penandatangan; K04 Perubahan susunan tim pemeriksa (surat tugas perubahan) (`versi`).

Catatan: H04 merujuk permintaan kelengkapan ke pelapor yang masuk backlog (K-6). Usul seed tetap aktif karena PIC tetap dapat
menghentikan kasus bila pelapor tidak melengkapi di luar sistem; atau seed `status = 2` (Q12).

### 5.5 `dis_jenis_dokumen` (23 baris)

Sama dengan PRD Lampiran A.3 (D1.2 … DK.2); `tahap` sesuai kolom Tahap, `DK.*` = NULL; `jalur` D4.3 dan D6.4 = `kode_etik`,
lainnya `semua`.

### 5.6 Pemetaan ke `jenis_hukdis` (K-28) — command, bukan migration (Q5)

`jenis_hukdis` produksi berasal dari impor legacy dan tidak di-seed migration, sehingga seed pelengkap di migration berisiko
membuat baris ganda bila urutan impor/migrate berbeda antar-lingkungan. Usul:

1. `php spark disiplin:petakan-hukdis` (bawaan **dry-run**) mencocokkan `(tingkat, nama)` `dis_jenis_hukuman` dengan
   `tingkat_hukdis.tingkat_hukdis` + `jenis_hukdis.jenis_hukdis` (tanpa beda huruf besar/kecil dan spasi ganda), lalu mencetak laporan:
   cocok / akan dibuat / tingkat tidak ditemukan.
2. `--terapkan`: dalam satu transaksi mengisi `dis_jenis_hukuman.id_jenis_hukdis`, dan untuk yang belum ada membuat baris
   `jenis_hukdis` (`masa_sanksi_bulan` = `masa_bulan`, NULL bila 0, sesuai CHECK `>= 1`). PNS dan PPPK boleh menunjuk baris yang
   sama. KE tidak dipetakan.
3. Laporan dry-run produksi ditinjau Sahisnu sebelum `--terapkan` (bagian catatan deploy M8). Pemetaan dapat disunting di
   Pengaturan sesudahnya.

## 6. Pra-cek baca-saja (sebelum migration di lingkungan nyata)

```sql
-- P-1 nama tabel bebas
SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'dis\_%';
-- P-2 definisi kolom dan CHECK inbox.modul
SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'inbox' AND column_name = 'modul';
SELECT constraint_name, check_clause FROM information_schema.check_constraints WHERE constraint_schema = DATABASE() AND constraint_name = 'chk_inbox_modul';
-- P-3 tipe kolom rujukan FK
SELECT table_name, column_name, column_type FROM information_schema.columns
 WHERE table_schema = DATABASE() AND (table_name, column_name) IN
 (('pegawai','nip'),('pengguna','id_pengguna'),('jenis_hukdis','id_jenis_hukdis'),('riwayat_hukdis','id_riwayat_hukdis'));
-- P-4 tingkat_hukdis yang ada (untuk pemetaan K-28)
SELECT id_tingkat_hukdis, tingkat_hukdis, status FROM tingkat_hukdis;
```

## 7. Verifikasi developer (diisi sesudah migration)

Rencana test `backend/tests/database/Disiplin/SkemaDisiplinTest.php` (`#[Group('db-isolasi-penuh')]` untuk naik/turun):
- `up()`/`down()` bersih di MySQL 8.0 dan MariaDB 10.4 (AC-D01.1); `up()` kedua kalinya gagal tanpa merusak tabel yang ada.
- Semua tabel `utf8mb4_unicode_ci` (`CollationInvariantTest` ikut).
- CHECK menolak nilai di luar domain (contoh per tabel), FK RESTRICT menolak hapus master yang dirujuk.
- Penomoran: dua transaksi bersamaan mendapat urut berbeda (koneksi kedua, grup isolasi penuh).
- Seed: jumlah baris 7/23/1/10/23; status tunkin 25% PNS = 2; tidak ada tabel/kolom `disiplin_ticket*` yang tersentuh (AC-D01.3).
- ALTER `inbox`: INSERT `modul = 'disiplin'` diterima; `down()` ditolak bila ada baris `'disiplin'`.

Hasil (10-12-2026, branch `fitur/disiplin`, CI `quality-gate.yml` MySQL 8.0 + MariaDB 10.4):
- Test yang ditulis: struktur/collation/tipe FK, 39 FK RESTRICT (rujukan luar hanya `jenis_hukdis`, `pegawai`, `pengguna`,
  `riwayat_hukdis`), CHECK/UNIQUE/FK per tabel, penomoran urut per jenis & tahun, seed 7/23/1/10/23 + fail-closed bila
  master sudah berisi, `inbox.modul = 'disiplin'`, `down()` lalu `up()` kembali, `up()` gagal hanya melepas tabel yang
  dibuatnya.
- **Belum ditulis:** uji penomoran dua transaksi bersamaan (koneksi kedua). Yang diuji baru urutan berurutan dalam satu
  koneksi; uji bersamaan menyusul bersama service penomoran (MAKE-503).
- **Registry koreksi NIP (B-06/B-21):** lima FK ke `pegawai(nip)` — `dis_kasus.nip_terlapor`, `dis_kasus.nip_pelapor`
  (NULL: pelapor manual/anonim), `dis_blokir.nip`, `dis_koreksi_data.nip_pemohon`, `dis_validasi.nip` — didaftarkan di
  `TabelAnakNip` (`NonFkFkV2`, fase 8, pemilik D-01) dan `NipReferenceRegistryTest`; `NipCascadeService::FASE` = 8 sehingga
  koreksi NIP ikut mengarahkan ulang baris disiplin (diuji `NipCascadeTest`).
- Status CI: **hijau** di commit `013e3b8` (run 48328513179): PHPStan + PHP-CS-Fixer, frontend, dan PHPUnit 4 shard di
  MySQL 8.0 dan MariaDB 10.4 — semua lolos.

## 8. Pertanyaan untuk DB Validator

Semua butir **diputus 09-12-2026: setuju usul pelaksana**.

| Q | Pertanyaan | Usul pelaksana |
|---|---|---|
| Q1 | Kode domain sebagai VARCHAR + CHECK, bukan TINYINT berkode | VARCHAR + CHECK (terbaca di laporan; ukuran tabel kecil) |
| Q2 | Kunci baris kasus tanpa kolom versi (bandingkan `tahap`/`keadaan`/`mode` di bawah `FOR UPDATE`) | Tanpa kolom versi; isian tahap yang disunting bersamaan = "terakhir menang" dan tercatat di audit |
| Q3 | `pola_pendukung` sebagai daftar kode dipisah koma | Ya (≤ 13 kode, tidak dihitung di dashboard); alternatif tabel anak `dis_pola` |
| Q4 | Tabel penghitung `dis_penomoran` dengan `LAST_INSERT_ID()` | Ya; celah nomor bila transaksi gagal diterima |
| Q5 | Pemetaan `jenis_hukdis` lewat command dry-run/terapkan, bukan migration | Ya (Bagian 5.6) |
| Q6 | CHECK `REGEXP` untuk `periode_*` | Pakai bila lolos di kedua engine; jika tidak, validasi service saja |
| Q7 | MODIFY `inbox.modul` hanya untuk memperbarui COMMENT | Ya (tipe tetap VARCHAR(20) NOT NULL); boleh dilewati bila DB Validator tidak ingin menyentuh definisi kolom |
| Q8 | Sumber `penempatan` (pusat/BPOP/politeknik) untuk memilih ayat pasal PPPK | Diturunkan dari satker terlapor saat registrasi lewat daftar `id_satker` BPOP dan Politeknik di `Config\Disiplin`, dapat dikoreksi PIC di Tahap 1. **Mohon daftar satker-nya** (data, bukan skema) |
| Q9 | Riwayat hukuman semula saat upaya administratif mengubah hukuman | `dis_keputusan` menyimpan hukuman berlaku; semula di `dis_upaya_administratif.id_jenis_hukuman_semula` + `hk_semula_nama` |
| Q10 | `dis_petugas` UNIQUE `(id_pengguna, peran)` dengan status 10 | Tambah ulang = aktifkan baris lama |
| Q11 | Seed jenis hukuman KE aktif atau nonaktif selama K-3 = B | Aktif (tidak dapat dipilih karena jalur KE disabled); siap saat jalur dibuka |
| Q12 | Kode alasan H04 selama K-6 backlog | Aktif |

### 8.1 Q8 — daftar satker penempatan (data dari DB Validator, 09-12-2026)

| Penempatan | Satker |
|---|---|
| `politeknik` | Politeknik Pariwisata NHI Bandung; Politeknik Pariwisata Bali; Politeknik Pariwisata Medan; Politeknik Pariwisata Lombok; Politeknik Pariwisata Palembang; Politeknik Pariwisata Makassar |
| `bpop` | Badan Pelaksana Otorita Borobudur; Badan Pelaksana Otorita Danau Toba; Badan Pelaksana Otorita Labuan Bajo Flores |
| `pusat` | satker lain |

Daftar ini **bukan skema**: disimpan di `Config\Disiplin` (MAKE-503) sebagai nama satker dan dicocokkan dengan nama satker terlapor
saat registrasi (tanpa beda huruf besar/kecil dan spasi). Id satker tidak ditulis di repo karena berasal dari impor produksi.
Hasil penentuan dapat dikoreksi PIC di Tahap 1.

## 9. Syarat sebelum migration (⛔)

1. ✔ DB Validator menyetujui dokumen ini (09-12-2026; Bagian 8 dijawab; PN-D6 dikonfirmasi).
2. ✔ PRD §7.1 dikoreksi mengikuti selisih Bagian 0 (PRD v1.1, commit terpisah).
3. Migration ditulis persis sesuai dokumen yang disetujui; perubahan sesudahnya = revisi dokumen ini lebih dulu.

## 10. Checklist DB Validator

- [x] Konvensi (Bagian 1): collation, status 1/2/10, waktu UTC, FK RESTRICT, nama konstrain
- [x] Tabel master (Bagian 2) dan isi seed (Bagian 5), termasuk PN-D6
- [x] Tabel kasus (Bagian 3): kolom, CHECK, indeks, snapshot, data sensitif
- [x] ALTER `inbox` (Bagian 4) dan `down()`-nya
- [x] Pemetaan `jenis_hukdis` lewat command (Bagian 5.6)
- [x] Pra-cek (Bagian 6) dan rencana test (Bagian 7)
- [x] Q1–Q12 (Bagian 8)
