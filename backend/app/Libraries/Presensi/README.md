# Modul D — Presensi & Remunerasi (Fase 5)

Service/business logic modul ini (`App\Libraries\Presensi\*`). Kalkulasi, business rule, dan scoping data (mis. per satker) ditulis di sini — bukan di Controller/Filter (ADR-005).

CR-037 menambahkan kalkulasi Tukin murni di `Presensi/Tukin`; CR-039 menyelaraskannya ke rekap legacy jalur aktif `laporan_tukin_us_skp` (lihat `Tukin/README.md`). Belum terhubung ke DB atau endpoint.

## Slip Gaji — logika murni (`SlipGaji/`, CR-027, bagian D-10/D-11/D-13)

Jalur "Slip Gaji (a)" yang disetujui user pada 01-10-2026: perilaku Slip Gaji legacy didokumentasikan dan logikanya ditulis sebagai kelas **murni** sekarang, mendahului urutan fase. Port penuh D-10/D-11 (tabel, impor berkas, endpoint, PDF, QR, FE) tetap di Fase 5. Semua kelas `final` dengan method statis (kecuali value object `readonly`), **tanpa DB, HTTP, session, jam sistem, angka acak, atau I/O berkas** (K-CR027-1; dijaga `SlipGajiMurniTest`). Tanpa migration, controller, FE, dan dependensi composer baru.

Namespace `App\Libraries\Presensi\SlipGaji` dipilih karena Slip Gaji adalah bagian Modul D (05-Presensi D-10/D-11, controller rencana `Controllers/Api/Presensi/SlipGaji*`); subfolder memisahkannya dari kalkulasi Tukin D-04..D-07 di `Presensi/Tukin` (CR-037).

Label sumber: **[K]** = kode legacy; acuan perilaku Slip Gaji **`771f8b4`** (08-10-2026, F5-1, PRD Fase 5A
`docs/fase5/PRD_Fase5A_Skema-SlipGaji-Presensi.md` §7.3.8) menggantikan baseline CR-027 `39b6b15`. Seluruh rujukan baris
di README ini sudah dicocokkan ulang ke `771f8b4` (M4 MAKE-031; penanda `@771f8b4` pada baris yang isinya berubah oleh
F5-1). **Acuan dinaikkan ke `0cf7e67`** (26-10-2026, CR-067, keputusan Horii): selisih `771f8b4..0cf7e67` hanya
`1c3142f` (snapshot uang makan tidak ditimpa 0, logo PDF disematkan data URI — v2 sudah setara: `SlipGajiService::snapshotUangMakan`,
`App\Libraries\Pdf\KopResmi`) dan `0cf7e67` (baris Pajak/Tunjangan Pajak dihapus dari bagian TK, P-10 / PDF-7); rujukan `@771f8b4`
yang lain tetap berlaku untuk isinya, tetapi nomor baris `Lsl_gaji.php` sesudah `:157` bergeser di `0cf7e67` (mis.
`hitungRingkasan` `:416-446`, rumus total `:430-434`). Rujukan baris di docblock kelas `SlipGaji/*.php` tetap baseline `39b6b15` (folder murni hanya diubah sebatas
§7.3.8). Path relatif ke `application/` legacy; **[V2]** = dokumen v2 (05-Presensi, FSD, SRS, Matriks_Role_x_Endpoint, MTC). Keputusan: **IKUT** legacy, **PERBAIKI** (bug legacy diperbaiki), **FASE-5** (butuh DB/I/O). Butir yang dulu berlabel TUNGGU-BK/TUNGGU-USER sudah terjawab dari kode legacy (CR-039, 02-10-2026; lihat "Terjawab dari legacy"). Contoh dan test memakai data sintetis saja.

| Kelas | Isi |
|---|---|
| `HasilSlip` | `valid`, `nilai`, `kode`, `pesan`, `detail`; `lemparBilaGagal($field)` → `ValidationException` 422 `errors[$field]` (pola `HasilKalkulasi` CR-025, tanpa semantik tanggal) |
| `PeriodeSlip` | value object bulan + tahun: `buat` (data sistem), `dariTeks('YYYY-MM')` (input), `kunci`, `label` ("Oktober 2026"), `sebelumnya`/`berikutnya`, `indeks`, `sama` |
| `GerbangPeriode` | `HARI_RILIS = 4`, `JAM_RILIS = '10:00:00'`, `TAHUN_AWAL = 2024`; `waktuRilis`, `sudahRilis`, `periksa`, `terbaru`, `daftarTersedia` |
| `NominalGaji` | int sen: `dariSel` (nilai mentah sel Excel), `dariInputApi` (koreksi admin), `periksaNonNegatif`, `keDesimal`/`dariDesimal` (`DECIMAL(14,2)`), `formatAngka` ("4.500.001") |
| `KolomGaji` | 28 field (`GPP`, `TK`), peta kolom Excel (`SUMBER_GPP`, `SUMBER_TK`), `PENGHASILAN_GPP`/`POTONGAN_GPP`, wajib terisi, `normalisasiHeader`, `petakanHeader`, `cariSheet`, `cariSheetWajib` |
| `NilaiSel` | perapian tepi (spasi + NBSP), deteksi sel kosong, uraian nilai mentah untuk pesan |
| `BarisImpor`, `BarisSheet` | validasi sel `nip`/`bulan`/`tahun` dan nominal satu baris (`urai`) |
| `PratinjauImpor` | `uraiSheet` (header + baris mentah), `filterDariMasukan`, `kunci`, `susun` (pasangan GPP–TK, duplikat, NIP, nama, cakupan, status), `rencanaCommit`, `TIMPA_BAWAAN = true` |
| `PencocokanNama` | `normalisasi`, `cocok` (setia legacy), `denganGelar` |
| `RingkasanSlip` | `hitung` (rumus legacy; legacy tidak punya cek invarian, jadi tidak ada peringatan konsistensi) |
| `StatusSlip` | `periksaBuka`, `periksaReset`, `bolehCetakPegawai` |
| `TokenQr` | `valid` (64 heksadesimal huruf kecil), `dariByteAcak` (32 byte dari service) |
| `AksesSlip` | `bolehMelihatMilikSendiri`, `bolehMengelola`, `dalamCakupan` (konstanta `App\Constants\Role`) |
| `FormatSlip` | `tanggalCetak`, `waktuWib`, `labelTotal`, `namaBerkasPdf` |

### Aturan dan sumbernya

| # | Aturan | Legacy [K] | v2 [V2] | Keputusan / implementasi |
|---|---|---|---|---|
| G-1 | Slip periode (B, T) terbuka mulai **T-B-04 10:00:00 WIB** (bulan yang sama), inklusif | `libraries/hr/Lsl_gaji.php:9-12`, `:108-116` (`>=`) | FSD-FN-D-11, SRS-FR-032, 05-Presensi D-11 (unit test tepat sebelum/sesudah ambang), MTC-036 | IKUT; `GerbangPeriode::sudahRilis`, dibandingkan per detik (`09:59:59.999999` belum, `10:00:00` sudah) |
| G-2 | Periode tertua Januari 2024 | `Lsl_gaji.php:9`, `:120` | Volume histori D-01 masih TBD (SRS-NFR-050) | IKUT; kode `periode_sebelum_awal` dibedakan dari `periode_belum_rilis`. Terjawab: AS-05, semua baris produksi diimpor |
| G-3/G-4 | Daftar naik Januari 2024 → terbaru; terbaru = bulan berjalan bila sudah rilis, selain itu bulan lalu; tidak bergantung ada-tidaknya data | `Lsl_gaji.php:118-148`, `controllers/hr/Sl_gaji.php:38-50` | — | IKUT; `daftarTersedia`, `terbaru` (34 periode pada 4 Oktober 2026 10:00 WIB; 1–4 Januari sebelum 10:00 → Desember tahun lalu) |
| G-5 | Pembanding jam dinding Asia/Jakarta, apa pun zona objek waktu | `Lsl_gaji.php:76-86`, `:110-122`, `config/config.php:4` | `appTimezone = 'UTC'`; "hari ini" bisnis WIB (CR-025) | IKUT WIB tetap (bukan per satker); PERBAIKI: objek pemanggil tidak dimutasi; `$sekarang` wajib dioper service (`Time::now()`) |
| G-6 | Gerbang di semua jalur pegawai (daftar, status, buka, cetak), ditegakkan di server; periode tidak valid = galat berkode, bukan fallback diam-diam | `Sl_gaji.php:39-50`, `:106`, `:194-196` | FSD-FN-D-11 | IKUT + PERBAIKI. Jalur admin wajib menyebut periode yang valid dan **tidak digerbang** di server [K] (`Sl_gaji.php:275-277`, `:168-196`, `:336-388`; impor bebas periode); daftar pilihan UI admin = periode tersedia (`Sl_gaji.php:219`, `:394`) |
| G-7 | Kunci periode API `YYYY-MM` (`^\d{4}-(0[1-9]\|1[0-2])\z`), tahun 1900–2100, tanpa trim | `Lsl_gaji.php:88-106` (`B-TTTT`) | — | PERBAIKI; `PeriodeSlip::dariTeks` → `periode_wajib`/`periode_tidak_valid` |
| N-1..N-4 | Nominal dibaca dari **nilai mentah sel** (`formatData = false`); teks hanya format Indonesia ketat (`1.234.567`, `1.234,50`; titik selalu ribuan); float tanpa pecahan di bawah sen; batas `DECIMAL(14,2)`; input API hanya kanonik titik-desimal | `Lsl_gaji.php:899`, `:952-970` (teks tampilan, titik dihapus, koma → titik), `:752-758` | SRS-NFR-011, PRD-FR-027 (tanpa silent-fail), D-10 | PERBAIKI; `NominalGaji::dariSel`/`dariInputApi`. Regresi: float `4500000.5` → 450000050 sen (legacy 45.000.005), koreksi `"4500000.00"` → 450000000 sen (legacy ×100) |
| N-5 | Nominal negatif | Impor menerima tanpa sengaja (`Lsl_gaji.php:965-969`), koreksi menolak eksplisit "harus berupa angka non-negatif" (`:755-756`) | — | IKUT aturan eksplisit + PERBAIKI celah impor: `nominal_negatif` di impor dan koreksi |
| N-6 | Teks `-` sebagai nol | Galat "bukan angka valid" (`Lsl_gaji.php:961-967`) | — | IKUT; galat. Sel numerik 0 berformat akuntansi tetap 0 karena nilai mentah |
| P-1/P-2 | Nama bulan Indonesia; label "Oktober 2026"; "Total Penghasilan Bulan Oktober 2026" | `config/constants.php:267`, `Lsl_gaji.php:133`, `print/cetak.php:422` (PDF; layar `views/hr/employee/sl_gaji/_slip_content.php:218` kini tanpa kata "Bulan") | — | IKUT label PDF; memakai ulang `TanggalBisnis::NAMA_BULAN` |
| P-3 | Bulan berkas: bulat 1–12 (int, float tanpa pecahan, teks `^\d{1,2}$`) atau nama lengkap (trim, tidak peka huruf) | `Lsl_gaji.php:843-862` (`"8.7"` → 8) | — | PERBAIKI; `bulan_tidak_valid`. Singkatan ditolak seperti legacy (singkatan → 0 → "Bulan tidak valid", `:942-944`) |
| P-4 | Tahun berkas: bulat 1900–2100 (int, float tanpa pecahan, teks `^\d{4}$`) | `Lsl_gaji.php:931`, `:945-947` (`"2026abc"` → 2026) | — | PERBAIKI; `tahun_tidak_valid` |
| P-5 | Tanggal cetak "4 Oktober 2026" (WIB, tanpa jam) | `Lsl_gaji.php:528-531` | Feature Slip Gaji meminta tanggal dan waktu | IKUT tanpa jam (`print/cetak.php:246`); `FormatSlip::tanggalCetak($sekarang)` |
| P-6 | Waktu dibuka disimpan stempel UTC, ditampilkan WIB + nama bulan Indonesia | Disimpan jam dinding WIB (`Lsl_gaji.php:84-86`, `:166`); tiga format tampil: admin dan verifikasi `d-m-Y H:i WIB` (`Sl_gaji.php:298`, `views/verify/slip.php:108`), halaman pegawai `d F Y, H:i WIB` dengan nama bulan Inggris (`views/hr/employee/sl_gaji/list.php:208`) | Konvensi stempel UTC v2 | IKUT format halaman pegawai + PERBAIKI nama bulan Indonesia dan satu format di semua keluaran: `FormatSlip::waktuWib` → "4 Oktober 2026, 10:00 WIB"; migrasi data WIB → UTC FASE-5 |
| P-7 | Nama berkas `Slip_Gaji_{NAMA}_{Bulan}_{Tahun}.pdf`, nama disanitasi `[A-Z0-9_]`, fallback NIP | `Lsl_gaji.php:573` | — | PERBAIKI; `FormatSlip::namaBerkasPdf` |
| P-8 | Label uang makan bulan−1 | `@771f8b4`: layar `views/hr/employee/sl_gaji/_slip_content.php:59-66` (bagian "C. Uang Makan", keterangan "Presensi {Bulan} {Tahun} · {n} hari"); PDF `print/cetak.php:362-365`, `:412-420` (label "Uang Makan (Presensi {Bulan} {Tahun})", baris "Uang Makan" di Ringkasan) | Feature/Brainstorm; F5-1 | IKUT `771f8b4` (revisi F5-1): uang makan bulan−1 ditampilkan dengan label di atas; bulan kehadiran = `PeriodeSlip::sebelumnya()`; nilai dari snapshot `uang_makan`/`uang_makan_hari`/`uang_makan_periode` (`m-YYYY`) yang ditulis saat slip dibuka (PRD 5A §7.3.7; nilai dihitung 5B) |
| P-9 | Nama bergelar `"{gelar awal} {nama}, {gelar akhir}"`, bagian kosong dilewati | `helpers/function_helper.php:102-108` (`formatNamaGelar`, dipakai admin, verifikasi, pratinjau); hanya PDF tanpa koma (`print/cetak.php:12`) | — | IKUT helper aplikasi di semua keluaran; `PencocokanNama::denganGelar` |
| P-10 | Bagian B (TK) hanya "Penghasilan Kotor" (Penghasilan) dan "Potongan" (Potongan); baris "Pajak" dan "Tunjangan Pajak" tidak ditampilkan | `@0cf7e67`: layar `_slip_content.php:43-46` (`$tkGroups`); PDF `print/cetak.php:274-277` (`$tkGroups`), `:360-361` (jumlah per kolom TK = `kotor` / `potongan` saja), `:408`. Bagian A "Iuran & Pajak" dan modal detail/edit admin tidak berubah | Keputusan Horii 28-10 (CR-067) | IKUT `0cf7e67`: kartu FE (`SlipGajiKartu`) dan PDF (`pdf/slip_gaji`). Kolom `pajak`/`tunj_pajak` tetap di DB dan tetap diimpor (I-3, tanpa migration); total slip tidak berubah (R-1..R-4 tidak memakai keduanya) |
| P-10 | Rupiah 0 desimal, setengah menjauhi nol, tanpa `-0` | `number_format(x, 0, ',', '.')`, awalan berbeda per keluaran | — | IKUT; `NominalGaji::formatAngka`; awalan "Rp" diputuskan UI. Sen disimpan (`DECIMAL(14,2)`), tampil 0 desimal seperti semua keluaran legacy |
| M-1..M-5 | Nama dicek bila sheet punya kolom `nama`; normalisasi `[a-z0-9]`; cocok = sama atau substring; kosong → `nama_kosong`; tidak cocok → ditolak **dan** dicatat untuk log | `Lsl_gaji.php:873-895`, `:1049-1110` | D-10 / FSD-FN-D-10 / MTC-035 (mismatch di-log, bukan silent-fail) | IKUT (lebih ketat dari spek: tolak + log); `susun` mengembalikan `nama_tidak_cocok`, service menulis log sekali per pratinjau. Positif palsu substring ("Ani" ~ "Daniel") disengaja longgar seperti legacy: tetap |
| M-6 | Setiap sheet yang punya kolom `nama` dicek sendiri | `Lsl_gaji.php:1090` (nama TK tertutup nama GPP) | — | PERBAIKI |
| I-1 | Sheet "GPP" dan "TK" (trim, tidak peka huruf) wajib ada keduanya | `Lsl_gaji.php:829-836`, `:1016-1018` | — | PERBAIKI; `KolomGaji::cariSheetWajib` → `sheet_tidak_ada` |
| I-2 | Header baris 1; normalisasi memadatkan whitespace/NBSP/`-`/`.`/`_` menjadi satu `_`; kolom kunci `nip`, `bulan`, `tahun` | `Lsl_gaji.php:900-918` | — | PERBAIKI; `sheet_kosong`, `kolom_ganda` (kolom dikenali), `kolom_kunci_tidak_ada`; kolom tak dikenal → info `kolom_diabaikan` |
| I-3 | 28 field: GPP 13 penghasilan + 8 potongan + `bersih` → `bersih_gpp`; TK 6 dengan `bersih` → `bersih_tk`; wajib terisi GPP `gjpokok`, `bersih`; TK `kotor`, `bersih` | `Lsl_gaji.php:15-70`, `:870-871` | — | IKUT peta; PERBAIKI: kolom peta yang hilang dari header → `kolom_tidak_ada` (legacy 0 diam-diam). Template resmi = 28 kolom tersebut [K] `downloadTemplate` (`Lsl_gaji.php:1291-1319`; `nama` opsional) |
| I-4 | Baris tanpa NIP dilewati; bila berisi nilai lain dilaporkan `baris_tanpa_nip` | `Lsl_gaji.php:924-927` (diam-diam) | — | IKUT + PERBAIKI (info, tidak memblokir) |
| I-5 | NIP wajib sel **teks**; digit + spasi (spasi dibuang); 1–18 digit; wajib terdaftar | `Lsl_gaji.php:929`, `:939-941`, `:1083-1084` | `PenggunaModel::NIP_MAX_DIGITS = 18` | PERBAIKI; `nip_bukan_teks` (sel numerik kehilangan presisi), `nip_tidak_valid`, `nip_tidak_terdaftar` |
| I-8 | Kunci NIP + periode ganda dalam satu sheet → baris pertama dipertahankan + galat yang menyebut kedua nomor baris | `Lsl_gaji.php:973-981` | D-10 / FSD-FN-D-10 / MTC-035 | IKUT; `baris_ganda` (`8` dan `Agustus` = kunci sama) |
| I-9 | Setiap kunci wajib ada di kedua sheet | `Lsl_gaji.php:1115-1120` | — | IKUT; `tidak_ada_di_gpp`/`tidak_ada_di_tk` |
| I-10 | Filter periode opsional: bulan dan tahun diisi berdua atau tidak sama sekali | `controllers/hr/Sl_gaji.php:457-460`, `Lsl_gaji.php:1036-1047` | — | IKUT + PERBAIKI; `filter_periode_tidak_lengkap`, `periode_tidak_valid`, `periode_tidak_ada_di_berkas`; baris yang periodenya tidak terbaca tetap dilaporkan sebagai galat (legacy membuangnya diam-diam) |
| I-11 | Status galat > duplikat (kunci sudah ada di DB) > valid; urut tahun → bulan → NIP numerik; nominal 28 field default 0 ditimpa GPP lalu TK | `Lsl_gaji.php:1122-1173` | — | IKUT |
| I-12 | Commit parsial per kunci: valid → sisip; duplikat → perbarui (timpa) atau lewati; galat → gagal | `Lsl_gaji.php:1176-1289` | D-10 (3 langkah; UNIQUE tertangkap) | IKUT; `rencanaCommit`. Opsi timpa bawaan **tercentang** [K] (`views/hr/employee/sl_gaji/admin_import.php:54`) → `PratinjauImpor::TIMPA_BAWAAN = true`, dipakai FE/service Fase 5 sebagai nilai awal |
| I-13 | Impor oleh role 3 dibatasi satkernya | Role 3 boleh impor tanpa cakupan (`UL_ADMIN`, `Sl_gaji.php:390-489`) | PRD SG-2 (impor role 3 hanya pegawai di satkernya); Matriks lama: role 1 saja | [K] role 3 boleh impor + [V2] dibatasi satker (PRD SG-2): `susun(..., $cakupanSatker)` → `nip_di_luar_cakupan` |
| R-1..R-4 | `jumlah_penghasilan_gpp`, `jumlah_potongan_gpp`; **`total_penghasilan = bersih_gpp + bersih_tk + uang_makan`**; `bersih_2` tidak masuk total; baris tukin kelas jabatan **dihapus** | `@771f8b4` `Lsl_gaji.php:397-425` (`hitungRingkasan`) | Feature Slip Gaji §6.4: gaji bersih + tunjangan kinerja + uang makan bulan−1 | IKUT `771f8b4` (revisi F5-1), int sen. Kunci masukan `uang_makan` opsional (tidak ada = 0); bentuk keluaran `RingkasanSlip::hitung` tidak berubah |
| H-1..H-5 | Hak akses: lihat bagian berikut | `config/constants.php:298-301`, `Sl_gaji.php:19`, `:74`, `:162`, `:215` dst. | Matriks Modul D, FSD-FN-D-10/11 | Keputusan user 01-10-2026 |
| S-1..S-5 | `viewed_at` kosong = belum dibuka; buka hanya bila belum; buka ulang (reset) hanya bila sudah, riwayat token dipertahankan; cetak pegawai selama dibuka | `Sl_gaji.php:92-158`, `:194-196`, `Lsl_gaji.php:791-820` | Feature Slip Gaji (akses 1x) | IKUT urutan dan pesan; `StatusSlip`. Buka hanya oleh pegawai pemilik (PERBAIKI). Pegawai boleh cetak selama dibuka [K] (`Sl_gaji.php:194-196`); admin boleh cetak kapan saja tanpa mengubah status [K] (`:168-196`) + [V2] tanpa QR bila belum ada token (QR `no-token` legacy, `Lsl_gaji.php:491`, menyesatkan) |
| S-6 | Koreksi/timpa setelah slip dibuka | Diizinkan tanpa syarat; status dan token tetap (`saveGajiEdit` `Lsl_gaji.php:743-783`, timpa `:1199-1229`); koreksi diaudit lama → baru (`:770-779`), impor per commit (`:1267-1279`) | — | IKUT: boleh koreksi/timpa, status dan token tetap, diaudit. Service Fase 5 tidak mereset atau memblokir. Aman karena verifikasi v2 tidak menampilkan nominal (AS-06) |
| Q-1..Q-3 | Token QR 64 heksadesimal huruf kecil, baru setiap kali dibuka; verifikasi publik mencari di riwayat token | `Sl_gaji.php:127`, `Lsl_gaji.php:188-198`, `:578-625`, `controllers/Verify.php:3-22` | Feature Slip Gaji (verifikasi tanpa login) | IKUT; PERBAIKI: format token divalidasi (`TokenQr::valid`) sebelum query, format salah dijawab sama dengan "tidak ditemukan". Data yang tampil [V2] PRD AS-06 (lihat "Terjawab dari legacy" U-4) |

