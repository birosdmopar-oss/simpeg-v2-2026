# Impor legacy → v2 (MAKE-056)

Alat impor resmi data legacy ke DB v2 (keputusan Horii 29-10-2026, P-06 opsi 2). Alat ini dipakai untuk UP-1, dan UP-1
sekaligus menjadi gladi cutover. Prosedur operasionalnya ada di `docs/up1/Runbook_UP-1.md`.

```
php spark impor:legacy --sumber=<skema_salinan> --zona-sumber=WIB|UTC --konfirmasi=<db_tujuan>
                       [--tier=1|semua] [--dry-run] [--keputusan=<berkas.json>]
                       [--sumber-siasn=<skema_salinan_siasn_simpeg>]
```

- **Tujuan**: koneksi `default` (`.env`), yaitu DB scratch kosong hasil `php spark migrate --all`. Tujuan **wajib** DB
  scratch di mesin lokal DBA, bukan server dev atau produksi. Penjaga tidak bisa mengenali host, jadi command
  mencetak `Tujuan: host:port / nama_db` (tanpa user/password) sebelum memeriksa `--konfirmasi`. Periksa baris itu
  dulu; jalankan `--dry-run` pertama kali agar tidak ada yang tertulis bila tujuannya salah.
- **Sumber**: skema salinan legacy [K] apa adanya (hasil `docs/up1/sql/up1-ekstraksi.sh`), di server dan akun yang sama.
- **Sumber SIASN** (`--sumber-siasn`, DBV-027 K-9): salinan skema `siasn_simpeg` (`REF_UNOR` + 7 tabel referensi) dari
  **snapshot yang sama** dengan sumber utama, di server dan akun yang sama; dibaca langsung, tidak disalin ke skema
  `simpeg01`. Tanpa opsi ini `siasn_ref_unor` dan `siasn_referensi` dilaporkan `dilewati: tanpa --sumber-siasn`; tabel
  tabel tier SIASN (T15) lain tetap diimpor dari sumber utama. Salah satu dari 8 tabel tidak ada → gagal. Nama tabel sumber dicari tanpa
  beda huruf besar/kecil (`lower_case_table_names`). Skema ini juga melewati penjaga di bawah. Contoh:
  `php spark impor:legacy --sumber=up1_legacy_salinan --sumber-siasn=up1_legacy_salinan_siasn --zona-sumber=WIB
  --konfirmasi=<db_tujuan> --dry-run`. Ekstraksinya: `docs/up1/sql/up1-ekstraksi.sh` (`UP1_DB_SIASN`) atau
  `up1-ambil.sh`.
- **Penjaga** (`PenjagaTujuan`): tujuan ditolak bila namanya ada di `Config\ImporLegacy::$tujuanTerlarang`, berawalan
  `prod`, sama dengan sumber, atau `--konfirmasi` tidak sama persis. Port tidak dipakai sebagai syarat.
- **`--zona-sumber`** wajib diisi dan tidak punya nilai bawaan (GAP-2). Nilainya dikonfirmasi DBA sebelum dijalankan.
- **Opsi** boleh ditulis `--k nilai` atau `--k=nilai`; diurai `App\Libraries\Cli\OpsiCli` (CR-080): opsi tak dikenal,
  ganda, tanpa nilai, atau argumen berlebih ditolak (EXIT_USER_INPUT) sebelum koneksi dibuat.
