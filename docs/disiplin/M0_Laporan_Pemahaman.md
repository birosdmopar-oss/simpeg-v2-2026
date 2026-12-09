# M0 — Laporan Pemahaman Modul Disiplin

| Butir | Isi |
|---|---|
| Dokumen | `docs/disiplin/M0_Laporan_Pemahaman.md`: laporan pemahaman **sebelum** dokumen skema DBV-501 dan sebelum koding (PRD §10 M0) |
| Acuan | PRD Modul Disiplin **v1.0** (`docs/disiplin/PRD_Disiplin.md`, BERLAKU 09-12-2026), `RINGKASAN_KEPUTUSAN.md`, prototipe v28 |
| Basis kode | `main` **`16c4d55`**, sudah di-merge ke `fitur/disiplin`. PRD disusun di `17d6cb0` |
| Disusun | 09-12-2026, pelaksana modul. Tanpa kode, tanpa migration |
| Status | **⛔ Menunggu persetujuan Sahisnu**: §4 (usulan atas butir [I]) dan §5 (rencana berkas bersama). Sesudah disetujui → M1: dokumen DBV-501 |

Tanda: **✔** sesuai / tetap, **↻** bergeser dan sudah diperbarui di PRD, **◻** usulan yang menunggu persetujuan.

## 1. Pemahaman ringkas

- **Apa:** satu alur kerja untuk PIC Disiplin menangani laporan/temuan pelanggaran disiplin ASN Kemenparekraf menurut SK Sesmen
  No. SK/116/2026. Alurnya 9 tahap: Registrasi → Verifikasi → Pemeriksaan → Analisis & Ketentuan → Keputusan → Penyampaian &
  Upaya Administratif → Eksekusi SDM → Eksekusi Keuangan → Penutupan. Ada juga jalur koreksi/pemulihan dan permohonan koreksi
  data oleh pegawai.
- **Siapa:**
  - **Pegawai** (role 2/6/7): Keputusan Saya, Koreksi Data, Notifikasi, Dashboard tersamar. Hanya PNS/CPNS/PPPK yang bisa menjadi
    terlapor (K-23).
  - **PIC Disiplin** dan **Petugas Biro Keuangan**: penugasan data di `dis_petugas`, bukan role baru. Kandidatnya akun role 2
    (K-19). Semua PIC melihat semua kasus (K-18). Biro Keuangan hanya membaca dan mengisi Tahap 8.
  - **Super Admin**: Pengaturan dan Jejak Audit. Tidak menangani kasus.
- **Yang tidak dibangun sekarang:**
  - jalur Kode Etik (K-3 = B);
  - I-DIS BKN, email, dan TTE BSrE (K-4, K-8, K-16);
  - tiga usulan backlog (K-6);
  - penegakan blokir di modul lain (K-12 = A: blokir hanya disimpan dan ditampilkan);
  - penulisan `penyesuaian_tukin` (K-27).
- **Yang dipakai ulang:**
  - master `jenis_hukdis`/`tingkat_hukdis`;
  - `RiwayatService` untuk riwayat hukdis;
  - `HariLiburService::tanggalLibur()`;
  - `audit_logs` lewat `BaseAuditableModel`;
  - Inbox v2 + push lewat `NotifikasiService::kirim()`, dengan `inbox.modul` ditambah `'disiplin'` (K-25);
  - `storageAdapter`, PDF, Excel, dan komponen `shared/ui`.
- **Urutan:** DBV-501 (dokumen → persetujuan → migration + seeder) → MAKE-503 fondasi → empat irisan (BE lalu FE) → MAKE-513
  QA dan PR ke `main`. Semuanya di branch `fitur/disiplin`. Test DB berjalan di CI.

## 2. Cek ulang rujukan `path:baris` (PRD) di `16c4d55`

Rentang `17d6cb0..16c4d55` berisi 7 commit (CR-242 History Pengajuan, CR-251 Tugas Belajar/Izin Belajar V5) dan **28 berkas, semuanya
frontend**. Tidak ada berkas backend, migration, atau dokumen yang dirujuk PRD yang berubah.

