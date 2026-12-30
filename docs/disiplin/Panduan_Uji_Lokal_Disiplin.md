# Panduan Uji Lokal — Modul Disiplin Terintegrasi (MAKE-518)

Panduan ini untuk penguji **non-developer** di **Windows + Laragon**: menjalankan SIMPEG v2 sebagai app demo lokal (tanpa tunnel),
mengisi data **sintetis** modul Disiplin, lalu menjalankan 27 butir uji manual checklist QA Lapis 1 (`Checklist_QA_Disiplin.md`,
`Hasil_QA_Lapis1_f54125da.md`) beserta skenario fungsi riwayat hukdis dan koreksi NIP. Uji dilakukan pada `fitur/disiplin` **sebelum**
PR #49 digabung; temuan dicatat sebagai kartu CR (nomor CR mengikuti K-57).

**Aturan data.** Semua NIP dan nama di panduan ini fiktif (akun dari `AuthSeeder`, pegawai dari `DisiplinDemoSeeder`). Jangan memakai
data pegawai nyata, kredensial nyata, alamat server, atau tunnel. Kata sandi akun uji **tidak** ditulis di sini: nilainya adalah
konstanta `PASSWORD` di `backend/tests/_support/Database/Seeds/AuthSeeder.php`. Tangkapan layar untuk laporan memakai data fiktif ini saja.

---

## 1. Prasyarat

| Komponen | Versi | Catatan |
|---|---|---|
| Laragon (Full) | terbaru | Menyediakan MySQL, HeidiSQL, Composer, dan pengalih versi PHP |
| PHP | **8.4.x ≥ 8.4.27** (dipakai CI) atau 8.3.x ≥ 8.3.36 | `composer.json` menerima `^8.2`, tetapi seri/patch di bawah ini rentan (README-deploy §1). Pilih lewat Laragon › Menu › PHP › Version |
| Ekstensi PHP wajib | `intl`, `mbstring`, `mysqli`, `curl`, `gd`, `zip`, `sodium`, `fileinfo`, `openssl`, `iconv`, `zlib`, `dom`/`xml`/`simplexml`/`xmlreader`/`xmlwriter`, `ctype` | Sesuai `backend/composer.json` dan `PHP_EXTENSIONS` CI. Aktifkan lewat Laragon › Menu › PHP › Extensions; cek dengan `php -m` |
| Pengaturan PHP | `zlib.output_compression = Off` | Bila On, setiap request gagal (`FrameworkException`, README-deploy §1o). Laragon › Menu › PHP › php.ini |
| Database | MySQL 8.x (bawaan Laragon) atau MariaDB 10.4 | Collation `utf8mb4_unicode_ci` |
| Node.js | **24.x ≥ 24.22.1** (`frontend/.nvmrc` = 24) | `npm` menolak versi di luar `engines` (`>=22.23.4 <23 \|\| >=24.22.1 <25 \|\| >=26.15.1 <27`). Pasang Node 24 LTS terpisah bila Node bawaan Laragon lebih lama |
| Git, Composer | terbaru | Composer bawaan Laragon cukup |

Pastikan terminal (Laragon › Terminal, atau Command Prompt/PowerShell dengan PATH Laragon) memakai PHP Laragon: `php -v` dan
`node -v` harus menampilkan versi di atas.

## 2. Ambil kode

```bash
git clone <url repo SIMPEG v2> simpeg-v2
cd simpeg-v2
git checkout fitur/disiplin
git pull
```

Untuk memperbarui di kemudian hari cukup `git pull` di `fitur/disiplin`, lalu ulangi §3.3 (migrate) bila ada migration baru.

## 3. Backend

### 3.1 Dependensi

```bash
cd backend
composer install
```

Jangan memakai `--no-dev`: seeder demo (`Tests\Support\Database\Seeds\…`) ikut paket pengembangan.

### 3.2 Database dan `.env`