- **Galat DB tidak boleh diam-diam** (R-1 review PR #32). Command membuat kedua koneksi dengan `DBDebug = true` apa
  pun environment-nya. Mesin juga memeriksa setiap hasil: kueri/tulis `false`, `transStatus()` gagal, atau
  `transCommit()` false → `ImporGagal` dan tier di-rollback, tanpa pesan "selesai". Di dalam transaksi, CI4 bisa
  menandai status gagal tanpa melempar exception walau `DBDebug = true`; pemeriksaan status menangkap kasus ini.
- **Keluaran** hanya berisi nama tabel, jumlah baris, dan kode aturan. Galat DB dicetak sebagai kelas + kode saja,
  karena pesannya bisa memuat isi baris.

## Cara kerja

- Kedua koneksi diawali sesi R4 (`time_zone = '+00:00'` + strict, DBV-011 §2.4 #6, §3.2). Sejak CR-086 driver aplikasi
  `App\Database\MySQLi` sudah memasang `time_zone = '+00:00'` saat connect di kedua koneksi (sumber salinan legacy dan
  tujuan); sesi R4 alat tetap dipasang sebagai jaminan dan diverifikasi (`NOW() = UTC_TIMESTAMP()`). Skrip
  `mysqldump`/`mysql` CLI UP-1 (`docs/up1/sql`) tidak memakai driver ini, jadi tidak terpengaruh.
- Impor berjalan per tier. Setiap tier punya satu transaksi tujuan; bila ada galat, tier itu di-rollback.
- Pra-cek per tabel:
  - tabel sumber ada (kecuali yang `opsional`);
  - tabel tujuan ada dan kosong (kecuali `bolehSeed`);
  - kolom tujuan NOT NULL tanpa DEFAULT ada di sumber.
- Pra-cek UNIQUE (juga saat `--dry-run`): setiap indeks UNIQUE tujuan selain PK dicek di PHP terhadap baris seed dan
  baris yang akan ditulis, dengan pembanding seperti `utf8mb4_unicode_ci` (huruf besar/kecil dan spasi akhir
  diabaikan). Dua baris master legacy yang hanya beda spasi tengah menjadi identik sesudah normalisasi nama → gagal
  `Bentrok UNIQUE <tabel>.<indeks>` (tanpa nilai baris) sebelum ditulis. Galat tulis di dalam transaksi menyebut tabel
  dan kode galat (review DBV PR #32).
- Baris dibaca per batch, berurut PK (keyset), lalu ditransformasi di PHP dan ditulis dengan `insertBatch`. Transformasi
  di PHP dipilih karena `stripslashes` versi SQL hanya benar di MySQL 8 (DBV-011 §2.2 #3), sedangkan CI juga menguji
  MariaDB.
- `--dry-run` menjalankan pra-cek dan transformasi seluruh baris (termasuk berkas keputusan dan pembanding seed), tanpa
  menulis apa pun.
- Impor tidak idempoten: tujuan yang sudah berisi membuat impor gagal-cepat. Bila impor diulang, buat DB baru atau
  lanjutkan dengan `--tier` untuk tier yang belum terisi.

## Aturan umum per kolom (`PengimporLegacy`)

Kolom yang disalin adalah irisan kolom sumber dan kolom tujuan (nama [K]). Kolom [V2] yang tidak ada di sumber diisi
DEFAULT dari DB.

| # | Aturan | Rujukan |
|---|---|---|
| 1 | Pemetaan `nilai` dari berkas keputusan didahulukan | GAP-6, log 2.8 |
| 2 | Tanggal/stempel nol: kolom nullable → NULL; NOT NULL → pengganti dari `tanggal_nol` di berkas keputusan, kalau tidak gagal | R3 |
| 3 | DATETIME tujuan: sumber DATETIME + WIB → −7 jam; sumber DATETIME + UTC dan sumber TIMESTAMP → apa adanya; DATE/TIME tidak diubah; kolom `waktuBisnis` (waktu kejadian, bukan stempel) tidak diubah | R1a, R1b, R2 |
| 4 | Kolom FK tujuan (dibaca dari `information_schema`): `0`/`''` → NULL | DBV-011 §2.10, B-01/B-02 §6 #4 |
| 5 | Teks: `stripslashes` PHP, kecuali `tanpaStripslashes` | DBV-011 §2.2 #3 |
| 6 | `kolomNama`: whitespace → satu spasi, lalu trim | DBV-011 §2.2 #2 |
| 7 | `status` di luar `statusDomain` (bawaan 1/2/10) dan kolom `domain` lain (CHECK v2) → berkas keputusan, kalau tidak gagal; NULL di kolom nullable dibiarkan | DBV-011 §2.4 #5, B-01/B-02 §6 #3 |
| 8 | `kolomKode`: karakter tak terlihat (U+200B–U+200F, U+2060, U+FEFF) dibuang lalu trim PHP, jumlah baris dicatat di laporan (`<kolom> karakter tak terlihat dibuang`); hasil `''` di kolom `kosongKeNull` (kolom NULL-able yang akan ber-FK) → NULL + dicatat `<kolom> kosong→NULL (DBV-034)`, NIP yatim tidak di-NULL-kan; teks melebihi panjang kolom tujuan → gagal (mis. NIP > 30) | DBV-011 §2.2 #7, B-01/B-02 §6 #2, CR-089, CR-172/DBV-034 (UP1-06: NIP berawalan U+200C, legacy `unicode_ci` mengabaikannya) |
| 9 | Rujukan FK dicek per batch terhadap tabel induk tujuan: yatim → gagal dengan jumlah, kecuali `yatimKeNull` → NULL + dicatat sebagai `koreksi`, atau `yatimBuang` → baris dibuang + dicatat `<kolom> yatim dibuang (K-M12)` (MAKE-097). Dry-run tidak memeriksa rujukan | DBV-019 audit = 0, B-01/B-02 §6 #6, K-M12 |

## Aturan khusus tabel (`DefinisiTabel`)

- `urutan`: kolom urutan [V2] yang tidak ada di sumber diisi 1..n per lingkup, berurut PK (DBV-011 §2.4 #5).
  Contoh: `sub_group_jabatan.order` per `id_group_jabatan`.
- `kolomTunda`: FK ke tabel yang sama ditulis NULL lebih dulu, lalu diisi setelah semua baris tabel masuk.
  Contoh: `jabatan_koordinasi.id_atasan_es_3_koord`. UPDATE ini ikut menulis kolom ber-`ON UPDATE CURRENT_TIMESTAMP`
  (dibaca dari `information_schema.COLUMNS.EXTRA`) dengan nilainya sendiri, supaya `updated_at` hasil R1a tidak
  tertimpa waktu impor.
- `bolehSeed` (GAP-3): untuk master yang sudah di-seed migration. Bila id dan nama sama, baris dilewati. Bila berbeda,
  impor gagal dengan menyebut tabel dan id.
- `kunciUrut`: PK komposit untuk baca per batch, mis. `dh_online (nip, tgl)`.
- `pkSintetis` (MAKE-089): PK tujuan = AUTO_INCREMENT sintetis yang tidak ada di sumber (tabel anak berpenerima, `news_flag`).
  - Baris dikenali lewat `kunciUrut` (wajib).
  - Kunci baca ganda → baris berikutnya dibuang `MAKE-089 kunci ganda (setara INSERT IGNORE)`. Jumlahnya dari SQL
    `COUNT(*) - COUNT(DISTINCT …)`, termasuk duplikat di batas batch.
  - Pra-cek UNIQUE di PHP dilewati untuk indeks yang kolomnya = himpunan `kunciUrut` (Q-089-6), supaya tidak memuat
    jutaan kunci ke memori.
  - Tidak bisa digabung dengan `bolehSeed`, `kolomTunda`, atau `isiUrutan`. Tier lama tidak memakainya.
- `tanpaStripslashes`: kolom teks yang disalin mentah; `['*']` = semua kolom tabel (GAP-8: `bkn_periode_ekinper`,
  `riwayat_skp_periodik`).
- `waktuBisnis`: kolom DATETIME berisi waktu kejadian, mis. `absen_ijin.date_start/date_end`,
  `riwayat_skp_periodik.waktu_dinilai` (GAP-9). Kolom ini tidak dikonversi
  R1a, karena tanggal izin akan bergeser sehari bila dikurangi 7 jam.
- `khusus`: aturan per baris; boleh mengembalikan `__koreksi` (list kode) untuk dicatat. `__koreksiTulis` (list kode) dicatat hanya bila baris itu benar-benar ditulis (sesudah buang yatim `yatimBuang`), mis. N1 `support_officer.email` NULL → `''`. Contoh: `web_config` lewat `WebConfigImport` (G-09 §5); hasil SKIP/REVIEW tidak diimpor. **`web_config` bertipe HTML** (kop PDF `pdf_header_nama_kementerian`, `pdf_header_nama_unit`, `pdf_header_alamat_kementerian`) dinormalisasi SEKALI saat impor dengan sanitizer yang sama dengan halaman Web Config (`<br>`/`<br/>` → `<br />`, entitas, addslashes legacy), sehingga lolos `isValidStored` dan tidak tampil "Tidak valid — memakai bawaan"; nilai yang gagal (mis. kosong setelah sanitasi) tidak ditulis dan dihitung `dibuang['G-09 REVIEW']` tanpa isi nilai (CR-208, `ImporLegacyTier1Test::testWebConfigHtml*`). Nilai `web_config` yang ditulis **di luar impor** (seed, SQL, perbaikan data) wajib disimpan lewat halaman Web Config (atau `WebConfigService`) supaya disanitasi; tulisan langsung ke tabel dengan `<br>` mentah dianggap tidak sah oleh `values()`/`get()` (PDF tetap tampil karena kop membaca `mentah()`, CR-207)
  dan dihitung sebagai `dibuang`.
- `sumber` / `skemaSiasn` / `petaKolom` / `konstanta` (B3): tabel sumber bernama lain (dibaca dari skema
  `--sumber-siasn` bila `skemaSiasn`), kolom sumber bernama lain (`siasn_referensi.id_siasn` ← `ID`), dan kolom tujuan
  bernilai tetap (`siasn_referensi.jenis`). Beberapa sumber boleh mengisi satu tujuan; laporan memakai kunci
  `tujuan<SUMBER` (mis. `siasn_referensi<GOLONGAN_ID`).
- `praPindai` (B3): lintasan baca pertama atas seluruh sumber (hanya kolom aturan), juga saat dry-run. Hasilnya daftar
  PK yang tidak diimpor beserta kode aturan; boleh menggagalkan impor dengan jumlah saja. Dipakai
  `AturanSiasn::skpPeriodik` dan `AturanSiasn::uploadArsip`.
- `pascaImpor` (B3): hitung INFO di tujuan sesudah tier di-commit (bukan dry-run), dicatat sebagai koreksi.
  `pengguna` (CR-391): jumlah email yang dipakai lebih dari satu akun dan jumlah akunnya. Akun tetap diimpor; daftar id:
  `SELECT a.id_pengguna, a.nip FROM pengguna a JOIN (SELECT email FROM pengguna WHERE deleted_at IS NULL AND TRIM(COALESCE(email,'')) <> '' GROUP BY email HAVING COUNT(*) > 1) g ON g.email = a.email WHERE a.deleted_at IS NULL`.
- Pra-cek B3 (sebelum apa pun ditulis, juga dry-run): kolom yang disebut di `petaKolom` wajib ada di sumber; kunci baca
  sumber wajib unik sesudah normalisasi untuk tabel ber-`sumber`/`skemaSiasn` atau ber-PK `kolomKode` (ganda → gagal
  dengan jumlah); `praPindai` dijalankan di fase ini. Sesudah tiap tabel, `sumber = ditulis + dilewati + dibuang`
  (rekonsiliasi) — selisih → gagal.
- Kunci `pkSintetis` (`kunciUrut`): pasangan ganda dihitung hanya atas baris yang semua kuncinya tidak NULL. Kolom kunci yang
  NULLABLE di sumber dibungkus `COALESCE` ke sentinel (`''` teks / `PHP_INT_MIN` angka) di keyset; kolom NOT NULL tetap
  kolom asli (indeks terpakai, tanpa filesort per batch). Kunci NULL kembar (seri sesudah sentinel, termasuk NULL vs `''`)
  yang terbelah batas batch terlewat keyset → rekonsiliasi gagal keras (bukan diam-diam).

## Berkas keputusan

Contoh ada di `docs/up1/keputusan-impor.contoh.json`. Isi finalnya diputuskan DB Validator. Bagian yang dikenal:
`status`, `nilai`, `tanggal_nol`, `catatan`. Nilai di luar domain yang belum dipetakan → gagal-cepat.

## Tier

| Tier | Isi | Status |
|---|---|---|
| 1 | Master: `agama`, `jenis_status`, `provinsi`/`kabupaten_kota` (sentinel = seed), `pangkat`, `jenis_kp`, `jenjang_pendidikan`, `unit` (`is_upt` 2 → 0 = G-02 Bagian 4 #9, dicatat; nilai lain di luar 0/1 → berkas keputusan, CR-089), `satker` (domain `is_upt` 0/1, CR-089), `group_jabatan`, `sub_group_jabatan`, `rumpun_jabatan`, `kelas_jabatan`, `jenjang_jf` (opsional), `jabatan`, `jabatan_koordinasi`, `periode_struktur_jabatan`, `struktur_jabatan`, `jenis_pegawai`, `gol_pppk`, `jenis_libur`, `hari_libur`, `jenis_cuti`, `web_config` | M1 |
| 2 | `pegawai` (domain `flag_update` 0–3, `jenis_kelamin` 1/2; NIP & kode wilayah di-trim) | M2 |
| 3 | `riwayat_mutasi_jabatan`, `riwayat_kp` (status 0/1/2/3/10), snapshot `pegawai_mutasi_jabatan`/`pegawai_kp` (`id_riwayat_*` yatim → NULL), `pegawai_plt`, `pegawai_plh` | M2 |
| 4 | `absen_ijin` (status W/V/X/10, `affect_tukin`/`jenis_dinas` ber-domain, rentang izin = waktu bisnis), `riwayat_keluarga`, `detail_anak`, `bkn_periode_ekinper`, `riwayat_skp_periodik` (kunci UNIQUE ganda → lihat T4 DBV-027 di bawah) | M3, B3 |
| 5 | `lokasi_presensi`, `dh_online` (baris tanpa jam masuk & pulang dibuang `DBV-023 A2`; `sumber` NULL) | M3 |
| 6 | `pegawai_sisa_cuti` (duplikat `(nip, tahun)` → id terkecil, saldo negatif → 0), `riwayat_cuti` (6 kolom ber-domain), `riwayat_tb`, `riwayat_tb_perpan` | M3 |
| 7 | MAKE-069 master sisa: wilayah `kecamatan`/`kelurahan` (seed, `order` urut nama), `kantor`, kursem, `bidang_pendidikan`/`jurusan_pendidikan` (`order` urut nama), G-06 (`jenis_konket.old_id` K-M9a + audit WAJIB_0 `absen_ijin.kategori`), G-02b sisa, sertifikasi, `dm_ak_jf`, FAQ (sanitizer + `content_stripped` ulang, K-M9c), `jenis_rwy` (seed) | MAKE-069 |
| 8 | `pengguna`: `id` legacy, `password_decode` tidak di-SELECT, md5 → `password_legacy`, `must_change_password` (role 1; role 2/6 password = NIP), NIP wajib ada di `pegawai`, tujuan wajib kosong (akun sistem dibuat sesudahnya) | MAKE-069 |
| 9 | `pegawai_hist` (`flag_update = 1`, satu per NIP id terbesar, K-M9b), `pegawai_foto`, `dm_user_lokasi_presensi` (status 1, JSON wajib terurai, K-M6) | MAKE-069 |
| 10 | Riwayat non-Tukin (16 tabel) lalu `document_attachment` — **transaksi per tabel + `--jejak`/`--lanjut`** (K-M8) | MAKE-069 |
| 11 | Snapshot `pegawai_*` lain — transaksi per tabel (K-M8); `id_riwayat_*` NOT NULL yatim → gagal | MAKE-069 |
| 12 | Layanan sisa DBV-022 §5 (`jenis_layanan`/`jenis_pa` seed, `question_category`, petugas, `pa_layanan`, notifikasi KT, IB, PMK, `esign_hist`) + **T12b master Halo Simpeg** sesudah `question_category`: `help_desk_contact` (`contact` di-trim), `support_officer` (`id_user` apa adanya, yatim/0 → dibuang + dicatat, email NULL → `''` dicatat N1 hanya untuk baris ditulis; email lain di-trim tanpa kode [V2]), `officer_category` (yatim petugas/kategori → dibuang + dicatat, PK `id` disalin bila ada) — `yatimBuang`, DBV-028 N1/N2/N4/Q9/Q10; runbook `docs/migrasi/MAKE-069-rencana.md` T12b | MAKE-069, MAKE-097 |
| 13 | **Tiket lama Halo Simpeg (F-02, MAKE-086)**: `disiplin_ticket` ← `inbox`, `disiplin_ticket_msg` ← `inbox_msg` (rename 1:1, PK tetap). Semua isi = tiket (penulis tunggal `L_support.php`); `inbox` v2 tidak ditulis (Q7-28). Sortir & eskalasi: bagian **Tiket lama (F-02)** di bawah | MAKE-086 |
| 14 | **Konten & interaksi Fase 7 (MAKE-089, DBV-032 §10)** — transaksi per tabel + `--jejak`. Isi: `news_category` (status 0→2, `allow_ap` ENUM nilai), `news` (ENUM `status`/`target` dari nilai, isi disanitasi `SanitasiBerita`, lampiran → kunci, `publish_at` R1a), `news_flag` (PK sintetis), `jenis_dibo` (cocok seed), `dibo` (`tahun` 0000→NULL, berkas → kunci), `popup` (video `type≠1` dilewati + anaknya, `tgl_*` waktu bisnis WIB), `user_popup`, `banner`, `user_banner` (PK sintetis, batch), `skl` (UNIQUE ganda → id terkecil), `faq_rate` (CR-176/DBV-035: PK komposit lewat `kunciUrut`, `rate` 1/2, NIP dinormalisasi, NIP kosong dibuang `AturanTahap2::faqRate`, NIP/artikel yatim gagal, `created_by` yatim → NULL). Kolom legacy `target`/`type`/`id_unit_satker`/`unit_satker`/`*_desc`/`news.category`/`unit_satker_target` tidak dibawa. Form digital (M2, `AturanFormDigital`): `form_digital` formBuilder → SkemaForm v2 (lolos `SkemaForm::normalisasi`; tak bisa dikonversi = ambigu), `user_form_digital` (target + turunan `filled_form_digital` yang tak ada di target, Q-089-5), `filled_form_digital` (response dibaca mentah, jawaban ke id v2, berkas → `form-digital/<id_form>/<hex32>.<ext>`, `ukuran: null`). Aturan: `AturanKonten`, `AturanFormDigital` | MAKE-089 |
| 15 | Tabel kerja SIASN Fase 6 (DBV-027 §13.3): `siasn_ref_unor` ← `REF_UNOR`, `siasn_referensi` ← 7 tabel referensi (skema `--sumber-siasn`, disalin mentah), `double_riwayat_kp`, `siasn_upload_arsip` (semua status) | B3 |

**Aturan DBV-027 §13.3 (B3).** Pesan dan laporan hanya jumlah.

- `riwayat_skp_periodik` (K-3/K-4), UNIQUE `uq_rsp_pns_periode_skp` (`id_pns`, `periode_id`, `skp_id`): per kunci
  ganda dipertahankan baris yang dibaca Tukin (`status = 1` dan `hasil_akhir IS NOT NULL`, string kosong = terisi),
  lalu id terkecil; sisanya `dibuang` `DBV-027 K-3 kunci ganda`. Status dinilai sesudah berkas keputusan. Grup yang
  memuat NIP berbeda → gagal dengan jumlah grup (DBV memutus per kasus). Kunci ber-NULL tidak dikelompokkan.
- `siasn_upload_arsip` (K-6/K-7): semua status diimpor, `id_rw`/`id_da` apa adanya. Kunci UNIQUE `uq_sua_rw_da`
  ganda → satu per kunci, prioritas `status = 1` lalu id terbesar (`DBV-027 K-6 kunci ganda`). `id_da` NULL → gagal.
  Kolom respons BKN (`resp_*`) dan `error_msg` disalin mentah; `arsip_path`/`arsip_name` ikut `stripslashes` agar sama
  dengan `document_attachment.path` hasil impor (DBV-029).
  `status = 3` → `2` dengan `error_msg` "Terhenti saat cutover — periksa di SIASN sebelum mengantre ulang"
  (`DBV-027 K-7 status 3→2`). `id_da`/`id_rw` tanpa baris di `document_attachment` / `riwayat_mutasi_jabatan`
  (`Rw Jabatan`) / `riwayat_diklat` (`Rw Sertifikasi`) → INFO; bila tabel induknya masih kosong, kodenya menyebut
  "belum diimpor (kosong)", artinya tier SIASN (T15) dijalankan sebelum riwayat dan lampiran (MAKE-069) diimpor.
- `double_riwayat_kp` (K-8): apa adanya; NIP tanpa `pegawai` → gagal (rujukan yatim).
- Tidak diimpor: `siasn_status_pegawai` (dibangun job data-utama, K-5), `siasn_simpeg.dsp`, `firebase_token`/`fb_token`
  (PRD Fase 6 AC-01.2).
- **Urutan:** tier SIASN (T15, selalu terakhir) dijalankan sesudah `document_attachment` dan tabel riwayat sumber diimpor dengan PK tetap (MAKE-069).
  Tiket lama (F-02) = T13 (MAKE-086). T12b Halo Simpeg (DBV-028, MAKE-097) ada di tier 12; tier Fase 7 lain disisipkan sebelum tier SIASN.

**Berkas & JSON tier 14 (MAKE-089, Q-089-1/4).**
- Kolom berkas diisi kunci DETERMINISTIK `<jenis>/<hex32>.<ext>`, dengan
  `hex32 = sha256("MAKE-089|<tabel>|<kolom>|<id>|<path legacy>")[0..32]` dan ekstensi dari daftar putih Jalur A. Formatnya
  sama dengan buatan aplikasi.
- Berkasnya disalin terpisah oleh `impor:berkas-konten` (M3, `BerkasKonten`):
  `php spark impor:berkas-konten --sumber=<skema> --dasar=<folder salinan aplikasi legacy> [--keputusan=<berkas.json>] [--dry-run]`.
  - Baca-saja terhadap sumber; kunci dihitung ulang dengan fungsi tier 14 (`AturanKonten::kunciBerkas`,
    `AturanFormDigital::berkasJawaban`), jadi sama persis dengan isi kolom hasil impor.
  - Tujuan = `Config\Konten::akarPenyimpanan`. Asal = `--dasar` lewat `LocalStorageAdapter` (realpath wajib di dalam akar).
  - Status per jenis: `disalin`, `sudah_ada` (isi sama, idempoten), `beda` (isi lain, TIDAK ditimpa), `hilang`,
    `tidak_sah` (traversal/ekstensi/form tak terkonversi), `dilewati` (popup video, `"__buang"`). Layar hanya jumlah.
- AMBIGU (pola F-02) diputus per id lewat bagian `baris` `<tabel>.f7` = `"__buang"` (satu-satunya nilai). Tanpa
  putusan → gagal dengan jumlah per kode, juga saat dry-run. AMBIGU mencakup:
  - path tidak sah (traversal, absolut, backslash);
  - ekstensi di luar daftar putih;
  - JSON target ber-`addslashes` yang tetap tidak valid sesudah `stripslashes`.

**Tiket lama (F-02, MAKE-086; PRD Fase 7 v2.0 §5.2, Q7-28; `AturanTiketLama`).** Kriteria dari KODE legacy (bukan data):
bentuk tiket sah = pola `insert_inbox`/`set_param_conversation` (`L_support.php:937-1095,1505-1597`). `praPindai`
mengklasifikasi seluruh baris (juga saat dry-run):

| Kelas | Syarat | Hasil |
|---|---|---|
| T-OK / M-OK | Tiket: `sender > 0`, subjek & NIP terisi, punya ≥ 1 pesan. Pesan: induk ada, `msg_sender > 0`, isi terisi | diimpor |
| T-NORM / M-NORM | Seperti OK, tetapi flag di luar CHECK (`status` 0/1, `allow_reply` 0/1, `is_read`/`is_read_off` 1/2, `notify_pic` 0/1/2; pesan `show_notif`/`is_read` 0/1) | bagian `status` berkas keputusan (aturan #7); tanpa pemetaan → gagal |
| A-ESK | Tiket pengirim ≤ 0 / subjek kosong / NIP kosong / tanpa pesan | **eskalasi per id** |
| M-ESK | Pesan tanpa induk (`id_inbox` NULL atau induk tidak ada) / pengirim ≤ 0 / isi kosong | **eskalasi per id**; tanpa induk hanya boleh `__buang` |
| M-IKUT | Pesan yang induknya diputus `__buang` | dibuang otomatis |

- Eskalasi tidak ditebak. Putusan Horii/DBV per id ada di bagian `baris` berkas keputusan:
  `"disiplin_ticket.f02": {"<id_inbox>": "impor"|"__buang"}`, `"disiplin_ticket_msg.f02": {"<id_inbox_msg>": …}`.
  Ambigu yang belum diputuskan → gagal dengan jumlah per kode, tidak ada yang ditulis.
- `php spark impor:sortir-inbox --sumber=<skema> --keluaran=<berkas.json> [--keputusan=…]` (baca-saja, tanpa DB tujuan)
  menulis manifest: jumlah per kelas + daftar eskalasi `id → kode`. Isinya hanya id dan kode, tanpa subjek, pesan,
  NIP, atau nama; simpan di folder kerja di luar repo.
- Rekonsiliasi per tabel (`sumber = ditulis + dilewati + dibuang`) = DoD "total sebelum = sesudah".
- INFO sesudah impor (`pascaImpor`): pengirim tanpa akun v2, NIP tanpa `pegawai` (disalin; tanpa FK, DQ-4/DQ-6).
- `id_question_category` yatim → gagal: FK legacy `SET NULL` tidak menyisakan yatim, jadi yatim = T12 belum dijalankan.
- Eksekusi data nyata hanya saat cutover (runbook, izin Horii). Fase 7 = dry-run atas fixture sintetis
  (`tests/Impor/ImporLegacyTiketLamaTest.php`).
- Review WS-2 (DB Validator, SETUJU tanpa blok) — tindak lanjut non-blok:
  - **N1:** keputusan untuk id yang tidak ambigu / tidak ada di snapshot dilaporkan sebagai `keputusan_tak_terpakai`
    di manifest dan INFO `F-02 INFO keputusan tiket/pesan tak terpakai` di laporan impor.
  - **N2:** tiket yang SEMUA pesannya diputus `__buang` dinilai ulang menjadi A-ESK "tanpa pesan" (eskalasi).
  - **N3:** manifest menghitung kelas T-NORM/M-NORM dan `di_luar_domain` per `<tabel>.<kolom>` → nilai → jumlah, agar
    bagian `status` berkas keputusan bisa disiapkan sejak dry-run.
  - **N4:** `stripslashes` bawaan berlaku untuk semua kolom teks tiket/pesan (bukan hanya `msg`), diterima apa adanya
    (R8-5, DBV-011 §2.2 #3).
  - **N5:** di salinan legacy `closed_by` selalu NULL (penulis `close_inbox` tidak mengisinya); catatan untuk Fase 8.
  - **N6:** INFO `F-02 INFO kategori NULL` = jumlah tiket berkategori NULL (kategori dihapus, FK legacy SET NULL).

**Transaksi per tabel (DBV-029 K-M8, `DaftarTabel::TIER_PER_TABEL`).** Seluruh tier dipra-cek dulu; tiap tabel satu
transaksi, counter dan INFO sesudah commit tabel itu, lalu dicatat di `--jejak=<berkas>` (folder kerja, satu per DB
tujuan; wajib kecuali dry-run). Gagal di tengah: tabel selesai tetap ter-commit, pesan menyebut jumlah selesai/gagal/belum.
`--tier N --lanjut` melewati tabel yang tercatat dan jumlah/PK maks/keputusan tujuannya masih sama; tabel tidak cocok →
gagal tanpa menghapus apa pun. Mengulang tabel yang sudah selesai = pulihkan cadangan DB sebelum tier (bukan TRUNCATE).

Sesudah setiap tier di-commit, counter AUTO_INCREMENT tujuan disamakan dengan sumber bila lebih kecil (DBV-011 §2.7;
tidak pernah diturunkan). PK TINYINT dengan counter ≥ 128 tidak disalin dan dicatat `PERIKSA`. Langkah ini DDL, jadi
berjalan di luar transaksi tier. Bila galat terjadi di langkah ini, data tier tetap ada; ulangi dengan `--tier`
berikutnya setelah counter dibereskan manual.

## Keputusan DBV

Dijawab DB Validator di komentar PR #32 (30-10-2026, diverifikasi di MariaDB 10.4). Isi keputusan berupa kode/nilai
masuk ke berkas keputusan lokal (contoh: `docs/up1/keputusan-impor.contoh.json`); keputusan berupa aturan sudah
diterapkan di `DaftarTabel`.

| No | Butir | Bawaan alat sekarang | Yang diminta dari DBV | Keputusan DBV (30-10-2026) |
|---|---|---|---|---|
| GAP-2 | Jam server legacy untuk kolom DATETIME (DBV-011 §3.6 #3) | Tanpa bawaan: `--zona-sumber=WIB\|UTC` wajib diisi | Konfirmasi WIB atau UTC sebelum UP-1 dijalankan | WIB, tetapi **dibuktikan dulu** di salinan (baca-saja): `SELECT NOW(), UTC_TIMESTAMP(), @@system_time_zone, @@global.time_zone;` lalu bandingkan `NOW()` dengan jam dinding WIB. `NOW()` = WIB → `--zona-sumber=WIB`; = UTC → `UTC`. Dicatat di lembar hasil bagian 1 (runbook langkah 12). Salah arah = semua stempel bergeser 14 jam |
| GAP-4 | `dm_user_lokasi_presensi` / `user_lokasi_presensi` (Mapping "tidak dimigrasi" vs G-03 §6.2 #6) | Tidak diimpor; tidak dibaca jalur Tukin | Keputusan untuk cutover (di luar UP-1) | Tidak diimpor untuk UP-1 (tidak dibaca jalur Tukin). Keputusan cutover ditunda sampai jelas siapa yang membacanya; bila dipakai, jadikan tier baru, jangan ditempel ke tier 5 |
| GAP-6 | Isi berkas keputusan: status/nilai di luar domain (`status`, `<tabel>.<kolom>` ber-CHECK, mis. `absen_ijin` `H`/angka lama, `pegawai.jenis_kelamin`), `hari_libur.id_jenis_libur` NULL, pengganti tanggal nol di kolom NOT NULL (R3) | Gagal-cepat bila belum dipetakan | Pemetaan per nilai dari hasil audit salinan (log 2.8) | Mekanisme disetujui dengan 4 syarat: (1) tidak ada pemetaan yang diisi coder; semuanya dari audit skema salinan dan dicatat di lembar hasil bagian 3; (2) status NULL/di luar domain dipetakan ke nilai yang mereproduksi perilaku legacy (kueri legacy menyaring `status = 1` → NULL → 2); `{"null": 1}` di berkas contoh hanya contoh; (3) pengganti tanggal nol di kolom NOT NULL = sentinel `2000-01-01 00:00:00`; (4) `absen_ijin.status` `H`/angka lama dipetakan hanya setelah jumlah per nilai dihitung dari salinan, dan pemetaan ke `V` disertai alasan dari kode legacy |
| GAP-8 | `stripslashes` untuk tabel T2–T6 (DBV-011 §2.2 #3 baru mendaftar master) | `stripslashes` PHP pada semua kolom teks di bawah (form legacy `addslashes` [K]); NIP dan kode tidak terpengaruh | Daftar kolom yang disimpan MENTAH (`tanpaStripslashes`). Kandidat kuat: `riwayat_skp_periodik` dan `bkn_periode_ekinper`, karena terisi dari sinkron BKN, bukan dari form | Bawaan diterima. Seluruh kolom `bkn_periode_ekinper` dan `riwayat_skp_periodik` masuk `tanpaStripslashes` (`['*']`, terisi dari sinkron BKN). Konsekuensinya dicek lewat butir T-05 runbook; bila nilai ber-backslash dipakai rekap, lapor ke DBV sebelum perbandingan |
| GAP-9 | Kolom DATETIME berisi waktu kejadian (`waktuBisnis`, tidak dikonversi R1a) | `absen_ijin.date_start`, `absen_ijin.date_end` (diterima reviewer CR 29-10-2026) | Konfirmasi daftar, termasuk apakah `riwayat_skp_periodik.waktu_dinilai` stempel (dikonversi) atau waktu bisnis | Daftar `absen_ijin.date_start/date_end` benar. `riwayat_skp_periodik.waktu_dinilai` juga `waktuBisnis` (nilai dari BKN, belum dipakai kode v2); bila kelak dipakai sebagai stempel, konversi sekali lewat migration |
| GAP-10 | Kolom domain/status yang tidak punya CHECK v2 | `bkn_periode_ekinper.status`, `detail_anak`, `pegawai_sisa_cuti`, `riwayat_tb_perpan`, snapshot: disalin apa adanya | Konfirmasi tidak perlu normalisasi | Tidak perlu normalisasi; disalin apa adanya. Syarat: bagian WAJIB_0 audit DBV-022/023 dijalankan sesudah impor (runbook langkah 16) dan nilai aneh dicatat sebagai kelompok (b) |
| GAP-11 | Pembanding seed (GAP-3) memakai id + nama, tanpa beda huruf besar/kecil | `jenis_cuti`, sentinel `provinsi` 99 / `kabupaten_kota` 9999 | Konfirmasi aturan; bila nama legacy berbeda dengan seed, pilih mana yang dipakai | Disetujui. Bila nama legacy berbeda dari seed, nama seed v2 yang dipakai dan selisihnya dicatat di lembar hasil, lewat bagian `nilai` berkas keputusan (mis. `"jenis_cuti.nama_jenis_cuti": {"Cuti Besar Lama": "Cuti Besar"}`; pemetaan nilai berjalan sebelum pembanding seed). Seed migration tidak diubah |

Kolom teks T2–T6 yang terkena `stripslashes` bawaan (GAP-8; NIP dan kode di-trim, tidak diubah). Dua baris
`bkn_periode_ekinper` dan `riwayat_skp_periodik` di bawah dicatat sebagai riwayat jawaban: sejak keputusan DBV kedua
tabel itu disalin mentah (`tanpaStripslashes: ['*']`).

| Tabel | Kolom |
|---|---|
| `pegawai` | `id_provinsi_lahir`, `id_kabupaten_kota_lahir`, `nip_lama`, `nama`, `glr_awal`, `glr_akhir`, `provinsi_lahir`, `provinsi_lahir_lain`, `kabupaten_kota_lahir`, `kabupaten_kota_lahir_lain`, `agama`, `npwp`, `nik`, `bpjs_kes`, `bpjs_ket`, `no_taspen`, `no_hp`, `jenis_kerabat`, `no_telp_kerabat`, `jenis_pegawai`, `jenis_status`, `foto`, `keterangan`, `id_pns_siasn` |
| `riwayat_mutasi_jabatan` | `no_sk`, `gol_pppk`, `nama_instansi`, `group_jabatan`, `sub_group_jabatan`, `unit`, `satker`, `atasan_es_1`, `atasan_es_2`, `atasan_es_3`, `atasan_es_3_koord`, `atasan_es_4`, `atasan_es_4_koord`, `jabatan`, `jabatan_koord`, `jabatan_lain`, `rumpun_jabatan`, `subrumpun_jabatan`, `no_induk_jft`, `ser_dosen`, `f_spmt`, `f_bapel`, `keterangan`, `id_rw_siasn`, `siasn_error`, `reason_note` |
| `riwayat_kp` | `no_sk`, `no_pertek_bkn`, `jenis_kp`, `gol`, `ruang`, `gol_ruang`, `pangkat`, `keterangan`, `id_rw_siasn`, `siasn_error`, `reason_note` |
| `pegawai_mutasi_jabatan` | `no_sk`, `gol_pppk`, `nama_instansi`, `group_jabatan`, `sub_group_jabatan`, `unit`, `satker`, `atasan_es_1`, `atasan_es_2`, `atasan_es_3`, `atasan_es_3_koord`, `atasan_es_4`, `atasan_es_4_koord`, `jabatan`, `jabatan_koord`, `jabatan_lain`, `rumpun_jabatan`, `subrumpun_jabatan`, `no_induk_jft`, `ser_dosen`, `f_spmt`, `f_bapel`, `keterangan`, `id_rw_siasn` |
| `pegawai_kp` | `no_sk`, `no_pertek_bkn`, `jenis_kp`, `gol`, `ruang`, `gol_ruang`, `pangkat`, `keterangan`, `id_rw_siasn` |
| `pegawai_plt` | `keterangan`, `lampiran` |
| `pegawai_plh` | `keterangan`, `lampiran` |
| `absen_ijin` | `jenis_konket`, `alasan`, `file_bukti`, `file_bukti_2`, `file_bukti_3`, `file_bukti_4`, `file_bukti_5`, `status`, `reason_note` |
| `riwayat_keluarga` | `kota_perkawinan`, `nama_pasangan`, `keterangan`, `reason_note` |
| `detail_anak` | `nama`, `tempat_lahir`, `keterangan` |
| `bkn_periode_ekinper` | `id`, `nama`, `bulan`, `periode_awal`, `periode_akhir`, `batas_pengisian`, `jenis_periode` |
| `riwayat_skp_periodik` | `id_pns`, `periode_id`, `skp_id`, `skp_penilaian_id`, `nama`, `skp_unor_id`, `skp_unor`, `skp_unor_induk`, `skp_jabatan`, `hasil_kerja`, `perilaku_kerja`, `hasil_akhir`, `pegawai_atasan_id`, `pegawai_atasan_nip`, `pegawai_atasan_nama`, `pegawai_atasan_unor_id`, `pegawai_atasan_unor`, `pegawai_atasan_jabatan`, `pegawai_atasan_golru`, `pegawai_penilai_id`, `golru`, `f_arsip_1`, `f_arsip_2` |
| `riwayat_cuti` | `nama`, `pangkat`, `gol_ruang`, `jabatan`, `satker`, `nama_jenis_cuti`, `satuan_lama_cuti`, `no_telp_saat_cuti`, `alamat_saat_cuti`, `file_bukti`, `keterangan`, `nip_atasan_langsung`, `nama_atasan_langsung`, `jabatan_atasan_langsung`, `reason_note_al`, `nip_yang_menyetujui`, `nama_yang_menyetujui`, `jabatan_yang_menyetujui`, `reason_note_pyb`, `file_sc_unsign`, `file_sc_signed_bef`, `file_surat_cuti`, `keterangan_petugas_approval`, `ketua_tim`, `reason_note` |
| `riwayat_tb` | `nama`, `gol_ruang`, `pangkat`, `jabatan`, `unit`, `satker`, `pendidikan_dasar_singkat`, `jenjang_pendidikan_singkat`, `institusi_pendidikan`, `jurusan_pendidikan`, `lokasi_pendidikan`, `lembaga_yang_mendanai`, `up`, `tembusan`, `file_sp`, `file_1`, `file_2`, `file_3`, `keterangan`, `rs_admin_upt`, `sp_admin_deputi`, `rs_admin_deputi`, `ds_tb`, `no_ds_tb`, `perihal_ds_tb`, `no_sk`, `file_surat_tb`, `reason_note` |
| `riwayat_tb_perpan` | `file_sperpan` |

## Akun dan berkas lampiran (MAKE-069)

Urutan sesudah impor tier (operator; tanpa alamat atau kredensial di repo):

1. `php spark integrasi:siapkan-akun-sistem` — akun sistem integrasi dibuat SESUDAH T8 `pengguna` (Z-1).
2. Bila perlu: `php spark akun:bootstrap-admin --username=<u> --nama=<n> --konfirmasi=<db>` di terminal interaktif.
   Password acak tampil sekali, tidak masuk log/berkas/audit; akun wajib ganti password saat login pertama. Admin
   legacy hasil impor tetap bisa login dengan password lamanya (lalu wajib ganti, K-M2).
3. `php spark impor:lampiran-cuti --konfirmasi=<db> --dry-run`, lalu tanpa `--dry-run` (CR-180b, DBV-036) — surat cuti
   legacy dipetakan ke `document_attachment`: kode 45 bila `file_sc_signed_bef` + `file_surat_cuti` terisi
   (`SuratCutiService::tteLegacy`), kode 44 bila hanya `file_surat_cuti`, `file_bukti` → kode 43. Path disimpan apa
   adanya dan divalidasi dengan normalisasi yang sama dengan manifest (`PathLegacy` + dua regex ADR-038). Fail-closed:
   path tidak sah / di luar pola / > 200 karakter (A5), NIP di path ≠ baris (A6), ekstensi (A7), satu path untuk >1 cuti
   (A8), lampiran kode sama sudah ada dengan isi berbeda (A10), NIP tidak ada di `pegawai` (A11) atau beda byte (A12), atau
   `file_sc_signed_bef` tanpa `file_surat_cuti` (A4) → keluar 1 dengan jumlah per kategori, **0 baris ditulis**. Satu
   transaksi (gagal di tengah → rollback, 0 baris); jalan paralel ditolak kunci `GET_LOCK`; jalan ulang melewati baris yang sudah ada (A9). Keluaran per status: `sumber = kode45 + kode44 +
   tanpa_surat(A1) + galat`, plus pemeriksaan silang kode 45 (tanpa `_signed.pdf`, tanpa `esign_hist` status 1) yang
   hanya dilaporkan. `created_at` = `riwayat_cuti.updated_at` yang sudah UTC hasil impor (R1a), tanpa konversi ulang.
   Tanpa token `surat_cuti_token` (Q7). Tanpa NIP/path/nama berkas di layar.
4. `php spark lampiran:manifest --keluaran=<KERJA>/manifest.json --konfirmasi=<db>` — path unik dari kolom berkas
   (`ManifestLampiran::KOLOM`, termasuk `disiplin_ticket_msg.attachments` lampiran tiket lama sejak MAKE-097 T-8) sesudah impor (sudah `stripslashes`), dinormalisasi seperti `fixArsipPath`
   (`PathLegacy`); path tidak sah hanya dihitung. Manifest berisi nama berkas nyata: folder kerja di luar repo dan di
   luar folder sinkron cloud.
   Rujukan `document_attachment` kode 43/44/45 diberi label `document_attachment.path#<kode>` (DBV-036 Q12).
5. **Salin massal = rsync oleh tim server** (DBV-036 Q9, memperbarui K-M4): seluruh subtree `arsip/` dan
   `assets/upload/` (Q10), tanpa `--delete`, tanpa mengikuti symlink, struktur relatif sama, bertahap S0–S3 (runbook
   `docs/migrasi/MAKE-069-rencana.md` §4a). `lampiran:tarik` cukup untuk sisa/delta kecil:
   `php spark lampiran:tarik --manifest=<KERJA>/manifest.json [--sumber=arsip|aplikasi]` dengan alamat dasar diisi
   operator lewat `--dasar-arsip`/`--dasar-aplikasi` atau env `LAMPIRAN_DASAR_ARSIP`/`LAMPIRAN_DASAR_APLIKASI` (K-M4
   opsi 1). Berurutan dengan `--jeda-ms` (bawaan 200), TLS verify, redirect tidak diikuti, retry terbatas 5xx/timeout,
   404 dicatat. Respons halaman login dihitung `butuh_login`; alat berhenti di `--ambang-login`. Bisa diulang untuk
   delta saat freeze (checksum sama → dilewati). Agen/coder TIDAK menjalankan langkah ini ke server mana pun.
6. `php spark lampiran:periksa --manifest=<KERJA>/manifest.json --ambang-hilang=45:0.5 [--sha256-sumber=<KERJA>/sha256-sumber.txt]`
   — jumlah ada/hilang/beda checksum dan `persen_hilang` = (hilang + beda_checksum) / (ada + hilang + beda_checksum) per
   kolom (lampiran cuti per kode). `--sha256-sumber` = daftar format `sha256sum` (path relatif dari akar yang berisi
   `arsip/` dan `assets/upload/`) dari tim server di sumber, untuk path yang belum punya sha256 di manifest (salinan
   rsync); jumlah path yang tercakup dicetak, 0 = peringatan (akar daftar salah). **Kode keluar:** 0 = semua ada dan
   cocok; 1 = ada yang hilang/beda tetapi di bawah ambang (bukan keputusan berhenti); **2 = ambang DBV-036 Q12
   terlewati** (`document_attachment.path#45` > 0,5 %, dibandingkan tepat tanpa pembulatan) **atau label
   `document_attachment.path#45` tidak ada di manifest** (ambang tidak dapat dibuktikan, mis. `impor:lampiran-cuti`
   belum dijalankan) → **cutover berhenti**;
   7 = opsi salah. Sampel §5 DBV-036 yang gagal juga menghentikan cutover.
7. **URL QR surat cuti lama** (DBV-036 Q11, QA-31): host arsip lama diarahkan dengan **redirect 301** ke
   `<ALAMAT_V2>/berkas/arsip/…` (dua regex ADR-038 yang sama); server arsip lama tetap hidup **baca-saja** sebagai
   rollback. Uji positif/negatif sesudah pengalihan: DBV-036 §6 (hasil dicatat di `README-deploy.md` §1l tanpa host).

Storage v2 (`LocalStorageAdapter`) membaca path legacy apa adanya (K-M3 opsi A); tulis berkas baru tetap memakai aturan
segmen ketat.

## Di luar cakupan

- `penyesuaian_tukin` diisi lewat CRUD (DBV-024 §5).
- `pengguna`/`token` tidak diimpor. Untuk UP-1, DBA membuat satu akun uji role 1 lewat INSERT manual dengan hash
  `PASSWORD_ARGON2ID` (GAP-5b opsi (c); langkahnya di `docs/up1/Runbook_UP-1.md` langkah 15).
- **GAP cutover (bukan MAKE-056):** jalur pembuatan akun admin awal (bootstrap) belum ada. Pertanyaan ini untuk
  Horii/DBV.
- GAP cutover `dm_user_lokasi_presensi` (GAP-4) tidak dibaca jalur Tukin. Keputusannya diserahkan ke DBV saat cutover.
- Tabel non-Tukin (riwayat lain, `document_attachment`, `pengguna`, Halo Simpeg) dan pemindahan berkas: paket MAKE-069
  (rencana: `docs/migrasi/MAKE-069-rencana.md` di branch `docs/make-069-rencana`).

## Test

- `tests/unit/Impor/AturanImporTest.php`: aturan murni (transformasi, keputusan, penjaga).
- `tests/unit/Impor/UrutanTierTest.php`: tier SIASN selalu `TIER_MAKS` dan sesudah tabel induk rujukannya.
- `tests/Impor/ImporLegacyTier14Test.php` (MAKE-089): skema legacy D1 tiruan, ENUM/status/video/waktu bisnis/kunci berkas/PK sintetis ganda di batas batch/keputusan `<tabel>.f7`.
- `tests/Impor/ImporLegacyTier14FormTest.php`, `tests/unit/Impor/AturanFormDigitalTest.php` (MAKE-089 M2): konversi skema/jawaban, turunan filled, anak ikut induk.
- `tests/Impor/BerkasKontenTest.php` (MAKE-089 M3): salin idempoten, kunci = tier 14, isi beda tidak ditimpa, traversal ditolak, sumber tidak berubah.
- `tests/Impor/ImporLegacyMasterHaloTest.php` (T12b MAKE-097): `id_user` apa adanya, yatim dibuang per tabel, N1/N2/N4, Q9/Q10, Q2.
- `tests/database/Lampiran/PemetaLampiranCutiTest.php` (CR-180b, DBV-036): kode 45/44/43, A1 per status, A4–A8/A10/A11 fail-closed tanpa data pribadi, idempoten, `--dry-run`, label manifest per kode, `--konfirmasi`, A12; `PemetaLampiranCutiTransaksiTest` (`db-isolasi-penuh`): rollback saat gagal di tengah penulisan, kunci jalan paralel; `tests/Layanan/Esign/LampiranCutiLegacyJalurBacaTest.php`: `tte()`/`pdfTte()`/`adaTte`/pagar TTE/URL Arsip atas berkas legacy; `tests/unit/Lampiran/PemeriksaLampiranSha256Test.php`: `--sha256-sumber`, cakupan, persen hilang, `--ambang-hilang` dan kode keluar.
- `tests/Impor/ImporLegacyTiketLamaTest.php` (F-02): kelas sortir, eskalasi wajib diputus, manifest seimbang, `inbox` v2 = 0, command `impor:sortir-inbox`.
- `tests/Impor/ImporLegacyTier1Test.php`, `ImporLegacyTier23Test.php`, `ImporLegacyTier456Test.php`,
  `ImporLegacySiasnTest.php` (B3: kunci ganda SKP, tier SIASN, skema `--sumber-siasn` huruf besar),
  `ImporLegacyGagalDbTest.php` (galat DB dengan `DBDebug` false/true; `db-isolasi-penuh`), di atas
  `Tests\Support\Impor\ImporLegacyTestCase`: skema sumber sintetis `<db_test>_lgc` dibuat dari struktur v2
  (`CREATE TABLE … LIKE`) lalu diubah seperti legacy (kolom dibuang, tipe diubah, CHECK dilepas). Skema itu selalu
  di-DROP di tearDown, juga saat test gagal, dan saat setUp gagal di tengah jalan.
