# Hasil QA Lapis 1 ulang pada commit sinkron `f54125da` (MAKE-513)

| Butir | Isi |
|---|---|
| Commit | `f54125da` = merge `origin/main` `b9888cca` + perbaikan integrasi (branch `fitur/disiplin-make-513`); test R8 ditambahkan di `14fe903f` |
| CI | run 52470670226 @`f54125da` (PHPStan + CS-Fixer, frontend, PHPUnit 4 shard × MySQL 8.0/MariaDB 10.4); run 52471805987 @`14fe903f` |
| Metode | Status tiap butir checklist `docs/disiplin/Checklist_QA_Disiplin.md` diturunkan dari test otomatis yang dirujuk dan lolos di CI pada commit itu (rujukan diperiksa ada di kode). **Uji manual belum dilakukan**: lingkungan pengerjaan ini tidak punya DB/aplikasi berjalan untuk uji manual; butir "perlu uji manual" wajib dijalankan penguji QA Lapis 1 |
| Rencana uji manual | Butir "perlu uji manual" diuji Sahisnu di app demo lokal (data sintetis, tanpa tunnel) pada `fitur/disiplin` sebelum PR #49 digabung; panduan `docs/disiplin/Panduan_Uji_Lokal_Disiplin.md` (MAKE-518); temuan lewat CR |
| Ringkasan | 115 tertutup otomatis penuh; 3 sebagian otomatis + uji manual; 27 perlu uji manual; 0 rujukan test tidak ditemukan |