1. Buka HeidiSQL (Laragon › Database), buat database **`simpeg_v2_demo`**:
   `CREATE DATABASE simpeg_v2_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
   Nama harus mengandung `demo` (seeder Disiplin menolak berjalan di database lain).
2. Salin `backend/.env.example` menjadi `backend/.env`. Semua kunci di `.env.example` wajib ada (jangan dihapus); untuk demo lokal
   cukup **mengubah empat** kunci bertanda **Ubah**, sisanya cukup diperiksa:

| Kunci | Nilai demo lokal | Ubah? | Alasan (diverifikasi terhadap kode) |
|---|---|---|---|
| `database.default.port` | `3306` | **Ubah** | Port MySQL bawaan Laragon; `.env.example` = 3307 (instance MySQL uji developer, `tools/mysql-test/`) |
| `database.default.database` | `simpeg_v2_demo` | **Ubah** | `.env.example` sengaja berisi `GANTI_nama_db_scratch`; nama harus mengandung `demo` untuk seeder Disiplin |
| `auth.captchaDriver` | `mock` | **Ubah** | `.env.example` = `turnstile` (butuh kunci Cloudflare); `mock` tidak memverifikasi captcha dan ditolak di production |
| `jwt.secret` | 64 karakter hex acak | **Ubah** | Ganti placeholder `CHANGE_ME_…`; `JwtService` menolak < 32 karakter. Buat dengan `php -r "echo bin2hex(random_bytes(32));"` |
| `CI_ENVIRONMENT` | `development` | periksa | Sudah `development`; captcha `mock` ditolak bila `production` |
| `app.baseURL` | `'http://localhost:8080/'` | periksa | Alamat bawaan `php spark serve` |
| `database.default.hostname` / `username` / `password` | `127.0.0.1` / `root` / kosong | periksa | Bawaan Laragon (sesuaikan bila MySQL Laragon diberi kata sandi) |
| `cors.allowedOrigins` | `http://localhost:5173` | periksa | Origin frontend Vite; harus sama persis dengan alamat yang dibuka di peramban |
| `encryption.key` | isi lewat `php spark key:generate` (menulis ke `.env`) | disarankan | Tidak dipakai alur Disiplin; dipakai token surat cuti/slip dan email reset modul lain |

Driver integrasi (`integrations.*.driver`) sudah bernilai `mock` di `.env.example` dan bawaan `Config\Integrations`; tidak perlu diubah.
`disiplin.wbsUrl` tidak perlu ditulis (bawaan `https://wbs.kemenpar.go.id/`); lihat butir 0.7 untuk mengujinya kosong.

### 3.3 Migrasi dan data

Jalankan berurutan dari folder `backend`:

```bash
php spark migrate --all
php spark db:seed "Tests\Support\Database\Seeds\MasterDataSeeder"
php spark db:seed "Tests\Support\Database\Seeds\DisiplinDemoSeeder"
php spark integrasi:siapkan-akun-sistem
```

- `migrate --all` benar (dipakai juga runbook deploy).
- `MasterDataSeeder` **memuat `AuthSeeder`** (akun uji role 1–8) dan master referensi; seeder ini **tidak idempoten**: jalankan sekali
  pada database kosong. Bila diulang dan galat "Duplicate entry", reset database (§9).
- `DisiplinDemoSeeder` idempoten (aman diulang) dan menolak berjalan bila nama database tidak mengandung `demo`/`test` atau
  `CI_ENVIRONMENT = production`. Keluarannya mencantumkan nomor kasus `DT-…` per kasus contoh. Menjalankan versi seeder yang lebih
  baru pada database demo lama hanya menambah kasus contoh yang belum ada (mis. DEMO-DIS-15/16 dari MAKE-519); kasus lama tidak diubah.
- `integrasi:siapkan-akun-sistem` membuat akun sistem untuk run nyata `disiplin:harian` (butir 0.2).

### 3.4 Menjalankan backend

```bash
php spark serve
```

Biarkan jendela ini terbuka (API di `http://localhost:8080`).

## 4. Frontend

Di jendela terminal baru:

```bash
cd frontend
copy .env.example .env.local
npm ci
npm run dev
```

`.env.local` tidak perlu diubah: `VITE_API_BASE_URL=http://localhost:8080/api/v1` dan `VITE_TURNSTILE_SITE_KEY` kosong (widget captcha
mock, pasangan `auth.captchaDriver = mock`). Buka `http://localhost:5173` di peramban.

## 5. Akun uji dan data contoh

Login: **username = NIP**, kata sandi = nilai baris `PASSWORD` di `backend/tests/_support/Database/Seeds/AuthSeeder.php` (sandi uji fiktif, sama untuk semua akun). Menu Disiplin ada di grup **Disiplin Terintegrasi** pada menu samping.

| Peran | NIP (fiktif) | Nama | Menu Disiplin yang tampil |
|---|---|---|---|
| Super Admin (A) | `198501012010011001` | — | Pengaturan, Jejak Audit |
| PIC Disiplin (P) | `199002152015022002` | Dewi PIC Demo | Tugas Saya, Daftar Kasus, Registrasi Temuan, Validasi Promosi/Mutasi, Dashboard Disiplin, Laporan Semester (+ menu pegawai) |
| PIC kedua (P) | `199112122016122009` | Sinta PIC Demo | sama dengan PIC (uji dua PIC, AC-D02.6) |
| Biro Keuangan (K) | `198809092013092010` | Rahmat Keuangan Demo | Kasus Berdampak Keuangan (pertama), Daftar Kasus, Dashboard Disiplin (+ menu pegawai) |
| Terlapor PNS (G) | `197611112010111011` | Budi Terlapor Demo | Beranda Disiplin, Keputusan Saya, Koreksi Data, Dashboard Disiplin |
| Terlapor PPPK (G) | `199308082019082007` | Rina Terlapor PPPK Demo | sama dengan terlapor PNS |
| PTT (role 6) | `199505052018052006` | — | Menu pegawai Disiplin tanpa data (lihat catatan) |
| Pegawai tidak aktif | `198203032008011901` | Pegawai Tidak Aktif Demo | tanpa akun; terlapor kasus 01 |