| Rujukan PRD | Hasil di `16c4d55` | |
|---|---|---|
| `2026-09-25-120000_CreateDiklatHukdisKonketTandaJasa.php:106-133` | DDL `tingkat_hukdis`/`jenis_hukdis` | ✔ |
| `2026-10-26-100400_CreateInboxNotifikasiFase4.php:102` | `chk_inbox_modul` ('cuti','tb','ib','pmk') | ✔ |
| `2026-10-26-100500_CreateDisiplinTicketFase4.php:17-18` | `disiplin_ticket` = rename `inbox` legacy | ✔ |
| `2026-11-16-100000_CreateHaloSimpegFase8.php:99-112` | DDL `support_officer` (`id_user` → `pengguna`) | ✔ |
| `AturanTrigger.php:41` | `riwayat_hukdis` → kode 13 (SIMAPI) | ✔ |
| `Config/MasterData.php:673-712` | entitas `tingkat-hukdis`, `jenis-hukdis` | ✔ |
| `Config/Services.php:372` | `riwayatService()` | ✔ |
| `Config/Routes.php:54-76` | grup `master` | ✔ |
| `RoutesHaloSimpeg.php:16-44` | grup `api/v1/halo-simpeg` | ✔ |
| `HukdisController.php:17-20` | `HukdisController extends BaseMasterController` | ✔ |
| `RiwayatServiceInterface.php:51` | `tambah(AuthContext, nip, jenis, data, berkas)` | ✔ |
| `Riwayat/Definisi/Hukdis.php:70-139`, `:87-98`, `:121-130` | `fields()`, `izin()`, `snapshot()` | ✔ |
| `HariLiburService.php:209` | `tanggalLibur(from, to)` | ✔ |
| `HitungLamaCuti.php:47`, `Presensi/Tukin/HariKerja.php:35` | `hariKerja(...)` | ✔ |
| `AuditLogModel.php:33`, `BaseAuditableModel.php:189` | `record(...)`, `writeAudit(...)` | ✔ |
| `PusatNotifikasiService.php:102`, `AntrePushPesan.php:54` | `ringkasan()`, `antreAkun()` | ✔ |
| `HaloSimpeg/PetugasService.php:57-245`, `HaloSimpeg/AksesTiket.php:60-183` | `daftar()`…`hapus()`, `kategoriAktif()`…`galatBalas()` | ✔ |
| `PetugasLayananService.php:70` | `adalahPic()` | ✔ |
| `ApiController.php:118`, `ApiException.php:22` | `respondSuccess()`, konstruktor | ✔ |
| `Pdf.php:28`, `EksporTabel.php:93`, `PenataLembar.php:153` | `renderer()`, `xlsx()`, `terapkan()` | ✔ |
| `DokumenLanjutan.php:368` | `kp(...)` (generator Daftar KP) | ✔ |
| `docs/fase3/MATRIKS_ROLE_MODUL_B.md:58` | `hr/rwy/hukdis/*` role 1, 3 | ✔ |
| `router/index.ts:172-205`, `nav.config.ts:145` | `router.beforeEach`, `const NAV` | ✔ |
| `shared/layouts/navBadge.ts:53-70` | `saringAksesApproval` di `:58-71` (`:53` = docblock) | ↻ `:58-71` |
| `RedesignShell.vue:211-213` | pemanggilan `saringAksesApproval(...)` pindah ke `:220` (CR-242) | ↻ `:220` |
| `notifikasi/routes.notifikasi.ts:30-42` | `wajibAksesApproval` pindah ke `:37-46` (CR-242) | ↻ `:37-46` |

Tiga rujukan ↻ sudah diperbarui di PRD v1.0.

## 3. Temuan cek kode (menambah PRD, tidak mengubah keputusan)