### Hak akses (keputusan user 01-10-2026: ikut legacy)

| Role | Akses Slip Gaji | Implementasi |
|---|---|---|
| 2 Pegawai, 6 PTT, 7 PPPK | Lihat, buka, dan cetak slip milik NIP **dari token login**; parameter NIP dari klien diabaikan | `AksesSlip::bolehMelihatMilikSendiri` (`Role::UL_PEGAWAI`) |
| 1 Super Admin | Semua pegawai, semua aksi admin (kelola, lihat, koreksi, buka ulang, impor) | `bolehMengelola`, `dalamCakupan` → selalu `true` |
| 3 Admin Satker | **[V2] PRD SG-2** (legacy role 3 tidak dibatasi satker: semua method admin hanya `userAuth(UL_ADMIN)`, `Sl_gaji.php:214-495`; filter satker monitoring dipilih bebas, `Lsl_gaji.php:652-659`). Hanya pegawai yang `id_satker` jabatan **saat ini** sama (string) dengan `id_satker` akun admin (klaim JWT). Admin tanpa `id_satker` ditolak untuk seluruh jalur (fail-closed); target di luar cakupan → 403, bukan 404 (pola `UserService::assertAdmin`/`findInScope`). Fallback unit dan kekhususan unit tidak dipakai | `dalamCakupan(3, $satkerAdmin, $satkerPegawai)` |
| 4, 5, 8 | Tidak ada akses (403) | `bolehMelihatMilikSendiri`/`bolehMengelola` → `false` |
| Publik | Verifikasi QR `/verify/slip/{token}` tanpa login | `TokenQr::valid` (endpoint Fase 5) |

Admin 1/3 yang juga punya NIP melihat slipnya lewat jalur admin, yang tidak mengubah status "dibuka" [I]. **Deviasi dokumen:** Matriks_Role_x_Endpoint, FSD-FN-D-10/D-11, dan 05-Presensi D-10/D-11 menyebut impor/kelola role 1 saja serta daftar/cetak role 1 dan 2; keputusan 01-10-2026 menggantinya dengan tabel di atas. Role 3 boleh mengimpor dalam cakupan satkernya (I-13, PRD SG-2); revisi Matriks/FSD/05-Presensi adalah tugas dokumen, bukan pertanyaan terbuka.

### Aturan v2 yang wajib ditegakkan service Fase 5

Kebenaran data:
1. Satu sumber, satu aturan angka: nilai mentah sel; teks hanya format Indonesia ketat; input API hanya kanonik titik-desimal. Nilai yang tidak diubah di form koreksi tidak berubah setelah disimpan.
2. NIP dibaca sebagai teks. Kolom peta yang hilang dan header ganda adalah galat. Bulan, tahun, dan nominal tidak pernah dipotong atau ditafsirkan diam-diam.
3. Semua tanggal tampil memakai WIB dan nama bulan Indonesia; stempel disimpan UTC. Satu format nama + gelar dan satu format rupiah di semua keluaran.

Keamanan dan kerahasiaan (ditegakkan di server pada setiap endpoint terkait; FE hanya mencerminkan):
1. Identitas pemilik slip untuk role pegawai selalu dari token login; NIP dari klien hanya dipakai di jalur admin setelah cek cakupan.
2. Jalur admin wajib menyebut pegawai dan periode secara eksplisit; tidak ada slip atau periode "bawaan".
3. Status "dibuka" hanya berubah lewat aksi buka oleh pegawai pemilik slip; melihat, mencetak, mengoreksi, atau mengimpor oleh admin tidak mengubahnya. Transisi bersifat atomik (UPDATE bersyarat `viewed_at IS NULL` + cek jumlah baris).
4. Nominal hanya dikirim dalam respons aksi buka, atau di endpoint lihat/cetak setelah status dibuka; sebelum itu hanya metadata (periode, tersedia, status).
5. Gerbang waktu, status dibuka, dan cakupan satker ditegakkan di server.
6. Commit impor hanya memakai hasil validasi buatan server (pratinjau disimpan di server, atau divalidasi ulang penuh saat commit).
7. Akses DB lewat Model/Query Builder dengan binding parameter. Berkas unggahan dibatasi ekstensi, MIME, dan ukuran; diproses di `writable/` dan dihapus setelah diproses, termasuk bila gagal.
8. Pesan galat ke pengguna tanpa pesan exception mentah. PDF tidak pernah memuat QR tanpa token terdaftar.
9. Endpoint verifikasi publik: format token divalidasi lebih dulu, respons "tidak ditemukan" seragam, dibatasi laju, tanpa IP, dan hanya data yang diputuskan.
10. Audit untuk koreksi (nilai lama → baru), buka ulang, impor (ringkasan per commit), dan ketidakcocokan nama.

### Dua jenis kesalahan (K-CR027-5)

- **Input pengguna salah** → `HasilSlip::gagal(kode, pesan)`; service memanggil `->lemparBilaGagal('periode')` → 422. Kode stabil:
  - periode: `periode_wajib`, `periode_tidak_valid`, `periode_sebelum_awal`, `periode_belum_rilis`;
  - nominal: `nominal_wajib`, `nominal_tidak_valid`, `nominal_desimal_berlebih`, `nominal_terlalu_besar`, `nominal_negatif`;
  - sheet/header: `sheet_tidak_ada`, `sheet_kosong`, `kolom_kunci_tidak_ada`, `kolom_tidak_ada`, `kolom_ganda`;
  - baris: `nip_bukan_teks`, `nip_tidak_valid`, `nip_tidak_terdaftar`, `nip_di_luar_cakupan`, `bulan_tidak_valid`, `tahun_tidak_valid`, `baris_ganda`, `tidak_ada_di_gpp`, `tidak_ada_di_tk`, `nama_kosong`, `nama_tidak_cocok`;
  - info (hasil valid): `baris_tanpa_nip`, `kolom_diabaikan`;
  - filter: `filter_periode_tidak_lengkap`, `periode_tidak_ada_di_berkas`;
  - status: `slip_sudah_dibuka`, `slip_belum_dibuka`.

  `slip_tidak_ditemukan` dan `token_tidak_valid` dipetakan service Fase 5.
- **Data sistem salah** (periode/sen dari DB, nama sheet, panjang byte token, status pratinjau tak dikenal) → `InvalidArgumentException`.

### Keputusan rancangan CR-027

| # | Keputusan |
|---|---|
| K-CR027-1 | Murni tanpa DB/HTTP/session/**jam**/**acak**/I/O berkas. `DateTimeInterface $sekarang` wajib dioper; lebih ketat dari CR-025 (tanpa pengecualian `Time::now()`; `TanggalBisnis::hariIni()` hanya dengan argumen) |
| K-CR027-2 | Nominal = int sen, tanpa float di aritmetika; `keDesimal`/`dariDesimal` di batas DB `DECIMAL(14,2)` |
| K-CR027-3 | Periode = value object `PeriodeSlip`; kunci API `YYYY-MM`; label memakai `TanggalBisnis::NAMA_BULAN` |
| K-CR027-4 | Gerbang: tersedia ⇔ periode ≥ Januari 2024 ∧ sekarang_WIB ≥ tanggal 4 pukul 10:00:00 WIB bulan periode (inklusif) |
| K-CR027-5 | Input pengguna → `HasilSlip` 422; data sistem → `InvalidArgumentException` (pola K-CR025-4) |
| K-CR027-6 | Parser Excel menerima nilai mentah sel; teks hanya format Indonesia ketat; input API kanonik terpisah |
| K-CR027-7 | Pencocokan nama setia legacy; setiap sheet bernama diperiksa |
| K-CR027-8 | Ringkasan setia legacy (`bersih_gpp + bersih_tk`); tanpa cek invarian karena legacy tidak punya (CR-039 menghapus `periksaKonsistensi`) |
| K-CR027-9 | Hak akses = keputusan user 01-10-2026 (tabel di atas) |
| K-CR027-10 | Fungsi murni menerima data DB sebagai argumen (baris mentah sheet, peta pegawai, kunci yang sudah ada); service Fase 5 yang mengambilnya |

### Terjawab dari legacy (CR-039, 02-10-2026)