Catatan PTT: akun role 6 ber-NIP melihat menu pegawai Disiplin (Beranda, Keputusan Saya, Koreksi Data, Dashboard) tanpa kasus;
pegawai berjenis PTT tidak dapat dipilih sebagai terlapor (hanya PNS/PPPK, butir R11).

`DisiplinDemoSeeder` juga: menugaskan PIC (dua akun) dan Biro Keuangan langsung (tanpa lewat layar Pengaturan); memetakan jenis
hukuman *Teguran lisan* (PNS), *Penurunan jabatan setingkat lebih rendah selama 12 bulan* (PNS), dan *Pemotongan tunjangan kinerja 25%
selama 6 bulan* (PPPK) ke master jenis hukdis (K-28, hanya bila belum dipetakan); menambah satu baris matriks kewenangan non-PPK
**Sekretaris Kementerian (Demo)**; dan membuat 13 pegawai fiktif lain (nama berakhiran "Demo").

**Kasus contoh** (nomor `DT-…` dibuat saat seeder berjalan; kenali dari nama terlapor di Daftar Kasus). Semua tanggal relatif terhadap
hari seeder dijalankan.

| Kode | Keadaan | Terlapor | Untuk menguji |
|---|---|---|---|
| 01 | Tahap 1 Registrasi | Pegawai Tidak Aktif Demo | Peringatan terlapor tidak aktif (K-58 K) |
| 02 | Tahap 2 Verifikasi | Agus Demo (pelapor pegawai Gita Demo) | Isian verifikasi, benturan, dokumen per hasil |
| 03 | Tahap 3 Pemeriksaan | Sari Demo | Perkiraan pola "Di luar Tabel 1" + uraian |
| 04 | Tahap 4 Analisis Kepegawaian dan Hukum | Tono Demo | Usulan dan pilihan pejabat matriks |
| 05 | Tahap 5 Keputusan | Wati Demo | Penandatangan Plt + hukuman berat → peringatan SE BKN |
| 06 | Tahap 6 Penyampaian, berita acara | Yudi Demo | Penyampaian; tanggal di masa depan ditolak (R7) |
| 07 | Tahap 6 Penyampaian, masa upaya | Budi Terlapor Demo | Penurunan jabatan (berat, berdampak keuangan), penetap non-PPK; keberatan diajukan terlapor dalam batas (menunggu putusan); lanjutan E3 |
| 08 | Tahap 6 Penyampaian, masa upaya | Lina Demo | Keberatan dicatat PIC sesudah batas P07 (peringatan) |
| 09 | Tahap 7 Eksekusi SDM | Hadi Demo | Hukuman berat berdampak keuangan; tanggal efektif sudah ditetapkan |
| 10 | Tahap 8 Eksekusi Keuangan | Rina Terlapor PPPK Demo | Potongan tunjangan kinerja; tampilan Biro Keuangan |
| 11 | Tahap 9 Penutupan | Nina Demo | Daftar periksa penutupan |
| 12 | Selesai | Budi Terlapor Demo | Keputusan Saya berefektif; ada permohonan Koreksi Data (tab Permohonan koreksi data di Tugas Saya) |
| 13 | Selesai, tidak terbukti | Fajar Demo | Jalur pemulihan nama baik |
| 14 | Koreksi/pemulihan FD-21 berjalan | Eko Demo | DK.1 belum diunggah, "Batalkan koreksi" tersedia |
| 15 | Tahap 1 Registrasi, **lewat tenggat** | Joko Demo | Kartu KPI "Lewat tenggat"; tenggat "… · Lewat n HK" (n ≥ 3 pada hari seeder dijalankan) |
| 16 | Tahap 1 Registrasi, **mendekati tenggat** | Maya Demo | Kartu KPI "Mendekati tenggat (≤ 2 HK)"; tenggat "… · sisa n HK" (n = 0–2, biasanya 2) |

Kasus 06 dan 08 memakai jenis *Penurunan pangkat setingkat lebih rendah selama 1 tahun* yang sengaja **tidak** dipetakan ke master
jenis hukdis: bila diteruskan sampai Tahap 7, penyelesaian ditolak (butir R1) sampai jenis itu dipetakan di Pengaturan › Jenis hukuman.
Nomor sumber kasus contoh = `DEMO-DIS-01` … `DEMO-DIS-16` (kolom `nomor_sumber` tabel `dis_kasus`, berguna untuk kueri HeidiSQL).

