# PRD Modul Disiplin v1.17 — Sistem Disiplin Terintegrasi (SIMPEG v2)

| Butir | Isi |
|---|---|
| Dokumen | `docs/disiplin/PRD_Disiplin.md` — acuan utama coder/agen AI modul Disiplin Terintegrasi |
| Versi | **v1.17 — BERLAKU** (lihat Lampiran D) |
| Status | **BERLAKU** sejak 09-12-2026: disetujui Sahisnu (pemilik produk, reviewer CR + DB Validator); register keputusan §12 dijawab Sahisnu 09-12-2026. Gerbang koding §0.1 butir PRD terpenuhi; berikutnya M0 lalu DBV-501 (§10) |
| Prinsip | **"Lingkup SK dulu"**: yang diminta SK Sesmen No. SK/116/2026 dibangun; selebihnya backlog [R §2]. **"Pakai yang ada"**: master dan riwayat hukdis, hari libur, `audit_logs`, notifikasi Inbox v2 + FCM, penyimpanan berkas, PDF/Excel dipakai ulang; hal yang belum ada (penugasan petugas modul, parameter tenggat, matriks kewenangan, kode alasan) menjadi milik modul [R §6] |
| Basis kode | Rujukan `path:baris` disusun pada `main` **`17d6cb0`**; dicek ulang di M0 pada `main` **`16c4d55`** (sudah di-merge ke `fitur/disiplin`); tiga rujukan frontend yang bergeser diperbarui (`docs/disiplin/M0_Laporan_Pemahaman.md` §2) |
| Acuan | (1) `docs/disiplin/RINGKASAN_KEPUTUSAN.md` (09-12-2026) [R]; (2) prototipe `docs/disiplin/prototipe/prototipe-disiplin-v31.html` (v31, berlaku sejak 15-12-2026, K-47; acuan alur dan isi, bukan tampilan) [P]; v28 (`prototipe-disiplin-v28.html`) disimpan sebagai riwayat; (3) kode SIMPEG v2 [V2]; (4) SK Sesmen No. SK/116/2026 dan peraturan pendukung (§Cara pakai 5). **Tidak ada legacy**: SIMPEG lama hanya punya menu Hukdis (`hr/rwy/hukdis`, Super Admin) |
| Scope | Modul **Sistem Disiplin Terintegrasi**: jalur Disiplin ASN 9 tahap, menu pegawai, petugas, dashboard, laporan semester, validasi promosi/mutasi, pengaturan, jejak audit. Jalur Kode Etik ditunda sampai arahan pimpinan (K-3 = B; §1) |
| Pelaksana | Satu jalur (agen Claude Code, sesi cloud) di branch `fitur/disiplin`; **Sahisnu (Biro SDMO)** = pemilik produk, reviewer CR, DB Validator, dan penjawab register §12 |
| Key | Dokumen: **MAKE-501** (folder), **MAKE-502** (PRD). Skema: **DBV-501** (DBV-502..549 cadangan). Task: **MAKE-503..MAKE-513** (§1.1, §3.1); MAKE-514..599 cadangan. Perbaikan review: `CR-###` nomor tim berikutnya |
| Sumber | `RINGKASAN_KEPUTUSAN.md` §1–§8; prototipe v31 (fungsi `needs()`, `req()`, `approve()`, `efektif()`, `applyKoreksi()`, konstanta `HUKDEF`, `PARDEF`, `KODE`, `DOCT`, `SRC`, `POLA`, `T1`, `MKDEF`, `MENU`, `dueInfo()`, `vBeranda()`, `vKeu()`, `vDashPeg()`, `perFilter()`); riset kode v2 09-12-2026 (Lampiran C); format `docs/fase8/PRD_Fase8_HaloSimpeg.md` |

## Cara pakai (WAJIB dibaca)

1. **Baca seluruh PRD ini sebelum menulis satu baris kode.** Laporan pemahaman (M0, §10) membuktikan pemahaman.
2. Urutan acuan bila bertentangan: **arahan Sahisnu terbaru** > **PRD ini** (setelah berlaku) > `RINGKASAN_KEPUTUSAN.md` >
   prototipe v31. Selisih prototipe yang sudah diketahui dicatat di Lampiran B; jangan meniru prototipe pada butir itu.
3. Hal yang **tidak tercakup** atau ambigu → **BERHENTI dan eskalasi ke Sahisnu** (reviewer CR). **DILARANG MENEBAK.**
4. **⛔** = titik tunggu / wajib dijawab. **◻ default** = usulan yang berlaku bila Sahisnu tidak menolaknya saat review PRD.
   **K-n** = butir register keputusan §12 yang wajib dijawab sebelum task yang bergantung padanya dikerjakan.
5. Label:
   - **[SK]** = diminta SK Sesmen No. SK/116/2026 (rujukan Diktum/Lampiran);
   - **[PP]** = diminta peraturan pendukung (PP 94/2021, PerBKN 6/2022, PP 79/2021, PP 53/2010, Permenparekraf 10/2024,
     Permenpar 4/2026, Kepmen SK/44/KP.06.00/MK/2022);
   - **[R]** = keputusan di `RINGKASAN_KEPUTUSAN.md` (rujukan bagian);
   - **[P]** = perilaku prototipe v31 (rujukan fungsi JS di `prototipe/prototipe-disiplin-v31.html`, mis. `[P needs()]`; sejak
     v1.10, K-47). Rujukan [P] di bagian yang ditulis sebelum v1.10 tetap berlaku: semua fungsi/konstanta v28 masih ada di v31;
   - **[V2]** = pola/konvensi SIMPEG v2 yang dipakai (rujukan `path:baris`);
   - **[I]** = inferensi penyusun PRD, wajib dikonfirmasi di M0 atau di review DBV.
   Modul ini **tidak punya padanan legacy** (SIMPEG lama hanya punya menu Hukdis `hr/rwy/hukdis` untuk Super Admin), sehingga
   label [K] Fase 1–8 tidak dipakai.
6. **Repo publik, data sangat sensitif.** Dokumen, kode, test, fixture, dan commit **DILARANG** memuat NIP/nama/NIK nyata,
   isi laporan atau dokumen kasus nyata, host/IP/URL server internal, kredensial, atau token. Data uji = sintetis (nama dan NIP
   pada prototipe juga sintetis, tetapi tidak disalin ke fixture; buat baru). Isi kasus disiplin, identitas pelapor, dan
   dokumen kasus **tidak pernah** masuk log aplikasi, antrean, payload push, atau chat agen.
7. **Hanya dokumen pada tahap ini.** PRD ini tidak disertai kode atau migration. Migration DBV-501 ditahan sampai dokumen DBV
   disetujui (Tahap 2 rencana kerja, `RINGKASAN_KEPUTUSAN.md` §8).

---

## 0. Gerbang & prasyarat

### 0.1 Gerbang koding

- **PRD ini harus v1.0** (register §12 dijawab Sahisnu, status "BERLAKU") sebelum task MAKE-503 dst. dimulai. Yang boleh
  sebelum itu: membaca PRD, laporan pemahaman M0 tanpa commit kode, dan menyusun dokumen DBV-501.
- **Skema dulu (Tahap 2):** dokumen `backend/docs/db-review/DBV-501-skema-disiplin.md` disusun dan **disetujui DB Validator
  (Sahisnu)** sebelum migration dibuat. Migration DBV-501 ditulis sesudah persetujuan, di branch `fitur/disiplin`.
- **Branch tunggal modul [R §1]:** semua pekerjaan di `fitur/disiplin` (dibuat dari `main` `17d6cb0`), tidak digabung ke
  `main` sampai seluruh irisan siap direview. Sinkron dengan `main` lewat merge `origin/main` ke `fitur/disiplin` (bukan rebase
  history yang sudah di-push). Penggabungan akhir mengikuti alur tim (§2.1).
- **Per irisan [R §8]:** irisan 1 (registrasi–verifikasi) → irisan 2 (pemeriksaan–keputusan) → irisan 3 (penyampaian–penutupan)
  → irisan 4 (dashboard, laporan, pengaturan). Pengaturan dasar yang dibutuhkan irisan 1 (petugas, parameter, jenis hukuman,
  kode alasan) dikerjakan lebih dulu sebagai fondasi (MAKE-503); layar pengaturan lengkap tetap di irisan 4.
- **Jalur Kode Etik** (alur Majelis sementara) **tidak dikerjakan** sampai ada arahan pimpinan (K-3 = B, §12).
- **Tanpa MySQL di sesi cloud [R §1]:** test DB berjalan di CI (`quality-gate.yml`, MySQL 8.0 + MariaDB 10.4). Gate lokal di sesi
  = PHPStan, CS-Fixer, frontend; PHPUnit dibaca dari hasil CI per SHA.

### 0.2 Prasyarat non-teknis

| ID | Kebutuhan | Pemilik | Menahan |
|---|---|---|---|
| PN-D1 | Nilai **P05** (unggah dokumen sejak tanggal dokumen) dan **P08** (lama setiap tahap) sebagai kebijakan internal Biro SDMO (K-1) | Sahisnu / Biro SDMO | Nilai awal seeder; tidak menahan koding (nilai dapat diubah Super Admin) |
| PN-D2 | **Isi matriks kewenangan** penetap ↔ pemutus keberatan dari Biro Hukum (K-2) | Biro Hukum lewat Sahisnu | Irisan 2 (pilihan pejabat di Tahap 4) dan irisan 3 (penerima keberatan); go-live |
| PN-D3 | **Arahan pimpinan jalur Kode Etik** dan sanksi moral (K-3) | Pimpinan lewat Sahisnu | Jalur Kode Etik (MAKE-51x, §1.1) |
| PN-D4 | **Sumber data kelulusan Pembelajaran Integritas** (platform pembelajaran): cara data masuk ke SIMPEG (K-13) | Sahisnu / pengelola platform | Validasi Promosi/Mutasi butir kelulusan (irisan 4) |
| PN-D5 | **Daftar awal petugas**: 2 PIC Disiplin (pegawai UserLevel 2 yang kini petugas Halo Simpeg) dan petugas Biro Keuangan [R §3] | Sahisnu | Go-live (diisi Super Admin lewat UI; tidak di-seed) |
| PN-D6 | Konfirmasi **daftar jenis hukuman awal** (PNS, PPPK, Kode Etik) termasuk label "menunggu PP Gaji dan Tunjangan" [R §5] | Sahisnu / Biro Hukum | Seeder DBV-501 (dapat diubah Super Admin sesudahnya) |
| PN-D7 | Tidak ada frame Figma [R §1]: tampilan mengikuti pola halaman SIMPEG v2 dan prototipe; setiap layar dicatat "tanpa frame Figma" di laporan (AGENTS.md §3.6) | — | Tidak menahan |

Kredensial dan alamat **tidak pernah** ditulis di repo atau chat agen.

---

## 1. Scope

### 1.1 Di dalam scope

Acuan lingkup: **SK Sesmen No. SK/116/2026** (perdagangan pengaruh, Diktum KEDUA a–f, Lampiran huruf C, E, F). Fitur yang tidak
diminta SK masuk backlog [R §2].

| Task | Judul | Inti | Irisan | Key |
|---|---|---|---|---|
| D-00 | PRD modul | Dokumen ini | — | MAKE-502 |
| D-01 | Skema modul | Tabel berawalan `dis_` (kasus, dokumen bervers, riwayat tahap, petugas, parameter, pelengkap jenis hukuman, matriks kewenangan, kode alasan, jenis dokumen, blokir, koreksi data, upaya administratif); seeder master awal; dokumen DBV | fondasi | **DBV-501** |
| D-02 | Fondasi BE | Penugasan petugas + pemeriksa akses, hitung hari kerja (hari libur SIMPEG), parameter tenggat, master pelengkap jenis hukuman, kode alasan, jenis dokumen, penomoran kasus, penyimpanan dokumen bervers | fondasi | MAKE-503 |
| D-03 | Registrasi & Verifikasi (BE) | Tahap 1–2: registrasi temuan, unggah D1.2/D1.3, verifikasi (lanjut/dihentikan/dialihkan/digabung), kewenangan, benturan kepentingan, D2.1–D2.3, buka kembali kasus tidak dilanjutkan | 1 | MAKE-504 |
| D-04 | Registrasi & Verifikasi (FE) | Tugas Saya, Daftar Kasus, Registrasi Temuan, Detail Kasus (tab Dokumen/Riwayat/Pihak) tahap 1–2, menu modul | 1 | MAKE-505 |
| D-05 | Pemeriksaan–Keputusan (BE) | Tahap 3–5: pemeriksaan + indikasi pidana + D3.1–D3.5 + ketentuan yang dilanggar terstruktur (saran SK Tabel 1); analisis (catatan, D4.1 opsional); keputusan (jenis hukuman dari master, D5.1) | 2 | MAKE-506 |
| D-06 | Pemeriksaan–Keputusan (FE) | Panel tahap 3–5 | 2 | MAKE-507 |
| D-07 | Penyampaian–Penutupan (BE) | Tahap 6–9: penyampaian + tanggal efektif hari kerja ke-15/10 + masa keberatan 14 HK + upaya administratif; eksekusi SDM: **tulis riwayat hukdis otomatis** + pemblokiran; eksekusi keuangan; penutupan + nomor arsip; koreksi/pemulihan; Keputusan Saya, catat pengajuan keberatan, Koreksi Data; job harian buka blokir | 3 | MAKE-508 |
| D-08 | Penyampaian–Penutupan (FE) | Panel tahap 6–9, koreksi/pemulihan, menu pegawai (Keputusan Saya, Catat pengajuan, Koreksi Data), tampilan hanya baca Biro Keuangan | 3 | MAKE-509 |
| D-09 | Dashboard, laporan, validasi, notifikasi, audit (BE) | Dashboard (angka < 5 disamarkan untuk pegawai), unduh laporan statistik anonim, Laporan Semester (PDF/Excel), Validasi Promosi/Mutasi, katalog notifikasi N-xx, Jejak Audit modul | 4 | MAKE-510 |
| D-10 | Dashboard, laporan, pengaturan (FE) | Layar irisan 4 + Pengaturan (Parameter tenggat, Petugas dan peran, Jenis hukuman, Matriks kewenangan, Kode alasan dan jenis dokumen) + Jejak Audit | 4 | MAKE-511 |
| D-11 | Jalur Kode Etik (sementara) | Alur Majelis (Tahap 3–7 versi Kode Etik, D4.3, D6.4, sanksi moral, centang manual riwayat + D7.1) | setelah K-3 | MAKE-512 (dicadangkan) |
| D-12 | Penutup | QA Lapis 1 modul, README modul, laporan akhir, catatan deploy (job harian, parameter), penggabungan ke `main` | penutup | MAKE-513 |

Nomor MAKE-514..MAKE-599 dan DBV-502..DBV-549 dicadangkan untuk perubahan lanjutan (mis. ALTER skema irisan berikutnya bila
review DBV-501 memecah skema, atau CR modul). Nomor perbaikan hasil review mengikuti aturan `AGENTS.md` §2 (`CR-###` tim).

### 1.2 DI LUAR scope

| Di luar scope | Milik / alasan | Catatan |
|---|---|---|
| Pengaduan oleh pegawai di aplikasi | WBS Kemenpar [R §2] | Semua laporan dan temuan diregistrasi PIC Disiplin di "Registrasi Temuan"; WBS hanya pilihan sumber pertama |
| Pertanyaan pegawai seputar disiplin | Halo Simpeg [R §2] | Modul ini tidak menulis `disiplin_ticket(_msg)` (tabel Halo Simpeg; namanya warisan DBV-022) |
| Peran Verifikator (ajukan/setujui/kembalikan) | Dihapus [R §3] | PIC menyelesaikan setiap tahap sendiri; prototipe masih memuat sisa alur ini (Lampiran B) |
| Peran Monitoring/Inspektorat | Dihapus [R §3] | Inspektorat cukup melihat Dashboard (K-15) |
| Retensi/penghapusan arsip di aplikasi | [R §4 tahap 9] | Penghapusan bila perlu dilakukan Super Admin langsung di database |
| Kartu "Keadilan dan Konsistensi sanksi" dan unsur Pembelajaran Integritas lain di dashboard | [R §5] | Pembelajaran Integritas punya platform sendiri |
| Indikator kelulusan Pembelajaran Integritas di Laporan Semester | [R §5] | — |
| Pengelolaan hari libur di modul | [R §5] | Memakai Master Data › Hari Libur yang sudah ada |
| Parameter P06 (batas persetujuan verifikator) dan P10 (batas kelengkapan pelapor) | Dihapus [R §5] | Ikut gugur bersama peran Verifikator dan permintaan kelengkapan |
| Permintaan kelengkapan berkas ke pelapor, pemeriksaan oleh orang kedua, tabel nama tim pemeriksa ber-riwayat | Usulan backlog [R §7.6] (K-6) | Susunan tim cukup di D2.2; perubahan tim = versi baru D2.2 alasan K04 |
| Integrasi I-DIS BKN | K-4 | Usulan: backlog |
| Tanda tangan elektronik BSrE untuk keputusan | "Dipertimbangkan" [R §6] (K-16) | Usulan: backlog; D5.1 diunggah sebagai PDF bertanda tangan |
| Pemotongan tunjangan kinerja di aplikasi penggajian/rekap Tukin | Biro Keuangan | Modul mencatat periode dan nilai realisasi (D8.2), tidak menghitung atau memotong Tukin |
| Perubahan `App\Constants\Role` | [R §3] | Petugas = data penugasan, bukan role baru |
| Koreksi manual riwayat hukdis | Menu Hukuman Disiplin Super Admin yang sudah ada [R §4 tahap 7] | Modul tidak mengubah layar itu (K-24 untuk koreksi lewat modul) |
| Kanal email dinas | Belum ditetapkan (K-8) | Usulan: backlog |

---

## 2. Aturan proyek & best practice kode (WAJIB)

### 2.1 Commit, key, branch, gate

- **Branch:** semua commit modul di `fitur/disiplin` [R §1]. Tidak membuat branch per task kecuali Sahisnu meminta; bila dibuat,
  namanya `fitur/disiplin-<key>-<ringkas>` dari `fitur/disiplin` dan digabung kembali ke `fitur/disiplin`.
- **Pesan commit** Bahasa Indonesia `feat(disiplin): MAKE-5xx …`, `fix(disiplin): CR-### …`, `docs(disiplin): …`, skema
  `feat(db): DBV-501 …`. **Tanpa** penyebutan AI/tool dan **tanpa** trailer `Co-Authored-By` (AGENTS.md §2).
- **Key:** task baru = MAKE-503..MAKE-599 (blok modul); skema = DBV-501..DBV-549; perbaikan hasil review/QA = `CR-###` nomor
  tim berikutnya (bukan blok modul) sesuai AGENTS.md §2.
- **Skema:** migration baru saja (berkas `backend/app/Database/Migrations/…_*Disiplin*.php`); migration yang sudah ada di `main`
  tidak diedit; perubahan tabel bersama (mis. `inbox`, K-25) = migration ALTER tersendiri dalam DBV-501. Dokumen
  `backend/docs/db-review/DBV-501-skema-disiplin.md` mengikuti format DBV-028.
- **Gate:** gate cepat lokal per commit kode (PHPStan level 5 + CS-Fixer, `npm run check` bila FE berubah); PHPUnit dan gate
  penuh dari CI `quality-gate.yml` per SHA push (MySQL tidak ada di sesi cloud). Commit yang hanya dokumen tidak memicu CI.
- **Penggabungan ke `main`** mengikuti alur tim [R §1]: karena modul memuat DBV, PR `[CR][DBV]` dari `fitur/disiplin`, DB
  Validator (Sahisnu) review, reviewer CR (Sahisnu) merge; SHA yang di-merge = SHA yang hijau di CI. Tidak menambah proteksi
  branch.
- Lapor setiap push (SHA + run CI) kepada Sahisnu.

### 2.2 Best practice modul Disiplin

| No | Aturan | Alasan |
|---|---|---|
| BPD-1 | **Akses di service, bukan controller/UI** (FD-26): satu kelas `AksesKasus` memutuskan apakah akun boleh melihat/mengubah kasus dan field mana yang dikirim; kasus yang tidak boleh dilihat → 404; petugas nonaktif → 403 `bukan_petugas_aktif` | Data disiplin = data pribadi sensitif; pola `AksesTiket` Halo Simpeg (`backend/app/Libraries/HaloSimpeg/AksesTiket.php:60-183`) |
| BPD-2 | **Respons per peran berbeda bentuk.** Biro Keuangan dan Pegawai menerima DTO terbatas (FD-06, §6.1); identitas pelapor/saksi tidak pernah dikirim kepada terlapor maupun Biro Keuangan | SK C (kerahasiaan pelapor); [P `vDetail()`] |
| BPD-3 | **Kelengkapan tahap di satu tempat**: kelas `SyaratTahap` mengembalikan daftar isian dan dokumen yang kurang; dipakai endpoint kasus (untuk ditampilkan) dan endpoint selesaikan tahap (untuk menolak) | Satu sumber kebenaran; [P `needs()`, `req()`] |
| BPD-4 | **Transisi tahap dalam satu transaksi** dengan kunci baris kasus (`SELECT … FOR UPDATE`) dan pemeriksaan `tahap` yang diharapkan (409 `tahap_berubah` bila sudah dilanjutkan pihak lain) | Dua PIC dapat membuka kasus yang sama |
| BPD-5 | **Hari kerja dari satu helper** `HariKerjaDisiplin` (murni, menerima daftar libur dari `service('hariLiburService')->tanggalLibur()`): `tambah(tanggal, n)`, `selisih(a, b)`; tidak membuat daftar libur sendiri | FD-10; v2 belum punya helper "tambah N hari kerja" (yang ada: `HitungLamaCuti::hariKerja()` `backend/app/Libraries/Layanan/Cuti/HitungLamaCuti.php:47`, `Presensi/Tukin/HariKerja.php:35`) |
| BPD-6 | **Dokumen privat, diunduh lewat endpoint ber-otorisasi** (BPD-1), `Content-Disposition: attachment`, `nosniff`, `Cache-Control: private, no-store`; berkas lewat `service('storageAdapter')` + `ValidasiBerkas` (isi dicek, bukan hanya ekstensi); path tidak pernah dikirim ke klien; berkas yang tersimpan sebelum transaksi gagal dibereskan `PenjagaBerkas` | ADR-038 (unggahan v2 privat); pola `TbController::lampiran` dan `TiketService::lampiran` |
| BPD-7 | **Audit lengkap:** semua tulis lewat model turunan `BaseAuditableModel` (→ `audit_logs`); tindakan non-CRUD (selesaikan tahap, unduh dokumen, unduh laporan, lihat identitas pelapor) dicatat lewat `writeAudit()` / `AuditLogModel::record()` dengan entitas `dis_*` | ADR-011/012; Jejak Audit modul (§7) membaca entitas berawalan `dis_` |
| BPD-8 | **Tidak ada isi kasus di log/antrean/push.** Payload push dan judul notifikasi hanya nomor kasus + kalimat umum ("Keputusan disiplin tersedia di Keputusan Saya"); uraian, nama pelapor, dan pasal tidak masuk payload | Privasi; pola BP8-6/BP8-15 Fase 8 |
| BPD-9 | **Notifikasi sesudah commit** (antre push lewat queue `push`), kegagalan antre tidak menggagalkan transaksi bisnis | ADR-013; pola `NotifikasiService::enqueuePush()` |
| BPD-10 | **GET tidak mengubah data** (mis. penanda "keputusan dilihat" lewat `POST`) | Pola BP8-7 Fase 8 |
| BPD-11 | **Waktu:** stempel UTC diisi aplikasi; tanggal bisnis (tanggal dokumen, efektif, batas) bertipe `DATE` tanpa zona; perhitungan tanggal FE memakai komponen kalender lokal (tanpa `toISOString()`) | CR-086; AGENTS.md §3.1 |
| BPD-12 | **Query builder/binding saja**, teks polos ter-escape (tanpa HTML) | Keamanan dasar |
| BPD-13 | **Tabel daftar:** paginasi server (`{items, total, page, per_page}`), kolom Aksi sesuai AGENTS.md §1 (daftar kasus = satu aksi "Buka" → tombol ikon; tabel kelola Pengaturan → menu ⋮) | AGENTS.md §1 |
| BPD-14 | **UI** hanya komponen `frontend/src/shared/ui` (`UiSelect`, `UiTextField` date/month, `UiFileField`, `UiRadioGroup`, `UiCheckbox`, `UiTooltip`, `UiExportMenu`, `UiDrawer`, `UiChip`, `UiSortableTh`, `RowActionsMenu`, `ConfirmDialog`); halaman daftar memakai `page-fill` + `table-fill` | AGENTS.md §3 |
| BPD-15 | **Riwayat hukdis hanya lewat kontrak riwayat yang ada** (`RiwayatServiceInterface`), bukan insert langsung ke `riwayat_hukdis`, agar snapshot `pegawai_hukdis`, pemicu SIMAPI, dan audit tetap berjalan | `backend/app/Interfaces/Kepegawaian/RiwayatServiceInterface.php:51`; `Libraries/Kepegawaian/Riwayat/Definisi/Hukdis.php:121-130` |
| BPD-16 | **Kualitas:** PHPStan level 5, PHP-CS-Fixer, ESLint/vue-tsc, satu test per AC; README kontrak per folder (`Controllers/Api/Disiplin`, `Libraries/Disiplin`, `Models/Disiplin`, `features/disiplin`) | AGENTS.md §2 |

---

## 3. Pembagian kerja & anti-tabrakan

Pelaksana: **satu jalur** (agen Claude Code di sesi cloud, branch `fitur/disiplin`) dengan Sahisnu sebagai reviewer CR + DB
Validator [R §1]. Urutan per irisan BE → FE (§10); FE suatu irisan mulai setelah kontrak API irisan itu dibekukan di README
`backend/app/Controllers/Api/Disiplin/README.md`. Bila Sahisnu menambah pelaksana kedua (BE/FE paralel), pembagian berkas di
bawah dipakai sebagai batas.

| Bagian | Berkas milik modul (baru) |
|---|---|
| **Skema** | `backend/app/Database/Migrations/*Disiplin*.php`, seeder master awal `backend/app/Database/Seeds/Disiplin*Seeder.php`, `backend/docs/db-review/DBV-501-skema-disiplin.md` |
| **BE** | `backend/app/Config/RoutesDisiplin.php`, `backend/app/Config/Disiplin.php` (batas berkas, throttle, ambang samaran), `backend/app/Controllers/Api/Disiplin/*`, `backend/app/Libraries/Disiplin/*`, `backend/app/Models/Disiplin/*`, `backend/app/Commands/Disiplin/*` (job harian), `backend/app/Views/pdf/disiplin/*`, test `backend/tests/Disiplin/*`, `backend/tests/database/Disiplin/*`, fixture `backend/tests/_support/Disiplin/*` |
| **FE** | `frontend/src/features/disiplin/*` (routes, roles, types, schemas, services, views, components, composables, stores, `__tests__`, README) |
| **Dokumen** | `docs/disiplin/*`, progres `backend/docs/progress/09-Disiplin.md` (baru) |

**Berkas BERSAMA — hanya ADITIF, commit TERPISAH, disebut di laporan:**