Semua butir yang dulu menunggu Biro Keuangan (TUNGGU-BK) atau user/reviewer CR (TUNGGU-USER) terjawab dari kode legacy
`39b6b15`; U-8 (teknis, reviewer CR) selesai di CR-040. Rujukan rinci ada di tabel aturan di atas.

| # | Butir | Jawaban |
|---|---|---|
| BK-1 | Rumus total | [K] `@771f8b4` `bersih_gpp + bersih_tk + uang_makan` (`Lsl_gaji.php:414-415`); `bersih_2` hanya tampil; tukin kelas jabatan tidak ditampilkan lagi (F5-1). Baseline `39b6b15` (tanpa uang makan, tukin kelas jabatan tampil terpisah) tidak berlaku lagi |
| BK-2 | Invarian `bersih_*` sebagai peringatan pratinjau | [K] tidak ada di legacy → `RingkasanSlip::periksaKonsistensi` dan test-nya dihapus |
| BK-3 | Nominal negatif; teks `-` | [K] koreksi menolak negatif (impor diperketat sama); `-` = galat |
| BK-4 | Sen | [K] disimpan `DECIMAL(14,2)`, tampil 0 desimal |
| BK-5 | Template 28 kolom; singkatan bulan | [K] `downloadTemplate` 28 kolom; singkatan ditolak |
| BK-6 / S-6 | Koreksi/timpa slip yang sudah dibuka | [K] boleh; status dan token tetap; diaudit |
| P-8 | Label uang makan bulan−1 | [K] `@771f8b4` ditampilkan (lihat tabel aturan P-8) |
| U-1 | Cakupan role 3 | [V2] PRD SG-2 (legacy tidak membatasi); sumber satker [K] jabatan saat ini; tanpa fallback unit [V2] fail-closed |
| U-1b / I-13 | Impor role 3 | [K] boleh + [V2] dibatasi satker (PRD SG-2) |
| U-2 | Admin memilih periode di luar gerbang | [K] jalur admin tidak digerbang di server |
| U-3 | Cetak pegawai; PDF admin sebelum dibuka | [K] pegawai selama dibuka; admin kapan saja + [V2] tanpa QR bila belum ada token |
| U-4 | Data halaman verifikasi publik | [V2] PRD AS-06: status keaslian, periode, satker penerbit, waktu terbit; nama tersamar opsional; tanpa nominal dan NIP utuh (legacy menampilkan NIP utuh dan Total Penghasilan, `views/verify/slip.php:96-108`) |
| U-5 | Format waktu dibuka; nama + gelar; jam pada tanggal cetak | [K] "4 Oktober 2026, 10:00 WIB" (halaman pegawai, nama bulan Indonesia); `formatNamaGelar`; tanpa jam |
| U-6 | Nilai bawaan opsi timpa impor | [K] **tercentang** → `PratinjauImpor::TIMPA_BAWAAN = true` |
| U-7 | Positif palsu substring pencocokan nama | [K] tetap (disengaja longgar) |
| U-9 / G-2 | Periode tertua Januari 2024 | [K] `PERIODE_START_DATE = '2024-01-01'`; AS-05 semua baris produksi diimpor |

**U-8 selesai (CR-040):** pemindai kemurnian ketiga penjaga (`KalkulasiMurniTest` Kepegawaian, `SlipGajiMurniTest`,
`KalkulasiMurniTest` Tukin) diekstrak ke `tests/_support/Libraries/PemindaiKemurnian.php` dengan daftar larangan gabungan
(tidak ada yang dilonggarkan); uji dirinya di `tests/unit/Libraries/PemindaiKemurnianTest.php`. Slip Gaji memakai
konfigurasi bawaan tanpa pengecualian.

### Pelaksanaan Fase 5A (pengganti bagian "Menunggu Fase 5")

Port D-01/D-10/D-11/D-14 dan FE Slip Gaji kini diatur PRD Fase 5A (`docs/fase5/PRD_Fase5A_Skema-SlipGaji-Presensi.md`,
LOCKED): skema DBV-023 (§7.1), impor 3 langkah (§7.2), akses pegawai & kelola admin + PDF/QR (§7.3), verifikasi publik
(§7.4), FE (§7.8). Kode ber-DB/IO 5A berada di `Libraries/Presensi/Slip` (bukan folder murni ini); folder ini hanya
diubah sebatas §7.3.8 (`RingkasanSlip`). Nilai uang makan slip disambung D-09 (5B) lewat `UangMakanSlipInterface`
— **wajib sebelum go-live** (F5-1); sejak 5B M2 (MAKE-040) bawaan `Config\Presensi::$sumberUangMakan` =
`Slip\UangMakanSlipPresensi` (lihat bagian "Uang makan slip 5B").

Batas baca berkas impor (`Slip/PembacaExcelSlip` + `Slip/PemindaiXlsx`, CR-177; `Slip/PenaksirBebanRumus`, CR-181) —
pengaman supaya berkas yang tidak wajar ditolak 422 `errors.berkas`, bukan 500 karena memori atau waktu habis. Tiga lapis:
anggaran **seluruh berkas** sebelum dimuat, batas baris/kolom sheet GPP dan TK sesudah dimuat, lalu anggaran beban hitung
rumus sebelum ada sel rumus yang dihitung (BB-12).

