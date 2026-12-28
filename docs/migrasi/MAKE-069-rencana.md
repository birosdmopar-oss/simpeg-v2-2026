# MAKE-069 — Rencana impor cutover tahap 2

**Status:** DIKERJAKAN (branch `make-069/impor-tahap2`, review CR tuntas): T7–T12, akun, bootstrap admin, berkas lampiran.
T12b Halo Simpeg di kode sejak MAKE-097 (disisipkan di tier 12, sesudah DBV-028 di `main` `a5cb7300`); tiket lama = T13 (MAKE-086).
**Keputusan:** Horii 03-11-2026 (K-M1, K-M2, K-M3 opsi A, K-M4 opsi 1, K-M12, impor cutover opsi (b)); DBV 03-11-2026 (Z-1); reviewer CR
03-11-2026 (K-M5, K-M11); DBV-029 (K-M6..K-M10, `backend/docs/db-review/DBV-029-impor-cutover-tahap2.md`, branch
`docs/dbv-029-impor-tahap2`, ikut kode).
**Mesin:** sama dengan MAKE-056 (`backend/app/Libraries/Impor/`, command `impor:legacy`): irisan kolom [K], R1a WIB→UTC,
`stripslashes` bawaan, berkas keputusan, pra-cek UNIQUE, counter AUTO_INCREMENT, satu transaksi per tier, laporan hanya
jumlah (tanpa NIP/nilai). T10/T11 memakai transaksi per tabel (K-M8, Bagian 2). Dokumen ini hanya menambah tier dan aturan; aturan umum ada di `backend/app/Libraries/Impor/README.md`.

## 1. Cakupan

MAKE-056 memegang tabel jalur Tukin (Tier 1–6). MAKE-069 memegang semua tabel v2 lain yang berisi data legacy, akun
`pengguna`, bootstrap admin awal, dan pemindahan berkas lampiran. Tabel kerja SIASN (paket B3, DBV-027) menjadi tier
**terakhir** karena `siasn_upload_arsip` merujuk riwayat dan `document_attachment` (syarat K-6 DBV-027).

Tier dinomori lanjutan MAKE-056. **Nomor di kode saat ini:** T7–T12 seperti tabel di bawah; tiket lama = **T13**
(MAKE-086 F-02); konten & interaksi Fase 7 = **T14** (MAKE-089); tier SIASN = **T15** (`DaftarTabel::TIER_MAKS`, selalu terakhir — dikunci `UrutanTierTest`). T12b
disisipkan di tier 12 sesudah `question_category` (MAKE-097), sehingga nomor tier lain tidak bergeser. Label "T13" di dokumen DBV-029 =
tiket lama (penomoran rencana), bukan tier SIASN di kode.

| Tier | Isi | Tabel |
|---|---|---|
| T7 | Master sisa | `kecamatan`, `kelurahan`, `kantor`, `bidang_kursem`, `instansi_kursem`, `bidang_pendidikan`, `jurusan_pendidikan`, `diklat`, `jenis_hukdis`, `tingkat_hukdis`, `jenis_konket`, `tanda_jasa`, `subrumpun_jabatan`, `jabatan_akademik`, `peta_jabatan`, `rumpun_sertifikasi`, `lembaga_sertifikasi`, `dm_ak_jf`, `faq_topic` → `faq_sub_topic` → `faq_article` → `faq_related_article`, `jenis_rwy` (seed) |
| T8 | Akun | `pengguna` |
| T9 | Pegawai lanjutan | `pegawai_hist` (pending saja), `pegawai_foto`, `dm_user_lokasi_presensi` (sesudah `lokasi_presensi` T5) |
| T10 | Riwayat non-Tukin | `riwayat_kgb`, `riwayat_pendidikan`, `riwayat_diklat`, `riwayat_seminar`, `riwayat_skp`, `riwayat_lckh`, `riwayat_hukdis`, `riwayat_ak`, `riwayat_ak_siasn`, `konv_ak`, `ignore_konv_ak`, `riwayat_alamat`, `riwayat_karpeg`, `riwayat_kariskarsu`, `riwayat_tanda_jasa`, `riwayat_organisasi`, lalu `document_attachment` paling akhir |
| T11 | Snapshot | `pegawai_cpns`, `pegawai_pns`, `pegawai_kgb`, `pegawai_pendidikan`, `pegawai_diklat`, `pegawai_hukdis`, `pegawai_ak`, `pegawai_ak_siasn`, `pegawai_keluarga`, `pegawai_alamat`, `pegawai_alamat_kantor`, `pegawai_tanda_jasa`, `pegawai_mutasi_jabatan` |
| T12 | Layanan sisa (DBV-022 §5) | `jenis_layanan`, `jenis_pa`, `question_category` → `petugas_layanan`, `pa_layanan` → `riwayat_cuti_notif_kt`, `riwayat_ib`, `riwayat_pmk_req` → `riwayat_pmk` → `esign_hist` |
| T12b | Halo Simpeg master (DBV-028, MAKE-097) — di kode sebagai bagian akhir tier 12 | `help_desk_contact`, `support_officer`, `officer_category` |
| T13 | Tiket lama (sortir Fase 7 F-02, MAKE-086) | `disiplin_ticket` ← legacy `inbox`, `disiplin_ticket_msg` ← legacy `inbox_msg` |
| T14 | Konten & interaksi Fase 7 (MAKE-089, DBV-032 §10) | `news_category`, `news`, `news_flag`, `jenis_dibo`, `dibo`, `popup`, `user_popup`, `banner`, `user_banner`, `skl` (+ form digital M2), `faq_rate` (CR-176, DBV-035) |
| T15 (terakhir) | SIASN (B3) | `siasn_ref_unor`, `siasn_referensi`, `siasn_upload_arsip`, `double_riwayat_kp` |

