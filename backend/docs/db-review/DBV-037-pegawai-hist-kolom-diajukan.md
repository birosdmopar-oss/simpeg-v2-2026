# DB Validator Review: DBV-037, `pegawai_hist.kolom_diajukan` (kunci pengajuan per field)

**Key review:** `DBV-037` (kode `CR-228`). Judul PR: `[CR][DBV] CR-228 / DBV-037 kunci pengajuan per field`.
Branch `fix/cr-228-kunci-pengajuan-per-field` dari `main`.

Alur `[CR]+[DBV]`:
1. Coder membuka PR.
2. DB Validator (WS-2) me-review dan memberi approve. Keputusan Q1–Q4 di §4 diputus di PR ini.
3. Reviewer CR me-merge dengan izin Horii.

**Status:** ✅ APPROVE WS-2 (DB Validator) @`c0938508`, 07-12-2026 — Q1–Q4 disetujui sesuai usulan (§4a), tiga catatan
non-blok C-1..C-3 (§5). Merge oleh reviewer CR dengan izin Horii, bersamaan dengan FE CR-228.

**Penulis:** coder Handling Case, 07-12-2026. Dasar: putusan Horii 07-12-2026 CR-228 K1–K5 + keputusan reviewer D-1..D-5
(rancangan disetujui reviewer).

**Label sumber:**
- **[K]**: perilaku kode/DDL yang sudah ada.
- **[V2]**: keputusan v2 di PR ini.
- **[I]**: inferensi coder; perlu konfirmasi DB Validator.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | Pengajuan biodata yang sedang ditinjau bisa **ditimpa** pengajuan berikutnya (satu baris `pegawai_hist` aktif per NIP di-UPDATE), sehingga admin bisa menyetujui isi yang tidak pernah dilihatnya. |
| Putusan | K1 Opsi A: **satu baris `pegawai_hist` per pengajuan** + daftar field yang diajukan; field yang sama tidak bisa diajukan lagi sampai diproses (422); field lain boleh; approve/tolak hanya menyentuh field pengajuan itu; pengaman versi 409. |
| Skema berubah | **Satu kolom baru** `pegawai_hist.kolom_diajukan VARCHAR(500) NULL` sesudah `flag_update`. Tanpa indeks, tanpa FK, tanpa CHECK, tanpa migrasi data. |
| Migration | `2026-12-07-100000_AlterPegawaiHistKolomDiajukan.php` (`up` ADD COLUMN, `down` DROP COLUMN). Migration lama tidak diedit. |
| Data lama | Tidak di-backfill (D-4). `NULL` = pengajuan sebelum CR-228 / hasil impor legacy → **mengunci semua field** dan approve menyalin seluruh kolom biodata seperti sebelum CR-228. |
| Riwayat (K4) | **Tanpa perubahan skema.** Kunci baris riwayat berstatus 0 Menunggu memakai kolom `status` yang sudah ada [K]. |

## 1. Keadaan sekarang [K]

- `pegawai_hist` (`2026-09-30-120000_CreatePegawai.php`, `2026-10-13-100200_AlterPenggunaPegawaiHistFase3.php`): salinan
  kolom biodata `pegawai` + `flag_update` (0 tidak ada, 1 diajukan, 2 ditolak, 3 disetujui), `reason_note`, `email`,
  `show_notif`, `notif_date`, `created_at`, `updated_at`; FK `nip → pegawai.nip`; indeks `nip`.
- Kode sebelum CR-228: satu pengajuan aktif per NIP. Pengajuan kedua meng-**UPDATE** baris aktif itu (menimpa isi
  yang sedang ditinjau). Approve menyalin **semua** kolom biodata dari baris hist ke `pegawai`.
- Impor legacy (`DaftarTabel` `pegawai_hist`, K-M9b DBV-029): hanya `flag_update = 1`, satu baris terbaru per NIP.
  Kolom disalin = irisan kolom sumber dan tujuan, jadi kolom baru yang tidak ada di legacy terisi `NULL` [K].