| # | Butir | Keputusan |
|---|---|---|
| BB-1 | Reader | Dikunci ke `Xlsx`/`Xls`. **[V2]** Berkas yang hanya dikenali reader lain (HTML, CSV, …) → "Berkas tidak dapat dibaca. …" (dulu dibaca reader itu lalu ditolak "sheet tidak ada") |
| BB-2 | Pindai `.xlsx` sebelum muat | `PemindaiXlsx` membaca **semua** entri ZIP sebagai aliran (potongan 64 KB, parser SAX), tanpa mengikuti relasi, tanpa memilih sheet, dan tanpa menampung satu entri utuh; entri bernama akhiran `/` ikut dipindai. `listWorksheetInfo` reader Xlsx **tidak dipakai**: `totalRows`-nya = `r` baris terakhir (sejuta `<row>` tanpa `r` terbaca 0 baris), path part sheet dihitung berbeda dari pemuat, isi part ditampung utuh, dan hanya sel yang dihitung **CR-188:** sebelum reader vendor menyentuh berkas, `PembacaExcelSlip::baca` menjumlahkan ukuran sesudah dekompresi SEMUA entri arsip dari direktori pusat ZIP (`PemindaiXlsx::ukuranTerdekompresi`, tanpa mendekompresi apa pun) dan menolak di atas batas isi 32 MB dengan pesan BB-3 (1). Alasannya: mengenali jenis berkas (`IOFactory::createReaderForFile` → `Xlsx::canRead`) sudah mendekompresi `_rels/.rels` utuh ke memori, sebelum pemindai ini berjalan; `_rels/.rels` 700 MB di berkas ±3 MB dulu berakhir fatal memori (500), dan 300 MB membuat puncak memori ±306 MB sebelum ditolak. Hanya `_rels/.rels` yang ditampung utuh sebelum pemindai; entri lain yang dibaca utuh baru dibaca sesudah pemindai dan sudah tertolak di sana, jadi jumlah semua entri adalah pagar umum. Berkas yang bukan ZIP (`.xls`) tidak diperiksa di langkah ini; tahap pengenalan reader untuk `.xls` dipagari **CR-189**: sebelum `IOFactory::createReaderForFile`, `PemeriksaOle` (hanya untuk berkas bertanda tangan CFB `D0CF11E0A1B11AE1`) meniru jalur baca `OLERead::read()` + `getStream()` dan memeriksa setiap indeks terhadap ukuran berkas: jumlah blok BBD (0x2C) dan blok ekstensi MSAT (0x48) ≤ jumlah sektor berkas, blok root (0x30), SBD (0x3C), blok ekstensi (0x44), entri MSAT, blok awal aliran Workbook/Root Entry/SummaryInformation/DocumentSummaryInformation, dan setiap rantai (BBD, SBD, direktori, aliran besar/kecil) di dalam berkas atau penanda akhir −2, rantai dijalani dengan himpunan kunjungan (putus/melingkar ditolak), rantai blok kecil dibatasi ceil(ukuran/64) blok (aliran kecil < 4096 byte; vendor menjalaninya tanpa batas dengan `catchLoop()` `in_array` kuadratik), dan sektor tabel rantai serta direktori utuh di dalam berkas (hanya sektor TERAKHIR yang boleh terpotong di ujung berkas, karena writer tertentu memotong entri FREESECT di sana dan vendor membacanya identik). Dulu `.xls` ±150 KB berheader palsu (mis. 0x2C=200, 0x44=0x00FFFFFF, 0x48=1) membuat `getInt4d` mengganjal string sampai 8 GB (fatal memori 500, bukan 422) di `Xls::canRead` → `OLERead::read`, sebelum BB-8 berjalan. Berkas tidak sah ditolak dengan pesan yang sudah ada (`PESAN_TIDAK_TERBACA`, 422 `errors.berkas`); berkas yang lolos dibaca vendor persis seperti sebelumnya (nilai hasil identik main; keputusan Horii: tidak menyimpang dari legacy). **Trade-off (kebijakan "ragu → tolak"):** CFB cacat yang strukturnya tidak bisa dipastikan terikat ukuran berkas ditolak, termasuk beberapa berkas cacat yang di main kebetulan tidak meledak (mis. jumlah BBD > 109 tanpa blok ekstensi yang dibaca vendor sebagai nol, ekstensi MSAT berantai atau berjumlah negatif, jumlah BBD melebihi jumlah sektor, rantai blok kecil lebih panjang dari aliran); pada pengukuran, 7 berkas cacat seperti itu dulu dibaca (5 bernilai sama dengan berkas sah, 2 `TIDAK_VALID`) dan kini 422. Berkas sah buatan writer PhpSpreadsheet tetap identik; berkas buatan Excel/LibreOffice asli belum diuji (tidak ada berkas di korpus). Dijaga `PembacaExcelSlipBomArsipTest` (proses anak, `memory_limit` 512M dan 256M) dan `PembacaExcelSlipOleHeaderTest` (31 mutasi header/direktori/rantai di proses anak yang sama) |
| BB-3 | Anggaran seluruh berkas `.xlsx` (sebelum muat) | Diperiksa berurutan: (1) ukuran isi sesudah dekompresi > 32 MB → "Isi berkas terlalu besar sesudah dibuka (maksimal 32 MB)."; (2) jumlah sel > (batas baris + 1) × 40 = 400.040 (batas baris di bawah 10.000 dihitung 10.000) → "Jumlah sel melebihi batas 400.040 per berkas. Hapus sheet atau kolom yang tidak dipakai, lalu unggah ulang."; (3) struktur → "Struktur berkas terlalu besar untuk diproses. Simpan ulang berkas hanya dengan sheet GPP dan TK, tanpa rumus (tempel sebagai nilai) atau teks sangat panjang.", yaitu salah satu dari: bobot XML (semua elemen + 2 × semua atribut) > batas sel × 8 = 3.200.320; langkah definisi kolom `<col>` > 200.000; `<tablePart>` > 50; byte teks yang disalin pemuat per sel > 32 MB (shared string yang dirujuk tiap sel `t="s"` + teks rumus `<f t="shared">` × sel turunannya) |
| BB-4 | Batas baris dan kolom (sesudah muat) | Hanya sheet GPP dan TK, diperiksa sebelum array baris × kolom disusun: baris data > `presensi.maksBarisImporPerSheet` → "Jumlah baris melebihi batas … per sheet." (pesan lama); kolom > 256 → "Jumlah kolom melebihi batas 256 per sheet." (baru). GPP diperiksa dulu, lalu TK, jadi pesan tidak bergantung urutan tab. Keduanya dimuat dalam **satu muatan** seperti sebelum CR-177, supaya rumus lintas sheet (TK → GPP, GPP → TK, nama terdefinisi) tetap terhitung. Sheet lain di berkas (referensi panjang, matriks lebar) dan `<row>` berformat tanpa sel **tetap diterima**; memorinya dibatasi BB-3 |
| BB-5 | Nilai batas (`Config\Presensi`, konstanta, bukan `.env`) | `MAKS_KOLOM_IMPOR = 256` (template 26 kolom GPP, 9–10 kolom TK; 256 = lebar penuh `.xls`). `SEL_PER_BARIS_IMPOR = 40` (36 kolom template + margin ±11%; mengikuti batas baris bila dinaikkan lewat `.env`, tidak turun di bawah hitungan 10.000 baris). `BOBOT_PER_SEL_IMPOR = 8` (template tulisan PhpSpreadsheet 4,6 per sel; tulisan Excel ±7). `MAKS_ITERASI_KOLOM_IMPOR = 200.000` (berkas sah puluhan sampai ±16 ribu). `MAKS_TABEL_IMPOR = 50`. `MAKS_BYTE_ISI_IMPOR = 32 MB` (±2,5× isi template penuh; juga batas byte salinan teks) |
| BB-6 | Sel kosong | Sel kosong yang hanya bergaya ikut dihitung sebagai baris/kolom, **sama seperti sebelumnya** (pemuat membuat sel untuk sel kosong bergaya) |
| BB-7 | Entri ber-encoding lain, DOCTYPE, galat urai, nama sheet kembar | Supaya yang dipindai sama dengan yang diurai pemuat (`Reader\Security\XmlScanner` lalu SimpleXML): entri yang deklarasi `encoding` pertamanya bukan UTF-8 (alias `UTF8` diterima) → "Berkas tidak dapat dibaca. …", karena pemuat mengonversi isinya sebelum diurai. Nama sheet kembar (tanpa membedakan huruf besar-kecil; Excel tidak pernah menulisnya) → "Berkas tidak dapat dibaca. …", karena pemuat memuat part yang sama berkali-kali. GPP dan TK yang berisi part yang sama (relasi keduanya menunjuk satu part) → "Berkas tidak dapat dibaca. …": `Slip/PemuatXlsxSlip` mencegat pengambilan isi part oleh pemuat (tiap part sheet diambil tepat dua kali pada PhpSpreadsheet 5.10.0) dan menolak pengambilan ketiga untuk isi ber-elemen `<sheetData>` yang sama, tanpa menebak aturan path pemuat. **Tetap diterima:** entri XML yang gagal diurai parser pemindai (VML tulisan Excel dengan `<br>` tanpa penutup, SVG dengan prefiks tak dideklarasikan; isinya dihitung kasar sebagai batas atas: tiap `<` satu elemen, tiap `=` satu atribut, tiap `<c` satu sel), entri ber-`<!DOCTYPE` (mis. logo SVG; tidak diurai, pemuat sendiri menolak part seperti itu bila dimuat), entri UTF-16 ber-BOM (diurai apa adanya), dan entri bukan XML (gambar, biner) |
| BB-8 | Pra-cek `.xls` | `listWorksheetInfo` reader Xls untuk sheet GPP dan TK (memindai rekaman sel yang sama dengan pemuat): batas baris, kolom, dan baris × kolom kedua sheet ≤ batas sel. Batas isi/bobot/definisi kolom tidak berlaku (bukan ZIP/XML) |
| BB-9 | Read filter | **Tidak dipasang, jangan ditambahkan.** Begitu ada read filter, reader Xlsx memanggilnya untuk setiap kolom `<cols>` × setiap baris (`Xlsx/ColumnAndRowAttributes`): berkas 51 KB dengan `<cols>` lebar dan 10.001 baris dimuat 28,4 detik (tanpa filter 0,2 detik); `<cols>` sampai 1025 seperti tulisan LibreOffice 2,0 detik (tanpa filter 0,2 detik). Dijaga test `testDefinisiKolomLebarDiterimaDalamWaktuWajar` |
| BB-10 | Kebutuhan server | **`memory_limit` ≥ 512M dan RAM bebas ±1 GB per impor yang berjalan bersamaan** (README-deploy §1). Template penuh berangka: puncak memori PHP +214 MB, puncak RSS proses ±612 MB (pohon XML libxml di luar `memory_limit`). Kasus sah terberat yang masih lolos anggaran, 390.039 sel **teks pendek** (`t="s"`): PHP +258 MB (fatal pada 256M), RSS ±925 MB |
| BB-11 | Sisa risiko (dicatat, tidak ditutup) | (a) **Tertutup CR-181 (BB-12):** sel rumus dengan rentang raksasa (mis. `SUM(A1:XFD1048576)`) ditolak sebelum dihitung. (b) Shared string panjang pada `.xls` (tabel SST): batas salinan teks hanya untuk `.xlsx`. (c) Faktor bobot 8 dan kolom rumus: template penuh dengan ±10 kolom rumus (`<f>` menambah elemen dan atribut per sel) bisa ditolak dengan pesan struktur; bagian waktu **tertutup CR-181 (BB-12):** 22 kolom rumus IF/ROUND yang dulu lolos dan dibaca ±150 detik kini ditolak lewat anggaran jumlah beban rumus. Jalan keluarnya tempel sebagai nilai (Paste Values), sudah disebut di pesan. (d) Teks shared lebih dari ±3,3 KB yang diulang di 10.000 baris melewati batas salinan 32 MB dan ditolak dengan pesan struktur. (e) Template penuh ditambah sheet referensi besar melewati batas sel; pesannya sudah menuntun (hapus sheet/kolom yang tidak dipakai). (f) Bagian `externalLinks` dan `pivotCache` ikut dihitung dalam anggaran; berkas yang ditolak karenanya perlu Break Links atau disimpan ulang tanpa pivot. (g) 50 `<tablePart>` (tepat di batas) dengan relasi sheet sangat panjang masih dibaca ±59 detik. (h) Part tanpa `<sheetData>` yang dipakai bersama oleh GPP dan TK tetap diurai untuk tiap sheet (yang ditolak `PemuatXlsxSlip` hanya part ber-`<sheetData>` yang sama); terukur RSS 827 MB menjadi 1.213 MB pada berkas buatan, sama seperti sebelum CR-177. (i) Pola baru sejenis (berkas buatan yang membuat PhpSpreadsheet membangun lebih banyak daripada yang dihitung pemindai) dicatat di sini, tidak ditutup satu per satu. (j) Sisa sesudah CR-181 (dicatat, tidak ditutup): PANJANG teks hasil sel rumus kini ditaksir (R5/R6, lihat BB-12 "taksiran teks hasil sel rumus"), tetapi jumlah `*` operand masih dari `*` terbanyak di workbook (sel bernilai teks dan literal di rumus), jadi kriteria wildcard atas teks yang dibangun `&` berantai lintas sel bisa memuat lebih banyak `*` daripada taksiran dan berbiaya di atasnya; rantai rumus mundur (sel merujuk sel rumus di bawahnya, berantai ±20–30 ribu tingkat) membuat kalkulator memanggil dirinya sedalam itu dan fatal memori pada 512M, padahal beban tiap selnya kecil; cabang `IF` yang tidak terpakai tetap ditagih, jadi rumus `IF` bertingkat ditaksir sampai ±2× di atas biayanya. (k) Rujukan terstruktur ke tabel di sheet LAIN (mis. `TK!M2 = SUM(TabelGpp[gjpokok])`) dihitung PhpSpreadsheet 5.10 terhadap sheet sel rumus, bukan sheet tabelnya, jadi nilainya bisa bukan yang dimaksud; ini perilaku kalkulator vendor, identik dengan sebelum CR-181 dan sengaja tidak diubah (taksiran beban tidak terpengaruh karena ukuran rentangnya sama). Admin disarankan memakai rujukan biasa (`GPP!E2:E…`) atau menempel sebagai nilai. Impor hanya untuk admin (role 1/3) |
| BB-12 | Anggaran beban hitung rumus (CR-181) | Sel rumus GPP/TK **tetap dihitung ulang** (`getCalculatedValue`, sama dengan legacy `toArray(null, true, …)` dan AC-D10.9); nilai tersimpan di berkas tidak dipakai, kecuali yang dipakai kalkulator sendiri untuk rujukan/rentang ke workbook eksternal (`[1]Sheet!A1`, `[1]Sheet!A1:B10`), sama seperti main. Yang baru: sesudah muat dan batas baris/kolom, SEBELUM ada sel yang dihitung, beban semua sel rumus GPP + TK ditaksir dari **teks rumusnya** (`Slip/PenaksirBebanRumus`). Penaksir tidak menghitung, membuat, atau mengubah sel dan tidak menyentuh kalkulator workbook. **Daftar putih fungsi (review R2):** hanya fungsi yang biayanya sudah diukur dan dimodelkan yang boleh ada di rumus GPP/TK: `SUM`, `COUNT`, `COUNTA`, `COUNTBLANK`, `AVERAGE`, `MAX`, `MIN`, `SUMPRODUCT`, `SUBTOTAL`, `COUNTIF`, `COUNTIFS`, `SUMIF`, `SUMIFS`, `AVERAGEIF`, `AVERAGEIFS`, `VLOOKUP`, `HLOOKUP`, `INDEX`, `MATCH`, `IF`, `IFS`, `IFERROR`, `IFNA`, `AND`, `OR`, `NOT`, `TRUE`, `FALSE`, `NA`, `ROUND`, `ROUNDUP`, `ROUNDDOWN`, `INT`, `TRUNC`, `ABS`, `MOD`, `CEILING`, `FLOOR`, `TEXT`, `VALUE`, `LEFT`, `RIGHT`, `MID`, `LEN`, `TRIM`, `UPPER`, `LOWER`, `PROPER`, `CONCATENATE`, `CONCAT`, `SUBSTITUTE`, `REPLACE`, `REPT`, `DATE`, `YEAR`, `MONTH`, `DAY`, `ISBLANK`, `ISNUMBER`, `ISTEXT`, `ISERROR`, `ISNA`, `ROW`, `COLUMN`, `ROWS`, `COLUMNS`, `TRANSPOSE`, operator `&`, dan larik literal `{…}`; ditambah pada review R3 (fungsi lazim di berkas gaji/kepegawaian, diukur lalu diberi kelas): `SEARCH`, `FIND`, `DATEDIF`, `EDATE`, `EOMONTH` (per elemen), `LOOKUP`, `XLOOKUP` (kelas pencarian; `XLOOKUP` `match_mode` 2 ditagih sebagai wildcard), `LARGE`, `SMALL`, `MEDIAN`, `RANK`, `RANK.EQ` (pengurut: sekali urut per panggilan); ditambah pada R4 (keputusan Horii 25-11, D1): `MROUND`, `PRODUCT`, `N`, `POWER`, `SQRT`, `SIGN`, `ISERR`, `ISLOGICAL`, `EXACT`, `DAYS`, `WEEKDAY`, `TODAY`, `NOW` (skalar per elemen; `PRODUCT` agregat), `MAXIFS`, `MINIFS` (kelas berkriteria seperti `SUMIFS`, luas × 6, kriteria wildcard ditagih), `TEXTJOIN` (penggabung: byte hasil = jumlah byte teks + pemisah × jumlah elemen; hasil lebih dari 4 MB ditolak). Jumlah: 95 fungsi + operator `&` + larik literal. **`TODAY`/`NOW` dihitung pada tanggal impor**, sama seperti legacy dan sebelum CR-181: berkas yang sama yang diimpor pada hari berbeda bisa menghasilkan nilai berbeda. **Tetap di luar daftar:** fungsi basis data (`DSUM`, `DCOUNT`, …), `MMULT`, `FREQUENCY`, `NETWORKDAYS` (biayanya menurut lebar rentang tanggal × daftar libur, tidak bisa ditaksir bila tanggalnya hasil rumus; D1-d), dan fungsi statistik/keuangan/rekayasa lainnya. **Rumus dengan fungsi di luar daftar ditolak; tempel sebagai nilai.** Alasannya: biaya fungsi lain bisa bergantung pada NILAI argumen (`CRITBINOM(3000,…)` satu sel > 60 detik, `CUMIPMT` ∝ periode², `MODE` ∝ data × nilai berbeda) atau membangkitkan larik dari satu sel (`TEXTSPLIT`, `SEQUENCE`), dan itu tidak terlihat dari teks rumus; kalkulator mengenal ratusan fungsi, jadi yang didaftar adalah yang boleh, bukan yang dilarang. Termasuk yang ditolak: fungsi yang tidak dikenal kalkulator (diurainya sebagai `NAME.ERROR`, argumennya tetap dihitung) dan yang belum diimplementasikannya (`FREQUENCY`). Nama fungsi diperiksa pada token hasil pengurai kalkulator; rumus tanpa rentang pun diperiksa (nama diikuti kurung buka di teks mentah membuat rumusnya ikut diurai bila namanya bukan fungsi daftar putih, jadi teks literal seperti `"Gaji (bruto)"` tidak membuat rumus ditolak). Menambah fungsi ke daftar = mengukur dulu biayanya (nilai wajar, nilai ekstrem, teks 32.767 huruf, rentang 10.000 baris) lalu memberi kelas. **Rumus beban** (1 satuan ≈ 5 mikrodetik hitung; terukur 0,8–6,4 µs per kelas dan 2,6–7,9 µs per templat pada ukuran R2, tabel di bawah): beban dasar sel = 8 + rujukan sel × 6 + operator × 2 + kurung buka × 7 + pemisah argumen × 4 + panjang² / 3.000, dihitung dari karakter teks tanpa mengurai (panjang angka dan teks literal tidak menambah beban); tiap rentang yang dijabarkan = 20 + baris × kolom + baris² × (kolom + 1) / 12.000, ditambah 4 per elemen yang berupa SEL RUMUS (R8: kalkulator mengambil hasilnya lewat `getCalculatedValue`, terukur ±16–24 µs per elemen vs ±4–5 µs elemen konstanta; dihitung lewat indeks sel rumus per kolom dan ditagih SEKALI per penjabaran rentang, karena kalkulator mengambil hasil sel rumusnya sekali lalu memakai lariknya, termasuk untuk fungsi pencarian bernilai cari larik (R9 P1: `MATCH` larik atas kolom rumus 400 baris di main 3,9 s, sama dengan atas kolom konstanta, dulu ditolak palsu); nama sheet di rumus dinormalkan ke judul aslinya karena kalkulator mencarinya tanpa peduli huruf besar/kecil (R9 B1: `SUM(gpp!$E$2:E#)`, `tk!…`, nama `Kol = gpp!…`, `REPT(INDEX(gpp!$H$2:$H$3,1),25000)` dulu lolos tagihan sel rumus dan byte hasil lalu FATAL 90 s / 512M) — jumlah berjalan `SUM($E$2:E#)` 2.000 baris atas kolom rumus dulu diterima ±63 detik, 2.600 baris FATAL 90 detik, kini ditolak; akibatnya tiga templat kalibrasi tepi yang diterima R7 dengan beban 5,76–5,97 juta kini 6,00–6,13 juta dan ditolak, diputuskan Horii 01-12: `r8_10k` dan `r6pph_10k` (10.000 baris, kolom selisih `SUM(E#:Q#)-SUM(R#:Y#)` atas sel rumus) serta `L4_5000` (ditambah `SUMIF($N$2:$N$18,…)`), di main 27–29 detik hitung; 28 templat lain yang bebannya naik tetap diterima dengan nilai identik main); bila larik itu argumen fungsi, pembagi suku kuadratiknya menurut kelas: tetap 12.000 untuk `SUM`/`COUNT`/`COUNTA`/`AVERAGE`/`VLOOKUP`/`HLOOKUP`/`INDEX`/`ROWS`/`COLUMNS`/`ROW`/`COLUMN`/`AND`/`OR`/`TRANSPOSE` dan fungsi per elemen (`IF`, `ROUND`, `LEN`, `TEXT`, …), 4.000 untuk `SUBTOTAL` dan `LOOKUP`, 1.800 untuk fungsi lain (`MAX`, `MATCH`, `XLOOKUP`, `SUMPRODUCT`, `COUNTIF`, `LARGE`, …); luasnya dikalikan 6 untuk `COUNTIF(S)`/`SUMIFS`/`AVERAGEIFS`, 4 untuk `SUMIF`/`AVERAGEIF`, 3 untuk pengurut `LARGE`/`SMALL`/`MEDIAN`/`RANK`/`RANK.EQ` (sekali urut per panggilan), 2 untuk `SUBTOTAL`. **Larik hasil:** tiap operand membawa ukuran lariknya; operator (`+ - * / ^ & < > =`, negasi, `%`) atas larik menagih 1 satuan per elemen hasil dan meneruskan ukuran itu, dengan ukuran hasil = baris terbesar × kolom terbesar kedua operand (kolom × baris menjadi matriks penuh, seperti kalkulator); fungsi per elemen berlaku sama, `TRANSPOSE` menukar ukuran, larik literal `{…}` ditagih 20 per barisnya, fungsi agregat menghasilkan satu nilai, `INDEX` satu nilai hanya bila nomornya angka literal bukan nol atau hasil `MATCH`; larik hasil yang menjadi argumen fungsi ditagih suku kuadratik kelas fungsi itu. `MATCH`/`VLOOKUP`/`HLOOKUP`/`LOOKUP`/`XLOOKUP` dengan nilai cari berupa larik dipanggil sekali per elemen, jadi biaya tabelnya dikalikan jumlah elemen; `XLOOKUP` dengan returnArray beberapa kolom menghasilkan satu baris per nilai cari (ukuran hasil dikalikan jumlah kolomnya, jumlah panggilan tetap), sehingga `XLOOKUP(A2,GPP!A:A,GPP!A:Z)` (±1,7 juta) ditolak di batas per sel; `XLOOKUP` dengan `match_mode` 2 (atau bukan angka literal) ditagih wildcard seperti `MATCH` tipe 0. **Teks operand (review R3):** `TEXT` = panjang format² / 12.000 per panggilan (format 32.000 `?` ±0,43 detik per panggilan; format yang pasti lebih dari 255 karakter, batas Excel, ditolak); `SEARCH`/`FIND` = byte teks cari × byte teks sumber / 15.000 per panggilan (15.000 × 30.000 byte ±0,1 detik); panjang teks dari literal, isi sel bukan rumus yang dirujuk, atau (review R5) **taksiran teks hasil sel rumus yang dirujuk**: penaksir dijalankan atas teks rumus sel itu tanpa menghitung (di-cache per sel, juga dari taksiran sel itu sendiri; rantai sel rumus diikuti sampai 8 tingkat, lebih dalam/berputar/tak terurai = 32.767), dibatasi 32.767 huruf. Sejak R6 taksiran ini menyebar ke SEMUA tingkat: rujukan satu sel ke sel rumus, nama terdefinisi (ikut isinya), dan rentang/tabel yang memuat sel rumus (byte per elemen = maks(teks sel terpanjang, hasil sel rumus terbesar di rentang), dicari lewat indeks sel rumus per kolom; sejak R7 sebagai maksimum awalan per kolom yang diperpanjang bertahap, jadi kerjanya linear menurut jumlah sel rumus — kolom total berjalan `SUM($F$2:O#)` 10.000 baris tidak lagi kuadratik), nama tabel polos (`INDEX(Tb,1,2)`, sama dengan `Tb[b]`), dan operator irisan (spasi) / gabungan (byte = maks kedua operand) membawa byte hasilnya (sejak R8 kerja pra-lintasan dibatasi tersendiri: jumlah beban dasar teks rumus yang di-pra-lintas seluruh workbook paling banyak `MAKS_BEBAN_RUMUS_IMPOR`, lewat → sel yang sedang ditaksir tak terhingga (berkas ditolak; dulu satu sel `SUM($E$2:$E$…)` di atas 3.000 sel rumus ±7,7 KB baru ditolak sesudah ±49 detik, kini ±4 detik)), lalu fungsi pembungkus (`IF`, `IFERROR`, `INDEX`, `VLOOKUP`, `TRIM`, `UPPER`, `LEFT`, `MID`, `PROPER`, …) meneruskan byte maksimum argumennya dan `&` menjumlahkannya — `REPT(IF(TRUE,$H$1,""),25000)`, `TEXT(C2,TRIM($H$1))`, `SEARCH(UPPER($H$1),LOWER($J$1))`, `REPT(INDEX($H$1:$H$2,1),…)` dengan H1 = `REPT("x",30000)` kini ditolak; taksiran tidak pernah di bawah taksiran sebelum R6 — `F1 = REPT("a",32000)` lalu `REPT($F$1,20000)` kini ±655 MB → ditolak, sedangkan `SEARCH("x",F2)` / `SUBSTITUTE(F2,".","")` dengan F2 rumus pendek tetap murah; sumber dan pengganti `SUBSTITUTE` memakai taksiran yang sama. Hasil `REPT` (ulang × byte teks operandnya, bukan anggapan 32 byte), `&`, `CONCATENATE`/`CONCAT`/`REPLACE` lebih dari 4 MB ditolak (kalkulator menyusun hasil dulu, baru memeriksa batas 32.767 huruf). **Rujukan workbook eksternal dan variabel `_xleta`** (`LET`) menjadi operand satu nilai yang buram, lalu penaksiran berlanjut ke token sesudahnya; urutan token yang tidak terduga (tumpukan operand atau argumen kurang) ditolak. **Wildcard:** kriteria `COUNTIF`/`SUMIF`/`AVERAGEIF`/`…IFS` dan nilai cari `MATCH` bertipe cocok 0 yang memuat `*` dicocokkan kalkulator dengan pola `.*` berantai, dan biayanya ditentukan jumlah `*`, bukan luas rentang saja (teks 30 huruf: 1–3 bintang +15 mikrodetik per sel, 4 bintang +45, 5 bintang +160, 7 ke atas ±2,7 ms per sel saat mesin PCRE berhenti di batas penelusuran balik; `COUNTIF` atas 10.000 sel ±27 detik). Tiap sel larik ditagih 4 + min(600, panjang teks^bintang / bintang! / 2.000), ditambah panjang teks / 4 bila teks lebih dari 256 byte. Jumlah `*` diambil dari literal di rumus (`&` menjumlah, `REPT` mengalikan), dari isi sel bernilai yang dirujuk langsung (nilai tersimpan, tanpa menghitung), dan untuk sel rumus atau hasil fungsi dari `*` terbanyak di satu nilai teks workbook. `VLOOKUP`/`HLOOKUP` dan operator `=` tidak memakai wildcard (terukur). **Teks panjang:** teks terpanjang di workbook (sel bernilai teks dan literal teks di rumus) / 128 ditagihkan untuk tiap kurung buka, tiap operator, dan tiap elemen larik, karena fungsi teks, pembandingan, dan pencarian menyalin seluruh teks operandnya (32.767 huruf: `PROPER` 1,1 ms, `=` 0,8 ms, `UPPER` 0,55 ms, `MATCH` ±1 ms per sel yang dibandingkan); workbook tanpa teks 128 byte atau lebih tidak terkena. `SUBSTITUTE` = (byte sumber + byte hasil) / 128 dengan byte hasil = sumber + kemunculan × pengganti (kemunculan = byte sumber / panjang teks lama bila literal, selain itu byte sumber), dan ditolak bila hasil itu bisa melewati 4 MB (kalkulator menyusun hasilnya dulu, baru memeriksa batas 32.767 huruf). `J:J` / `2:2` dipangkas ke data sheet rujukan seperti kalkulator, ditambah jumlah sel sheet itu / 200 (biaya pindai indeks sel); nama terdefinisi ditaksir dari isinya setiap kali dipakai; nama tabel dan rujukan terstruktur = seluruh rentang tabel + jumlah kolomnya; `REPT` berargumen literal = byte hasil / 4; operator `&` = elemen hasil × taksiran byte tiap elemen / 256. **Dianggap tak terbatas (selalu ditolak):** fungsi di luar daftar putih (termasuk `INDIRECT`, `OFFSET`, `ANCHORARRAY` (operator `#`), `SINGLE` (operator `@`), `SEQUENCE`/`RANDARRAY`/`MUNIT`/`EXPAND`/`TEXTSPLIT`, `MMULT`, `FREQUENCY`, `NETWORKDAYS`, fungsi statistik di luar pengurut daftar putih, keuangan, rekayasa, dan basis data), teks rumus lebih dari 8.192 karakter (batas Excel), `REPT` dengan jumlah ulang bukan literal, `SUBSTITUTE` yang hasilnya bisa melewati 4 MB, ujung rentang hasil hitung (`A1:INDEX(…)`, `A1:(5)`), rujukan 3D, rumus yang tidak terurai, dan nama terdefinisi berputar atau lebih dalam dari 8 tingkat. **Batas:** satu sel ≤ 800.000 (`MAKS_BEBAN_PER_RUMUS_IMPOR`; cukup untuk `INDEX(GPP!A2:Z10001,MATCH(…,GPP!A2:A10001,0),26)` ±606 ribu dan `VLOOKUP` ke GPP 40 kolom ±742 ribu, masing-masing +2–3,5 detik), jumlah ≤ 6.000.000 (`MAKS_BEBAN_RUMUS_IMPOR`; dikalibrasi saat mesin tenang: 1 satuan 3,2–5,3 µs untuk templat lazim, jadi berkas terberat yang lolos ±36 detik hitung + taksir ±3 detik; kelas yang per satuannya lebih mahal saat mesin sibuk (3,2–10,5 µs, tabel R3/D1) bisa lebih lama, terukur review R4: 39 sel `TEXTJOIN` atas 9.000 baris angka ±43 detik CPU pada 5,97 juta, masih di bawah 60 detik); penaksiran berhenti begitu batas terlewati. Lewat batas atau memakai fungsi di luar daftar → 422 "Rumus di sheet GPP/TK terlalu berat untuk dihitung atau memakai fungsi di luar daftar yang didukung. Tempel sebagai nilai (Paste Values), lalu unggah ulang." Pesan baris/kolom tetap menang atas pesan rumus (urutan seperti sebelum CR-181). Teks rumus diurai dengan pengurai kalkulator sendiri (`Calculation::parseFormula` pada kalkulator tersendiri) supaya taksiran tidak menyimpang dari yang akan dikerjakan. **Perubahan perilaku yang disengaja (pagar masukan, bukan perubahan nilai):** berkas yang rumusnya melewati anggaran kini 422; sebelumnya berakhir 500/timeout di server berbatas 60 detik (legacy berbatas 300 detik mungkin sempat menghitungnya). **Yang ditolak walau murah dihitung — admin harus menempel sebagai nilai:** `TEXT` dengan format dari sel rumus yang hasilnya pasti lebih dari 255 karakter (mis. format 32.000 `0` hasil `REPT`; tidak bisa dibuat di Excel, review R5 v4); `CONCAT`/`TEXTJOIN` atas rentang panjang di workbook yang memuat satu teks panjang (mis. `_xlfn.CONCAT(GPP!$D$2:$D$10001)` dengan satu sel 500 huruf: tiap sel rentang ditaksir seukuran teks terpanjang workbook, jadi ±5 MB > 4 MB, padahal hasil nyatanya kecil; review R4 P2, dicatat, tidak dimodelkan karena tidak lazim di slip); rumus berujukan workbook eksternal yang diikuti bagian berat atau fungsi di luar daftar (mis. `IF(FALSE,[1]Sheet1!A1,0)+INDIRECT("C2")`: kalkulator berhenti di rujukan eksternal dan memakai nilai tersimpan, tetapi taksiran tetap menagih sisa rumus); rumus dengan fungsi di luar daftar putih walau sederhana (mis. `NETWORKDAYS`, `FREQUENCY`, `MODE`, `TEXTSPLIT`), `INDIRECT`/`OFFSET` sekecil apa pun, kriteria/nilai cari wildcard berantai yang ditaksir terburuk walau pencocokannya gagal cepat (mis. 3 sel `MATCH("*a*a*a*a*a*a*a*a*a*a*c",GPP!B2:B10001,0)` atas teks 30 huruf: ±3,7 detik di main tetapi ditolak, karena taksiran mengikuti kasus `.*` berantai yang ±2,7 ms per sel; jarang di slip, diterima reviewer sebagai trade-off konservatif), `A1:INDEX(…)`, `REPT` dengan jumlah ulang dari sel (mis. `REPT("0",18-LEN(A2))`), dan rentang raksasa di cabang `IF` yang tidak terpakai (taksiran menghitung semua cabang). Rujukan 3D dan rumus tidak terurai dulu mendapat "Berkas tidak dapat dibaca", sekarang pesan rumus. Berkas yang diterima: nilainya identik dengan sebelum CR-181 (dijaga `PembacaExcelSlipAnggaranRumusTest`, dibandingkan dengan kalkulator langsung) |