**Dibuat kosong (tidak ada tier):** `token`, `login_attempts`, `forgot_attempts` (A-01); `audit_logs`, `queue_jobs`,
`queue_jobs_failed` (tabel v2); `inbox`/`inbox_msg` v2 (DBV-022 §3.4); `firebase_token` (PRD Fase 6 AC-01.2);
`integrasi_log`, `siasn_status_pegawai` (dibangun job, DBV-027); `penyesuaian_tukin` (CRUD, DBV-024); `gaji_pegawai`,
`gaji_pegawai_qr_history` (histori produksi tidak ada, ISSUE-049; dicek ulang DEPLOY-002.1, bila ada data ikut DBV-023 §7.1).

**Tidak dimigrasi:** `layanan`, `layanan_pegawai`, `riwayat_layanan` (K-M7, DBV-029): registry `layanan_pegawai` menjadi
`TidakDiimpor`; DBA melaporkan jumlah baris status 0/3 sebelum cutover. Selain itu daftar di `docs/migrasi/Mapping_Migrasi_Tidak_Dimigrasi.md` (arsip `d_*`, cadangan bertanggal,
`simapi_*`, antrean push, `fb_token`, `pengguna_2021..2024`, dst.). `support_officer`, `officer_category`,
`help_desk_contact` **tidak lagi** di daftar itu: diimpor (PRD Fase 8 F8-21, Q8-13); daftar diperbarui bersama kode,
termasuk ketiga tabel `layanan*` (K-M7).

**Aturan umum T7–T13 (K-M10, DBV-029):** daftar `waktuBisnis` dan `tanpaStripslashes` **kosong** — semua kolom DATETIME
dikonversi R1a dan semua kolom teks ikut `stripslashes` bawaan. Kolom `siasn_lu` wajib R1a. `pengguna.last_login_at` dan
`password_changed_at` → NULL.

## 2. Aturan per tier

