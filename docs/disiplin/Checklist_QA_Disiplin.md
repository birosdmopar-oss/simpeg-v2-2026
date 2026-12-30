# Checklist QA Lapis 1 — Modul Disiplin Terintegrasi (MAKE-513)

| Butir | Isi |
|---|---|
| Lingkup | Seluruh AC PRD `docs/disiplin/PRD_Disiplin.md` v1.14 §7.1–§7.10 (D-01..D-10), prinsip FD-35, dan alur ujung-ke-ujung per peran. Jalur Kode Etik (D-11, MAKE-512) **tidak** diuji: ditunda (K-3 = B) |
| Basis kode | `fitur/disiplin` @`2aefe6e6` (sebelum sinkron dengan `main`; lihat Laporan Akhir §8). Ulangi checklist ini pada commit sinkron sebelum PR #49 digabung |
| Lingkungan uji manual | App demo lokal (pola `docs/fase8/Checklist_QA_Lapis1_Fase8.md` "Lingkungan & persiapan"): DB demo, captcha mock, driver integrasi mock, data sintetis, tanpa tunnel; pada `fitur/disiplin` **sebelum** PR #49 digabung. Panduan: `docs/disiplin/Panduan_Uji_Lokal_Disiplin.md` (MAKE-518) |
| Penguji | QA Lapis 1 (Biro SDMO) — isi kolom **Hasil** dengan ✔ / ✘ / catatan singkat + tanggal. Temuan ✘ dicatat sebagai kartu CR (nomor CR mengikuti K-57) |
| Data | **Fiktif saja** (repo publik): NIP berawalan `9000…`, nama "… Contoh". Jangan memakai data pegawai nyata di lingkungan uji bersama |

Singkatan peran: **P** = PIC Disiplin (petugas aktif, role 2/6/7 + penugasan PIC), **G** = pegawai/terlapor (role 2/6/7 ber-NIP),
**K** = Biro Keuangan (petugas aktif peran keuangan), **A** = Super Admin (role 1), **Ops** = operator server, **Dev** = pengembang.

Kolom **Test otomatis** merujuk berkas/metode yang menutup AC itu di CI (`.github/workflows/quality-gate.yml`: PHPUnit MySQL 8.0 +
MariaDB 10.4, Vitest, PHPStan, CS-Fixer). Berkas PHP ada di `backend/tests/database/Disiplin/`, `backend/tests/unit/Disiplin/`,
dan `backend/tests/feature/`; berkas `.spec.ts` di `frontend/src/features/disiplin/__tests__/` dan `frontend/src/shared/**/__tests__/`.
"manual" = belum ada test otomatis khusus; uji manual wajib.

## 0. Prasyarat lingkungan uji

| # | Prasyarat | Hasil |
|---|---|---|
| 0.1 | Semua migration Disiplin (DBV-501..513) sudah jalan; `php spark migrate:status` tanpa `---` | |
| 0.2 | Akun sistem integrasi siap (`php spark integrasi:siapkan-akun-sistem`) — prasyarat run nyata `disiplin:harian` | |
| 0.3 | Akun uji: 2 PIC, 1 Biro Keuangan, 1 Super Admin, ≥ 3 pegawai PNS + 1 PPPK + 1 PNS berstatus tidak aktif (2), semuanya fiktif | |
| 0.4 | Penugasan petugas dibuat lewat Pengaturan › Petugas dan peran (Super Admin) | |
| 0.5 | Hari libur bulan uji terisi di Master Hari Libur (status 1) | |
| 0.6 | Matriks kewenangan (penetap ↔ pemutus) terisi minimal satu baris PPK dan satu non-PPK; `jenis_hukdis` master terpetakan (K-28) | |
| 0.7 | `disiplin.wbsUrl` (env) kosong atau berisi `https://…` sesuai skenario AC-D08.7 | |

## 1. Uji per AC

### D-01 — Skema (DBV-501..513)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D01.1 | Dev | Di DB uji kosong: `php spark migrate --all`, lalu `migrate:rollback` sampai sebelum DBV-501, lalu `migrate --all` lagi | migration naik/turun bersih (test `#[Group('db-isolasi-penuh')]`) | `SkemaDisiplinTest.php` | |
| AC-D01.2 | Dev | Jalankan migration seed DBV-501 dua kali (rollback seed lalu naik ulang); hitung baris `dis_*` master | seeder master idempoten (dijalankan dua kali tanpa duplikat) | `SkemaDisiplinTest.php` | |
| AC-D01.3 | Dev | Tinjau migration DBV-501..513: tidak ada ALTER/CREATE atas `disiplin_ticket*` | tidak ada tabel/kolom yang menyentuh `disiplin_ticket*` | tinjauan kode (dokumen DBV-501 §1) | |
| AC-D01.4 | Dev | Cek status dokumen DBV-501..513 = APPROVE WS-2 sebelum commit migration masing-masing | dokumen DBV-501 disetujui sebelum migration di-commit. | tinjauan dokumen `backend/docs/db-review/DBV-5xx` | |

