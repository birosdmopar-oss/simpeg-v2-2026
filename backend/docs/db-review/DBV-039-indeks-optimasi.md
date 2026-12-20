# DB Validator Review: DBV-039, indeks gabungan optimasi kueri (CR-318)

**Key review:** `DBV-039` (kode `CR-318`).
**Branch:** `perf/cr-318-dbv039-indeks` dari `main`.

**Alur `[CR]+[DBV]`:**
1. Reviewer CR membuka PR dengan izin Horii.
2. DB Validator (WS-2) me-review dan memberi approve.
3. Reviewer CR me-merge dengan izin Horii.

**Status:** ✅ APPROVE WS-2, di `main` @`cdf36191` (18-12-2026, PR #50). EXPLAIN di DB volume nyata dijalankan reviewer
18-12-2026 (§3); urutan kolom usulan dipertahankan.

**Penulis:** coder Handling Case, 17-12-2026.

**Dasar:**
- perintah Horii 17-12-2026 "Jalankan P1 P2 P3";
- audit optimasi `wt/brief/1712_optimasi/LAPORAN_GABUNGAN.md` §2 P2 (konsolidasi 5 auditor) dan brief
  `1712_brief_hc_optimasi.md` (CR-318).

**Label sumber:**
- **[K]**: perilaku kode/DDL yang sudah ada.
- **[V2]**: keputusan v2 di PR ini.
- **[I]**: inferensi coder; perlu konfirmasi DB Validator.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Masalah | Kueri sering/berat (Tukin, Rekap Kehadiran, Uang Makan, Laporan Tukin, Daftar LKH & Verifikasi, tile Cuti Beranda, Daftar Cuti admin, populasi rekap, Daftar Pegawai filter Periode SKP, tiket Halo) memindai tabel besar karena tidak ada indeks yang cocok dan/atau kolom dibungkus `DATE()`/`YEAR()`. |
| Skema berubah | **11 indeks sekunder gabungan, aditif**, dan **1 indeks diganti** (`riwayat_lckh.nip_atasan_status` → `(nip_atasan, status, tgl_laporan)`, awalan sama). Tanpa kolom baru, tanpa FK/CHECK, tanpa migrasi data. |
| Kode | Rewrite sargable yang membuat indeks terpakai (hasil identik, diuji): `absen_ijin` `DATE(date_start/date_end)` di SumberHarianTukin (2×), DataRekapBulan, LaporanTukinService, UangMakanSlipPresensi; tile Cuti `RingkasanBeranda` (`tgl_mulai/tgl_akhir` bertipe DATE → tanpa `DATE()`). Daftar Cuti `CutiService`: `YEAR(rc.tgl_mulai)` mode admin/monitoring (`>= tahun−2`) dan filter tahun, serta dua cek cuti besar (`YEAR(tgl_akhir)`/`YEAR(tgl_mulai)`) → rentang tanggal. |
| Migration | `2026-12-17-100000_AlterIndeksOptimasiDbv039.php` (`up` ADD ×11 lalu DROP indeks lama; `down` kebalikannya). Migration lama tidak diedit. |
| Bukti | EXPLAIN ANALYZE data volume nyata (§3): periode SKP 169 → 1,8 ms, anak konket 498 → 0,03 ms, Daftar Cuti admin 76–86 → 0,5–0,7 ms, jabatan per NIP 24 → 0,09 ms, LKH per NIP 33 → 0,016 ms. Biaya `riwayat_lckh` ±98 MB + ALTER 6,6–9,7 dtk. |

## 1. Keadaan sekarang [K]

| Tabel | Indeks yang ada (relevan) | Kueri bermasalah |
|---|---|---|
| `riwayat_skp_periodik` | `nip`, UNIQUE `(id_pns, periode_id, skp_id)` | filter `periode_id` + `status` (+ `nip`) tidak punya indeks berawalan `periode_id` |
| `absen_ijin` | `nip`, `status`, `(date_start, date_end)`, `affect_tukin`, `(show_notif, notif_date)` | konket per NIP + `status='V'` + rentang tanggal (dibungkus `DATE()`); anak konket `id_parent` + `status` |
| `riwayat_lckh` (±1,24 jt) | `nip` (FK), `(nip_atasan, status)`, `tgl_laporan`, `(tgl_laporan, status)` | daftar/rekap per NIP + status + rentang `tgl_laporan`; verifikasi atasan + status + urut `tgl_laporan` |
| `riwayat_cuti` | per NIP / AL / PyB (+status) | tile Cuti `status=1` + rentang tanggal (dibungkus `DATE()`); Daftar Cuti admin `YEAR(tgl_mulai) >=` + urut `tgl_mulai DESC, id DESC` |
| `riwayat_mutasi_jabatan` | `nip` (FK), `status` (DBV-038) | jabatan berlaku per NIP: `status`, `jenis_jabatan`, `tmtsk <=` urut `tmtsk DESC` |
| `riwayat_kp` | `nip` (FK), `status` (DBV-038) | pangkat berlaku per NIP: `status`, `tmtsk <=` urut `tmtsk DESC` |
| `disiplin_ticket` | `(id_question_category, status, is_read_off)`, `(sender, status)` (DBV-028) | daftar tiket urut `updated_at` per pengirim / per kategori |

## 2. Perubahan skema [V2]

```sql
ALTER TABLE `riwayat_skp_periodik`   ADD INDEX `idx_rskpp_periode_status_nip`    (`periode_id`, `status`, `nip`);
ALTER TABLE `absen_ijin`             ADD INDEX `idx_absen_ijin_parent_status`    (`id_parent`, `status`);
ALTER TABLE `absen_ijin`             ADD INDEX `idx_absen_ijin_nip_status_mulai` (`nip`, `status`, `date_start`);
ALTER TABLE `riwayat_lckh`           ADD INDEX `idx_rlckh_nip_status_tgl`        (`nip`, `status`, `tgl_laporan`);
ALTER TABLE `riwayat_lckh`           ADD INDEX `idx_rlckh_atasan_status_tgl`     (`nip_atasan`, `status`, `tgl_laporan`);
ALTER TABLE `riwayat_cuti`           ADD INDEX `idx_rcuti_status_mulai_akhir`    (`status`, `tgl_mulai`, `tgl_akhir`);
ALTER TABLE `riwayat_cuti`           ADD INDEX `idx_rcuti_mulai_id`              (`tgl_mulai`, `id_riwayat_cuti`);
ALTER TABLE `riwayat_mutasi_jabatan` ADD INDEX `idx_rmj_nip_status_jenis_tmt`    (`nip`, `status`, `jenis_jabatan`, `tmtsk`);
ALTER TABLE `riwayat_kp`             ADD INDEX `idx_rkp_nip_status_tmt`          (`nip`, `status`, `tmtsk`);
ALTER TABLE `disiplin_ticket`        ADD INDEX `idx_dticket_sender_diubah`       (`sender`, `updated_at`);
ALTER TABLE `disiplin_ticket`        ADD INDEX `idx_dticket_kategori_diubah`     (`id_question_category`, `updated_at`);
ALTER TABLE `riwayat_lckh`           DROP INDEX `nip_atasan_status`;  -- dicakup idx_rlckh_atasan_status_tgl (awalan sama)
-- down(): ADD INDEX nip_atasan_status (nip_atasan, status) lalu DROP kesebelas indeks (urutan terbalik).
```

- **`riwayat_lckh` dibatasi** (LAPORAN P2: maksimal 2–3 indeks baru): net **+1** indeks (satu tambah, satu ganti). Usulan
  opsional `riwayat_lckh (nip, show_notif)` **tidak** diambil.
- **`dh_online` tidak ditambah** (sesuai brief; `tgl` sudah berindeks).
- **Indeks FK `nip` tidak di-DROP** walau dicakup indeks gabungan berawalan `nip` [I]: InnoDB bisa memakai indeks gabungan
  untuk FK, tetapi mengganti indeks pendukung FK menambah risiko migrasi; diputus DB Validator (Q3).
- **Usulan opsional lain** (`pegawai_sisa_cuti (tahun, nip)`, `gaji_pegawai (tahun, bulan)`, `pegawai (nama, nip)`) tidak
  diambil kecuali EXPLAIN 3308 menunjukkan perlu (Q5).

**Kegagalan di tengah:** `up()` gagal → langkah yang sempat dijalankan pada run itu dibalik (indeks baru di-DROP, indeks lama
dibuat lagi); indeks yang sudah ada sebelum run tidak disentuh (pola DBV-028/DBV-038).

## 3. EXPLAIN sebelum/sesudah — data volume nyata

**Lingkungan:** dijalankan reviewer CR (bukan coder) di DB lokal berisi volume nyata (skema = main tanpa DBV-039), 18-12-2026;
data tidak disalin/di-commit, nilai placeholder (NIP, periode) tidak dicantumkan. Volume: `riwayat_lckh` ±1,14 jt,
`absen_ijin` ±300 rb, `riwayat_skp_periodik` ±83 rb, `riwayat_cuti` ±21 rb, `riwayat_mutasi_jabatan` ±20 rb, `disiplin_ticket`
0 (belum diimpor). Masukan: `wt/brief/1712_dbv039_explain_input.sql`; hasil lengkap: `wt/brief/1712_dbv039_explain_hasil.md`
(di luar repo). Putaran 1 = rentang 2026-11, indeks dingin; putaran 2 = rentang 2023-12 (data LKH berakhir 2024-01), indeks hangat.
Indeks di-rollback sesudah ukur.

**Waktu ALTER dan ukuran indeks (MySQL 8, InnoDB INPLACE):**

| Indeks | ALTER | Ukuran |
|---|---|---|
| `idx_rskpp_periode_status_nip` | 1,4 dtk | 6,5 MB |
| `idx_absen_ijin_parent_status` | 1,1 dtk | 5,5 MB |
| `idx_absen_ijin_nip_status_mulai` | 1,8 dtk | 13,5 MB |
| `idx_rlckh_nip_status_tgl` | **9,7 dtk** | **47,6 MB** |
| `idx_rlckh_atasan_status_tgl` | **6,6 dtk** | **50,6 MB** |
| `idx_rcuti_status_mulai_akhir` / `idx_rcuti_mulai_id` | 0,3 / 0,2 dtk | 0,5 / 0,3 MB |
| `idx_rmj_nip_status_jenis_tmt` | 0,4 dtk | 1,5 MB |
| `idx_rkp_nip_status_tmt` | 0,3 dtk | 1,5 MB |
| `idx_dticket_sender_diubah` / `idx_dticket_kategori_diubah` | 0,2 / 0,2 dtk | 0 (tabel kosong) |
| DROP `nip_atasan_status` | 0,2 dtk | − |

**Hasil per kueri (EXPLAIN ANALYZE, waktu eksekusi sebelum → sesudah):**

| Kueri | Sebelum | Sesudah |
|---|---|---|
| A1 jumlah per periode SKP (`periode_id`, `status`) | 169,4 ms, table scan | **1,8 ms**, covering lookup indeks baru |
| A1b predikat per periode + NIP | 0,72 ms (indeks `nip`) | 0,022 ms (hangat) |
| A2 anak konket `id_parent` | 498,5 ms, table scan ×2 | **0,03 ms**, covering range scan |
| A3 konket per NIP + `status` + rentang (sargable) | 3,4 ms (indeks `nip`) | 1,0 ms (hangat; dingin 35,8 ms karena halaman indeks baru belum di buffer) |
| A3 [LAMA] `DATE()` | 3,8 ms | 1,0 ms |
| A4 LKH per NIP + status + rentang (COUNT) | 32,7 ms (FK `nip`) | **0,016 ms**, covering range scan |
| A4b LKH per NIP `status != 10` + rentang + urut | 2,7 ms (FK `nip`) | 1,8 ms (planner tetap FK `nip`; `!=` bukan kesetaraan) |
| A5 verifikasi atasan (COUNT / halaman / aksesApproval) | 0,010 / 0,045 / 0,039 ms (`nip_atasan_status`) | 0,011 / 0,014 / 0,034 ms (indeks pengganti) — setara, tanpa regresi |
| A6 tile Cuti hari ini (sargable / [LAMA]) | 29,1 / 24,5 ms, table scan | 17,8 / 13,8 ms, covering |
| A7 Daftar Cuti admin COUNT / halaman 1 / [LAMA] `YEAR()` | 18,1 / 75,9 / 85,8 ms, table scan | 7,5 / **0,5** / 0,7 ms |
| A8 jabatan berlaku per NIP | 23,7 ms (FK `nip` + `idx_rmj_status`) | **0,09 ms** |
| A8b populasi jabatan (semua NIP) | 119,6 ms, table scan | 68,0 ms via `idx_rmj_status` (indeks baru tidak dipakai; bentuk kueri populasi bukan per NIP) |
| A9 pangkat berlaku per NIP | 1,5 ms (FK `nip`) | 0,09 ms |
| A10 daftar tiket per pengirim / kategori | 0,038 / 0,020 ms | 0,017 / 0,009 ms (tabel kosong; belum bermakna) |

**Catatan hasil:**
- **Tidak ada regresi** dan tidak ada indeks yang dibatalkan; urutan kolom §2 dipertahankan.
- **A3b** (konket banyak NIP dalam satu satker) keluar kosong di putaran ukur — subkueri pemilihan satker pada berkas masukan,
  bukan kueri aplikasi; jalur aplikasinya (`whereIn('nip', …)`) memakai pola indeks yang sama dengan A3 [I].
- **A4b** dan **A8b** tidak memakai indeks baru: bentuk kuerinya (`status != …`, populasi tanpa NIP) di luar sasaran indeks ini;
  tidak diubah di PR ini.
- **A10** perlu diukur ulang sesudah tiket diimpor (gladi) [I].

## 4. Dampak tulis dan ukuran [I]

- Tulis bertambah satu entri indeks per indeks baru pada INSERT, dan pada UPDATE kolom yang terindeks (`status`, tanggal).
- `riwayat_lckh` adalah tabel tulis harian terbesar → hanya net +1 indeks.
- `absen_ijin`, `riwayat_cuti`, `riwayat_mutasi_jabatan`, `riwayat_kp`, `riwayat_skp_periodik`, `disiplin_ticket`: tulis
  rendah dibanding baca (rekap/Tukin/daftar), neraca menguntungkan.
- `ADD INDEX` InnoDB online (ALGORITHM INPLACE, MySQL 8.0 / MariaDB 10.4). Pada volume nyata `riwayat_lckh` butuh 6,6–9,7 dtk
  per indeks dan ±98 MB untuk keduanya (§3); jalankan migrate di luar jam sibuk input LKH [I].

## 5. Rollback

- `down()` membuat lagi `nip_atasan_status` lalu men-DROP kesebelas indeks. Kode tetap benar tanpa indeks (rewrite sargable
  hasilnya identik, hanya lebih lambat); tidak ada data yang hilang.
- **Sesudah DBV-040** (`2026-12-20-100000_AlterIndeksOptimasiDbv040`): dua indeks `disiplin_ticket` DBV-039 sudah dilepas
  DBV-040, jadi `down()` DBV-039 tidak bisa dijalankan sendirian. Rollback DBV-039 wajib didahului rollback DBV-040
  (lihat DBV-040 §5, C-1 WS-2).

## 6. Keputusan untuk DB Validator

| No | Pertanyaan | Usulan coder |
|---|---|---|
| Q1 | Urutan kolom tiap indeks. | Sesuai §2 (kolom kesetaraan dulu, lalu rentang/urut); dikonfirmasi EXPLAIN volume nyata (§3). |
| Q2 | Ganti `nip_atasan_status` vs biarkan + tambah. | **Ganti** [V2]: indeks baru berawalan sama (`nip_atasan, status`), jadi kueri lama tetap terlayani; menghemat biaya tulis LKH. |
| Q3 | DROP indeks FK `nip` yang dicakup indeks gabungan baru (`riwayat_lckh`, `riwayat_mutasi_jabatan`, `riwayat_kp`)? | **Tidak** [I]; aman lebih dulu. |
| Q4 | `riwayat_cuti` dua indeks (`status, tgl_mulai, tgl_akhir`) dan (`tgl_mulai, id`). | Keduanya [I]: tile Beranda (status + rentang) dan Daftar Cuti admin (rentang + urut `tgl_mulai DESC, id DESC`). |
| Q5 | Indeks opsional LAPORAN P2. | Tidak diambil; EXPLAIN §3 tidak menunjukkan kebutuhan baru. |
| Q6 | Waktu migrate `riwayat_lckh` (6,6–9,7 dtk per indeks) di produksi. | Jalankan di luar jam sibuk; INPLACE tidak mengunci tulis lama, tetap dicatat di runbook cutover [I]. |

## 7. Test

| Test | Isi |
|---|---|
| `tests/database/Optimasi/IndeksOptimasiDbv039MigrationTest.php` (`#[Group('db-isolasi-penuh')]`) | Kesebelas indeks ada dengan kolom yang benar dan `nip_atasan_status` hilang; `down()` mengembalikan indeks lama; `down()` → `up()` berulang; `up()` gagal (indeks terakhir sudah ada) melepas hanya indeks yang dibuat pada run itu, indeks lama tetap. |
| `tests/database/Kepegawaian/RiwayatSchemaTest.php` | Spesifikasi D1 B-02 + deviasi [V2] DBV-038 + DBV-039. |
| `tests/database/Optimasi/RentangKonketSargableTest.php` | Paritas predikat konket lama (`DATE()`) vs baru di batas detik/hari/bulan/tahun; `TanggalBisnis::hariBerikut`. |
| `tests/Layanan/Cuti/CutiTahunSargableTest.php` | Batas 31 Desember / 1 Januari mode admin, monitoring, filter tahun mode saya; juga lolos pada `CutiService` lama (paritas). |
| Test Presensi/Tukin/Rekap/Slip & Dashboard yang ada | Angka identik sesudah rewrite. |

## 8. Yang tidak diubah

Kolom, FK, CHECK, indeks lain, migration lama tidak disentuh. Tidak ada migrasi data. `dh_online` tidak ditambah indeks.