### T7 master sisa
- ID legacy disalin apa adanya (G-04/05 P12, G-06 B8, G-07/08 F10, DBV-020). ID yang di-hard-code aturan v2 wajib ada:
  `bidang_pendidikan` 98, `jurusan_pendidikan` 1185, `jenis_konket` 2/4/5/6, `tanda_jasa` 26/27/28 (B-01/B-02 §6 #10).
- Kolom `order` [V2] diisi urut nama per lingkup: wilayah (G-01 #4), `bidang_kursem`/`instansi_kursem`, `bidang_pendidikan`/
  `jurusan_pendidikan` (G-04/05 P8); `faq_article.order` = urut `title` per sub topik (G-10 D4).
- FAQ (K-M9c): `faq_article.content` → `stripslashes` → `HtmlSanitizer` → `content_stripped` dihitung ulang (G-10 :210);
  jumlah artikel yang diubah sanitizer dilaporkan.
- `old_id` (K-M9a): hanya ada di `jenis_konket`. Angka sah dan unik → INT; selain itu impor gagal sampai diputus lewat
  berkas keputusan. Audit WAJIB_0 sesudah T7 untuk `absen_ijin.kategori`.
- `tingkat_hukdis` yatim (legacy menghapus keras) diaudit.
- `jenis_rwy`: seed migration, `bolehSeed` (id + nama sama). Kode lampiran legacy di luar seed → gagal.

### T8 `pengguna`
- `id_pengguna` = `pengguna.id` legacy, disalin apa adanya (DBV-010 §9.4, A-01 #10). Kolom: `id_pegawai` → `nip` (NULL
  untuk akun role 1/3/4/5/8, K2), `username`, `name`, `email`, `UserLevel` → `user_level`, `id_unit`, `id_satker`,
  `status`, `created_at` (R1a), `expired_at` (R1a); `last_login_at` dan `password_changed_at` NULL (K-M10).
- `password` legacy (`md5`) → `password_legacy`; `password` v2 NULL (lazy rehash Argon2id saat login pertama,
  `PasswordVerifier`).
- **`password_decode` (plaintext) tidak pernah dibaca**: dikecualikan dari SELECT sumber lewat daftar kolom terlarang
  (`kolomDilarang`), bukan sekadar tidak disalin. Tidak masuk log, laporan, atau berkas keputusan.
- `must_change_password = 1` (K-M1, K-M2):
  - role 2/6 dan `password_legacy = md5(nip)` — padanan popup paksa ganti legacy (`MY_Controller.php:209-238`); hanya hash
    yang dibandingkan;
  - semua akun role 1.
- Role 2/6/7 wajib ber-NIP yang ada di `pegawai` (yatim → gagal, jumlah); akun tanpa NIP wajib `name`.
- Tujuan sudah berisi akun `sistem.integrasi` (command akun sistem terlanjur dijalankan) → impor **gagal** dengan jumlah;
  akun ini bukan `bolehSeed` (Z-1, DBV 03-11-2026).

### T9 pegawai lanjutan
- `pegawai_hist` (K-M9b): hanya baris pending `flag_update = 1` (B-01/B-02 §6 #1, saringan di sumber), **maksimal satu
  baris per NIP** — id terbesar disimpan, sisanya dibuang + jumlah dicatat. Lainnya tidak dimigrasi.
- `pegawai_foto`: impor + berkas (Bagian 4).
- `dm_user_lokasi_presensi` (K-M6): **diimpor** apa adanya, PK tetap, `status = 1`, kolom `target_*` ikut `stripslashes`,
  stempel R1a. Id lokasi/NIP yatim → INFO; JSON yang tidak terurai → gagal. Tidak boleh kosong: tanpa aturan ini geofence
  presensi tidak berlaku.

### T10 riwayat
- PK tetap, counter disalin. Status di luar domain → berkas keputusan (B-01/B-02 §6 #3); `riwayat_pendidikan.status` NULL
  dipertahankan; `''` di kolom FK → NULL; id G-02 = 0 → NULL; tanggal nol dilaporkan (§6 #4).
- `riwayat_lckh` hanya tabel utama (cadangan `riwayat_lckh_2019..2022` tidak).
- `document_attachment` sesudah semua riwayat (FK `jenis_rwy`); kolom `NIP` huruf besar [K].
- **Transaksi per tabel untuk T10/T11 (K-M8, DBV-029):** pra-cek seluruh tier dijalankan di depan sebelum tabel pertama
  ditulis; setiap tabel satu transaksi; tabel yang selesai dicatat di berkas jejak di folder kerja; jalankan ulang dengan
  `--tier N --lanjut` untuk meneruskan dari tabel berikutnya; tidak ada TRUNCATE. Rincian aturan di DBV-029.
- **Prasyarat gladi FK G-02 (DBV-021, ISSUE-045):** sebelum gladi, jalankan
  `backend/docs/db-review/sql/DBV-021-audit-yatim-fk-g02-per-tabel.sql` di salinan legacy (perkiraan awal; Bagian B
  membedakan `0` → NULL dari id asing) dan putuskan id asing (impor master hilang / NULL + catatan, DBV-011 2.10). Sesudah
  T3, T10, dan T11 di DB gladi, Bagian A wajib 0 untuk ke-10 tabel anak: T3 `pegawai_mutasi_jabatan`, `riwayat_mutasi_jabatan`,
  `pegawai_plt`, `pegawai_plh`; T10 `riwayat_lckh`, `riwayat_ak`, `riwayat_ak_siasn`, `konv_ak`; T11 `pegawai_ak`, `pegawai_ak_siasn`.

### T11 snapshot
- Disalin apa adanya, tidak diturunkan ulang (B-01/B-02 §6 #1).
- `id_riwayat_*` yatim: kolom NULL-able → NULL + dicatat; kolom NOT NULL (`pegawai_cpns`, `pegawai_alamat`,
  `pegawai_alamat_kantor`) → gagal dengan jumlah (§6 #6, migration `131000` fail-closed).
- Rekonsiliasi snapshot vs aturan 5.1 dilaporkan, tidak diperbaiki.

### T12 layanan sisa
- Urutan DBV-022 §5. `petugas_layanan`: audit NULL `id_jenis_layanan` dan duplikat (UNIQUE) = 0 lebih dulu (DQ-12/DQ-27).
- `esign_hist` utuh (append-only, bukti legal); `nik` tidak dilog.

### T12b Halo Simpeg master (DBV-028, MAKE-097)
- Di kode: `DaftarTabel::tierMasterHalo`, dijalankan di **tier 12** sesudah `question_category` (satu transaksi tier 12),
  sesudah T8 `pengguna`. Urutan: `help_desk_contact` → `support_officer` → `officer_category`. Nomor tier lain tetap.
- `support_officer.id_user` disalin langsung ke kolom akun v2 (K-M11, H8-6: tanpa tabel pemetaan); id yang tidak ada di
  `pengguna` v2 → baris **dibuang** + dicatat `id_user yatim dibuang (K-M12)`; `0`/NULL → `id_user kosong dibuang (K-M12)`.
- `officer_category` dengan petugas/kategori `0`/NULL → `rujukan kosong dibuang (Q9)`; yatim ke petugas (Q-H4, termasuk
  petugas yang dibuang di atas) atau ke kategori (Q-H5) → dibuang + dicatat per kolom (`id_support_officer …` /
  `id_question_category yatim dibuang (K-M12)`); satu baris dihitung sekali walau yatim dua arah. Jumlahnya tampil di laporan
  impor (DBV-028 Q9). Pasangan ganda (Q-H3 WAJIB_0) bila tetap ada → dibuang + `MAKE-089 kunci ganda`; kunci NULL tidak
  dihitung ganda. Kunci NULL kembar (sama sesudah COALESCE ke sentinel, hanya untuk kolom yang NULLABLE di salinan) yang
  terbelah batas batch terlewat keyset dan membuat rekonsiliasi `officer_category` **gagal keras** (`ImporGagal`, tier 12
  di-rollback; tidak ada data hilang diam-diam). Pra-cek Q-H3 menyaring ganda lebih dulu.
- **N1:** `support_officer.email` NULL → `''` + dicatat `N1 email NULL→''` **hanya untuk baris yang ditulis** (petugas yang
  dibuang tidak dihitung). Semua email yang tidak NULL di-trim tanpa kode koreksi ([V2]; mis. `'  a@x.id  '` → `'a@x.id'`); spasi-saja menjadi `''`. Petugas tetap diimpor (penugasan kategori
  tidak hilang); admin melengkapi email lewat menu petugas.
- **N2:** `created_at`/`updated_at` ikut aturan umum R1a: `--zona-sumber` dari bukti GAP-2 (`NOW()` salinan = WIB → −7 jam;
  TIMESTAMP apa adanya). Zona salinan legacy dicek dan ditulis di lembar hasil sebelum T12b.
- **N4:** `help_desk_contact.contact` di-trim (`kolomKode`; karakter tak terlihat dibuang dan dicatat).
- **Q10:** PK `officer_category.id` [I]: bila salinan legacy berkolom `id`, nilainya disalin; bila nama PK lain,
  AUTO_INCREMENT v2 membangkitkan ulang (tidak ada FK v2 ke kolom ini). Skema v2 tidak diubah. Nama PK yang ditemukan dicatat
  di lembar hasil.
- **Q2:** teks melebihi panjang kolom v2 → impor gagal (aturan umum); Q-H9 dijalankan lebih dulu (runbook langkah 2).
- `status` legacy `'1'`/`'0'` → tinyint (domain 0/1); nilai lain → bagian `status` berkas keputusan, tanpa pemetaan → gagal.
- Test: `backend/tests/Impor/ImporLegacyMasterHaloTest.php` (data sintetis).

#### Runbook cutover T12b (operator; angka saja, tanpa isi baris)
1. **Zona (N2):** pakai bukti GAP-2 dari salinan yang sama
   (`SELECT NOW(), UTC_TIMESTAMP(), @@system_time_zone, @@global.time_zone;`), catat `--zona-sumber` di lembar hasil.
2. **Audit salinan legacy, sebelum impor** (akun baca-saja, **tanpa `--force`**; berhenti di galat pertama = ada yang salah):
   `mysql --table -vvv --default-character-set=utf8mb4 --user=<akun_baca> -p <db_salinan_legacy> < backend/docs/db-review/sql/DBV-028-audit-legacy.sql > <KERJA>/hasil_audit_dbv028_legacy.txt 2>&1`
   - WAJIB_0 (Q-H1, Q-H2, Q-H3) > 0 → **berhenti**, diputus Horii/DBV. Khusus Q-H2: cek dulu apakah grup gandanya
     `id_user` 0/NULL; bila ya = INFO (barisnya dibuang `id_user kosong`, K-M12). `id_user` yatim yang ganda tetap
     menggagalkan impor (pra-cek UNIQUE mendahului cek rujukan), konsisten dengan WAJIB_0.
   - **Q-H9 > 0 → berhenti**, diputus Horii/DBV sebelum T12b (DBV-028 Q2).
   - **Q-H6 / Q-H7 > 0** (status di luar 0/1) → isi `status.support_officer` / `status.help_desk_contact` di berkas keputusan
     (`--keputusan`) sebelum impor tier 12, menurut aturan GAP-6; catat angkanya di lembar hasil.
   - Catat Q-H4/Q-H5 (yatim `officer_category`), Q-H10 (email kosong), Q-H17 (akun tanpa `pengguna` legacy), Q-H18a..c.
     Cocokkan nama PK `officer_category` (Q10). Untuk rumus langkah 3, hitung juga irisan Q-H4 ∩ Q-H5 (salinan legacy):
     `SELECT COUNT(*) FROM officer_category oc WHERE NOT EXISTS (SELECT 1 FROM support_officer so WHERE so.id_support_officer = oc.id_support_officer) AND NOT EXISTS (SELECT 1 FROM question_category qc WHERE qc.id_question_category = oc.id_question_category);`
   - Kueri hanya dijalankan di salinan/gladi, tidak di server dev dari repo.
   - Gladi: cek `IS_NULLABLE` kolom `kunciUrut` tabel tier 14 (`news_flag`, `user_popup`, `user_banner`, form digital) di salinan legacy; bila nullable, COALESCE aktif (hasil benar, lebih lambat), catat waktunya.
3. **Impor** tier 12 (memuat T12b) seperti langkah 2 Bagian 6; dry-run dulu. Angka yatim (`… yatim dibuang (K-M12)`)
   hanya muncul di **run tulis**: dry-run tidak memeriksa rujukan, dan koreksi N1 di dry-run masih menghitung semua baris.
   Laporan per tabel `help_desk_contact`, `support_officer`, `officer_category` wajib memenuhi
   `sumber = ditulis + dilewati + Σdibuang`. Kode yang mungkin muncul: `id_user yatim dibuang (K-M12)`,
   `id_user kosong dibuang (K-M12)`, `rujukan kosong dibuang (Q9)`, `id_support_officer yatim dibuang (K-M12)`,
   `id_question_category yatim dibuang (K-M12)`, `MAKE-089 kunci ganda (setara INSERT IGNORE)`, koreksi `N1 email NULL→''`.
   Pencocokan dengan audit langkah 2:
   - `support_officer` dibuang ≈ Q-H17 + akun legacy yang tidak ikut T8;
   - `officer_category` dibuang (yatim + rujukan kosong + ganda; baris ganda yang juga yatim tercatat sebagai kunci ganda) **≥ |Q-H4 ∪ Q-H5| = Q-H4 + Q-H5 − irisan** (jadi juga ≥ max(Q-H4,
     Q-H5)), dan ≤ Q-H4 + Q-H5 + baris milik petugas yang dibuang + baris ganda;
   - koreksi N1 **≤ Q-H10**; selisihnya = email `''`/spasi yang disalin apa adanya (menjadi `''` tanpa kode) + petugas ber-email
     NULL yang dibuang. Email lain di-trim tanpa kode ([V2]).
   - Bila rekonsiliasi `officer_category` gagal (`ImporGagal` "rekonsiliasi"): tier 12 sudah di-rollback. Jalankan ulang Q-H3
     dan Q-H4/Q-H5 di salinan, catat angkanya, lalu **berhenti** dan laporkan ke Horii/DBV (jangan ubah salinan atau ukuran batch
     sendiri).
4. **Sesudah T13 (tiket lama): audit gladi v2** (tanpa `--force`):
   `mysql --table -vvv --default-character-set=utf8mb4 --user=<akun_baca> -p <db_gladi_v2> < backend/docs/db-review/sql/DBV-028-audit-v2.sql > <KERJA>/hasil_audit_dbv028_v2.txt 2>&1`
   (bila DB gladi memakai `DBPrefix`, sesuaikan nama tabel di salinan berkas kerja, bukan di repo). Catat:
   - **pra-cek B6 = Q-H12:** irisan tiket kategori NULL + Open + pengirim yatim;
   - **pra-cek B7 = Q-H13:** lampiran ber-path di luar `^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*$` atau bersegmen `.`/`..`
     (pembanding Q-H14);
   - **Q-H15:** tiket Open di kategori tanpa petugas aktif (petugas status 1 dan akun aktif) sesudah impor; > 0 → admin
     menugaskan petugas sebelum go-live;
   - Q-H11, Q-H16.
5. **Syarat DBV Q8 (a), wajib di gladi sebelum cutover** (hasil disalin ke runbook penutup MAKE-074):
   - Ambil angka Q-H19 dari langkah 4, lalu id petugasnya (baca-saja, bentuk sama dengan subkueri Q-H19):
     `SELECT so.id_support_officer, COUNT(*) AS n FROM support_officer so JOIN pengguna p ON p.id_pengguna = so.id_user AND p.status = '1' AND p.deleted_at IS NULL JOIN officer_category oc ON oc.id_support_officer = so.id_support_officer JOIN disiplin_ticket t ON t.id_question_category = oc.id_question_category WHERE so.status = 1 GROUP BY so.id_support_officer ORDER BY n DESC LIMIT 1;`
   - Kategori milik petugas itu =
     `SELECT GROUP_CONCAT(oc.id_question_category) FROM officer_category oc JOIN support_officer so ON so.id_support_officer = oc.id_support_officer WHERE so.id_support_officer = <id_petugas>;`
   - Jalankan kueri daftar `peran=petugas` DBV-028 §4.3 (bentuk akhir di README beku MAKE-071 bila sudah di `main`) dengan
     `<filter peran/status>` = `t.id_question_category IN (<kategori di atas>)`, dua kali: tanpa filter status dan dengan
     `AND t.status IN (0, 1) AND t.status = 0` (Open):
     - MySQL 8: `EXPLAIN ANALYZE <kueri>;`
     - MariaDB: `ANALYZE FORMAT=JSON <kueri>;`
   - Catat: angka Q-H19, baris cocok, `key` + `key_len` akses `t`, dan waktu total (ms; `actual time` baris teratas atau
     `r_total_time_ms`).
   - Pemicu: **Q-H19 > 5.000 atau waktu > 100 ms** → kartu DBV `last_msg_at` wajib di `main` sebelum go-live (Q8 (b)); ambang yang
     sama dipakai test EXPLAIN MAKE-071 (Q8 (c)).
6. **Lampiran tiket lama (T-8):** `lampiran:manifest` (Bagian 4) ikut membaca `disiplin_ticket_msg.attachments`; path di luar
   aturan dihitung `tidak_sah` (bandingkan dengan Q-H13), lalu `lampiran:tarik` → `lampiran:periksa`.

### T13 tiket lama
- **Di kode sejak MAKE-086 (F-02): tier 13** (`DaftarTabel::tierTiketLama`, `AturanTiketLama`; tier SIASN sekarang T15).
  Sumber = `inbox`/`inbox_msg` salinan legacy, disortir di `praPindai` (kelas + eskalasi per id lewat berkas keputusan
  bagian `baris`, daftar eskalasi dari `php spark impor:sortir-inbox`). Rincian: `backend/app/Libraries/Impor/README.md`.
- `sender`/`receiver`/`closed_by`/`msg_sender`/`msg_receiver` tanpa FK (sentinel 0 = semua petugas, DQ-4/6): disalin;
  id akun yang tidak ada → INFO.
- Isi percakapan data pribadi: tidak masuk laporan, log, atau fixture (PRD Fase 8 #7).

### Terakhir: SIASN (B3)
- Spesifikasi di DBV-027 §13.3 (keputusan K-3..K-9). Dijalankan sesudah T10 (riwayat + `document_attachment`); bila lebih
  awal, INFO "rujukan tidak ada" menyebut penyebabnya (tabel induk belum diimpor).

## 3. Akun sistem dan bootstrap admin

### Akun sistem integrasi (Z-1)
`sistem.integrasi` tidak di-seed migration DBV-027; dibuat command idempoten `integrasi:siapkan-akun-sistem`.

### Bootstrap admin (K-M2)
`php spark akun:bootstrap-admin --username=<u> --nama=<n> [--email=<e>] --konfirmasi <db>`:
- mencetak tujuan (host/port/DB) sebelum konfirmasi;
- menolak bila sudah ada akun role 1 aktif, kecuali `--tambahan`;
- password acak dari `random_bytes`, ditampilkan **sekali** ke STDOUT; tidak pernah ke log, berkas, `audit_logs`, atau
  laporan;
- disimpan Argon2id, `must_change_password = 1`;
- `audit_logs` mencatat kejadian bootstrap tanpa hash;
- menolak berjalan tanpa TTY kecuali opsi eksplisit (`--paksa-non-interaktif`), agar password tidak tertangkap log otomatis.

Admin role 1 legacy yang diimpor tetap bisa login dengan password lamanya, lalu wajib ganti (T8). Bootstrap dipakai untuk
lingkungan kosong (UP/QA) dan keadaan darurat.

## 4. Berkas lampiran (K-M3, keputusan Horii 03-11-2026 — menggantikan keputusan K-M3 sebelumnya)

Legacy menyimpan berkas di dua tempat (`pathToSrc()`/`fixArsipPath()`, `function_helper.php:314`): path `arsip/...` di
server arsip, path `assets/upload/...` di server aplikasi. `LocalStorageAdapter` v2 hanya menerima segmen
`[A-Za-z0-9._-]`, sehingga path legacy (diawali `/`, bisa berspasi) tidak terbaca apa adanya (temuan Z-2).

| Opsi | Isi | Status |
|---|---|---|
| **A** | Path di DB **tetap legacy** (`arsip/...`, `assets/upload/...`, termasuk awalan `/` dan spasi), disalin apa adanya. Berkas fisik disalin ke storage v2 dengan **struktur folder relatif yang sama**. Adapter v2 diberi normalisasi baca untuk path legacy | **DIPILIH** |
| B | Path v2 baru aman deterministik (`legacy/<sha256(path lama)>.<ext>`) lewat manifest; kolom DB ditulis path baru; adapter tidak diubah | Dibatalkan (keputusan K-M3 sebelumnya) |
| C | Berkas tetap di server arsip legacy; v2 membaca lewat adapter remote baca-saja mengikuti `fixArsipPath`; server lama dipertahankan | Tidak dipilih |

**Alasan A:** data dan perilaku sama dengan legacy ("intinya ikut legacy"); path tidak berubah sehingga rujukan lain tetap
cocok — mis. `siasn_upload_arsip.arsip_path`, yang dipakai legacy sebagai kunci anti-antre-ulang (`nip***id_rw***arsip_path`,
`SS/Rw_jabatan::set_queue_arsip`); server legacy bisa dimatikan setelah cutover.

**Risiko A:** adapter menerima bentuk path yang lebih longgar, jadi validasi traversal wajib ketat dan diuji.

**Perubahan adapter (commit terpisah, berkas bersama Kepegawaian `Lampiran/LocalStorageAdapter.php`):**
- normalisasi baca: buang `/` di awal, izinkan spasi di segmen, dan ubah `\` serta `./` menjadi `/` seperti
  `fixArsipPath()` legacy (DBV-029);
- tetap ditolak: segmen `.`/`..`, path absolut sesudah normalisasi (termasuk huruf drive / `\`), byte kontrol dan karakter
  tak terlihat, NUL, dan hasil resolusi yang keluar dari akar storage (dicek dengan `realpath` atas berkas yang ada; symlink
  yang menunjuk ke luar akar ditolak);
- aturan tulis untuk berkas baru v2 tidak berubah (segmen `[A-Za-z0-9._-]`);
- test keamanan path (PHPUnit): traversal (`../`, `..\`, campuran, ter-encode), path absolut, byte kontrol,
  symlink keluar akar (bila didukung OS uji), serta path legacy sah (awalan `/`, spasi) terbaca;
- variasi lain dari `fixArsipPath()` legacy dicek saat kode, agar normalisasi v2 mencakup bentuk yang sama.

**Kolom path ikut `stripslashes` (DBV-029).** Legacy membuka berkas lewat `pathToSrc(stripslashes(path))`, jadi nilai
yang disimpan di v2 dan yang dipakai manifest **wajib nilai sesudah `stripslashes`**.

**Alur runbook:**
1. Alat impor menyalin kolom path (sesudah `stripslashes`, tanpa perubahan lain) dan membuat **manifest** di folder kerja (tidak di repo): daftar path unik yang
   harus disalin per sumber (`arsip/…` → server arsip, `assets/upload/…` → server aplikasi), tanpa penggantian nama.
2. **Tarik lewat URL legacy, tanpa masuk server (K-M4 opsi 1, keputusan Horii 03-11-2026; diperbarui DBV-036 Q9 — salin massal kini rsync tim server, tarik hanya untuk sisa/delta kecil, lihat §4a).** Legacy menyajikan berkas
   lewat HTTP (`pathToSrc()`): `arsip/…` dari alamat dasar server arsip, `assets/upload/…` dari alamat dasar aplikasi.
   `php spark lampiran:tarik --manifest=<berkas> --dasar-arsip=<url> --dasar-aplikasi=<url> [--jeda-ms=<n>]`:
   - alamat dasar hanya lewat opsi/env saat jalan — tidak pernah di config repo, `.env.example`, log, atau laporan;
     nilainya diisi operator (Horii/TL); agen tidak membuka `constants.php` dan tidak menjalankan alat ini ke server
     mana pun;
   - path manifest = nilai sesudah `stripslashes` + normalisasi `fixArsipPath` (`\` dan `./` → `/`, `/` awal dibuang);
     URL = alamat dasar + path tervalidasi (tolak `..`, path absolut, byte kontrol, skema/host di path — cegah SSRF);
     redirect ke host lain tidak diikuti; TLS verify aktif;
   - disimpan ke akar storage v2 dengan struktur relatif sama, tulis atomik (sementara → rename); berkas yang
     checksum-nya sama dilewati, jadi bisa dilanjutkan dan diulang untuk delta saat freeze;
   - laju dibatasi (`--jeda-ms`, satu koneksi), timeout, retry terbatas untuk 5xx/timeout; 404 dicatat tanpa retry;
   - sha256 dicatat ke manifest;
   - respons halaman login (HTML / redirect ke login) dihitung `butuh_login` dan alat berhenti setelah ambang;
   - keluaran hanya jumlah per sumber/tabel/kolom: berhasil, 404, galat lain, dilewati, butuh_login — tanpa nama
     berkas, NIP, host, atau URL.
3. `php spark lampiran:periksa` melaporkan jumlah path yang tidak ada di storage atau checksum-nya berbeda, per tabel/kolom,
   tanpa nama berkas.

Kolom berkas (daftar final dari audit skema salinan): `document_attachment.path`, `pegawai.foto`/`pegawai_foto`,
`riwayat_karpeg.file_*`, `absen_ijin.file_bukti..5`, `pegawai_plt`/`pegawai_plh.lampiran`, `riwayat_lckh.file_lckh`,
`riwayat_cuti` (`file_bukti`, `file_sc_*`, `file_surat_cuti`), `riwayat_tb` (`file_sp`, `file_1..3`, `file_surat_tb`),
`riwayat_tb_perpan.file_sperpan`, `riwayat_mutasi_jabatan.f_spmt/f_bapel`, `riwayat_skp_periodik.f_arsip_*`, lampiran
tiket Halo Simpeg. Kolom milik tabel MAKE-056 ikut masuk manifest yang sama (path tidak diubah). Berkas yang dibangkitkan ulang
v2 (PDF LKH, tanda terima) tidak disalin. Cara salin, volume, dan jendela waktu: K-M4.

### 4a. Pembaruan DBV-036 (CR-180b, keputusan Horii 30-11-2026 Q1–Q12)

Rinci di `backend/docs/db-review/DBV-036-pemetaan-lampiran-cuti-legacy.md`. Ringkas:

- **Pemetaan surat cuti lama** (`php spark impor:lampiran-cuti`, sesudah `impor:legacy`, sebelum `lampiran:manifest`):
  `riwayat_cuti` → `document_attachment` kode 45 (`file_sc_signed_bef` + `file_surat_cuti`), 44 (hanya
  `file_surat_cuti`), 43 (`file_bukti`). Fail-closed, satu transaksi, idempoten, `--dry-run`. Tanpa token (Q7).
- **K-M4 diperbarui (Q9):** salin massal ±409 GB memakai **rsync oleh tim server**, bukan tarik HTTP. `lampiran:manifest`
  + `lampiran:periksa` tetap menjadi verifikator; `lampiran:periksa --sha256-sumber=<daftar>` membandingkan dengan
  daftar `sha256sum` yang dibuat tim server di sumber. `lampiran:tarik` cukup untuk sisa/delta kecil.
- **Daftar sha256 sumber (tim server, tanpa host di repo).** Dibuat dari akar salinan lama yang berisi `arsip/` dan
  `assets/upload/`, dengan path relatif, mis.:

  ```bash
  cd <AKAR_ARSIP_LAMA>
  find arsip assets/upload -type f -print0 | xargs -0 sha256sum > <KERJA>/sha256-sumber.txt
  ```

  `lampiran:periksa` mencetak `sha256 acuan dari daftar sumber: <n> path`; n = 0 berarti akar daftar salah (dibuat
  ulang). Nama berkas berisi `\` atau baris baru ditulis `sha256sum` dengan awalan `\`, dan nama non-UTF-8 tidak sah:
  seluruh daftar ditolak (fail-closed, pesan hanya nomor baris); buang/tangani baris itu lalu buat ulang.
- **Waktu hash:** pembandingan sha256 **penuh** dilakukan di S1/S2 (di luar jendela cutover). Di S3 cukup daftar
  **delta** (berkas yang berubah/baru sejak S2) + sampel DBV-036 §5, karena meng-hash seluruh ±409 GB tidak muat di
  jendela 00.00–01.00.
- **Cakupan rsync (Q10):** seluruh subtree `arsip/` dan `assets/upload/`, bukan hanya path manifest (QR lama bisa
  menunjuk berkas yang tidak lagi dirujuk DB).
- **Tahap salin (tim server; syarat dari WS-2):**

  | Tahap | Isi | Syarat lolos |
  |---|---|---|
  | S0 | Inventaris ukuran/jumlah per subtree dan per tahun (tanpa nama); cek symlink di sumber | Angka dicatat; symlink = 0 atau diputus |
  | S1 | rsync mode arsip **tanpa `--delete`**, tanpa mengikuti symlink, batas laju di jam kerja; hak tujuan 0640/0750, grup dibaca Nginx (ADR-038 §2.4) | Tanpa galat I/O; jumlah ≈ S0 |
  | S2 | rsync delta berkala | Durasi delta < jendela cutover |
  | S3 | Freeze unggahan legacy → rsync delta akhir → `impor:legacy` → `impor:lampiran-cuti` → `lampiran:manifest` → `lampiran:periksa --ambang-hilang=45:0.5 --sha256-sumber=<daftar delta>` | Kode keluar ≠ 2 (ambang Q12); sha256 sampel DBV-036 §5 cocok |
  | S4 | Host arsip lama dialihkan (Q11) | Uji URL QR lama DBV-036 §6 lolos |
  | S5 | Rollback: host dikembalikan ke server arsip lama (baca-saja) | Diuji sebelum S4 |

- **URL QR lama (Q11, QA-31):** host arsip lama → **redirect 301** ke `<ALAMAT_V2>/berkas/arsip/…` (dua regex ADR-038 yang
  sama, `ReadmeBerkasNginxTest`); server arsip lama tetap hidup **baca-saja** sebagai rollback. Setelan Nginx/DNS di
  luar repo; hasil uji dicatat di `README-deploy.md` §1l tanpa host.
- **Ambang (Q12):** baris lampiran tetap dibuat walau berkasnya hilang. `lampiran:periksa --ambang-hilang=45:0.5`
  menghitung (hilang + beda_checksum) / total untuk `document_attachment.path#45` tanpa pembulatan; **kode keluar 2 =
  ambang terlewati, atau label `#45` tidak ada di manifest (pemetaan/manifest salah, ambang tidak dapat dibuktikan) →
  cutover berhenti**. Kode keluar 1 (ada yang hilang di bawah ambang, termasuk modul lain) bukan
  keputusan berhenti. Sampel DBV-036 §5 yang gagal juga menghentikan cutover.

## 5. Perubahan mesin yang dibutuhkan

| Properti / fitur | Untuk |
|---|---|
| `sumber` (nama tabel/skema sumber ≠ tujuan) | `disiplin_ticket(_msg)`, tabel SIASN |
| `saringSumber` (WHERE di sumber) | `pegawai_hist` |
| `kolomDilarang` (tidak pernah di-SELECT) | `pengguna.password_decode` |
| `isiUrutan` (kolom `order` = urut nama per lingkup) | T7 |
| `khusus` dengan sanitizer | `faq_article` |
| `praPindai` (lintasan baca pertama) | B3 `riwayat_skp_periodik` |
| `petaKolom`, `konstanta` | B3 `siasn_referensi` |
| Penulis manifest berkas (daftar salin + checksum), `lampiran:tarik` (HTTP, transport bisa diganti untuk test), `lampiran:periksa` | Bagian 4 |
| Normalisasi baca path legacy di `LocalStorageAdapter` + test keamanan path (commit terpisah) | Bagian 4, opsi A |
| Command `akun:bootstrap-admin`, `integrasi:siapkan-akun-sistem` | Bagian 3 |
| Transaksi per tabel + pra-cek tier di depan + berkas jejak + `--tier N --lanjut` | T10/T11 (K-M8) |
| Batas satu baris per kunci (id terbesar) | `pegawai_hist` (K-M9b) |

## 6. Urutan runbook cutover

1. `migrate` di DB kosong.
2. `php spark impor:legacy … --jejak=<KERJA>/jejak.json [--sumber-siasn=<skema>]` — MAKE-056 T1–T6, MAKE-069 T7–T12
   (T12 memuat T12b Halo Simpeg; audit DBV-028 legacy lebih dulu, runbook T12b),
   lalu tiket lama (T13, sesudah daftar eskalasi F-02 diputus), lalu konten Fase 7 (T14, per tabel + `--jejak`), lalu tier SIASN (T15, terakhir). T10/T11 transaksi per tabel; terhenti → `--tier N --lanjut`.
3. `integrasi:siapkan-akun-sistem` (sesudah T8 `pengguna`, Z-1).
4. `akun:bootstrap-admin` bila diperlukan (terminal interaktif), lalu `pengguna:nonaktifkan-ptt` (CR-405: semua akun PTT
   hasil impor dinonaktifkan).
5. `impor:lampiran-cuti --dry-run` → `impor:lampiran-cuti` (CR-180b/DBV-036; keluar 1 = galat fail-closed, cutover
   berhenti sampai diputus).
6. Salin berkas: rsync tim server S0–S3 (§4a, Q9/Q10) → `lampiran:manifest` → `lampiran:tarik` hanya untuk sisa/delta
   kecil (alamat dasar https dari operator) → `lampiran:periksa --ambang-hilang=45:0.5 --sha256-sumber=<daftar>`;
   kode keluar 2 = ambang Q12 terlewati → berhenti; sampel DBV-036 §5.
7. Alihkan host arsip lama: redirect 301 ke `/berkas/…`, server lama baca-saja (Q11, S4/S5); uji URL QR lama.
8. Cron integrasi diaktifkan.

## 7. Keputusan yang masih ditunggu

K-M4 (opsi 1, tarik lewat URL) dan K-M6..K-M10 (DBV-029) sudah diputus dan dimasukkan ke Bagian 1–5.

| Kode | Pemutus | Butir |
|---|---|---|
| — | Fase 7 F-02 | Hasil sortir `inbox` legacy untuk T13 |