### D-02 — Fondasi BE (MAKE-503)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D02.1 | P | Super Admin menonaktifkan penugasan PIC; PIC memuat ulang menu dan membuka `/disiplin/tugas` | petugas nonaktif → 403 `bukan_petugas_aktif` pada semua endpoint P/K dan `GET saya` tidak memuat perannya | `PengaturanDisiplinTest.php` | |
| AC-D02.2 | G | Pegawai tanpa penugasan membuka `/disiplin`; panggil `GET disiplin/kasus` | akun role 2 tanpa penugasan → `menu_petugas=false` dan 403 pada endpoint P | `PengaturanDisiplinTest.php` | |
| AC-D02.3 | A | Isi hari libur di Master (status 1 dan 2) lalu cek tenggat kasus yang melewati Jumat/akhir tahun | `HariKerjaDisiplin::tambah` melewati Sabtu, Minggu, dan hari libur berstatus 1 (libur berstatus 2/10 tidak dihitung libur); kasus: Jumat + 1 = Senin, rentang libur bersambung, akhir tahun | `FondasiDisiplinTest.php`, `PengaturanDisiplinTest.php` | |
| AC-D02.4 | A | Pengaturan › Parameter tenggat: ubah P09 menjadi 0 dan 29 | P09 di luar 1–28 → 422 | `PengaturanDisiplinTest.php` | |
| AC-D02.5 | A | Pengaturan › Jenis hukuman: ubah nama/masa/persen jenis yang sudah dipakai kasus | ubah nama/masa/persen jenis yang sudah dipakai → 422 `jenis_terkunci` | `PengaturanDisiplinTest.php` | |
| AC-D02.6 | P | Dua PIC menyimpan Registrasi Temuan hampir bersamaan | dua registrasi bersamaan tidak menghasilkan nomor sama | sebagian: `PengaturanDisiplinTest::testPenomoranUrutPerJenisDanTahun` (urut); keserentakan diuji manual | |
| AC-D02.7 | P | Unggah berkas 0 byte, > 10 MB, `.exe`, dan PDF berekstensi palsu | berkas 0 byte, >10 MB, ekstensi lain, atau isi tidak cocok → 422 dan tidak ada baris/berkas sisa | `DokumenKasusTest.php` | |
| AC-D02.8 | P | Unggah versi kedua dokumen yang sama tanpa memilih alasan versi | versi kedua tanpa alasan → 422 | `DokumenKasusTest.php` | |
| AC-D02.9 | A | Ubah parameter, jenis, matriks, petugas; buka Jejak Audit | perubahan parameter/jenis/matriks/petugas tercatat di `audit_logs` (before/after) | `PengaturanDisiplinTest.php` | |
| AC-D02.10 | Dev | Jalankan `KontrakMatriksRoleTest` | baris `KontrakMatriksRoleTest` untuk semua endpoint MAKE-503. | `PengaturanDisiplinTest.php`; backend/tests/feature/KontrakMatriksRoleTest.php | |

### D-03 — Registrasi & Verifikasi BE (MAKE-504)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D03.1 | P | Simpan Registrasi Temuan tanpa terlapor/sumber/uraian | registrasi tanpa terlapor/sumber/uraian → 422 per kolom | `KasusDisiplinTest.php` | |
| AC-D03.2 | P | Cari terlapor PTT, pegawai berstatus dihapus, dan PNS berstatus tidak aktif (2) | terlapor berjenis selain PNS/PPPK atau sudah dihapus (status 10) → 422; terlapor PNS/PPPK berstatus tidak aktif (2) dapat dipilih dengan peringatan "Pegawai ini berstatus tidak aktif di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin." (K-58 butir K, CR-412; semula 422) | `KasusDisiplinTest.php` | |
| AC-D03.3 | P | Simpan Registrasi Temuan lengkap | nomor kasus terbentuk dan kasus di Tahap 1 | `KasusDisiplinTest::testAcD033NomorKasusTerbentukDiTahap1DenganSnapshotDanPeringatan` | |
| AC-D03.4 | P | Selesaikan Tahap 1 tanpa D1.2/D1.3 | menyelesaikan Tahap 1 tanpa D1.2/D1.3 → 422 `tahap_belum_lengkap` dengan daftar | `KasusDisiplinTest::testAcD034SelesaikanTahap1TanpaDokumenWajib` | |
| AC-D03.5 | P | Tahap 2: coba kombinasi hasil × kewenangan × kode alasan yang tidak cocok | setiap kombinasi konsistensi Tahap 2 yang salah → 422 | `KasusDisiplinTest::testAcD035KonsistensiTahap2YangSalahDitolak` | |
| AC-D03.6 | P | Tahap 2 hasil Dilanjutkan tanpa D2.2; Dihentikan tanpa D2.3 | `lanjut` tanpa D2.2 → 422; `hentikan` tanpa D2.3 → 422 | `KasusDisiplinTest::testAcD036DokumenWajibMengikutiHasil` | |
| AC-D03.7 | P | Selesaikan Tahap 2 dengan hasil Dihentikan/Dialihkan/Digabung | hasil selain `lanjut` → keadaan `tidak_dilanjutkan` + nomor arsip | `KasusDisiplinTest::testAcD037HasilSelainLanjutMenjadiTidakDilanjutkanDenganNomorArsip` | |
| AC-D03.8 | P | Buka kembali kasus berjalan, lalu kasus tidak dilanjutkan | buka kembali kasus berjalan → 422; kasus tidak dilanjutkan → Tahap 2, isian kosong, versi dokumen lama utuh | `KasusDisiplinTest::testAcD038BukaKembali` | |
| AC-D03.9 | P | Buka kasus di dua tab, selesaikan di tab 1, lalu selesaikan di tab 2 | selesaikan dengan `tahap` yang sudah berubah → 409 | `KasusDisiplinTest::testAcD039SelesaikanDenganTahapBerbeda409` | |
| AC-D03.10 | K | Biro Keuangan membuka kasus Tahap 1–5 lewat URL; periksa respons detail kasus Tahap ≥ 6 | Biro Keuangan tidak melihat kasus Tahap 1–5 (404) dan respons detail K tidak memuat pelapor/uraian (test bentuk JSON) | `KasusDisiplinTest::testAcD0310BiroKeuanganTidakMelihatTahap1Sampai5DanDtoTerbatas` | |
| AC-D03.11 | P, G | Registrasi dengan pelapor manual dan anonim; terlapor membuka `saya/*` | pelapor bukan pegawai/anonim tersimpan tanpa NIP; identitas pelapor tidak pernah ada di respons `saya/*`. | `KasusDisiplinTest.php` | |
| AC-D03.12 | P | Siapkan kasus bersisa 3, 2, 1, 0 HK, lewat 1 HK, dan menunggu putusan; buka Tugas Saya | sisa 3 HK → tidak dihitung; sisa 2, 1, 0 HK → dihitung; lewat 1 HK → hanya Lewat tenggat; kasus menunggu putusan dengan tenggat dekat → tidak dihitung; kasus selesai/tidak dilanjutkan → tidak dihitung. | `KasusDisiplinTest.php` | |