| ID | Temuan | Dampak / usulan |
|---|---|---|
| T-1 | `NotifikasiService::kirim(modul, idRwy, tipe, penerima, judul, isi, reasonNote, statusSumber, url)` menyimpan **satu baris `inbox` per (penerima, modul, `id_rwy`)**. Notifikasi berikutnya untuk pasangan yang sama menambah `inbox_msg` dan menandai `inbox` belum dibaca (`NotifikasiService.php:82-99`) | `id_rwy` = `dis_kasus.id`. Untuk koreksi data (N03/N12), `id_rwy` = `dis_koreksi_data.id`, dibedakan lewat URL. Satu kasus = satu utas notifikasi per penerima ◻ |
| T-2 | `inbox_msg.tipe` CHECK 1..4 (Diajukan/Keputusan/Perubahan/Tembusan; `SumberInboxLayanan.php:22`). `judul` ≤ 150, `isi` ≤ 500, `url` ≤ 255 dipotong otomatis | Pemetaan ◻: N03, N08 → 1 Diajukan; N06, N09, N10 → 2 Keputusan; N11, N12 → 3 Perubahan. `status_sumber` = nomor tahap kasus saat kejadian. Isi tanpa isi kasus (BPD-8). Skema `inbox_msg` tidak berubah |
| T-3 | `kirim()` melewati penerima yang sama dengan NIP pelaku (`service('authContext')->nip()`) dan penerima tanpa baris `pegawai` | Semua penerima katalog §7.12 ber-NIP. PIC yang juga terlapor tidak menerima notifikasinya sendiri, dan itu memang benar. Job harian (N11) berjalan tanpa sesi, sehingga NIP pelaku `null` dan semua penerima terkirim. Perilaku ini diuji di MAKE-508 |
| T-4 | Halaman Notifikasi memuat `inbox` lewat `SumberInboxLayanan` tanpa menyaring `modul` | Sesudah ALTER CHECK, notifikasi disiplin otomatis tampil di lonceng dan di halaman Notifikasi. `PusatNotifikasiService` tidak perlu diubah (sesuai K-25 = A) |
| T-5 | CR-242 menambah **History Pengajuan** (`GET notifikasi/pengajuan`, `PengajuanSayaService`): agregator riwayat self-service, biodata, dan usulan; **`riwayat_hukdis` tidak termasuk** | Riwayat hukdis yang ditulis modul tidak muncul sebagai "pengajuan" pegawai. Kasus disiplin juga bukan pengajuan, jadi tidak ditambahkan ke sana ◻ |
| T-6 | `inbox.id_jenis_layanan` diisi dari `JENIS_LAYANAN[modul] ?? null` | Untuk `'disiplin'` nilainya `NULL` (sama dengan cuti), sehingga `NotifikasiService` tidak perlu diubah |

## 4. Usulan atas butir [I] di PRD

Semua butir berikut berlabel [I] (inferensi penyusun). Usulan saya: **pertahankan seperti di PRD**, kecuali yang diberi catatan.
Butir skema (§7.1) diputus final di dokumen DBV-501.