**Kasus 15 dan 16 (MAKE-519)**: tanggal mulai tahap dan tenggatnya **dimundurkan khusus data demo** (di aplikasi nyata tenggat tidak
pernah diubah manual), dihitung dengan kalender hari kerja dan parameter P08 yang sama dengan aplikasi, relatif terhadap hari seeder
**pertama kali** menambahkan kasus itu. Karena itu angka tenggat bergeser seiring waktu: kasus 16 menjadi lewat tenggat sesudah ±3 hari
kerja, dan kasus lain (tenggat 10 hari kerja) mulai lewat tenggat sekitar dua minggu kemudian. Untuk menyegarkan, reset database demo
(§9) lalu jalankan ulang §3.3; menjalankan ulang seeder saja **tidak** menyegarkan kasus yang sudah ada.

**Kartu KPI Tugas Saya yang diharapkan** (login PIC Dewi, pada hari seeder dijalankan di database demo baru):

| Kartu | Nilai | Kasus |
|---|---|---|
| Perlu dilengkapi | 14 | semua kasus berjalan: 01–11, 14, 15, 16 (12 dan 13 sudah selesai) |
| Mendekati tenggat (≤ 2 HK) | 1 | 16 |
| Lewat tenggat | 1 | 15 (kasus 07 dan 08 "Menunggu putusan" tidak dihitung) |
| Permohonan koreksi data | 1 | permohonan dari kasus 12 |

Dokumen contoh = PDF kecil sintetis (tersimpan di `backend/writable/uploads/lampiran/disiplin/…`).

## 6. Lembar uji manual (27 butir + 3 sebagian)

Isi kolom **Hasil** dengan ✔ / ✘ / — (tidak berlaku) dan **Catatan** (temuan + tanggal). "Konfirmasi" = dialog konfirmasi yang
muncul sebelum aksi disimpan.

### 6.1 Prasyarat lingkungan (0.1–0.7)

| # | Langkah klik demi klik | Hasil yang diharapkan | Hasil | Catatan |
|---|---|---|---|---|
| 0.1 | Di folder `backend`: `php spark migrate:status` | Semua baris, termasuk `2026-12-10-100000_CreateDisiplinTerintegrasi` s.d. `2026-12-28-140000_AlterDisPenyampaianAlasanEfektifDbv513`, berisi tanggal di kolom "Migrated On"; tidak ada `---` | | |
| 0.2 | `php spark integrasi:siapkan-akun-sistem` (dua kali) | Pertama: "Akun sistem integrasi dibuat."; kedua: "Akun sistem integrasi sudah ada dan sesuai; tidak ada perubahan." | | |
| 0.3 | Login Super Admin › Disiplin Terintegrasi › Pengaturan › tab **Petugas dan peran** | Tampil 2 PIC (Dewi, Sinta) dan 1 Biro Keuangan (Rahmat); akun uji pegawai PNS/PPPK/tidak aktif sesuai tabel §5 | | |
| 0.4 | Super Admin › Pengaturan › Petugas dan peran › **Tambah petugas** › peran Biro Keuangan › cari "Sinta" › pilih kartu Sinta PIC Demo › simpan (konfirmasi). Lalu menu ⋮ baris baru itu › **Hapus** (konfirmasi) | Penugasan tersimpan lewat layar (tanpa input NIP polos), lalu terhapus; keduanya muncul di Jejak Audit | | |
| 0.5 | Menu **Pengaturan › Hari Libur** (grup Pengaturan, bukan Disiplin) › tambah satu hari libur di bulan ini, status aktif | Hari libur tersimpan; tenggat kasus yang dibuat sesudahnya melewati tanggal itu | | |
| 0.6 | Super Admin › Disiplin › Pengaturan › tab **Matriks kewenangan**; lalu tab **Jenis hukuman** | Dua baris matriks: Menteri Pariwisata (PPK) dan Sekretaris Kementerian (Demo); Teguran lisan, Penurunan jabatan, dan Pemotongan tunjangan kinerja PPPK terpetakan ke jenis hukdis | | |
| 0.7 | Login terlapor PNS › **Beranda Disiplin**: tombol "Buka WBS Kemenpar". Lalu tambahkan baris `disiplin.wbsUrl =` (kosong) ke `backend/.env`, hentikan dan jalankan ulang `php spark serve`, muat ulang halaman. Kembalikan (hapus baris) sesudahnya | Bawaan: tombol aktif, membuka tab baru. Kosong: tombol nonaktif dengan tooltip "Tautan kanal WBS Kemenpar segera tersedia." | | |

### 6.2 Tinjauan dan uji khusus (D-01, sebagian D-02/D-07, R7)