### D-04 — Registrasi & Verifikasi FE (MAKE-505)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D04.1 | G | Pegawai tanpa penugasan mengetik `/disiplin/tugas` di peramban | menu petugas tidak tampil untuk akun tanpa penugasan dan route petugas dialihkan | `DisiplinShellNav.spec.ts`, `disiplinDasar.spec.ts` | |
| AC-D04.2 | P | Panel tahap dengan isian/dokumen kurang, lalu lengkap; klik selesaikan | tombol selesaikan disabled + daftar kekurangan saat `kurang` tidak kosong; saat lengkap membuka `ConfirmDialog` | `DetailKasusView.spec.ts` | |
| AC-D04.3 | P | Dialog unggah: pilih berkas 11 MB dan `.zip`; ganti versi tanpa alasan | dialog unggah menolak berkas > 10 MB / ekstensi lain di sisi klien dan meminta alasan versi saat mengganti | `UnggahDokumenDialog.spec.ts`, `disiplinDasar.spec.ts` | |
| AC-D04.4 | P | Daftar Kasus: periksa kolom Aksi dengan pembaca layar/inspeksi | kolom Aksi daftar kasus = tombol ikon "Buka" (`aria-label` "Buka <nomor kasus>", testid `disiplin-buka-<id>`) | `DaftarKasus.spec.ts` | |
| AC-D04.5 | P | Telusuri semua layar modul: tidak ada dropdown/tanggal bawaan peramban | komponen hanya dari `shared/ui` (tanpa `<select>`/`<input type=date>` native terlihat) | `DaftarKasus.spec.ts`, `DetailKasusView.spec.ts`, `RegistrasiView.spec.ts` | |
| AC-D04.6 | P | Sama dengan AC-D03.9 dari layar | 409 `tahap_berubah` memuat ulang kasus dengan pesan | `DetailKasusView.spec.ts` | |
| AC-D04.7 | P | Logout, masuk sebagai akun lain; buka modul | store modul kosong sesudah logout/ganti akun | `disiplinDasar.spec.ts` | |
| AC-D04.8 | P | Tugas Saya: urutan kartu KPI dan angka "Mendekati tenggat" | (CR-268) Tugas Saya menampilkan kartu KPI "Mendekati tenggat (≤ 2 HK)" di antara "Perlu dilengkapi" dan "Lewat tenggat" [P `vTugas()`], angka dari `mendekati_tenggat`. | `DaftarKasus.spec.ts` | |

### D-05 — Pemeriksaan–Keputusan BE (MAKE-506)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D05.1 | P | Tahap 3 rekomendasi Terbukti tanpa ketentuan | Terbukti tanpa ketentuan → 422 | `PemeriksaanKeputusanTest.php` | |
| AC-D05.2 | P | Tahap 3 pola sama untuk terlapor PNS lalu PPPK; bandingkan saran ketentuan | saran ketentuan PNS vs PPPK berbeda untuk pola yang sama (fixture) | `PemeriksaanKeputusanTest::testAcD052SaranKetentuanPnsDanPppkBerbeda` | |
| AC-D05.3 | P | Tahap 3 pelaksanaan "Tanpa pemeriksaan" tanpa D3.3 | `tanpa` pemeriksaan tidak mewajibkan D3.3 | `PemeriksaanKeputusanTest::testAcD053TanpaPemeriksaanTidakMewajibkanD33` | |
| AC-D05.4 | P | Selesaikan Tahap 4 tanpa D4.1 dan tanpa catatan | Tahap 4 dapat diselesaikan tanpa D4.1 dan tanpa catatan | `PemeriksaanKeputusanTest::testAcD054Tahap4DapatDiselesaikanTanpaD41DanTanpaCatatan` | |
| AC-D05.5 | P | Tahap 4 pilih pejabat dari matriks yang sudah dinonaktifkan Super Admin | pejabat di luar matriks aktif → 422 | `PemeriksaanKeputusanPanel.spec.ts`; `PemeriksaanKeputusanTest::testAcD055PejabatDiLuarMatriksAktif422` | |
| AC-D05.6 | P | Tahap 5 terlapor PNS: kirim id jenis hukuman PPPK lewat API | jenis hukuman PPPK untuk terlapor PNS → 422 | `PemeriksaanKeputusanTest::testAcD056JenisHukumanPppkUntukTerlaporPns422` | |
| AC-D05.7 | P, A | Selesaikan Tahap 5; Super Admin mengubah master jenis; buka kasus lagi | snapshot tidak berubah walau master jenis diubah sesudahnya | `PemeriksaanKeputusanTest::testAcD057SnapshotTidakBerubahWalauMasterJenisDiubah` | |
| AC-D05.8 | P | Bandingkan tenggat Tahap 5 dengan P02 | tenggat Tahap 5 dihitung dari P02 | `PemeriksaanKeputusanTest::testAcD058TenggatTahap5DihitungDariP02` | |
| AC-D05.9 | P | Tahap 5 Tidak terbukti: tandai itikad buruk untuk pelapor bernama dan anonim | (K-31) penanda itikad buruk dapat dipasang saat Tahap 5 ditutup dengan hasil `tidak_terbukti` untuk pelapor pegawai/manual bernama, ditolak 422 untuk pelapor anonim atau hasil `terbukti`; "Bukti dan dasar penilaian" wajib (K-43, sama dengan Tahap 2) | `PemeriksaanKeputusanTest::testAcD059ItikadBurukTahap5HanyaTidakTerbuktiDenganPelaporTeridentifikasi` | |
| AC-D05.10 | P | Tahap 3: ganti D2.2 tanpa alasan, dengan K04, dengan K02; lalu coba di Tahap 4 | (K-43) D2.2 dapat diganti versi baru selama Tahap 3; tanpa alasan → 422 `errors.alasan_versi`; alasan selain K04 → tersimpan dengan peringatan (penyisiran 4, CR-412; semula 422); sesudah Tahap 3 → 422 | `PemeriksaanKeputusanPanel.spec.ts`, `PemeriksaanKeputusanTest.php`; `PemeriksaanKeputusanTest::testSuratTugasDiTahap3SelainK04Peringatan` | |
| AC-D05.11 | P | Tahap 5: Plt + Berat; Plt + Ringan; Plt + Tidak terbukti | (K-44 diputuskan, K-58 butir D; menggantikan aturan CR-265) Tahap 5 dengan `penandatangan_sebagai` `plt`/`plh`, hasil `terbukti`, dan jenis hukuman tingkat `sedang`/`berat` **dapat diselesaikan**; DTO memuat peringatan "Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat … | `PemeriksaanKeputusanTest.php` | |
| AC-D05.12 | P | Tahap 5: ubah "Berdampak keuangan?" Ya/Tidak; Ya tanpa teks dampak | (K-58 butir E) isian "Berdampak keuangan?" terisi dari jenis; PIC mengubahnya → tercatat di audit; Ya tanpa teks dampak → `kurang.isian`; Tidak → Tahap 7 lanjut ke Tahap 9, tanpa cakupan Biro Keuangan dan tanpa N10/N11/N12 ke Biro Keuangan; jenis berganti → nilai mengikuti jenis baru | `PemeriksaanKeputusanTest::testCr410BerdampakKeuanganPerKasusTahap5`; `PenyampaianPenutupanTest::testAcD075MemperinganDenganPenggantiDanAcD078TanpaDampakKeuanganMelewatiTahap8` | |
| AC-D05.13 | P | Tahap 5: "Menandatangani sebagai" = Pejabat definitif lain + nama/jabatan | (K-58 butir J, DBV-512) `penandatangan_sebagai` `definitif` + nama dan jabatan sesuai SK dapat disimpan dan diselesaikan. | `PemeriksaanKeputusanTest::testAcD0511PltPlhSedangBeratPeringatanTidakMenahan`; `SkemaPenandatanganDefinitifTest` | |