Angka ukur (PHP 8.4, PhpSpreadsheet 5.10, berkas uji sintetis; "PHP" = kenaikan puncak `memory_get_peak_usage`, "RSS" = puncak
`ru_maxrss` proses yang hanya memuat berkas itu):

| Berkas | Sebelum CR-177 | Sesudah |
|---|---|---|
| Template resmi terisi penuh: 10.000 baris GPP 26 kolom + TK 10 kolom = 360.036 sel; berkas 1,5 MB, isi 12,4 MB; 780.461 elemen + 440.502 atribut (bobot 1.661.465) | dibaca ±8 detik, PHP +214 MB, RSS 612 MB | sama, ditambah pindai ±1 detik (PHP +0,1 MB) |
| Seperti di atas + 30 kolom tambahan di GPP = 660.066 sel; isi 22,1 MB | dibaca ±16 detik, PHP +338 MB | ditolak (sel), PHP +0,1 MB |
| Sel di XFD1 + 10.000 baris data (berkas < 20 KB) | fatal memori (±163 juta iterasi sel) | ditolak (kolom, sesudah muat), PHP +5 MB |
| 250.000 baris data × 2 sel | dimuat penuh ratusan MB, baru ditolak | ditolak (sel), PHP +0,1 MB |
| 300.000 `<row>` tanpa `r` × 2 sel (berkas < 200 KB) | dimuat penuh, PHP +344 MB, baru ditolak | ditolak (sel), PHP +0,1 MB |
| 3,5 juta elemen kosong di luar sel (berkas < 200 KB) | diterima; PHP +20 MB tetapi RSS ±900 MB | ditolak (struktur), PHP +0,1 MB |
| Tepat di batas bobot: 3.200.300 elemen kosong, atau 1.066.000 elemen ber-atribut | diterima | diterima; RSS 839 MB / 802 MB |
| 10.001 × 39 = 390.039 sel teks pendek `t="s"` (di dalam semua anggaran; berkas 1,1 MB) | diterima; PHP +258 MB, RSS 925 MB | sama (kasus terberat yang lolos; dasar syarat `memory_limit` 512M) |
| GPP dan TK menunjuk part yang sama, 120.000 sel | kedua salinan di memori sekaligus, PHP +131 MB | ditolak saat part diminta untuk sheet kedua |
| 1.000 `<tablePart>` + relasi sheet panjang (berkas 14 KB) | dimuat 157 detik | ditolak (struktur) |
| Satu shared string 10.000 huruf dirujuk 5.000 sel (berkas belasan KB) | diterima, 50 MB salinan; versi 32.767 huruf × 400 ribu sel +1,4 GB | ditolak (struktur) |
| Rumus shared 10.000 huruf × 5.000 sel turunan | diterima; versi besar fatal saat muat | ditolak (struktur) |
| 1.000 `<col min="1" max="16383">` (berkas 7 KB) | dimuat 16,5 detik | ditolak (struktur) |
| `<col min="5" max="2">` | perulangan pemuat tidak berhenti → fatal memori | ditolak (struktur) |

Angka ukur anggaran rumus BB-12 (PHP 8.4, PhpSpreadsheet 5.10; mesin dev, satu proses ukur; mesin dipakai sesi lain,
beban CPU tercatat 5–50%, jadi angka waktu hanya untuk dibandingkan satu sama lain). "Waktu hitung" = hanya
`getCalculatedValue` sel rumus itu.

Per kelas, satu sel atau satu kolom rumus (rentang merujuk sheet 10.000 baris):

| Rumus | Beban per sel | Waktu hitung per sel | Per satuan beban |
|---|---|---|---|
| `=C2` | 16 | 56 µs | 3,5 µs |
| `=C2-D2` | 24 | 87 µs | 3,6 µs |
| `=ROUND(IF(C2>0,C2*0.05+D2*0.1-E2,0),0)` | 70 | 330 µs | 4,7 µs |
| PPh progresif `ROUND(IF(…IF(…IF(…))),0)` 154 karakter | 168 | 600 µs | 3,6 µs |
| `IF` bertingkat 7 | 173 | 840 µs | 4,9 µs |
| 20 suku `C2+D2+…` | 169 | 697 µs | 4,1 µs |
| `=TEXT(A2,"000000000000000000")` | 27 | 174 µs | 6,4 µs |
| `=SUM($C$1:$C$10000)` | 26.715 | 146 ms | 5,5 µs |
| `=SUM($C$1:$Z$10000)` (24 kolom) | 448.382 | 2,1 detik | 4,7 µs |
| `=SUBTOTAL(9,$C$1:$C$10000)` | 70.053 | 350 ms | 5,0 µs |
| `=MAX($C$1:$C$10000)` | 121.160 | 653–688 ms | 5,4–5,7 µs |
| `=MATCH(-1,$A$1:$A$10000,0)` | 121.168 | 549 ms | 4,5 µs |
| `=VLOOKUP(-1,$A$1:$C$10000,2,0)` | 63.394 | 397 ms | 6,3 µs |
| `=COUNTIF($C$1:$C$10000,35)` | 171.164 | 945 ms | 5,5 µs |
| `=SUMIF($C$1:$C$10000,35,$D$1:$D$10000)` | 302.311 | 1,46 detik | 4,8 µs |
| `=SUMPRODUCT($C$1:$C$10000,$D$1:$D$10000)` | 242.307 | 1,22 detik | 5,0 µs |
| `=SUM($C$1:$C$10000*2)` (operator atas larik) | 53.383 | 158 ms | 3,0 µs |
| `=SUMPRODUCT(($C$1:$C$10000>5)*($D$1:$D$10000))` | 184.542 | 987 ms | 5,3 µs |
| `=SUM($C$1:$C$500*TRANSPOSE($C$1:$C$500))` (matriks 500 × 500) | 261.609 | 201 ms, PHP +27 MB | 0,8 µs |
| `=SUMPRODUCT($C$1:$C$316*TRANSPOSE($C$1:$C$316))` | 118.195 | 146 ms | 1,2 µs |
| `=SUM(MATCH($A$1:$A$500,$A$1:$A$500,0))` (nilai cari larik) | ±390 ribu | 913 ms | 2,3 µs |
| `=MAX($C$1:$Z$10000)` (24 kolom) | ±1,63 juta | 5,9 detik | ditolak (per sel) |
| `=SUM($C$1:$C$1000*TRANSPOSE($C$1:$C$1000))` (matriks 1.000 × 1.000) | ±1,09 juta | 0,8 detik, PHP +100 MB | ditolak (per sel) |
| `=SUM(MATCH($A$1:$A$1000,$A$1:$A$1000,0))` | ±2,1 juta | 8,1 detik | ditolak (per sel) |
| `=SUM(GPP!$C$2:$C$10001*1*1…)` 400 operator | ±4 juta | ±8 detik | ditolak (per sel) |
| `=SUMPRODUCT(LEN(GPP!$B$2:$B$10001&REPT("x",30000)&""))` | ±1,2 juta | (fatal memori 512M sebelum larik ditaksir) | ditolak (per sel) |
| `=SUM(GPP!J2:J1048576)` | lewat batas per sel | (313 detik lalu fatal memori sebelum CR-181) | ditolak < 0,1 detik |