| # | Langkah | Hasil yang diharapkan | Hasil | Catatan |
|---|---|---|---|---|
| AC-D01.3 | Di folder `backend\app\Database\Migrations` jalankan `findstr /n disiplin_ticket 2026-12-*.php`, lalu perhatikan hanya berkas migration modul Disiplin: `…CreateDisiplinTerintegrasi`, `…AlterInboxModulDisiplin`, `…SeedMasterDisiplin`, `…AlterDisVerifikasiBenturanNull` (DBV-501/502) dan berkas berakhiran `Dbv503` s.d. `Dbv513` | Di berkas modul Disiplin `disiplin_ticket` hanya muncul di komentar "Tidak menyentuh `disiplin_ticket*`" (CreateDisiplinTerintegrasi), tanpa CREATE/ALTER. Kemunculan di `…Dbv039`/`…Dbv040` adalah indeks modul Halo Simpeg, di luar modul Disiplin | | |
| AC-D01.4 | Buka `backend/docs/db-review/DBV-501-…md` s.d. `DBV-513-…md`, baca baris **Status** | Semua "✅ APPROVE WS-2 (DB Validator)" dengan SHA persetujuan | | |
| AC-D02.6 (sebagian) | Buka dua peramban (biasa + mode penyamaran). Login PIC (Dewi) dan PIC kedua (Sinta). Keduanya: Registrasi Temuan › isi (terlapor "Nina", pelapor anonim, asal bukti, uraian) › tekan **Registrasi** hampir bersamaan › konfirmasi "Ya, registrasi" | Dua kasus baru dengan nomor `DT-…` berbeda dan berurutan | | |
| AC-D07.14 (sebagian) | Login PIC › kasus 10 (Rina, Tahap 8) › isi periode realisasi + nilai › unggah D8.1 dan D8.2. Login Biro Keuangan › Kasus Berdampak Keuangan › tombol Buka kasus Rina | Biro Keuangan hanya melihat/mengunduh D5.1, D8.1, D8.2; dokumen tahap 1–6 lain dan tab Pihak/Riwayat tidak tampil | | |
| R7 (sebagian) | Login PIC › kasus 06 (Yudi, berita acara) › isi Tanggal penyampaian = besok › simpan | Galat di isian "Tanggal tidak boleh melewati hari ini."; tidak tersimpan | | |
| KPI-1 (MAKE-519) | Database demo baru (§9 + §3.3). Login PIC (Dewi) › **Tugas Saya** › perhatikan empat kartu KPI di atas tabel, lalu baris kasus Joko Demo (15) dan Maya Demo (16) di tabel | Kartu sesuai tabel "Kartu KPI Tugas Saya yang diharapkan" di §5 (Perlu dilengkapi 14, Mendekati tenggat 1, Lewat tenggat 1, Permohonan koreksi data 1); kartu "Mendekati tenggat" berwarna kuning; baris 15 paling atas dengan tenggat "… · Lewat n HK" (n ≥ 3), baris 16 berikutnya dengan "… · sisa n HK" (n = 0–2). Bila seeder dijalankan beberapa hari sebelumnya, angka dapat bergeser (§5) | | |
| KPI-2 (MAKE-519) | Login PIC › **Daftar Kasus** › saringan **Lewat tenggat** › lalu saringan **Kasus aktif** dan cari "Maya" | Saringan Lewat tenggat hanya menampilkan Joko Demo (15) dengan teks tenggat sama seperti di Tugas Saya; kasus 07/08 tidak termasuk (tampil "Menunggu putusan" di saringan Kasus aktif); Maya Demo (16) tampil dengan "… · sisa n HK" | | |

### 6.3 Alur ujung-ke-ujung per peran (E1–E11)