### D-06 — Pemeriksaan–Keputusan FE (MAKE-507)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D06.1 | P | Tahap 3: klik chip saran ketentuan; periksa rumusan diktum | chip saran menambah butir dan teks diktum ikut berubah | `PemeriksaanKeputusanPanel.spec.ts` | |
| AC-D06.2 | P | Tahap 5: daftar jenis hukuman untuk terlapor PNS dan PPPK | daftar jenis hukuman mengikuti status terlapor | `PemeriksaanKeputusanPanel.spec.ts` | |
| AC-D06.3 | P | Editor ketentuan dengan keyboard saja (Tab, Enter, hapus chip) | keyboard dan ARIA editor ketentuan (Tab, Enter, hapus chip dengan tombol berlabel). | `PemeriksaanKeputusanPanel.spec.ts` | |

### D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D07.1 | P | Tahap 6: tanggal diterima menjelang libur; bandingkan rencana efektif PNS dan PPPK | tanggal efektif PNS = HK ke-15 dan PPPK = HK ke-10 sejak diterima, melewati hari libur (fixture kalender) | `PenyampaianPenutupanTest.php` | |
| AC-D07.2 | P, G | Catat upaya bertanggal sesudah batas (PIC dan terlapor) | `batas_upaya` = HK ke-14; pengajuan sesudah batas **dicatat dengan peringatan** (K-58 butir G; semula 422 `masa_upaya_berakhir`) | `PenyampaianPenutupanTest.php` | |
| AC-D07.3 | P | Fase masa tanpa pengajuan: tandai "tidak ada upaya" dan tetapkan tanggal efektif sebelum batas | fase masa tanpa pengajuan: tanggal efektif dapat ditetapkan dan "tidak ada upaya" dapat ditandai sebelum batas lewat **dengan peringatan** "masa pengajuan belum berakhir"; upaya yang masuk kemudian dalam batas → koreksi/ pemulihan FD-21 (penyisiran 1–2, CR-411; semula ditolak) | `PenyampaianPenutupanTest.php` | |
| AC-D07.4 | P | Catat putusan Membatalkan | putusan Membatalkan → Tahap 9 tanpa blokir dan tanpa riwayat hukdis | `PenyampaianPenutupanTest::testAcD074PutusanMembatalkanKeTahap9TanpaBlokirDanRiwayat` | |
| AC-D07.5 | P | Catat putusan Memperingan dengan hukuman pengganti | putusan Memperingan dengan pengganti → jenis + blokir + masa mengikuti pengganti | `PenyampaianPenutupanTest::testAcD075MemperinganDenganPenggantiDanAcD078TanpaDampakKeuanganMelewatiTahap8` | |
| AC-D07.6 | P | Selesaikan Tahap 7; buka riwayat hukdis pegawai di Kepegawaian | menyelesaikan Tahap 7 menulis tepat satu baris `riwayat_hukdis` status 1 bertaut di `dis_eksekusi`, snapshot `pegawai_hukdis` ikut, lampiran SK tersimpan | `PenyampaianPenutupanTest.php` | |
| AC-D07.7 | P | Tahap 7 dengan jenis yang belum dipetakan (K-28) atau lampiran D5.1 rusak | kegagalan tulis riwayat membatalkan seluruh transisi (tahap tetap 7, tanpa baris/berkas sisa) | `PenyampaianPenutupanTest.php` | |
| AC-D07.8 | P | Kasus "Berdampak keuangan?" = Tidak: selesaikan Tahap 7 | kasus dengan isian "Berdampak keuangan?" = Tidak melewati Tahap 8 (K-58 butir E) | `PenyampaianPenutupanTest.php` | |
| AC-D07.9 | P | Tanggal efektif 20 dan 21 (P09 = 20); periksa periode seharusnya Tahap 8 | periode seharusnya: efektif tanggal 20 → bulan sama, tanggal 21 → bulan berikutnya (P09 = 20) | `PenyampaianPenutupanTest.php` | |
| AC-D07.10 | Ops | Jalankan `php spark disiplin:harian` dua kali pada tanggal akhir blokir | job membuka blokir tepat pada `akhir` dan tidak mengirim N11 dua kali | `MenuPegawaiKoreksiTest.php` | |
| AC-D07.11 | P | Koreksi FD-21 hasil `batal` sampai selesai | koreksi `batal` membuka semua blokir dan menandai kasus dibatalkan | `MenuPegawaiKoreksiTest.php` | |
| AC-D07.12 | G | Pegawai A membuka `GET saya/keputusan/{id}` milik pegawai B | `saya/keputusan` akun lain → 404, dan DTO tidak memuat kunci pelapor/uraian (test bentuk JSON) | `MenuPegawaiKoreksiTest.php` | |
| AC-D07.13 | P, G, K | Jalankan alur sampai efektif/selesai; periksa kotak Notifikasi tiap peran | N06, N08, N09, N10, N11, N12 terkirim ke penerima yang benar sesudah commit dan payload tanpa isi kasus (BPD-8) | `MenuPegawaiKoreksiTest.php`, `PenyampaianPenutupanTest.php` | |
| AC-D07.14 | K | Biro Keuangan membuka Detail Kasus: hanya D5.1/D8.1/D8.2 dapat diunduh | Biro Keuangan hanya mengunduh D5.1/D8.1/D8.2 | sebagian: `PenyampaianPenutupanTest::testKeuanganMelihatKasusBerdampakKeuanganSesudahTahap6` (D5.1); D8.1/D8.2 diuji manual | |
| AC-D07.15 | P | Tahap 5 Tidak terbukti → selesaikan Tahap 6; periksa tab Riwayat | (K-43) kasus dengan hasil Tahap 5 `tidak_terbukti` tetap melalui Tahap 6 (penyampaian + pemulihan nama baik), lalu langsung ke **Tahap 9 Penutupan**: Tahap 7 dan 8 dilewati (tanpa log tahap, tanpa blokir, tanpa riwayat hukdis, tanpa N10); test memeriksa urutan log tahap 5 → 6 → 9 | `PenyampaianPenutupanTest.php` | |
| AC-D07.16 | P | Tetapkan tanggal efektif berbeda dari hitungan, tanpa lalu dengan alasan | (K-58 butir F, DBV-513) tanggal efektif yang ditetapkan berbeda dari hitungan tanpa alasan → `kurang.isian` `alasan_tgl_efektif`; dengan alasan → tersimpan, peringatan tampil, audit memuat nilai hitungan dan nilai yang ditetapkan; `tgl_akhir`, blokir, riwayat (TMT), dan periode seharusnya mengikuti tanggal yang ditetapkan | `PenyampaianPenutupanTest::testCr411TanggalEfektifDitetapkanPicBerbedaDariHitunganDenganAlasan`; `SkemaAlasanTanggalEfektifTest` | |
| AC-D07.17 | P | Tahap 8: periode realisasi sebelum bulan efektif, tanpa lalu dengan alasan; buka Tahap 9 | (K-58 butir H) periode realisasi sebelum bulan efektif tanpa alasan → `kurang.isian`; dengan alasan → tersimpan dengan peringatan; Tahap 9 menandai baris keuangan "Periksa" | `PenyampaianPenutupanTest::testCr411SelisihPeriode` | |
| AC-D07.18 | P | Isi tanggal diterima < penyampaian, putusan < pengajuan; lalu tanggal besok | (K-58 butir I) setiap urutan tanggal yang terbalik (mis. diterima < penyampaian) tersimpan dengan peringatan "pastikan sesuai dokumen"; tanggal di masa depan tetap 422 | `PenyampaianPenutupanTest::testCr409UpayaLewatBatasDanUrutanTanggalPeringatan` | |
| AC-D07.19 | Ops, K | Kasus berdampak keuangan tanpa blokir yang `tgl_akhir`-nya hari ini; jalankan job dua kali | (K-58 butir C) N11 untuk kasus berdampak keuangan juga terkirim ke petugas Biro Keuangan aktif saat masa hukuman berakhir (`tgl_akhir` tercapai), terlepas dari ada/tidaknya blokir, sekali per kasus dan aman dijalankan ulang (asumsi 8 CR-410 diubah Sahisnu, CR-411). | `MenuPegawaiKoreksiTest::testCr411N11BiroKeuanganSaatMasaBerakhirTanpaBlokirSekaliPerKasus` | |

