# DB Validator Review: DBV-035, impor rating FAQ `faq_rate`

**Key review:** `DBV-035` (kode `CR-176`). Judul PR: `[CR][DBV] CR-176 / DBV-035 impor rating FAQ faq_rate`.
Branch `feat/cr-176-impor-faq-rate` dibuat dari `main` `97d99db8`.

Alur `[CR]+[DBV]`:
1. Coder membuka PR.
2. DB Validator (WS-2) me-review dan memberi approve. Keputusan Q1–Q2 di §3 diputus di PR ini.
3. Reviewer CR me-merge dengan izin Horii.

**Status:** ⏳ menunggu review DB Validator.

**Penulis:** coder ReadOne (izin `[#20-SesiNipDanRatingFaq]` sub #20.2, opsi (a)), 30-11-2026.

**Label sumber:**
- **[K]**: perilaku kode/DDL yang sudah ada.
- **[V2]**: keputusan v2 di PR ini.
- **[I]**: inferensi coder; perlu konfirmasi DB Validator.

---

## 0. Ringkasan

| Hal | Isi |
|---|---|
| Perubahan | Satu `DefinisiTabel('faq_rate')` baru di T14 (`DaftarTabel::tierKonten`) dan aturan baris `AturanTahap2::faqRate`. |
| Skema berubah? | **Tidak.** Migration di `Migrations/` dan `MigrationsDitahan/` tidak disentuh. Mesin `PengimporLegacy`/`Transformasi`/`DefinisiTabel` tidak diubah. |
| Aplikasi berubah? | Tidak. `FaqService`, `FaqRateModel`, dan FE tidak disentuh. |
| Data nyata | Tidak ada `impor:legacy` ke DB nyata. Test memakai NIP sintetis saja. |

## 1. Fakta sumber (kartu QB-14, pemeriksaan server 25-11) [K]

- `faq_rate` legacy berisi **49 baris**.
- Kolom `nip` berisi NIP sungguhan (18 digit), bukan `id_pegawai`: **49/49 cocok** dengan `pegawai.nip`.
- Rating yatim (artikel tidak ada) **0**, baris ganda **0**.
- `created_by` terisi; semua baris menunjuk artikel aktif.

Fakta ini menjadi dasar opsi (a): `faq_rate.nip` disalin sebagai NIP, tanpa pemetaan `id_pegawai → nip`.

## 2. Definisi impor [V2]

Skema tujuan [K] (`2026-09-24-000001_CreateFaq.php`): PK komposit `(id_faq_article, nip)`, `nip VARCHAR(30) NOT NULL`,
`rate TINYINT NOT NULL` (1 Membantu, 2 Kurang Membantu), `reason TINYTEXT NULL`, `created_at DATETIME`, `created_by INT NULL`;
FK `fk_id_faq_article_faqrate_to_faqar` aktif; FK `fk_nip_faqrate_to_peg` masih ditahan (`AddFkPegawaiDiPenggunaFaqRate`).

| Opsi | Nilai | Akibat |
|---|---|---|
| `pk` + `kunciUrut` | `id_faq_article` + `['id_faq_article', 'nip']` | Baca per batch dengan kunci komposit. `id_faq_article` sendiri tidak unik, jadi **tidak** ada `praPindai`/keputusan berkunci PK. |
| `statusDomain` | `null` | Tabel tanpa kolom status. |
| `domain` | `rate ∈ [1, 2]` | Di luar domain → berkas keputusan `status.faq_rate.rate`, kalau tidak gagal (juga saat dry-run). |
| `kolomKode` | `nip` | Karakter tak terlihat (U+200B–U+200F, U+2060, U+FEFF) dibuang lalu trim, dicatat `nip karakter tak terlihat dibuang`. Kunci sumber ganda **sesudah** normalisasi → gagal dengan jumlah, juga saat dry-run (`periksaKunciSumber`). |
| `khusus` | `AturanTahap2::faqRate` | NIP NULL atau `''` sesudah normalisasi (termasuk isi hanya U+200B) → baris dibuang, kode `CR-176 nip kosong dibuang`. |
| `rujukan` | `nip → pegawai.nip`, `created_by → pengguna.id_pengguna` | Dicek per batch terhadap tujuan (bukan saat dry-run, aturan umum [K]). |
| `yatimKeNull` | `created_by` | `created_by` yatim → NULL, dicatat `created_by yatim→NULL`. |
| Aturan umum [K] | — | `reason` di-`stripslashes`; `created_at` WIB → UTC (R1a); FK `0`/`''` → NULL; tujuan wajib kosong. |

Rekonsiliasi laporan: `sumber = ditulis + dilewati + dibuang`.

## 3. Keputusan untuk DB Validator

**Q1. Tier: T14 (diusulkan) atau T9.**
- **T14 [V2, usulan]:** transaksi per tabel + `--jejak` (`TIER_PER_TABEL = [10, 11, 14]`). Kegagalan `faq_rate` hanya
  me-rollback `faq_rate`, tidak ikut me-rollback `pegawai_hist`/`pegawai_foto`/aturan lokasi di T9. Semua induk sudah
  ada lebih dulu: `faq_article` (T7), `pegawai` (T2), `pengguna` (T8). Dikunci `UrutanTierTest::testFaqRateDiTierKontenSesudahInduknya`.
- **T9:** satu transaksi per tier, jadi satu rating yang gagal ikut me-rollback seluruh T9. Tidak diusulkan.

**Q2. NIP yatim (tidak ada di `pegawai`).**
- **(i) gagal dengan jumlah [V2, usulan]:** `Rujukan yatim faq_rate.nip: N nilai …`, tanpa NIP di pesan; tier di-rollback.
  Fail-closed, sejalan dengan FK `fk_nip_faqrate_to_peg` yang akan dipasang. Dengan QB-14 (yatim 0) impor berjalan utuh.
- **(ii) buang + catat** (`yatimBuang: ['nip']`): impor tetap jalan, rating yatim hilang dengan kode `nip yatim dibuang (K-M12)`.
- **(iii) impor apa adanya, ditahan pra-cek FK** (preseden DBV-034): butuh melepas `rujukan nip`; yatim baru ketahuan saat
  `AddFkPegawaiDiPenggunaFaqRate` dipasang.

Opsi (ii) dan (iii) hanya mengubah satu baris definisi; bila DBV memilihnya, test `testNipYatimGagalDenganJumlahTanpaNip`
ikut disesuaikan.

**Q3. NIP `0` [I].** `Transformasi::rujukan` mengubah `0`/`''` menjadi NULL pada kolom ber-FK/rujukan, sehingga NIP `0`
ikut dibuang sebagai "nip kosong". Tidak ada di data QB-14; dicatat agar DBV mengonfirmasi.

## 4. Dampak ke FK `pegawai.nip` (migration ditahan) dan syarat tujuan

- `AddFkPegawaiDiPenggunaFaqRate` (ditahan) memasang `fk_nip_faqrate_to_peg` dan pra-ceknya fail-closed atas `faq_rate.nip`
  yatim/kosong (DBV-034). Dengan Q2 (i) dan aturan nip kosong, hasil impor tidak pernah memuat NIP yatim atau kosong,
  jadi bagian `faq_rate` dari pra-cek itu lolos. Migration tidak diubah.
- FK `pengguna.nip` di migration yang sama tidak dipengaruhi PR ini.
- **Syarat tujuan:** `faq_rate` tujuan wajib kosong (aturan umum, tanpa `bolehSeed`); T7, T2, dan T8 sudah diimpor
  sebelum T14. Bila `faq_article` belum ada, impor gagal `Rujukan yatim faq_rate.id_faq_article` (FK aktif).

## 5. Test

`tests/Impor/ImporLegacyFaqRateTest.php` (baru, `db-isolasi-penuh`, NIP sintetis):

| Test | Yang dijamin |
|---|---|
| `testImporUtuhDenganNormalisasiDanRekonsiliasi` | stripslashes, WIB → UTC, normalisasi NIP (spasi + U+200B), NIP `''` dan hanya-U+200B dibuang berkode, `created_by` yatim → NULL, rekonsiliasi `sumber = ditulis + dilewati + dibuang` |
| `testRateDiLuarDomainGagal` | `rate` 3 → gagal tanpa keputusan |
| `testNipYatimGagalDenganJumlahTanpaNip` | Q2 (i), pesan tanpa NIP, 0 baris tertulis |
| `testArtikelYatimGagal` | `id_faq_article` yatim gagal |
| `testGandaSesudahNormalisasiGagalJugaSaatDryRun` | kunci ganda sesudah normalisasi gagal di dry-run dan impor |
| `testDryRunTidakMenulis` | dry-run tidak menulis, laporan tetap terisi |

Unit: `AturanImporTest::testFaqRateMembuangNipKosongSesudahNormalisasi`, `UrutanTierTest::testFaqRateDiTierKontenSesudahInduknya`.

## 6. Yang tidak diubah

- Migration (`Migrations/`, `MigrationsDitahan/`), mesin `PengimporLegacy`/`Transformasi`/`DefinisiTabel`.
- `FaqService`, `FaqRateModel`, FE.