| # | Langkah klik demi klik | Hasil yang diharapkan | Hasil | Catatan |
|---|---|---|---|---|
| E1 | PIC › **Registrasi Temuan** › terlapor "Tono" (pencarian ≥ 3 huruf, pilih kartu) › pelapor pegawai "Gita" › isi sumber, nomor, tanggal diterima, uraian › Registrasi (konfirmasi) › di Detail Kasus Tahap 1 unggah D1.2, D1.3 › **Registrasi selesai, lanjut ke verifikasi** › Tahap 2: hasil Dilanjutkan, kewenangan Tim, benturan Tidak ada, unggah D2.1, D2.2 › **Selesai, lanjut ke tahap berikutnya** › Tahap 3: pelaksanaan BAP, indikasi pidana Tidak ada, pola, keterkaitan, rekomendasi Terbukti, ketentuan dari saran, unggah D3.1–D3.5 › selesai › Tahap 4: usulan sedang, pejabat **Sekretaris Kementerian (Demo)** › selesai › Tahap 5: hasil Terbukti, jenis tingkat sedang (mis. "Pemotongan tunjangan kinerja 25% selama 6 bulan"), Berdampak keuangan Ya, nomor/tanggal, unggah D5.1 › selesai › Tahap 6: tanggal penyampaian hari ini, hadir, unggah D6.1 › selesai | Setiap tahap: daftar "Lengkapi" sesuai yang kurang, tombol selesai dengan konfirmasi, tab Riwayat bertambah, tenggat "tgl · sisa n HK" | | |
| E2 | (lanjutan E1, terlapor kasus E1 tidak punya akun — pakai kasus 07) Login terlapor PNS › **Beranda Disiplin** › **Keputusan Saya** › Unduh keputusan, Unduh berita acara › periksa kartu hak keberatan | Notifikasi N06 ada; kartu hak upaya + sisa HK; kalimat keberatan memuat "dengan tembusan kepada pejabat yang menetapkan" (penetap non-PPK); status "Menunggu putusan" karena keberatan sudah tercatat (kasus 07) | | |
| E3 | PIC › kasus 07 (Budi, Penurunan jabatan) › Tahap 6 masa: putusan **Memperkuat**, nomor/tanggal putusan, unggah D6.2/D6.3 bila diminta › **Tetapkan tanggal efektif** (tanggal hitungan, konfirmasi "Ya, tetapkan") › Tahap 7 selesai › Tahap 8: periode realisasi = periode seharusnya, nilai, D8.1, D8.2 › selesai › Tahap 9 centang semua › **Tutup kasus** | N09, N10 (terlapor + Biro Keuangan); riwayat hukdis Budi bertambah 1 dengan lampiran D5.1 (Daftar Pegawai › Budi › tab Riwayat Hukdis); nomor arsip `ARS-DIS-…` | | |
| E4 | Login Biro Keuangan › **Kasus Berdampak Keuangan** › tombol Buka kasus Rina (10) dan Budi (E3) › unduh D5.1/D8.1/D8.2 | Status per kasus ("Potongan berjalan"/"Penyesuaian berjalan"/…); 4 KPI; tanpa data pelapor/uraian/pelanggaran; tanpa tab Pihak/Riwayat | | |
| E5 | HeidiSQL: `UPDATE dis_blokir SET akhir = CURDATE() WHERE id_kasus = (SELECT id_kasus FROM dis_kasus WHERE nomor_sumber = 'DEMO-DIS-07');` (kasus Budi sesudah E3) lalu di `backend`: `php spark disiplin:harian --dry-run` › `php spark disiplin:harian` › ulangi `php spark disiplin:harian` | Dry-run hanya melaporkan jumlah, tanpa menulis; run nyata membuka blokir + N11 ke terlapor/PIC/Biro Keuangan sekali; run ulang tanpa N11 ganda; keluaran tanpa NIP | | |
| E6 | PIC › Registrasi Temuan › terlapor "Rina" (PPPK), pelapor pegawai bernama › jalani sampai Tahap 5 hasil **Tidak terbukti**, tandai itikad buruk + catatan › Tahap 6 berita acara › selesai | Tahap 7–8 dilewati, langsung Tahap 9 jalur pemulihan; N12 ke terlapor | | |
| E7 | PIC › kasus 14 (Eko) › **Batalkan koreksi** (alasan, konfirmasi "Ya, batalkan koreksi") › kasus kembali Selesai › **Ajukan koreksi/pemulihan** › **Mulai koreksi/pemulihan** (dasar, hasil Ubah, pengganti) › unggah DK.1 (bernomor, bertanggal, PDF ≤ 5 MB) dan DK.2 › centang › **Simpan koreksi/pemulihan** | Batal mengembalikan keadaan semula; selesai: hukuman pengganti, blokir dihitung ulang, riwayat hukdis memakai nomor/tanggal dan lampiran DK.1, nilai lama di Jejak Audit, N12 | | |
| E8 | Login terlapor PNS › **Koreksi Data** › form Ajukan Koreksi Data: kasus 12, data "Riwayat disiplin" (kasus 12 sudah punya satu permohonan "Tanggal masa hukuman" dari seeder), isian tercatat/seharusnya/penjelasan, bukti PDF › kirim (konfirmasi "Ya, kirim"). Login PIC › **Tugas Saya** › tab **Permohonan koreksi data** › tombol Proses › "Tolak permohonan" dengan tanggapan kosong (ditolak) lalu dengan tanggapan (konfirmasi "Ya, tolak"); Proses permohonan seeder › "Selesai — data diperbaiki" | N03 ke PIC; N12 ke pemohon memuat alasan; tercatat di Jejak Audit | | |
| E9 | PIC › **Validasi Promosi/Mutasi** › cari "Budi" › jenis Promosi; lalu jenis Penugasan berisiko untuk "Hadi" (kasus 09) › **Catat hasil validasi** | Promosi: "Tidak dapat diproses" + teks pemberitahuan SK E.2.f; penugasan berisiko: "Dapat diproses dengan catatan", alasan tersimpan diawali "Peringatan: " | | |
| E10 | Super Admin › Disiplin › Pengaturan: ubah satu parameter (konfirmasi), nonaktifkan lalu aktifkan baris matriks Demo lewat ⋮, ubah satu jenis hukuman yang belum dipakai › **Jejak Audit** › saring jenis dan kata kunci | Urutan ⋮ sesuai AGENTS §1; setiap simpan lewat konfirmasi; perubahan tampil di Jejak Audit (hanya entitas `dis_*`, identitas pelapor disamarkan) | | |
| E11 | **Dashboard Disiplin** sebagai terlapor, Biro Keuangan, dan PIC; PIC › Unduh laporan (XLSX dan PDF); PIC › **Laporan Semester** › unduh | Terlapor/Biro Keuangan: versi anonim, angka 0–4 "<5", persen/median "—" bila < 5; PIC: angka asli, saringan unit; unduhan tercatat di Jejak Audit | | |