### D-08 — Penyampaian–Penutupan FE (MAKE-509)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D08.1 | G | Keputusan Saya sesudah batas upaya lewat | kartu hak upaya setelah batas lewat tetap menyediakan "Catat pengajuan" dengan peringatan "pemutus dapat menetapkan tidak dapat diterima" (K-58 butir G; semula tidak tampil) | `MenuPegawai.spec.ts` | |
| AC-D08.2 | G | Catat Pengajuan tanpa salah satu berkas atau tanpa centang pernyataan | form catat pengajuan mewajibkan dua berkas + pernyataan | `MenuPegawai.spec.ts` | |
| AC-D08.3 | P | Tahap 8: pilih bulan realisasi sebelum bulan efektif | isian bulan memakai `UiMonthPicker`; periode sebelum bulan efektif menampilkan peringatan dan isian alasan wajib (K-58 butir H; semula ditolak) | `PenyampaianPenutupanPanel.spec.ts` | |
| AC-D08.4 | K | Biro Keuangan membuka Detail Kasus | tampilan Biro Keuangan tanpa tab Pihak/Riwayat. | `DetailKasusView.spec.ts` | |
| AC-D08.5 | G | Buka Beranda Disiplin; periksa respons `GET saya/beranda` | Beranda tidak memuat nomor kasus, nama, unit, atau rincian keputusan selain jumlah milik sendiri (test bentuk JSON `saya/beranda`) | `MenuPegawai.spec.ts`, `MenuPegawaiKoreksiTest.php` | |
| AC-D08.6 | G | Beranda Disiplin dengan statistik tahun berjalan < 5 | statistik 0–4 tampil "<5" | `MenuPegawaiKoreksiTest.php` | |
| AC-D08.7 | G | Beranda Disiplin dengan `disiplin.wbsUrl` kosong dan terisi | `wbs_url` kosong → tombol disabled + tooltip; terisi → tautan tab baru | `MenuPegawai.spec.ts`, `MenuPegawaiKoreksiTest.php` | |
| AC-D08.8 | G | Periksa urutan menu pegawai | urutan menu pegawai sesuai [P `MENU`] v31 (Beranda pertama). | `MenuPegawai.spec.ts` | |