Daftar putih fungsi, diukur ulang pada review R2 (mesin tenang, tanpa proses PHP lain; tiap baris = waktu
`getCalculatedValue` dibagi beban taksiran). Semua fungsi daftar putih diukur dalam empat bentuk; satu fungsi baru boleh
masuk daftar hanya sesudah diukur dengan cara yang sama:

| Bentuk yang diukur | Fungsi | Per satuan beban |
|---|---|---|
| Satu nilai per sel, nilai wajar (2.000 sel per fungsi) | `ROUND`, `ROUNDUP`, `ROUNDDOWN`, `INT`, `TRUNC`, `ABS`, `MOD`, `CEILING`, `FLOOR` | 3,3–4,3 µs |
| | `IF`, `IFS`, `IFERROR`, `IFNA`, `AND`, `OR`, `NOT`, `TRUE`, `FALSE`, `NA` | 3,0–4,5 µs |
| | `SUM`, `COUNT`, `COUNTA`, `COUNTBLANK`, `AVERAGE`, `MAX`, `MIN` | 2,4–3,4 µs |
| | `TEXT`, `VALUE`, `LEFT`, `RIGHT`, `MID`, `LEN`, `TRIM`, `UPPER`, `LOWER`, `PROPER` | 3,2–4,9 µs |
| | `CONCATENATE`, `CONCAT`, `&`, `SUBSTITUTE`, `REPLACE`, `REPT` | 2,9–3,9 µs |
| | `DATE`, `YEAR`, `MONTH`, `DAY` | 3,9–4,4 µs |
| | `ISBLANK`, `ISNUMBER`, `ISTEXT`, `ISERROR`, `ISNA`, `ROW`, `COLUMN`, `ROWS`, `COLUMNS` | 2,4–4,3 µs |
| | `SUMPRODUCT`, `SUBTOTAL`, `COUNTIF(S)`, `SUMIF(S)`, `AVERAGEIF(S)` atas 3 sel sebaris | 2,3–3,6 µs |
| | `INDEX`, `MATCH`, `VLOOKUP`, `HLOOKUP` ke referensi 17 baris; larik literal `{…}` | 1,7–3,3 µs |
| Fungsi R3 (review R3 butir d; mesin sibuk 33–100%, jadi dibandingkan dengan acuan di run yang sama: `=GPP!C2` 5,1 µs, `SUM` 10.000 baris 6,7–7,8 µs, `MAX` 10.000 baris 5,0–6,8 µs, `VLOOKUP` 10.000 baris 7,1–9,2 µs) | `SEARCH`, `FIND` (2.000 sel, nilai wajar) | 6,2–10,5 µs (acuan 5,1; `IFERROR(SEARCH(…tidak ada…))` 10,5) |
| | `DATEDIF`, `EDATE`, `EOMONTH` (2.000 sel; masa kerja dari `DATE(VALUE(MID(NIP…)))`) | 5,0–7,0 µs (acuan 5,1) |
| | `LOOKUP` dua vektor 2.500 / 5.000 / 10.000 baris (kelas sedang) | 3,8–5,2 µs (`VLOOKUP` 8,7) |
| | `XLOOKUP` tepat dan tanpa hasil, 2.500 / 5.000 / 10.000 baris (umum); `match_mode` 2; search_mode −1 | 3,2–4,4 µs (`MAX` 5,0–6,8) |
| | `LARGE`, `SMALL`, `MEDIAN`, `RANK`, `RANK.EQ` atas 2.500 / 5.000 / 10.000 baris (umum, luas × 3) | 3,4–6,5 µs (`MAX` 5,0–6,8) |
| | operand teks 32.767 huruf: `SEARCH`, `FIND`, `DATEDIF`, `EOMONTH`, `XLOOKUP`, `LOOKUP`, `LARGE` | 0,2–3,4 µs |
| Fungsi D1 (R4; mesin sibuk 50–57%, acuan di run yang sama: `=GPP!C2` 6,4 µs, `SUM` 10.000 baris 7,8 µs, `SUMIFS` 10.000 baris 8,4 µs) | nilai wajar (2.000 sel): `MROUND`, `PRODUCT`, `N`, `POWER`, `SQRT`, `SIGN`, `ISERR`, `ISLOGICAL`, `EXACT`, `DAYS`, `WEEKDAY`, `TODAY`, `NOW`, `TEXTJOIN`; `MAXIFS`/`MINIFS` ke referensi 17 baris | 3,4–8,4 µs |
| | nilai ekstrem (500 sel): `MROUND(1E+300,7)`, `PRODUCT(1E+300,1E+300)`, `POWER(10,300)`, `SQRT(1E+300)`, `DAYS(2958465,1)`, `WEEKDAY(2958465,17)`, `EXACT` dua teks 30.000 huruf | 0,02–10,2 µs (`DAYS`/`WEEKDAY` ekstrem ±1,5× acuan, ±200 µs per sel) |
| | rentang 10.000 baris: `PRODUCT` (umum), `MAXIFS`/`MINIFS` (berkriteria), `TEXTJOIN`, `MROUND`/`N`/`WEEKDAY`/`DAYS` per elemen di dalam `SUM`, `EXACT` di dalam `SUMPRODUCT` | 2,8–7,8 µs |
| | operand teks 32.767 huruf: `EXACT`, `N`, `ISERR`, `ISLOGICAL`, `TEXTJOIN`, `MAXIFS`, `DAYS`, `WEEKDAY`, `MROUND`, `SQRT` | 0,0–0,4 µs |
| Nilai ekstrem (500 sel per rumus) | angka 1E+300, jumlah digit ±300 dan 1 miliar, pembagi 1E-300, tanggal dan bagian tanggal 1E+15, `LEFT`/`MID`/`RIGHT` 2 miliar huruf, `IFS` 10 syarat, nomor `INDEX`/`SUBTOTAL` 1E+15, format `TEXT` 108 digit | 2,4–4,8 µs |
| | kriteria dan nilai cari 20 pasang `*?` atas teks 18 huruf | 1,5–2,4 µs |
| Rentang 10.000 baris × 1 kolom (3 sel per rumus) | `SUM`, `COUNT`, `COUNTA`, `AVERAGE`, `AND`, `OR`, `ROWS`, `COLUMNS`, `INDEX`, `TRANSPOSE` | 4,6–5,2 µs |
| | `MAX`, `MIN`, `COUNTBLANK`, `SUMPRODUCT` (dua rentang, dan hasil operator) | 4,0–4,7 µs |
| | `SUBTOTAL` (9, 4, 1) | 2,4–4,2 µs |
| | `COUNTIF` (angka, pembanding, sel, `*teks*`, `teks*`), `SUMIF`, `AVERAGEIF` | 4,4–5,0 µs |
| | `COUNTIFS`, `SUMIFS`, `AVERAGEIFS` (dua rentang) | 4,0–5,4 µs |
| | `MATCH` tipe 0 dan 1 (angka, teks, wildcard), `VLOOKUP` tepat dan hampiran, `INDEX`+`MATCH` | 3,6–5,3 µs |
| | fungsi per elemen di dalam `SUM`/`SUMPRODUCT` (`IF` … `COLUMN`, 37 fungsi) | 2,2–3,9 µs |
| | `CONCATENATE` dan `REPT` atas larik (ditagih menurut byte hasil) | 0,8 µs |
| Operand teks 32.767 huruf (200 sel per rumus; beban sudah termasuk tambahan teks panjang) | semua fungsi teks, pembandingan `=`/`>`, `IF`, `MATCH`, `VLOOKUP`, `HLOOKUP`, `INDEX`, `SUBSTITUTE`, `REPLACE` | 0,1–1,6 µs |
| Kriteria wildcard berantai atas 1.000 sel teks 30 huruf `aaa…ba` | 1–2 bintang (`*a*b`, `*a*a*b`) | 3,9–4,5 µs |
| | 3–5 bintang | 0,4–1,8 µs |
| | 11 bintang, `COUNTIF(S)`/`SUMIF(S)`/`AVERAGEIF(S)`/`MATCH` tipe 0 (±2,7–3,0 detik per sel rumus) | 2,5–4,9 µs |
| | pola yang sama pada `VLOOKUP`, `HLOOKUP`, `MATCH` tipe 1, operator `=` (tanpa wildcard) | 3,7–6,6 µs |

Yang ditemukan pengukuran ini dan ditutup: kriteria 11 bintang sebelumnya ditaksir sama dengan kriteria biasa (±380 µs
per satuan untuk `COUNTIF`, ±1.200 untuk `MATCH`), dan `SUM({1,2;3,4}*2)` ±11 µs per satuan sebelum larik literal ditagih.

Templat utuh (GPP 26 kolom + TK 10 kolom, NIP teks; satu proses per berkas, 512M, batas 90 detik; "CPU" = waktu CPU
proses = muat + taksir + hitung, getrusage). Diukur ulang pada review R3 di jendela tenang yang diatur reviewer: tanpa
proses PHP lain, beban mesin di awal tiap proses 4–80% oleh proses non-PHP (catatan per berkas di harness). Di jendela
itu memuat saja (templat tanpa rumus, `polos_10k`) 13,3–14,0 detik CPU, ±1,5× lebih lambat daripada run tenang Fable (8,7–9,3),
jadi angka di bawah adalah batas atas; R3 = main + biaya taksir (±0,3–3 detik). Kolom "Kode" = nama berkas korpus reviewer.

| Templat (kode) | Beban taksiran | CPU main | CPU R3 | Hasil R3 |
|---|---|---|---|---|
| 10.000 baris tanpa rumus (`polos_10k`, acuan muat) | 0 | 13,3 detik | 14,0 detik | diterima |
| 10.000 baris, satu kolom PPh progresif (`pph_10k`) | 1.769.896 | 17,4 detik | 16,3 detik | diterima |
| 10.000 baris, `XLOOKUP` per baris ke referensi 17 baris (`xl17_10k`) | 1.330.000 | 16,4 detik | 18,7 detik | diterima |
| 10.000 baris, `LOOKUP` per baris ke referensi 17 baris (`lk17_10k`) | 1.290.000 | 16,8 detik | 22,5 detik | diterima |
| 10.000 baris + rekap `MEDIAN`/`LARGE`/`SMALL`/`RANK.EQ` atas kolom bersih (`stat_10k`) | 564.658 | 15,2 detik | 19,2 detik | diterima |
| 10.000 baris, masa kerja `DATEDIF` + `EOMONTH` + `SEARCH` nama, PPh, TK (`mk2pph_10k`) | 4.379.888 | 32,7 detik | 33,3 detik | diterima |
| 10.000 baris, 6 kolom `ROUND`/`IF`/`SUM` baris (`r6_10k`) | 4.200.000 | 27,8 detik | 31,5 detik | diterima |
| 9.999 baris, 3 kolom + PPh + baris total `SUM` (`K6_9999`) | 4.401.147 | 30,4 detik | 32,1 detik | diterima |
| 10.000 baris, `VLOOKUP` ke referensi 200 baris (`vl200_10k`) | 4.880.000 | 37,0 detik | 37,2 detik | diterima |
| 9.999 baris, gabungan 3 kolom + PPh + TK + nama + teks + `VLOOKUP` seluruh GPP + total (`L5_9999`) | 5.106.231 | 40,5 detik | 44,0 detik | diterima |
| 10.000 baris, `VLOOKUP` lewat nama ke referensi 200 baris + kolom tarif (`nama200_10k`) | 5.320.000 | 44,1 detik | 46,6 detik | diterima |
| 10.000 baris, `INDEX`/`MATCH` ke referensi 200 baris (`im200_10k`) | 5.679.992 | 38,8 detik | 40,9 detik | diterima |
| 10.000 baris, 8 kolom `ROUND`/`IF`/`SUM` baris (`r8_10k`) | 5.760.002 | 36,6 detik | 40,4 detik | diterima |
| 5.000 baris, 6 kolom + PPh + `SUMIF`/`COUNTIF` 17 kelas + `LEFT`/`MID` + total (`L4_5000`) | 5.796.634 | 33,1 detik | 35,3 detik | diterima |
| 10.000 baris, 6 kolom + PPh (`r6pph_10k`) | 5.969.896 | 35,0 detik | 36,6 detik | diterima (terberat yang lolos) |
| 10.000 baris, 6 kolom + PPh + 2 kolom TK (`r6pphtk_10k`) | 6.449.896 | 37,3 detik | — | **ditolak (jumlah)**: templat lazim; admin menempel sebagai nilai (Paste Values) sebagian kolom rumus, lalu unggah ulang |
| 5.000 baris, 6 kolom + PPh + TK + masa kerja + `SEARCH` + `XLOOKUP` + total (`L7_5000`) | 6.426.626 | 39,1 detik | — | ditolak (jumlah) |
| 5.000 baris, templat gabungan reviewer (`K4_5000`) | 6.956.634 | 39,8 detik | — | ditolak (jumlah) |
| 9.999 baris, 6 kolom + PPh + 2 kolom TK + baris total (`K1_9999`) | 7.410.846 | 45,2 detik | — | ditolak (jumlah) |
| 10.000 baris, 8 kolom + PPh + TK (`L1_10000`) | 8.009.898 | 52,3 detik | — | ditolak (jumlah) |
| 10.000 baris, 6 kolom + PPh + TK + masa kerja `DATEDIF`/`EOMONTH`/`SEARCH` (`mk2_10k`) | 8.579.888 | 55,7 detik | — | ditolak (jumlah) |
| 2.000 baris, `RANK` per baris atas kolom bersih (`rk_2000`) | 21.006.000 | 73,9 detik | — | ditolak (jumlah) |
| 10.000 baris, `SUMIF` + `COUNTIF` ke referensi 200 baris (`si200_10k`) | 30.860.000 | fatal 90 detik | — | ditolak (jumlah) |
| templat `L6_*` (2.000–10.000 baris; satu sel `SUM(FREQUENCY(…))`) | tak hingga | 9,8–53,9 detik | — | ditolak (fungsi di luar daftar putih) |

Kriteria "lolos ±40 detik" dibaca terhadap muat ±9 detik (run tenang Fable): pada jendela R3 muat sendiri ±14 detik, sehingga
`L5_9999` dan `nama200_10k` tercatat 44–47 detik; pada run tenang Fable keduanya 36,2 / 37,2 detik. Per satuan beban
(CPU dikurangi muat dan taksir, dibagi beban) templat yang diterima 3,8–6,8 µs; `VLOOKUP` lewat nama ±1,2× `VLOOKUP`
biasa, masih di dalam rentang itu, jadi bobot kelasnya tidak disetel ulang.