## 2. Perubahan skema [V2]

```sql
ALTER TABLE `pegawai_hist`
  ADD COLUMN `kolom_diajukan` VARCHAR(500) NULL DEFAULT NULL
  COMMENT 'CR-228: kelompok isian biodata yang diajukan (dipisah koma); NULL = pengajuan lama, mengunci semua'
  AFTER `flag_update`;
-- down(): ALTER TABLE `pegawai_hist` DROP COLUMN `kolom_diajukan`;
```

- Isi: daftar **kelompok isian** (bukan nama kolom DB), dipisah koma, urutan tetap (urutan form), mis. `npwp,email`.
  Satu kelompok bisa mewakili beberapa kolom (mis. `tempat_lahir` = 6 kolom provinsi/kabupaten; `agama` = `id_agama` +
  `agama`; `status_pegawai` = `status`, `id_jenis_status`, `jenis_status`, `tmt_status`). Satu sumber pemetaan:
  `app/Libraries/Kepegawaian/Pegawai/KelompokBiodata.php`.
- 21 kelompok; isi terpanjang (semua kelompok) = 208 karakter. `VARCHAR(500)` memberi ruang untuk kelompok baru.
- Collation ikut tabel (`utf8mb4_unicode_ci`), nilai hanya ASCII huruf kecil, angka, `_`, dan koma.
- Tanpa indeks: kunci dibaca per NIP (`WHERE nip = ? AND flag_update = 1 … FOR UPDATE`) memakai indeks `nip` yang ada;
  nilai kolom tidak pernah dipakai di WHERE.

## 3. Perilaku aplikasi yang bergantung pada kolom ini [V2]

| Aksi | Perilaku |
|---|---|
| Pengajuan (role 2/3/6/7) | Baris aktif NIP dikunci `FOR UPDATE`. Kelompok yang berubah dihitung; bila ada yang sedang ditinjau → 422 `field_sedang_ditinjau` (tidak ada yang ditulis). Bila tidak ada perubahan → 422 `tanpa_perubahan`. Selain itu **INSERT** baris baru (`flag_update = 1`, `kolom_diajukan` = kelompok yang berubah); `pegawai.flag_update = 1`. Tidak pernah UPDATE pengajuan aktif. |
| Ubah langsung role 1 (K5) | Kelompok yang berubah dan sedang diajukan → 422 `field_sedang_diajukan`; kelompok lain tetap ditulis langsung, kolom kelompok yang sedang diajukan tidak ditulis ulang. Pengajuan aktif **tidak lagi** ditolak otomatis. |
| "Berubah" | Dibandingkan dengan data sekarang yang dinormalisasi lewat jalur validasi yang sama (R1 review S-1), jadi nilai tersimpan tidak kanonis (NPWP berformat, sisa `*_lain`, spasi) tidak terbaca sebagai perubahan. Isi tanpa kelompok yang dikenal → diperlakukan seperti NULL. |
| Setujui | Hanya kolom kelompok pengajuan itu yang disalin ke `pegawai` (NULL → semua kolom, seperti dulu). Email akun hanya disinkron bila kelompok `email` diajukan; foto hanya bila `foto` diajukan. |
| Tolak | Hanya baris itu yang berubah `flag_update = 2`. |
| `pegawai.flag_update` | Sesudah proses = 1 bila masih ada pengajuan aktif lain untuk NIP itu, selain itu 2/3 seperti sebelumnya. |
| Proses ulang | Baris yang bukan `flag_update = 1` → 409 `pengajuan_sudah_diproses` (D-5, sebelumnya 422). `versi` (= `updated_at` yang dilihat admin) dikirim dan berbeda → 409 `pengajuan_berubah`. |