### D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D09.1 | G, K, P | Buka Dashboard Disiplin sebagai pegawai, Biro Keuangan, dan PIC | (diubah v1.10, K-51) akun G **dan K** menerima `"<5"` untuk angka 0–4 dan angka asli ≥ 5, hanya pada DTO anonim terbatas; **hanya P** menerima angka asli dan bagian operasional (test bentuk JSON per peran) | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.2 | P | Periksa respons dashboard: tanpa kunci keadilan/konsistensi | dashboard tidak memuat kunci keadilan/konsistensi | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.3 | P | Laporan Semester: kasus registrasi Juni vs keputusan Juli | laporan semester memisah periode (kasus di luar semester tidak dihitung, aturan tanggal per indikator: kasus = tanggal registrasi, keputusan = tanggal penetapan, eksekusi = tanggal efektif [P catatan `vPublik`]) | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.4 | P | Unduh XLSX laporan dengan uraian berawalan "=" pada data uji | xlsx tanpa injeksi formula (`EksporTabel::aman`) | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.5 | P | Validasi promosi: pegawai dengan blokir promosi aktif dan yang berakhir kemarin | validasi: pegawai dengan blokir promosi aktif → tidak dapat diproses; blokir berakhir kemarin → dapat diproses | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.6 | A, P | Buka Jejak Audit sebagai PIC (ditolak) dan Super Admin | Jejak Audit menolak role selain 1 dan hanya menampilkan entitas `dis_%` | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.7 | P, A | Unduh laporan; cari entri di Jejak Audit | unduhan laporan tercatat di audit | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.8 | P, G | Saringan semester untuk kasus 30 Juni dan 1 Juli; pegawai kirim `periode=semua` | saringan periode: kasus registrasi 30 Juni masuk Semester I, 1 Juli masuk Semester II (WIB); `periode=semua` dari G/K → 422 | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.9 | P, G | Saringan Unit Eselon I sebagai PIC; pegawai kirim `unit` | saringan `unit` hanya untuk P (G/K mengirim `unit` → 422, bukan diabaikan; K-54 butir 9) dan menghitung menurut `id_unit` snapshot | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.10 | P | Dashboard: kasus pola 0 dan kasus Tahap 2 tanpa Tahap 3 | pola 0 dihitung sebagai "Di luar Tabel 1" dan uraiannya tercantum; kasus Tahap 2 tanpa Tahap 3 memakai perkiraan pola | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.11 | P | Dashboard: tren 6 bulan | tren 6 bulan: masuk per bulan registrasi, diputus per bulan tanggal keputusan | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.12 | P | Dashboard: hasil upaya 4 kategori termasuk Tidak dapat diterima | hasil upaya sesuai pemetaan empat kategori (`tidak_diterima` → "Tidak dapat diterima", bukan Menguatkan) | `IrisanEmpatDisiplinTest.php` | |
| AC-D09.13 | K, P | Kasus Berdampak Keuangan sebagai Biro Keuangan; PIC membuka `GET disiplin/keuangan` | `keuangan`: status dan 4 KPI sesuai aturan di atas (termasuk batas akhir periode = bulan berjalan → berjalan), hanya K (P/G → 403/404), tanpa kunci pelapor/uraian. | `IrisanEmpatDisiplinTest.php` | |

### D-10 — Dashboard, laporan, pengaturan FE (MAKE-511)

| AC | Peran | Langkah uji manual | Harapan (PRD §7) | Test otomatis | Hasil |
|---|---|---|---|---|---|
| AC-D10.1 | A | Pengaturan: buka menu ⋮ tiap tabel; periksa urutan item | urutan ⋮ sesuai AGENTS.md §1 | `PengaturanDisiplin.spec.ts` | |
| AC-D10.2 | A | Pengaturan › Parameter: label P05/P08 | label kebijakan internal pada P05/P08 | `PengaturanDisiplin.spec.ts` | |
| AC-D10.3 | G, P | Dashboard: teks angka batang sama dengan angka tampil ("<5") | grafik/bar memakai teks angka yang sama dengan `"<5"` | `IrisanEmpat.spec.ts` | |
| AC-D10.4 | A | Pengaturan › Petugas › Tambah: cari nama/NIP, pilih kartu pegawai | Tambah petugas tidak memakai input NIP polos. | `PengaturanDisiplin.spec.ts` | |
| AC-D10.5 | G, K | Dashboard anonim: tanpa saringan unit, tombol unduh, kartu operasional | G/K tidak melihat saringan unit, tombol unduh, maupun kartu operasional | `IrisanEmpat.spec.ts` | |
| AC-D10.6 | K | Urutan menu Biro Keuangan | urutan menu Biro Keuangan sesuai [P `MENU`] v31 (Kasus Berdampak Keuangan pertama) | `DisiplinShellNav.spec.ts`, `MenuPegawai.spec.ts`, `disiplinDasar.spec.ts` | |
| AC-D10.7 | P | Dashboard: arahkan fokus keyboard ke label pola panjang | label pola panjang terbaca lewat tooltip dan `aria-label`, bukan atribut `title`. | `IrisanEmpat.spec.ts` | |

## 2. Alur ujung-ke-ujung per peran

