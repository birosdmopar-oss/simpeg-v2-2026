# Draf deskripsi PR #49 (belum diposting)

> Draf ini disiapkan MAKE-513 untuk PR #49 (draft). **Jangan diposting/di-ready-kan sebelum Sahisnu menyetujui.** Sinkron dengan
> `main` dilakukan di `fitur/disiplin-make-513` (merge `b9888cca` + perbaikan integrasi `f54125da`), menunggu review Sahisnu sebelum
> digabung ke `fitur/disiplin`. Repo tidak punya template PR
> (`.github/pull_request_template.md` tidak ada); susunan mengikuti alur merge AGENTS.md §2 (DBV + CR + MAKE → PR, DB Validator
> review/approve, reviewer CR yang merge).

---

**Judul:** [CR][DBV] Modul Disiplin Terintegrasi

## Ringkasan

Menggabungkan modul **Sistem Disiplin Terintegrasi** (`fitur/disiplin`) ke `main`: alur 9 tahap jalur Disiplin ASN
(registrasi, verifikasi, pemeriksaan, analisis, keputusan, penyampaian, eksekusi SDM, eksekusi keuangan, penutupan), koreksi/pemulihan
FD-21, menu pegawai (Beranda Disiplin, Keputusan Saya, Catat Pengajuan, Koreksi Data), Kasus Berdampak Keuangan untuk Biro Keuangan,
dashboard operasional dan anonim, laporan anonim dan semester, validasi promosi/mutasi/penugasan berisiko, Pengaturan, Jejak Audit,
dan job harian `disiplin:harian`. Prinsip FD-35: aplikasi mencatat kenyataan sesuai dokumen; aturan peraturan tampil sebagai
peringatan, penolakan hanya untuk kelengkapan, format, konsistensi, tanggal masa depan, atau batas teknis.

Acuan: PRD `docs/disiplin/PRD_Disiplin.md` v1.15; ringkasan modul `docs/disiplin/README.md`; laporan akhir
`docs/disiplin/Laporan_Akhir_Disiplin.md`; kontrak API `backend/app/Controllers/Api/Disiplin/README.md`.

Tidak termasuk: jalur Kode Etik (MAKE-512, ditunda K-3 = B) dan titik sambung blokir untuk modul layanan (K-12, tertunda).

## Pekerjaan

- **MAKE:** MAKE-501..511, MAKE-513 (dokumen penutup + sinkron `main`), MAKE-514..517. Daftar dan SHA: Laporan Akhir §2a.
- **CR:** CR-259..270 (Disiplin), CR-404, CR-405, CR-407..413. Nomor CR-260..270, CR-404, CR-405, CR-407 juga dipakai pekerjaan
  lain di `main`; padanan di PRD §12 dan Laporan Akhir §5 (rujuk sebagai "CR-2xx (Disiplin)").
- **Berkas bersama di luar modul** (commit terpisah; rincian di bagian "Perubahan di luar modul Disiplin"): `nav.config.ts`,
  `ShellKerangka.vue` (sebelum sinkron: `RedesignShell.vue`), `router/index.ts`, `auth.store.ts`,
  `shared/ui` (`UiBarHorizontal` baru; `UiCombobox`, `UiPencarianServer`, `UiRadioGroup` aditif), `Config/Routing.php`,
  `Config/Services.php`, `Definisi/Hukdis.php` (K-26), `NipCascadeService`/`TabelAnakNip` (FK NIP modul), `KontrakMatriksRoleTest`,
  `README-deploy.md` §1p.

## Skema untuk DB Validator

Semua sudah **APPROVE WS-2** di `fitur/disiplin`; mohon konfirmasi ulang pada commit sinkron.