Riwayat (K4, D-1, D-2, tanpa skema): baris berstatus 0 Menunggu (atau 3 Diproses bila aktif) pada alur self-service /
usulan tidak bisa diubah isinya oleh role mana pun → 422 `data_sedang_ditinjau` (pemilik) / `data_sedang_diajukan`
(admin). Isi pelengkap (lampiran, anak keluarga) boleh ditulis pemilik (S-2, Horii 07-12-2026); setiap tulisan menaikkan
`updated_at` baris induk minimal +1 detik (kolom yang sudah ada, tanpa skema baru) sehingga proses dengan versi lama → 409
`pengajuan_berubah`; admin tetap 422. Pemilik tetap boleh menghapus (menarik) baris Menunggu (D-1); memproses
baris yang sudah ditarik → 404 (status 10 = dihapus, sama dengan baris dihapus lain). Proses baris yang sudah diputus →
409; status NULL (impor, belum pernah diajukan) → 422 `errors.status`.

## 4. Keputusan untuk DB Validator

| No | Pertanyaan | Usulan coder |
|---|---|---|
| Q1 | Bentuk penyimpanan daftar field: kolom teks dipisah koma vs tabel anak `pegawai_hist_kolom (id_pegawai_hist, kelompok)`. | **Kolom teks** [V2]. Daftar selalu dibaca utuh bersama barisnya, tidak pernah dicari per kelompok, panjang terbatas (≤ 21 nilai), dan tabel anak menambah FK/JOIN tanpa manfaat kueri. |
| Q2 | Tipe/panjang: `VARCHAR(500)` vs `TEXT` vs `SET(...)`. | **`VARCHAR(500)`** [V2]. `SET` mengunci daftar kelompok di DDL (menambah kelompok = ALTER); `TEXT` tidak perlu. |
| Q3 | Data lama (`NULL`): backfill dari diff hist vs `pegawai` atau biarkan NULL. | **Biarkan NULL** (D-4, putusan reviewer) [V2]. Diff hist vs `pegawai` saat ini tidak bisa membedakan field yang diajukan dari field yang berubah sesudahnya; NULL aman karena mengunci semua dan approve tetap menyalin seperti dulu. Impor legacy otomatis NULL. |
| Q4 | Banyak baris `flag_update = 1` per NIP kini sah. Perlu penjaga skema (mis. indeks unik) atas kombinasi NIP + kelompok? | **Tidak** [I]. Penjaga ada di aplikasi dalam transaksi `FOR UPDATE` per NIP (baris `pegawai` dikunci lebih dulu); kelompok dalam teks tidak bisa dijaga indeks. Rekonsiliasi impor `rekonsiliasiPegawaiHist` tetap benar (memakai EXISTS). |

### 4a. Putusan WS-2 (APPROVE 07-12-2026 @`c0938508`)

| Q | Putusan | Ringkas alasan WS-2 |
|---|---|---|
| Q1 | **Setuju kolom teks** | Daftar selalu dibaca utuh bersama barisnya, tidak pernah dipakai di WHERE/JOIN; isi tertutup (≤ 21 kelompok). |
| Q2 | **Setuju `VARCHAR(500)`** | Isi terpanjang 208 karakter ASCII; `SET` mengunci daftar di DDL, `TEXT` tidak perlu. |
| Q3 | **Setuju NULL tanpa backfill (D-4)** | Fail-safe: NULL/isi tak dikenal = semua kelompok terkunci dan approve menyalin seperti sebelum CR-228; backfill dari selisih hist vs `pegawai` justru salah. |
| Q4 | **Setuju tanpa penjaga skema** | Indeks unik (nip, flag_update) melarang perilaku K1 yang sah; penjagaan aplikasi benar karena semua jalur mengunci `pegawai` FOR UPDATE lebih dulu, lalu `pegawai_hist` (urutan sama, tanpa deadlock silang). |

## 5. Dampak lain [K]/[I]

- **Impor legacy:** definisi `pegawai_hist` tidak berubah; kolom baru = NULL. Aturan K-M9b (satu baris terbaru per NIP)
  tetap. [K]