Dasar ukur suku kuadratik dan pengali (satu pemanggilan, nilai terkecil dari tiga putaran; satu kolom 2.500 / 5.000 /
10.000 baris): `SUM` 21 / 55 / 146 ms; `SUBTOTAL` 36 / 128 / 353 ms; `MAX` 42 / 169 / 653 ms; `MATCH` 53 / 160 / 549 ms;
`COUNTIF` 121 / 305 / 945 ms; `SUMIF` dua rentang 163 / 458 / 1.459 ms; `SUMPRODUCT` dua rentang 86 / 334 / 1.223 ms.
Bagian linear ±6,5 µs per sel (`COUNTIF` ±34 µs, `SUMIF` ±18 µs rata-rata kedua rentangnya, `SUBTOTAL` ±11 µs); yang
berbeda adalah suku kuadratik menurut jumlah baris. Faktor kolom: 24 kolom × 10.000 baris, suku kuadratik `SUM` dan `MAX`
±7× satu kolom (rumus memakai (kolom + 1) / 2). Operator atas larik 10.000 elemen ±11–35 ms per operator (1–3,5 µs per
elemen); matriks hasil siaran ±0,8 µs dan ±0,1 KB per elemen, ditambah baris × elemen × ±2,8 nanodetik bila diratakan
fungsi selain kelas murah. `MATCH`/`VLOOKUP`/`LOOKUP` dengan nilai cari larik 1.000 elemen ke tabel 1.000 baris: 8,1 /
5,9 / 2,6 detik (tumbuh ±pangkat tiga), sedangkan `COUNTIF`, `SUMIF`, `INDEX`, `LARGE`, `RANK` dengan argumen kedua larik
tidak memperbanyak panggilan (20–64 ms). `DSUM` 5.000 baris × 4 kolom 3,8 detik saat mesin sibuk (±25 satuan per sel).

Alasan angka batas (keputusan reviewer R3): pada 6.000.000 satuan, templat lazim terberat yang lolos (`r6pph_10k`,
`r8_10k`, `L4_5000`, `im200_10k`) selesai 35–41 detik CPU di jendela R3 (36–40 detik pada run tenang Fable), di bawah batas
request 60 detik (README-deploy §1) dengan ruang untuk mesin yang sedang sibuk; batas 4.500.000 (R2) memotong di ±26 detik
dan menolak 14 templat lazim. Konsekuensi yang diterima: templat seperti `r6pphtk_10k` (37 detik di main) ditolak karena
6,45 juta. Batas per sel 800.000 cukup untuk `INDEX(GPP!A2:Z10001,MATCH(…),26)` (±606 ribu) dan `VLOOKUP` ke GPP 40
kolom (±742 ribu), masing-masing +2–3,5 detik, dan menahan memori satu larik (±0,1 KB per elemen hasil operator, ±0,55 KB
per baris rentang satu kolom, ±0,15 KB per sel rentang lebar) di bawah ±120 MB, masih di dalam `memory_limit` 512M bersama
puncak muat; `MAX`/`MATCH`-larik raksasa (1,4–2,1 juta) tetap ditolak. Biaya taksiran sendiri: ±0,3–0,5 detik untuk menyisir sel templat penuh tanpa
rumus, ditambah ±35–130 mikrodetik per sel rumus yang perlu diurai (rumus tanpa `:`, `[`, `#`, `{`, nama, `REPT`, atau
fungsi dinamis tidak diurai). Ujung ke ujung lewat `PembacaExcelSlip` (uji opt-in `RUN_VOLUME_TEST=1`,
`testTemplatPenuhDenganKolomRumusDiBawahAnggaran`): templat penuh 10.000 baris + 20.000 sel rumus `SUM` dibaca 13,9–19,3
detik (dua kali ukur, yang kedua saat mesin dipakai proses lain), puncak memori PHP +245 MB.

PDF slip (`Slip/PdfSlipGaji`, view `pdf/slip_gaji`, port `print/cetak.php` @771f8b4, bagian TK @0cf7e67) — keputusan reviewer CR 20-10:

| # | Butir | Keputusan |
|---|---|---|
| PDF-1 | Logo kop | `web_config` `logo_kementerian_pdf` (kiri) / `logo_wonderful_pdf` (kanan), ASSET_PATH relatif dari akar aset v2 `Config\Presensi::$akarAset` (bawaan `WRITEPATH . 'aset/'`, override `.env` `presensi.akarAset` tervalidasi). Di-resolve service lewat `Slip/KopSlip::resolveAset` (tolak `..`, path absolut, keluar akar); kosong / tidak ada / bukan PNG-JPEG → **logo bawaan repo** `app/Assets/Kop/` (CR-191; sebelumnya tanpa logo). Akar aset final ditetapkan saat cutover bersama G-09. **[CATAT] Kop seragam (keputusan Horii 24-11-2026, acuan gambar; CR-191):** kop slip lewat `App\Libraries\Pdf\KopResmi` — baris 1 nama kementerian dan baris 2 `pdf_header_nama_unit` (kosong → `SEKRETARIAT KEMENTERIAN`, CR-207 ikut legacy `Lsl_gaji.php:542`; isi kop hanya `web_config`, sama untuk semua pegawai) terpisah, alamat teks polos, garis tipis 1pt (CR-192) — menggantikan tata letak kop legacy slip; rincian di `Libraries/Kepegawaian/README.md` |
| PDF-2 | Baris "Dibuka: {waktu WIB}" | **[V2]** PRD §7.3.6 (legacy tidak punya); di bawah "Jakarta, {tanggal cetak}" di kolom QR; hanya bila slip sudah dibuka |
| PDF-3 | Nama instansi "adalah benar pegawai …" | `web_config` `nama_kementerian`; kosong → literal legacy [K] "Kementerian Pariwisata" (`print/cetak.php:201`; konstanta tunggal `App\Libraries\Pdf\KopDokumen::NAMA_INSTANSI_BAWAAN`, CR-066) |
| PDF-4 | QR | wajib gambar; keluaran bukan `<img>` (tanpa gd/imagick) → cetak gagal, token tidak dicetak sebagai teks (§7.3.6); tanpa token → tanpa QR (U-3) |
| PDF-5 | Logo bawaan v2 (katalog `web_config`: "kosong = logo bawaan v2", kontrak Fase 2) | **Tersedia sejak CR-191:** `app/Assets/Kop/logo-kementerian.png` dan `logo-wonderful-indonesia.png` (PNG palet tanpa transparansi), dipakai bila `web_config` kosong / tidak sah; deskripsi katalog disamakan ("kosong atau berkas tidak sah = logo bawaan v2"). Akar aset v2 final ditetapkan saat cutover bersama G-09 |
| PDF-8 | Kop Rekap Tukin lanskap | **[CATAT] Kop seragam (keputusan Horii 24-11-2026, acuan gambar; CR-191):** rekap sebelumnya tanpa kop; kini kop `KopDokumen::html(unit, satker)` lingkup (aturan sama dengan dokumen daftar F-09), `marginAtasKop` 40. Isi rekap tidak berubah |
| PDF-9 | Tata letak slip | **[CATAT] tata letak slip dirapikan (Horii 25-11-2026; CR-192):** judul "SLIP GAJI" tebal 11,5pt; identitas kiri 72% dan di kanan tiga kelompok terpusat: QR ±34 mm (`PdfSlipGaji::TINGGI_QR_PX`; sebelumnya ±45 mm), label **"Generated by SIMPEG v2"** ±2 mm di bawahnya (sebelumnya "Generated by SIMPEG" dalam kotak), lalu tanggal cetak + "Dibuka" ±4,5 mm di bawah label; kalimat "adalah benar pegawai …", Bulan/Tahun, "Menurut Rincian di bawah ini :" di kolom kiri langsung di bawah "Satuan Kerja" (**CR-193**, Horii 25-11-2026: dikembalikan dari selebar penuh, karena sesudah QR diperbesar blok selebar penuh menyisakan ruang kosong di bawah identitas; "Kementerian Pariwisata" muat satu baris, nama lebih panjang terlipat di kolom kiri tanpa menabrak QR); jarak antar-blok kepala seragam; supaya slip tetap satu halaman, jarak antar-bagian rincian dirapatkan seragam 6/6/3 px (dulu 10/10/5), tinggi baris rincian 1,35 (dulu 1,4), dan padding kotak luar 14 px (dulu 16) — dikunci test kasus terburuk (nama instansi, jabatan, unit, satker panjang + QR + "Dibuka"); kolom "Rp."/nominal baris selebar penuh sejajar dengan sisi potongan, termasuk ringkasan (kini diapit dua garis mendatar, bukan kotak ber-padding yang menggeser kolom); kolom setengah halaman 70|8|22 supaya "Rp." dekat ke angka; potongan bernilai nol ditulis "0" (bukan "- 0"), potongan bukan-nol tetap bertanda "-". Garis kop (semua PDF) satu garis tipis 1pt (`KopResmi::TEBAL_GARIS_PX`). Nilai, label rincian, urutan bagian, kalimat, isi QR, nama berkas, dan kontrak API tidak berubah |
| PDF-6 | Kaki halaman "Halaman x dari y" + username (pola CR-064 `DokumenPdf::TOKEN_HALAMAN`/`TOKEN_TOTAL`) | **Tidak dipakai** di slip [K] `print/cetak.php` @771f8b4 + PRD §7.3.6: slip satu halaman per pegawai dengan QR verifikasi; `PdfSlipGaji` tidak mengirim `kakiHtml` (keputusan reviewer CR 22-10-2026) |
| PDF-7 | Bagian B (TK) | [K] `print/cetak.php` @0cf7e67 `:274-277`, `:360-361`: tanpa baris "Pajak"/"Tunjangan Pajak"; "Jumlah Penghasilan"/"Jumlah Potongan" TK = `kotor` / `potongan` (sebelumnya + `tunj_pajak` / + `pajak`), sehingga Jumlah Penghasilan − Jumlah Potongan = TK Bersih bila data konsisten. CR-067 |

### Uang makan slip 5B (D-09a, MAKE-040)

Port `Lsl_gaji::getUangMakan` + `_getTarifUangMakan` legacy `0cf7e67` (`libraries/hr/Lsl_gaji.php:260-414`) [K], PRD 5B
§7.2. Aturan snapshot (kapan ditulis/dipertahankan) tetap `SlipGajiService::snapshotUangMakan` 5A, tidak diubah.

| Bagian | Kelas | Aturan |
|---|---|---|
| Hari dibayar (murni) | `Rekap/HariUangMakan` (folder murni baru `Presensi/Rekap`, dijaga `RekapMurniTest`) | Per tanggal bulan kalender kehadiran, dipotong hari ini WIB: libur/Sabtu/Minggu → lewati; tanggal TB → lewati, dan bila potongan TB bulan itu > 0 penanda TB melekat sampai akhir bulan (F5B-3; potongan 0 bila TB mulai setelah tanggal 1 di bulan itu, perpanjangan memakai `tgl_mulai` induk); cuti status 1 → lewati; konket `affect_tukin = 1` dibayar hanya `kategori = 13`; selain itu dibayar bila ada jam masuk **atau** jam pulang. Dipakai ulang rekap uang makan D-09b (F5B-2) |
| Tarif | `Slip/TarifUangMakan` | PPPK (`id_jenis_pegawai` 6, F5-24): mutasi jabatan `status = 1`, `jenis_jabatan = 1`, `tmtsk` ≤ tanggal 1 terbaru (seri → id terbesar [V2]) → `gol_pppk.uang_makan`; lainnya: KP `status = 1` `tmtsk` ≤ tanggal 1 terbaru → `trim(gol)` ∈ I..IV → `web_config` `uang_makan_gol_1..4` (dibaca langsung lewat `WebConfigService`, ubah nilai langsung berlaku); golongan lain ("IV/a"), tanpa baris, tarif kosong, PTT → 0. Tarif dikembalikan sebagai rupiah desimal apa adanya; total = `totalSen()` (tarif × hari dibulatkan setengah-menjauhi-nol ke sen, desimal eksak) |
| Sumber | `Slip/UangMakanSlipPresensi` (`Config\Presensi::$sumberUangMakan`) | Pegawai tidak ada → `null`; tarif ≤ 0 → `(0, 0, 0)` tanpa menghitung hari; selain itu `totalSen(tarif, hari)` (`tarifSen` = tarif dibulatkan ke sen, hanya informasi). Pemuat `hariDibayarBanyak()` = 5 SELECT tetap per 500 NIP (`riwayat_cuti`, `riwayat_tb` + `riwayat_tb_perpan`, `absen_ijin` status `V`, `dh_online`) + libur aktif |

**[CATAT] Q5B-24 — tarif `gol_pppk.uang_makan` tidak bulat sampai sen (keputusan Horii 28-10-2026)**

| v2 dipakai | Legacy [K] bagaimana (berkas:baris) | Gap |
|---|---|---|
| Ikut legacy: total = tarif × hari apa adanya, lalu dibulatkan **eksplisit** setengah-menjauhi-nol ke 2 desimal (sama dengan konversi ke kolom `gaji_pegawai.uang_makan` DECIMAL(14,2), DBV-023); hitungan desimal eksak dari string (`TarifUangMakan::totalSen`) | `(float) $gp['uang_makan']` (`Lsl_gaji.php:404`), `$result['total'] = $hari * $tarif` float (`:381`), ditulis ke `gaji_pegawai.uang_makan` (`:193`); pembulatan 2 desimal terjadi **implisit** di kolom DB | v2 deterministik. Pada tarif tepat setengah sen (`.xx5`) hasil legacy bisa selisih 1 sen dari v2 karena galat representasi float — gap diterima (test mengikuti hitungan eksak v2). Usulan awal M2 (galat → sumber `null`) **DITOLAK** Horii; tarif lebih dari 2 desimal tetap dicatat log warning tanpa nominal sebagai jejak data master |

Test: `tests/unit/Presensi/Rekap/{HariUangMakan,RekapMurni}Test.php`, `tests/Presensi/Slip/{TarifUangMakan,
UangMakanSlipPresensi,UangMakanSnapshotAsli}Test.php` (AC-D09a.1–09a.5). Test 5A yang menguji perilaku
`UangMakanBelumTersedia` (`UangMakanSnapshotTest`, `BukaSlipAtomikTest`) kini menyuntik sumber itu secara eksplisit.

### Laporan Tukin 5B (D-08, MAKE-041)

Port `list_lt`/`list_lt_il`, `laporan_tukin/{nip}` (`laporan_tukin_skp`), `laporan_tukin_us_skp`/`_il` legacy `0cf7e67`
[K] (`Presensi.php:76-635`, `L_presensi.php:3535-3627`, `:6510-7752`, `:11752-15450`).

| Bagian | Kelas | Aturan |
|---|---|---|
| Kalkulasi | `Laporan/KalkulasiLaporanTukin` | Satu kalkulasi rekap untuk layar per pegawai & rekap (K-1); `TukinDataService::siapkanBanyak` + `KalkulasiTukin::hitung` dipotong hari ini; galat per pegawai ber-`code`; data keterangan per batch |
| Penyesuaian (murni) | `Rekap/PenyesuaianTukin` | Baris status 1 yang mencakup bulan laporan; keterangan "Penyesuaian Tukin <alasan> <persen>% (sebelum potongan lain)." + TB/CLTN + daftar cuti; akhiran total PDF; `total_potongan` tidak diubah |
| Penanda tangan | `Rekap/PenandaTangan` (murni), `Laporan/PejabatPenandaTangan` | Enam kasus selalu dicetak (F5B-13); Plt status 1 tanggal cetak, tanpa Plh, deterministik (F2); konstanta unit F3 di `Config\Presensi` |
| Rekap & ekspor | `Laporan/RekapTukinService`, `Laporan/EksporTukinXlsx`, view `pdf/rekap_tukin` | Populasi periode Tukin; XLSX tata letak legacy; PDF berbatas (F5B-16); IL role 1 |
| Per pegawai | `Laporan/LaporanTukinService`, view `pdf/laporan_tukin_pegawai` | Akses F5B-7; PDF render legacy F5B-8 ("Rp." hanya konket kategori 13 yang dibayar aturan slip per bulan kalender) |
| Daftar | `Laporan/DaftarPegawaiTukinService` | Snapshot jabatan, paginasi server, `bulan_tersedia` |