| Berkas | Perubahan | Task |
|---|---|---|
| `backend/app/Config/Routing.php` (`$routeFiles`) | satu baris `RoutesDisiplin` | MAKE-503 |
| `backend/app/Config/Services.php` | binding service modul (mis. `aksesKasusDisiplin`, `statusBlokirDisiplin`) | MAKE-503 |
| `backend/tests/feature/KontrakMatriksRoleTest.php` | baris endpoint `disiplin/*` + prefiks cakupan | MAKE-503 dst. |
| Migration ALTER `inbox` (`chk_inbox_modul` + `'disiplin'`) | K-25 = A | DBV-501 |
| `frontend/src/router/index.ts` | satu import `disiplinRoutes` | MAKE-505 |
| `frontend/src/shared/layouts/nav.config.ts` | grup menu "Disiplin Terintegrasi" (§6.2) | MAKE-505 |
| `frontend/src/shared/layouts/navBadge.ts` + `RedesignShell.vue` | saring menu petugas sesudah `buildNav` (pola `saringAksesApproval` `navBadge.ts:58-71`, `RedesignShell.vue:220`) | MAKE-505 |
| `frontend/src/features/auth/stores/auth.store.ts` `clearSession()` | satu panggilan reset store modul | MAKE-505 |
| `backend/app/Libraries/Kepegawaian/Riwayat/Definisi/Hukdis.php` | K-26 = A: CR kecil, commit terpisah (`id_pangkat` opsional untuk PPPK; penulisan dengan konteks akun sistem) | MAKE-508 |

**DILARANG disentuh:** migration yang sudah di `main`; `App\Constants\Role`; tabel/kode Halo Simpeg (`disiplin_ticket*`,
`Libraries/HaloSimpeg/*`); layar dan aturan menu Hukuman Disiplin (Definisi `Hukdis` di luar baris K-26); `HariLiburService`
dan master hari libur (dipakai, tidak diubah); `Libraries/Presensi/Tukin/*` dan `penyesuaian_tukin` (K-27).

### 3.1 Paket × key × irisan