| DBV | Isi | Migration | APPROVE WS-2 |
|---|---|---|---|
| DBV-501 | Skema `dis_*`, ALTER `inbox.modul`, seed master | `2026-12-10-100000/100100/100200` | @`a332033` |
| DBV-502 | `dis_verifikasi.benturan` NULL | `2026-12-11-100000` | @`ffebabf` |
| DBV-503 | Indikasi pidana NULL, usulan `tidak_terbukti` | `2026-12-14-100000` | @`c568bb9` |
| DBV-504 | Angka ketentuan, penandatangan sebenarnya | `2026-12-14-110000` | @`d65cb0a7` |
| DBV-505 | Uraian pola di luar Tabel 1, keterkaitan `tidak_terkait` | `2026-12-14-120000` | @`85571c47` |
| DBV-506 | Snapshot hukuman semula di baris upaya | `2026-12-15-100000` | @`37edf6db` |
| DBV-507 | Seed D6.5, nama D6.2 | `2026-12-24-100000` | @`88373f7f` |
| DBV-508 | Penanda koreksi dibatalkan | `2026-12-24-110000` | @`f4a423d6` |
| DBV-509 | Snapshot `level_penetap` + backfill | `2026-12-28-100000` | @`789672d0` |
| DBV-510 | `jenis_usulan` + `penugasan_berisiko` | `2026-12-28-110000` | @`fbcdf4e1` |
| DBV-511 | Seed b1/b2/b3/pb2/pb3 berdampak keuangan (K-45) | `2026-12-28-120000` | @`01310461` (CI 52329517468) |
| DBV-512 | Penandatangan `definitif` | `2026-12-28-130000` | @`de3fc287` (CI 52329521210) |
| DBV-513 | Alasan tanggal efektif | `2026-12-28-140000` | @`f1605b43` (CI 52302647118) |

Dokumen review: `backend/docs/db-review/DBV-501..513-*.md` (runbook, `down()` fail-closed, pemeriksaan awal). Tidak ada tabrakan
versi migration atau nomor DBV dengan `main` (DBV-0xx; migration `main` sesudah merge-base tidak menyentuh `dis_*`/`inbox`).
Langkah deploy: `README-deploy.md` §1p (urutan migration, verifikasi DBV-511, crontab, data awal, smoke test).

## Cara uji

1. CI quality gate (`.github/workflows/quality-gate.yml`) hijau pada commit sinkron: PHPStan level 5 + CS-Fixer, frontend
   (`npm run check`: ESLint, vue-tsc, Vitest, build), PHPUnit 4 shard × MySQL 8.0 dan MariaDB 10.4.
2. QA Lapis 1 mengikuti `docs/disiplin/Checklist_QA_Disiplin.md`: 97 AC (D-01..D-10), alur ujung-ke-ujung per peran (PIC, pegawai,
   Biro Keuangan, Super Admin), prinsip FD-35 (peringatan vs 422), non-fungsional (kerahasiaan, aksesibilitas, layar sempit).
3. Tangkapan layar berpasangan dengan prototipe v31 per task di `docs/disiplin/tangkapan/` (data fiktif).
4. Uji manual (27 butir `Hasil_QA_Lapis1_f54125da.md` + skenario fungsi §"Perubahan di luar modul Disiplin" a–b) oleh Sahisnu di
   **app demo lokal** (pola `docs/fase8/Checklist_QA_Lapis1_Fase8.md` "Lingkungan & persiapan": DB demo, captcha mock, driver integrasi
   mock, data sintetis, tanpa tunnel) pada `fitur/disiplin` **sebelum PR ini digabung**; panduan dan data contoh
   `docs/disiplin/Panduan_Uji_Lokal_Disiplin.md` (MAKE-518). Temuan diperbaiki lewat CR sebelum merge.
5. Langkah deploy saat rilis: `README-deploy.md` §1p langkah 1–6.

## Gate CI

| Tahap | Run | Hasil |
|---|---|---|
| `fitur/disiplin` @`2aefe6e6` (kode = CR-412 @`2014b434`) | 52336777725 | ✅ |
| Commit sinkron dengan `main` `b9888cca` (merge) | 52469503993 | ✘ frontend (3 test penjaga `main` CR-310/CR-366 atas rute dan tabel kosong Disiplin); backend ✅ |
| Perbaikan integrasi `f54125da` (kode sinkron yang dipakai) | 52470670226 | ✅ |
| Test R8 `14fe903f` (CR-413) | 52471805987 | ✅ |

## Checklist

- [x] `fitur/disiplin-make-513` disinkronkan dengan `main` (merge, bukan rebase); konflik berkas bersama diselesaikan dan dicatat
- [ ] Sahisnu mereview laporan konflik, lalu sinkron digabung ke `fitur/disiplin`
- [ ] CI penuh hijau pada commit sinkron (MySQL 8.0 + MariaDB 10.4)
- [ ] DB Validator mengonfirmasi DBV-501..513 pada commit sinkron
- [ ] QA Lapis 1 (`Checklist_QA_Disiplin.md`) selesai tanpa temuan terbuka, atau temuan dicatat sebagai CR
- [x] Asumsi [I] terbuka diputuskan (Laporan Akhir §6a: MAKE-516 1–2, CR-411 1–6, CR-412 1–6 — disetujui 29-12-2026, K-60)
- [ ] Uji manual di app demo lokal oleh Sahisnu pada `fitur/disiplin` selesai; temuan ditutup lewat CR
- [ ] "Perubahan di luar modul Disiplin": (a) riwayat hukdis — review fungsi Sahisnu (Biro SDMO) + review kode reviewer CR;
      (b) koreksi NIP — review kode reviewer CR + uji fungsi