| PRD | Butir [I] | Usulan |
|---|---|---|
| FD-01 | Opsi jalur Kode Etik di Tahap 2 tampil disabled + tooltip | Tetap ◻ |
| FD-05 | "Tugas Saya" = semua kasus aktif yang perlu ditindak, diurutkan menurut tenggat | Tetap ◻ |
| FD-17 | Snapshot atribut hukuman ke kasus saat Tahap 5 selesai | Tetap; dua lapis bersama K-5 = A ◻ |
| FD-29 | Petugas dikunci per akun (`id_pengguna`); satu akun satu baris per peran | Tetap; UNIQUE (`id_pengguna`, `peran`) di DBV-501 ◻ |
| FD-31 | Terlapor = `id_jenis_pegawai` 1 (PNS/CPNS) atau 6 (PPPK) | Tetap; nilai dicek ulang di seed `jenis_pegawai` saat DBV-501 ◻ |
| FD-33 | Jejak Audit = halaman baca `audit_logs` yang disaring ke entitas `dis_*` | Tetap ◻ |
| §6.1 | README kontrak dibekukan di `Controllers/Api/Disiplin` per task | Tetap ◻ |
| §6.1 | `DELETE pengaturan/petugas/{id}` hanya bila petugas belum pernah menangani kasus; selain itu 422 | Tetap ◻ |
| §6.3 | Snapshot terlapor (jabatan, unit, satker, pangkat, atasan) disalin ke kasus saat registrasi | Tetap ◻ |
| §7.1 | Rancangan tabel `dis_*` | Final di DBV-501 |
| §7.1 | `dis_upaya_administratif` 1:1 per kasus | **Catatan:** keberatan dan banding tidak terjadi berurutan pada satu keputusan (jenisnya mengikuti tingkat hukuman). 1:1 dipertahankan; bila keputusan diubah lewat upaya lalu disampaikan ulang, catatan baru dibuat lewat koreksi. Final di DBV-501 ◻ |
| §7.3 | Asal-usul bukti wajib bila pelapor anonim; uraian ≤ 2.000 karakter | Tetap ◻ |
| §7.3 | Nama atasan dari `pegawai_mutasi_jabatan.id_atasan_es_*` | Tetap; kolom dicek di DBV-501 ◻ |
| §7.5 | Pemetaan Tabel 1 → pasal di `Config\Disiplin::$tabelSatu` (konfigurasi kode, bukan tabel) | Tetap ◻ |
| §7.7 | Diktum dipotong ≤ 255 karakter, nomor kasus ditaruh di `keterangan` riwayat | Tetap ◻ |
| §7.7 | D9.1 daftar periksa rekonsiliasi opsional | Tetap ◻ |
| §7.9 | Angka dashboard < 5 ditampilkan `"<5"` | Tetap ◻ |
| §7.12 | N01, N02, N05, N07, N14 tidak dipakai | Tetap ◻ |
| §8 | Perubahan jabatan sesudah registrasi tidak mengubah kasus; nomor kasus ditaruh di keterangan riwayat | Tetap ◻ |
| RD-12 | Filter dashboard tidak sampai ke unit kecil | Tetap ◻ |
| B-15, B-16 | Format surat masuk backlog; saksi tidak dicatat terpisah (sudah ada di BAP) | Tetap ◻ |

## 5. Rencana berkas bersama

Semua perubahan di berkas bersama bersifat **aditif**, dikerjakan di **commit terpisah** dengan key task-nya, dan tidak mengubah
perilaku modul lain (PRD §3). Baris di bawah adalah titik sisip di `16c4d55`.

| Berkas | Perubahan | Task | Catatan |
|---|---|---|---|
| Migration baru (DBV-501) | ALTER `inbox`: `chk_inbox_modul` + `'disiplin'` | DBV-501 | Drop lalu add CHECK; `down()` mengembalikan daftar lama dan menolak bila ada baris `'disiplin'`. Diuji di MySQL 8.0 dan MariaDB 10.4 (CI), test bertanda `db-isolasi-penuh` |
| `backend/app/Config/Routing.php` (`$routeFiles`) | `+ RoutesDisiplin.php` | MAKE-503 | 1 baris |
| `backend/app/Config/Services.php` | `aksesKasusDisiplin()`, `statusBlokirDisiplin()` | MAKE-503 | ditambah di akhir kelas |
| `backend/tests/feature/KontrakMatriksRoleTest.php` | baris endpoint `disiplin/*` | MAKE-503 dst. | per irisan |
| `backend/app/Libraries/Kepegawaian/Riwayat/Definisi/Hukdis.php` | `id_pangkat` opsional bila pegawai PPPK; izin konteks akun sistem (K-26 = A) | MAKE-508 | **CR kecil**, commit terpisah + test regresi menu Hukdis (role 1/3 tetap seperti sekarang, K-21) |
| `frontend/src/router/index.ts` | `+ disiplinRoutes` | MAKE-505 | 1 import + spread |
| `frontend/src/shared/layouts/nav.config.ts` | grup "Disiplin Terintegrasi" | MAKE-505 | sesudah `const NAV` (`:145`) |
| `frontend/src/shared/layouts/navBadge.ts` + `RedesignShell.vue:220` | `saringMenuDisiplin(groups, flag)` dibungkus setelah `saringAksesApproval` | MAKE-505 | pola `navBadge.ts:58-71`; **fail-closed** (menu petugas tidak tampil sebelum `GET disiplin/saya` termuat) |
| `frontend/src/features/auth/stores/auth.store.ts` `clearSession()` | reset store modul | MAKE-505 | 1 baris |

