# DB Validator Review: DBV-039, indeks gabungan optimasi kueri (CR-318)

**Key review:** `DBV-039` (kode `CR-318`).
**Branch:** `perf/cr-318-dbv039-indeks` dari `main`.

**Alur `[CR]+[DBV]`:**
1. Reviewer CR membuka PR dengan izin Horii.
2. DB Validator (WS-2) me-review dan memberi approve.
3. Reviewer CR me-merge dengan izin Horii.

**Status:** DRAF — urutan kolom final menunggu `EXPLAIN` di DB volume nyata (3308, disediakan reviewer); bagian §3 diisi
sesudahnya.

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
| Kode | Rewrite sargable yang membuat indeks terpakai (hasil identik, diuji): `absen_ijin` `DATE(date_start/date_end)` di SumberHarianTukin (2×), DataRekapBulan, LaporanTukinService, UangMakanSlipPresensi; tile Cuti `RingkasanBeranda` (`tgl_mulai/tgl_akhir` bertipe DATE → tanpa `DATE()`). `YEAR(rc.tgl_mulai)` Daftar Cuti admin menyusul sesudah CR-316 di main (berkas sama). |
| Migration | `2026-12-17-100000_AlterIndeksOptimasiDbv039.php` (`up` ADD ×11 lalu DROP indeks lama; `down` kebalikannya). Migration lama tidak diedit. |
| Bukti | §3 (menunggu EXPLAIN data volume nyata). |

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

## 3. EXPLAIN sebelum/sesudah — MENUNGGU DB volume nyata (3308)

Akan diisi: per kueri di §1, rencana + `rows`/`actual rows` sebelum dan sesudah, di DB lokal 3308 (data prod, hanya lokal,
tidak disalin/di-commit). Urutan kolom akhir tiap indeks dipilih dari hasil ini; perubahan urutan dicatat di §6.

## 4. Dampak tulis dan ukuran [I]

- Tulis bertambah satu entri indeks per indeks baru pada INSERT, dan pada UPDATE kolom yang terindeks (`status`, tanggal).
- `riwayat_lckh` adalah tabel tulis harian terbesar → hanya net +1 indeks.
- `absen_ijin`, `riwayat_cuti`, `riwayat_mutasi_jabatan`, `riwayat_kp`, `riwayat_skp_periodik`, `disiplin_ticket`: tulis
  rendah dibanding baca (rekap/Tukin/daftar), neraca menguntungkan.
- `ADD INDEX` InnoDB online (MySQL 8.0 / MariaDB 10.4); ukuran pasti dicatat sesudah ukur 3308.

## 5. Rollback

- `down()` membuat lagi `nip_atasan_status` lalu men-DROP kesebelas indeks. Kode tetap benar tanpa indeks (rewrite sargable
  hasilnya identik, hanya lebih lambat); tidak ada data yang hilang.

## 6. Keputusan untuk DB Validator

| No | Pertanyaan | Usulan coder |
|---|---|---|
| Q1 | Urutan kolom tiap indeks. | Sesuai §2 (kolom kesetaraan dulu, lalu rentang/urut) [I]; dikonfirmasi EXPLAIN 3308. |
| Q2 | Ganti `nip_atasan_status` vs biarkan + tambah. | **Ganti** [V2]: indeks baru berawalan sama (`nip_atasan, status`), jadi kueri lama tetap terlayani; menghemat biaya tulis LKH. |
| Q3 | DROP indeks FK `nip` yang dicakup indeks gabungan baru (`riwayat_lckh`, `riwayat_mutasi_jabatan`, `riwayat_kp`)? | **Tidak** [I]; aman lebih dulu. |
| Q4 | `riwayat_cuti` dua indeks (`status, tgl_mulai, tgl_akhir`) dan (`tgl_mulai, id`). | Keduanya [I]: tile Beranda (status + rentang) dan Daftar Cuti admin (rentang + urut `tgl_mulai DESC, id DESC`). |
| Q5 | Indeks opsional LAPORAN P2. | Tidak diambil kecuali EXPLAIN menunjukkan perlu. |

## 7. Test

| Test | Isi |
|---|---|
| `tests/database/Optimasi/IndeksOptimasiDbv039MigrationTest.php` (`#[Group('db-isolasi-penuh')]`) | Kesebelas indeks ada dengan kolom yang benar dan `nip_atasan_status` hilang; `down()` mengembalikan indeks lama; `down()` → `up()` berulang; `up()` gagal (indeks terakhir sudah ada) melepas hanya indeks yang dibuat pada run itu, indeks lama tetap. |
| `tests/database/Kepegawaian/RiwayatSchemaTest.php` | Spesifikasi D1 B-02 + deviasi [V2] DBV-038 + DBV-039. |
| `tests/database/Optimasi/RentangKonketSargableTest.php` | Paritas predikat konket lama (`DATE()`) vs baru di batas detik/hari/bulan/tahun; `TanggalBisnis::hariBerikut`. |
| Test Presensi/Tukin/Rekap/Slip & Dashboard yang ada | Angka identik sesudah rewrite. |

## 8. Yang tidak diubah

Kolom, FK, CHECK, indeks lain, migration lama tidak disentuh. Tidak ada migrasi data. `dh_online` tidak ditambah indeks.