| # | Peran | Skenario | Harapan | Hasil |
|---|---|---|---|---|
| E1 | P | Registrasi Temuan terlapor PNS (pelapor pegawai) → Tahap 2 Dilanjutkan (kewenangan Tim, D2.1, D2.2, benturan Tidak ada) → Tahap 3 BAP + ketentuan dari saran → Tahap 4 pejabat non-PPK → Tahap 5 Terbukti, hukuman sedang potongan tunkin, Berdampak keuangan Ya → Tahap 6 berita acara + diterima | Setiap tahap: daftar "Lengkapi" sesuai `kurang`, ConfirmDialog sebelum selesai, log tahap bertambah, tenggat tampil "tgl · sisa n HK" | |
| E2 | G | (lanjutan E1) Terlapor membuka Beranda Disiplin → Keputusan Saya → unduh D5.1/D6.1 → Catat pengajuan keberatan dalam batas (D6.2 + D6.5 + pernyataan) | N06 diterima; kartu hak upaya + sisa HK; N08 ke PIC; tenggat kasus "Menunggu putusan" | |
| E3 | P | (lanjutan) Catat putusan Memperkuat → Tetapkan tanggal efektif (sesuai hitungan) → Tahap 7 → Tahap 8 → Tahap 9 | N09, N10 (terlapor + Biro Keuangan); riwayat hukdis 1 baris + lampiran D5.1; blokir tercatat; periode seharusnya mengikuti P09; nomor arsip `ARS-DIS-…` | |
| E4 | K | Biro Keuangan membuka Kasus Berdampak Keuangan → kasus E1 → unduh D5.1 → (sesudah Tahap 8) D8.1/D8.2 | Status "Potongan berjalan"; KPI sesuai; tanpa data pelapor/uraian/pelanggaran; tanpa tab Pihak/Riwayat | |
| E5 | Ops, G, K | Set tanggal akhir blokir kasus E1 = hari ini (data uji) → `php spark disiplin:harian --dry-run` → run nyata → run nyata lagi | Dry-run tanpa tulis; run nyata membuka blokir + N11 terlapor/PIC/Biro Keuangan sekali; run ulang tanpa N11 ganda; keluaran tanpa NIP | |
| E6 | P | Kasus terlapor PPPK → Tahap 5 Tidak terbukti + itikad buruk (pelapor bernama) → Tahap 6 | Tahap 7–8 dilewati, langsung Tahap 9 jalur pemulihan; N12 terlapor | |
| E7 | P | Kasus selesai (E3) → Mulai koreksi FD-21 hasil `ubah` → Batalkan koreksi (sebelum DK.1) → Mulai lagi → unggah DK.1 (bernomor/bertanggal, ≤ 5 MB) → selesaikan | Batal mengembalikan keadaan semula; selesai: hukuman pengganti, blokir dihitung ulang, riwayat memakai SK + lampiran DK.1, nilai lama di audit, N12 | |
| E8 | G, P | Pegawai mengajukan Koreksi Data (dengan bukti) → PIC menolak tanpa alasan (ditolak) lalu dengan alasan; pengajuan kedua → Selesai | N03 ke PIC; N12 ke pemohon dengan alasan; tercatat di audit | |
| E9 | P | Validasi Promosi/Mutasi untuk pegawai E1 (blokir promosi aktif) dan Penugasan berisiko untuk pegawai berhukuman berjalan → Catat hasil | Promosi/mutasi "Tidak dapat diproses" + pemberitahuan SK E.2.f; penugasan berisiko "Dapat diproses dengan catatan", alasan tersimpan diawali "Peringatan: " | |
| E10 | A | Pengaturan (5 tab) ubah parameter/jenis/matriks/petugas → Jejak Audit dengan saringan | ⋮ sesuai AGENTS §1; ConfirmDialog; perubahan muncul di Jejak Audit (hanya entitas `dis_*`, identitas pelapor disamarkan) | |
| E11 | G, K, P | Dashboard Disiplin per peran; Unduh Laporan anonim (P) XLSX/PDF; Laporan Semester (P) | G/K anonim "<5", "—" untuk persen/median < 5; P angka asli + saringan unit; unduhan tercatat audit | |

## 3. Prinsip FD-35 — peringatan, bukan penolakan (K-58)

"Aplikasi mencatat kenyataan sesuai dokumen yang diunggah, bukan menilai keabsahannya. Aturan peraturan ditampilkan sebagai
PERINGATAN yang tidak menghalangi. Penolakan (422) hanya untuk kelengkapan, format, konsistensi data, tanggal kejadian di masa depan,
atau batas teknis." Peringatan tampil di ringkasan di atas tombol selesaikan (atau di isiannya sendiri), tidak menonaktifkan tombol,
dan teks peringatan yang masih aktif saat tahap diselesaikan tercatat di log tahap (tab Riwayat, Jejak Audit "Penyelesaian tahap").

### 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan)

| # | Butir | Langkah | Teks/perilaku yang diharapkan | Test otomatis | Hasil |
|---|---|---|---|---|---|
| W1 | D — Plt/Plh + sedang/berat | Tahap 5 Terbukti, hukuman berat, Menandatangani sebagai Plt | "Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan." di isian; selesai tetap bisa | `PemeriksaanKeputusanTest::testAcD0511PltPlhSedangBeratPeringatanTidakMenahan` | |
| W2 | F — tanggal efektif beda hitungan | Tetapkan tanggal efektif ≠ hitungan | Alasan wajib (tanpa alasan → `kurang`); dengan alasan tersimpan + peringatan; audit memuat hitungan & ditetapkan | `PenyampaianPenutupanTest::testCr411TanggalEfektifDitetapkanPicBerbedaDariHitunganDenganAlasan` | |
| W3 | G — upaya lewat batas P07 (PIC & terlapor); jenis tanpa hak upaya (PIC) | Catat pengajuan bertanggal sesudah batas | Tersimpan + "pemutus dapat menetapkan tidak dapat diterima" | `PenyampaianPenutupanTest::testCr409UpayaLewatBatasDanUrutanTanggalPeringatan`; `MenuPegawai.spec.ts` | |
| W4 | H — periode realisasi sebelum bulan efektif | Tahap 8 bulan realisasi < bulan efektif | "Alasan selisih periode" wajib; tersimpan + peringatan; Tahap 9 baris keuangan "Periksa" | `PenyampaianPenutupanTest::testCr411SelisihPeriode` | |
| W5 | I — urutan tanggal terbalik | diterima < penyampaian; putusan < pengajuan; berlaku < diterima | "…; pastikan sesuai dokumen." | `PenyampaianPenutupanTest::testCr409UpayaLewatBatasDanUrutanTanggalPeringatan` | |
| W6 | J — penandatangan definitif | Menandatangani sebagai "Pejabat definitif lain" | Tersimpan, tanpa peringatan SE BKN | `PemeriksaanKeputusanTest::testAcD0511PltPlhSedangBeratPeringatanTidakMenahan` | |
| W7 | K — terlapor tidak aktif (status 2) | Registrasi terlapor PNS berstatus 2 | Tampil di pencarian dengan lencana "Tidak aktif di SIMPEG"; Tahap 1 peringatan "Pegawai ini berstatus tidak aktif di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin." | `PencarianPegawaiDisiplinTest::testCr412TerlaporTidakAktifTampilDenganPenandaDanPeringatan` | |
| W8 | Penyisiran 1 — "tidak ada upaya" sebelum batas | Fase masa, jenis berhak upaya, tandai tanpa upaya sebelum batas | Peringatan "masa pengajuan belum berakhir … koreksi/pemulihan (FD-21)" | `PenyampaianPenutupanTest::testAcD071EfektifPppkHariKerjaKe10DanTanpaUpayaDenganPeringatanUntukJenisBerupaya` | |
| W9 | Penyisiran 2 — tetapkan efektif sebelum batas | Tetapkan tanggal efektif sebelum batas upaya lewat | Peringatan yang sama dengan W8 | `PenyampaianPenutupanTest::testAcD071Dan072Dan073TanggalEfektifBatasUpayaDanMasaUpaya` | |
| W10 | Penyisiran 4 — D2.2 selain K04 di Tahap 3 | Ganti D2.2 dengan alasan K02 | Tersimpan + peringatan; sesudah Tahap 3 tetap terkunci | `PemeriksaanKeputusanTest::testSuratTugasDiTahap3SelainK04Peringatan` | |
| W11 | Susulan CR-408 — penugasan berisiko | Validasi penugasan berisiko: hukuman berjalan tanpa blokir promosi; pemberhentian belum final | "Dapat diproses dengan catatan"; pemberhentian belum final ikut (PP 79/2021 Ps 28) | `IrisanEmpatDisiplinTest::testPenugasanBerisikoPeringatanUntukSetiapHukumanYangMasanyaBerjalan`, `…PemberhentianBelumFinal` | |