Berkas yang **tidak** disentuh: `PusatNotifikasiService` dan sumber-sumbernya (T-4), `NotifikasiService` (T-6),
`PengajuanSayaService` (T-5), `penyesuaian_tukin` (K-27), generator Daftar KGB/KP (K-12 = A), serta migration yang sudah ada.

## 6. Rencana M1 — dokumen DBV-501

Disusun di `backend/docs/db-review/DBV-501-skema-disiplin.md` dengan format dokumen DBV yang sudah ada (mis. DBV-028). Isinya:

1. 22 tabel `dis_*` dari PRD §7.1. Setiap tabel memuat kolom, tipe, NULL/DEFAULT, PK/UNIQUE/INDEX/FK, CHECK status 1/2/10 dan
   enum, collation `utf8mb4_unicode_ci`, serta label sumber kolom ([SK]/[P]/[V2]/[I]).
2. ALTER `inbox` (K-25).
3. Seeder:
   - parameter P02–P09 tanpa P06 (P05 = 3 HK, P08 = 10 HK; K-1);
   - 24 jenis hukuman (tunkin 25% PNS nonaktif; K-11);
   - matriks kewenangan baris PPK saja (K-2);
   - kode alasan dan jenis dokumen (Lampiran A.3);
   - seeder pelengkap `jenis_hukdis` + laporan pemetaan (K-28).
   Tanpa data petugas (PN-D5).
4. Nomor kasus `DT-YYYY-NNNN` dan arsip `ARS-DIS-YYYY-NNNN` dengan penghitung per tahun yang aman untuk akses bersamaan (K-9).
5. Pertanyaan untuk DB Validator: keputusan kolom yang masih [I], pilihan antara JSON dan tabel anak untuk isian per tahap, dan
   strategi kunci baris (`SELECT … FOR UPDATE` pada `dis_kasus`).

## 7. Status prasyarat non-teknis (PRD §0.2)

| ID | Status |
|---|---|
| PN-D1 | ✔ K-1 = A (nilai awal seeder; ditetapkan Biro SDMO lewat Pengaturan sebelum go-live) |
| PN-D2 | ◻ isi matriks Biro Hukum; **tidak menahan kode** (K-2 = B: seed PPK); menahan go-live |
| PN-D3 | — ditunda (K-3 = B) |
| PN-D4 | ✔ K-13 = C (tidak memblokir); impor (A) menyusul bila platform dapat mengekspor |
| PN-D5 | ◻ daftar awal petugas; diisi Super Admin lewat UI sebelum go-live |
| PN-D6 | ◻ konfirmasi daftar jenis hukuman awal; diajukan bersama dokumen DBV-501 (lampiran seeder) |
| PN-D7 | ✔ tanpa frame Figma; dicatat per layar |

## 8. Yang diminta dari Sahisnu

1. **Setujui M0**: usulan §4 (butir [I]) dan rencana berkas bersama §5, termasuk CR kecil di Definisi `Hukdis` (K-26).
2. Sesudah itu saya menyusun dokumen DBV-501 (M1) untuk Anda review sebagai DB Validator. Migration baru ditulis setelah dokumen itu
   disetujui.