| Urut | Paket | Key | Isi | Menunggu | Status |
|---|---|---|---|---|---|
| 0a | Folder dokumen | MAKE-501 | `docs/disiplin/README.md`, `RINGKASAN_KEPUTUSAN.md` | — | ✔ `fitur/disiplin` `da0925f` |
| 0b | PRD | MAKE-502 | dokumen ini + salinan prototipe | — | ✔ `fitur/disiplin` (BERLAKU sejak v1.0; terkini v1.14) |
| 1 | Skema | DBV-501 | dokumen DBV + migration + seeder master awal (§7.1) | PRD v1.0; ⛔ persetujuan dokumen DBV | ✔ `fitur/disiplin` |
| 2 | Fondasi BE | MAKE-503 | §7.2 | DBV-501 di `fitur/disiplin` | ✔ `fitur/disiplin` |
| 3 | Irisan 1 BE | MAKE-504 | §7.3 | MAKE-503 | ✔ `fitur/disiplin` |
| 4 | Irisan 1 FE | MAKE-505 | §7.4 | kontrak MAKE-504 beku | ✔ `fitur/disiplin` |
| 5 | Irisan 2 BE | MAKE-506 | §7.5 | MAKE-504; K-2 untuk data matriks (tidak menahan kode) | ✔ `fitur/disiplin` |
| 6 | Irisan 2 FE | MAKE-507 | §7.6 | kontrak MAKE-506 beku | ✔ `fitur/disiplin` |
| 7 | Irisan 3 BE | MAKE-508 | §7.7 | MAKE-506 (K-12, K-24, K-25, K-26 sudah diputuskan) | ✔ `fitur/disiplin` |
| 7b | Sisa BE irisan 3 (K-55) | MAKE-516 | §7.7, §7.8 | MAKE-508; kontrak API dibekukan di README sebelum koding | ✔ `fitur/disiplin` |
| 8 | Irisan 3 FE (murni FE) | MAKE-509 | §7.8 | MAKE-516 selesai, kontrak MAKE-508 + MAKE-516 beku | ✔ `fitur/disiplin` |
| 9 | Irisan 4 BE | MAKE-510 | §7.9 | MAKE-508 (K-13 = C sekarang, A bila data tersedia) | ✔ `fitur/disiplin` |
| 10 | Irisan 4 FE | MAKE-511 | §7.10 | kontrak MAKE-510 beku | ✔ `fitur/disiplin` |
| 11 | Jalur Kode Etik | MAKE-512 | §7.11 | K-3 = B: ditunda sampai arahan pimpinan | dicadangkan |
| 11b | Prinsip "mencatat kenyataan" (K-58) | MAKE-517, DBV-511..513, CR STREAM 2 dan 3 | PRD v1.13; DBV seed keuangan, penandatangan definitif, alasan tanggal efektif; kode B–J | DBV-511..513 APPROVE WS-2 (28-12-2026) | ✔ `fitur/disiplin` (CR-409..412, `2aefe6e6`) |
| 12 | Penutup | MAKE-513 | QA Lapis 1, README, laporan akhir, catatan deploy, PR ke `main` | 1–10 | 📝 dokumen siap (Checklist QA, README modul, Laporan Akhir, catatan deploy §1p, draf PR #49); menunggu sinkron `main` dan review Sahisnu |

---

## 4. Glosarium

| Istilah | Arti |
|---|---|
| Kasus | Satu dugaan pelanggaran atas **satu terlapor** yang diregistrasi PIC Disiplin; bernomor `DT-<tahun>-<urut 4 digit>` [P `newId()`] (K-9) |
| Terlapor | Pegawai Kemenpar (PNS, CPNS, atau PPPK) yang dilaporkan; dipilih dari data pegawai SIMPEG |
| Pelapor | Pegawai (dipilih dari SIMPEG), bukan pegawai (nama/kontak diisi manual), atau anonim [P `vRegistrasi()`]; identitasnya dirahasiakan dari unit lain dan dari Biro Keuangan |
| Sumber informasi | Tujuh jenis sumber SK Lampiran C.1.a: kanal pelaporan pelanggaran (WBS Kemenpar), pengaduan masyarakat, laporan atasan, hasil audit/pengawasan, informasi aparat penegak hukum, temuan kepegawaian, hasil pemantauan sistem [P `SRC`] |
| Jalur penanganan | **Disiplin ASN** (alur 9 tahap) atau **Kode Etik dan Kode Perilaku** (alur Majelis, sementara) [R §2] |
| Tahap | Satu dari 9 tahap jalur Disiplin ASN: 1 Registrasi, 2 Verifikasi, 3 Pemeriksaan, 4 Analisis Kepegawaian dan Hukum, 5 Keputusan, 6 Penyampaian, 7 Eksekusi SDM, 8 Eksekusi Keuangan, 9 Penutupan [P `ST`] |
| Menyelesaikan tahap | Tindakan PIC "Selesai, lanjut ke tahap berikutnya" (dengan `ConfirmDialog`) setelah isian dan dokumen wajib lengkap; tanpa persetujuan pihak lain [R §3, §4] |
| Kode dokumen (Dx.y) | Jenis dokumen kasus per tahap, mis. D1.2 Dokumen sumber, D2.2 Surat tugas pemeriksaan, D5.1 Keputusan pejabat yang berwenang (daftar lengkap §7, Lampiran A) [P `DOCT`] |
| Versi dokumen | Unggahan baru atas kode dokumen yang sama; versi lama tetap tersimpan, versi terbaru aktif; wajib kode alasan K02/K03/K04 [P modal `upload`] |
| Kode alasan | Kode tetap untuk hasil verifikasi dan penggantian versi: H01–H04 (dihentikan), A01–A02 (dialihkan), G01 (digabung), K02–K04 (versi dokumen) [P `KODE`] |
| Pola perbuatan (Tabel 1) | 13 pola perdagangan pengaruh pada SK Tabel 1 + kode 0 "Di luar Tabel 1 (lainnya)" dengan uraian perbuatan wajib (K-46, DBV-505); dipakai sebagai saran ketentuan yang dilanggar [P `POLA`, `T1`]. Tabel 1 hanya alat bantu identifikasi awal: modul menangani **semua** pelanggaran disiplin |
| Ketentuan yang dilanggar | Daftar terstruktur (peraturan, pasal, ayat, huruf) yang dirangkai menjadi teks diktum; saran otomatis dari pola Tabel 1 sesuai status terlapor [P `ketSaran()`, `ketDiktum()`] |
| Jenis hukuman | Baris master jenis hukuman (PNS / PPPK / Kode Etik) dengan atribut modul: dasar, masa (bulan), persen potongan tunkin, upaya administratif, blokir KGB + kenaikan pangkat, blokir promosi/mutasi, dampak keuangan [P `HUKDEF`; R §5] |
| Hari kerja (HK) | Hari Senin–Jumat yang bukan hari libur pada Master Data › Hari Libur SIMPEG [R §5; P `addWork()`] |
| Tanggal efektif | Hari kerja ke-15 (PNS/CPNS) atau ke-10 (PPPK) sejak keputusan diterima terlapor, kecuali upaya administratif memutus lain [R §4 tahap 6; PP PerBKN 6/2022 Ps 50; Permenparekraf 10/2024 Ps 26] |
| Masa keberatan | 14 hari kerja sejak keputusan diterima (P07) [PP 79/2021] |
| Upaya administratif | Keberatan (kepada pejabat pemutus menurut matriks kewenangan) atau banding administratif (kepada BPASN) [PP 79/2021] |
| Matriks kewenangan | Pasangan pejabat penetap keputusan ↔ pejabat pemutus keberatan; dikelola Super Admin, isi ditetapkan Biro Hukum (K-2) |
| Pemblokiran | Penanda bahwa KGB + kenaikan pangkat dan/atau promosi/mutasi terlapor tertahan sejak tanggal efektif sampai masa hukuman berakhir; dibuka otomatis [R §4 tahap 7] |
| Parameter tenggat | P02, P03, P04, P05, P07, P08, P09 (nilai dalam HK, kecuali P09 = tanggal dalam bulan) [R §5; P `PARDEF`] |
| Petugas | Pegawai (UserLevel 2) yang ditugaskan Super Admin sebagai **PIC Disiplin** atau **Petugas Biro Keuangan (hanya baca)**; berstatus aktif/nonaktif [R §3] |
| Koreksi/pemulihan | Perubahan atas keputusan yang sudah efektif karena putusan keberatan/banding, putusan pengadilan, atau pembatalan pejabat; dikerjakan langsung oleh PIC (DK.1, DK.2) [R §4; P `applyKoreksi()`] |
| Koreksi data | Permohonan pegawai atas data disiplin/pemblokiran/potongan yang tidak sesuai keputusan; diselesaikan PIC dalam P03 HK [SK E.2.f; P `vKoreksiData()`] |
| Buka kembali | Membuka lagi kasus yang **tidak dilanjutkan** karena ada bukti/informasi baru; kembali ke Tahap 2 [P `approve()` tipe `buka`] |
| Nomor arsip | `ARS-DIS-<tahun>-<urut>` diberikan saat kasus ditutup atau tidak dilanjutkan [P `approve()`] |
| Riwayat hukdis | Riwayat hukuman disiplin pegawai SIMPEG v2 (menu Hukuman Disiplin, Super Admin); diisi otomatis oleh modul pada Tahap 7 [R §4, §6] |
| Penyamaran angka | Angka dashboard < 5 ditampilkan "< 5" bagi peran Pegawai [R §5; P `mask()`] |

---

## 5. Keputusan

### 5.1 Keputusan yang SUDAH berlaku (diwarisi, tidak dibuka ulang)

| ID | Isi | Sumber |
|---|---|---|
| G-06 / DBV-005 | Master `tingkat_hukdis` dan `jenis_hukdis` (kolom `masa_sanksi_bulan`, status 1/2/10, hapus lunak), dikelola Super Admin lewat Master Data generik; tanpa baris seed di migration | `backend/docs/db-review/G-06-diklat-hukdis-konket-tanda-jasa-schema.md`; migration `2026-09-25-120000_CreateDiklatHukdisKonketTandaJasa.php:106-133` |
| B-14 / DBV-013 | Riwayat `riwayat_hukdis` (30 kolom [K]) + snapshot `pegawai_hukdis`; ditulis lewat mesin riwayat generik (`RiwayatEngine`, definisi `Hukdis`); akses lihat/tambah/ubah role 1 dan 3, hapus role 1; **pegawai tidak melihat riwayat hukdisnya sendiri**; lampiran SK wajib (`jenis_rwy` 7, maks 5 MB) | `backend/app/Libraries/Kepegawaian/Riwayat/Definisi/Hukdis.php:70-139`; `docs/fase3/MATRIKS_ROLE_MODUL_B.md:58` |
| DBV-022 | `disiplin_ticket(_msg)` = tiket Halo Simpeg (rename `inbox` legacy); **bukan** kasus disiplin | `2026-10-26-100500_CreateDisiplinTicketFase4.php:17-18` |
| ADR-011/012 | Semua tulis lewat `BaseAuditableModel` → `audit_logs` | `backend/app/Models/BaseAuditableModel.php` |
| ADR-037 | Job berkala = command `php spark <nama>` + crontab sistem (`flock`) + `GET_LOCK`, kode keluar bermakna | `docs/adr/ADR-037-penjadwalan-job.md` |
| ADR-032/033 | Excel = PhpSpreadsheet; PDF = TCPDF lewat `PdfRendererInterface` | `docs/adr/ADR-032-*`, `ADR-033-*` |
| CR-086 | Sesi DB UTC; stempel diisi aplikasi; tampilan WIB | `App\Database\MySQLi\Connection` |
| AGENTS.md §1, §3, §4 | Aksi baris ⋮ / tombol ikon; komponen custom `shared/ui`; test DB `DatabaseTestCase` | `AGENTS.md` |
| Status 1/2/10 | Konvensi status tabel v2 (1 Aktif, 2 Tidak Aktif, 10 Dihapus), collation `utf8mb4_unicode_ci` | `AGENTS.md` §2 |
| [R] seluruhnya | Keputusan `RINGKASAN_KEPUTUSAN.md` per 09-12-2026 (§2–§6) | `docs/disiplin/RINGKASAN_KEPUTUSAN.md` |

### 5.2 Keputusan modul Disiplin

Kolom Status: **✔ [R]** = sudah diputus di `RINGKASAN_KEPUTUSAN.md`; **◻** = usulan penyusun, berlaku bila tidak ditolak saat
review PRD; **⛔ K-n** = menunggu jawaban register §12.

| ID | Keputusan | Label | Status |
|---|---|---|---|
| FD-01 | **Dua jalur penanganan**: Disiplin ASN (9 tahap) dan Kode Etik dan Kode Perilaku (alur Majelis sementara). Jalur dipilih di Tahap 2. Irisan 1–4 hanya membangun jalur Disiplin ASN; pilihan "Kode Etik" di Tahap 2 tampil **disabled** dengan tooltip "Menunggu arahan pimpinan" sampai MAKE-512 | [R §2]+[I] | ✔ K-3 (B: jalur Kode Etik ditunda) |
| FD-02 | **Tidak ada pengaduan oleh pegawai di modul.** Semua laporan/temuan diregistrasi PIC di Registrasi Temuan; sumber = 7 jenis SK C.1.a (WBS hanya keterangan pada sumber pertama) | [R §2, §4]; [SK C.1.a] | ✔ [R] |
| FD-03 | **Peran = penugasan data, bukan role.** PIC Disiplin dan Petugas Biro Keuangan adalah akun pegawai (UserLevel 2) yang ditugaskan Super Admin di tabel modul `dis_petugas` (pola Petugas Layanan / Halo Simpeg); `Role.php` tidak diubah; petugas nonaktif kehilangan akses menu petugas seketika (diperiksa di setiap request) | [R §3]; [V2 pola petugas] | ✔ [R] |
| FD-04 | **Tanpa Verifikator dan tanpa persetujuan berjenjang.** Setiap tahap diselesaikan PIC sendiri; tidak ada status Diajukan/Dikembalikan; tidak ada P06 | [R §3, §5] | ✔ [R] |
| FD-05 | **Semua PIC aktif melihat dan mengerjakan semua kasus** (tidak ada penugasan kasus per PIC). "Tugas Saya" = semua kasus aktif yang perlu ditindak, diurut tenggat; pelaksana setiap penyelesaian tahap dicatat | [P `vTugas()`]+[I] | ◻ |
| FD-06 | **Biro Keuangan hanya baca** dan hanya kasus yang berdampak keuangan sejak Tahap 6 (menurut isian per kasus "Berdampak keuangan?" Tahap 5, K-58 butir E), dengan data minimum: terlapor, jenis hukuman, tanggal efektif, nomor keputusan, dokumen D5.1/D8.1/D8.2. Identitas pelapor/saksi dan dokumen tahap 1–4 **tidak** dikirim API (bukan sekadar disembunyikan di UI) | [P `readable()`, `vDetail()`] | ◻ |
| FD-07 | **Setiap tombol simpan/lanjut memakai `ConfirmDialog`**, kecuali bila isian belum lengkap (tombol disabled + daftar kekurangan "Lengkapi: …") | [R §4] | ✔ [R] |
| FD-08 | **Kelengkapan tahap diperiksa di backend** (daftar isian wajib + dokumen wajib per tahap, §7); FE hanya menampilkan. Menyelesaikan tahap yang belum lengkap → 422 `tahap_belum_lengkap` + daftar butir | [P `needs()`, `req()`]+[I] | ◻ |
| FD-09 | **Dokumen bervers.** Unggah ulang kode dokumen yang sama = versi baru (versi lama tidak dihapus); wajib kode alasan K02/K03/K04 bila sudah ada versi; berkas PDF/JPG/PNG maks **10 MB**, isi dicek (tanda tangan berkas), metadata nomor, tanggal, penandatangan | [P modal `upload`, `checkFile()`] | ✔ K-17 |
| FD-10 | **Hari kerja** dihitung dari Senin–Jumat dikurangi Master Data › Hari Libur SIMPEG; tidak ada daftar libur modul | [R §5] | ✔ [R] |
| FD-11 | **Tanggal efektif** = hari kerja ke-15 (PNS/CPNS) atau ke-10 (PPPK) sejak keputusan **diterima** terlapor (tanggal penyampaian bila hadir, tanggal tanda terima bila dikirim); bila ada upaya administratif, efektif mengikuti tanggal berlaku putusan; putusan "tidak dapat diterima" → kembali ke rencana semula. **K-58 butir F:** nilai ini hanya isian awal; PIC dapat menetapkan tanggal lain sesuai dokumen, dengan alasan wajib + peringatan bila berbeda dari hitungan (DBV-513) | [R §4]; [PP PerBKN 6/2022 Ps 50, Permenparekraf 10/2024 Ps 26, PP 94/2021 Ps 38] | ✔ [R] |
| FD-12 | **Masa keberatan 14 HK (P07)** sejak diterima; tahap 6 tidak dapat ditetapkan efektif sebelum masa berakhir kecuali ada pengajuan yang sudah diputus atau jenis hukuman tanpa upaya administratif. **K-58 butir G:** pengajuan lewat batas P07 (oleh PIC maupun terlapor) dan pengajuan atas jenis tanpa hak upaya (oleh PIC) tetap dapat dicatat dengan peringatan "pemutus dapat menetapkan tidak dapat diterima" | [PP 79/2021]; [P `needs()` t=6] | ✔ [R] |
| FD-13 | **Riwayat hukdis ditulis otomatis** saat Tahap 7 diselesaikan, dari data keputusan (jenis → `id_jenis_hukdis`, nomor/tanggal SK, TMT = tanggal efektif, masa, aturan dilanggar, alasan, lampiran D5.1), lewat `RiwayatServiceInterface::tambah()` yang sudah ada dengan konteks sistem; tanpa centang manual; D7.1 tidak wajib (jalur Disiplin ASN) | [R §4 tahap 7]; [V2 `RiwayatServiceInterface.php:51`] | ✔ [R] (cara teknis §7, K-24) |
| FD-14 | **Pemblokiran otomatis saat efektif**: KGB + kenaikan pangkat bila jenis bertanda `blokir_kgb_pangkat`; promosi/mutasi bila bertanda `blokir_promosi`; sampai tanggal efektif + masa bulan; dibuka otomatis oleh job harian | [R §4 tahap 7]; [SK C.5, E.2] | ✔ [R] (titik sambung K-12) |
| FD-15 | **Tabel dampak Tahap 7 hanya kondisi setelah dijatuhi hukuman** (tanpa kolom "sebelum") | [R §4] | ✔ [R] |
| FD-16 | **Jenis hukuman dikelola Super Admin** (tambah, ubah, nonaktifkan); jenis yang sudah dipakai kasus terkunci untuk nama/masa/persen; atribut modul disimpan di tabel pelengkap yang menunjuk `jenis_hukdis` | [R §5, §6] | ✔ [R] (perluasan kunci K-5) |
| FD-17 | **Snapshot atribut hukuman ke kasus** saat Tahap 5 diselesaikan (nama, tingkat, masa, persen, upaya, tanda blokir, dampak keuangan), sehingga perubahan master sesudahnya tidak mengubah kasus yang sudah diputus | [I] | ◻ (terkait K-5) |
| FD-18 | **Parameter tenggat tersisa** P02, P03, P04, P05, P07, P08, P09; dikelola Super Admin; perubahan diaudit; P05 dan P08 bertanda "kebijakan internal" | [R §5] | ✔ [R] (nilai K-1) |
| FD-19 | **Tenggat bersifat tanda, bukan penghalang**: lewat tenggat menandai kasus "Lewat n HK" di Tugas Saya/Daftar Kasus/dashboard, tidak memblokir penyelesaian tahap | [P `deadline()`] | ◻ |
| FD-20 | **Buka kembali** kasus "Tidak dilanjutkan" oleh PIC langsung (alasan wajib), kembali ke Tahap 2 dengan isian verifikasi dikosongkan; dokumen lama tetap di riwayat | [R §4]; [P `approve()` `buka`] | ✔ [R] |
| FD-21 | **Koreksi/pemulihan** oleh PIC langsung atas kasus yang sudah efektif: dasar koreksi, hasil (ubah jenis / koreksi tanggal mulai / batalkan), DK.1 + DK.2; blokir dihitung ulang/dibuka; notifikasi terlapor dan Biro Keuangan | [R §4]; [P `applyKoreksi()`] | ✔ [R] (riwayat hukdis K-24) |
| FD-22 | **Penutupan dengan nomor arsip** `ARS-DIS-<tahun>-<urut>`; tidak ada retensi/penghapusan di aplikasi | [R §4 tahap 9] | ✔ [R] |
| FD-23 | **Validasi Promosi/Mutasi** memblokir bila (a) ada hukuman berjalan dengan blokir promosi, atau (b) belum memenuhi kelulusan Pembelajaran Integritas | [R §5]; [SK E.2.a] | ✔ [R] (sumber data K-13) |
| FD-24 | **Dashboard** tanpa kartu Keadilan dan Konsistensi sanksi dan tanpa unsur Pembelajaran Integritas; angka < 5 disamarkan untuk peran Pegawai; PIC dapat mengunduh laporan statistik anonim | [R §5]; [SK F.6] | ✔ [R] |
| FD-25 | **Laporan Semester** dipegang PIC; tanpa indikator kelulusan Pembelajaran Integritas; PDF dan Excel | [R §5]; [SK F.1, F.3, F.4] | ✔ [R] |
| FD-26 | **Data sensitif di service, bukan UI** (pola BP8-2 Fase 8): akses kasus diperiksa per request oleh satu kelas pemeriksa akses; kasus yang tidak boleh dilihat → 404 | [V2 pola `AksesTiket`] | ◻ |
| FD-27 | **Tabel modul berawalan `dis_`**; tidak memakai/mengubah `disiplin_ticket*` | [R §6] | ✔ [R] |
| FD-28 | **Notifikasi** lewat Inbox v2 + push FCM yang sudah ada; katalog kode N-xx (§7) | [R §6] | ✔ [R] (kanal email K-8; cara simpan K-25) |
| FD-29 | **Kunci petugas = akun** (`dis_petugas.id_pengguna` → `pengguna.id_pengguna`, pola DBV-028 `support_officer.id_user`), peran `pic` / `keuangan`, status 1/2; satu akun satu baris per peran. Kandidat = akun **aktif** role 2 (Pegawai) milik pegawai aktif [R §3]; akun role 1 tidak perlu ditugaskan (Super Admin hanya Pengaturan dan Jejak Audit) | [V2 `CreateHaloSimpegFase8.php:99-112`]+[I] | ◻ |
| FD-30 | **Menu petugas tanpa role baru:** BE menyediakan `GET disiplin/saya` (peran petugas aktif akun + flag menu); FE menyaring grup menu modul sesudah `buildNav` (pola `saringAksesApproval`) dan route petugas dijaga `beforeEnter` yang membaca flag yang sama; BE tetap menegakkan (ADR-024) | [V2 `navBadge.ts:53-70`, `routes.notifikasi.ts:30-42`] | ◻ |
| FD-31 | **Menu pegawai** (Keputusan Saya, Koreksi Data, Notifikasi, Dashboard) untuk akun ber-NIP role `UL_PEGAWAI` (2, 6, 7); terlapor yang dapat memiliki kasus = pegawai berjenis PNS (termasuk CPNS) atau PPPK (`pegawai.id_jenis_pegawai` 1 atau 6); PNS vs PPPK menentukan daftar jenis hukuman dan hari kerja efektif (15/10) | [R §3]; [V2 `Role::UL_PEGAWAI`]+[I] | ◻ |
| FD-32 | **Super Admin** (role 1) mendapat Pengaturan dan Jejak Audit modul; tidak melihat isi kasus dari menu modul | [R §3]; [P `MENU.pengelola`] | ✔ [R] |
| FD-33 | **Jejak Audit modul** = halaman baca baru atas `audit_logs` dengan filter entitas berawalan `dis_`, rentang waktu, pengguna, jenis aktivitas, nomor kasus (v2 belum punya penampil `audit_logs`) | [R §6]; [I] | ◻ |
| FD-34 | **Tidak menyentuh Tukin.** Eksekusi Keuangan mencatat periode realisasi pertama, nilai, dan D8.2 dari Biro Keuangan; modul tidak menulis `penyesuaian_tukin` dan tidak memotong rekap Tukin | [R §4 tahap 8]; [V2 `penyesuaian_tukin`] | ✔ K-27 |
| FD-35 | **Aplikasi mencatat kenyataan, aturan = peringatan** (K-58, diputuskan Sahisnu 28-12-2026): "Aplikasi mencatat kenyataan sesuai dokumen yang diunggah, bukan menilai keabsahannya. Aturan peraturan ditampilkan sebagai PERINGATAN yang tidak menghalangi. Penolakan (422) hanya untuk kelengkapan, format, konsistensi data, tanggal kejadian di masa depan, atau batas teknis." **Tetap ditolak:** riwayat hukdis gagal ditulis di Tahap 7 (`riwayat_gagal`); batas berkas D5.1/DK.1 untuk lampiran riwayat (CR-266, MAKE-516); kunci jenis hukuman yang sudah dipakai kasus (K-5); daftar periksa Tahap 9; DK.1 wajib untuk koreksi; pelapor = terlapor; tanggal kejadian di masa depan. Penerapan per butir: K-58 butir A–J | [Sahisnu 28-12-2026] | ✔ K-58 |

---

## 6. Matriks endpoint & integrasi

### 6.1 Endpoint v2

Prefix `api/v1/disiplin`, amplop v2 `{status, data, message}` + `code` snake_case pada galat, halaman `{items, total, page,
per_page}` (per_page 1..100, bawaan 20), waktu ISO-8601 UTC `Z`, tanggal bisnis `YYYY-MM-DD`. Filter route: `jwt` +
`Role::filter(...)` (gerbang kasar); peran petugas aktif diperiksa di service (BPD-1). Kolom akses: **P** = PIC Disiplin aktif,
**K** = Petugas Biro Keuangan aktif, **G** = pegawai pemilik data (role 2/6/7 ber-NIP), **A** = Super Admin (role 1). Nama
akhir dibekukan di README `Controllers/Api/Disiplin` pada task masing-masing [I].

| Method | Path | Akses | Isi | Task |
|---|---|---|---|---|
| GET | `saya` | role 1–7 | peran petugas aktif akun (`pic`, `keuangan`), flag menu (`menu_petugas`, `menu_pegawai`, `menu_pengaturan`), jumlah tugas (badge) | MAKE-503 |
| GET | `referensi` | P, K | opsi: sumber (7), pola Tabel 1 (14), kategori keterkaitan, kewenangan (5), kode alasan, jenis dokumen, jenis hukuman aktif per `untuk`, pejabat penetap dari matriks, parameter | MAKE-503 |
| GET | `pegawai?q=&untuk=` | P (PIC) | pencarian terlapor/pelapor pegawai: `q` 3–50 karakter (422 bila kurang), maks 6 pegawai aktif, kolom `nip`, `nama`, `jabatan`, `unit`; `untuk=terlapor` hanya PNS (termasuk CPNS) / PPPK; tanpa `untuk` (pelapor) semua pegawai aktif; nilai `untuk` lain → 422 (K-35, CR-261) | CR-260, CR-261 |
| GET | `pegawai/{nip}` | P (PIC) | kartu terlapor dari snapshot registrasi (`RegistrasiKasus::snapshot`): `nip`, `nama`, `jabatan`, `unit`, `satker`, `pangkat_gol`, `nama_atasan`, `jenis_asn`, `penempatan`; 404 bila bukan pegawai aktif PNS (termasuk CPNS) / PPPK atau format NIP salah. Pencarian `pegawai?q=` tetap empat kolom (K-35) (K-41) | CR-262 |
| GET, POST | `pengaturan/petugas` | A | daftar (dengan `aksi`) / tambah `{id_pengguna, peran}` | MAKE-503 |
| GET | `pengaturan/petugas/kandidat?q=` | A | akun aktif role 2 milik pegawai aktif, belum ditugaskan pada peran itu | MAKE-503 |
| PATCH | `pengaturan/petugas/{id}/status` | A | aktifkan/nonaktifkan `{status: 1|2}` | MAKE-503 |
| DELETE | `pengaturan/petugas/{id}` | A | hapus penugasan (status 10) bila tidak pernah menangani kasus; selain itu 422 `petugas_pernah_menangani` (cukup nonaktifkan) [I] | MAKE-503 |
| GET, PUT | `pengaturan/parameter`, `pengaturan/parameter/{kode}` | A (GET juga P) | P02, P03, P04, P05, P07, P08, P09; nilai bulat ≥ 1 (P09: 1–28) | MAKE-503 |
| GET, POST, PUT | `pengaturan/jenis-hukuman[/{id}]` | A (GET juga P) | atribut modul + tautan `jenis_hukdis`; kunci FD-16/K-5 → 422 `jenis_terkunci` per kolom | MAKE-503 |
| PATCH | `pengaturan/jenis-hukuman/{id}/status` | A | aktif/nonaktif | MAKE-503 |
| GET, POST, PUT, DELETE | `pengaturan/matriks[/{id}]` | A (GET juga P) | baris penetap ↔ pemutus + status penetapan ("Contoh" / "Ditetapkan Biro Hukum") | MAKE-503 |
| GET | `pengaturan/kode-alasan`, `pengaturan/jenis-dokumen` | A, P | daftar tetap (hanya baca; perubahan lewat seeder/DBV) [P `vPengaturan` tab `kode`] | MAKE-503 |
| GET | `tugas` | P | KPI (perlu ditindak, mendekati tenggat ≤ 2 HK, lewat tenggat, permohonan koreksi data) + halaman kasus aktif diurut tenggat; KPI `mendekati_tenggat` (AC-D03.12) | MAKE-504, CR-268 |
| GET | `kasus?q=&tahap=&saring=aktif\|lewat\|selesai\|tidak\|semua&page=` | P, K | daftar; K hanya kasus berdampak keuangan dan tahap ≥ 6 (FD-06) | MAKE-504 |
| POST | `kasus` | P | registrasi (Tahap 1) → 201 detail; nomor kasus dibentuk otomatis | MAKE-504 |
| GET | `kasus/{id}` | P, K | detail: data kasus, isian tahap, kelengkapan (`kurang: {isian[], dokumen[]}`), tenggat, dokumen aktif + versi, pihak; K = DTO terbatas | MAKE-504 |
| PATCH | `kasus/{id}/isian` | P | simpan isian tahap aktif (sebagian boleh; validasi format saja) | MAKE-504 dst. |
| POST | `kasus/{id}/selesaikan` | P | `{tahap: n}` (tahap yang diharapkan) → validasi kelengkapan penuh → transisi (§7); 422 `tahap_belum_lengkap`, 409 `tahap_berubah` | MAKE-504 dst. |
| POST | `kasus/{id}/dokumen` | P | multipart `{kode, nomor, tanggal, penandatangan?, alasan_versi?, berkas}`; versi baru bila kode sudah ada | MAKE-504 |
| GET | `kasus/{id}/dokumen/{idDokumen}/berkas` | P; K (D5.1, D8.1, D8.2); G (D5.1, D6.1 kasusnya sendiri, setelah Tahap 6 fase masa) | unduh berkas | MAKE-504 |
| GET | `kasus/{id}/riwayat` | P | jejak kasus (tahap, pelaku, waktu, versi dokumen) dari `dis_tahap_log` + audit | MAKE-504 |
| POST | `kasus/{id}/buka-kembali` | P | `{alasan}` untuk kasus "Tidak dilanjutkan" (FD-20) | MAKE-504 |
| POST | `kasus/{id}/upaya-administratif` | P | catat pengajuan atas nama terlapor (berkas diserahkan langsung) [I, K-7] | MAKE-508 |
| POST | `kasus/{id}/tanpa-upaya` | P | "Tandai tidak ada upaya administratif" untuk jenis tanpa upaya [P `needs()` t=6] | MAKE-508 |
| POST | `kasus/{id}/koreksi` | P | mulai koreksi/pemulihan (FD-21); isian lewat `isian`, dokumen DK.1/DK.2, selesai lewat `selesaikan` | MAKE-516 (K-55) |
| GET | `koreksi-data?status=` | P | permohonan koreksi data pegawai | MAKE-516 (K-55) |
| POST | `koreksi-data/{id}/selesai` | P | `{tanggapan}` → N12 ke pemohon | MAKE-516 (K-55) |
| GET | `saya/beranda` | G | Beranda pegawai [P `vBeranda()`]: jumlah keputusan milik akun (yang tampil di Keputusan Saya), jumlah permohonan koreksi data milik akun yang sedang diproses, statistik anonim tahun berjalan (teregistrasi, selesai, keputusan ditetapkan; 0–4 → `"<5"`), `wbs_url` dari `Config\Disiplin` (null bila belum diisi) [I] (K-49) | MAKE-516 (K-55) |
| GET | `keuangan?page=` | K | Kasus Berdampak Keuangan [P `vKeu()`]: 4 KPI + daftar (§7.9) (K-50) | MAKE-510 |
| GET | `saya/keputusan` | G | keputusan kasus milik akun yang sudah disampaikan (Tahap 6 fase masa dan sesudahnya); DTO pegawai (§7.7) | MAKE-516 (K-55) |
| GET | `saya/keputusan/{id}` | G | satu keputusan milik akun (Catat Pengajuan); keputusan lain → 404 | CR-270 |
| POST | `saya/keputusan/{id}/dilihat` | G | penanda pertama kali dilihat (BPD-10) | MAKE-516 (K-55) |
| POST | `saya/keputusan/{id}/upaya-administratif` | G | multipart `{tanggal, salinan_surat (PDF), tanda_terima (PDF/JPG/PNG), alasan?, pernyataan: true}` dalam masa P07 | MAKE-516 (K-55) |
| GET, POST | `saya/koreksi-data` | G | daftar / ajukan `{id_kasus, data, tercatat, seharusnya, penjelasan, bukti}` | MAKE-516 (K-55) |
| GET | `validasi?nip=&jenis=` | P | hasil validasi promosi/mutasi (hukuman berjalan + Pembelajaran Integritas) | MAKE-510 |
| POST | `validasi` | P | catat hasil validasi (diaudit) | MAKE-510 |
| GET | `dashboard?periode=&unit=` | G, P, K | `periode` = `semua` (hanya P) \| `tahun-YYYY` \| `semester-1-YYYY` \| `semester-2-YYYY` [I]; `unit` (id Unit Eselon I, hanya P; G/K mengirim `periode=semua` atau `unit` → 422). P: dashboard operasional (angka asli). G dan K: DTO anonim terbatas [P `vDashPeg()`], angka 0–4 → `"<5"` (FD-24, K-51, AC-D09.1) | MAKE-510 |
| GET | `laporan-anonim?periode=&format=xlsx\|pdf` | P | statistik anonim SK F.6 (angka < 5 disamarkan); unduhan diaudit | MAKE-510 |
| GET | `laporan-semester?semester=1\|2&tahun=` (+ `/xlsx`, `/pdf`) | P | indikator SK F.3/F.4 (§7.9) | MAKE-510 |
| GET | `audit?dari=&sampai=&pengguna=&jenis=&kasus=&q=&page=` | A | Jejak Audit modul (FD-33) | MAKE-510 |

Notifikasi modul tampil lewat endpoint notifikasi yang sudah ada (`GET notifikasi`, `GET notifikasi/ringkasan`) (K-25 = A).

### 6.2 Frontend (menu, halaman, akses)

Grup menu baru **"Disiplin Terintegrasi"** di `nav.config.ts` (aditif). Isi grup per peran mengikuti [R §3] / [P `MENU`] v31
(K-47): pegawai = Beranda, Keputusan Saya, Koreksi Data, Notifikasi, Dashboard Disiplin; PIC = Tugas Saya, Daftar Kasus,
Registrasi Temuan, Validasi Promosi/Mutasi, Notifikasi, Dashboard Disiplin, Laporan Semester; Biro Keuangan = Kasus Berdampak
Keuangan, Daftar Kasus, Notifikasi, Dashboard Disiplin; Super Admin = Pengaturan, Jejak Audit. Item
petugas disaring dengan flag `GET disiplin/saya` (FD-30). Route di `frontend/src/features/disiplin/routes.disiplin.ts`. Semua
layar **tanpa frame Figma** (PN-D7): ikuti pola halaman daftar/detail SIMPEG v2 (Halo Simpeg, Layanan) dan isi prototipe.

| Menu | Path (usulan) | Peran | Isi | Prototipe |
|---|---|---|---|---|
| Beranda | `/disiplin/beranda` | G (menu pertama) | tentang layanan, ajakan lapor lewat WBS Kemenpar, ringkasan keputusan + koreksi data milik sendiri, statistik anonim tahun berjalan, tautan ke Dashboard (K-49) | `vBeranda()` |
| Keputusan Saya | `/disiplin/keputusan` | G | kartu keputusan + bar kemajuan (Disampaikan, Diterima, Masa keberatan, Efektif), hak upaya administratif, dampak setelah efektif, unduh keputusan/berita acara | `vKeputusan()` |
| Catat Pengajuan (sub-halaman) | `/disiplin/keputusan/:id/upaya` | G | form catat keberatan/banding | `vKeberatan()` |
| Koreksi Data | `/disiplin/koreksi-data` | G | form + permohonan sebelumnya | `vKoreksiData()` |
| Tugas Saya | `/disiplin/tugas` | P | KPI (Perlu dilengkapi, Mendekati tenggat (≤ 2 HK), Lewat tenggat, Permohonan koreksi data) + tabel kasus perlu ditindak + permohonan koreksi data | `vTugas()` |
| Kasus Berdampak Keuangan | `/disiplin/keuangan` [I] | K (menu pertama) | 4 KPI + daftar kasus berdampak keuangan (K-50) | `vKeu()` |
| Daftar Kasus | `/disiplin/kasus` | P, K | cari, saring tahap, saring cepat (pil), tabel; K = hanya baca | `vKasus()` |
| Detail Kasus | `/disiplin/kasus/:id` | P, K | kartu ringkas, langkah 1–9, tab Dokumen / Riwayat / Pihak, panel tahap aktif; K = tampilan terbatas | `vDetail()`, `stagePanel()` |
| Registrasi Temuan | `/disiplin/registrasi` | P | form registrasi | `vRegistrasi()` |
| Validasi Promosi/Mutasi | `/disiplin/validasi` | P | cari pegawai + jenis usulan + hasil | `vValidasi()` |
| Notifikasi | (halaman notifikasi yang ada) | G, P, K | katalog N-xx | `vNotif()` |
| Dashboard Disiplin | `/disiplin/dashboard` | G, P, K | P: dashboard operasional (saringan periode registrasi + Unit Eselon I terlapor; KPI, per tahap, jenis keputusan, ketepatan waktu, per pola termasuk "Di luar Tabel 1" + uraian, tren 6 bulan, keberatan/banding, kepatuhan eksekusi; tombol "Unduh laporan"). G dan K: versi anonim (saringan periode; teregistrasi, selesai, keputusan ditetapkan, keputusan menurut tingkat; 0–4 → "<5") (K-51, K-52) | `vDashboard()`, `vDashPeg()`, `vPublik()` |
| Unduh Laporan (statistik anonim) | `/disiplin/laporan` | P | pratinjau tabel indikator anonim + unduh XLSX/PDF; dibuka dari tombol "Unduh laporan" Dashboard (route ditetapkan MAKE-511, disetujui Sahisnu 28-12-2026) | `vPublik()` |
| Laporan Semester | `/disiplin/laporan-semester` | P | tabel indikator + unduh | `vSemester()` |
| Pengaturan | `/disiplin/pengaturan/:tab` | A | tab Parameter tenggat, Petugas dan peran, Jenis hukuman, Matriks kewenangan, Kode alasan dan jenis dokumen | `vPengaturan()` |
| Jejak Audit | `/disiplin/audit` | A | filter + tabel | `vAudit()` |

Ketentuan UI: tabel daftar kasus kolom Nomor kasus, Terlapor, Unit kerja, Tahap, Status (badge), Tenggat, Aksi (tombol ikon
"Buka", `testid` `disiplin-buka-<id>`); tabel Pengaturan memakai ⋮ (`disiplin-petugas-actions-<id>`, dst.); dialog unggah
dokumen = `UiFileField` + `UiTextField` tanggal; isian tanggal/bulan = `UiTextField type="date|month"`; tombol simpan/lanjut →
`ConfirmDialog` (FD-07). Halaman daftar memakai `page-fill`/`table-fill`; Detail Kasus, Dashboard, dan Laporan Semester
menggulir normal (AGENTS.md §3.4). Tombol prototipe berlabel "▶ Prototipe: …" **tidak** dibawa.

### 6.3 Titik sambung ke modul lain

| Titik | Kontrak yang dipakai | Arah | Catatan |
|---|---|---|---|
| Data pegawai terlapor/pelapor | `pegawai` (`nip`, `id_jenis_pegawai`, `status`), snapshot `pegawai_mutasi_jabatan` (jabatan, unit, satker, atasan), `pegawai_kp` (pangkat) | baca | Snapshot terlapor disalin ke kasus saat registrasi [I] |
| Master hukdis | `jenis_hukdis`, `tingkat_hukdis` (`HukdisController`, `Config/MasterData.php:673-712`) | baca + seeder pelengkap | K-28 pemetaan |
| Riwayat hukdis | `service('riwayatService')->tambah(AuthContext, nip, 'hukdis', data, berkas)` (`RiwayatServiceInterface.php:51`) | tulis (Tahap 7), ubah/hapus (koreksi, K-24) | Syarat yang ada: konteks role 1/3, `id_pangkat` wajib, `aturan_dilanggar`/`alasan_hukuman` ≤ 255, lampiran SK `berkas[7]` wajib (`Hukdis.php:70-139`) → K-26 |
| Hari libur | `service('hariLiburService')->tanggalLibur(dari, sampai)` (`HariLiburService.php:209`) | baca | BPD-5 |
| Audit | `BaseAuditableModel`, `AuditLogModel::record()` (`AuditLogModel.php:33`) | tulis + baca (Jejak Audit) | FD-33 |
| Notifikasi | `NotifikasiLayananInterface::kirim()` + `enqueuePush()` (`Libraries/Layanan/NotifikasiService.php`) atau `AntrePushPesan::antreAkun()` | tulis | `inbox.modul` dibatasi CHECK `('cuti','tb','ib','pmk')` (`2026-10-26-100400_CreateInboxNotifikasiFase4.php:102`) → K-25 |
| Berkas | `service('storageAdapter')`, `ValidasiBerkas::periksa()`, `PenjagaBerkas` | tulis/baca | BPD-6; batas 10 MB berbeda dari `AturanLampiran` (1/2/5 MB) → aturan batas modul sendiri di `Config\Disiplin` (K-17) |
| PDF / Excel | `Pdf::renderer()` + `DokumenPdf` + `KopDokumen`; `EksporTabel::xlsx()` / PhpSpreadsheet + `PenataLembar` | tulis | Laporan Semester dan laporan anonim |
| Job harian | command `php spark disiplin:harian` (ADR-037) | — | buka blokir berakhir, kirim N11; catatan crontab di `README-deploy.md` (MAKE-513) |
| Pemblokiran KGB / kenaikan pangkat / promosi-mutasi | `StatusBlokirDisiplin::aktif(nip, jenis, tanggal)` (baru) | disediakan untuk dibaca modul lain | v2 **belum** punya modul usulan KGB, kenaikan pangkat, atau promosi/mutasi (hanya riwayat, kalkulasi, dan generator Daftar KGB/KP `DokumenLanjutan.php:368,434`) → K-12 |
| Pembelajaran Integritas | sumber belum ada | baca | K-13 |

---

## 7. Spesifikasi per task

Nomor AC: **AC-D<task>.<n>** (mis. AC-D03.4 = D-03 butir 4). Setiap AC = minimal satu test (PHPUnit atau Vitest).

### 7.1 D-01 — Skema (DBV-501)

**Bentuk final = dokumen `backend/docs/db-review/DBV-501-skema-disiplin.md` (DBV SETUJU 09-12-2026)**; tabel di bawah ringkasan.
Selisih terhadap rancangan v1.0: + `dis_penomoran` (penghitung nomor per jenis × tahun), seed jenis hukuman dan jenis dokumen
masing-masing **23**, `dis_dokumen` + `sha256`, snapshot terlapor + pangkat/golongan, nama atasan, `id_unit`, `id_satker`;
pemetaan `jenis_hukdis` lewat command `disiplin:petakan-hukdis` (bukan migration). Konvensi:
`utf8mb4_unicode_ci`, InnoDB, status 1/2/10 (tabel master/penugasan), stempel UTC diisi aplikasi, FK RESTRICT, nama tabel
berawalan `dis_`. Isian per tahap disimpan **berkolom** (bukan JSON) karena dibaca dashboard dan laporan semester.

| Tabel | Isi utama | Catatan |
|---|---|---|
| `dis_petugas` | `id_petugas`, `id_pengguna` (FK `pengguna`), `peran` (`pic`/`keuangan`), `status`, stempel | UNIQUE (`id_pengguna`, `peran`); FD-29 |
| `dis_parameter` | `kode` (PK, `P02`..`P09`), `nama`, `nilai`, `satuan` (`hari_kerja`/`tanggal`), `acuan`, `kebijakan_internal` (0/1) | seed 7 baris dari [P `PARDEF`]; nilai P05/P08 = K-1 |
| `dis_jenis_hukuman` | `id`, `id_jenis_hukdis` (FK, NULL untuk sanksi moral Kode Etik), `untuk` (`PNS`/`PPPK`/`KE`), `tingkat` (Ringan/Sedang/Berat/Sanksi moral), `kelompok` (`berlaku`/`ditunda`/NULL), `nama`, `dasar`, `masa_bulan`, `persen_tunkin`, `upaya` (`keberatan`/`banding`/`tidak_ada`/`belum_ditetapkan`), `blokir_kgb_pangkat`, `blokir_promosi`, `dampak_keuangan`, `pemberhentian`, `order`, `status` | UNIQUE (`untuk`, `nama`); seed 23 baris dari [P `HUKDEF`] (PNS 12, PPPK 9, KE 2; PN-D6 dikonfirmasi); pemetaan ke `jenis_hukdis` = K-28 lewat command |
| `dis_matriks_kewenangan` | `id`, `penetap`, `level`, `pemutus`, `penetapan` (`contoh`/`ditetapkan`), `order`, `status` | seed baris PPK ("Sesuai PP 79/2021") + contoh [P `MKDEF`] (K-2) |
| `dis_kode_alasan` | `kode` (PK), `alasan`, `kelompok` (`hentikan`/`alihkan`/`gabung`/`versi`), `status` | seed 10 baris [P `KODE`] |
| `dis_jenis_dokumen` | `kode` (PK, mis. `D1.2`), `nama`, `tahap`, `jalur`, `status` | seed 23 baris [P `DOCT`] |
| `dis_kasus` | `id_kasus`, `nomor` (UNIQUE), `tahun`, `urut`, `nip_terlapor` (FK `pegawai`), snapshot terlapor (`nama`, `jabatan`, `unit`, `satker`, `jenis_asn` PNS/PPPK, `penempatan`), `jalur`, `tahap`, `keadaan` (`berjalan`/`selesai`/`tidak_dilanjutkan`), `mode` (`normal`/`koreksi`), `tahap_mulai` (DATE), sumber (`sumber`, `nomor_sumber`, `tgl_diterima`, `asal_bukti`), pelapor (`pelapor_jenis` pegawai/manual/anonim, `nip_pelapor`, `pelapor_nama_kontak`), `uraian`, `id_kasus_induk`, `nomor_arsip` (UNIQUE NULL), `dibatalkan`, stempel + `created_by`/`updated_by` | UNIQUE (`tahun`, `urut`); nomor dari `dis_penomoran` (K-9) |
| `dis_verifikasi` | Tahap 2: `hasil` (`lanjut`/`hentikan`/`alihkan`/`gabung`), `kewenangan`, `pola_perkiraan`, `kode_alasan` (FK), `tujuan`, `benturan` (`tidak`/`ada`), `benturan_pihak`, `benturan_uraian`, `benturan_tindak` | 1:1 kasus |
| `dis_pemeriksaan` | Tahap 3: `pelaksanaan` (`bap`/`tanpa`), `indikasi_pidana`, `pola_utama`, `pola_pendukung`, `keterkaitan`, `rekomendasi`, `dampak`, `hal_memberatkan`, `hal_meringankan`, `diktum_ketentuan` (teks rangkaian) | 1:1 kasus |
| `dis_ketentuan` | `id_kasus`, `peraturan`, `pasal`, `ayat`, `huruf`, `angka` (DBV-504, K-43), `urutan` | ketentuan terstruktur [P `ketItem()`, `ketLbl()`] |
| `dis_analisis` | Tahap 4: `usulan_tingkat`, `id_matriks` (pejabat penetap), `catatan_kepegawaian`, `catatan_hukum` | 1:1 |
| `dis_keputusan` | Tahap 5: `nomor`, `tanggal`, `hasil` (`terbukti`/`tidak`), `id_jenis_hukuman`, **snapshot** atribut hukuman (FD-17), `pelanggaran` (teks diktum), `dampak_keuangan`; `penandatangan` + `penandatangan_sebagai` (`plt`/`plh`) bila berbeda dari `pejabat_penetap` (DBV-504, K-43) | 1:1 |
| `dis_penyampaian` | Tahap 6: `fase` (`ba`/`masa`/`selesai`), `tgl_penyampaian`, `hadir`, `tgl_diterima`, `batas_upaya`, `rencana_efektif`, `tgl_efektif`, `dilihat_at`, `masa_selesai_manual` | 1:1 |
| `dis_upaya_administratif` | `id_kasus`, `jenis` (keberatan/banding), `tgl_pengajuan`, `alasan`, `dicatat_oleh` (`terlapor`/`pic`), `putusan` (7 nilai [P `PUT_K`]), `nomor_putusan`, `tgl_putusan`, `tgl_berlaku`, `id_jenis_hukuman_pengganti` | 1:1 per kasus [I] |
| `dis_eksekusi` | Tahap 7–8: `id_riwayat_hukdis` (tautan baris yang ditulis), `periode_realisasi` (`YYYY-MM`), `nilai_potongan`, `alasan_terlambat`, `riwayat_manual` (Kode Etik) | 1:1 |
| `dis_penutupan` | Tahap 9: `cek_riwayat`, `cek_keuangan`, `cek_dokumen`, `cek_blokir`, `cek_pemulihan_nama_baik`, `ditutup_at`, `ditutup_oleh` | 1:1 |
| `dis_blokir` | `id_kasus`, `nip`, `jenis` (`kgb_pangkat`/`promosi`), `mulai`, `akhir`, `dibuka_at`, `alasan_buka` (`masa_berakhir`/`koreksi`/`dibatalkan`) | dibaca `StatusBlokirDisiplin`; indeks (`nip`, `jenis`, `akhir`) |
| `dis_dokumen` | `id_dokumen`, `id_kasus`, `kode` (FK jenis dokumen), `versi`, `nomor`, `tanggal`, `penandatangan`, `kode_alasan_versi`, `path`, `nama_berkas`, `ukuran`, `mime`, `diunggah_oleh` (`pic`/`terlapor`), stempel | UNIQUE (`id_kasus`, `kode`, `versi`) |
| `dis_tahap_log` | `id_kasus`, `tahap` (atau `buka`/`koreksi`), `mulai`, `selesai`, `hari_kerja`, `batas`, `oleh`, `catatan` | sumber ketepatan waktu dashboard [P `recordDur()`] |
| `dis_koreksi` | `id_kasus`, `dasar`, `hasil` (`ubah`/`tanggal`/`batal`), `id_jenis_hukuman_pengganti`, `tgl_mulai_benar`, `cek_riwayat`, `cek_blokir`, `cek_keuangan`, `mulai_at`, `selesai_at` | riwayat koreksi (bisa > 1 per kasus) |
| `dis_koreksi_data` | `id`, `nomor`, `nip_pemohon`, `id_kasus`, `data`, `tercatat`, `seharusnya`, `penjelasan`, `path_bukti`, `status`, `tanggapan`, `selesai_at`, `selesai_oleh` | permohonan pegawai |
| `dis_validasi` | `id`, `nip`, `jenis_usulan`, `hasil`, `alasan`, `dicatat_oleh`, stempel | catatan validasi promosi/mutasi |
| `dis_pembelajaran_integritas` | `nip`, `tgl_lulus`, `berlaku_sampai`, `sumber`, stempel | **belum dibuat**: K-13 = C sekarang; tabel ditambahkan lewat DBV berikutnya bila platform dapat mengekspor (A) |
| ALTER `inbox` | `chk_inbox_modul` + `'disiplin'` | K-25 = A |

**AC-D01.1** migration naik/turun bersih (test `#[Group('db-isolasi-penuh')]`); **AC-D01.2** seeder master idempoten (dijalankan
dua kali tanpa duplikat); **AC-D01.3** tidak ada tabel/kolom yang menyentuh `disiplin_ticket*`; **AC-D01.4** dokumen DBV-501
disetujui sebelum migration di-commit.

### 7.2 D-02 — Fondasi BE (MAKE-503)

- **Petugas:** CRUD + kandidat + status (pola `HaloSimpeg\PetugasService` + `PetugasController`, `RoutesHaloSimpeg.php:16-44`);
  pemeriksa `PetugasDisiplin::peranAktif(id_pengguna): list<string>` dipakai `AksesKasus` dan `GET saya`.
- **`GET saya`**: `{peran: [...], menu_petugas, menu_pegawai, menu_pengaturan, jumlah_tugas}`.
- **`HariKerjaDisiplin`** (BPD-5): `tambah(string $tgl, int $n, array $libur): string` (hari kerja ke-n **sesudah** tanggal,
  tanggal awal tidak dihitung [P `addWork()`]); `selisih(string $a, string $b, array $libur): int` [P `work()`].
- **Parameter**, **jenis hukuman** (kunci FD-16/K-5 bila dipakai `dis_keputusan` atau `dis_upaya_administratif`), **matriks**,
  **kode alasan**, **jenis dokumen**, **referensi**.
- **Penomoran** `DT-<tahun>-<urut 4 digit>` berurutan per tahun registrasi dengan kunci baris (tanpa celah ganda) (K-9).
- **Dokumen bervers** (`DokumenKasus`): validasi `Config\Disiplin::$berkasMaksMb` (10) + ekstensi `pdf,jpg,jpeg,png` + isi
  (`ValidasiBerkas`), alasan versi wajib bila versi > 1 (K02/K03/K04), simpan → `PenjagaBerkas`.
- **`AksesKasus`** (BPD-1) + DTO per peran.

**AC-D02.1** petugas nonaktif → 403 `bukan_petugas_aktif` pada semua endpoint P/K dan `GET saya` tidak memuat perannya;
**AC-D02.2** akun role 2 tanpa penugasan → `menu_petugas=false` dan 403 pada endpoint P; **AC-D02.3** `HariKerjaDisiplin::tambah`
melewati Sabtu, Minggu, dan hari libur berstatus 1 (libur berstatus 2/10 tidak dihitung libur); kasus: Jumat + 1 = Senin, rentang
libur bersambung, akhir tahun; **AC-D02.4** P09 di luar 1–28 → 422; **AC-D02.5** ubah nama/masa/persen jenis yang sudah dipakai
→ 422 `jenis_terkunci`; **AC-D02.6** dua registrasi bersamaan tidak menghasilkan nomor sama; **AC-D02.7** berkas 0 byte, >10 MB,
ekstensi lain, atau isi tidak cocok → 422 dan tidak ada baris/berkas sisa; **AC-D02.8** versi kedua tanpa alasan → 422;
**AC-D02.9** perubahan parameter/jenis/matriks/petugas tercatat di `audit_logs` (before/after); **AC-D02.10** baris
`KontrakMatriksRoleTest` untuk semua endpoint MAKE-503.

### 7.3 D-03 — Registrasi & Verifikasi BE (MAKE-504)

**Tahap 1 Registrasi** [R §4.1; P `vRegistrasi()`, `fieldsHtml()` t=1; SK C.1]:
- Isian: sumber (7, wajib), tanggal informasi diterima (wajib, ≤ hari ini), nomor dokumen sumber, asal-usul bukti (wajib bila
  pelapor anonim [I]), pelapor (pegawai dari SIMPEG / bukan pegawai: nama dan kontak / anonim), terlapor (pegawai aktif berjenis
  PNS atau PPPK, wajib), uraian (wajib, ≤ 2.000 karakter [I]). WBS hanya teks keterangan pada sumber pertama.
- **Tidak ada** konfirmasi "data sudah sesuai" dan tidak ada isian kondisi berkas [R §4.1]. Pemeriksaan otomatis yang
  ditampilkan: terlapor terdaftar sebagai pegawai (status kepegawaian dan penempatan) dan **peringatan** bila ada kasus aktif
  lain atas terlapor yang sama (bukan penghalang) [P `autoChk`].
- Dokumen wajib untuk menyelesaikan: **D1.2** Dokumen sumber, **D1.3** Bukti awal.
- Selesaikan → Tahap 2 (tanpa persetujuan).

**Tahap 2 Verifikasi** [R §4.2; P `fieldsHtml()` t=2, `needs()` t=2; SK C.3]:
- Isian wajib: hasil (`lanjut`/`hentikan`/`alihkan`/`gabung`), jalur (Disiplin ASN; Kode Etik disabled sampai K-3),
  kewenangan menangani (5 opsi [P `KEW`]), pernyataan benturan kepentingan (`tidak`/`ada`; bila ada: pihak, uraian, tindak lanjut).
  Opsional: perkiraan pola perbuatan (Tabel 1).
- Konsistensi: kewenangan "Dialihkan ke instansi lain" ⇔ hasil `alihkan`; `hentikan` → kode H01–H04; `alihkan` → kode A01–A02 +
  unit/instansi tujuan; `gabung` → kasus induk (kasus aktif lain, bukan dirinya).
- Kewenangan "Atasan langsung": nama atasan ditampilkan dari SIMPEG (`pegawai_mutasi_jabatan.id_atasan_es_*`) [I].
- **Tidak ada tabel nama tim pemeriksa** [R §4.2]: susunan tim ada di **D2.2** Surat tugas pemeriksaan. Dokumen wajib: **D2.1**
  Nota hasil verifikasi; **D2.2** bila `lanjut`; **D2.3** bila `hentikan`/`alihkan`/`gabung`.
- Selesaikan: `lanjut` → Tahap 3; selain itu kasus **Tidak dilanjutkan** dengan nomor arsip. `gabung` menautkan kasus ke induk
  (bukti dan pelapor terlihat dari kasus induk) [P].
- **Buka kembali** (FD-20): hanya kasus Tidak dilanjutkan; alasan wajib; isian Tahap 2 dikosongkan (jalur dipertahankan), dokumen
  D2.x lama tetap di riwayat versi, nomor arsip dilepas; tercatat di `dis_tahap_log`.

**AC-D03.1** registrasi tanpa terlapor/sumber/uraian → 422 per kolom; **AC-D03.2** terlapor berjenis selain PNS/PPPK atau sudah
dihapus (status 10) → 422; terlapor PNS/PPPK berstatus tidak aktif (2) dapat dipilih dengan peringatan "Pegawai ini berstatus tidak
aktif di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin." (K-58 butir K, CR-412; semula 422); **AC-D03.3** nomor kasus terbentuk dan kasus di Tahap 1; **AC-D03.4** menyelesaikan Tahap 1 tanpa D1.2/D1.3 → 422
`tahap_belum_lengkap` dengan daftar; **AC-D03.5** setiap kombinasi konsistensi Tahap 2 yang salah → 422; **AC-D03.6** `lanjut`
tanpa D2.2 → 422; `hentikan` tanpa D2.3 → 422; **AC-D03.7** hasil selain `lanjut` → keadaan `tidak_dilanjutkan` + nomor arsip;
**AC-D03.8** buka kembali kasus berjalan → 422; kasus tidak dilanjutkan → Tahap 2, isian kosong, versi dokumen lama utuh;
**AC-D03.9** selesaikan dengan `tahap` yang sudah berubah → 409; **AC-D03.10** Biro Keuangan tidak melihat kasus Tahap 1–5 (404)
dan respons detail K tidak memuat pelapor/uraian (test bentuk JSON); **AC-D03.11** pelapor bukan pegawai/anonim tersimpan tanpa
NIP; identitas pelapor tidak pernah ada di respons `saya/*`.

**CR-268 — KPI "Mendekati tenggat (≤ 2 HK)" di Tugas Saya** (K-48) [P `vTugas()`, `dueInfo()`]: `GET disiplin/tugas` menambah
KPI `mendekati_tenggat` = jumlah kasus berjalan (termasuk mode koreksi) yang **belum lewat** tenggat dengan sisa 0–2 hari kerja
(`sisa_hari_kerja` ∈ {0, 1, 2}, hitungan sama dengan kolom Tenggat). Kasus "Menunggu putusan" upaya administratif (CR-266) **tidak**
dihitung (sama dengan Lewat tenggat). Batas 2 HK = konstanta kode `HAMPIR_TENGGAT_HK = 2` [I], bukan parameter P0x. Kasus Tahap 6
fase `masa` tanpa upaya ikut dihitung terhadap rencana tanggal efektif (keputusan asumsi 6 MAKE-508) — berbeda dari v31 yang tidak
memberi tenggat pada fase itu (K-53 butir 3) [I]. **AC-D03.12** sisa 3 HK → tidak dihitung; sisa 2, 1, 0 HK → dihitung; lewat 1 HK →
hanya Lewat tenggat; kasus menunggu putusan dengan tenggat dekat → tidak dihitung; kasus selesai/tidak dilanjutkan → tidak dihitung.

### 7.4 D-04 — Registrasi & Verifikasi FE (MAKE-505)

Menu grup "Disiplin Terintegrasi" + penyaring flag (FD-30), Tugas Saya, Daftar Kasus, Registrasi Temuan, Detail Kasus (kartu
ringkas, langkah 1–9, tab Dokumen/Riwayat/Pihak, panel tahap dengan kotak "Cara mengisi tahap ini" [P `HOW`], daftar
dokumen + dialog unggah/ganti versi, "Lengkapi: …" dari respons `kurang`), panel Tahap 1–2, buka kembali. Reset store saat
logout (`clearSession()`).

**AC-D04.1** menu petugas tidak tampil untuk akun tanpa penugasan dan route petugas dialihkan; **AC-D04.2** tombol selesaikan
disabled + daftar kekurangan saat `kurang` tidak kosong; saat lengkap membuka `ConfirmDialog`; **AC-D04.3** dialog unggah menolak
berkas > 10 MB / ekstensi lain di sisi klien dan meminta alasan versi saat mengganti; **AC-D04.4** kolom Aksi daftar kasus =
tombol ikon "Buka" (`aria-label` "Buka <nomor kasus>", testid `disiplin-buka-<id>`); **AC-D04.5** komponen hanya dari
`shared/ui` (tanpa `<select>`/`<input type=date>` native terlihat); **AC-D04.6** 409 `tahap_berubah` memuat ulang kasus dengan
pesan; **AC-D04.7** store modul kosong sesudah logout/ganti akun; **AC-D04.8** (CR-268) Tugas Saya menampilkan kartu KPI
"Mendekati tenggat (≤ 2 HK)" di antara "Perlu dilengkapi" dan "Lewat tenggat" [P `vTugas()`], angka dari `mendekati_tenggat`.

### 7.5 D-05 — Pemeriksaan–Keputusan BE (MAKE-506)

**Tahap 3 Pemeriksaan** [R §4.3; P t=3; SK C.3.g–h]:
- Wajib: pelaksanaan (`bap` / `tanpa` = tidak hadir pada panggilan kedua), indikasi pidana (`tidak` / `ada`), pola utama,
  kategori keterkaitan (Sangat kuat/Kuat/Pendukung), rekomendasi (Terbukti/Tidak terbukti), dampak (Unit kerja/Instansi/Negara);
  ketentuan yang dilanggar (≥ 1) bila Terbukti. Opsional: pola pendukung, hal memberatkan, hal meringankan.
- **Saran ketentuan**: dari pola utama ke daftar pasal SK Tabel 1 sesuai status terlapor (PP 94/2021 untuk PNS, Permenparekraf
  10/2024 untuk PPPK) [P `T1`, `ketSaran()`]; PIC menambah/menghapus butir; teks diktum dirangkai otomatis [P `ketDiktum()`].
  Pemetaan Tabel 1 → pasal disimpan sebagai konfigurasi kode `Config\Disiplin::$tabelSatu` [I] (bukan tabel), karena tetap
  menurut SK. Butir ketentuan: pasal, ayat, huruf, **angka** (DBV-504, K-43 butir 1) → label "Pasal … ayat (…) huruf … angka …";
  bab/butir Kepmen SK/44/2022 menunggu K-3.
- Dokumen wajib D3.1, D3.2, D3.3 (tidak wajib bila `tanpa`), D3.4, D3.5. D2.2 boleh diganti versi baru alasan **K04** di Tahap 2
  atau 3 [R §4.2].

**Tahap 4 Analisis Kepegawaian dan Hukum** [R §4.4; P t=4; SK E.3]:
- Ringkasan Tahap 3 (hanya baca). Wajib: usulan tingkat (Ringan/Sedang/Berat/Tidak terbukti), pejabat yang berwenang menetapkan
  (dari matriks). **Hanya kolom catatan** telaah kepegawaian dan telaah hukum (opsional), tanpa pilihan sesuai/belum. **D4.1
  opsional.**

**Tahap 5 Keputusan** [R §4.5; P t=5; PP 94/2021 Ps 33]:
- Wajib: nomor keputusan, tanggal ditetapkan, hasil; bila terbukti: jenis hukuman (dari `dis_jenis_hukuman` aktif sesuai
  `untuk` = PNS/PPPK terlapor), pelanggaran yang dilakukan (terisi awal dari diktum Tahap 3, dapat disunting), dampak keuangan
  (terisi dari jenis, dapat disesuaikan). Dokumen wajib **D5.1**.
- **Berdampak keuangan? Ya/Tidak** per kasus [P v31 t=5] (K-58 butir E, STREAM 2): terisi awal dari jenis hukuman, dapat diubah PIC
  (tercatat di audit); teks dampak tampil dan wajib bila Ya. Nilai ini (snapshot `dis_keputusan.hk_berdampak_keuangan`, tanpa skema baru)
  menentukan Tahap 7 → 8 atau 9, cakupan Biro Keuangan (FD-06), serta N10/N11/N12 ke Biro Keuangan. Jenis berganti (hukuman pengganti,
  koreksi `ubah`) → kembali mengikuti jenis baru; simpanan semula DBV-506 memulihkan pilihan PIC.
- Opsional: **penandatangan sebenarnya** (nama/jabatan + Plt/Plh, atau **pejabat definitif lain** — K-58 butir J, DBV-512, STREAM 3)
  bila keputusan tidak ditandatangani pejabat penetap hasil snapshot; bila salah satu diisi, pasangannya wajib (DBV-504, K-43 butir
  6a). Snapshot `pejabat_penetap` tidak berubah. **Plt/Plh + hukuman sedang/berat = peringatan** (K-44 diputuskan, K-58 butir D,
  STREAM 2): "Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan." Tidak
  menghalangi penyelesaian Tahap 5; SK yang kemudian dibatalkan ditangani lewat koreksi/pemulihan (FD-21).
- Jenis berkelompok `ditunda` (tunkin 25% PNS) di-seed **nonaktif** (K-11 = A), sehingga tidak muncul di pilihan Tahap 5 sampai
  Super Admin mengaktifkannya saat PP Gaji dan Tunjangan terbit; padanannya [P] tetap tersedia.
- Info: tanggal berlaku dihitung di Tahap 6 (hari kerja ke-15/10). Saat selesai → **snapshot** atribut jenis (FD-17), Tahap 6
  fase `ba`. Tenggat Tahap 5 memakai **P02**; tahap lain P08.

**AC-D05.1** Terbukti tanpa ketentuan → 422; **AC-D05.2** saran ketentuan PNS vs PPPK berbeda untuk pola yang sama (fixture);
**AC-D05.3** `tanpa` pemeriksaan tidak mewajibkan D3.3; **AC-D05.4** Tahap 4 dapat diselesaikan tanpa D4.1 dan tanpa catatan;
**AC-D05.5** pejabat di luar matriks aktif → 422; **AC-D05.6** jenis hukuman PPPK untuk terlapor PNS → 422; **AC-D05.7**
snapshot tidak berubah walau master jenis diubah sesudahnya; **AC-D05.8** tenggat Tahap 5 dihitung dari P02.; **AC-D05.9** (K-31) penanda
itikad buruk dapat dipasang saat Tahap 5 ditutup dengan hasil `tidak_terbukti` untuk pelapor pegawai/manual bernama, ditolak 422
untuk pelapor anonim atau hasil `terbukti`; "Bukti dan dasar penilaian" wajib (K-43, sama dengan Tahap 2); **AC-D05.10** (K-43)
D2.2 dapat diganti versi baru selama Tahap 3; tanpa alasan → 422 `errors.alasan_versi`; alasan selain K04 → tersimpan dengan
peringatan (penyisiran 4, CR-412; semula 422); sesudah Tahap 3 → 422. **AC-D05.11** (K-44 diputuskan, K-58 butir D; menggantikan aturan CR-265) Tahap 5 dengan
`penandatangan_sebagai` `plt`/`plh`, hasil `terbukti`, dan jenis hukuman tingkat `sedang`/`berat` **dapat diselesaikan**; DTO memuat
peringatan "Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan." (bukan
422); Plt + ringan, Plt + tidak terbukti, dan `definitif` tanpa peringatan. **AC-D05.12** (K-58 butir E) isian "Berdampak keuangan?"
terisi dari jenis; PIC mengubahnya → tercatat di audit; Ya tanpa teks dampak → `kurang.isian`; Tidak → Tahap 7 lanjut ke Tahap 9,
tanpa cakupan Biro Keuangan dan tanpa N10/N11/N12 ke Biro Keuangan; jenis berganti → nilai mengikuti jenis baru. **AC-D05.13** (K-58
butir J, DBV-512) `penandatangan_sebagai` `definitif` + nama dan jabatan sesuai SK dapat disimpan dan diselesaikan.

### 7.6 D-06 — Pemeriksaan–Keputusan FE (MAKE-507)

Panel Tahap 3 (termasuk editor ketentuan terstruktur: chip saran + tambah butir peraturan/pasal/ayat/huruf), Tahap 4, Tahap 5
(pilih jenis hukuman dengan info otomatis dasar/masa/dampak/blokir/upaya, peringatan "Belum berlaku", info jalur berikutnya).
**AC-D06.1** chip saran menambah butir dan teks diktum ikut berubah; **AC-D06.2** daftar jenis hukuman mengikuti status terlapor;
**AC-D06.3** keyboard dan ARIA editor ketentuan (Tab, Enter, hapus chip dengan tombol berlabel).

### 7.7 D-07 — Penyampaian–Penutupan BE (MAKE-508)

**Tahap 6 Penyampaian** [R §4.6; P t=6, `approve()`, `efektif()`; PP 79/2021; PP 94/2021 Ps 38; PerBKN 6/2022 Ps 50;
Permenparekraf 10/2024 Ps 26]:
- Fase `ba`: tanggal penyampaian, hadir/tidak hadir, tanggal diterima (wajib bila tidak hadir); dokumen **D6.1**. Selesaikan →
  fase `masa`: `tgl_diterima`, `batas_upaya` = diterima + P07 HK, `rencana_efektif` = diterima + 15 HK (PNS) / 10 HK (PPPK);
  keputusan tampil di Keputusan Saya + **N06**.
- Fase `masa`: (a) ada upaya administratif (dicatat terlapor **N08** ke PIC, atau dicatat PIC) → wajib putusan, nomor, tanggal,
  hukuman pengganti bila Memperingan/Memperberat/Mengubah, tanggal berlaku bila bukan dibatalkan/tidak dapat diterima; dokumen
  **D6.2** (oleh terlapor/PIC) + **D6.3**; (b) tanpa pengajuan → menunggu `batas_upaya` lewat; (c) jenis tanpa upaya → "Tandai tidak
  ada upaya administratif". Pemutus: banding → BPASN; keberatan → pemutus pada matriks untuk pejabat penetap Tahap 4.
  **K-58 butir G (STREAM 2):** pengajuan lewat batas P07 (oleh PIC maupun terlapor) dan pengajuan atas jenis tanpa hak upaya (oleh PIC)
  dapat dicatat dengan peringatan "pemutus dapat menetapkan tidak dapat diterima" (bukan 422 `masa_upaya_berakhir`/`upaya_tidak_tersedia`).
  **K-58 butir I (STREAM 2):** urutan tanggal (penyampaian < keputusan, diterima < penyampaian, pengajuan < diterima, putusan < pengajuan,
  berlaku < diterima, dan sejenisnya di koreksi) menjadi peringatan "pastikan sesuai dokumen"; tanggal kejadian di masa depan tetap 422.
- "Tetapkan tanggal efektif": efektif = tanggal berlaku putusan, atau `rencana_efektif` (termasuk putusan tidak dapat diterima) sebagai
  **isian awal** yang dapat diubah PIC sesuai dokumen; bila berbeda dari hitungan → alasan wajib (`alasan_tgl_efektif`, DBV-513) +
  peringatan, tercatat di audit; `tgl_akhir`, blokir, riwayat, dan periode seharusnya mengikuti tanggal yang ditetapkan (K-58 butir F,
  STREAM 3);
  putusan Mencabut/Membatalkan atau hasil Tidak terbukti → **Tahap 9** + N12 (pemulihan nama baik); selain itu pemblokiran
  dibuat (FD-14) dan **Tahap 7** + **N10** ke terlapor (+ Biro Keuangan bila berdampak keuangan). **N09** bila ada putusan.

**Tahap 7 Eksekusi SDM** [R §4.7]: tabel dampak (hanya kondisi setelah hukuman: riwayat disiplin, KGB, kenaikan pangkat,
promosi/mutasi). Selesaikan → **riwayat hukdis ditulis otomatis** (FD-13; data: `id_tingkat_hukdis`/`id_jenis_hukdis` dari
pemetaan K-28, `id_pangkat` dari `pegawai_kp` (PPPK: K-26), `tmtsk` = tanggal efektif, `no_sk`/`tgl_sk` = keputusan,
`akhir_hukdis` = efektif + masa, `aturan_dilanggar` = diktum (dipotong ≤ 255 dengan nomor kasus di `keterangan` [I]),
`alasan_hukuman` = ringkasan pelanggaran, berkas SK = D5.1) dalam transaksi yang sama; gagal tulis → tahap tidak berpindah, 422
`riwayat_gagal` dengan pesan validasi riwayat. D7.1 tidak wajib. Lanjut ke Tahap 8 bila isian per kasus "Berdampak keuangan?" Tahap 5
= Ya (K-58 butir E), selain itu Tahap 9.

**Tahap 8 Eksekusi Keuangan** [R §4.8; P t=8]: D8.1 nota penerusan + D8.2 bukti realisasi; periode realisasi pertama
(`YYYY-MM`); **periode seharusnya** = bulan efektif bila tanggal efektif ≤ P09, selain itu bulan berikutnya [Permenpar 4/2026 Ps 30];
periode lebih lambat → alasan wajib; **periode sebelum bulan efektif dapat dicatat dengan peringatan + alasan wajib** (bukan 422; K-58
butir H, STREAM 3; alasan memakai kolom `dis_eksekusi.alasan_terlambat` sebagai "alasan selisih periode" [I], tanpa DBV) dan tabel
pencocokan Tahap 9 menandainya "Periksa"; isian **"Nilai potongan/penyesuaian"** angka (K-58 butir B).

**Tahap 9 Penutupan** [R §4.9; P t=9]: tabel pencocokan otomatis (jenis hukuman ↔ riwayat SIMPEG ↔ realisasi keuangan;
pemblokiran; jumlah dokumen) + daftar periksa rekonsiliasi 4 butir (+ pemulihan nama baik bila tidak terbukti/dibatalkan) →
keadaan `selesai`, nomor arsip `ARS-DIS-<tahun>-<urut>` (D9.1 opsional [I]). Tidak ada retensi/hapus.

**Koreksi/pemulihan** (FD-21) [P `applyKoreksi()`]: hanya kasus berefektif dan tidak dibatalkan; dasar (4 opsi), hasil
(`ubah`/`tanggal`/`batal`), DK.1 + DK.2, tenggat P04. Simpan → blokir dihitung ulang/dibuka, riwayat hukdis diperbarui
(K-24), kasus kembali ke Tahap 7 (ubah/tanggal; centang Tahap 9 dikosongkan) atau ditutup "Selesai · dibatalkan"; N12 ke terlapor
dan Biro Keuangan.

**Job `disiplin:harian`** (ADR-037): buka blokir yang `akhir` ≤ hari ini (N11 ke terlapor dan PIC, **+ Biro Keuangan untuk kasus
berdampak keuangan** — K-58 butir C, STREAM 2); idempoten; kode keluar bermakna; `GET_LOCK`.

**Menu pegawai:** `saya/keputusan` (DTO: nomor kasus, judul hasil, jenis hukuman, nomor/tanggal keputusan, tanggal diterima,
batas upaya + sisa HK, pemutus yang dituju, rencana/tanggal efektif, berakhir, dampak (blokir per layanan, dampak keuangan +
periode), status upaya; **tanpa** pelapor, saksi, uraian internal, atau dokumen tahap 1–4); catat upaya administratif (dalam masa
P07, sekali per kasus, berkas wajib); Koreksi Data (hanya untuk kasus berefektif miliknya; bukti wajib; N03 ke PIC; PIC
menyelesaikan dalam P03 HK → N12).

**AC-D07.1** tanggal efektif PNS = HK ke-15 dan PPPK = HK ke-10 sejak diterima, melewati hari libur (fixture kalender);
**AC-D07.2** `batas_upaya` = HK ke-14; pengajuan sesudah batas **dicatat dengan peringatan** (K-58 butir G; semula 422
`masa_upaya_berakhir`); **AC-D07.3** fase masa tanpa pengajuan: tanggal efektif dapat ditetapkan dan "tidak ada upaya" dapat
ditandai sebelum batas lewat **dengan peringatan** "masa pengajuan belum berakhir"; upaya yang masuk kemudian dalam batas → koreksi/
pemulihan FD-21 (penyisiran 1–2, CR-411; semula ditolak); **AC-D07.4** putusan Membatalkan → Tahap 9 tanpa blokir dan tanpa riwayat hukdis;
**AC-D07.5** putusan Memperingan dengan pengganti → jenis + blokir + masa mengikuti pengganti; **AC-D07.6** menyelesaikan Tahap 7
menulis tepat satu baris `riwayat_hukdis` status 1 bertaut di `dis_eksekusi`, snapshot `pegawai_hukdis` ikut, lampiran SK tersimpan;
**AC-D07.7** kegagalan tulis riwayat membatalkan seluruh transisi (tahap tetap 7, tanpa baris/berkas sisa); **AC-D07.8** kasus
dengan isian "Berdampak keuangan?" = Tidak melewati Tahap 8 (K-58 butir E); **AC-D07.9** periode seharusnya: efektif tanggal 20 → bulan sama, tanggal 21 → bulan
berikutnya (P09 = 20); **AC-D07.10** job membuka blokir tepat pada `akhir` dan tidak mengirim N11 dua kali; **AC-D07.11** koreksi
`batal` membuka semua blokir dan menandai kasus dibatalkan; **AC-D07.12** `saya/keputusan` akun lain → 404, dan DTO tidak memuat
kunci pelapor/uraian (test bentuk JSON); **AC-D07.13** N06, N08, N09, N10, N11, N12 terkirim ke penerima yang benar sesudah commit
dan payload tanpa isi kasus (BPD-8); **AC-D07.14** Biro Keuangan hanya mengunduh D5.1/D8.1/D8.2; **AC-D07.15** (K-43) kasus
dengan hasil Tahap 5 `tidak_terbukti` tetap melalui Tahap 6 (penyampaian + pemulihan nama baik), lalu langsung ke **Tahap 9
Penutupan**: Tahap 7 dan 8 dilewati (tanpa log tahap, tanpa blokir, tanpa riwayat hukdis, tanpa N10); test memeriksa urutan log
tahap 5 → 6 → 9. Penyelesaian umum MAKE-506 masih `tahap + 1` dengan batas Tahap 5, sehingga aturan ini dipasang MAKE-508.
**AC-D07.16** (K-58 butir F, DBV-513) tanggal efektif yang ditetapkan berbeda dari hitungan tanpa alasan → `kurang.isian`
`alasan_tgl_efektif`; dengan alasan → tersimpan, peringatan tampil, audit memuat nilai hitungan dan nilai yang ditetapkan; `tgl_akhir`,
blokir, riwayat (TMT), dan periode seharusnya mengikuti tanggal yang ditetapkan. **AC-D07.17** (K-58 butir H) periode realisasi
sebelum bulan efektif tanpa alasan → `kurang.isian`; dengan alasan → tersimpan dengan peringatan; Tahap 9 menandai baris keuangan
"Periksa". **AC-D07.18** (K-58 butir I) setiap urutan tanggal yang terbalik (mis. diterima < penyampaian) tersimpan dengan peringatan
"pastikan sesuai dokumen"; tanggal di masa depan tetap 422. **AC-D07.19** (K-58 butir C) N11 untuk kasus berdampak keuangan juga
terkirim ke petugas Biro Keuangan aktif saat masa hukuman berakhir (`tgl_akhir` tercapai), terlepas dari ada/tidaknya blokir, sekali per
kasus dan aman dijalankan ulang (asumsi 8 CR-410 diubah Sahisnu, CR-411).

### 7.8 D-08 — Penyampaian–Penutupan FE (MAKE-509)

Panel Tahap 6 (dua fase), 7, 8, 9; koreksi/pemulihan; Keputusan Saya (bar 4 langkah, kartu hak upaya + sisa HK, dampak setelah
efektif, unduh keputusan/berita acara); Catat Pengajuan; Koreksi Data; tampilan Biro Keuangan (kartu keputusan + dokumen keuangan +
catatan "tidak tersedia untuk peran Anda") [P]. **AC-D08.1** kartu hak upaya setelah batas lewat tetap menyediakan "Catat pengajuan" dengan peringatan "pemutus dapat menetapkan
tidak dapat diterima" (K-58 butir G; semula tidak tampil); **AC-D08.2**
form catat pengajuan mewajibkan dua berkas + pernyataan; **AC-D08.3** isian bulan memakai `UiMonthPicker`; periode
sebelum bulan efektif menampilkan peringatan dan isian alasan wajib (K-58 butir H; semula ditolak); **AC-D08.4** tampilan Biro Keuangan tanpa tab Pihak/Riwayat.

**Beranda pegawai** (K-49) [P `vBeranda()`]: route `/disiplin/beranda`, menu pertama grup modul untuk pegawai (G); pegawai yang
membuka grup modul diarahkan ke Beranda [I]. Isi: (1) kartu "Tentang layanan ini" (teks tetap [P], dasar SK Sesmen 116/2026, PP
94/2021, Permenparekraf 10/2024, PP 79/2021); (2) kartu "Ingin melaporkan dugaan pelanggaran?" dengan tombol "Buka WBS Kemenpar"
(tab baru, `rel="noopener noreferrer"`) ke `wbs_url` dari `Config\Disiplin` (env `disiplin.wbsUrl`, **belum diisi**); bila kosong
tombol disabled dengan tooltip "Alamat WBS Kemenpar belum dikonfigurasi" [I]; modul **tidak** menerima laporan langsung (SK C.1.c);
(3) kartu "Keputusan dan permohonan Anda": jumlah keputusan disiplin milik akun (hanya yang sudah tampil di Keputusan Saya, BPD-10
[I]) dan jumlah permohonan koreksi data yang sedang diproses + tombol ke Keputusan Saya dan Koreksi Data, catatan "Rincian keputusan
hanya dapat dilihat oleh Anda."; (4) kartu "Statistik <tahun> (anonim)": kasus teregistrasi, kasus selesai, keputusan ditetapkan
tahun berjalan menurut tanggal registrasi, angka 0–4 → "<5" + tautan "Lihat Dashboard Disiplin". Data dari `GET saya/beranda`
(§6.1; BE `saya/beranda` dikerjakan di MAKE-516 bersama sisa BE irisan 3, sehingga MAKE-509 murni FE — K-55). **AC-D08.5** Beranda tidak memuat nomor kasus, nama, unit,
atau rincian keputusan selain jumlah milik sendiri (test bentuk JSON `saya/beranda`); **AC-D08.6** statistik 0–4 tampil "<5";
**AC-D08.7** `wbs_url` kosong → tombol disabled + tooltip; terisi → tautan tab baru; **AC-D08.8** urutan menu pegawai sesuai
[P `MENU`] v31 (Beranda pertama).

### 7.9 D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510)

- **Dashboard** [P `stats()`, `vDashboard()`; R §5]: KPI teregistrasi, berjalan, selesai, tidak dilanjutkan, lewat tenggat; kasus
  berjalan per tahap; jenis keputusan (Ringan/Sedang/Berat/Tidak terbukti; Sanksi moral bila Kode Etik ada); ketepatan waktu (%
  tahap selesai ≤ batas, median registrasi → keputusan dalam HK); kepatuhan eksekusi (eksekusi SDM selesai, pemblokiran aktif,
  potongan tepat periode, koreksi/pemulihan). **Tanpa** kartu Keadilan dan Konsistensi sanksi dan tanpa unsur Pembelajaran
  Integritas [R §5]. Bagian ini hanya untuk P (angka asli); G dan K menerima versi anonim, dan filter tahun diganti saringan periode (lihat
  butir "Saringan periode" dan "Dashboard anonim" di bawah, v1.10).
- **Laporan anonim** (SK F.6) [P `vPublik()`]: 6 indikator agregat, angka < 5 disamarkan, xlsx/pdf; unduhan diaudit.
- **Laporan Semester** [P `vSemester()`; SK F.1, F.3, F.4]: jumlah dan jenis laporan per sumber, ketepatan waktu per tahap,
  ketepatan pelaksanaan keputusan (SDM), kesesuaian tindak lanjut keuangan (tepat periode), jumlah koreksi data/pemulihan, kasus
  teregistrasi/berjalan, kelengkapan rekonsiliasi, laporan beritikad buruk (K-14 = A); baris "dari luar sistem"
  (kepatuhan penugasan berisiko, kepatuhan unit kerja) ditampilkan sebagai catatan isian manual. **Tanpa** indikator kelulusan
  Pembelajaran Integritas [R §5]. Dihitung **per periode semester** (prototipe belum memisah periode). PDF (TCPDF, kop) dan xlsx.
- **Validasi Promosi/Mutasi** [R §5; SK E.2]: masukan NIP + jenis (Promosi/Mutasi/Penugasan berisiko); butir (1) status hukuman:
  blokir `promosi` aktif → "Tidak dapat diproses"; (2) kelulusan Pembelajaran Integritas (K-13); (3) persyaratan integritas lain =
  teks tetap. Hasil + pemberitahuan kepada pegawai (SK E.2.f); "Catat hasil validasi" → `dis_validasi` + audit.
- **Notifikasi**: katalog §7.12.
- **Jejak Audit** (FD-33): baca `audit_logs` entitas `dis_%`, filter, paginasi; isi before/after ditampilkan ringkas tanpa path
  berkas; hanya A.

- **Saringan periode** (K-51, K-52) [P `perFilter()`, `perOpts()`]: `semua` (hanya P), Tahun berjalan, Semester II tahun berjalan,
  Semester I tahun berjalan, Tahun lalu; kasus dihitung menurut tanggal registrasi (`dis_kasus.created_at` dikonversi WIB [I]):
  Semester I = Januari–Juni, Semester II = Juli–Desember. Bawaan: P = `semua`, G/K = tahun berjalan.
- **Dashboard anonim G dan K** (K-51) [P `vDashPeg()`]: DTO terbatas = kasus teregistrasi, kasus selesai, keputusan ditetapkan,
  keputusan menurut tingkat (Ringan, Sedang, Berat, Tidak terbukti), semua angka 0–4 → `"<5"`; tanpa nama, NIP, unit, nomor kasus,
  per tahap, lewat tenggat, pola, tren, maupun unduh laporan (SK F.6). Hanya P menerima angka asli.
- **Dashboard operasional P, tambahan v31** (K-52) [P `vDashboard()`, `stats()`]: (1) saringan "Unit Eselon I terlapor" = `dis_kasus.id_unit`
  (snapshot registrasi; master `unit` = Unit Eselon I), label dari `terlapor_unit` snapshot, pilihan = unit yang ada pada kasus
  [I] (prototipe menurunkan Eselon I dari nama unit `es1()`); "Cakupan: n kasus"; (2) **kasus per pola perbuatan**: pola utama Tahap 3,
  atau perkiraan pola Tahap 2 bila belum diperiksa; baris 1–13 + "Di luar Tabel 1", lalu daftar uraian `pola_lainnya_uraian` (dari
  sumber pola yang sama) [P]; (3) **tren bulanan 6 bulan** terakhir s.d. bulan berjalan: kasus masuk (bulan registrasi) dan keputusan
  ditetapkan (bulan `dis_keputusan.tanggal`), dihitung atas kasus yang lolos saringan [P]; (4) **keberatan dan banding
  administratif**: diajukan, putusan Menguatkan, Mengubah, Membatalkan, Tidak dapat diterima, belum diputus. Pemetaan nilai
  `putusan` (keputusan Sahisnu 15-12-2026, K-54 butir 6): Menguatkan = `memperkuat`; Mengubah = `memperingan`, `memperberat`,
  `mengubah`; Membatalkan = `mencabut`, `membatalkan`; Tidak dapat diterima = `tidak_diterima` (kategori sendiri); belum diputus = diajukan − yang sudah berputusan. Jenis keputusan "Tidak terbukti"
  mencakup kasus yang dibatalkan/dicabut lewat upaya [P `stats()`] [I].
- **Kasus Berdampak Keuangan** (K-50) [P `vKeu()`, `perKeu()`]: `GET disiplin/keuangan` (K). Cakupan = kasus hasil terbukti dengan
  `hk_berdampak_keuangan` = 1 (isian per kasus Tahap 5, K-58 butir E) yang sudah di Tahap ≥ 6 atau selesai. K-45 diputuskan: seed
  b1/b2/b3/pb2/pb3 berdampak keuangan (DBV-511). Periode potongan: mulai = `periode_seharusnya` (P09), akhir =
  mulai + `hk_masa_bulan` − 1 (tanpa masa = "dan seterusnya"). Status per kasus (urutan uji): belum ada tanggal efektif → "Menunggu
  tanggal efektif"; Tahap 8 berjalan → "Perlu tindak lanjut (Tahap 8)"; tanpa masa → "Gaji dan tunjangan dihentikan"; akhir ≥ bulan
  berjalan → menurut atribut jenis (K-58 butir B, STREAM 2): persen tunkin > 0 → "Potongan berjalan", bermasa tanpa persen →
  "Penyesuaian berjalan" (tanpa masa tetap "Gaji dan tunjangan dihentikan"); selain itu "Selesai". **4 KPI**: Perlu tindak lanjut
  (Tahap 8), **Potongan/penyesuaian berjalan**, Menunggu tanggal efektif, **Tindak lanjut dimulai tepat periode** = "x / y" (y = kasus Tahap 8 selesai dengan `periode_realisasi` terisi, x = yang
  `periode_realisasi` ≤ `periode_seharusnya`). Daftar: Nomor kasus, Terlapor (nama + unit), Dampak keuangan (teks), Tanggal efektif,
  Periode, Status, aksi Buka; "Perlu tindak lanjut" paling atas [P]. Data minimum (tanpa pelapor, uraian, dokumen pemeriksaan;
  FD-06).

**AC-D09.1** (diubah v1.10, K-51) akun G **dan K** menerima `"<5"` untuk angka 0–4 dan angka asli ≥ 5, hanya pada DTO anonim
terbatas; **hanya P** menerima angka asli dan bagian operasional (test bentuk JSON per peran); **AC-D09.2** dashboard tidak
memuat kunci keadilan/konsistensi; **AC-D09.3** laporan semester memisah periode (kasus di luar semester tidak dihitung, aturan
tanggal per indikator: kasus = tanggal registrasi, keputusan = tanggal penetapan, eksekusi = tanggal efektif [P catatan
`vPublik`]); **AC-D09.4** xlsx tanpa injeksi formula (`EksporTabel::aman`); **AC-D09.5** validasi: pegawai dengan blokir promosi
aktif → tidak dapat diproses; blokir berakhir kemarin → dapat diproses; **AC-D09.6** Jejak Audit menolak role selain 1 dan hanya
menampilkan entitas `dis_%`; **AC-D09.7** unduhan laporan tercatat di audit; **AC-D09.8** saringan periode: kasus registrasi 30 Juni
masuk Semester I, 1 Juli masuk Semester II (WIB); `periode=semua` dari G/K → 422; **AC-D09.9** saringan `unit` hanya untuk P
(G/K mengirim `unit` → 422, bukan diabaikan; K-54 butir 9) dan menghitung menurut `id_unit` snapshot; **AC-D09.10** pola 0 dihitung sebagai "Di luar Tabel 1" dan
uraiannya tercantum; kasus Tahap 2 tanpa Tahap 3 memakai perkiraan pola; **AC-D09.11** tren 6 bulan: masuk per bulan registrasi,
diputus per bulan tanggal keputusan; **AC-D09.12** hasil upaya sesuai pemetaan empat kategori (`tidak_diterima` → "Tidak dapat diterima", bukan Menguatkan);
**AC-D09.13** `keuangan`: status dan 4 KPI sesuai aturan di atas (termasuk batas akhir periode = bulan berjalan → berjalan), hanya K
(P/G → 403/404), tanpa kunci pelapor/uraian.

### 7.10 D-10 — Dashboard, laporan, pengaturan FE (MAKE-511)

Dashboard (bar horizontal, KPI), Unduh laporan (pratinjau tabel + `UiExportMenu`), Laporan Semester (pilih semester/tahun +
unduh), Validasi Promosi/Mutasi, Pengaturan 5 tab (tabel ⋮: Edit → Aktifkan/Nonaktifkan → Hapus; parameter berupa tabel dengan
isian angka + simpan per baris dengan `ConfirmDialog`; jenis hukuman: kolom terkunci tampil disabled dengan tooltip "Sudah dipakai
kasus"), Jejak Audit (filter `UiDrawer` + `UiChip`). **AC-D10.1** urutan ⋮ sesuai AGENTS.md §1; **AC-D10.2** label kebijakan
internal pada P05/P08; **AC-D10.3** grafik/bar memakai teks angka yang sama dengan `"<5"`. **Tambah petugas** (K-40): pegawai
dipilih lewat pencarian nama/NIP dengan pola Registrasi (min. 3 huruf, maks 6 hasil, jabatan · unit, kartu pegawai + "Ganti",
daftar hasil ke bawah); akses pencarian untuk Super Admin (role 1) disediakan di MAKE-510 (endpoint kandidat atau
`disiplin/pegawai` diperluas). **AC-D10.4** Tambah petugas tidak memakai input NIP polos.

**Tambahan v1.10** (K-50..K-52): halaman **Kasus Berdampak Keuangan** `/disiplin/keuangan` (menu pertama K; 4 kartu KPI + tabel
`page-fill`/`table-fill`, aksi baris tombol ikon "Buka" `disiplin-keu-buka-<id>`, catatan tugas Biro Keuangan [P `vKeu()`]);
Dashboard untuk G dan K = versi anonim [P `vDashPeg()`] dengan saringan Periode (`UiSelect`) dan catatan "Angka di bawah 5
ditampilkan sebagai “<5”…"; Dashboard P: saringan "Periode registrasi" + "Unit Eselon I terlapor" (`UiSelect`) + "Cakupan",
kartu kasus per pola (bar 1–13 + "Di luar Tabel 1", label pola dipendekkan dengan teks lengkap di `UiTooltip`, daftar uraian),
tabel tren bulanan (Bulan, Kasus masuk, Keputusan ditetapkan), kartu keberatan dan banding (Diajukan, Menguatkan, Mengubah,
Membatalkan, Tidak dapat diterima, belum diputus). **AC-D10.5** G/K tidak melihat saringan unit, tombol unduh, maupun kartu operasional; **AC-D10.6**
urutan menu Biro Keuangan sesuai [P `MENU`] v31 (Kasus Berdampak Keuangan pertama); **AC-D10.7** label pola panjang terbaca lewat
tooltip dan `aria-label`, bukan atribut `title`.

### 7.11 D-11 — Jalur Kode Etik (MAKE-512, dicadangkan)

**Ditunda** (K-3 = B): dikerjakan sesudah ada arahan pimpinan. Sampai itu, pilihan jalur Kode Etik di Tahap 2 disabled dengan
tooltip "Menunggu arahan pimpinan". Isi menurut prototipe [P `keFields()`, `HOWKE`, `STKE`, `majHtml()`]: Tahap 2 PyB + surat
perintah PyB kepada Majelis + anggota Majelis; Tahap 3 Pemeriksaan Majelis; Tahap 4 Rekomendasi Majelis (D4.3, Format D; tautan
kasus jalur Disiplin bila ada indikasi); Tahap 5 Keputusan PyB (sanksi moral; berlaku sejak ditetapkan); Tahap 6 Penyampaian
Sanksi (D6.1, D6.4 surat permohonan maaf); Tahap 7 Pencatatan Riwayat (**centang manual + D7.1 tetap ada**, tanpa pemblokiran,
tanpa I-DIS) [R §4]. Semua layar berlabel "Sementara · menunggu arahan pimpinan".

### 7.12 Katalog notifikasi

Kode mengikuti prototipe [P `notify()`]; N04 (pengajuan dikembalikan verifikator) gugur bersama FD-04; N01, N02, N05, N07, N14
tidak dipakai prototipe v28/v31 [I].

| Kode | Pemicu | Penerima | Isi (tanpa isi kasus, BPD-8) |
|---|---|---|---|
| N03 | Pegawai mengajukan koreksi data | PIC aktif | "Permohonan koreksi data <nomor>" |
| N06 | Tahap 6 fase `ba` selesai | Terlapor | "Keputusan disiplin tersedia di Keputusan Saya; batas mengajukan <upaya> <tanggal>" |
| N08 | Terlapor mencatat upaya administratif | PIC aktif | "<Jenis> dicatat terlapor · <nomor kasus>" |
| N09 | Putusan upaya administratif dicatat | Terlapor | "<Jenis> diputus: <putusan>" |
| N10 | Tanggal efektif ditetapkan (terbukti) | Terlapor; Biro Keuangan bila berdampak keuangan (isian per kasus, K-58 butir E) | tanggal efektif, layanan yang diblokir, dasar (nomor keputusan), dibuka otomatis, mekanisme koreksi (SK E.2.f) |
| N11 | Masa hukuman berakhir (job) | Terlapor, PIC aktif; Biro Keuangan bila berdampak keuangan (K-58 butir C) | "Masa hukuman berakhir; layanan tidak lagi diblokir" |
| N12 | Tidak terbukti/dibatalkan; koreksi/pemulihan selesai; koreksi data selesai | Terlapor/pemohon; Biro Keuangan untuk koreksi keputusan | ringkas hasil |
| N13 | Laporan ditandai beritikad buruk | — | **tidak dikirim** (K-14 = A: penanda + indikator semester, tanpa notifikasi) |

---

## 8. Aturan lintas modul

- **Pegawai:** modul hanya membaca `pegawai` dan snapshot jabatan/pangkat; snapshot terlapor disalin ke kasus saat registrasi
  dan tidak ditulis balik. Perubahan jabatan sesudah registrasi tidak mengubah kasus [I].
- **RBAC:** tidak ada role baru; petugas = penugasan data `dis_petugas` (FD-03, FD-29). Super Admin tidak otomatis menjadi PIC.
- **Riwayat hukdis:** modul menulis lewat `RiwayatServiceInterface` (BPD-15). Penulisan itu ikut memicu sinkron snapshot
  `pegawai_hukdis`, pencatatan perubahan ke SIMAPI (jenis data 13, `AturanTrigger.php:41`), dan audit, sama seperti input manual.
  Menu Hukuman Disiplin Super Admin tetap jalur koreksi manual [R §4.7]. Baris yang ditulis modul diberi penanda di `keterangan`
  (nomor kasus) agar dapat dikenali [I].
- **Halo Simpeg:** tidak berbagi tabel/kode; nama `disiplin_ticket` tidak dipakai modul (FD-27).
- **Notifikasi Fase 4:** (K-25 = A) modul memakai `NotifikasiService::kirim()` dengan `modul = 'disiplin'`; tidak mengubah
  perilaku cuti/TB/IB/PMK (test regresi notifikasi layanan tetap hijau).
- **Hari libur:** Master Data › Hari Libur adalah satu-satunya sumber; perubahan hari libur sesudah tanggal dihitung **tidak**
  menghitung ulang tanggal yang sudah tersimpan (batas upaya, rencana efektif) [I, dicatat di README].
- **Tukin/penggajian:** tidak disentuh (FD-34, K-27).
- **KGB, kenaikan pangkat, promosi/mutasi:** modul menyediakan status blokir (`StatusBlokirDisiplin`); modul lain yang kelak dibuat
  wajib membacanya. Perubahan pada modul lain = CR terpisah (K-12).
- **Privasi:** isi kasus, identitas pelapor, dan dokumen tidak masuk log aplikasi, antrean, payload push, fixture, atau README.

## 9. Ketergantungan

| Dari | Ke | Catatan |
|---|---|---|
| PRD v1.0 (register §12 dijawab) | Semua koding | §0.1 |
| Dokumen DBV-501 disetujui | Migration DBV-501 → MAKE-503 | Skema dulu |
| K-25 = A, K-28 = A | DBV-501 | ALTER `inbox` + seeder pelengkap jenis hukuman masuk DBV-501 |
| MAKE-503 | MAKE-504 → MAKE-506 → MAKE-508 → MAKE-510 | BE per irisan berurutan |
| Kontrak BE irisan n beku (README) | FE irisan n (MAKE-505/507/509/511) | FE boleh menyiapkan kerangka lebih dulu |
| K-2 (PN-D2) | Data matriks go-live | Tidak menahan kode |
| K-12 = A, K-24 = A, K-26 = A | MAKE-508 | Penulisan riwayat dan blokir (CR kecil Definisi `Hukdis`) |
| K-13 = C (PN-D4) | Butir Pembelajaran Integritas di MAKE-510 | Tampil "Data belum tersedia", tidak memblokir |
| K-3 = B (PN-D3) | MAKE-512 | Ditunda sampai arahan pimpinan |
| Semua irisan + QA | MAKE-513 → PR ke `main` | §11 |

## 10. Urutan kerja

| M | Isi | Key | Menunggu |
|---|---|---|---|
| M0 | Laporan pemahaman (tanpa kode): cek ulang rujukan `path:baris`, usulan atas butir [I], rencana berkas bersama ⛔ Sahisnu | — | PRD v1.0 |
| M1 | Dokumen DBV-501 ⛔ persetujuan DB Validator → migration + seeder | DBV-501 | M0 |
| M2 | Fondasi BE ✔ | MAKE-503 | M1 |
| M3 | Irisan 1 BE → FE ✔ | MAKE-504, MAKE-505 | M2 |
| M4 | Irisan 2 BE → FE ✔ | MAKE-506, MAKE-507 | M3 |
| M5 | Irisan 3 BE → FE (+ job harian) ✔ | MAKE-508, MAKE-516, MAKE-509 | M4 |
| M6 | Irisan 4 BE → FE ✔ | MAKE-510, MAKE-511 | M5 |
| M7 | (ditunda, K-3 = B; sesudah arahan pimpinan) Jalur Kode Etik | MAKE-512 | M6 |
| M8 | QA Lapis 1 modul (checklist `docs/disiplin/Checklist_QA_Disiplin.md`), README, laporan akhir, catatan deploy (crontab `disiplin:harian`, parameter, petugas awal) ⛔ Sahisnu → PR `[CR][DBV]` ke `main` — **Status 28-12-2026: dokumen siap; menunggu sinkron `main` dan review** (PR #49 belum dibuka/di-ready-kan). **29-12-2026:** sinkron `main` di `fitur/disiplin-make-513` (CI hijau); uji manual 27 butir oleh Sahisnu di app demo lokal pada `fitur/disiplin` sebelum PR #49 digabung (`Panduan_Uji_Lokal_Disiplin.md`, MAKE-518); temuan lewat CR | MAKE-513 | M6 (M7 bila ada) |

Setiap M: commit di `fitur/disiplin` → gate cepat → push → CI `quality-gate` hijau → lapor SHA + run CI ke Sahisnu.

## 11. Definition of Done & exit criteria

**Modul DONE** bila: D-01..D-10 (D-11 tidak termasuk selama K-3 = B) memenuhi AC dan ada di `fitur/disiplin` dengan CI hijau; alur
lengkap satu kasus PNS dan satu kasus PPPK dari registrasi sampai penutupan lolos uji end-to-end (BE feature test + Vitest alur
inti); kasus tidak dilanjutkan, buka kembali, upaya administratif (memperkuat, mengubah, membatalkan), dan koreksi/pemulihan
teruji; riwayat hukdis tertulis tepat satu kali per kasus terbukti; tidak ada isi kasus di log/payload (test); regresi riwayat
hukdis, notifikasi layanan, dan Halo Simpeg hijau; QA Lapis 1 modul lolos; README kontrak dan progres `09-Disiplin.md`
lengkap; catatan deploy tercatat; register §12 tanpa ⛔ terbuka untuk task yang sudah dikerjakan; **persetujuan Sahisnu**
lalu PR `[CR][DBV]` ke `main` mengikuti alur tim.

Format laporan per push (blok kode): Status / Branch-SHA-CI / Berkas / Test (jumlah) / Berkas bersama / Deviasi / Blocker.

## 12. Register keputusan

Setiap butir: pertanyaan, opsi, saran, dan keputusan. Kolom Keputusan diisi Sahisnu; butir yang belum dijawab = ⛔ bagi task yang
bergantung padanya (kolom "Menahan"). Butir K-1..K-6 berasal dari `RINGKASAN_KEPUTUSAN.md` §7; K-7 dst. ditemukan saat
menyusun PRD dari prototipe dan kode v2.

**Status 09-12-2026:** seluruh butir K-1..K-28 **diputuskan sesuai kolom Saran** (jawaban Sahisnu 09-12-2026). Opsi yang
berlaku = opsi yang disebut di kolom Saran, termasuk tahapannya (K-12: A sekarang, B sebagai CR sesudah modul di `main`;
K-13: C sekarang, A bila platform dapat mengekspor; K-27: A sekarang, B backlog). Tidak ada lagi butir register yang menahan task.

**Status 11-12-2026:** K-29..K-34 ditambahkan dari asumsi [I] MAKE-504 dan diputuskan Sahisnu. K-29: DBV-502 disetujui DB Validator @`ffebabf`
(11-12-2026); tidak ada lagi butir register yang menahan task.

**Status 11-12-2026 (CR-260):** K-35..K-38 ditambahkan dari asumsi [I] MAKE-505 dan diputuskan Sahisnu: pencarian pegawai
nama/NIP untuk terlapor dan pelapor, ubah isian Tahap 1, urutan pilihan kasus induk, dan otorisasi unduhan lewat modul Disiplin.
Pencarian kasus induk di server masuk backlog. Tidak ada butir register yang menahan task.

**Status 11-12-2026 (CR-261):** hasil cek visual MAKE-505: K-35 direvisi (saringan hanya terlapor, CPNS ikut, daftar hasil ke
bawah), + K-39 (konfirmasi Registrasi) dan K-40 (pencarian pegawai di Tambah petugas, irisan 4). Tidak ada butir yang menahan task.

**Status 11-12-2026 (CR-262):** perbandingan visual MAKE-505 selesai; tujuh perbaikan sebelum MAKE-506 dicatat sebagai K-41.
Tidak ada butir yang menahan task.

**Status 14-12-2026 (DBV-503):** K-42 diputuskan A untuk keduanya (indikasi pidana wajib dijawab; usulan tingkat
`tidak_terbukti`). DBV-503 disetujui DB Validator @`c568bb9` (14-12-2026); K-42 tidak lagi menahan MAKE-506.

**Status 14-12-2026 (K-43):** asumsi [I] MAKE-506 diputuskan Sahisnu (K-43). Butir (2) dan (6b) serta catatan itikad buruk
Tahap 2 (4) dikerjakan CR-264; kolom `dis_ketentuan.angka` (1) dan penandatangan sebenarnya Tahap 5 (6a) diajukan lewat
**DBV-504** (APPROVE WS-2 @`d65cb0a7`, 14-12-2026); aturan tidak terbukti (3) menjadi AC-D07.15 (MAKE-508). MAKE-507 dimulai sesudah
DBV-504 disetujui.

| ID | Pertanyaan | Opsi | Saran | Menahan | Keputusan |
|---|---|---|---|---|---|
| K-1 | **Nilai P05** (unggah dokumen sejak tanggal dokumen) dan **P08** (lama setiap tahap) — kebijakan internal, bukan SK | **A** pakai nilai prototipe (P05 = 3 HK, P08 = 10 HK) sebagai nilai awal berlabel "kebijakan internal", dapat diubah Super Admin. **B** nilai lain dari Biro SDMO sebelum seeder | **A**; Biro SDMO menetapkan sebelum go-live lewat menu Pengaturan (tanpa perubahan kode) | Seeder DBV-501 (tidak menahan bila A) | ✔ Saran disetujui (09-12-2026) |
| K-2 | **Isi matriks kewenangan** penetap ↔ pemutus keberatan (Biro Hukum) | **A** seed baris PPK ("Sesuai PP 79/2021") + baris contoh prototipe berstatus "Contoh"; pilihan contoh di Tahap 4 tampil dengan peringatan; go-live mensyaratkan semua baris "Ditetapkan Biro Hukum". **B** seed hanya PPK; baris lain diisi Super Admin setelah Biro Hukum menetapkan | **B** (tidak ada data contoh yang bisa terpakai di kasus nyata); selama belum ditetapkan, Tahap 4 hanya dapat memilih PPK | Go-live; uji irisan 2–3 memakai data uji | ✔ Saran disetujui (09-12-2026) |
| K-3 | **Jalur Kode Etik dan sanksi moral** (Kepmen SK/44/2022, sementara) | **A** bangun sekarang sebagai "sementara" (MAKE-512 sesudah irisan 4). **B** tunda sampai arahan pimpinan; pilihan jalur Kode Etik disabled dengan tooltip; skema sudah menyediakan kolom `jalur` dan `untuk = KE` | **B** (menghindari membangun alur yang mungkin berubah; skema tetap siap) | MAKE-512 | ✔ Saran disetujui (09-12-2026) |
| K-4 | **Integrasi I-DIS BKN**: lingkup sekarang atau backlog | **A** backlog. **B** sekarang (butuh spesifikasi API BKN, kredensial, dan entri kontrak integrasi Fase 6) | **A** (tidak diminta SK 116/2026; prototipe pun menyebut "tidak diunggah ke I-DIS" untuk Kode Etik) | — | ✔ Saran disetujui (09-12-2026) |
| K-5 | **Kunci tambahan** jenis hukuman yang sudah dipakai kasus: upaya administratif, tanda blokir, dampak keuangan | **A** kunci juga (semua atribut yang memengaruhi kasus); ubah = nonaktifkan + tambah jenis baru. **B** tidak dikunci; kasus lama aman karena snapshot (FD-17) | **A** + snapshot FD-17 (dua lapis: master konsisten dengan keputusan lama, kasus lama tidak bergeser) | MAKE-503 | ✔ Saran disetujui (09-12-2026) |
| K-6 | **Usulan backlog** yang belum dikonfirmasi: (1) permintaan kelengkapan berkas ke pelapor (+ P10), (2) pemeriksaan oleh orang kedua, (3) tabel nama tim pemeriksa yang bisa diubah dengan riwayat | **A** ketiganya backlog. **B** pilih yang masuk lingkup | **A** (tidak diminta SK; prototipe v28 masih memuat (1) sebagai sisa, tidak dibawa — Lampiran B) | — | ✔ Saran disetujui (09-12-2026) |
| K-7 | **Siapa mencatat pengajuan keberatan/banding**: prototipe = terlapor dari Keputusan Saya (salinan surat + tanda terima) | **A** terlapor (prototipe) **dan** PIC atas nama terlapor bila berkas diserahkan langsung. **B** terlapor saja. **C** PIC saja | **A** (terlapor yang tidak membuka SIMPEG tetap terlindungi; pencatat tercatat) | MAKE-508 | ✔ Saran disetujui (09-12-2026) |
| K-8 | **Kanal email dinas** untuk notifikasi (prototipe: "ditentukan saat pengembangan") | **A** Inbox v2 + push saja; email backlog. **B** tambah email | **A** (v2 belum punya kanal email notifikasi) | — | ✔ Saran disetujui (09-12-2026) |
| K-9 | **Format nomor** kasus dan arsip | **A** `DT-<tahun>-<urut 4 digit>` per tahun registrasi; arsip `ARS-DIS-<tahun>-<urut>` sama dengan urut kasus (prototipe). **B** format lain dari Biro SDMO | **A** | DBV-501 | ✔ Saran disetujui (09-12-2026) |
| K-10 | **Identitas pelapor**: siapa melihat dan apakah setiap pembukaan dicatat (prototipe punya filter audit "Pembukaan identitas") | **A** PIC melihat; identitas diambil lewat endpoint terpisah `kasus/{id}/pelapor` yang dicatat di audit; terlapor dan Biro Keuangan tidak pernah. **B** PIC melihat langsung di detail tanpa pencatatan khusus | **A** (SK menuntut kerahasiaan pelapor; jejak siapa membuka identitas) | MAKE-504 | ✔ Saran disetujui (09-12-2026) |
| K-11 | **Pemotongan tunkin 25% PNS (6/9/12 bulan)** berlabel "menunggu PP Gaji dan Tunjangan": boleh dipilih di Tahap 5? | **A** seed berstatus **nonaktif**; Super Admin mengaktifkan saat PP terbit. **B** aktif dengan peringatan "Belum berlaku" (prototipe) | **A** (mencegah hukuman yang belum berdasar dijatuhkan; padanan PerBKN 6/2022 Ps 62 tersedia) | Seeder DBV-501 | ✔ Saran disetujui (09-12-2026) |
| K-12 | **Penegakan pemblokiran** KGB/kenaikan pangkat/promosi-mutasi: v2 belum punya modul usulan KGB/KP/promosi (hanya riwayat, kalkulasi, dan generator dokumen Daftar KGB/KP) | **A** blokir disimpan dan ditampilkan di modul (Keputusan Saya, Validasi Promosi/Mutasi, Tahap 7) + `StatusBlokirDisiplin` untuk modul lain kelak. **B** A + penanda "Sedang menjalani hukuman disiplin" pada generator Daftar KGB/KP (CR berkas bersama). **C** B + validasi yang menolak entri riwayat KGB/KP/jabatan baru | **A** sekarang, **B** sebagai CR sesudah modul di `main` (C tidak disarankan: riwayat mencatat fakta yang sudah terjadi) | MAKE-508; titik sambung modul layanan **tertunda** | ✔ Saran disetujui (09-12-2026); titik sambung blokir untuk modul layanan (`StatusBlokirDisiplin`) **tertunda**, tidak termasuk MAKE-516 ⏳ (dicatat Sahisnu 24-12-2026) |
| K-13 | **Sumber kelulusan Pembelajaran Integritas** (SK E.2.a) untuk Validasi Promosi/Mutasi | **A** impor berkala (Excel dari platform) oleh PIC ke `dis_pembelajaran_integritas`. **B** integrasi API platform (butuh spesifikasi). **C** butir tampil "Data belum tersedia" dan tidak memblokir sampai sumber ada | **C** sekarang + **A** bila platform dapat mengekspor; B backlog | MAKE-510 butir PI | ✔ Saran disetujui (09-12-2026) |
| K-14 | **Laporan beritikad buruk** (SK C.4.f; prototipe: penanda + N13 + indikator semester) | **A** penanda pada kasus tidak terbukti/tidak dilanjutkan dengan pelapor teridentifikasi + indikator semester; tanpa notifikasi. **B** backlog | **A** (diminta SK; kecil) | MAKE-504/510 | ✔ Saran disetujui (09-12-2026) |
| K-15 | **Inspektorat** "cukup melihat dashboard": sebagai pegawai (angka < 5 disamarkan) atau angka penuh? | **A** sebagai pegawai (disamarkan); angka penuh lewat Laporan Semester dari PIC. **B** penugasan tambahan "pemantau" (bertentangan dengan R §3) | **A** | — | ✔ Saran disetujui (09-12-2026) |
| K-16 | **TTE BSrE** untuk keputusan (v2 sudah punya gateway TTE, dipakai surat cuti) | **A** backlog; D5.1 diunggah sebagai PDF bertanda tangan. **B** sekarang | **A** (keputusan ditandatangani pejabat di luar alur PIC) | — | ✔ Saran disetujui (09-12-2026) |
| K-17 | **Batas berkas** dokumen kasus | **A** ikut prototipe: PDF/JPG/PNG, maks 10 MB, isi diperiksa. **B** ikut aturan v2 umum (5 MB, termasuk doc/docx) | **A** (BAP dan LHP hasil pindai sering > 5 MB) | MAKE-503 | ✔ Saran disetujui (09-12-2026) |
| K-18 | **Pembagian kasus antar-PIC** | **A** semua PIC aktif melihat dan mengerjakan semua kasus (FD-05). **B** kasus ditugaskan ke PIC tertentu | **A** (2 PIC; sederhana; pelaku tercatat) | MAKE-504 | ✔ Saran disetujui (09-12-2026) |
| K-19 | **Kandidat petugas**: hanya akun role 2 (Pegawai PNS) atau juga role 7 (PPPK) | **A** role 2 saja [R §3]. **B** role 2 dan 7 | **A**; diperluas bila perlu tanpa ubah skema | MAKE-503 | ✔ Saran disetujui (09-12-2026) |
| K-20 | **Tenggat lewat** menghalangi atau hanya menandai | **A** hanya menandai (FD-19). **B** menghalangi | **A** (proses hukum tidak boleh berhenti karena tenggat internal) | MAKE-504 | ✔ Saran disetujui (09-12-2026) |
| K-21 | **Selisih akses riwayat hukdis**: RINGKASAN §3 menyebut menu Hukdis "khusus Super Admin", kode v2 mengizinkan role 1 dan 3 melihat/menambah/mengubah (`Hukdis.php:87-98`) | **A** biarkan (di luar modul). **B** batasi ke role 1 (CR terpisah) | **A** (modul tidak bergantung pada hal ini) | — | ✔ Saran disetujui (09-12-2026) |
| K-22 | **Hasil verifikasi "Digabung"** (G01): RINGKASAN §4 menyebut lanjut/dihentikan/dialihkan; prototipe juga punya digabung | **A** pertahankan digabung (prototipe). **B** hapus; duplikat dihentikan dengan kode baru | **A** (duplikat laporan atas perbuatan yang sama sering terjadi) | MAKE-504 | ✔ Saran disetujui (09-12-2026) |
| K-23 | **Terlapor non-ASN** (PTT, Non PNS, Tenaga Ahli) | **A** ditolak di registrasi (modul untuk PNS/CPNS/PPPK). **B** diterima dengan hasil verifikasi "dihentikan H03" | **A** | MAKE-504 | ✔ Saran disetujui (09-12-2026) |
| K-24 | **Riwayat hukdis saat koreksi/pemulihan**: RINGKASAN menyebut koreksi riwayat lewat menu Super Admin; prototipe memperbarui otomatis | **A** modul memperbarui/menghapus (status 10) baris yang ditulisnya sendiri lewat `RiwayatService`; koreksi lain tetap manual. **B** modul tidak menyentuh riwayat; N12 ke Super Admin untuk koreksi manual | **A** (konsisten dengan pencatatan otomatis; mencegah riwayat tertinggal) | MAKE-508 | ✔ Saran disetujui (09-12-2026) |
| K-25 | **Tempat notifikasi**: `inbox.modul` dibatasi CHECK `('cuti','tb','ib','pmk')` | **A** ALTER CHECK + `'disiplin'` di DBV-501, pakai `NotifikasiService::kirim()` + push yang ada (lonceng dan halaman Notifikasi otomatis memuatnya). **B** tabel notifikasi modul + sumber baru di Pusat Notifikasi (ubah `PusatNotifikasiService`) | **A** (perubahan terkecil; satu rumah notifikasi satu arah) | DBV-501, MAKE-508 | ✔ Saran disetujui (09-12-2026) |
| K-26 | **Syarat tulis riwayat hukdis** yang ada: konteks role 1/3, `id_pangkat` wajib (PPPK tidak berpangkat), lampiran SK wajib | **A** modul memakai konteks akun sistem (role 1, tanpa sesi) + CR kecil di Definisi `Hukdis`: `id_pangkat` opsional untuk pegawai PPPK; lampiran = berkas D5.1. **B** PPPK tidak ditulis ke riwayat hukdis (dicatat di modul saja) | **A** (riwayat lengkap untuk semua ASN) | MAKE-508 | ✔ Saran disetujui (09-12-2026) |
| K-27 | **Penyesuaian Tukin**: v2 punya `penyesuaian_tukin` (persen potongan per NIP × bulan, hanya keterangan di laporan) | **A** modul tidak menulisnya; Biro Keuangan tetap memproses (FD-34). **B** modul membuat baris penyesuaian otomatis saat efektif | **A** sekarang; B backlog setelah Biro Keuangan menyetujui | — | ✔ Saran disetujui (09-12-2026) |
| K-28 | **Pemetaan jenis hukuman modul ↔ master `jenis_hukdis`** (master tanpa seed; isi produksi dari impor legacy) | **A** seeder pelengkap mencocokkan (tingkat, nama) tanpa beda huruf; yang belum ada dibuat di `jenis_hukdis` dengan `masa_sanksi_bulan`; laporan pemetaan ditinjau Sahisnu sebelum go-live; PNS dan PPPK boleh menunjuk baris master yang sama. **B** Super Admin memetakan manual di Pengaturan | **A** + dapat disunting di Pengaturan | DBV-501 | ✔ Saran disetujui (09-12-2026) |
| K-29 | **Pernyataan benturan kepentingan Tahap 2**: kolom `dis_verifikasi.benturan` NOT NULL DEFAULT 0 sehingga "belum dijawab" sama dengan "tidak" | **A** wajib dipilih eksplisit seperti prototipe (tanpa nilai bawaan; Tahap 2 tidak bisa diselesaikan sebelum dijawab) — kolom menjadi NULL lewat DBV-502. **B** bawaan "tidak" | **A** | DBV-502, MAKE-505 | ✔ Diputuskan Sahisnu (11-12-2026); DBV-502 APPROVE WS-2 @`ffebabf` (11-12-2026) |
| K-30 | **Atasan langsung terlapor** (snapshot registrasi) | Pemegang jabatan `id_atasan_es_4 → 3 → 2 → 1` yang terisi pertama (pegawai aktif); bila jabatan itu tidak dipegang pegawai aktif, nama jabatannya. Eselon yang jabatannya dipegang terlapor sendiri (mis. terlapor Kasubbag) dilewati, lanjut ke eselon di atasnya | Sesuai opsi | MAKE-504 | ✔ Diputuskan Sahisnu (11-12-2026) |
| K-31 | **Penanda itikad buruk pelapor** (K-14) | Dapat dipasang pada kasus yang dihentikan di Tahap 2 (`hentikan`) **dan** kasus yang ditutup karena tidak terbukti di Tahap 5 (prototipe `itikadHtml`; bagian MAKE-506). Pelapor pegawai atau pelapor manual bernama boleh ditandai; pelapor anonim tidak. Penanda dilepas saat kasus dibuka kembali | Sesuai opsi | MAKE-504, MAKE-506 | ✔ Diputuskan Sahisnu (11-12-2026) |
| K-32 | **Kode alasan hasil `gabung`** | Wajib kode kelompok gabung seperti `hentikan`/`alihkan`; karena kelompok gabung hanya G01, FE mengisinya otomatis tanpa pilihan | Sesuai opsi | MAKE-504, MAKE-505 | ✔ Diputuskan Sahisnu (11-12-2026) |
| K-33 | **Pelapor pegawai = terlapor** | Ditolak (422): pelapor pegawai tidak boleh orang yang sama dengan terlapor | Sesuai opsi | MAKE-504 | ✔ Diputuskan Sahisnu (11-12-2026) |
| K-34 | **Pangkat terlapor** (snapshot registrasi) | PNS: riwayat KP terakhir yang **Disetujui** (snapshot `pegawai_kp`, bukan pengajuan berstatus Menunggu, CR-228); PPPK: `gol_pppk` jabatan | Sesuai opsi | MAKE-504 | ✔ Diputuskan Sahisnu (11-12-2026) |
| K-35 | **Memilih terlapor & pelapor pegawai** di Registrasi: ketik NIP atau cari nama? | A: input NIP saja; B: pencarian nama/NIP seperti prototipe `ac()` | B — endpoint `GET disiplin/pegawai?q=&untuk=`: hanya PIC aktif, `q` ≥ 3 karakter (422 bila kurang), maks 6 pegawai aktif, kolom hanya NIP, nama, jabatan, unit; `untuk=terlapor` hanya PNS/PPPK. Setelah dipilih tampil kartu pegawai dengan tombol "Ganti" | MAKE-505 | ✔ Diputuskan Sahisnu (11-12-2026): B, berlaku untuk terlapor dan pelapor pegawai (CR-260). Revisi 11-12-2026 (CR-261): saringan PNS/PPPK **hanya untuk terlapor** dan CPNS ikut (CPNS = `id_jenis_pegawai` 1); pelapor pegawai dicari tanpa saringan; daftar hasil selalu membuka ke bawah kotak, tidak menutupi label |
| K-36 | **Ubah isian registrasi** setelah kasus dibuat? | A: tidak bisa; B: bisa selama Tahap 1 berjalan | B — form yang sama dengan Registrasi di panel Tahap 1, simpan lewat ConfirmDialog (FD-07), hanya kolom yang berubah dikirim (`PATCH kasus/{id}/isian`); terkunci (baca saja) setelah Tahap 1 diselesaikan | MAKE-505 | ✔ Diputuskan Sahisnu (11-12-2026): B (CR-260) |
| K-37 | **Pilihan kasus induk** (hasil Tahap 2 "gabung") | A: 100 kasus aktif terbaru; B: pencarian server | A — kasus dengan terlapor yang sama di atas, label "nomor · nama terlapor"; kasus itu sendiri tidak ditawarkan | MAKE-505 | ✔ Diputuskan Sahisnu (11-12-2026): A; B masuk backlog (CR-260) |
| K-38 | **Unduh berkas dokumen kasus** memakai helper unduhan bersama (`berkasUnduhan` kepegawaian)? | A: helper bersama; B: helper khusus Disiplin | A — helper hanya mengambil blob dan menyimpan; URL-nya endpoint Disiplin `kasus/{id}/dokumen/{idDokumen}/berkas` sehingga akses dicek `AksesKasus` (petugas/pihak kasus), bukan izin kepegawaian | MAKE-505 | ✔ Diputuskan Sahisnu (11-12-2026): A, akses tetap lewat modul Disiplin (diverifikasi CR-260) |
| K-39 | **Konfirmasi tombol Registrasi** (Simpan Registrasi Temuan) | A: langsung simpan; B: `ConfirmDialog` seperti prototipe `CONF_ACT.registrasi` | B — "Registrasi temuan?" · "Temuan akan diregistrasi dan nomor kasus dibentuk otomatis."; request dikirim sesudah dikonfirmasi. Semua tombol submit/lanjut yang ada di `CONF_ACT` prototipe wajib dikonfirmasi (FD-07) | MAKE-505 | ✔ Diputuskan Sahisnu (11-12-2026): B (CR-261) |
| K-40 | **Tambah petugas** (Pengaturan, Super Admin) memilih pegawai | A: kandidat `pengaturan/petugas/kandidat?q=` apa adanya; B: pola pencarian nama/NIP yang sama dengan Registrasi (min. 3 huruf, maks 6, jabatan · unit, kartu pegawai) | B — dikerjakan di irisan 4 (MAKE-510 akses endpoint untuk role 1, MAKE-511 layar Pengaturan › Petugas dan peran) | MAKE-510, MAKE-511 | ✔ Diputuskan Sahisnu (11-12-2026): B |
| K-41 | **Perbaikan hasil perbandingan visual MAKE-505** (tujuh butir) | — | (1) Tahap 2: catatan dasar hukum seperti prototipe di bawah Jalur (SK Sesmen 116/2026 Lamp. C angka 3 huruf c), Kewenangan (PP 94/2021 Ps 27–29; PPPK Permenparekraf 10/2024 Ps 24), dan Benturan kepentingan (SK 116 Lamp. C angka 3 huruf b dan e, serta huruf A angka 2 huruf c). (2) Dokumen Tahap 2 mengikuti hasil: belum ada hasil = D2.1; lanjut = D2.1, D2.2; hentikan/alihkan/gabung = D2.1, D2.3 (dokumen yang sudah diunggah tetap tampil). (3) Gabung: catatan "Bukti dan pelapor akan ditautkan ke kasus induk." (4) Tenggat di Tugas Saya, Daftar Kasus, dan panel tahap = tanggal + sisa hari kerja ("18 Des 2026 · sisa 5 HK"; lewat: "… · Lewat n HK"); API + `sisa_hari_kerja`. (5) Daftar Kasus: saringan bawaan layar "Kasus aktif" (bawaan API tetap `semua`). (6) Layar Registrasi: saat daftar hasil pencarian pegawai terbuka, halaman digulir agar hingga 6 hasil terlihat (tanpa animasi bila `prefers-reduced-motion`). (7) Kartu terlapor: + status kepegawaian, pangkat/golongan, atasan langsung (Registrasi lewat `GET disiplin/pegawai/{nip}`, Detail dari snapshot); CPNS: kartu Registrasi dari kolom master `pangkat.cpns` = 1 (CR-263, keputusan Sahisnu 14-12-2026: pakai kolom status CPNS bila ada); kartu Detail dari teks pangkat/golongan snapshot bertanda "CPNS" (snapshot kasus tanpa kolom status) | MAKE-505 | ✔ Diputuskan Sahisnu (11-12-2026): ketujuh butir (CR-262) |
| K-42 | **Skema Tahap 3–4 (DBV-503)**: (1) `dis_pemeriksaan.indikasi_pidana` NOT NULL DEFAULT 0 sehingga "belum dijawab" sama dengan "tidak ada"; (2) CHECK `dis_analisis.usulan_tingkat` tidak menerima "Tidak terbukti" (prototipe Tahap 4) | (1) **A** wajib dijawab eksplisit: kolom NULL tanpa bawaan, Tahap 3 tidak dapat diselesaikan sebelum dijawab · **B** bawaan "Tidak ada". (2) **A** tambah nilai `tidak_terbukti` (kolom VARCHAR(14)) · **B** usulan tingkat NULL bila rekomendasi "Tidak terbukti" | **A** untuk keduanya | DBV-503, MAKE-506 | ✔ Diputuskan Sahisnu (14-12-2026): **A** untuk keduanya; DBV-503 APPROVE WS-2 @`c568bb9` (14-12-2026) |
| K-43 | **Asumsi [I] MAKE-506** (README kontrak API Disiplin, bagian MAKE-506) | — | (1) Ketentuan yang dilanggar mendapat kolom `dis_ketentuan.angka` VARCHAR(10) NULL lewat DBV-504, sesuai prototipe (isian Angka di "Tambah ketentuan lain", diktum "… huruf … angka …"); bab/butir Kode Etik ditunda sampai K-3. (2) Tabel 1 SK Sesmen 116/2026 tetap di `Config\Disiplin::$tabelSatu`. (3) Hasil "Tidak terbukti" lanjut ke Tahap 6, lalu melewati Tahap 7 dan 8 langsung ke Penutupan (AC-D07.15). (4) "Bukti dan dasar penilaian" itikad buruk wajib di Tahap 2 dan Tahap 5 (prototipe `itikadHtml`). (5) Usulan Tahap 4 tidak mengikat hasil Tahap 5. (6) Asumsi kecil lain disetujui, dengan (a) Tahap 5 menyediakan isian penandatangan sebenarnya (Plt/Plh) bila berbeda dari pejabat penetap hasil snapshot — kolom baru lewat DBV-504; (b) D2.2 tetap dapat diganti selama Tahap 3 dengan alasan K04 (AC-D05.10) | Sesuai opsi | DBV-504 (butir 1 dan 6a), MAKE-507 | ✔ Diputuskan Sahisnu (14-12-2026); butir 2–5 dan 6b CR-264; DBV-504 APPROVE WS-2 @`d65cb0a7` (14-12-2026) |
| K-44 | **Plt/Plh hanya hukuman tingkat ringan** (SE Kepala BKN Nomor 1/SE/I/2021 butir 3.b.5.f) | — | Selesaikan Tahap 5 ditolak 422 bila `penandatangan_sebagai` = Plt/Plh, hasil terbukti, dan tingkat jenis hukuman sedang atau berat; pesan galat menyebut SE tersebut (aturan aplikasi, tanpa skema). Hasil tidak terbukti dengan Plt/Plh tetap boleh — **butir yang perlu dikonfirmasi ke Biro Hukum** (apakah Plt/Plh berwenang menandatangani keputusan tidak terbukti) | Sesuai keputusan | CR-265 (AC-D05.11), MAKE-507 (petunjuk FE) | ✔ Diputuskan Sahisnu (14-12-2026); **diubah 28-12-2026 (K-58 butir D):** Plt/Plh + sedang/berat menjadi peringatan "Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan." (bukan 422); tidak perlu konfirmasi Biro Hukum; SK yang kemudian dibatalkan → koreksi/pemulihan FD-21; bukan penghalang merge ke `main` |
| K-45 | **Dampak keuangan bawaan di seed jenis hukuman** (`dis_jenis_hukuman.berdampak_keuangan`, seed DBV-501 dari prototipe) | — | Nilai bawaan kemungkinan keliru untuk lima jenis hukuman yang mengubah tunjangan atau menghentikan gaji: PNS b1 penurunan jabatan setingkat lebih rendah selama 12 bulan, b2 pembebasan dari jabatan menjadi pelaksana selama 12 bulan, b3 pemberhentian dengan hormat tidak atas permintaan sendiri; PPPK pb2 pemutusan hubungan perjanjian kerja dengan hormat tidak atas permintaan sendiri, pb3 pemutusan hubungan perjanjian kerja tidak dengan hormat. Seharusnya dampak keuangan = ya (kasus masuk Tahap 8). Setelah dikonfirmasi, koreksi lewat **migration seed baru** (migration DBV-501 tidak diedit) sebelum merge ke `main`; data yang sudah dikelola Super Admin tidak ditimpa diam-diam [I] | Ya untuk kelimanya | DBV-511 (seed), K-58 butir A | ✔ Diputuskan Sahisnu (28-12-2026): b1, b2, b3, pb2, pb3 berdampak keuangan dengan teks b1 "Tunjangan kinerja disesuaikan dengan kelas jabatan yang lebih rendah selama 12 bulan", b2 "Tunjangan jabatan dihentikan dan tunjangan kinerja disesuaikan dengan jabatan pelaksana selama 12 bulan", b3 "Gaji dan tunjangan dihentikan sejak pemberhentian berlaku", pb2/pb3 "Gaji dan tunjangan dihentikan sejak pemutusan hubungan perjanjian kerja berlaku"; DBV-511 ⏳ review WS-2; bukan penghalang merge ke `main` |
| K-46 | **Kasus di luar 13 pola Tabel 1** (masukan PIC SDMO) | — | Pertahankan 13 pilihan; label kode 0 menjadi **"Di luar Tabel 1 (lainnya)"**; bila dipilih, uraian perbuatan wajib (teks, maks. 200 karakter). Berlaku untuk perkiraan pola (Tahap 2) dan pola utama (Tahap 3). Untuk pola lainnya: saran Tabel 1 tidak ditampilkan, ketentuan yang dilanggar diisi manual, kategori keterkaitan = "Tidak terkait Tabel 1". Laporan/dashboard mengelompokkannya sebagai "Di luar Tabel 1" beserta daftar uraiannya. Dasar: SK Sesmen 116/2026 Lampiran huruf B dan huruf C angka 2 huruf a–b (Tabel 1 hanya alat bantu identifikasi awal). **Penegasan:** modul menangani semua pelanggaran disiplin, tidak hanya yang terkait perdagangan pengaruh | Sesuai keputusan | DBV-505 (`pola_lainnya_uraian`, keterkaitan `tidak_terkait`); MAKE-514 (BE validasi + FE Tahap 2–4 + tangkapan layar); laporan MAKE-51x | ✔ Diputuskan Sahisnu (14-12-2026); DBV-505 APPROVE WS-2 @`85571c47` (15-12-2026); BE/FE MAKE-514 (asumsi [I] di README kontrak API), menunggu perbandingan tangkapan layar ⏳ |
| K-47 | **Prototipe acuan [P] = v31** (`docs/disiplin/prototipe/prototipe-disiplin-v31.html`) | — | Mulai 15-12-2026 semua rujukan [P] = v31; v28 disimpan sebagai riwayat. v31 tidak menghapus fungsi v28 (rujukan [P] lama tetap sah) dan menambah Beranda, Kasus Berdampak Keuangan, dashboard anonim G/K, saringan periode/unit, pola di luar Tabel 1, KPI mendekati tenggat. v31 juga menandai dampak keuangan = ya (dengan teks dampak) untuk b1, b2, b3, pb2, pb3 — sejalan dengan usulan K-45 (konfirmasi Biro Keuangan tetap ⏳) | Sesuai keputusan | PRD v1.10 (MAKE-515) | ✔ Diputuskan Sahisnu (15-12-2026) |
| K-48 | **KPI "Mendekati tenggat (≤ 2 HK)" di Tugas Saya** [P `vTugas()`, `dueInfo()`] | — | Kasus berjalan dengan sisa 0–2 HK (belum lewat); kasus "Menunggu putusan" (CR-266) tidak dihitung; di `GET disiplin/tugas` + kartu FE; batas 2 HK konstanta kode [I], bukan parameter (AC-D03.12, AC-D04.8) | Sesuai keputusan | CR-268 (sebelum MAKE-509) | ✔ Diputuskan Sahisnu (15-12-2026); asumsi fase masa tanpa upaya ikut dihitung ✔ (K-54 butir 2, 15-12-2026) |
| K-49 | **Beranda pegawai** ("Beranda Disiplin") `/disiplin/beranda` [P `vBeranda()`] | — | Menu pertama pegawai: tentang layanan, ajakan lapor via WBS Kemenpar (URL **sudah ditetapkan** `https://wbs.kemenpar.go.id/` = bawaan `Config\Disiplin::$wbsUrl`, env `disiplin.wbsUrl` dapat menimpa; kosong → tombol nonaktif + tooltip "Tautan kanal WBS Kemenpar segera tersedia."), ringkasan keputusan + koreksi data milik sendiri, statistik anonim tahun berjalan (0–4 → "<5"), tautan Dashboard (§6.1 `saya/beranda`, §6.2, §7.8 AC-D08.5..8) | Sesuai keputusan | MAKE-509 (+ BE kecil `saya/beranda`) | ✔ Diputuskan Sahisnu (15-12-2026); penempatan task ✔ (K-54 butir 3 + K-55: `saya/beranda` di MAKE-516); menu pegawai bernama "Beranda Disiplin" dan URL WBS ditetapkan (keputusan Sahisnu 28-12-2026, review MAKE-509) |
| K-50 | **Halaman Biro Keuangan "Kasus Berdampak Keuangan"** [P `vKeu()`] | — | Menu pertama K: 4 KPI (perlu tindak lanjut Tahap 8, potongan berjalan, menunggu tanggal efektif, potongan dimulai tepat periode) + daftar (§6.1 `keuangan`, §7.9 AC-D09.13, §7.10) | Sesuai keputusan | MAKE-510 (BE), MAKE-511 (FE) | ✔ Diputuskan Sahisnu (15-12-2026) |
| K-51 | **Dashboard anonim untuk G dan K** [P `vDashPeg()`] + saringan periode (tahun/semester) | — | G dan K menerima versi anonim (teregistrasi, selesai, keputusan ditetapkan, per tingkat; 0–4 → "<5"); **AC-D09.1 diubah: hanya P menerima angka asli** | Sesuai keputusan | MAKE-510, MAKE-511 | ✔ Diputuskan Sahisnu (15-12-2026) |
| K-52 | **Dashboard operasional P, tambahan v31** [P `vDashboard()`] | — | Saringan periode registrasi + Unit Eselon I terlapor (dari `id_unit` snapshot); kasus per pola termasuk "Di luar Tabel 1" + daftar uraian; tren 6 bulan (masuk vs diputus); hasil keberatan/banding (menguatkan/mengubah/membatalkan; pemetaan nilai `putusan` [I] §7.9). Tanpa perubahan skema | Sesuai keputusan | MAKE-510, MAKE-511 | ✔ Diputuskan Sahisnu (15-12-2026); pemetaan putusan ✔ (K-54 butir 6, empat kategori) |
| K-53 | **Hasil cek kode `fitur/disiplin` @`43afdcab` terhadap v31** | — | Sesuai: itikad buruk Tahap 2/5 (pelapor anonim tidak dapat ditandai; penanda dilepas saat buka kembali), Plt/Plh ringan (`pltErr()` = CR-265), gabung + G01 otomatis + kasus terlapor sama di atas, format tenggat "tgl · sisa n HK"/"Lewat n HK", ganti pelapor Tahap 1 (identitas tetap dirahasiakan), pejabat penetap + pemutus keberatan tampil di Tahap 5, pola "Di luar Tabel 1" (uraian ≤ 200, keterkaitan otomatis, tanpa saran Tabel 1). Beda: (1) v31 **menyembunyikan pola pendukung** bila pola utama "Di luar Tabel 1", aplikasi tetap menampilkannya (1–13); (2) v31 menampilkan catatan "Pelapor anonim: penilaian itikad buruk tidak dapat dicatat.", aplikasi menyembunyikan isian tanpa catatan; (3) tenggat Tahap 6 fase masa (B-18, sudah diputuskan lewat CR-266); (4) perkiraan pola Tahap 2 di v31 berupa pilihan radio, aplikasi `UiSelect` (tampilan saja, B-9) | (1) **A** ikuti v31: sembunyikan + kosongkan pola pendukung saat pola utama 0 · **B** biarkan. (2) **A** tambah catatan · **B** biarkan | (1) A, (2) A — satu CR kecil sebelum MAKE-509 [I] | CR (nomor berikutnya) | ✔ Diputuskan Sahisnu (15-12-2026): (1) A dan (2) A lewat **CR-269**; (3) tetap keputusan CR-266; (4) tampilan saja, tetap |
| K-54 | **Asumsi [I] PRD v1.10** | — | (1) Nama endpoint/route: `GET disiplin/saya/beranda`, `GET disiplin/keuangan`, `dashboard?periode=semua\|tahun-YYYY\|semester-1-YYYY\|semester-2-YYYY&unit=`, route `/disiplin/beranda`, `/disiplin/keuangan`. (2) KPI mendekati tenggat menghitung fase masa tanpa upaya terhadap rencana tanggal efektif (v31 tidak). (3) Beranda dikerjakan di MAKE-509 bersama BE kecil `saya/beranda` (commit terpisah); Kasus Berdampak Keuangan BE di MAKE-510, FE di MAKE-511; sampai MAKE-511 menu pertama K tetap Daftar Kasus. (4) `wbs_url` dari `Config\Disiplin` (env `disiplin.wbsUrl`), dikirim lewat `saya/beranda`; kosong → tombol disabled + tooltip. (5) Jumlah "Keputusan disiplin" di Beranda = keputusan yang sudah tampil di Keputusan Saya (B-20). (6) Hasil upaya: `tidak_diterima` dihitung "menguatkan"; kasus dibatalkan/dicabut lewat upaya dihitung "Tidak terbukti" pada jenis keputusan. (7) Tanggal registrasi = `dis_kasus.created_at` (WIB); semester I = Jan–Jun. (8) Unit Eselon I = `id_unit` snapshot, label `terlapor_unit` snapshot; pilihan saringan = unit yang ada pada kasus. (9) `periode=semua` hanya untuk P; G/K bawaan tahun berjalan. (10) Tren 6 bulan dihitung atas kasus yang lolos saringan periode/unit, bulan relatif terhadap bulan berjalan. (11) Kasus Berdampak Keuangan: kasus terbukti dengan `hk_berdampak_keuangan` = 1 dan Tahap ≥ 6 atau selesai; daftar berhalaman (`page`), terpisah dari `kasus`. (12) BE sisa MAKE-508 yang dipakai MAKE-509 (`saya/keputusan`, pencatatan upaya oleh terlapor + N08, Koreksi Data + N03, koreksi/pemulihan FD-21, job `disiplin:harian` + N11) belum ada di `fitur/disiplin` dan dikerjakan sebelum/bersama MAKE-509 | Butir 1, 2, 3, 4, 5, 7, 8, 10, 11 sesuai usulan. **6 diubah**: `tidak_diterima` = kategori sendiri "Tidak dapat diterima"; kategori hasil upaya = Menguatkan (`memperkuat`) / Mengubah (`memperingan`, `memperberat`, `mengubah`) / Membatalkan (`mencabut`, `membatalkan`) / Tidak dapat diterima; dibatalkan/dicabut lewat upaya tetap "Tidak terbukti" pada jenis keputusan. **9**: G/K mengirim `periode=semua` atau `unit` → 422 (bukan diabaikan). **11**: cakupan Kasus Berdampak Keuangan bergantung pada K-45. **12**: lihat K-55. Butir 3 disesuaikan dengan K-55: BE `saya/beranda` masuk MAKE-516 [I] | MAKE-509..511, MAKE-516, CR-268 | ✔ Diputuskan Sahisnu (15-12-2026) |
| K-55 | **Sisa BE irisan 3 sebagai task terpisah MAKE-516** | — | `saya/keputusan` (+ `dilihat`), pengajuan upaya oleh terlapor + N08, Koreksi Data + N03, koreksi/pemulihan FD-21, job `disiplin:harian` + N11, dan `saya/beranda` (K-49) dikerjakan sebagai task BE MAKE-516 sebelum MAKE-509. Kontrak API dibekukan dulu di README kontrak API Disiplin; MAKE-509 murni FE. Urutan kerja: CR-268 → CR-269 → MAKE-516 → MAKE-509 | Sesuai keputusan | MAKE-516, MAKE-509 | ✔ Diputuskan Sahisnu (15-12-2026); `saya/beranda` di MAKE-516 [I] |
| K-56 | **Keputusan kontrak beku MAKE-516** (README kontrak API Disiplin, bagian MAKE-516) | — | Asumsi 1, 2, 3, 4, 6, 7, 8, 9, 11, 15, 16, 17, 18 disetujui. **DBV-507 opsi A**: jenis dokumen D6.5 "Tanda terima pengajuan upaya administratif", D6.2 menjadi "Salinan surat keberatan/banding". (5 diubah) Keputusan Saya tetap tanpa penandatangan, pelanggaran, dan diktum, tetapi **wajib** memuat pemutus keberatan/banding dan **jabatan** pejabat penetap (tanpa nama) untuk kalimat v31 "Diajukan kepada <pemutus> dengan tembusan kepada pejabat yang menetapkan (PP 79/2021 Ps 3–7)". (10, dengan syarat) PIC boleh menolak permohonan koreksi data dengan alasan wajib (≤ 2000), dikirim ke pemohon lewat N12, tercatat di audit — **deviasi dari v31** (hanya "Tandai selesai"). (12 diubah) Aksi **"Batalkan koreksi"** selama DK.1 belum diunggah; kasus kembali ke keadaan sebelum koreksi (termasuk kasus selesai yang dibuka sementara), dicatat di audit — penanda lewat **DBV-508**. (13, dengan syarat) Nilai riwayat hukdis sebelum koreksi (nomor/tanggal SK, jenis, masa, tanggal) tercatat lengkap di audit; nomor dan tanggal SK riwayat diganti dengan DK.1. (14 diubah) Koreksi batal untuk keputusan berdampak keuangan yang potongannya sudah terealisasi (Tahap 8 sudah berjalan) → Tahap 9 jalur pemulihan dengan butir tambahan "Pengembalian potongan oleh Biro Keuangan" + N12 ke Biro Keuangan; tanpa realisasi keuangan langsung ditutup; riwayat hukdis modul disalin lengkap ke audit lalu dihapus lunak | Sesuai keputusan | MAKE-516, DBV-507, DBV-508, MAKE-509 (FE) | ✔ Diputuskan Sahisnu (24-12-2026); **DBV-507 APPROVE WS-2 @`88373f7f`**, **DBV-508 APPROVE WS-2 @`f4a423d6`** (24-12-2026; keadaan sebelum koreksi tetap diturunkan dari data yang ada, tanpa kolom snapshot); asumsi [I] baru sesudah keputusan: 1 disetujui dengan label butir pemulihan "Pengembalian potongan oleh Biro Keuangan (atau konfirmasi tidak ada potongan)", 2–7 disetujui, **8 diubah**: riwayat hukdis sesudah koreksi `ubah`/`tanggal` memakai berkas DK.1 sebagai lampiran SK (bukan salinan D5.1) dan DK.1 diperiksa terhadap batas lampiran riwayat (5 MB; jpg/jpeg/png/gif/pdf) saat diunggah dan saat koreksi diselesaikan |
| K-57 | **Penomoran CR modul Disiplin** (nomor CR-264..270 dan CR-404..405 Disiplin bentrok dengan nomor tim di `main`/branch lain) | — | Mulai 28-12-2026: **nomor CR berikutnya = nomor CR tertinggi di SEMUA branch remote + 1** (`git fetch origin '+refs/heads/*:refs/remotes/origin/*'` lalu `git log --all --format=%s \| grep -oE 'CR-[0-9]{3}' \| sort -t- -k2 -n \| tail -1`); saat keputusan ini dibuat tertinggi CR-403, jadi CR berikutnya CR-404. MAKE-5xx dan DBV-5xx tetap. Commit lama **tidak ditulis ulang**; nomor yang bentrok dirujuk sebagai "CR-2xx (Disiplin)" dan dipetakan di tabel padanan di bawah register | Sesuai keputusan | Semua CR Disiplin sesudah CR-270 | ✔ Diputuskan Sahisnu (28-12-2026) |
| K-58 | **Prinsip "aplikasi mencatat kenyataan"** (FD-35) | — | "Aplikasi mencatat kenyataan sesuai dokumen yang diunggah, bukan menilai keabsahannya. Aturan peraturan ditampilkan sebagai PERINGATAN yang tidak menghalangi. Penolakan (422) hanya untuk kelengkapan, format, konsistensi data, tanggal kejadian di masa depan, atau batas teknis." Penerapan: **A** K-45 → DBV-511 (seed); **B** istilah Biro Keuangan menurut atribut jenis (persen tunkin > 0 → "Potongan berjalan"; bermasa tanpa persen → "Penyesuaian berjalan"; tanpa masa → "Gaji dan tunjangan dihentikan"), KPI "Potongan/penyesuaian berjalan" dan "Tindak lanjut dimulai tepat periode", isian Tahap 8 "Nilai potongan/penyesuaian"; **C** N11 juga ke Biro Keuangan untuk kasus berdampak keuangan; **D** K-44 → peringatan; **E** isian per kasus "Berdampak keuangan? Ya/Tidak" Tahap 5 [P v31 t=5] (tanpa skema; menentukan Tahap 7→8/9, cakupan Biro Keuangan, N10/N11/N12 ke Biro Keuangan; jenis berganti → ikut jenis baru; simpanan DBV-506 memulihkan pilihan PIC); **F** tanggal efektif dapat diubah PIC sesuai dokumen, alasan wajib + peringatan bila beda hitungan (DBV-513); **G** upaya lewat batas P07 (PIC/terlapor) dan atas jenis tanpa hak upaya (PIC) = peringatan; **H** periode realisasi sebelum bulan efektif = peringatan + alasan wajib, Tahap 9 "Periksa" (mengganti syarat asumsi 13 MAKE-509; pakai ulang `dis_eksekusi.alasan_terlambat` [I]); **I** urutan tanggal = peringatan "pastikan sesuai dokumen", tanggal masa depan tetap 422; **J** penandatangan "pejabat definitif lain" (DBV-512); **K** cek terlapor tugas belajar/CLTN/diberhentikan sementara di Registrasi (laporan temuan, belum diubah). **Tetap ditolak:** riwayat hukdis gagal ditulis Tahap 7; batas berkas D5.1/DK.1 untuk riwayat; kunci jenis K-5; daftar periksa Tahap 9; DK.1 wajib untuk koreksi; pelapor = terlapor; tanggal kejadian di masa depan. K-44 dan K-45 bukan lagi penghalang merge ke `main`; tertunda bukan penghalang: MAKE-512 (jalur Kode Etik), K-12 (titik sambung blokir modul layanan) | Sesuai keputusan | MAKE-517 (PRD v1.13), DBV-511..513 (STREAM 1); CR STREAM 2: B, C, D, E, G, I + susulan CR-408; STREAM 3 sesudah DBV disetujui: F, H, J | ✔ Diputuskan Sahisnu (28-12-2026); DBV-511 @`01310461`, DBV-512 @`de3fc287`, DBV-513 @`f1605b43` APPROVE WS-2 (28-12-2026); kode CR-409..412 di `fitur/disiplin` @`2aefe6e6`; asumsi [I] CR-411/412 menunggu keputusan (Laporan Akhir §6) |
| K-59 | **Review CR-407 dan CR-408** | — | CR-407: unit tampil di bawah jabatan (tanpa kolom Unit tersendiri) disetujui. CR-408: asumsi 1 **diubah sebagian** — hukuman pemberhentian yang sudah ditetapkan tetapi belum final (masih dalam masa upaya administratif, atau banding BPASN belum diputus) **tetap** memunculkan peringatan penugasan berisiko (PP 79/2021 Ps 28); sesudah final tanpa peringatan. Asumsi 2 (kasus dalam koreksi FD-21 tetap dihitung selama masanya berjalan) disetujui | Sesuai keputusan | CR susulan CR-408 (STREAM 2) | ✔ Diputuskan Sahisnu (28-12-2026) |
| K-60 | **Keputusan asumsi Laporan Akhir §6a dan sinkron `main`** | — | Asumsi MAKE-516 butir 1–2, CR-411 butir 1–6, CR-412 butir 1–6 **disetujui** semua. CR-412 butir 1 diperjelas di README kontrak: `pegawai.status` 1 (Aktif) dan 2 (Tidak Aktif, dengan peringatan K-58 K) dapat dipilih sebagai terlapor; status 10 (dihapus lunak) **ditolak** karena K-58 K hanya untuk pegawai yang "masih ada di tabel pegawai, belum dihapus" (dikonfirmasi Sahisnu 29-12-2026: status 10 memang tidak dianggap terlapor). Test backend penolakan upaya oleh terlapor atas jenis tanpa hak upaya ditambahkan (R8, CR-413). Sinkron `origin/main` ke `fitur/disiplin-make-513` disetujui (merge, bukan rebase; perubahan `main` pada berkas bersama dipertahankan utuh, Disiplin ditambahkan di atasnya; FASE koreksi NIP: `dis_*` = 8); deskripsi PR #49 dan Laporan Akhir memuat bagian "Perubahan di luar modul Disiplin" | Sesuai keputusan | MAKE-513, CR-413 | ✔ Diputuskan Sahisnu (29-12-2026) |
| K-61 | **Akun dan pegawai PTT (role 6)** | — | Tidak ada perubahan kode: PTT di Kemenpar sudah beralih ke PPPK. Akun PTT yang tersisa (role 6, bila masih aktif) melihat menu pegawai Disiplin (Beranda Disiplin, Keputusan Saya, Koreksi Data) yang **kosong**, karena tidak ada kasus atas NIP-nya. Pegawai yang masih tercatat PTT (`jenis_pegawai` PTT) **tidak dapat menjadi terlapor** (Registrasi hanya PNS/PPPK, K-23 = A) sampai datanya diperbarui di Kepegawaian menjadi PPPK. Catatan operasional di Laporan Akhir §9 | Sesuai keputusan | — (tanpa kode) | ✔ Diputuskan Sahisnu (29-12-2026) |
| K-62 | **Persetujuan 30-12-2026: tampilan sesudah sinkron, MAKE-518, merge make-513/make-518** | — | (1) Perbedaan tampilan sesudah sinkron `main` (kerangka `main`: menu samping CR-388, ruang ikon Vanya CR-373, item menu Kepegawaian, widget Vanya) **DITERIMA**; isi Disiplin identik (`docs/disiplin/tangkapan/sinkron-main/`). (2) MAKE-518 (panduan uji lokal + `DisiplinDemoSeeder`) **disetujui**, asumsi 1–4 disetujui; asumsi 4: lembar uji mengikuti perilaku sebenarnya — tanggal berakhir riwayat hukdis dihitung otomatis untuk jenis bermasa di master (skenario (a) H3). (3) Digabung ke `fitur/disiplin`: make-513 fast-forward @`a72155eb`, lalu make-518 merge @`0875af11` (tree non-dokumen identik dengan `a5e74224`, CI run 52531552634 ✅) = head uji lokal Sahisnu. (4) MAKE-519: kasus demo DEMO-DIS-15 (lewat tenggat) dan DEMO-DIS-16 (mendekati tenggat ≤ 2 HK) dengan tenggat dimundurkan khusus data demo; tidak menahan uji lokal | Sesuai keputusan | MAKE-513, MAKE-518, MAKE-519 | ✔ Diputuskan Sahisnu (30-12-2026) |

**Aturan penomoran CR (K-57).** Sebelum memberi nomor CR baru: `git fetch origin '+refs/heads/*:refs/remotes/origin/*'`, lalu
`git log --all --format=%s | grep -oE 'CR-[0-9]{3}' | sort -t- -k2 -n | tail -1`; nomor CR baru = hasilnya + 1. Nomor MAKE-5xx dan
DBV-5xx modul ini tetap berurutan seperti biasa. Commit lama tidak ditulis ulang. Hitung ulang **tepat sebelum commit pertama** setiap CR
(bukan hanya saat merencanakan); nomor yang sudah dicadangkan untuk CR Disiplin lain yang belum di-push juga dilewati. Bentrok tetap
mungkin bila dua tim memilih nomor pada waktu hampir bersamaan (terjadi pada CR-404..406, 28-12-2026); bila terjadi, commit **tidak**
ditulis ulang — pasangan nomor itu ditambahkan ke tabel padanan di bawah.

**Tabel padanan CR Disiplin yang nomornya juga dipakai di luar modul** (diverifikasi dari subjek commit `origin/main` vs
`fitur/disiplin`, 28-12-2026). Rujuk CR Disiplin dengan akhiran "(Disiplin)", mis. "CR-266 (Disiplin)", agar tidak tertukar.

| CR | Modul Disiplin (`fitur/disiplin`) | Di luar modul |
|---|---|---|
| CR-264 | Catatan itikad buruk wajib di Tahap 2 + uji ganti D2.2 alasan K04 (K-43) | Kolom File popup/banner bertooltip dengan pratinjau gambar dan periode s.d. (konten, `main`) |
| CR-265 | Plt/Plh hanya hukuman tingkat ringan di Tahap 5 (K-44) | /notifikasi bisa digulir dan item menu Ekspor dua baris (`main`) |
| CR-266 | Tenggat "Menunggu putusan", snapshot hukuman semula (DBV-506), batas D5.1 | Pesan hasil aksi jadi toast seragam, tooltip kolom Tautan Popup/Banner (`main`) |
| CR-267 | Golongan riwayat hukdis tidak wajib di form untuk PPPK (K-26) | Pesan kosong tidak tampil sebelum daftar dimuat/sesudah galat di semua halaman daftar (`main`) |
| CR-268 | KPI "Mendekati tenggat (≤ 2 HK)" di Tugas Saya (K-48) | Filter status antrean Usulan Karpeg/Karis sejajar judul kartu (`main`) |
| CR-269 | Pola pendukung disembunyikan untuk pola di luar Tabel 1 + catatan pelapor anonim (K-53) | Kotak cari tab Riwayat sejajar judul kartu (`main`) |
| CR-270 | Data Biro Keuangan, level penetap + P07 di `saya/keputusan`, periode realisasi ditolak BE | Struktur Organisasi menampilkan keadaan memuat saat ganti unit atau bulan (`main`) |
| CR-404 | Aturan penomoran CR dan tabel padanan CR Disiplin (K-57) | Tugas Belajar dan PMK tanpa Admin Satker, pengaju hanya PNS, menu Izin Belajar disembunyikan (`main`, `8fbac6e7`) |
| CR-405 | `level_penetap` dari snapshot `dis_keputusan` (DBV-509) | Akun PTT dinonaktifkan dan role PTT tidak dapat dipilih lagi (`main`, `16ba2248`) |
| CR-407 | DTO Petugas memuat nama, jabatan, unit terpisah (temuan 1 MAKE-511) | Email pegawai tanpa akun dan rapikan tampilan antrean, LKH, slip gaji (kepegawaian, `main`, `d329a3f0`; ditemukan saat MAKE-513, 28-12-2026) |

CR-406 dipakai `main` (konfirmasi ketidakhadiran yang disetujui selalu bebas potongan tukin, `96a13734`; ketiganya juga dirangkum di
`057915d3`), sehingga temuan 1 MAKE-511 (DTO Petugas) memakai **CR-407** dan asumsi 12 MAKE-510 memakai **CR-408**. Pemeriksaan ulang saat MAKE-513 (28-12-2026) menemukan **CR-407** juga dipakai `main` pada hari yang sama (`d329a3f0`, dicatat di tabel); CR-408..412 tidak bentrok pada saat itu.

## 13. Risiko

| ID | Risiko | Dampak | Mitigasi |
|---|---|---|---|
| RD-1 | Kebocoran data kasus/pelapor lewat API, unduhan, log, atau push | Pelanggaran kerahasiaan dan praduga tak bersalah | BPD-1, BPD-2, BPD-8; test bentuk JSON per peran; audit unduhan dan identitas (K-10) |
| RD-2 | Salah hitung hari kerja (hari libur, cuti bersama, akhir tahun) | Tanggal efektif dan batas keberatan keliru → cacat hukum | Satu helper (BPD-5) + fixture kalender; tanggal tersimpan tidak dihitung ulang (§8) |
| RD-3 | Penulisan riwayat hukdis gagal karena syarat riwayat (pangkat, panjang teks, berkas) | Tahap 7 macet | K-26; transisi atomik + pesan validasi (AC-D07.7); uji PNS dan PPPK |
| RD-4 | Pemblokiran tidak ditegakkan di proses KGB/KP/promosi karena modulnya belum ada | Pegawai terhukum tetap diproses | K-12; Validasi Promosi/Mutasi di modul; `StatusBlokirDisiplin` untuk modul berikutnya |
| RD-5 | Matriks kewenangan belum ditetapkan saat go-live | Keberatan ditujukan ke pejabat yang salah | K-2; go-live mensyaratkan baris ditetapkan |
| RD-6 | Dua PIC mengubah kasus yang sama bersamaan | Data tertimpa | BPD-4 (kunci baris + 409) |
| RD-7 | Prototipe memuat sisa alur lama (verifikator, kelengkapan pelapor) | Coder meniru fitur yang sudah dihapus | Lampiran B; Cara pakai 2 |
| RD-8 | Master `jenis_hukdis` produksi berbeda nama dari daftar modul | Pemetaan salah → riwayat berjenis keliru | K-28 laporan pemetaan + tinjauan |
| RD-9 | MySQL tidak tersedia di sesi cloud | Galat DB baru terlihat di CI | Push sering; test terarah; gate CI per SHA sebelum lapor selesai |
| RD-10 | Branch `fitur/disiplin` lama terpisah dari `main` | Konflik saat penggabungan | Merge `origin/main` berkala (bukan rebase); berkas bersama hanya aditif dan commit terpisah |
| RD-11 | Isi peraturan berubah (PP Gaji dan Tunjangan, arahan Kode Etik) | Jenis hukuman/alur usang | Jenis hukuman dikelola Super Admin; Tabel 1 sebagai konfigurasi; jalur Kode Etik ditunda (K-3) |
| RD-12 | Angka dashboard kecil dapat mengungkap identitas | Re-identifikasi terlapor | Samaran < 5 untuk pegawai; laporan anonim disamarkan; filter dashboard tidak sampai unit kecil [I] |

---

## Lampiran A — Pemetaan prototipe → PRD

### A.1 Petunjuk rujukan

Prototipe = satu berkas HTML (`docs/disiplin/prototipe/prototipe-disiplin-v31.html`, sejak v1.10; v28 disimpan sebagai riwayat);
logika di blok `<script>` (data contoh disimpan di `localStorage`, versi data `S.v = 18` sama dengan v28). v31 tidak menghapus
fungsi/konstanta v28; fungsi baru: `vBeranda()`, `vKeu()`, `vDashPeg()`, `perFilter()`, `perOpts()`, `perKeu()`, `es1()`, `dueInfo()`,
`polaTxt()`, `polaLainHtml()`, `polaPendHtml()`, `itkOk()`, `itkFields()`, `pltErr()`, `radF()`. Rujukan memakai nama fungsi/konstanta JS. Data
pegawai di prototipe sintetis dan **tidak** disalin ke fixture.

### A.2 Peta fungsi/konstanta

| Prototipe | Isi | PRD |
|---|---|---|
| `PERS`, `MENU` | 4 peran uji (Terlapor, PIC Disiplin, Biro Keuangan, Super Admin) dan menunya | FD-03, FD-30..32, §6.2 |
| `PTGDEF`, `vPengaturan` tab `pengguna` | penugasan petugas | FD-29, §7.2 |
| `ST`, `steps()` | 9 tahap | §4, §7.3–7.7 |
| `SRC` | 7 sumber SK C.1.a | FD-02, §7.3 |
| `POLA`, `T1`, `ketSaran()`, `ketDiktum()`, `PERN` | Tabel 1 → saran pasal | §7.5 |
| `KEW`, `bkHtml()` | kewenangan + benturan kepentingan | §7.3 |
| `KODE`, `DOCT` | kode alasan dan jenis dokumen | §7.1, §7.2 |
| `HUKDEF` | 24 jenis hukuman awal | §7.1, K-11, K-28 |
| `PARDEF` | parameter P02–P09 (tanpa P06, P10 di v28 tersisa sebagai rujukan mati) | FD-18, K-1 |
| `MKDEF`, `pemutus()` | matriks kewenangan | K-2, §7.7 |
| `addWork()`, `work()`, `isLibur()` | hari kerja | BPD-5 |
| `req()`, `needs()`, `missing()` | syarat tahap | BPD-3, §7.3–7.7 |
| `approve()` | transisi tahap, buka kembali, koreksi | §7.3, §7.7 |
| `efektif()`, `nEff()`, `periodeSeharusnya()` | tanggal efektif, blokir, periode Tukin | §7.7 |
| `applyKoreksi()` | koreksi/pemulihan | FD-21, §7.7 |
| `checkMasa()` | buka blokir saat masa berakhir | job `disiplin:harian` |
| `deadline()`, `recordDur()` | tenggat dan durasi tahap | FD-19, `dis_tahap_log` |
| `vKeputusan()`, `vKeberatan()`, `vKoreksiData()` | menu pegawai | §7.7, §7.8 |
| `vTugas()`, `vKasus()`, `vRegistrasi()`, `vDetail()`, `stagePanel()`, `fieldsHtml()`, `docList()` | menu PIC | §7.3–7.8 |
| `vValidasi()`, `piStatus()` | validasi promosi/mutasi | §7.9, K-13 |
| `stats()`, `vDashboard()`, `mask()`, `vPublik()`, `vSemester()` | dashboard dan laporan | §7.9 |
| `vDashPeg()`, `perFilter()`, `perOpts()`, `es1()` | dashboard anonim G/K, saringan periode, Unit Eselon I (v31) | §7.9, §7.10, K-51, K-52 |
| `vBeranda()` | Beranda pegawai (v31) | §7.8, K-49 |
| `vKeu()`, `perKeu()` | Kasus Berdampak Keuangan (v31) | §7.9, §7.10, K-50 |
| `dueInfo()` | sisa HK untuk KPI Mendekati tenggat (v31) | §7.3, CR-268, K-48 |
| `POLAL`, `KAITL`, `polaTxt()`, `polaLainHtml()`, `polaPendHtml()` | pola di luar Tabel 1, pola pendukung (v31) | K-46, MAKE-514, K-53 |
| `itkOk()`, `itkFields()`, `pltErr()` | itikad buruk, Plt/Plh (v31) | K-31, K-44 |
| `vAudit()` | jejak audit | FD-33 |
| `notify()`, `vNotif()` | notifikasi | §7.12 |
| `keFields()`, `HOWKE`, `STKE`, `majHtml()`, `autoMaj()`, `autoTim()` | jalur Kode Etik | §7.11 (ditunda, K-3) |

### A.3 Dokumen kasus (`DOCT`)

| Kode | Nama | Tahap | Wajib (jalur Disiplin ASN) |
|---|---|---|---|
| D1.2 | Dokumen sumber (laporan, nota, atau LHP) | 1 | Ya |
| D1.3 | Bukti atau petunjuk awal | 1 | Ya |
| D2.1 | Nota hasil verifikasi awal | 2 | Ya |
| D2.2 | Surat tugas pemeriksaan (susunan tim) | 2 (ganti versi di 2–3, K04) | Bila lanjut |
| D2.3 | Surat penghentian/pengalihan/penggabungan | 2 | Bila tidak lanjut |
| D3.1 | Pemberitahuan dugaan pelanggaran | 3 | Ya |
| D3.2 | Surat panggilan pemeriksaan | 3 | Ya |
| D3.3 | Berita Acara Pemeriksaan | 3 | Ya, kecuali tanpa pemeriksaan |
| D3.4 | Daftar bukti | 3 | Ya |
| D3.5 | Laporan hasil pemeriksaan | 3 | Ya |
| D4.1 | Hasil analisis kepegawaian dan hukum | 4 | Opsional |
| D4.3 | Rekomendasi Majelis Kode Etik (Format D) | 4 (Kode Etik) | K-3 |
| D5.1 | Keputusan pejabat yang berwenang | 5 | Ya |
| D6.1 | Berita acara penyampaian | 6 | Ya |
| D6.2 | Salinan surat keberatan/banding (nama sejak DBV-507) | 6 | Bila ada upaya |
| D6.3 | Putusan atas keberatan/banding | 6 | Bila ada upaya |
| D6.4 | Surat permohonan maaf terlapor (Format H) | 6 (Kode Etik) | K-3 |
| D6.5 | Tanda terima pengajuan upaya administratif (DBV-507) | 6 | Bila upaya dicatat terlapor (K-56) |
| D7.1 | Bukti pemutakhiran data kepegawaian | 7 | Tidak (Disiplin ASN); Ya (Kode Etik) |
| D8.1 | Nota penerusan ke Biro Keuangan | 8 | Ya |
| D8.2 | Bukti realisasi Biro Keuangan | 8 | Ya |
| D9.1 | Daftar periksa rekonsiliasi | 9 | Opsional [I] |
| DK.1 | Keputusan pembatalan/koreksi | koreksi | Ya |
| DK.2 | Bukti pemulihan | koreksi | Ya |

## Lampiran B — Selisih prototipe (v31; B-1..B-17 sejak v28) terhadap keputusan & perlakuan v2

| ID | Di prototipe v28/v31 | Perlakuan v2 | Dasar |
|---|---|---|---|
| B-1 | Peran Verifikator: `vAntrean()`, status "Menunggu persetujuan"/"Dikembalikan", `deadline()` memakai `S.params.P06`, notifikasi N04/N13 ke `ver` | **Tidak dibawa**; PIC menyelesaikan langsung (FD-04) | [R §3] |
| B-2 | Permintaan kelengkapan ke pelapor: `lengkapHtml()`, status "Menunggu kelengkapan pelapor", parameter P10 | **Tidak dibawa** (backlog K-6) | [R §5, §7.6] |
| B-3 | `PARDEF` sudah tanpa P06/P10, tetapi kode masih merujuk `S.params.P06`/`P10` | Abaikan rujukan mati | [R §5] |
| B-4 | Tahap 1 menampilkan "Periksa sebelum melanjutkan" bertanda centang otomatis | Ditampilkan sebagai informasi (terlapor terdaftar, peringatan kasus aktif lain), bukan konfirmasi | [R §4.1] |
| B-5 | Tim pemeriksa otomatis (`autoTim()`) dan tabel tim (`timR`) masih ada di kode | **Tidak dibawa**; susunan tim di D2.2 | [R §4.2] |
| B-6 | Hasil verifikasi "Digabung" (G01) | Dibawa (K-22 = A) | K-22 |
| B-7 | Tombol "▶ Prototipe: …" (isi contoh, anggap masa berakhir, `offset` hari) | **Tidak dibawa** | Alat uji prototipe |
| B-8 | Data disimpan di `localStorage`; tanggal "hari ini" bisa digeser | API + DB; tanggal server WIB | — |
| B-9 | `<select>`, `<input type=date|month|file>` native, `title` sebagai tooltip | Komponen `shared/ui` | AGENTS.md §3 |
| B-10 | Aksi baris "Buka"/"Nonaktifkan" berupa tautan teks | Tombol ikon (daftar kasus) / menu ⋮ (Pengaturan) | AGENTS.md §1 |
| B-11 | Tab Hukuman: semua kolom berupa isian langsung di tabel | Dialog Edit lewat ⋮; kolom terkunci disabled + tooltip | AGENTS.md §1; FD-16 |
| B-12 | Laporan Semester belum memisah periode ("angka dari seluruh data uji coba") | Dihitung per semester | §7.9 |
| B-13 | `pemutus()` mengembalikan teks "[pejabat penetap belum ada di matriks kewenangan]" | Pejabat wajib dari matriks aktif (AC-D05.5) | K-2 |
| B-14 | Jenis "ditunda" dapat dipilih dengan peringatan | Di-seed nonaktif; tidak dapat dipilih sampai diaktifkan (K-11 = A) | K-11 |
| B-15 | Unduhan keputusan/berita acara/format surat berupa tombol mati (`dlinert`) | Unduh berkas D5.1/D6.1 nyata; contoh format surat = backlog [I] | — |
| B-16 | Tab Pihak menampilkan "[Nama saksi sesuai BAP]" | Saksi tidak dicatat terpisah (ada di BAP) [I] | — |
| B-17 | Status kepegawaian CPNS terpisah (`STATUSKEP`) | CPNS diperlakukan PNS (daftar hukuman PNS, 15 HK) | [P `isPPPK()`] |
| B-18 | v31 `dueInfo()`/`deadline()`: Tahap 6 fase masa tanpa tenggat tahap ("Masa keberatan s.d. <batas>"); bila upaya diajukan, tenggat kembali P08 sejak awal tahap | Fase masa tanpa upaya = rencana tanggal efektif; upaya diajukan dan belum diputus = "Menunggu putusan", tidak dihitung lewat/mendekati tenggat | MAKE-508 asumsi 6, CR-266, K-53 |
| B-19 | v31 `es1()` menurunkan Unit Eselon I dari awalan nama unit | Dari `dis_kasus.id_unit` snapshot (master `unit` = Unit Eselon I) [I] | K-52 |
| B-20 | v31 pegawai melihat "Keputusan disiplin" sejak Tahap 6 dimulai (`t6.phase` ada) | Hanya keputusan yang sudah tampil di Keputusan Saya (fase masa dan sesudahnya) [I] | BPD-10, K-49 |
| B-21 | v31 menampilkan banding dengan pemutus "Badan Pertimbangan ASN (BPASN)" | "Badan Pertimbangan Aparatur Sipil Negara (BPASN)" (asumsi 10 MAKE-508 disetujui) | MAKE-508 |

## Lampiran C — Komponen v2 yang dipakai ulang

Dicek di `main` `17d6cb0` (riset 09-12-2026).

| Kebutuhan | Komponen v2 | Rujukan |
|---|---|---|
| Master hukdis | `HukdisController` (entitas `tingkat-hukdis`, `jenis-hukdis`), `MasterService`, `Config/MasterData.php:673-712` | `backend/app/Controllers/Api/MasterData/HukdisController.php:17-20`; route `Routes.php:54-76` |
| Riwayat hukdis | `RiwayatServiceInterface::tambah/ubah/hapus`, `RiwayatEngine`, Definisi `Hukdis`, kalkulator `HukumanDisiplin` | `backend/app/Interfaces/Kepegawaian/RiwayatServiceInterface.php:51`; `Libraries/Kepegawaian/Riwayat/Definisi/Hukdis.php`; `Libraries/Kepegawaian/Kalkulasi/HukumanDisiplin.php`; `Config/Services.php:372` |
| Hari libur | `HariLiburService::tanggalLibur()` | `backend/app/Libraries/MasterData/HariLiburService.php:209` |
| Pola hitung hari kerja | `HitungLamaCuti::hariKerja()`, `Presensi/Tukin/HariKerja::hariKerja()` | `Libraries/Layanan/Cuti/HitungLamaCuti.php:47`; `Libraries/Presensi/Tukin/HariKerja.php:35` |
| Audit | `BaseAuditableModel::writeAudit()`, `AuditLogModel::record()` | `backend/app/Models/BaseAuditableModel.php:189`; `backend/app/Models/AuditLogModel.php:33` |
| Notifikasi | `NotifikasiLayananInterface::kirim()`, `enqueuePush()`; `AntrePushPesan::antreAkun()`; ringkasan `PusatNotifikasiService::ringkasan()` | `Libraries/Layanan/NotifikasiService.php`; `Libraries/Push/AntrePushPesan.php:54`; `Libraries/Notifikasi/Pusat/PusatNotifikasiService.php:102` |
| Pola petugas | `HaloSimpeg\PetugasService` (`daftar`, `kandidat`, `saya`, `setStatus`), `AksesTiket`; `PetugasLayananService::adalahPic()` | `Libraries/HaloSimpeg/PetugasService.php:57-245`; `Libraries/HaloSimpeg/AksesTiket.php:60-183`; `Libraries/Layanan/PetugasLayananService.php:70` |
| Menu per flag | `saringAksesApproval`, `wajibAksesApproval` | `frontend/src/shared/layouts/navBadge.ts:58-71`; `frontend/src/features/notifikasi/routes.notifikasi.ts:37-46` |
| Menu & route | `NAV`, `buildNav()`; router guard | `frontend/src/shared/layouts/nav.config.ts:145,387-402`; `frontend/src/router/index.ts:172-205` |
| Berkas | `service('storageAdapter')` (`LocalStorageAdapter`), `ValidasiBerkas::periksa()`, `PenjagaBerkas`; pola unduh | `Libraries/Kepegawaian/Lampiran/LocalStorageAdapter.php`; `Libraries/Kepegawaian/Lampiran/ValidasiBerkas.php`; `TbController::lampiran`, `TiketService::lampiran` |
| PDF | `Pdf::renderer()`, `DokumenPdf`, `KopDokumen` | `backend/app/Libraries/Pdf/Pdf.php:28,64` |
| Excel | `EksporTabel::xlsx()`, PhpSpreadsheet + `PenataLembar` | `Libraries/Kepegawaian/Pegawai/EksporTabel.php:93`; `Libraries/Xlsx/PenataLembar.php:153` |
| Job | pola command + crontab + `GET_LOCK` | `docs/adr/ADR-037-penjadwalan-job.md` |
| Amplop/galat | `ApiController::respondSuccess/respondError`, `ApiException(message, status, errors, kode)` | `Controllers/Api/ApiController.php:118,128`; `Exceptions/ApiException.php:22` |
| Role | `Role::SUPER_ADMIN` 1, `PEGAWAI` 2, `PPPK` 7, `UL_PEGAWAI` [2,6,7], `Role::filter()` | `backend/app/Constants/Role.php` |
| Data pegawai | `pegawai.id_jenis_pegawai` (1 PNS, 6 PPPK), snapshot `pegawai_mutasi_jabatan`, `pegawai_kp` | `2026-09-30-120000_CreatePegawai.php`; `2026-09-30-120100_CreatePegawaiSnapshot.php` |
| UI | `UiSelect`, `UiTextField` (date/month), `UiFileField`, `UiRadioGroup`, `UiCheckbox`, `UiTooltip`, `UiExportMenu`, `UiDrawer`, `UiChip`, `UiSortableTh`, `UiPagination`, `UiIconButton`, `RowActionsMenu`, `ConfirmDialog` | `frontend/src/shared/ui/`, `frontend/src/shared/components/` |

## Lampiran D — Riwayat versi

| Versi | Tanggal | Perubahan |
|---|---|---|
| v0.1 (kerangka) | 09-12-2026 | Kerangka bagian mengikuti `docs/fase8/PRD_Fase8_HaloSimpeg.md`; salinan prototipe v28 di `docs/disiplin/prototipe/`. Tanpa kode dan tanpa migration |
| v0.1 (draf lengkap) | 09-12-2026 | Isi seluruh bagian dari `RINGKASAN_KEPUTUSAN.md`, prototipe v28, dan riset kode v2 (`main` `17d6cb0`): keputusan FD-01..FD-34, best practice BPD-1..16, endpoint §6.1, spesifikasi D-01..D-11 dengan AC, katalog notifikasi, register K-1..K-28, risiko RD-1..12, Lampiran A–C. Menunggu review Sahisnu |
| v0.2 | 09-12-2026 | Register §12: K-1..K-28 diputuskan sesuai saran; status FD-01, FD-09, FD-34 dan ketergantungan task §3.1 diperbarui |
| v1.0 | 09-12-2026 | Disetujui Sahisnu; status BERLAKU. Rujukan dicek ulang pada `main` `16c4d55` (M0): `navBadge.ts`, `RedesignShell.vue`, `routes.notifikasi.ts` diperbarui; §0.1 dan §9 mengikuti keputusan register |
| v1.1 | 09-12-2026 | §7.1 mengikuti DBV-501 yang disetujui: + `dis_penomoran`, seed 23 jenis hukuman / 23 jenis dokumen, `sha256` dokumen, snapshot terlapor tambahan, pemetaan `jenis_hukdis` lewat command; daftar satker penempatan (DBV-501 §8.1) |
| v1.2 | 11-12-2026 | Register §12: + K-29..K-34 (keputusan Sahisnu atas asumsi [I] MAKE-504); §7.5 + AC-D05.9 penanda itikad buruk Tahap 5 (K-31) |
| v1.3 | 11-12-2026 | Register §12: + K-35..K-38 (keputusan Sahisnu atas asumsi [I] MAKE-505, CR-260); §6.1 + `GET pegawai?q=&untuk=`; pencarian kasus induk di server masuk backlog |
| v1.4 | 11-12-2026 | Hasil cek visual MAKE-505 (CR-261): K-35 direvisi (saringan PNS/PPPK termasuk CPNS hanya untuk terlapor; daftar hasil ke bawah), + K-39 konfirmasi Registrasi, + K-40 pencarian pegawai di Tambah petugas (§7.10, AC-D10.4); §6.1 `pegawai?q=&untuk=` diperbarui |
| v1.5 | 11-12-2026 | Perbandingan visual MAKE-505 (CR-262): + K-41 (catatan dasar hukum Tahap 2, dokumen Tahap 2 per hasil, catatan gabung, tenggat + sisa HK, bawaan "Kasus aktif", gulir hasil pencarian, kartu terlapor lengkap); §6.1 + `GET pegawai/{nip}` |
| v1.6 | 14-12-2026 | Register §12: + K-42 (DBV-503: `indikasi_pidana` NULL wajib dijawab, `usulan_tingkat` + `tidak_terbukti`; keputusan A untuk keduanya); MAKE-506 menunggu DBV-503 |
| v1.7 | 14-12-2026 | Register §12: + K-43 (keputusan Sahisnu atas asumsi [I] MAKE-506); §7.5 + AC-D05.10 (D2.2 alasan K04 di Tahap 3), catatan itikad buruk wajib di Tahap 2 dan 5; §7.7 + AC-D07.15 (tidak terbukti: Tahap 6 → 9); DBV-504 (`dis_ketentuan.angka`, penandatangan Tahap 5) diajukan: §7.1 tabel skema dan §7.5 Tahap 3 dan 5 diberi catatan |
| v1.8 | 14-12-2026 | Register §12: + K-44 (Plt/Plh hanya hukuman tingkat ringan, SE Kepala BKN Nomor 1/SE/I/2021 butir 3.b.5.f; tidak terbukti perlu konfirmasi Biro Hukum); §7.5 + AC-D05.11 (CR-265); DBV-504 APPROVE WS-2 @`d65cb0a7` |
| v1.9 | 14-12-2026 | Register §12: + K-45 (dampak keuangan bawaan seed jenis hukuman b1/b2/b3/pb2/pb3, menunggu konfirmasi Biro Keuangan), + K-46 (pola "Di luar Tabel 1 (lainnya)" dengan uraian wajib; modul menangani semua pelanggaran disiplin); glosarium pola perbuatan; DBV-505 diajukan |
| v1.10 | 15-12-2026 | Prototipe acuan [P] = **v31** (`prototipe-disiplin-v31.html`; v28 disimpan sebagai riwayat); Acuan, Cara pakai, Lampiran A/B diperbarui (B-18..B-21). §6.1: `tugas` + KPI mendekati tenggat (CR-268), + `saya/beranda`, + `keuangan`, `dashboard?periode=&unit=`. §6.2: menu per peran v31, + Beranda, + Kasus Berdampak Keuangan, Dashboard G/K anonim. §7.3 + CR-268/AC-D03.12; §7.4 + AC-D04.8; §7.8 + Beranda pegawai (AC-D08.5..8); §7.9 + saringan periode/unit, dashboard anonim G/K, pola + uraian, tren 6 bulan, hasil upaya, Kasus Berdampak Keuangan; **AC-D09.1 diubah** (hanya P angka asli), + AC-D09.8..13; §7.10 tambahan v1.10 (AC-D10.5..7). Register §12: + K-47..K-54. Tanpa perubahan skema. Keputusan Sahisnu (15-12-2026) atas K-53/K-54: CR-269; hasil upaya 4 kategori (`tidak_diterima` = Tidak dapat diterima); G/K `semua`/`unit` → 422; Kasus Berdampak Keuangan bergantung K-45; + K-55 (MAKE-516 sisa BE irisan 3, MAKE-509 murni FE; urutan CR-268 → CR-269 → MAKE-516 → MAKE-509) |
| v1.11 | 24-12-2026 | Register §12: K-12 — titik sambung blokir untuk modul layanan (`StatusBlokirDisiplin`) tertunda, tidak termasuk MAKE-516; + K-56 (keputusan Sahisnu atas kontrak beku MAKE-516: asumsi 5 diubah, 10 dengan syarat/deviasi v31, 12 diubah "Batalkan koreksi", 13 dengan syarat, 14 diubah pemulihan keuangan; DBV-507 opsi A; DBV-508 penanda koreksi dibatalkan). Catatan 24-12-2026: DBV-507/508 APPROVE WS-2; keputusan asumsi [I] baru MAKE-516 (label butir pemulihan; lampiran SK riwayat = DK.1 + batas lampiran riwayat untuk DK.1) di K-56. Catatan 28-12-2026 (tanpa naik versi): K-49 — URL WBS Kemenpar ditetapkan `https://wbs.kemenpar.go.id/` (bawaan `Config\Disiplin::$wbsUrl`), menu "Beranda Disiplin" (review MAKE-509) |
| v1.12 | 28-12-2026 | Register §12: + K-57 (penomoran CR: nomor tertinggi di semua branch remote + 1, CR berikutnya CR-404; MAKE-5xx/DBV-5xx tetap; commit lama tidak ditulis ulang) + tabel padanan CR Disiplin yang bentrok dengan nomor di luar modul (CR-260..262, CR-264..270). Review CR-270 (Sahisnu 28-12-2026): disetujui; rujukan PP 79/2021 tidak ganda bila teks pemutus sudah memuatnya; level pejabat penetap jadi snapshot lewat DBV-509 (sesudah merge, tidak menahan MAKE-510). MAKE-511 (Sahisnu 28-12-2026): §6.2 + route Unduh Laporan `/disiplin/laporan` (P). CR-407 (Sahisnu 28-12-2026): tabel padanan + CR-404 dan CR-405 (bentrok dengan `main` pada hari yang sama), catatan CR-406 dipakai `main`; aturan K-57 diperjelas (hitung ulang tepat sebelum commit pertama; bentrok tidak ditulis ulang, ditambahkan ke tabel padanan) |
| v1.13 | 28-12-2026 | + FD-35 / K-58 prinsip "aplikasi mencatat kenyataan" (aturan = peringatan; 422 hanya kelengkapan, format, konsistensi, tanggal masa depan, batas teknis; daftar tetap ditolak); K-45 ✔ (seed b1/b2/b3/pb2/pb3 berdampak keuangan, DBV-511); K-44 ✔ diubah menjadi peringatan; + K-59 (review CR-407/CR-408). FD-06, FD-11, FD-12 diberi catatan K-58. §7.5 + isian "Berdampak keuangan?" Tahap 5, penandatangan definitif, AC-D05.11 diubah, + AC-D05.12, AC-D05.13; §7.7 butir F/G/H/I, AC-D07.2 dan AC-D07.8 diubah, + AC-D07.16..19; §7.8 AC-D08.1 dan AC-D08.3 diubah; §7.9 istilah Biro Keuangan; §7.12 N10/N11. Tabel padanan CR: baris CR-260..262 dihapus (semua commitnya milik modul Disiplin). §3.1/§10: irisan 1–4 dan MAKE-516 selesai, + 11b (K-58) Catatan CR-411 (28-12-2026, tanpa naik versi): AC-D07.3 dan AC-D07.19 diselaraskan (masa upaya berjalan = peringatan; N11 Biro Keuangan saat masa berakhir tanpa bergantung blokir); F, H, penyisiran 1–2, pemutus upaya dapat diubah PIC dikerjakan CR-411. Catatan CR-412 (28-12-2026, tanpa naik versi): AC-D03.2 dan AC-D05.10 diselaraskan (terlapor tidak aktif dan D2.2 selain K04 = peringatan); J, K, penyisiran 4, asumsi 4 CR-409 dikerjakan CR-412. |
| v1.14 | 28-12-2026 | MAKE-513 (dokumen penutup): §3.1 baris 0b, 11b, 12 dan §10 M8 diperbarui (irisan 1–4 + K-58 selesai di `fitur/disiplin` @`2aefe6e6`; MAKE-513 "dokumen siap; menunggu sinkron `main` dan review"); register K-48, K-49, K-52 (⏳ tuntas oleh K-54/K-55) dan K-58 (DBV-511..513 APPROVE, CR-409..412 tergabung) diperbarui; tabel padanan CR + CR-407 (bentrok dengan `main` `d329a3f0`); Lampiran A.3 D6.2 bernama baru + D6.5 (DBV-507). Dokumen baru: `Checklist_QA_Disiplin.md`, `Laporan_Akhir_Disiplin.md`, `PR49_deskripsi.md`, `README.md` modul diperbarui, `README-deploy.md` §1p |
| v1.15 | 29-12-2026 | Register §12: + K-60 (asumsi Laporan Akhir §6a disetujui; arti `pegawai.status` terlapor; test R8 CR-413; sinkron `main` di `fitur/disiplin-make-513`). Header versi v1.15 |
| v1.16 | 29-12-2026 | Review sinkron `main` (MAKE-513): K-60 diperjelas (status 10 dikonfirmasi tidak dianggap terlapor); + K-61 (akun/pegawai PTT, tanpa kode). Rencana uji manual: 27 butir diuji Sahisnu di app demo lokal (data sintetis, tanpa tunnel; `docs/disiplin/Panduan_Uji_Lokal_Disiplin.md`, MAKE-518) pada `fitur/disiplin` **sebelum** PR #49 digabung, temuan lewat CR; rencana lama "uji di Dev sesudah merge" dihapus. Ralat istilah review di luar modul: WS-1/WS-2 = workstream Fase 3 (bukan peran DB Validator). Tangkapan sebelum/sesudah sinkron: `docs/disiplin/tangkapan/sinkron-main/`. Header versi v1.16 |
| v1.17 | 30-12-2026 | + K-62: perbedaan tampilan sesudah sinkron `main` diterima (isi Disiplin identik); MAKE-518 dan asumsi 1–4 disetujui (asumsi 4: tanggal berakhir otomatis untuk jenis bermasa); make-513 (`a72155eb`) dan make-518 (`0875af11`) digabung ke `fitur/disiplin`; MAKE-519 kasus demo 15/16 (KPI tenggat Tugas Saya) |
