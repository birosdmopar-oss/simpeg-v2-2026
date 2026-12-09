# PRD Modul Disiplin v0.1 — Sistem Disiplin Terintegrasi (SIMPEG v2)

| Butir | Isi |
|---|---|
| Dokumen | `docs/disiplin/PRD_Disiplin.md` — acuan utama coder/agen AI modul Disiplin Terintegrasi |
| Versi | **v0.1 — draf** (disusun bertahap; lihat Lampiran D) |
| Status | **DRAF, belum berlaku.** Menunggu review Sahisnu (pemilik produk, reviewer CR + DB Validator) dan jawaban register keputusan §12 |
| Prinsip | _(diisi di bagian berikutnya)_ |
| Basis kode | _(diisi di bagian berikutnya)_ |
| Acuan | _(diisi di bagian berikutnya)_ |
| Scope | _(diisi di bagian berikutnya)_ |
| Pelaksana | _(diisi di bagian berikutnya)_ |
| Key | _(diisi di bagian berikutnya)_ |
| Sumber | _(diisi di bagian berikutnya)_ |

## Cara pakai (WAJIB dibaca)

1. **Baca seluruh PRD ini sebelum menulis satu baris kode.** Laporan pemahaman (M0, §10) membuktikan pemahaman.
2. Urutan acuan bila bertentangan: **arahan Sahisnu terbaru** > **PRD ini** (setelah berlaku) > `RINGKASAN_KEPUTUSAN.md` >
   prototipe v28. Selisih prototipe yang sudah diketahui dicatat di Lampiran B; jangan meniru prototipe pada butir itu.
3. Hal yang **tidak tercakup** atau ambigu → **BERHENTI dan eskalasi ke Sahisnu** (reviewer CR). **DILARANG MENEBAK.**
4. **⛔** = titik tunggu / wajib dijawab. **◻ default** = usulan yang berlaku bila Sahisnu tidak menolaknya saat review PRD.
   **K-n** = butir register keputusan §12 yang wajib dijawab sebelum task yang bergantung padanya dikerjakan.
5. Label:
   - **[SK]** = diminta SK Sesmen No. SK/116/2026 (rujukan Diktum/Lampiran);
   - **[PP]** = diminta peraturan pendukung (PP 94/2021, PerBKN 6/2022, PP 79/2021, PP 53/2010, Permenparekraf 10/2024,
     Permenpar 4/2026, Kepmen SK/44/KP.06.00/MK/2022);
   - **[R]** = keputusan di `RINGKASAN_KEPUTUSAN.md` (rujukan bagian);
   - **[P]** = perilaku prototipe v28 (rujukan fungsi JS di `prototipe/prototipe-disiplin-v28.html`, mis. `[P needs()]`);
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
- **Jalur Kode Etik** (alur Majelis sementara) **tidak dikerjakan** sebelum K-3 dijawab (§12).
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

### 2.2 Best practice modul Disiplin

---

## 3. Pembagian kerja & anti-tabrakan

### 3.1 Paket × key × irisan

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
| Pola perbuatan (Tabel 1) | 13 pola perdagangan pengaruh pada SK Tabel 1 + "tidak terkait Tabel 1"; dipakai sebagai saran ketentuan yang dilanggar [P `POLA`, `T1`] |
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

### 5.2 Keputusan modul Disiplin

---

## 6. Matriks endpoint & integrasi

### 6.1 Endpoint v2

### 6.2 Frontend (menu, halaman, akses)

### 6.3 Titik sambung ke modul lain

---

## 7. Spesifikasi per task

---

## 8. Aturan lintas modul

## 9. Ketergantungan

## 10. Urutan kerja

## 11. Definition of Done & exit criteria

## 12. Register keputusan

## 13. Risiko

---

## Lampiran A — Pemetaan prototipe → PRD

## Lampiran B — Selisih prototipe v28 terhadap keputusan & perlakuan v2

## Lampiran C — Komponen v2 yang dipakai ulang

## Lampiran D — Riwayat versi

| Versi | Tanggal | Perubahan |
|---|---|---|
| v0.1 (kerangka) | 09-12-2026 | Kerangka bagian mengikuti `docs/fase8/PRD_Fase8_HaloSimpeg.md`; salinan prototipe v28 di `docs/disiplin/prototipe/`. Tanpa kode dan tanpa migration |