### 6.4 Non-fungsional (N1–N7)

| # | Langkah | Hasil yang diharapkan | Hasil | Catatan |
|---|---|---|---|---|
| N1 | DevTools (F12) › tab Network: buka Keputusan Saya (terlapor), Dashboard (terlapor), Kasus Berdampak Keuangan (Biro Keuangan), detail kasus (Biro Keuangan); periksa isi respons JSON | Tanpa identitas pelapor, uraian, pelanggaran (untuk K); angka 0–4 "<5" untuk G/K | | |
| N2 | Buka Notifikasi tiap akun uji (N03..N12) | Tanpa uraian/nama pelapor; N10 memuat dasar, tanggal, layanan diblokir, mekanisme koreksi data | | |
| N3 | Registrasi Temuan, panel tahap, Pengaturan dengan **keyboard saja** (Tab, Enter/Spasi, Esc, panah); arahkan kursor ke tombol ikon | Fokus selalu terlihat; tooltip berisi "<Aksi> <nama baris>"; tanpa tooltip bawaan peramban | | |
| N4 | Perkecil jendela ke ± 820 px: Daftar Kasus, Kasus Berdampak Keuangan, Detail Kasus, Keputusan Saya | Tabel punya area gulir sendiri, header kolom tetap, navbar tetap terlihat | | |
| N5 | Telusuri semua layar Disiplin | Tidak ada dropdown, pemilih tanggal, atau dialog bawaan peramban | | |
| N6 | Ubah jam komputer ke 23:30 WIB tanggal 30 Juni (atau kasus contoh yang diregistrasi tanggal itu) › Registrasi › Dashboard saringan Semester I/II | Kasus masuk Semester I; tanggal tampil WIB | | |
| N7 | Dua terminal: jalankan `php spark disiplin:harian` bersamaan | Run kedua keluar dengan kode ≠ 0 (kunci sibuk), tanpa tulis ganda | | |

## 7. Skenario fungsi tambahan

### 7.1 (a) Riwayat hukdis di Kepegawaian (K-26, CR-267)

Login **Super Admin** › menu **Daftar Pegawai** › buka pegawai › tab **Riwayat Hukdis** › **Tambah** (form "hukuman disiplin").

| # | Langkah | Hasil yang diharapkan | Hasil | Catatan |
|---|---|---|---|---|
| H1 | Pegawai **Rina Terlapor PPPK Demo** (PPPK): Tingkat Sedang, Jenis "Pemotongan Tunjangan Kinerja 25% Selama 6 Bulan", **Golongan kosong**, TMT SK (berbeda dari baris riwayat yang sudah ada), nomor/tanggal SK, aturan, alasan, unggah SK PDF › simpan | Tersimpan tanpa golongan; tanggal berakhir dihitung otomatis (TMT + 6 bulan) | | |
| H2 | Pegawai **Hadi Demo** (PNS): isian sama tetapi **Golongan kosong** › simpan | Ditolak di isian Golongan: "Golongan wajib diisi." | | |
| H3 | Pegawai **Hadi Demo** (PNS): Golongan diisi, Tingkat Ringan, Jenis "Teguran Lisan" (master tanpa masa sanksi), **Masa Hukuman diisi** (mis. "3 bulan"), **Tanggal Berakhir kosong** › simpan | Ditolak di isian Tanggal Berakhir: "Tanggal berakhir wajib diisi: jenis hukuman disiplin ini tidak memiliki masa sanksi." Catatan: untuk jenis yang punya masa sanksi di master (mis. Penurunan Jabatan 12 bulan), tanggal berakhir yang dikosongkan **dihitung otomatis** (TMT + masa), bukan ditolak; tanggal berakhir boleh kosong hanya bila riwayat ditulis oleh modul Disiplin (Tahap 7) | | |

### 7.2 (b) Koreksi NIP pegawai yang punya kasus (B-06)