| Bagian | Butir | Test otomatis (checklist) | Status |
|---|---|---|---|
| 0. Prasyarat lingkungan uji | 0.1 | — | perlu uji manual oleh penguji |
| 0. Prasyarat lingkungan uji | 0.2 | — | perlu uji manual oleh penguji |
| 0. Prasyarat lingkungan uji | 0.3 | — | perlu uji manual oleh penguji |
| 0. Prasyarat lingkungan uji | 0.4 | — | perlu uji manual oleh penguji |
| 0. Prasyarat lingkungan uji | 0.5 | — | perlu uji manual oleh penguji |
| 0. Prasyarat lingkungan uji | 0.6 | — | perlu uji manual oleh penguji |
| 0. Prasyarat lingkungan uji | 0.7 | — | perlu uji manual oleh penguji |
| D-01 — Skema (DBV-501..513) | AC-D01.1 | `SkemaDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-01 — Skema (DBV-501..513) | AC-D01.2 | `SkemaDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-01 — Skema (DBV-501..513) | AC-D01.3 | tinjauan kode (dokumen DBV-501 §1) | perlu uji manual oleh penguji |
| D-01 — Skema (DBV-501..513) | AC-D01.4 | tinjauan dokumen `backend/docs/db-review/DBV-5xx` | perlu uji manual oleh penguji |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.1 | `PengaturanDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.2 | `PengaturanDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.3 | `FondasiDisiplinTest.php`, `PengaturanDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.4 | `PengaturanDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.5 | `PengaturanDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.6 | sebagian: `PengaturanDisiplinTest::testPenomoranUrutPerJenisDanTahun` (urut); keserentakan diuji manual | ◐ sebagian otomatis (lolos CI run 52470670226 @`f54125da`); sisanya perlu uji manual |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.7 | `DokumenKasusTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.8 | `DokumenKasusTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.9 | `PengaturanDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-02 — Fondasi BE (MAKE-503) | AC-D02.10 | `PengaturanDisiplinTest.php`; backend/tests/feature/KontrakMatriksRoleTest.php | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.1 | `KasusDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.2 | `KasusDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.3 | `KasusDisiplinTest::testAcD033NomorKasusTerbentukDiTahap1DenganSnapshotDanPeringatan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.4 | `KasusDisiplinTest::testAcD034SelesaikanTahap1TanpaDokumenWajib` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.5 | `KasusDisiplinTest::testAcD035KonsistensiTahap2YangSalahDitolak` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.6 | `KasusDisiplinTest::testAcD036DokumenWajibMengikutiHasil` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.7 | `KasusDisiplinTest::testAcD037HasilSelainLanjutMenjadiTidakDilanjutkanDenganNomorArsip` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.8 | `KasusDisiplinTest::testAcD038BukaKembali` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.9 | `KasusDisiplinTest::testAcD039SelesaikanDenganTahapBerbeda409` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.10 | `KasusDisiplinTest::testAcD0310BiroKeuanganTidakMelihatTahap1Sampai5DanDtoTerbatas` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.11 | `KasusDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-03 — Registrasi & Verifikasi BE (MAKE-504) | AC-D03.12 | `KasusDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-04 — Registrasi & Verifikasi FE (MAKE-505) | AC-D04.1 | `DisiplinShellNav.spec.ts`, `disiplinDasar.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-04 — Registrasi & Verifikasi FE (MAKE-505) | AC-D04.2 | `DetailKasusView.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-04 — Registrasi & Verifikasi FE (MAKE-505) | AC-D04.3 | `UnggahDokumenDialog.spec.ts`, `disiplinDasar.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-04 — Registrasi & Verifikasi FE (MAKE-505) | AC-D04.4 | `DaftarKasus.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-04 — Registrasi & Verifikasi FE (MAKE-505) | AC-D04.5 | `DaftarKasus.spec.ts`, `DetailKasusView.spec.ts`, `RegistrasiView.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-04 — Registrasi & Verifikasi FE (MAKE-505) | AC-D04.6 | `DetailKasusView.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-04 — Registrasi & Verifikasi FE (MAKE-505) | AC-D04.7 | `disiplinDasar.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-04 — Registrasi & Verifikasi FE (MAKE-505) | AC-D04.8 | `DaftarKasus.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.1 | `PemeriksaanKeputusanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.2 | `PemeriksaanKeputusanTest::testAcD052SaranKetentuanPnsDanPppkBerbeda` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.3 | `PemeriksaanKeputusanTest::testAcD053TanpaPemeriksaanTidakMewajibkanD33` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.4 | `PemeriksaanKeputusanTest::testAcD054Tahap4DapatDiselesaikanTanpaD41DanTanpaCatatan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.5 | `PemeriksaanKeputusanPanel.spec.ts`; `PemeriksaanKeputusanTest::testAcD055PejabatDiLuarMatriksAktif422` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.6 | `PemeriksaanKeputusanTest::testAcD056JenisHukumanPppkUntukTerlaporPns422` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.7 | `PemeriksaanKeputusanTest::testAcD057SnapshotTidakBerubahWalauMasterJenisDiubah` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.8 | `PemeriksaanKeputusanTest::testAcD058TenggatTahap5DihitungDariP02` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.9 | `PemeriksaanKeputusanTest::testAcD059ItikadBurukTahap5HanyaTidakTerbuktiDenganPelaporTeridentifikasi` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.10 | `PemeriksaanKeputusanPanel.spec.ts`, `PemeriksaanKeputusanTest.php`; `PemeriksaanKeputusanTest::testSuratTugasDiTahap3SelainK04Peringatan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.11 | `PemeriksaanKeputusanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.12 | `PemeriksaanKeputusanTest::testCr410BerdampakKeuanganPerKasusTahap5`; `PenyampaianPenutupanTest::testAcD075MemperinganDenganPenggantiDanAcD078TanpaDampakKeuanganMelewatiTahap8` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-05 — Pemeriksaan–Keputusan BE (MAKE-506) | AC-D05.13 | `PemeriksaanKeputusanTest::testAcD0511PltPlhSedangBeratPeringatanTidakMenahan`; `SkemaPenandatanganDefinitifTest` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-06 — Pemeriksaan–Keputusan FE (MAKE-507) | AC-D06.1 | `PemeriksaanKeputusanPanel.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-06 — Pemeriksaan–Keputusan FE (MAKE-507) | AC-D06.2 | `PemeriksaanKeputusanPanel.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-06 — Pemeriksaan–Keputusan FE (MAKE-507) | AC-D06.3 | `PemeriksaanKeputusanPanel.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.1 | `PenyampaianPenutupanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.2 | `PenyampaianPenutupanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.3 | `PenyampaianPenutupanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.4 | `PenyampaianPenutupanTest::testAcD074PutusanMembatalkanKeTahap9TanpaBlokirDanRiwayat` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.5 | `PenyampaianPenutupanTest::testAcD075MemperinganDenganPenggantiDanAcD078TanpaDampakKeuanganMelewatiTahap8` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.6 | `PenyampaianPenutupanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.7 | `PenyampaianPenutupanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.8 | `PenyampaianPenutupanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.9 | `PenyampaianPenutupanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.10 | `MenuPegawaiKoreksiTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.11 | `MenuPegawaiKoreksiTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.12 | `MenuPegawaiKoreksiTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.13 | `MenuPegawaiKoreksiTest.php`, `PenyampaianPenutupanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.14 | sebagian: `PenyampaianPenutupanTest::testKeuanganMelihatKasusBerdampakKeuanganSesudahTahap6` (D5.1); D8.1/D8.2 diuji manual | ◐ sebagian otomatis (lolos CI run 52470670226 @`f54125da`); sisanya perlu uji manual |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.15 | `PenyampaianPenutupanTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.16 | `PenyampaianPenutupanTest::testCr411TanggalEfektifDitetapkanPicBerbedaDariHitunganDenganAlasan`; `SkemaAlasanTanggalEfektifTest` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.17 | `PenyampaianPenutupanTest::testCr411SelisihPeriode` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.18 | `PenyampaianPenutupanTest::testCr409UpayaLewatBatasDanUrutanTanggalPeringatan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-07 — Penyampaian–Penutupan BE (MAKE-508, MAKE-516) | AC-D07.19 | `MenuPegawaiKoreksiTest::testCr411N11BiroKeuanganSaatMasaBerakhirTanpaBlokirSekaliPerKasus` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-08 — Penyampaian–Penutupan FE (MAKE-509) | AC-D08.1 | `MenuPegawai.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-08 — Penyampaian–Penutupan FE (MAKE-509) | AC-D08.2 | `MenuPegawai.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-08 — Penyampaian–Penutupan FE (MAKE-509) | AC-D08.3 | `PenyampaianPenutupanPanel.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-08 — Penyampaian–Penutupan FE (MAKE-509) | AC-D08.4 | `DetailKasusView.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-08 — Penyampaian–Penutupan FE (MAKE-509) | AC-D08.5 | `MenuPegawai.spec.ts`, `MenuPegawaiKoreksiTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-08 — Penyampaian–Penutupan FE (MAKE-509) | AC-D08.6 | `MenuPegawaiKoreksiTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-08 — Penyampaian–Penutupan FE (MAKE-509) | AC-D08.7 | `MenuPegawai.spec.ts`, `MenuPegawaiKoreksiTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-08 — Penyampaian–Penutupan FE (MAKE-509) | AC-D08.8 | `MenuPegawai.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.1 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.2 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.3 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.4 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.5 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.6 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.7 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.8 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.9 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.10 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.11 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.12 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-09 — Dashboard, laporan, validasi, notifikasi, audit BE (MAKE-510) | AC-D09.13 | `IrisanEmpatDisiplinTest.php` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-10 — Dashboard, laporan, pengaturan FE (MAKE-511) | AC-D10.1 | `PengaturanDisiplin.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-10 — Dashboard, laporan, pengaturan FE (MAKE-511) | AC-D10.2 | `PengaturanDisiplin.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-10 — Dashboard, laporan, pengaturan FE (MAKE-511) | AC-D10.3 | `IrisanEmpat.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-10 — Dashboard, laporan, pengaturan FE (MAKE-511) | AC-D10.4 | `PengaturanDisiplin.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-10 — Dashboard, laporan, pengaturan FE (MAKE-511) | AC-D10.5 | `IrisanEmpat.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-10 — Dashboard, laporan, pengaturan FE (MAKE-511) | AC-D10.6 | `DisiplinShellNav.spec.ts`, `MenuPegawai.spec.ts`, `disiplinDasar.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| D-10 — Dashboard, laporan, pengaturan FE (MAKE-511) | AC-D10.7 | `IrisanEmpat.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 2. Alur ujung-ke-ujung per peran | E1 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E2 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E3 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E4 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E5 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E6 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E7 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E8 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E9 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E10 | — | perlu uji manual oleh penguji |
| 2. Alur ujung-ke-ujung per peran | E11 | — | perlu uji manual oleh penguji |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W1 | `PemeriksaanKeputusanTest::testAcD0511PltPlhSedangBeratPeringatanTidakMenahan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W2 | `PenyampaianPenutupanTest::testCr411TanggalEfektifDitetapkanPicBerbedaDariHitunganDenganAlasan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W3 | `PenyampaianPenutupanTest::testCr409UpayaLewatBatasDanUrutanTanggalPeringatan`; `MenuPegawai.spec.ts` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W4 | `PenyampaianPenutupanTest::testCr411SelisihPeriode` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W5 | `PenyampaianPenutupanTest::testCr409UpayaLewatBatasDanUrutanTanggalPeringatan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W6 | `PemeriksaanKeputusanTest::testAcD0511PltPlhSedangBeratPeringatanTidakMenahan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W7 | `PencarianPegawaiDisiplinTest::testCr412TerlaporTidakAktifTampilDenganPenandaDanPeringatan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W8 | `PenyampaianPenutupanTest::testAcD071EfektifPppkHariKerjaKe10DanTanpaUpayaDenganPeringatanUntukJenisBerupaya` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W9 | `PenyampaianPenutupanTest::testAcD071Dan072Dan073TanggalEfektifBatasUpayaDanMasaUpaya` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W10 | `PemeriksaanKeputusanTest::testSuratTugasDiTahap3SelainK04Peringatan` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3a. Harus menjadi PERINGATAN (tahap tetap dapat diselesaikan) | W11 | `IrisanEmpatDisiplinTest::testPenugasanBerisikoPeringatanUntukSetiapHukumanYangMasanyaBerjalan`, `…PemberhentianBelumFinal` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R1 | `PenyampaianPenutupanTest::testAcD076Dan077RiwayatHukdisAtomikLaluTahap8Dan9` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R2 | `PenyampaianPenutupanTest::testCr266cD51WajibMemenuhiBatasLampiranRiwayat`; `MenuPegawaiKoreksiTest::testDk1DiLuarBatasLampiranRiwayatDitolakSaatUnggahDanSaatSelesai` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R3 | `PengaturanDisiplinTest::testJenisHukumanTambahUbahDanKunci` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R4 | `PenyampaianPenutupanTest::testAcD076Dan077RiwayatHukdisAtomikLaluTahap8Dan9` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R5 | `MenuPegawaiKoreksiTest::testMulaiDanBatalkanKoreksiSebelumDk1` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R6 | `KasusDisiplinTest::testAcD031RegistrasiTanpaIsianWajib422PerKolom` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R7 | sebagian: `KasusDisiplinTest::testAcD031RegistrasiTanpaIsianWajib422PerKolom` (tanggal diterima), `MenuPegawai.spec.ts` (tampilan galat); Tahap 6 manual | ◐ sebagian otomatis (lolos CI run 52470670226 @`f54125da`); sisanya perlu uji manual |
| 3b. TETAP DITOLAK (422/409) | R8 | `MenuPegawaiKoreksiTest::testTerlaporDitolakAjukanUpayaAtasJenisTanpaHakUpaya` (CR-413) | ✔ tertutup test otomatis (lolos CI run 52471805987 @`14fe903f`) |
| 3b. TETAP DITOLAK (422/409) | R9 | `PemeriksaanKeputusanTest::testAcD055PejabatDiLuarMatriksAktif422` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R10 | `PemeriksaanKeputusanTest::testAcD056JenisHukumanPppkUntukTerlaporPns422` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R11 | `KasusDisiplinTest::testAcD032TerlaporBukanPnsPppkAtauDihapusDitolak` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 3b. TETAP DITOLAK (422/409) | R12 | `MenuPegawaiKoreksiTest::testPengajuanUpayaOlehTerlaporDanN08` | ✔ tertutup test otomatis (lolos CI run 52470670226 @`f54125da`) |
| 4. Non-fungsional | N1 | — | perlu uji manual oleh penguji |
| 4. Non-fungsional | N2 | — | perlu uji manual oleh penguji |
| 4. Non-fungsional | N3 | — | perlu uji manual oleh penguji |
| 4. Non-fungsional | N4 | — | perlu uji manual oleh penguji |
| 4. Non-fungsional | N5 | — | perlu uji manual oleh penguji |
| 4. Non-fungsional | N6 | — | perlu uji manual oleh penguji |
| 4. Non-fungsional | N7 | — | perlu uji manual oleh penguji |