- [ ] Catatan deploy `README-deploy.md` §1p direview operator (crontab `disiplin:harian`, akun sistem, data awal)
- [ ] Tanpa rahasia, kredensial, atau data pegawai nyata di diff (repo publik)
- [ ] Persetujuan Sahisnu untuk membuka/meng-ready-kan PR dan merge

## Perubahan di luar modul Disiplin

Perubahan `main` pada berkas bersama dipertahankan utuh saat sinkron; perubahan Disiplin ditambahkan di atasnya. WS-1/WS-2 di bawah adalah
*workstream* Fase 3 (`docs/fase3/WS1.md`, `WS2.md`), bukan peran DB Validator. Rincian dan rujukan
commit: Laporan Akhir §10.

**(a) Riwayat hukdis (B-14; berkas dibangun di workstream WS-1 Fase 3) — review fungsi oleh Sahisnu (Biro SDMO) + review kode oleh reviewer CR.** `Definisi/Hukdis.php` (MAKE-508, K-26): Golongan (`id_pangkat`)
tidak wajib untuk PPPK dan tetap wajib untuk PNS/CPNS, **berlaku juga untuk isian manual Super Admin** di tab riwayat; form FE
`riwayat/jenis/hukdis.ts` (CR-267) tidak lagi menandai Golongan wajib (petunjuk "Wajib untuk PNS/CPNS; tidak wajib untuk PPPK.").
Pengecualian tanggal berakhir kosong untuk jenis tanpa masa **hanya** untuk penulisan oleh modul Disiplin (claim `sumber = disiplin`).

**(b) Registri koreksi NIP (B-06; berkas dibangun di workstream WS-2 Fase 3) — review kode oleh reviewer CR + uji fungsi (koreksi NIP pegawai yang punya kasus).** `Nip/TabelAnakNip.php` mendaftarkan `dis_kasus.nip_terlapor`,
`dis_kasus.nip_pelapor`, `dis_blokir.nip`, `dis_koreksi_data.nip_pemohon`, `dis_validasi.nip` (FK RESTRICT DBV-501). Nilai FASE akhir:
entri `dis_*` = 8, `NipCascadeService::FASE` = 8, `TabelAnakNip::FASE_MAX` = 8; entri dan fase `main` (maks. 7) tidak berubah.

**(c) Kerangka aplikasi.** `ShellKerangka.vue` (CR-310 `main`) memanggil `GET disiplin/saya` untuk akun yang punya grup menu Disiplin
(role 1, 2, 6, 7): sekali saat kerangka dipasang, lalu dimuat ulang paksa pada tiap perpindahan PATH **hanya untuk petugas**
(`menu_petugas`). Akun tanpa grup Disiplin tidak mengirim request. `clearSession` memanggil `resetDisiplin()`.

**(d) Komponen `shared/ui` — hanya prop opsional baru, bawaan = perilaku lama:** `UiCombobox` (`keterangan`, `tetapDiBawah`),
`UiPencarianServer` (`keterangan` per item, `tetapDiBawah`), `UiRadioGroup` (`disabledReason` pada opsi); komponen baru `UiBarHorizontal`.

**(e) Test modul lain yang disesuaikan:** Halo Simpeg (`HaloShellNavAsli.spec.ts`), pengingat cuti (`PengingatCutiShell.spec.ts`), alur
inti (`alurInti.e2e.spec.ts`), dan `RedesignShell.spec.ts` — daftar request kerangka yang diizinkan ditambah `GET /disiplin/saya`;
`nav.config.spec.ts` — harapan menu ditambah item Disiplin; `KontrakMatriksRoleTest` — baris route `disiplin/*`; test registri koreksi NIP
dan `HukdisTest` (a, b). Tidak ada assertion perilaku modul lain yang dilonggarkan.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_01AfkcmannPJugQTUoU3JdTW