| # | Langkah | Hasil yang diharapkan | Hasil | Catatan |
|---|---|---|---|---|
| K1 | Super Admin › Daftar Pegawai › **Hadi Demo** (`199010102015011908`, kasus 09) › menu "⋯" › **Koreksi NIP** › NIP baru fiktif `199010102015011999` › tinjau › Ya, koreksi | Koreksi berhasil | | |
| K2 | Login PIC › Daftar Kasus › kasus Hadi (09) › Detail; Kasus Berdampak Keuangan (Biro Keuangan) bila kasus itu masuk cakupan | Terlapor tampil dengan NIP baru; kasus, dokumen, dan riwayat tetap utuh (tabel `dis_*` ikut registri koreksi NIP, fase 8) | | |
| K3 | (Opsional) ulangi untuk **Budi Terlapor Demo** (punya akun): login dengan NIP baru | Username menjadi NIP baru dan kata sandi direset ke NIP baru (perilaku B-06, sesi lama dicabut); Keputusan Saya tetap menampilkan kasusnya | | |

## 8. Job harian `disiplin:harian`

```bash
php spark disiplin:harian --dry-run
php spark disiplin:harian --dry-run --tanggal 2026-12-01
php spark disiplin:harian
```

- `--dry-run`: hanya melaporkan blokir yang akan dibuka dan N11 yang akan dikirim, tanpa menulis.
- `--tanggal YYYY-MM-DD` (atau `--tanggal=YYYY-MM-DD`): tanggal lampau **hanya** bersama `--dry-run`; tanggal masa depan ditolak.
- Run nyata selalu memakai hari ini (WIB), butuh akun sistem integrasi (§3.3), idempoten, dan berkode keluar ≠ 0 bila ada kasus gagal
  atau job lain sedang berjalan.

## 9. Reset database demo

1. Hentikan `php spark serve` dan `npm run dev`.
2. HeidiSQL: `DROP DATABASE simpeg_v2_demo;` lalu `CREATE DATABASE simpeg_v2_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;`
3. Hapus folder berkas demo `backend/writable/uploads/lampiran/disiplin` (dan berkas lampiran riwayat demo di folder `lampiran` bila
   ingin bersih total).
4. Ulangi §3.3 dan §3.4.

## 10. Pemecahan masalah

| Gejala | Penyebab umum | Penyelesaian |
|---|---|---|
| `php spark serve` gagal: port 8080 terpakai | Aplikasi lain (mis. Apache Laragon/servis lain) memakai 8080 | Hentikan aplikasi itu, atau `php spark serve --port 8081` lalu samakan `app.baseURL` (`.env`) dan `VITE_API_BASE_URL` (`frontend/.env.local`) ke port itu, lalu jalankan ulang keduanya |
| Vite berjalan di 5174 (5173 terpakai) | Sesi `npm run dev` lain masih terbuka | Tutup sesi lain dan jalankan ulang; atau tambahkan origin yang dipakai ke `cors.allowedOrigins` (dipisah koma) lalu jalankan ulang backend |
| Peramban: galat CORS / login tidak bertahan | Origin frontend ≠ `cors.allowedOrigins`, atau campuran `localhost` dan `127.0.0.1` | Buka frontend persis di `http://localhost:5173`; samakan host di `.env` dan `.env.local` |
| Login gagal "kredensial salah" | Username bukan NIP, kata sandi salah, atau `MasterDataSeeder` belum dijalankan | Pakai NIP tabel §5; cek tabel `pengguna` di HeidiSQL |
| Login gagal karena captcha / galat 500 saat login | `auth.captchaDriver` masih `turnstile`, `CI_ENVIRONMENT` = `production`, atau `jwt.secret` < 32 karakter | Atur ketiganya sesuai §3.2, jalankan ulang backend |
| `Unknown database 'GANTI_nama_db_scratch'` | `.env` belum diubah | Isi `database.default.database = simpeg_v2_demo` |
| `Class "Tests\Support\Database\Seeds\…" not found` | `composer install --no-dev` | Jalankan `composer install` tanpa `--no-dev` |
| `DisiplinDemoSeeder ditolak: nama database …` | Nama database tidak mengandung `demo`/`test` | Pakai `simpeg_v2_demo` |
| `Duplicate entry` saat `MasterDataSeeder` | Seeder master dijalankan dua kali | Reset database (§9) |
| `Call to undefined function …` / `Class "IntlDateFormatter" not found` / galat unggah | Ekstensi PHP belum aktif (`intl`, `fileinfo`, `gd`, `zip`, `sodium`, `mysqli`) | Aktifkan di Laragon › Menu › PHP › Extensions; cek `php -m`; jalankan ulang terminal |
| Semua request API galat `FrameworkException` (zlib) | `zlib.output_compression` On | Matikan di php.ini (§1) |
| `npm ci` menolak versi Node | Node di luar `engines` | Pasang Node 24 LTS (≥ 24.22.1) |
| Menu Disiplin tidak tampil untuk PIC | Penugasan petugas belum ada | Jalankan `DisiplinDemoSeeder` atau tugaskan lewat Pengaturan › Petugas dan peran |