**[CATAT] MAKE-041 — laporan Tukin v2 vs legacy (butir di luar F5B-n yang sudah ada di PRD)**

| v2 dipakai | Legacy [K] bagaimana (berkas:baris) | Gap |
|---|---|---|
| Per pegawai, pegawai dibuat pada hari terakhir periode (T-01): angka & tampilan ikut rekap — semua hari kerja TK, tanpa jam/konket/keterangan cuti (CR-083) | `laporan_tukin_skp` tanpa saringan `created_at`; rekap `:12209`, `:12283`, `:12346`, `:12383` | Tampilan konsisten dengan angka rekap |
| Per pegawai, pegawai baru tanpa TMT (`lewatiLoopHarian`): semua tanggal `di_luar_masa_kerja` tanpa jam/konket (CR-083) | `laporan_tukin_skp` tanpa blok pegawai baru; rekap `:12703-12710`, `:12739-12743` | Tampilan konsisten dengan angka rekap |
| Per pegawai, keterangan cuti tidak dicetak untuk T-01 / `lewatiLoopHarian` (CR-083) | Rekap membangun `arrKetCuti` di dalam loop dari cuti yang dimuat | Keterangan konsisten dengan rekap |
| Layar per pegawai memakai kalkulasi rekap (K-1) | `laporan_tukin_skp` per pegawai berbeda 4 aturan dari rekap (`L_presensi.php:6510-7752` vs `:11752-13492`) dan punya aturan TMT CPNS sendiri (`:7054-7078`, `:7302-7310`) | Angka layar = baris rekap **DH**; nilai SKP sebelum batas penilaian mengikuti rekap. Pegawai IL: layar bisa berbeda dari baris rekap IL (rekap IL tanpa aturan pegawai baru, CR-083) |
| Rekap role 3 dipaksa satker akun di server | Rekap hanya dibatasi di JS (`list_lt.php:262-264`), controller tanpa cek (`Presensi.php:491`) | Celah L5B-02 ditutup |
| Pegawai galat tetap tampil dengan `galat` | Satu galat menghentikan halaman | Rekap tidak gagal total |
| XLSX: ekstensi `.xlsx`, content type xlsx, judul "TOTAL POTONGAN", legenda "Terlambat" | `.xls.xlsx`, `application/vnd.ms-excel`, "POTONGGAN", "Telambat" (`:13306-13483`) | Salah ketik & nama berkas diperbaiki |
| Penanda tangan: jabatan dari `struktur_jabatan` periode aktif, urut `urutan`/id; definitif seri → NIP naik | `row_array` tanpa urutan, tanpa saring periode (`:12018-12140`) | Pilihan deterministik |
| Kop PDF per pegawai **berlogo, sumber data ikut legacy** (keputusan Horii 28-10-2026, Q5B-27). **[CATAT] Kop seragam (keputusan Horii 24-11-2026, acuan gambar; CR-191):** tata letak kini `App\Libraries\Pdf\KopResmi` (nama 12,5pt, unit 11pt, alamat 9pt, satu garis hitam tipis 1pt) menggantikan tata letak `MY_PDF_HEADER_UNIT` (dua garis); logo tidak ada/tidak sah → logo bawaan repo. Sumber data tetap: logo `web_config` `logo_kementerian_pdf` / `logo_wonderful_pdf` (unit 6: `satker.logo_uns`) dari akar aset `Config\Presensi::$akarAset`, nama kementerian & unit huruf besar; alamat & logo kanan ikut cabang legacy (unit ∉ {6, 7} ber-alamat unit → alamat unit; unit 6 + alamat satker → alamat + logo satker; selain itu alamat kementerian + logo wonderful) — `Laporan\KopLaporanTukin` | `MY_PDF_HEADER_UNIT` (`config/constants.php:257`) diisi `L_presensi.php:6512-6521` + `:7105-7116` (unit/satker 6/7 hard-code) | Usulan awal M5 (kop `KopDokumen` tanpa logo) **DITOLAK**. Id 6/7 lewat konstanta F3; G1/G2 ikut legacy (keputusan Horii 29-10-2026); [V2] logo satker tidak sah → logo wonderful |
| Nama berkas PDF per pegawai tanpa angka acak | `tukin_<nip>_<bulan>_<rand>.pdf` (`:7726-7728`) | Nama stabil |
| Bawaan `jenis_pegawai[]`: rekap `[1]` (PNS), daftar pegawai semua jenis | Rekap `jenis_pegawai` bawaan `'1'` (`hr/Presensi.php:645`, `:744`, `:853`, `:952`); daftar bawaan `'0'` = semua (`:411`, `:494`) — diverifikasi reviewer CR 28-10-2026 | Sama dengan legacy |
| `penyesuaian` dari tabel DBV-024 (persen bebas ±100) | NIP & periode hard-code (`:11755-11806`, `:6526-6560`) | Lihat [CATAT] F5B-14 PRD |

Test: `tests/unit/Presensi/Rekap/{PenandaTangan,PenyesuaianTukin}Test.php`, `tests/Presensi/Laporan/{RekapTukin,
LaporanTukinPegawai, RekapTukinXlsx, RekapTukinPdf, RekapTukinIl, PenandaTanganRekap, PenyesuaianTukinEfek,
DaftarPegawaiTukin, CakupanLaporan, RoleMatriksLaporan, RekapTukinVolume, KopLaporanTukin,
RoutePresensiLaporanKontrak}Test.php`.

**Uji paritas UP-1 (5B M7 MAKE-043):** `Laporan\ParitasRekapTukin` + `php spark presensi:paritas-tukin <legacy.xlsx>
<v2.xlsx> [--toleransi=0.01] [--csv=<path>] [--nip-penuh]` membandingkan XLSX rekap Tukin legacy (`laporan_tukin_us_skp`)
dengan `GET presensi/tukin/rekap/xlsx` per NIP (kolom TL..TB & total; keterangan tidak dibandingkan), hanya membaca dua
berkas, NIP tersamar bawaan. Prosedur lengkap: `backend/docs/progress/05-Presensi.md` "Prosedur paritas UP-1". Test
`tests/unit/Presensi/Laporan/ParitasRekapTukinTest.php`.

### Rekap kehadiran & uang makan 5B (D-09b, MAKE-042)

Port `Presensi::rekap` / `rekap_uma` / `rekap_uma_il` + `L_presensi::rekap` (`:415-810`), `rekap_full_xls`
(`:824-1436`), `rekap_uma` (`:2694-3212`) dan populasi `L_employee::get_all_pegawai_dh_spe`/`_il_spe` (`:6398-6775`)
legacy `0cf7e67` [K].

| Bagian | Kelas | Aturan |
|---|---|---|
| Klasifikasi (murni) | `Rekap/KlasifikasiKehadiran`, `Rekap/JadwalKerjaRekap` | Ringkas (ikut legacy, TB tidak diperiksa): cuti → konket (8 DL, 9 CT, 10 SKT, 13 LL = hadir, lain = tidak dihitung) → TK → hadir dengan TL (`> 60`, `30 < tl ≤ 60` & `psw > −60`, `0 < tl ≤ 30` & `psw > −30`; hanya masuk: `tl > 0`) dan PSW (`psw > 0`); `tidak_hadir` = cuti + DL + sakit + TK; kolom `tb` informasi. Grid harian: TB dulu, lalu sama; `weekend`/`libur` |
| Populasi | `Laporan/PopulasiRekap` | DH: status 1 atau (2 & `tmt_status >` awal), `DATE(created_at) ≤` akhir, jenis pegawai; jabatan berlaku `riwayat_mutasi_jabatan` jenis 1 `tmtsk ≤` akhir; pangkat `riwayat_kp` `tmtsk ≤` awal; urut kelas ↓, gol ↓, TMT pangkat ↑, satker ↑, NIP ↑; PPPK (jenis 6) yang punya jabatan memakai `gol_pppk` jabatan sebagai gol (kosong tetap kosong, tidak jatuh ke `riwayat_kp`), khusus DH juga `tmtsk` jabatan sebagai TMT (CR-178). IL: ⋈ `pegawai_mutasi_jabatan` jenis 2, `created_at ≤` awal. Rekap Tukin & Uang Makan DH tanpa pegawai populasi IL (CR-387; legacy menampilkannya di keduanya, jadi pada uji paritas mereka muncul sebagai `hanya_legacy`); Rekap Kehadiran tetap memuatnya |
| Lingkup | `Laporan/CakupanLaporan`, `Laporan/LingkupLaporan` | `unit_satker` `0`/unit/`sat_<id>`; role 3 dipaksa satker akun (unit bila tanpa satker, 403 bila keduanya kosong) — dipakai juga laporan Tukin M5 |
| Data | `Laporan/DataRekapBulan` | 3 SELECT per batch 500 NIP (cuti status 1, konket `V` semua `affect_tukin`, `dh_online`) + TB Fase 4 massal + libur aktif; presensi hanya dibaca untuk pegawai yang sudah ada sebelum bulan itu (Q5B-26) |
| Uang makan | `Laporan/RekapUangMakanService` | `UangMakanSlipPresensi::hariDibayarBanyak` (aturan slip F5B-2) → baris `{nip, tgl_absen}` |
| Ekspor | `Laporan/EksporRekapXlsx` (ringkas, harian); `Kepegawaian/Pegawai/EksporTabel` (uang makan) | Ringkas & harian: PhpSpreadsheet; NIP & tanggal teks eksplisit. **Uang makan (CR-183):** dua kolom teks, hanya header tebal, ditulis `EksporTabel::xlsx` (XML langsung lewat `ZipArchive`, sel `inlineStr`), keluar dari PhpSpreadsheet mengikuti preseden ekspor tabel Kepegawaian (ADR-032; lihat juga `docs/progress/04-Layanan.md`), tanpa ADR baru. Isi berkas sama (sheet "Rekap Uang Makan", header `NIP \| TGL_ABSEN`, baris seurut JSON). Uji volume opt-in `RekapUangMakanVolumeTest`, lingkup kementerian 5.000 pegawai × 22 hari = 110.000 baris: sebelum 14,6 detik / puncak 294 MB (di atas target 256 MB ADR-035), sesudah 3,1 detik / 160 MB; 15.000 pegawai (330.000 baris) sesudah 9,4 detik / 396 MB, di atas target tetapi masih di bawah `memory_limit` 512M (README-deploy). **Sisa (dicatat, tidak dikerjakan di CR-183):** target 256 MB ADR-035 tercapai sampai ±5.000–10.000 pegawai; di atas itu perlu penulis sheet bertahap (susunan baris dan XML sheet sekarang dibangun utuh) — kandidat CR lanjutan, menunggu angka populasi riil |

**[CATAT] MAKE-042 — rekap kehadiran & uang makan v2 vs legacy**

| v2 dipakai | Legacy [K] bagaimana (berkas:baris) | Gap |
|---|---|---|
| **Ringkas ikut legacy (keputusan Horii 28-10-2026, Q5B-25):** hari TB tidak diperiksa di ringkas — tetap melalui cuti → konket → presensi (praktis TK + tidak hadir bila tanpa presensi, hadir bila ada presensi); kolom `tb` hanya informasi jumlah hari TB. Grid harian memeriksa TB lebih dulu → kode `TB` | Layar `rekap` tidak mengenal TB (`L_presensi.php:642-810`) sehingga hari TB tanpa presensi = TK + tidak hadir; ekspor harian `rekap_full_xls` memeriksa TB lebih dulu (`:1087-1099`) | Usulan v2 awal (hari TB hanya di kolom `tb`, tidak masuk TK/`tidak_hadir`) **DITOLAK**. Dampak: pegawai TB tetap tampil TK & tidak hadir pada hari TB-nya (angka sama dengan legacy); kolom `tb` [V2] tambahan tidak mengurangi kolom lain |
| Jam kerja & puasa dari `web_config` F5-16 + `rentang_puasa` | Jam & Ramadan 2026 di-hard-code (`:614-622`, `:679-684`) | Sama selama nilai `web_config` sama; tahun lain ikut konfigurasi |
| **Ikut legacy (keputusan Horii 28-10-2026, Q5B-26):** presensi hanya dibaca bila pegawai sudah ada sebelum bulan itu — ringkas JSON/XLSX `DATE(peg.created_at) <= awal bulan` (`L_presensi.php:599`), grid harian `peg.created_at < awal bulan` (`:1053`); populasi tetap `DATE(created_at) ≤` akhir bulan | Sama: populasi `≤` akhir bulan (`L_employee.php:6412-6416`), kueri presensi `rekap` `:599` dan `rekap_full_xls` `:1053` (operator berbeda per fungsi) | Usulan v2 awal (presensi pegawai baru dihitung, pola F5B-2) **DITOLAK**. Dampak: pegawai yang dibuat setelah tanggal 1 tampil TK seluruh hari kerja di rekap kehadiran; pegawai dibuat tanggal 1 di atas jam 00:00 dibaca di ringkas tetapi tidak di grid harian. Rekap uang makan **tetap** F5B-2 (MAKE-040, di `main`) sehingga untuk pegawai baru kedua rekap berbeda |
| Hari libur = `hari_libur` status 1 (`HariLiburService`) | `hari_libur` tanpa saring status (`:461-473`) | Libur yang dinonaktifkan tidak lagi dihitung libur |
| XLSX dibangun server: ringkas (judul + 15 kolom), harian `.xlsx`, uang makan 2 kolom | Ringkas & uang makan: ekspor DataTables di browser; harian `.xls` Excel 97 bernama `laporan_tukin_<jenis>_<unit_satker>_<n-Y>.xls`, lalu HTML ikut terlampir di berkas (bug `:1431-1435`) | Format berkas modern, nama berkas `rekap_*`; bug lampiran HTML tidak di-port |
| Bawaan `unit_satker = 0`; role 3 tanpa satker → unit akun | Bawaan `sat_47` hard-code untuk role 1/4; role 3 tanpa satker bawaan satker pertama unitnya dan boleh memilih satker lain di unit itu (`Presensi.php:747-775`) | Lingkup role 3 lebih ketat (PRD 5B §7.3.6) |
| Bulan boleh sampai bulan berjalan (dipotong hari ini) | Daftar bulan 2020-07 s.d. bulan lalu, bawaan bulan berjalan (`Presensi.php:786-807`) | Bulan berjalan dapat dipilih eksplisit |
| Urutan populasi [K] + NIP naik sebagai penentu akhir; jabatan seri `tmtsk` → id terbesar | `array_multisort` tanpa penentu akhir (`L_employee.php:6607-6611`) | Urutan stabil untuk paginasi |
| Rekap uang makan IL memakai aturan slip (konket `affect_tukin = 1`, kategori 13 dibayar) | `rekap_uma_il` tanpa saring `affect_tukin` (`:3115`) | Sama dengan varian DH (F5B-2) |

Test: `tests/unit/Presensi/Rekap/KlasifikasiKehadiranTest.php`, `tests/Presensi/Rekap/{RekapKehadiran, RekapUangMakan,
RoleMatriksRekap}Test.php` (XLSX ringkas, harian, dan uang makan dibaca ulang di dua test pertama).

### Test

`tests/unit/Presensi/SlipGaji/` (tanpa DB; konvensi `tests/unit` untuk kelas murni, sama dengan CR-025):

```bash
cd backend && vendor/bin/phpunit --no-coverage tests/unit/Presensi
```