- **Laporan/antrean:** antrean approval kini bisa memuat beberapa pengajuan untuk satu NIP; urut `created_at` DESC.
  Tidak ada kueri lain yang menganggap satu baris aktif per NIP selain `pengajuanTerakhir` (tetap baris terbaru). [I]
- **Ukuran baris:** +maks. 2.000 byte (utf8mb4) pada tabel yang jumlah barisnya kecil (pengajuan biodata). ALTER
  berjalan di MySQL 8.0 dan MariaDB 10.4 (CI). [I]
- **Rollback:** `down()` hanya DROP COLUMN; kode sebelum CR-228 tidak membaca kolom ini.
  **C-1 (WS-2): sebelum `down()`**, selesaikan (setujui/tolak) pengajuan aktif sampai tersisa **≤ 1 baris `flag_update = 1`
  per NIP**. Kode lama menampilkan semua baris itu di antrean dan menyetujui baris lama dengan menyalin SEMUA kolom
  biodata, sehingga hasil pengajuan lain tertimpa (bug yang ditutup CR-228). Cek wajib 0 baris:
  `SELECT nip FROM pegawai_hist WHERE flag_update = 1 GROUP BY nip HAVING COUNT(*) > 1`.
- **C-2 (WS-2, catatan):** isi kosong/tidak dikenal diperlakukan seperti NULL (kunci & salin semua). Setiap penggantian
  nama kelompok di `KelompokBiodata` WAJIB lewat DBV baru disertai pemetaan nama lama atau migrasi data
  `kolom_diajukan`, agar pengajuan lama tidak berubah menjadi "kunci semua".
- **C-3 (WS-2, catatan):** kueri kunci `WHERE nip = ? AND flag_update = ? FOR UPDATE` memakai indeks `nip` saja (InnoDB
  mengunci semua baris hist NIP itu); jumlahnya kecil per NIP sehingga indeks gabungan (nip, flag_update) tidak perlu
  sekarang. Bila riwayat pengajuan per NIP tumbuh besar, ajukan indeks itu lewat DBV terpisah.

## 6. Test

| Test | Isi |
|---|---|
| `tests/Kepegawaian/PegawaiHistKolomDiajukanMigrationTest.php` (`#[Group('db-isolasi-penuh')]`) | Tipe `varchar(500)`, NULL, default NULL, collation, posisi sesudah `flag_update`; `down()` → `up()` mempertahankan baris (kolom kembali NULL). |
| `tests/Kepegawaian/BiodataTest.php` (bagian CR-228) | Field sama → 422 tanpa menimpa; field lain diterima → 2 pengajuan aktif; campuran → 422 tanpa tulis; approve hanya kelompoknya dan tidak membalikkan field yang sudah disetujui; tolak satu tidak menyentuh yang lain; `pegawai.flag_update` dihitung ulang; 409 versi & sudah diproses; K5 (field diajukan 422, field lain boleh); NULL mengunci semua & disalin utuh; `tanpa_perubahan`; lingkup role/satker; `kolom_terkunci` di detail pegawai. |
| `tests/Kepegawaian/ApprovalBiodataTest.php` | Proses ulang → 409 `pengajuan_sudah_diproses`. |
| `tests/Kepegawaian/Riwayat/KunciPengajuanTest.php`, `RiwayatEngineTest.php`, `PendidikanTest.php`, `KeluargaTest.php`, `LampiranEndpointTest.php` | Kunci baris Menunggu per role (ubah, lampiran, anak keluarga), alur Admin & status NULL bebas, tarik pengajuan (D-1), 409 versi/sudah diproses, guard atas baca ulang terkunci. |

## 7. Yang tidak diubah

- Migration lain, FK, indeks, dan tabel riwayat tidak disentuh.
- Definisi impor legacy tidak diubah.
- FE: kontrak error/field baru diserahkan ke Worker Fix Bug lewat reviewer (K3).