### 3b. TETAP DITOLAK (422/409)

| # | Aturan | Langkah | Harapan | Test otomatis | Hasil |
|---|---|---|---|---|---|
| R1 | Riwayat hukdis gagal ditulis di Tahap 7 | Jenis belum dipetakan / validasi riwayat gagal | 422 `isian_tidak_konsisten` / `riwayat_gagal`; tahap tetap 7, tanpa sisa | `PenyampaianPenutupanTest::testAcD076Dan077RiwayatHukdisAtomikLaluTahap8Dan9` | |
| R2 | Batas berkas D5.1/DK.1 untuk lampiran riwayat (5 MB; jpg/jpeg/png/gif/pdf) | Unggah D5.1/DK.1 6 MB atau `.docx` | 422 saat unggah dan saat selesaikan | `PenyampaianPenutupanTest::testCr266cD51WajibMemenuhiBatasLampiranRiwayat`; `MenuPegawaiKoreksiTest::testDk1DiLuarBatasLampiranRiwayatDitolakSaatUnggahDanSaatSelesai` | |
| R3 | Kunci jenis hukuman yang sudah dipakai (K-5) | Ubah nama/masa/persen jenis terpakai | 422 `jenis_terkunci` | `PengaturanDisiplinTest::testJenisHukumanTambahUbahDanKunci` | |
| R4 | Daftar periksa Tahap 9 | Selesaikan Tahap 9 tanpa centang butir wajib | 422 `tahap_belum_lengkap` | `PenyampaianPenutupanTest::testAcD076Dan077RiwayatHukdisAtomikLaluTahap8Dan9` | |
| R5 | DK.1 wajib untuk koreksi | Selesaikan koreksi tanpa DK.1 | 422 `tahap_belum_lengkap` | `MenuPegawaiKoreksiTest::testMulaiDanBatalkanKoreksiSebelumDk1` | |
| R6 | Pelapor = terlapor | Registrasi dengan pelapor pegawai = terlapor | 422 | `KasusDisiplinTest::testAcD031RegistrasiTanpaIsianWajib422PerKolom` | |
| R7 | Tanggal kejadian di masa depan | Isi tanggal penyampaian/diterima/pengajuan/putusan besok | 422 "Tanggal tidak boleh melewati hari ini." | sebagian: `KasusDisiplinTest::testAcD031RegistrasiTanpaIsianWajib422PerKolom` (tanggal diterima), `MenuPegawai.spec.ts` (tampilan galat); Tahap 6 manual | |
| R8 | Terlapor + jenis tanpa hak upaya (penyisiran 3) | Terlapor mencatat upaya atas teguran | 422 `upaya_tidak_tersedia` | `MenuPegawaiKoreksiTest::testTerlaporDitolakAjukanUpayaAtasJenisTanpaHakUpaya` (CR-413) | |
| R9 | Pejabat di luar matriks aktif (penyisiran 5) | Tahap 4 pejabat nonaktif | 422 | `PemeriksaanKeputusanTest::testAcD055PejabatDiLuarMatriksAktif422` | |
| R10 | Jenis hukuman tidak sesuai PNS/PPPK (penyisiran 6) | Terlapor PNS + jenis PPPK | 422 | `PemeriksaanKeputusanTest::testAcD056JenisHukumanPppkUntukTerlaporPns422` | |
| R11 | Terlapor bukan PNS/PPPK atau sudah dihapus (status 10) | Registrasi terlapor PTT / status 10 | 422 | `KasusDisiplinTest::testAcD032TerlaporBukanPnsPppkAtauDihapusDitolak` | |
| R12 | Upaya kedua pada kasus yang sama | Catat upaya lagi | 409 `upaya_sudah_dicatat` | `MenuPegawaiKoreksiTest::testPengajuanUpayaOlehTerlaporDanN08` | |

## 4. Non-fungsional

| # | Aspek | Langkah | Harapan | Hasil |
|---|---|---|---|---|
| N1 | Kerahasiaan | Periksa respons JSON `saya/*`, dashboard anonim, `keuangan`, detail kasus K | Tanpa identitas pelapor, uraian, pelanggaran (K); angka 0–4 "<5" untuk G/K | |
| N2 | Notifikasi tanpa isi kasus (BPD-8) | Baca N03..N12 di kotak notifikasi dan push | Tanpa uraian/nama pelapor; N10 memuat dasar, tanggal, layanan diblokir, mekanisme koreksi (SK E.2.f) | |
| N3 | Aksesibilitas | Operasikan Registrasi, panel tahap, Pengaturan dengan keyboard saja; pembaca layar pada tombol ikon dan ⋮ | Fokus terlihat; `aria-label` "<Aksi> <nama baris>"; tanpa atribut `title` sebagai tooltip | |
| N4 | Layar sempit (< 1024 px) | Daftar Kasus, Kasus Berdampak Keuangan, Detail Kasus, Keputusan Saya pada 820 px | Tabel punya area gulir sendiri, header sticky, navbar tetap terlihat (AGENTS §3.4) | |
| N5 | Komponen custom | Telusuri seluruh layar | Tidak ada `<select>`/date picker/dialog bawaan peramban | |
| N6 | Zona waktu | Kasus dibuat 23:30 WIB tanggal 30 Juni | Masuk Semester I; tanggal tampil WIB | |
| N7 | Job harian | Jalankan dua `disiplin:harian` bersamaan | Run kedua keluar ≠ 0 (kunci `GET_LOCK` sibuk), tanpa tulis ganda | |
