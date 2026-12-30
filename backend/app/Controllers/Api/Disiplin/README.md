# Kontrak API modul Disiplin Terintegrasi (`api/v1/disiplin`)

Acuan: `docs/disiplin/PRD_Disiplin.md` v1.1 (§6.1, §7.2), skema `backend/docs/db-review/DBV-501-skema-disiplin.md`. Kontrak di sini
dibekukan per task: MAKE-503 (fondasi), MAKE-504 (kasus Tahap 1–2), MAKE-506 (Tahap 3–5, §7.5), MAKE-508 (Tahap 6–9, §7.7),
MAKE-516 (menu pegawai, Koreksi Data, koreksi/pemulihan, Beranda, job harian; K-55).

**Penomoran CR (K-57, keputusan Sahisnu 28-12-2026).** Nomor CR berikutnya = nomor CR tertinggi di **semua** branch remote + 1
(`git fetch origin '+refs/heads/*:refs/remotes/origin/*'`, lalu `git log --all --format=%s | grep -oE 'CR-[0-9]{3}' | sort -t- -k2 -n | tail -1`);
MAKE-5xx dan DBV-5xx tetap. Nomor CR-260..262 dan CR-264..270 di dokumen ini adalah **CR Disiplin** dan sebagian juga dipakai pekerjaan
lain di `main`; padanannya ada di tabel register §12 PRD (`docs/disiplin/PRD_Disiplin.md`, sesudah K-57). Rujuk sebagai "CR-2xx (Disiplin)".
Hitung ulang nomor **tepat sebelum commit pertama** setiap CR; bila tetap bentrok (mis. CR-404 dan CR-405, dipakai `main` pada hari yang
sama), commit tidak ditulis ulang — pasangan nomor ditambahkan ke tabel padanan PRD.

## Umum

- Amplop v2 `{status, data, message}`; galat menambah `code` snake_case dan `errors.<field>` bila terkait kolom.
- Daftar ber-halaman `{items, total, page, per_page}` (`per_page` 1..100, bawaan 20); parameter query berbentuk array → 422.
- Waktu ISO-8601 UTC berakhiran `Z`; tanggal bisnis `YYYY-MM-DD`.
- Filter route = gerbang kasar (`jwt` + `role:*`, lihat `Config/RoutesDisiplin.php` dan `KontrakMatriksRoleTest`). Peran petugas
  diperiksa di service (`App\Libraries\Disiplin\AksesKasus`, BPD-1).
- Akses: **P** = PIC Disiplin aktif, **K** = Petugas Biro Keuangan aktif, **A** = Super Admin (role 1), **G** = pegawai pemilik data.
  Petugas aktif = penugasan `dis_petugas` status 1 + akun aktif role 2 (K-19 = A) + pegawai aktif. Akun role 2 yang bukan petugas
  aktif pada endpoint P/K → **403 `bukan_petugas_aktif`**.
- Status master/penugasan: 1 Aktif, 2 Tidak Aktif (10 = dihapus, tidak pernah dikirim).
- Perubahan parameter, jenis hukuman, matriks, dan petugas tercatat di `audit_logs` (before/after) lewat model beraudit.

## MAKE-503 — fondasi

### `GET saya` (role 1–7)

Selalu 200.

```json
{ "peran": ["pic"], "menu_petugas": true, "menu_pegawai": true, "menu_pengaturan": false, "jumlah_tugas": 3 }
```

- `peran`: peran petugas **aktif** (`keuangan`, `pic`; urut abjad). Petugas nonaktif tidak dimuat (AC-D02.1).
- `menu_petugas` = `peran` tidak kosong; `menu_pegawai` = role 2/6/7 ber-NIP; `menu_pengaturan` = role 1.
- `jumlah_tugas` (badge) = untuk PIC: kasus `keadaan = berjalan` + permohonan koreksi data `diajukan` (= `tugas.kpi.perlu_ditindak`
  + `tugas.kpi.koreksi_data`, MAKE-504); selain PIC 0. Identitas pelapor tidak pernah ada di `saya*` (AC-D03.11).

### `GET referensi` (P, K)

```json
{
  "sumber": [{"kode": 1, "label": "…"}],          // 7, SK C.1.a
  "pola": [{"kode": 1, "label": "…"}, {"kode": 0, "label": "Di luar Tabel 1 (lainnya)"}], // 14, K-46
  "keterkaitan": [{"kode": "sangat_kuat", "label": "Sangat kuat"}], // + tidak_terkait "Tidak terkait Tabel 1" (K-46)
  "kewenangan": [{"kode": "atasan", "label": "…"}], // 5
  "kode_alasan": [KodeAlasan],                    // aktif
  "jenis_dokumen": [JenisDokumen],                // aktif
  "jenis_hukuman": {"PNS": [JenisHukuman], "PPPK": [], "KE": []}, // aktif
  "penetap": [{"id": 1, "penetap": "…", "level": "ppk", "pemutus": "…"}], // matriks aktif & ditetapkan
  "parameter": [{"kode": "P02", "nilai": 3, "satuan": "hari_kerja"}]
}
```

### Pengaturan — petugas (A)

| Method | Path | Isi |
|---|---|---|
| GET | `pengaturan/petugas?status=&peran=&q=&page=&per_page=` | halaman `Petugas` (tanpa status 10) |
| GET | `pengaturan/petugas/kandidat?q=&peran=` | `{items: [{id_pengguna, label}]}`; `q` 2–50 karakter, maks 20 hasil |
| POST | `pengaturan/petugas` `{id_pengguna, peran}` | 201 `Petugas` |
| PATCH | `pengaturan/petugas/{id}/status` `{status: 1\|2}` | 200 `Petugas` |
| DELETE | `pengaturan/petugas/{id}` | 200 `{id}` (status 10) |

`Petugas` = `{id, id_pengguna, label, nip, nama, jabatan, unit, peran, status, akun_memenuhi_syarat, bisa_hapus, alasan_tidak_bisa_hapus,
dibuat_pada, diubah_pada}`; `label` = "NIP - nama bergelar - jabatan" (kompatibilitas); `nip`, `nama` (bergelar), `jabatan`, `unit` terpisah
sejak CR-407, bentuk sama dengan item kandidat K-40, `null` bila akun tanpa data pegawai (tampilan memakai `label` = nama akun).

- Kandidat = akun aktif role 2 milik pegawai aktif yang belum ditugaskan (status 1/2) pada `peran` itu.
- POST: `peran` ∉ {`pic`,`keuangan`} → 422 `errors.peran`; akun bukan kandidat → 422 `errors.id_pengguna`; sudah ditugaskan →
  422 `petugas_duplikat`. Penugasan berstatus 10 pada pasangan yang sama diaktifkan kembali.
- DELETE: akun sudah pernah menangani kasus (pelaku di tabel kasus/dokumen/riwayat tahap/dll.) → 422 `petugas_pernah_menangani`
  (cukup nonaktifkan).
- PATCH status sama → tanpa tulis/audit.

### Pengaturan — parameter (GET: A, P; PUT: A)

- `GET pengaturan/parameter` → `[{kode, nama, nilai, satuan, acuan, kebijakan_internal, diubah_pada}]` urut kode (P02, P03, P04, P05,
  P07, P08, P09).
- `PUT pengaturan/parameter/{kode}` `{nilai}` → `Parameter`. Bilangan bulat ≥ 1; satuan `tanggal` (P09) 1–28 → selain itu 422
  `errors.nilai` (AC-D02.4). Kode tidak dikenal → 404.

### Pengaturan — jenis hukuman (GET: A, P; tulis: A)

| Method | Path | Isi |
|---|---|---|
| GET | `pengaturan/jenis-hukuman?untuk=&status=&q=&page=&per_page=` | halaman `JenisHukuman` urut `untuk` (PNS, PPPK, KE) lalu `order` |
| POST | `pengaturan/jenis-hukuman` | 201 `JenisHukuman` |
| PUT | `pengaturan/jenis-hukuman/{id}` | 200 `JenisHukuman` (isi lengkap) |
| PATCH | `pengaturan/jenis-hukuman/{id}/status` `{status: 1\|2}` | 200 `JenisHukuman` |

`JenisHukuman` = `{id, id_jenis_hukdis, untuk, tingkat, kelompok, nama, dasar, masa_bulan, persen_tunkin, upaya, blokir_kgb_pangkat,
blokir_promosi, berdampak_keuangan, keterangan_keuangan, pemberhentian, order, status, terkunci, kolom_terkunci}` (tanda = boolean).

- Masukan: `untuk` PNS/PPPK/KE; `tingkat` ringan/sedang/berat/sanksi_moral; `kelompok` kosong/berlaku/ditunda; `nama`, `dasar` wajib
  ≤ 255; `masa_bulan` 0–255; `persen_tunkin` kosong atau 1–100; `upaya` keberatan/banding/tidak_ada/belum_ditetapkan; tanda 0/1;
  `order` 1–32767; `status` 1/2; `id_jenis_hukdis` kosong atau id master `jenis_hukdis`.
- Unik (`untuk`, `nama`) → 422 `jenis_duplikat`.
- **Terkunci** (dipakai keputusan, upaya administratif, atau koreksi kasus; K-5 = A): mengubah `untuk`, `tingkat`, `kelompok`, `nama`,
  `masa_bulan`, `persen_tunkin`, `upaya`, tanda blokir, `berdampak_keuangan`, atau `pemberhentian` → 422 `jenis_terkunci` dengan
  `errors.<kolom>` per kolom yang diubah (AC-D02.5). Kolom lain dan status tetap boleh.

### Pengaturan — matriks kewenangan (GET: A, P; tulis: A)

| Method | Path | Isi |
|---|---|---|
| GET | `pengaturan/matriks` | `{items: [Matriks]}` urut `order` |
| POST | `pengaturan/matriks` `{penetap, level, pemutus, penetapan, order?, status?}` | 201 `Matriks` |
| PUT | `pengaturan/matriks/{id}` | 200 `Matriks` |
| DELETE | `pengaturan/matriks/{id}` | 200 `{id}` |

`Matriks` = `{id, penetap, level, level_label, pemutus, penetapan, penetapan_label, order, status, bisa_hapus, alasan_tidak_bisa_hapus}`;
`level` ppk/jptm/jptp/adm/pgw/dir; `penetapan` `contoh` ("Contoh") / `ditetapkan` ("Ditetapkan Biro Hukum"). Penetap unik → 422
`matriks_duplikat`; baris yang dipakai analisis kasus → DELETE 422 `matriks_dipakai`.

### Pengaturan — kode alasan, jenis dokumen (A, P; hanya baca)

- `GET pengaturan/kode-alasan` → `[{kode, alasan, kelompok, status}]`.
- `GET pengaturan/jenis-dokumen` → `[{kode, nama, tahap, jalur, status}]` (`tahap` null = dokumen koreksi DK.*).

### Fondasi tanpa endpoint (dipakai MAKE-504 dst.)

- `HariKerjaDisiplin::tambah/selisih` (BPD-5): hari kerja = Senin–Jumat di luar hari libur berstatus 1.
- `PenomoranDisiplin`: `DT-YYYY-NNNN`, `KD-YYYY-NNNN`, `ARS-DIS-YYYY-NNNN`; urut per jenis × tahun WIB, aman bersamaan (AC-D02.6).
- `DokumenKasus::simpan`: berkas ≤ 10 MB, `pdf/jpg/jpeg/png`, isi dicek; versi > 1 wajib `alasan_versi` (K02/K03/K04) → 422
  `errors.alasan_versi` atau `alasan_versi_wajib` (AC-D02.7, AC-D02.8). Path tidak pernah dikirim.
- `AksesKasus`: PIC melihat semua kasus; Biro Keuangan hanya kasus tahap ≥ 6 berdampak keuangan dengan DTO terbatas (FD-06, BPD-2).

## MAKE-504 — kasus Tahap 1 Registrasi dan Tahap 2 Verifikasi

Semua endpoint di bawah: filter route role 2; peran dicek service. Kasus di luar cakupan peran → 404 `Kasus tidak ditemukan.`
Tanggal "hari ini" = WIB. Tenggat tahap (`batas_tahap`) = mulai tahap + **P08** hari kerja (kalender hari libur SIMPEG); lewat
tenggat hanya penanda (`lewat_hari` = hari kerja sesudah batas, FD-19), tidak menghalangi. `sisa_hari_kerja` (CR-262) = hari kerja
sesudah hari ini sampai batas (0 bila batas = hari ini; `null` bila sudah lewat, kasus tidak berjalan, atau tanpa batas); FE
menampilkan "18 Des 2026 · sisa 5 HK" atau "18 Des 2026 · Lewat 3 HK".

### `GET tugas` (P)

`{kpi: {perlu_ditindak, lewat_tenggat, mendekati_tenggat, koreksi_data}, items, total, page, per_page}` (`mendekati_tenggat`: CR-268). `items` = kasus `berjalan` diurut
`batas_tahap` menaik (tanpa batas di akhir), bentuk item = item daftar PIC.

### `GET kasus?q=&tahap=&saring=&page=&per_page=` (P, K)

- `q` = nomor / nama terlapor / NIP terlapor; `tahap` 1..9; `saring` `aktif` (berjalan) | `lewat` (berjalan, batas < hari ini) |
  `selesai` | `tidak` (tidak dilanjutkan) | `semua` (bawaan API [I]). Nilai lain → 422. Urut terbaru dulu. Layar Daftar Kasus
  membuka dengan saringan `aktif` (CR-262; bawaan API tetap `semua`).
- Item PIC: `{id, nomor, jalur, tahap, keadaan, mode, terlapor{…}, sumber, tgl_diterima, tahap_mulai, batas_tahap, lewat_hari,
  sisa_hari_kerja, nomor_arsip, dibuat_pada}`. Item K (hanya kasus tahap ≥ 6 berdampak keuangan, FD-06): `{id, nomor, tahap, keadaan, mode,
  terlapor{…}, nomor_arsip, dibatalkan}`. Uraian dan identitas pelapor tidak pernah ada di daftar.
- `terlapor` = snapshot saat registrasi `{nip, nama, jabatan, unit, satker, pangkat_gol, nama_atasan, jenis_asn, penempatan}`.

### `GET pegawai?q=&untuk=` (PIC) — pencarian terlapor/pelapor pegawai (K-35, CR-260, CR-261)

- Hanya **PIC aktif** [I: Biro Keuangan tidak meregistrasi]; selain itu 403 `bukan_petugas_aktif`. `q` (nama atau NIP, tanpa beda
  huruf besar/kecil) di-trim, **3–50 karakter** → selain itu 422 `errors.q`. `untuk` = `terlapor` (hanya PNS termasuk CPNS
  — `id_jenis_pegawai` 1 — dan PPPK 6, `pegawai.status` 1 atau 2 sejak CR-412) | kosong (pelapor: semua pegawai aktif, jenis tidak
  disaring); nilai lain (termasuk `pelapor`) 422 `errors.untuk` (CR-261).
- `{items: [{nip, nama, jabatan, unit, aktif}]}` — maksimal **6**, urut nama lalu NIP. Empat kolom itu + penanda `aktif`
  (`pegawai.status` = 1; CR-412) tanpa data pribadi lain. Validasi registrasi tetap berlaku (AC-D03.2, K-33).
- FE (prototipe `ac()`): pencarian mulai 3 huruf, debounce, hasil menampilkan jabatan dan unit, lalu kartu pegawai terpilih.
  Daftar hasil selalu membuka ke bawah kotak (`UiPencarianServer tetap-di-bawah`, CR-261). Pencarian pelapor tanpa `untuk`.
- Irisan 4 (K-40): Super Admin memakai pola pencarian yang sama di Pengaturan › Tambah petugas; akses role 1 disediakan MAKE-510.
- FE menggulir halaman saat daftar hasil terbuka agar hingga 6 hasil terlihat (CR-262).

### `GET pegawai/{nip}` (PIC) — kartu terlapor sebelum registrasi (K-41, CR-262)

- Hanya **PIC aktif** (403 `bukan_petugas_aktif`). Pegawai aktif PNS (termasuk CPNS)/PPPK → 200 `{nip, nama, jabatan, unit, satker,
  pangkat_gol, nama_atasan, jenis_asn, penempatan, status_kepegawaian}` = snapshot yang akan disalin saat registrasi (bentuk sama
  dengan `kasus.terlapor`; atasan langsung K-30, pangkat K-34) + `status_kepegawaian` `PNS|CPNS|PPPK` (CR-263: **CPNS** bila PNS
  dan pangkat KP Disetujui terakhir `pegawai_kp.id_pangkat` ber-`pangkat.cpns` = 1). Selain itu (tidak ada, tidak aktif, bukan
  PNS/PPPK, NIP tidak valid) → 404.
- Daftar pencarian tetap empat kolom (K-35); kartu ini hanya dimuat setelah PIC memilih terlapor [I]. FE menampilkan status
  kepegawaian, pangkat/golongan, dan atasan langsung seperti prototipe. Kartu Detail Kasus membaca snapshot `kasus.terlapor`
  (tanpa kolom status; skema tidak diubah): CPNS dikenali dari teks pangkat/golongan snapshot yang memuat "CPNS" (golongan
  pangkat CPNS di master `pangkat` yang sama, mis. "CPNS III/a").

### `POST kasus` (P) — registrasi Tahap 1 → 201 detail

FE: tombol "Registrasi" membuka `ConfirmDialog` "Registrasi temuan?" · "Temuan akan diregistrasi dan nomor kasus dibentuk
otomatis." sebelum request (K-39, prototipe `CONF_ACT.registrasi`).

Body: `{sumber (1..7), nomor_sumber?, tgl_diterima (YYYY-MM-DD, ≤ hari ini), pelapor_jenis (pegawai|manual|anonim), nip_pelapor
(pegawai), pelapor_nama (manual, ≤ 150), pelapor_kontak? (manual, ≤ 150), asal_bukti (wajib bila anonim, ≤ 2.000 [I]), nip_terlapor,
uraian (≤ 2.000)}`.

- 422 per kolom (AC-D03.1). Terlapor harus pegawai PNS (`id_jenis_pegawai` 1, CPNS termasuk) atau PPPK (6) berstatus 1 atau 2 →
  selain itu `errors.nip_terlapor` "Terlapor harus pegawai PNS atau PPPK yang terdaftar (belum dihapus) di SIMPEG." (AC-D03.2;
  status 2 diterima dengan peringatan sejak CR-412). Pelapor pegawai tidak boleh sama dengan terlapor (K-33).
- Kolom pelapor yang tidak sesuai jenisnya dikosongkan (manual/anonim tanpa NIP, AC-D03.11).
- Nomor `DT-YYYY-NNNN` (tahun WIB), Tahap 1, `berjalan`, jalur `disiplin` (AC-D03.3). Snapshot terlapor: nama bergelar, jabatan,
  unit, satker, pangkat (PNS: `pegawai_kp` "pangkat (gol)" = riwayat KP Disetujui terakhir, bukan pengajuan Menunggu (K-34, CR-228);
  PPPK: `gol_pppk`), `penempatan` dari nama satker (Q8), nama atasan = pemegang jabatan `id_atasan_es_4 → 3 → 2 → 1` yang terisi
  pertama; bila jabatan itu tidak dipegang pegawai aktif, nama jabatannya. Eselon yang jabatannya dipegang terlapor sendiri (mis.
  terlapor Kasubbag) dilewati, sehingga atasan tidak jatuh ke terlapor (K-30).
- Kasus aktif lain atas terlapor yang sama = peringatan (`pemeriksaan_otomatis.kasus_aktif_lain`), bukan penghalang.

### `GET kasus/{id}` (P, K)

PIC:

```json
{
  "kasus": {"id": 1, "nomor": "DT-2026-0001", "tahun": 2026, "jalur": "disiplin", "tahap": 2, "keadaan": "berjalan", "mode": "normal",
            "tahap_mulai": "…", "batas_tahap": "…", "lewat_hari": 0, "sisa_hari_kerja": 5, "terlapor": {…}, "sumber": 3, "nomor_sumber": "…",
            "tgl_diterima": "…", "asal_bukti": "…", "pelapor_jenis": "anonim", "uraian": "…", "kasus_induk": null,
            "kasus_tergabung": [{"id": 2, "nomor": "…"}], "itikad_buruk": false, "itikad_buruk_catatan": null,
            "nomor_arsip": null, "dibatalkan": false, "dibuat_pada": "…Z", "diubah_pada": "…Z"},
  "isian": {"verifikasi": {"hasil": null, "kewenangan": null, "pola_perkiraan": null, "pola_lainnya_uraian": null, "kode_alasan": null,
                           "tujuan_pengalihan": null, "benturan": null, "benturan_pihak": null, "benturan_uraian": null,
                           "benturan_tindak": null, "diubah_pada": "…Z"}},
  "kelengkapan": {"kurang": {"isian": ["hasil", "kewenangan"], "dokumen": ["D2.1"]}, "galat": {}},
  "dokumen": [{"kode": "D1.2", "nama": "…", "aktif": {…versi terakhir…}, "versi": [{…}, …]}],
  "pemeriksaan_otomatis": {"terlapor_terdaftar": true, "jenis_asn": "PNS", "penempatan": "pusat",
                           "kasus_aktif_lain": [{"id": 3, "nomor": "…", "tahap": 1}]}
}
```

- `isian.verifikasi` null sebelum Tahap 2; `isian.pemeriksaan`, `isian.analisis`, `isian.keputusan` (MAKE-506) null sebelum
  barisnya dibuat (Tahap 3, 4, 5) dan tetap dikirim sesudahnya (ringkasan hanya baca di tahap berikut). `kelengkapan` null bila
  kasus tidak berjalan; untuk tahap ≥ 6 daftar kosong sampai MAKE-508. Dokumen = `{id, id_kasus, kode, versi, nomor, tanggal, penandatangan, kode_alasan, nama_berkas, ukuran, mime,
  diunggah_peran, dibuat_pada}` (tanpa path).
- **Identitas pelapor** (NIP, nama, kontak) tidak ada di detail (K-10 = A): lihat `GET kasus/{id}/pelapor`.
- K (BPD-2, AC-D03.10): `{kasus: {id, nomor, tahap, keadaan, mode, terlapor, nomor_arsip, dibatalkan}, keputusan: {…} (CR-270),
  dokumen: [hanya D5.1, D8.1, D8.2]}`; kasus tahap 1–5 = 404. `keputusan` lihat bagian CR-270.

### `GET kasus/{id}/pelapor` (P)

`{jenis, nip, nama, kontak}` (pegawai: nama bergelar dari `pegawai`). Setiap pembukaan dicatat `audit_logs` entitas
`dis_kasus_pelapor` (K-10 = A). Nama/kontak pelapor manual disamarkan (`***`) di audit tulis `dis_kasus`.

### `PATCH kasus/{id}/isian` (P) → 200 detail

Tahap 1 (K-36, CR-260): isian registrasi dapat diubah selama kasus di Tahap 1 dan berjalan; sesudah Tahap 1 diselesaikan
isian Tahap 1 terkunci (FE hanya baca; BE hanya menerima kolom tahap aktif).

Body: kolom isian tahap berjalan + `tahap?` (bila dikirim dan berbeda → 409 `tahap_berubah`). Kasus tidak berjalan → 409.

- **Tahap 1**: kolom registrasi; seluruh isian diperiksa ulang (aturan `POST kasus`); terlapor baru → snapshot ulang.
- **Tahap 2** (sebagian boleh; kunci yang dikirim saja; `null`/`""` mengosongkan; validasi format): `hasil`
  (`lanjut|hentikan|alihkan|gabung`), `jalur` (`disiplin`; `kode_etik` → 422 "Jalur Kode Etik belum tersedia (menunggu arahan
  pimpinan).", K-3), `kewenangan` (5 opsi referensi), `pola_perkiraan` (0..13), `kode_alasan` (kelompok hentikan/alihkan/gabung,
  aktif), `tujuan_pengalihan` (≤ 255), `id_kasus_induk` (kasus lain yang ada), `benturan` (`tidak|ada`; `null` = belum dijawab), `benturan_pihak`
  (`pic|calon_pemeriksa|pejabat|lainnya`), `benturan_uraian` (≤ 500), `benturan_tindak` (`diganti|mundur|dicatat`), `itikad_buruk`
  (0/1, K-14) + `itikad_buruk_catatan` (≤ 500).
- **Tahap 3–5**: lihat bagian MAKE-506 di bawah. **Tahap 6–9**: lihat bagian MAKE-508 di bawah.

### `POST kasus/{id}/selesaikan` `{tahap}` (P) → 200 detail

Baris kasus dikunci (`FOR UPDATE`); `tahap` wajib (1..9, selain itu 422 `errors.tahap`); berbeda dengan tahap tersimpan, atau kasus
tidak berjalan → **409 `tahap_berubah`** (AC-D03.9). Urutan pemeriksaan:

1. Isian tidak konsisten → **422 `isian_tidak_konsisten`**, `errors.<kolom>` (AC-D03.5): kewenangan `instansi` ⇔ hasil `alihkan`;
   kode alasan harus kelompok yang sama dengan hasil (H01–H04 hentikan, A01–A02 alihkan, G01 gabung (K-32; FE mengisi
   G01 otomatis)); kasus induk harus kasus lain yang berjalan; penanda itikad buruk Tahap 2 hanya untuk hasil `hentikan` dengan
   pelapor pegawai atau manual bernama, bukan anonim (K-31; penanda Tahap 5 `tidak_terbukti`: bagian MAKE-506).
2. Isian/dokumen wajib kurang → **422 `tahap_belum_lengkap`**, `errors.kurang = {isian: [...], dokumen: [...]}` (AC-D03.4, AC-D03.6).
   - Tahap 1: dokumen **D1.2**, **D1.3**.
   - Tahap 2: isian `hasil`, `kewenangan`; `kode_alasan` bila hasil ≠ lanjut; `tujuan_pengalihan` bila alihkan; `id_kasus_induk` bila
     gabung; `benturan_pihak/uraian/tindak` bila benturan ada; `itikad_buruk_catatan` ("Bukti dan dasar penilaian") bila penanda
     itikad buruk dipasang (K-43, sama dengan Tahap 5). Dokumen **D2.1**; **D2.2** bila lanjut; **D2.3** bila
     hentikan/alihkan/gabung. Pernyataan benturan wajib dijawab eksplisit (K-29, DBV-502): tanpa nilai
     bawaan, `benturan` = `null` sampai dijawab dan masuk `kurang.isian` sebagai `benturan`; buka kembali mengosongkannya lagi.

Transisi: baris `dis_tahap_log` tahap lama ditutup (`selesai`, `hari_kerja`, `lewat`), tahap baru dibuka (`batas_hari` = P08;
Tahap 5 = P02, AC-D05.8). Tahap 3–5: bagian MAKE-506.

- Tahap 1 → Tahap 2 (baris `dis_verifikasi` dibuat).
- Tahap 2 `lanjut` → Tahap 3 (baris `dis_pemeriksaan` dibuat; kode alasan/tujuan/induk dikosongkan).
- Tahap 2 lainnya → `keadaan = tidak_dilanjutkan`, `nomor_arsip = ARS-DIS-YYYY-NNNN` (tahun/urut kasus), `batas_tahap = null`, log
  `tidak_lanjut` (catatan `hasil: kode`); `gabung` menautkan `id_kasus_induk` (detail induk memuat `kasus_tergabung`) (AC-D03.7).

### `POST kasus/{id}/buka-kembali` `{alasan}` (P) → 200 detail (FD-20, AC-D03.8)

Hanya kasus `tidak_dilanjutkan` (lainnya → 422 `bukan_tidak_dilanjutkan`); `alasan` wajib ≤ 500. Kasus → Tahap 2 `berjalan`,
isian Tahap 2 dikosongkan (jalur tetap), `nomor_arsip`, tautan induk, dan penanda itikad buruk dilepas; dokumen lama tetap (versi
berikutnya wajib alasan versi). Log `buka_kembali` (catatan = alasan) + Tahap 2 baru.

### `POST kasus/{id}/dokumen` (P, multipart) → 201 dokumen

`{kode, nomor?, tanggal?, penandatangan?, alasan_versi?, berkas}` — aturan `DokumenKasus` (MAKE-503: ≤ 10 MB, pdf/jpg/jpeg/png,
versi > 1 wajib alasan K02–K04). Tambahan [I]: kasus harus berjalan (lainnya 422 `kasus_tidak_berjalan`), jenis dokumen
bertahap ≤ tahap kasus dan jalurnya `semua`/jalur kasus (lainnya 422 `errors.kode`); DK.* lewat koreksi (MAKE-508). D2.2 (surat
tugas) di Tahap 3: versi baru dengan alasan versi yang aktif (tanpa alasan/kode tidak dikenal → 422 `errors.alasan_versi`); alasan
selain **K04** → peringatan Tahap 3 (CR-412 penyisiran 4; semula 422); sesudah Tahap 3 → 422 `errors.kode` (PRD §7.5, K-43).

### `GET kasus/{id}/dokumen/{idDokumen}/berkas` (P; K hanya D5.1/D8.1/D8.2)

Isi berkas, `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, `Cache-Control: private, no-store` (BPD-6).
Dokumen bukan milik kasus / di luar cakupan → 404. Setiap unduhan dicatat `audit_logs` entitas `dis_dokumen_unduh`. Akses pegawai
(G, D5.1/D6.1 kasus sendiri) menyusul MAKE-508.

### `GET kasus/{id}/riwayat` (P)

`{tahap: [{id, jenis (tahap|buka_kembali|tidak_lanjut|koreksi), tahap, mulai, selesai, hari_kerja, batas_hari, lewat, oleh,
catatan, dibuat_pada}], dokumen: [semua versi + oleh]}` urut waktu. Penggabungan dengan `audit_logs` (Jejak Audit) di MAKE-510 [I].

## MAKE-506 — Tahap 3 Pemeriksaan, Tahap 4 Analisis, Tahap 5 Keputusan (PRD §7.5)

Tanpa endpoint baru: isian lewat `PATCH kasus/{id}/isian`, penyelesaian lewat `POST kasus/{id}/selesaikan`, detail lewat
`GET kasus/{id}` (`isian.pemeriksaan|analisis|keputusan`). Aturan umum sama dengan Tahap 2: kunci yang dikirim saja,
`null`/`""` mengosongkan, validasi format saat simpan (422 `errors.<kolom>`), konsistensi saat selesaikan (422
`isian_tidak_konsisten`), kekurangan → 422 `tahap_belum_lengkap` + `errors.kurang{isian[], dokumen[]}`, 409 `tahap_berubah`.
Pilihan jenis hukuman: `GET pengaturan/jenis-hukuman?untuk=<PNS|PPPK>&status=1`; pilihan pejabat: `GET pengaturan/matriks`
(baris aktif yang `ditetapkan`).

### Tahap 3 — isian

`pelaksanaan` (`bap|tanpa`), `indikasi_pidana` (`ada|tidak`, juga boolean/0/1; `null` = belum dijawab, K-42), `pola_utama`
(0..13; 0 = di luar Tabel 1, lihat MAKE-514), `pola_lainnya_uraian` (MAKE-514), `pola_pendukung` (daftar 1..13, unik dan diurutkan, disimpan dipisah koma), `keterkaitan`
(`sangat_kuat|kuat|pendukung|tidak_terkait`), `rekomendasi` (`terbukti|tidak_terbukti`), `dampak` (`unit|instansi|negara`), `hal_memberatkan`,
`hal_meringankan` (≤ 2000), `ketentuan` (daftar ≤ 20 `{peraturan, pasal, ayat?, huruf?, angka?}`; diganti utuh; `peraturan` =
`PP 94/2021` | `Permenparekraf 10/2024`; pasal/ayat/huruf/angka huruf-angka ≤ 10 (`angka` DBV-504, K-43); butir ganda (tanpa beda
huruf besar, angka ikut dibandingkan) → 422 `errors.ketentuan`). `diktum_ketentuan` dirangkai server dari `ketentuan` (per
peraturan: "Pasal 4 huruf f angka 2, Pasal 11 ayat (2) huruf e dan Pasal 14 huruf a Peraturan Pemerintah Nomor 94 Tahun 2021";
kelompok dipisah "; ") [P `ketDiktum()`, `ketLbl()`].

`isian.pemeriksaan`: kolom di atas + `ketentuan[]` (+ `label`), `diktum_ketentuan`, `saran_ketentuan[]` (`{peraturan, pasal, ayat,
huruf, angka: null, label, dipilih}`) dan `catatan_tabel` dari `Config\Disiplin::$tabelSatu` (Tabel 1 SK Sesmen 116/2026): PNS → semua butir
PP 94/2021 pola utama; PPPK → hanya butir Pasal 5 dipetakan ke Permenparekraf 10/2024 Pasal 4 huruf sama (AC-D05.2).

Selesaikan: wajib keenam kolom pilihan + `ketentuan` (≥ 1) bila rekomendasi `terbukti` (AC-D05.1); pola pendukung sama dengan
pola utama → `isian_tidak_konsisten` `errors.pola_pendukung`. Dokumen **D3.1, D3.2, D3.3, D3.4, D3.5**; D3.3 tidak wajib bila
`tanpa` (AC-D05.3). → Tahap 4 (baris `dis_analisis` dibuat, batas P08).

### Tahap 4 — isian

`usulan_tingkat` (`ringan|sedang|berat|tidak_terbukti`, DBV-503), `id_matriks` (baris matriks **aktif** dan `ditetapkan`; lainnya
422 `errors.id_matriks`, AC-D05.5), `catatan_kepegawaian`, `catatan_hukum` (≤ 2000, opsional). `isian.analisis` = `{usulan_tingkat,
pejabat: {id, penetap, pemutus, sah} | null, catatan_kepegawaian, catatan_hukum, diubah_pada}`.

Selesaikan: wajib `usulan_tingkat`, `id_matriks`; matriks dinonaktifkan sesudah dipilih → `isian_tidak_konsisten`
`errors.id_matriks`. Tanpa dokumen wajib (D4.1 opsional, AC-D05.4). → Tahap 5: baris `dis_keputusan` dibuat dengan snapshot
`pejabat_penetap`/`pemutus_keberatan` dari matriks dan `pelanggaran` = diktum Tahap 3; batas tahap = **P02** (AC-D05.8).

### Tahap 5 — isian

`nomor` (≤ 100), `tanggal` (YYYY-MM-DD, tidak melewati hari ini WIB), `hasil` (`terbukti|tidak_terbukti`), `id_jenis_hukuman`
(jenis **aktif** dengan `untuk` = `jenis_asn` terlapor; lainnya 422 `errors.id_jenis_hukuman`, AC-D05.6; kelompok `ditunda`
di-seed nonaktif, K-11), `pelanggaran` (≤ 5000), `dampak_keuangan` (≤ 500; bila `id_jenis_hukuman` dikirim tanpa
`dampak_keuangan`, terisi dari jenis [P `dkText()`]: persen tunkin → "Pemotongan tunjangan kinerja P% selama M bulan" (PPPK BPOP:
selisih honorarium), selain itu keterangan keuangan jenis atau "Tidak ada"), `itikad_buruk` (0/1) + `itikad_buruk_catatan` (≤ 500),
`penandatangan` (≤ 150) + `penandatangan_sebagai` (`plt|plh|definitif`; `definitif` = pejabat definitif lain, DBV-512/CR-412):
penandatangan sebenarnya bila berbeda dari pejabat penetap hasil
snapshot (DBV-504, K-43 butir 6a); keduanya kosong = ditandatangani pejabat penetap.

`isian.keputusan` = `{nomor, tanggal, hasil, pejabat_penetap, pemutus_keberatan, penandatangan, penandatangan_sebagai, id_jenis_hukuman, pelanggaran, dampak_keuangan,
hukuman: snapshot | null, diputus_pada, diubah_pada}`; `hukuman` = `{nama, dasar, untuk, tingkat, upaya, masa_bulan, persen_tunkin,
blokir_kgb_pangkat, blokir_promosi, berdampak_keuangan, pemberhentian}` sesudah Tahap 5 selesai (FD-17).

Selesaikan: wajib `nomor`, `tanggal`, `hasil`; bila `terbukti` juga `id_jenis_hukuman`, `pelanggaran`, `berdampak_keuangan`
(CR-410) dan `dampak_keuangan` bila berdampak = Ya (jenis
nonaktif/tidak sesuai → `isian_tidak_konsisten`); bila salah satu dari `penandatangan`/`penandatangan_sebagai` diisi, pasangannya
masuk `kurang.isian`. **Plt/Plh (K-44; sejak CR-409 PERINGATAN, bukan 422):** bila `hasil` `terbukti`, `penandatangan_sebagai`
`plt|plh`, dan tingkat jenis hukuman `sedang|berat` → `kelengkapan.peringatan` `{kolom: penandatangan_sebagai, pesan: "Menurut SE
Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan."}`; selesaikan tetap diterima
(lihat bagian CR-409). Penanda itikad buruk (K-31, AC-D05.9) hanya bila hasil `tidak_terbukti` dan
pelapor pegawai/manual bernama (lainnya `isian_tidak_konsisten` `errors.itikad_buruk`), wajib `itikad_buruk_catatan` (dasar
penilaian). Dokumen **D5.1**. Saat selesai: `terbukti` → atribut jenis disalin ke kolom `hk_*` + `diputus_at` (snapshot, tidak
berubah walau master diubah, AC-D05.7); `tidak_terbukti` → `id_jenis_hukuman`, `pelanggaran`, `dampak_keuangan`, `hk_*`
dikosongkan. → Tahap 6, baris `dis_penyampaian` fase `ba` (batas P08); isian Tahap 6–9 di bagian MAKE-508.
Hasil `tidak_terbukti` tetap melalui Tahap 6 (penyampaian, pemulihan nama baik), lalu **melewati Tahap 7 dan 8** dan langsung ke
**Tahap 9 Penutupan** (K-43, AC-D07.15); dipasang MAKE-508 (`PenyampaianPenutupan`).

### Keputusan asumsi MAKE-506 (K-43, Sahisnu 14-12-2026)

Asumsi [I] MAKE-506 nomor 1, 3, 4, dan 7 disetujui apa adanya. Perubahan dan penegasan:

1. Tabel 1 tetap di `Config\Disiplin::$tabelSatu` (bukan tabel). Ketentuan mendapat kolom `angka` lewat **DBV-504** (menunggu
   review DB Validator; isian `ketentuan[].angka`); bab/butir Kode Etik ditunda sampai K-3.
2. Hasil `tidak_terbukti` lanjut ke Tahap 6, lalu melewati Tahap 7 dan 8 ke Penutupan (AC-D07.15, MAKE-508).
3. "Bukti dan dasar penilaian" itikad buruk wajib di Tahap 2 **dan** Tahap 5 (CR-264).
4. Usulan Tahap 4 tidak mengikat hasil Tahap 5.
5. Tahap 5 mendapat isian penandatangan sebenarnya (Plt/Plh) bila berbeda dari pejabat penetap hasil snapshot: lewat **DBV-504**
   (`penandatangan`, `penandatangan_sebagai`; snapshot `pejabat_penetap` tidak berubah).
6. D2.2 tetap dapat diganti selama Tahap 3 dengan alasan K04 (CR-264 menambah test tanpa alasan dan dengan kode lain).

### Aturan Plt/Plh Tahap 5 (K-44, Sahisnu 14-12-2026, CR-265) — **diganti CR-409 (28-12-2026): peringatan, bukan 422**

SE Kepala BKN Nomor 1/SE/I/2021 butir 3.b.5.f: Plt/Plh hanya dapat menjatuhkan hukuman disiplin tingkat **ringan**. Selesaikan
Tahap 5 ditolak 422 `isian_tidak_konsisten` `errors.penandatangan_sebagai` bila hasil `terbukti`, `penandatangan_sebagai`
`plt|plh`, dan tingkat jenis hukuman terpilih `sedang` atau `berat`. Tanpa penandatangan sebenarnya, aturan tidak berlaku.
Hasil `tidak_terbukti` dengan Plt/Plh tetap boleh — **perlu dikonfirmasi ke Biro Hukum** (K-44). `PATCH isian` tidak menolak
(pola modul: konsistensi diperiksa saat selesaikan).

## MAKE-508 — Tahap 6 Penyampaian, Tahap 7 Eksekusi SDM, Tahap 8 Eksekusi Keuangan, Tahap 9 Penutupan (PRD §7.7)

Endpoint tetap `PATCH kasus/{id}/isian`, `POST kasus/{id}/selesaikan` `{tahap}`, `POST kasus/{id}/dokumen` (P); pola galat sama
dengan MAKE-506 (409 `tahap_berubah`, 422 `tahap_belum_lengkap` + `errors.kurang{isian[], dokumen[]}`, 422 `isian_tidak_konsisten`
per kolom). Logika di `App\Libraries\Disiplin\PenyampaianPenutupan`. `GET kasus/{id}` (P) menambah `isian.penyampaian`,
`isian.upaya`, `isian.eksekusi`, `isian.penutupan` (null bila barisnya belum ada). Tanggal `YYYY-MM-DD`; "hari ini" = WIB.

### Tahap 6 — fase `ba` (berita acara penyampaian)

Isian: `tgl_penyampaian`, `tgl_diterima` (tanggal, tidak melewati hari ini), `hadir` (boolean/0/1). Kunci fase `masa` dikirim di
fase `ba` → 422 per kolom. Selesaikan: wajib `tgl_penyampaian`, `hadir`; `tgl_diterima` bila tidak hadir; dokumen **D6.1**;
`tgl_penyampaian` < tanggal keputusan atau `tgl_diterima` < `tgl_penyampaian` → `isian_tidak_konsisten`. Tanggal diterima =
tanggal penyampaian bila hadir.

- **Terbukti** → fase `masa` (tahap tetap 6, log Tahap 6 tetap terbuka): `batas_upaya` = diterima + **P07** HK, `rencana_efektif`
  = diterima + **15 HK (PNS) / 10 HK (PPPK)** (hari libur `hari_libur` status 1 dilewati, AC-D07.1/2); `batas_tahap` kasus =
  `rencana_efektif` [I]; **N06** ke terlapor.
- **Tidak terbukti** (AC-D07.15) → fase `selesai`, **Tahap 9** (log 5 → 6 → 9; Tahap 7/8 tanpa log, blokir, riwayat, N10);
  **N12** ke terlapor.

### Tahap 6 — fase `masa` (upaya administratif dan tanggal efektif)

Isian (dicatat PIC, `dicatat_peran = pic`; pencatatan terlapor lewat `saya/keputusan` menyusul):

- `upaya_tgl_pengajuan` (wajib pertama kali; membuat baris `dis_upaya_administratif` dengan `jenis` = `hk_upaya` keputusan,
  `pemutus` = BPASN untuk banding, selain itu snapshot `pemutus_keberatan`; **CR-409:** sebelum diterima, sesudah `batas_upaya`,
  atau jenis tanpa hak upaya (dicatat sebagai `keberatan` [I]) → tetap dicatat + `kelengkapan.peringatan`, bukan 422
  `masa_upaya_berakhir`; tidak dapat dikosongkan [I]), `upaya_alasan` (≤ 5000),
  `putusan` (`memperkuat|memperingan|memperberat|mengubah|mencabut|membatalkan|tidak_diterima`), `nomor_putusan` (≤ 100),
  `tgl_putusan` (tidak melewati hari ini), `tgl_berlaku` (tanggal), `id_jenis_hukuman_pengganti` (jenis aktif, `untuk` = status
  terlapor; mengganti `dis_keputusan.id_jenis_hukuman` + snapshot `hk_*` + `dampak_keuangan`, jenis semula disimpan di
  `id_jenis_hukuman_semula`/`hk_semula_nama`; `null` memulihkan jenis semula dengan snapshot diambil ulang dari master [I]).
  Jenis tanpa upaya (`hk_upaya` bukan keberatan/banding) → 422 per kolom.
- `tanpa_upaya` (0/1): hanya jenis tanpa upaya dan belum ada pengajuan ("Tandai tidak ada upaya administratif").

`isian.penyampaian` = `{fase, tgl_penyampaian, hadir, tgl_diterima, jenis_upaya, pemutus_upaya, batas_upaya, masa_upaya_lewat,
tanpa_upaya, rencana_efektif, tgl_efektif, tgl_akhir, blokir[{jenis, mulai, akhir, dibuka_pada, alasan_buka}], diubah_pada}`;
`isian.upaya` = `{jenis, tgl_pengajuan, alasan, dicatat_peran, pemutus, putusan, nomor_putusan, tgl_putusan, tgl_berlaku,
hukuman_semula: {id, nama} | null, diubah_pada}`.

Selesaikan = **"Tetapkan tanggal efektif"**:

- Ada upaya: wajib `putusan`, `nomor_putusan`, `tgl_putusan`; `id_jenis_hukuman_pengganti` untuk memperingan/memperberat/mengubah
  (pengganti pada putusan lain → `isian_tidak_konsisten`); `tgl_berlaku` kecuali mencabut/membatalkan/tidak_diterima; dokumen
  **D6.2 + D6.3**; `tgl_putusan` < pengajuan atau `tgl_berlaku` < diterima → `isian_tidak_konsisten`.
- Tanpa upaya dan masa upaya belum berakhir: tanggal efektif tetap dapat ditetapkan dan "tidak ada upaya" dapat ditandai (juga untuk
  jenis yang berhak upaya) dengan **peringatan** `batas_upaya` (CR-411, penyisiran 1–2; sebelumnya 422 AC-D07.3); upaya yang masuk
  kemudian dalam batas ditangani lewat koreksi/pemulihan FD-21.
- **Mencabut/Membatalkan** → fase `selesai` tanpa tanggal efektif, **Tahap 9**, tanpa blokir/riwayat (AC-D07.4); N09 + N12.
- Selain itu: efektif = tanggal yang ditetapkan PIC di body selesaikan (`tgl_efektif`, CR-411) atau hasil hitungan (`efektif_hitungan`:
  `tgl_berlaku` putusan, atau `rencana_efektif` tanpa putusan / tidak dapat diterima); `tgl_akhir` = efektif
  + `hk_masa_bulan` (null bila masa 0); baris `dis_blokir` `kgb_pangkat`/`promosi` sesuai `hk_blokir_*` bila masa > 0 (FD-14);
  **Tahap 7**; **N10** ke terlapor (+ petugas Biro Keuangan aktif bila `hk_berdampak_keuangan`); N09 bila ada putusan.
  Jenis pengganti menentukan masa, blokir, dan dampak keuangan (AC-D07.5).

### Tahap 7 — Eksekusi SDM

Tanpa isian; D7.1 opsional. `isian.eksekusi.dampak[]` = tabel dampak `{layanan: riwayat_disiplin|kgb|kenaikan_pangkat|
promosi_mutasi, label, terdampak, sampai}`. Kelengkapan: jenis hukuman belum dipetakan ke `jenis_hukdis` (K-28) →
`isian_tidak_konsisten` `errors.id_jenis_hukdis`; dokumen D5.1 (sudah ada sejak Tahap 5).

Selesaikan menulis **riwayat hukdis** lewat `riwayatService->tambah()` dalam transaksi yang sama (FD-13, AC-D07.6), dengan konteks
sistem (`role` 1, `sub` = PIC, klaim `sumber = disiplin`, K-26): `id_jenis_hukdis` + `id_tingkat_hukdis` dari pemetaan, `id_pangkat`
dari `pegawai_kp` (PPPK: kosong, K-26), `tmtsk` = efektif, `no_sk`/`tgl_sk` = nomor/tanggal keputusan, `masa_hukuman` =
"N Bulan/Tahun" atau "Tanpa masa hukuman" [I], `akhir_hukdis` = `tgl_akhir`, `aturan_dilanggar` = diktum Tahap 3 (fallback dasar
jenis), `alasan_hukuman` = pelanggaran keputusan (keduanya dipotong ≤ 255 byte, akhiran "..."), `keterangan` = "Ditulis otomatis
modul Disiplin · <nomor kasus>", lampiran SK (kode 7) = salinan versi terakhir **D5.1**. Galat validasi riwayat → **422
`riwayat_gagal`** dengan `errors` riwayat (mis. `id_pangkat`), tahap tetap 7, tanpa baris/berkas sisa (AC-D07.7). Sukses →
`dis_eksekusi.id_riwayat_hukdis`, `riwayat_ditulis_at`, `sdm_selesai_at`; **Tahap 8** bila `hk_berdampak_keuangan`, selain itu
**Tahap 9** (AC-D07.8).

### Tahap 8 — Eksekusi Keuangan

Saat dimulai: `periode_seharusnya` = bulan efektif bila tanggal efektif ≤ **P09**, selain itu bulan berikutnya (AC-D07.9).
Isian: `periode_realisasi` (`YYYY-MM`), `nilai_potongan` (angka ≥ 0, ≤ 2 desimal; dikirim sebagai string/angka, dikembalikan
string), `alasan_terlambat` (≤ 500). **Arti `alasan_terlambat` sejak CR-411 = alasan selisih periode** (label layar "Alasan selisih
periode"): wajib bila periode realisasi **sesudah** periode seharusnya (terlambat) **atau sebelum** bulan tanggal efektif (lebih awal;
juga `kelengkapan.peringatan` `periode_realisasi`, bukan 422 seperti CR-270). Selesaikan: wajib realisasi + nilai (+ alasan bila
berselisih); dokumen **D8.1 + D8.2**. → `keuangan_selesai_at`, **Tahap 9** (alasan dikosongkan bila tidak berselisih).
`isian.eksekusi` = `{id_riwayat_hukdis, riwayat_ditulis_pada, sdm_selesai_pada, dampak[], periode_seharusnya, periode_realisasi,
nilai_potongan, alasan_terlambat, keuangan_selesai_pada, diubah_pada}`.

### Tahap 9 — Penutupan

Isian: `cek_riwayat`, `cek_keuangan`, `cek_dokumen`, `cek_blokir`, `cek_pemulihan_nama_baik` (0/1), `catatan` (≤ 500). Wajib
dicentang [I]: jalur berhukuman → `cek_riwayat`, `cek_keuangan`, `cek_dokumen`, `cek_blokir`; jalur pemulihan (tidak terbukti
atau dicabut/dibatalkan) → `cek_dokumen`, `cek_pemulihan_nama_baik`. D9.1 opsional. `isian.penutupan` = centang + `jalur_pemulihan`,
`cek_wajib[]`, `catatan`, `ditutup_pada`, `pencocokan{jenis_hukuman, nomor_keputusan, riwayat{id, jenis_hukdis, tmtsk,
akhir_hukdis, no_sk, status} | null, berdampak_keuangan, realisasi_keuangan{periode, nilai_potongan} | null, blokir[],
jumlah_dokumen}`. Selesaikan → `ditutup_at/oleh`, keadaan **`selesai`**, nomor arsip `ARS-DIS-<tahun>-<urut>`, `batas_tahap`
null, log Tahap 9 ditutup.

### Notifikasi (K-25, §7.12)

`inbox`/`inbox_msg` modul `disiplin`, `id_rwy` = id kasus, `status_sumber` = tahap saat aksi; ditulis di dalam transaksi, push
di-enqueue sesudah commit (AC-D07.13). Isi tanpa uraian/pelapor (BPD-8). N06/N09/N10/N12 tipe 2 ke terlapor (url
`/disiplin/keputusan`, PRD §6.2 Keputusan Saya); N10 tembusan tipe 4 ke petugas Biro Keuangan aktif (url `/disiplin/kasus/{id}`). Pelaku aksi
tidak menerima notifikasi atas aksinya sendiri.

### Belum dikerjakan (lanjutan MAKE-508)

Koreksi/pemulihan FD-21 (AC-D07.11), job `disiplin:harian` buka blokir + N11 (AC-D07.10), menu pegawai `saya/keputusan` +
pencatatan upaya oleh terlapor + N08 (AC-D07.12), Koreksi Data + N03, `StatusBlokirDisiplin` untuk modul layanan. → Kontrak beku di bagian **MAKE-516** (K-55), kecuali `StatusBlokirDisiplin` (titik sambung modul layanan, K-12; di luar kontrak ini).

### Asumsi [I] MAKE-508 (perlu keputusan Sahisnu)

1. K-26 dipasang di definisi riwayat Hukdis: golongan tidak wajib untuk PPPK (`id_jenis_pegawai` 6) di semua jalur; tanggal
   berakhir boleh kosong untuk jenis tanpa masa bila penulis = modul Disiplin (klaim `sumber = disiplin`). Form riwayat hukdis FE
   masih menandai golongan wajib.
2. `masa_hukuman` jenis tanpa masa = "Tanpa masa hukuman".
3. `aturan_dilanggar` = diktum Tahap 3 dan `alasan_hukuman` = teks pelanggaran keputusan, dipotong 255 byte dengan akhiran "...".
4. Hasil tidak terbukti: tidak ada masa upaya/tanggal efektif; langsung Tahap 9 sesudah fase `ba`.
5. Putusan Membatalkan tidak menandai `dis_kasus.dibatalkan` (penanda itu milik koreksi FD-21).
6. Fase `masa`: `batas_tahap` kasus = `rencana_efektif`. → **Diubah CR-266 butir a** (lihat bagian CR-266).
7. Hukuman pengganti mengganti jenis yang berlaku di `dis_keputusan` (snapshot ikut); pengganti dikosongkan → jenis semula
   dengan snapshot dari master saat itu. → **Diubah CR-266 butir b** (DBV-506: pulih dari simpanan semula, bukan master).
8. Daftar periksa Tahap 9 wajib per jalur (4 butir berhukuman, termasuk `cek_keuangan` walau tanpa dampak keuangan; 2 butir pemulihan).
9. URL notifikasi terlapor `/disiplin/keputusan` (PRD §6.2, route Keputusan Saya; review Sahisnu 15-12-2026); petugas Biro Keuangan `/disiplin/kasus/{id}`.
10. `upaya_tgl_pengajuan` tidak dapat dihapus sesudah dicatat; pemutus banding = "Badan Pertimbangan Aparatur Sipil Negara (BPASN)".
11. Lampiran SK riwayat = D5.1 versi terakhir; batas riwayat 5 MB / jpg-png-gif-pdf lebih ketat dari dokumen Disiplin, sehingga
    D5.1 di luar batas itu menghasilkan `riwayat_gagal`. → **Ditambah CR-266 butir c** (dicek saat unggah dan saat Tahap 5 selesai).

Status review Sahisnu (15-12-2026): butir 2, 3, 4, 5, 8, 10 **disetujui**; butir 9 diubah ke `/disiplin/keputusan`; butir 1 →
CR-267 (form riwayat hukdis FE Kepegawaian); butir 6, 7, 11 → CR-266 (dikerjakan sebelum MAKE-509). Catatan untuk MAKE-509: DTO
kasus memuat status Dicabut/Dibatalkan dari putusan upaya (tampil di Tahap 9 dan Keputusan Saya); label butir keuangan Tahap 9
"Realisasi keuangan sesuai keputusan (atau tidak ada dampak)".

## CR-266 — tenggat menunggu putusan, snapshot hukuman semula, batas D5.1 (review Sahisnu atas MAKE-508, 15-12-2026)

### a. Menunggu putusan upaya administratif (asumsi 6)

- Kasus **menunggu putusan** = berjalan, Tahap 6, punya baris `dis_upaya_administratif` (pengajuan sudah dicatat) dengan
  `putusan` NULL (`KasusDisiplin::sqlMenungguPutusan`).
- Kasus itu **tidak dihitung lewat tenggat**: tidak masuk KPI `tugas.kpi.lewat_tenggat` dan saringan `kasus?saring=lewat`; DTO
  daftar/detail `menunggu_putusan: true`, `lewat_hari: 0`, `sisa_hari_kerja: null`. FE menampilkan tenggat "Menunggu putusan".
- Tanpa upaya: tenggat tetap `rencana_efektif` (MAKE-508).
- Putusan dicatat (NULL → nilai): `batas_tahap` = yang lebih akhir dari `rencana_efektif` dan hari ini + P08 [I], sehingga masa
  menunggu putusan tidak membuat Tahap 6 langsung lewat tenggat. Putusan dikosongkan kembali → `batas_tahap` = `rencana_efektif`
  (kasus kembali menunggu).
- Ketepatan waktu SK F.3 (dashboard, MAKE-51x) dihitung dari `dis_tahap_log.lewat` saat tahap ditutup terhadap `batas_tahap`
  di atas; selama menunggu putusan, Tahap 6 tidak dapat ditutup (putusan wajib), jadi masa menunggu tidak dihitung terlambat.
  Dashboard MAKE-51x wajib memakai `sqlMenungguPutusan` untuk KPI "Lewat tenggat" kasus berjalan.

### b. Snapshot lengkap hukuman semula (asumsi 7, DBV-506 — APPROVE WS-2 @`37edf6db`, 15-12-2026)

- Pengganti pertama kali dipasang: `dis_keputusan.id_jenis_hukuman`, `hk_nama`, semua `hk_*`, dan `dampak_keuangan` disalin ke
  `dis_upaya_administratif.id_jenis_hukuman_semula`, `hk_semula_nama`, `hk_semula_*`, `dampak_keuangan_semula`. Pengganti diganti
  lagi → simpanan tetap (hukuman Tahap 5).
- Pengganti dikosongkan → `dis_keputusan` dipulihkan **persis** dari simpanan (termasuk dampak keuangan suntingan PIC), lalu
  simpanan dikosongkan. Baris tanpa simpanan (sebelum DBV-506) dipulihkan dari master sebagai cadangan.
- DTO `isian.upaya.hukuman_semula` = `{id, nama, tingkat, dampak_keuangan}`.

### c. D5.1 memenuhi batas lampiran riwayat hukdis (asumsi 11)

- Batas satu sumber: `Hukdis::lampiran()` kode `LAMPIRAN_SK_HUKDIS` (5 MB; jpg, jpeg, png, gif, pdf) lewat
  `DokumenKasus::aturanLampiranRiwayat()`.
- `POST kasus/{id}/dokumen` kode `D5.1` di luar batas → 422 `errors.berkas`: "Keputusan (D5.1) akan dilampirkan ke riwayat
  hukuman disiplin pegawai, jadi berkasnya maksimal 5 MB dengan jenis jpg, jpeg, png, gif, pdf. Unggah ulang berkas yang memenuhi
  batas itu." Dilewati bila hasil keputusan sudah `tidak_terbukti` (tanpa riwayat hukdis) [I].
- `POST kasus/{id}/selesaikan` Tahap 5 hasil `terbukti` dengan D5.1 terakhir di luar batas → 422 `isian_tidak_konsisten`
  `errors["D5.1"]` (pesan sama); juga tampil di `kelengkapan.galat["D5.1"]`. FE: petunjuk batas di baris D5.1 Tahap 5 (hasil
  bukan tidak terbukti) dan galat server di baris itu.
- `riwayat_gagal` Tahap 7 tetap sebagai pengaman terakhir.

Status review Sahisnu (15-12-2026): asumsi [I] CR-266 **disetujui** (tenggat = yang lebih akhir dari rencana efektif dan hari ini + P08 saat putusan dicatat; pemeriksaan D5.1 dilewati untuk tidak terbukti; baris upaya pra-DBV-506 dipulihkan dari master; DTO `hukuman_semula` + tingkat dan dampak keuangan). DBV-506 APPROVE WS-2 @`37edf6db`.

## MAKE-514 — pola "Di luar Tabel 1 (lainnya)" (K-46, DBV-505)

Dasar: SK Sesmen 116/2026 Lampiran huruf B dan huruf C angka 2 huruf a–b (Tabel 1 hanya alat bantu identifikasi awal); modul
menangani semua pelanggaran disiplin. Kode pola tetap 0..13; label kode 0 = "Di luar Tabel 1 (lainnya)".

- **Isian** `pola_lainnya_uraian` di Tahap 2 (`dis_verifikasi`, terhadap `pola_perkiraan`) dan Tahap 3 (`dis_pemeriksaan`, terhadap
  `pola_utama`): teks ≤ 200 karakter, dirapikan, `''`/`null` mengosongkan. Diisi saat pola akhir (kiriman atau tersimpan) ≠ 0 →
  422 `errors.pola_lainnya_uraian` "Uraian perbuatan hanya diisi untuk pola "Di luar Tabel 1 (lainnya)"."; > 200 → 422
  "Uraian perbuatan maksimal 200 karakter.". Pola diganti dari 0 ke 1..13/`null` → uraian dikosongkan dalam UPDATE yang sama
  (CHECK DBV-505). Hasil Tahap 2 dikosongkan (`kosongkanVerifikasi`) → uraian ikut kosong.
- **Wajib** saat selesaikan: pola 0 tanpa uraian → 422 `tahap_belum_lengkap` `kurang.isian` `pola_lainnya_uraian` (Tahap 2 apa pun
  hasilnya, Tahap 3).
- **Keterkaitan** (Tahap 3): pola utama 0 → `keterkaitan` diisi server `tidak_terkait` ("Tidak terkait Tabel 1"); mengirim nilai
  lain saat pola 0 → 422 `errors.keterkaitan`; `tidak_terkait` untuk pola 1..13 → 422; pindah dari pola 0 ke 1..13 mengosongkan
  `tidak_terkait`. Selesaikan memeriksa pasangan yang sama (`isian_tidak_konsisten` `keterkaitan`) untuk data lama.
- **Saran Tabel 1**: pola 0 → `saran_ketentuan` `[]`, `catatan_tabel` `null`; ketentuan diisi manual ("Tambah ketentuan lain").
- **DTO**: `isian.verifikasi.pola_lainnya_uraian`, `isian.pemeriksaan.pola_lainnya_uraian`.
- **FE**: Tahap 2/3 menampilkan kotak "Uraian perbuatan (di luar Tabel 1)" (wajib, penghitung n/200) bila pola 0; Tahap 3 mengunci
  keterkaitan "Tidak terkait Tabel 1" dan mengganti saran Tabel 1 dengan catatan "Ketentuan diisi manual (SK 116 …)";
  "Tidak terkait Tabel 1" tidak ditawarkan untuk pola 1..13; ringkasan Tahap 4 "Di luar Tabel 1 (lainnya): <uraian>".
- **Belum**: laporan/dashboard kelompok "Di luar Tabel 1" beserta daftar uraian (MAKE-51x).

Asumsi [I] MAKE-514:

1. Uraian wajib di Tahap 2 setiap kali perkiraan pola = 0, apa pun hasil verifikasinya (perkiraan pola tetap opsional).
2. Tahap 3 tidak mengambil isian awal dari Tahap 2 (pola utama dipilih ulang, kode yang sudah ada sebelum MAKE-514), sehingga
   uraian Tahap 2 tidak disalin ke Tahap 3.
3. Pola pendukung tetap hanya 1..13 (kode 0 bukan pola pendukung).

Status review Sahisnu (15-12-2026): asumsi 1–3 **disetujui**; tangkapan layar sesuai dan sudah dicocokkan Sahisnu dengan
prototipe v31 (yang sudah memuat fitur ini).

## CR-268 — KPI "Mendekati tenggat (≤ 2 HK)" di Tugas Saya (PRD v1.10 K-48, AC-D03.12, AC-D04.8)

- `GET tugas` → `kpi.mendekati_tenggat` (int): kasus `berjalan` dengan sisa 0..2 hari kerja sampai `batas_tahap`
  (hari ini ≤ `batas_tahap` < hari kerja ke-3 sesudah hari ini, libur SIMPEG ikut), jadi sama dengan `sisa_hari_kerja` 0..2 pada
  item. Kasus lewat tenggat, kasus tidak berjalan, dan kasus **menunggu putusan** upaya administratif (CR-266) tidak dihitung.
- Tahap 6 fase masa tanpa upaya dihitung terhadap rencana tanggal efektif (`batas_tahap` = `rencana_efektif`; K-54 butir 2).
- Batas 2 HK = konstanta `KasusDisiplin::BATAS_MENDEKATI_TENGGAT_HK` (FE: `BATAS_MENDEKATI_TENGGAT_HK` di `constants.ts`, hanya
  untuk label), bukan parameter Disiplin [I].
- FE Tugas Saya: empat kartu KPI urutan [P `vTugas()`] v31 — Perlu dilengkapi, Mendekati tenggat (≤ 2 HK), Lewat tenggat,
  Permohonan koreksi data; kartu tidak dapat diklik (v31 juga tidak).

Asumsi [I] CR-268:

1. Tanggal tak berhari kerja (akhir pekan/libur) sesudah hari kerja ke-2 tetap bersisa 2 HK, sehingga ikut dihitung.
2. Kartu "Permohonan koreksi data" berwarna netral (`primary`, seperti v31) agar tidak sama dengan kartu "Mendekati tenggat"
   (`warning`, emas di v31).

Status review Sahisnu (24-12-2026): asumsi 1 dan 2 **disetujui**; tangkapan layar sesuai.

## CR-269 — pola pendukung untuk pola di luar Tabel 1 dan catatan pelapor anonim (K-53 butir 1 dan 2, prototipe v31)

- `PATCH kasus/{id}/isian` Tahap 3: pola utama akhir = 0 ("Di luar Tabel 1 (lainnya)") tidak berpola pendukung [P v31 `polaPendHtml`
  hanya untuk pola 1..13]. Memilih `pola_utama: 0` mengosongkan `pola_pendukung` (NULL) dalam UPDATE yang sama; mengirim
  `pola_pendukung` tak kosong saat pola akhir = 0 → 422 `errors.pola_pendukung` "Pola pendukung tidak berlaku untuk pola "Di luar
  Tabel 1 (lainnya)"."; `pola_pendukung: []` tetap diterima.
- `selesaikan` Tahap 3: baris lama (sebelum CR-269) dengan pola utama 0 dan pola pendukung terisi → 422 `isian_tidak_konsisten`
  `errors.pola_pendukung` (pesan sama); memilih ulang pola 0 mengosongkannya.
- FE Tahap 3: isian pola pendukung hanya tampil bila pola utama terisi dan bukan 0 (v31: `f.pola && f.pola !== POLAL`); memilih pola 0
  mengirim `{ pola_utama: 0, pola_pendukung: [] }` bila sebelumnya ada pola pendukung.
- FE Tahap 2 (hasil `hentikan`) dan Tahap 5 (hasil `tidak_terbukti`): pelapor anonim → catatan "Pelapor anonim: penilaian itikad buruk
  tidak dapat dicatat." [P v31 `itkFields`] di tempat isian itikad buruk (`UiNotice` nada `info`; v31 bernada abu-abu [I]).

Asumsi [I] CR-269:

1. Pola pendukung juga disembunyikan selama pola utama belum dipilih (perilaku v31), bukan hanya saat pola 0.
2. Catatan pelapor anonim memakai `UiNotice` nada `info`: komponen bersama belum punya nada abu-abu seperti `note(…, "gray")` v31.

Status review Sahisnu (24-12-2026): asumsi 1 dan 2 **disetujui**; tangkapan 03 diambil ulang dengan data tiruan `kurang` yang
benar (FE membaca `kelengkapan.kurang` dari server, bukan bug).

## MAKE-516 — kontrak beku: menu pegawai, Koreksi Data, koreksi/pemulihan FD-21, Beranda, job harian (PRD v1.11 K-55, K-56)

**Status:** dibekukan ulang sesudah keputusan Sahisnu 24-12-2026 (K-56): asumsi 1, 2, 3, 4, 6, 7, 8, 9, 11, 15, 16, 17, 18
disetujui; 5, 12, 14 diubah; 10 dan 13 disetujui dengan syarat; DBV-507 opsi A. Bagian yang bergantung pada skema baru diberi tanda
**[DBV-507]** (seed D6.5) atau **[DBV-508]** (penanda koreksi dibatalkan): **DBV-507 APPROVE WS-2 @`88373f7f`** dan **DBV-508
APPROVE WS-2 @`f4a423d6`** (24-12-2026; keadaan sebelum koreksi tetap diturunkan dari data yang ada, tanpa kolom snapshot).

Dibekukan sebelum koding (K-55): sisa BE irisan 3 + BE Beranda (`saya/beranda`, K-49), sehingga MAKE-509 murni FE. Acuan: PRD
§6.1 (baris MAKE-516), §7.7 (menu pegawai, koreksi/pemulihan, job harian), §7.8 (Beranda), §7.12 (notifikasi); prototipe v31
`vKeputusan()`, `vKeberatan()`, `vKoreksiData()`, `vTugas()` (permohonan koreksi data), `fieldsHtml()`/`needs()` mode koreksi,
`applyKoreksi()`, `checkMasa()`, `vBeranda()`, `stats()`/`mask()`. Pola umum tetap (amplop, halaman, tanggal WIB, galat
`code` + `errors.<kolom>`, notifikasi ditulis di transaksi + push sesudah commit, BPD-8 tanpa isi kasus).

### Gerbang dan akses

| Kelompok | Filter route | Pemeriksaan service |
|---|---|---|
| `saya/*` (G) | `jwt` + role **2, 6, 7** (`Role::UL_PEGAWAI`) | akun ber-NIP pegawai, selain itu **403 `bukan_pegawai`** [I]; data hanya milik NIP akun; kasus/permohonan orang lain atau yang belum boleh tampil → **404** (AC-D07.12) |
| `koreksi-data*`, `kasus/{id}/koreksi` (P) | `jwt` + role 2 (sama dengan endpoint kasus) | PIC aktif, selain itu **403 `bukan_petugas_aktif`**; Biro Keuangan → 403 |
| Job `disiplin:harian` | CLI | akun sistem (`AkunSistemIntegrasi`) sebagai pelaku tulis |

"Keputusan tampil" (dipakai `saya/keputusan`, `saya/beranda`, BPD-10 [I]) = kasus jalur disiplin dengan `nip_terlapor` = NIP akun
dan baris `dis_penyampaian` berfase `masa` atau `selesai` (Tahap 6 fase masa dan sesudahnya, termasuk hasil tidak terbukti yang
langsung ke Tahap 9 sesudah fase `ba`). Fase `ba` belum tampil.

### `GET saya/keputusan?page=&per_page=` (G)

Halaman keputusan yang tampil, terbaru (tanggal diterima) dulu. Tidak mengubah data (BPD-10). Item:

```json
{
  "id": 7, "nomor": "DT-2026-0007",
  "judul": "Hukuman disiplin ringan",
  "hasil": "terbukti",
  "status": "masa_upaya",
  "hukuman": {"nama": "Teguran tertulis", "tingkat": "ringan", "masa_bulan": 0},
  "keputusan": {"nomor": "KEP-07/BUC/XII/2026", "tanggal": "2026-12-11", "pejabat_penetap": "Kepala Biro Contoh", "level_penetap": "jptp"},
  "penyampaian": {"tgl_penyampaian": "2026-12-14", "hadir": true, "tgl_diterima": "2026-12-14"},
  "upaya": {
    "jenis": "keberatan", "lama_hari_kerja": 14, "pemutus": "Sekretaris Kementerian Contoh",
    "batas": "2027-01-05", "sisa_hari_kerja": 9, "masa_lewat": false,
    "bisa_dicatat": true, "alasan_tidak_bisa": null,
    "pengajuan": null
  },
  "rencana_efektif": "2027-01-06", "tgl_efektif": null, "tgl_akhir": null,
  "kemajuan": [
    {"langkah": "disampaikan", "label": "Disampaikan", "keterangan": "2026-12-14", "selesai": true},
    {"langkah": "diterima", "label": "Diterima", "keterangan": "2026-12-14", "selesai": true},
    {"langkah": "upaya", "label": "Masa keberatan", "keterangan": "s.d. 2027-01-05", "selesai": false},
    {"langkah": "efektif", "label": "Efektif", "keterangan": null, "selesai": false}
  ],
  "dampak": null,
  "dokumen": [{"id": 31, "kode": "D5.1", "nama": "Keputusan pejabat yang berwenang"}, {"id": 40, "kode": "D6.1", "nama": "Berita acara penyampaian"}],
  "bisa_koreksi_data": false,
  "dilihat_pada": null
}
```

- **`status`** (satu nilai, urutan uji): `dibatalkan_koreksi` (koreksi FD-21 `batal`, `dis_kasus.dibatalkan` = 1) · `dicabut` /
  `dibatalkan` (putusan upaya `mencabut` / `membatalkan`; catatan MAKE-509 review MAKE-508) · `tidak_terbukti` · `koreksi` (kasus
  `mode = koreksi`) · `berakhir` (efektif dan `tgl_akhir` ≤ hari ini) · `efektif` · `menunggu_putusan` (upaya diajukan, putusan
  belum dicatat; CR-266) · `upaya_diputus` (putusan dicatat, tanggal efektif belum ditetapkan) · `masa_upaya` (masa P07 berjalan)
  · `menunggu_efektif` (masa lewat/tanpa upaya, belum ditetapkan).
- **`judul`**: "Keputusan dibatalkan" (`dibatalkan_koreksi`, `dicabut`, `dibatalkan`), "Tidak terbukti melakukan pelanggaran",
  atau "Hukuman disiplin <tingkat>" [P `vKeputusan()`]. `hukuman` = snapshot `dis_keputusan.hk_*` yang berlaku (sudah termasuk
  pengganti dari putusan/koreksi); `null` bila tidak terbukti.
- **`keputusan.pejabat_penetap`** (keputusan 5): **jabatan** pejabat penetap = snapshot matriks `dis_keputusan.pejabat_penetap`
  (tanpa nama orang; penandatangan Plt/Plh tidak dikirim). Bersama `upaya.pemutus` dipakai FE untuk kalimat v31 "Diajukan kepada
  <pemutus> dengan tembusan kepada pejabat yang menetapkan (PP 79/2021 Ps 3–7)". **`keputusan.level_penetap`** (CR-270) = level
  pejabat penetap (`ppk|jptm|jptp|adm|pgw|dir`; `null` bila tidak ada), sejak CR-405 dari snapshot `dis_keputusan.level_penetap`
  (DBV-509, diisi saat Tahap 5 dimulai): `ppk` → kalimat keberatan **tanpa** tembusan
  [P `pejLvl()`]. **`upaya.lama_hari_kerja`** (CR-270) = nilai P07 (hari kerja) untuk teks "Batas dihitung 14 hari kerja sejak …";
  `null` bila `jenis` null.
- **`upaya`**: `null` bila tidak terbukti; `jenis` = `hk_upaya` (`keberatan|banding`; selain itu `null` + `alasan_tidak_bisa`
  "Jenis hukuman ini tanpa upaya administratif."); `pemutus` = snapshot pemutus keberatan/banding (banding = BPASN) — wajib ada
  (keputusan 5); `sisa_hari_kerja` sampai `batas`
  (`null` bila lewat); `bisa_dicatat` = terbukti, fase `masa`, jenis keberatan/banding, belum ada pengajuan, `tanpa_upaya` = 0,
  hari ini ≤ `batas`; `alasan_tidak_bisa` teks bila tidak; `pengajuan` = `{jenis, tgl_pengajuan, dicatat_peran: terlapor|pic,
  putusan, putusan_label, nomor_putusan, tgl_putusan, tgl_berlaku}` | `null`.
- **`kemajuan`**: 4 langkah [P bar 4]; langkah `upaya` berlabel "Masa keberatan"/"Masa banding" (keterangan "s.d. <batas>" atau
  "Tidak tersedia"), "Keberatan diproses"/"Keberatan diputus" bila ada pengajuan (keterangan = label putusan).
- **`dampak`** (hanya sesudah `tgl_efektif`, selain itu `null`): `{berdampak_keuangan, dampak_keuangan (teks keputusan),
  periode_mulai, periode_akhir, blokir: [{jenis: kgb_pangkat|promosi, label, mulai, akhir, dibuka_pada}]}`; `periode_mulai` =
  `periode_realisasi` ?? `periode_seharusnya` (null sebelum Tahap 8 dimulai) [I], `periode_akhir` = mulai + masa − 1 bulan.
- **`dokumen`**: versi terakhir **D5.1** dan **D6.1** saja (unduh lewat endpoint di bawah); `bisa_koreksi_data` = ada `tgl_efektif`.
- **Tidak pernah dikirim** (AC-D07.12, test bentuk JSON): pelapor (jenis/NIP/nama/kontak), saksi, `uraian`, `asal_bukti`,
  isian Tahap 2–4, pelanggaran/ketentuan/diktum, `itikad_buruk*`, penandatangan (nama/Plt/Plh), dokumen Tahap 1–4,
  `id_riwayat_hukdis`. (Jabatan pejabat penetap **dikirim**, keputusan 5.)

### `GET saya/keputusan/{id}` (G, CR-270)

Satu item keputusan (bentuk sama dengan item daftar). Akses sama dengan daftar: hanya keputusan milik NIP akun yang sudah tampil
(fase `masa`/`selesai`); selain itu **404**; akun bukan pegawai **403 `bukan_pegawai`**. Dipakai layar Catat Pengajuan.

### `GET saya/keputusan/{id}/dokumen/{idDokumen}/berkas` (G) [I]

Unduh D5.1/D6.1 versi yang tercantum di `dokumen` keputusan miliknya; dokumen/kode lain → 404. Header BPD-6 (`attachment`,
`nosniff`, `private, no-store`); setiap unduhan dicatat `audit_logs` (BPD-7). Jalur `saya/*` dipakai karena `kasus/*` difilter role 2
saja (pegawai role 6/7 tidak dapat masuk) [I].

### `POST saya/keputusan/{id}/dilihat` (G) → 200 `{dilihat_pada}`

Penanda pertama kali dilihat (BPD-10): mengisi `dis_penyampaian.dilihat_at` bila masih null; panggilan berikutnya idempoten
(nilai pertama dikembalikan). Tanpa log tahap; tulis lewat model beraudit. FE memanggilnya sekali saat Keputusan Saya dibuka.

### `POST saya/keputusan/{id}/upaya-administratif` (G, multipart) → 201 item keputusan

Pencatatan pengajuan oleh terlapor (K-7 = A; PIC tetap dapat mencatat lewat `PATCH isian`, MAKE-508). Body:

| Kolom | Aturan |
|---|---|
| `tgl_pengajuan` | wajib, `YYYY-MM-DD`, tidak melewati hari ini (422); **CR-409:** sebelum `tgl_diterima` atau sesudah `batas_upaya` (juga bila diisi sesudah batas lewat) → tetap dicatat + `peringatan[]` di respons (bukan 422 `masa_upaya_berakhir`) |
| `salinan_surat` | wajib, **PDF**, ≤ 10 MB, isi dicek `ValidasiBerkas` → dokumen **D6.2** |
| `tanda_terima` | wajib, PDF/JPG/PNG, ≤ 10 MB, isi dicek → dokumen **D6.5** **[DBV-507]** "Tanda terima pengajuan upaya administratif" (D6.2 berganti nama "Salinan surat keberatan/banding") |
| `alasan` | opsional, ≤ 5000 |
| `pernyataan` | wajib `true`/`1` ("Saya menyatakan dokumen yang saya unggah adalah salinan pengajuan yang benar."), selain itu 422 `errors.pernyataan` |

- Prasyarat: `upaya.bisa_dicatat` (CR-409: tetap `true` sesudah batas P07, `masa_lewat` = `true`). Sudah ada pengajuan (oleh siapa
  pun) → **409 `upaya_sudah_dicatat`**; jenis tanpa upaya (terlapor; PIC tetap dapat mencatat di Tahap 6), fase bukan `masa`,
  `tanpa_upaya` = 1, atau tidak terbukti → **422 `upaya_tidak_tersedia`**. Respons 201 = item keputusan + `peringatan[]` (CR-409).
- Efek (satu transaksi, kunci baris kasus): baris `dis_upaya_administratif` (`jenis` = `hk_upaya`, `dicatat_peran = terlapor`,
  `dicatat_oleh` = akun, `pemutus` snapshot seperti MAKE-508); dua baris `dis_dokumen` (`diunggah_peran = terlapor`, `tanggal` =
  `tgl_pengajuan`, nomor kosong; bila kode sudah punya versi → versi berikut tanpa kode alasan [I]); tenggat kasus menjadi
  "Menunggu putusan" (CR-266). Tanpa log tahap (bukan transisi). **N08** tipe 1 ke PIC aktif: "<Jenis> dicatat terlapor ·
  <nomor kasus>", url `/disiplin/kasus/{id}`.
- Berkas gagal simpan → transaksi dibatalkan dan berkas yang sudah ditulis dihapus.

### `GET saya/koreksi-data?page=&per_page=` (G)

`{items, total, page, per_page, kasus_tersedia}`; `items` = permohonan milik NIP akun (terbaru dulu): `{id, nomor, kasus: {id,
nomor}, data, data_label, tercatat, seharusnya, penjelasan, bukti: {nama, ukuran, mime}, status: diajukan|selesai|ditolak,
tanggapan, diajukan_pada, selesai_pada}`; `kasus_tersedia` = `[{id, nomor, hukuman}]` keputusan miliknya yang sudah efektif
(pilihan form) [I].

### `POST saya/koreksi-data` (G, multipart) → 201 item

| Kolom | Aturan |
|---|---|
| `id_kasus` | wajib; salah satu `kasus_tersedia` (selain itu 422 `errors.id_kasus`) |
| `data` | wajib: `potongan_tunkin` "Potongan tunjangan kinerja" · `riwayat_disiplin` "Riwayat disiplin" · `pemblokiran` "Pemblokiran layanan" · `tanggal_masa` "Tanggal masa hukuman" [P] |
| `tercatat`, `seharusnya` | wajib, ≤ 500 |
| `penjelasan` | wajib, ≤ 2000 [I] |
| `bukti` | wajib, PDF/JPG/PNG ≤ 10 MB, isi dicek (CHECK skema `mime_bukti`, `ukuran_bukti`) |

Efek: nomor **`KD-YYYY-NNNN`** dari `dis_penomoran` jenis `koreksi_data`; status `diajukan`; berkas privat; **N03** tipe 1 ke PIC
aktif "Permohonan koreksi data <nomor>", url `/disiplin/tugas`. Masuk KPI `tugas.kpi.koreksi_data` dan badge `saya.jumlah_tugas`.

### `GET koreksi-data?status=&page=&per_page=` (P)

`status` = `diajukan` (bawaan) | `selesai` | `ditolak` | `semua`; nilai lain 422. Urut `diajukan_at` menaik (yang lama dulu). Item:
`{id, nomor, kasus: {id, nomor}, pemohon: {nip, nama}, data, data_label, tercatat, seharusnya, penjelasan, bukti: {nama, ukuran,
mime}, status, tanggapan, diajukan_pada, batas, sisa_hari_kerja, lewat_hari, selesai_pada, selesai_oleh}`; `batas` = diajukan +
**P03** HK (tenggat tanda, FD-19).

### `GET koreksi-data/{id}/bukti` (P) [I]

Unduh bukti permohonan (header BPD-6, diaudit). Tidak tercantum di §6.1, ditambahkan agar PIC dapat memeriksa bukti.

### `POST koreksi-data/{id}/selesai` (P) `{tanggapan, hasil?}` → 200 item

`hasil` = `selesai` (bawaan) | `ditolak`. `tanggapan` wajib ≤ 2000; untuk `ditolak` = **alasan penolakan** (galat "Alasan penolakan
wajib diisi."). Keputusan 10 Sahisnu (**deviasi dari v31**, yang hanya punya "Tandai selesai"): penolakan wajib beralasan, alasan dikirim
ke pemohon lewat **N12** dan tercatat di audit (model beraudit `dis_koreksi_data`). Sudah tidak `diajukan` → **409
`koreksi_data_sudah_diproses`**. Efek: `status`, `tanggapan`, `selesai_at`, `selesai_oleh`; **N12** tipe 2 ke pemohon "Koreksi data
<nomor> selesai"/"ditolak", url `/disiplin/koreksi-data`. Perbaikan data riwayat/potongan dilakukan di modul pemiliknya (bukan otomatis). Tanpa log tahap; tulis
beraudit.

### Koreksi/pemulihan FD-21 (P): `POST kasus/{id}/koreksi` → 200 detail

Body `{dasar, hasil, nomor_dasar?, tgl_dasar?}`: `dasar` = salah satu [P]: "Putusan keberatan mengubah keputusan", "Putusan banding
administratif", "Putusan pengadilan", "Pembatalan oleh pejabat yang berwenang"; `hasil` = `ubah|tanggal|batal`; `nomor_dasar` ≤
100; `tgl_dasar` tanggal ≤ hari ini.

- Prasyarat: `tgl_efektif` ada (tahap ≥ 7 atau selesai), `dibatalkan` = 0, jalur disiplin; selain itu **422
  `koreksi_tidak_tersedia`**. Sudah `mode = koreksi` → **409 `koreksi_berjalan`**.
- Efek: baris `dis_koreksi` (`mulai_at`, `dibuat_oleh`); kasus `mode = koreksi`, `keadaan = berjalan` (kasus selesai dibuka
  sementara), `tahap` tetap; `batas_tahap` = hari ini + **P04** HK; `dis_tahap_log` jenis `koreksi` dibuka (`tahap` = tahap saat
  itu, `batas_hari` = P04, `catatan` = dasar). Kasus tampil di Tugas Saya (KPI ikut menghitung) dengan status "Koreksi/Pemulihan".

Selama `mode = koreksi`:

- `GET kasus/{id}` menambah `isian.koreksi` = `{id, dasar, nomor_dasar, tgl_dasar, hasil, id_jenis_hukuman_pengganti,
  hukuman_semula: {id, nama}, tgl_efektif_semula, tgl_mulai_benar, cek_riwayat, cek_blokir, cek_keuangan, mulai_pada, batas}`;
  `kelengkapan` = kelengkapan koreksi. Sesudah selesai, `isian.koreksi` = null dan `isian.koreksi_riwayat[]` (ralat CR-270; sebelumnya tertulis `koreksi_selesai[]`) = `{dasar, hasil,
  selesai_pada, dibatalkan_pada}` (riwayat ringkas) [I].
- `PATCH kasus/{id}/isian` hanya menerima kunci koreksi: `dasar`, `nomor_dasar`, `tgl_dasar`, `hasil`, `id_jenis_hukuman_pengganti`
  (jenis aktif, `untuk` = status terlapor, ≠ jenis berlaku), `tgl_mulai_benar` (tanggal), `cek_riwayat`, `cek_blokir`,
  `cek_keuangan` (0/1). Kunci tahap 6–9 → 422 per kolom. Mengganti `hasil` mengosongkan kunci milik hasil lain.
- `POST kasus/{id}/dokumen` menerima **DK.1**, **DK.2** (diberi `id_koreksi` koreksi aktif); kode DK di luar mode koreksi → 422
  `errors.kode`. Alasan versi hanya wajib bila koreksi yang sama sudah punya kode itu [I]. **DK.1 wajib bernomor dan bertanggal**
  untuk hasil `ubah`/`tanggal` (keputusan 13): tanpa itu `selesaikan` → 422 `isian_tidak_konsisten` `errors["DK.1"]`. **DK.1 menjadi
  lampiran SK riwayat hukdis** (keputusan 8 Sahisnu), jadi wajib memenuhi batas lampiran riwayat (maks 5 MB; jpg/jpeg/png/gif/pdf,
  satu sumber `Hukdis::lampiran()` seperti D5.1 CR-266): saat unggah → 422 `errors.berkas` "Keputusan koreksi (DK.1) akan dilampirkan
  …"; versi terakhir di luar batas saat `selesaikan` → 422 `isian_tidak_konsisten` `errors["DK.1"]`. Tidak berlaku bila hasil
  koreksi `batal` (tanpa lampiran baru ke riwayat) [I].
- Kelengkapan (`kurang`): `dasar`, `hasil`, `id_jenis_hukuman_pengganti` (ubah), `tgl_mulai_benar` (tanggal), ketiga `cek_*`
  dicentang [P `needs()`]; dokumen **DK.1 + DK.2** milik koreksi aktif (`id_koreksi`). Konsistensi (`isian_tidak_konsisten`):
  `tgl_mulai_benar` = tanggal efektif semula; pengganti = jenis yang berlaku; DK.1 tanpa nomor/tanggal (`ubah`/`tanggal`).
- `POST kasus/{id}/selesaikan {tahap}` (tahap = tahap tersimpan, 409 `tahap_berubah` seperti biasa) menerapkan koreksi dalam satu
  transaksi:
  - **`batal`** (keputusan 14): semua blokir terbuka dibuka (`alasan_buka = dibatalkan`); baris riwayat hukdis modul **disalin
    lengkap ke audit** (`audit_logs.entity = dis_koreksi_riwayat`, event `delete`, `before_json` = seluruh kolom) lalu dihapus lunak
    (status 10) lewat `riwayatService->hapus()` (K-24); `dibatalkan` = 1, `mode = normal`, `tahap` 9 (AC-D07.11). Lalu:
    - keputusan **berdampak keuangan dan kasus pernah masuk Tahap 8** (potongan sudah berjalan) → **Tahap 9 jalur pemulihan
      berjalan** (`keadaan = berjalan`, tenggat P08, log tahap 9 baru, daftar periksa dikosongkan) dengan butir wajib tambahan
      `cek_keuangan` berlabel **"Pengembalian potongan oleh Biro Keuangan (atau konfirmasi tidak ada potongan)"** (`isian.penutupan.cek_label`) + **N12** tipe 4 ke Biro
      Keuangan "potongan yang sudah terealisasi perlu dikembalikan";
    - selain itu → langsung ditutup (`keadaan = selesai`, `dis_penutupan.ditutup_at` = sekarang, nomor arsip tetap/dibentuk).
  - **`ubah`**: `dis_keputusan.id_jenis_hukuman` + snapshot `hk_*` + `dampak_keuangan` dari master pengganti; `tgl_akhir` = efektif +
    masa baru; blokir dihitung ulang (baris jenis yang tidak berlaku lagi dibuka `alasan_buka = koreksi`, baris baru/diubah sesuai
    tanda jenis baru); riwayat hukdis diperbarui lewat `riwayatService->ubah()` (jenis, tingkat, masa, akhir).
  - **`tanggal`**: `tgl_efektif` = `tgl_mulai_benar`; `tgl_akhir` dan `mulai/akhir` blokir dihitung ulang (akhir ≤ hari ini →
    langsung dibuka `alasan_buka = koreksi`); riwayat `tmtsk`/`akhir_hukdis` diperbarui.
  - Keputusan 13 (`ubah`/`tanggal`): nilai riwayat **sebelum** koreksi (seluruh kolom, termasuk nomor/tanggal SK, jenis, masa, TMT,
    akhir) tercatat di `audit_logs` (`entity = dis_koreksi_riwayat`, event `update`, `before_json` lengkap, `after_json` = nilai
    baru); `no_sk`/`tgl_sk` riwayat **diganti nomor/tanggal DK.1** dan **lampiran SK riwayat diganti berkas DK.1** (keputusan 8;
    lampiran SK lama dilepas sesudah DK.1 terlampir, metadatanya ikut audit `lampiran_sk`; berkas D5.1 tetap di dokumen kasus) [I].
    Riwayat yang baru ditulis Tahap 7 sesudah koreksi (bila belum ada saat koreksi) memakai nomor/tanggal **dan berkas** DK.1.
  - `ubah`/`tanggal` → `tahap` 7, `keadaan = berjalan`, `mode = normal`, `batas_tahap` = P08; `dis_penutupan` centang dikosongkan
    dan `ditutup_at` null; `dis_eksekusi.sdm_selesai_at`/`keuangan_selesai_at` null, `periode_seharusnya` dihitung ulang saat
    Tahap 8 dimulai (realisasi lama tetap sebagai isian awal) [I]. Menyelesaikan Tahap 7 lagi **tidak** menulis baris riwayat
    baru bila `dis_eksekusi.id_riwayat_hukdis` masih berstatus 1 [I].
  - Galat riwayat → **422 `riwayat_gagal`** (seluruh koreksi dibatalkan). Sukses: `dis_koreksi.selesai_at`; log `koreksi` ditutup;
    **N12** tipe 2 ke terlapor "Pemulihan selesai: <ringkas hasil>" dan tipe 4 ke petugas Biro Keuangan aktif bila keputusan
    berdampak keuangan sebelum atau sesudah koreksi [I] (url `/disiplin/kasus/{id}`).
- `isian.koreksi.bisa_dibatalkan` = DK.1 koreksi aktif belum diunggah.

### `POST kasus/{id}/koreksi/batal` `{alasan}` (P) → 200 detail [DBV-508]

Keputusan 12 Sahisnu (**tambahan dari v31**): membatalkan koreksi/pemulihan yang salah dibuka, **selama DK.1 koreksi itu belum
diunggah**. `alasan` wajib ≤ 500 [I]. Tidak ada koreksi aktif → **422 `koreksi_tidak_berjalan`**; DK.1 sudah diunggah → **409
`koreksi_dk1_diunggah`**. Efek (satu transaksi, kunci baris kasus): `dis_koreksi.dibatalkan_at`/`dibatalkan_oleh` diisi (DBV-508;
baris tidak dihapus, isian dan DK.2 yang sudah diunggah tetap sebagai jejak); kasus kembali ke keadaan sebelum koreksi —
`mode = normal`, `keadaan` = `selesai` bila `dis_penutupan.ditutup_at` terisi (kasus selesai yang dibuka sementara) selain itu
`berjalan`, `batas_tahap` = NULL (selesai) atau mulai + `batas_hari` log tahap berjalan; `tahap`/`tahap_mulai` tidak berubah;
log `koreksi` ditutup (catatan "dibatalkan: <alasan>"); audit `entity = dis_koreksi_batal` (alasan, keadaan sebelum/sesudah).
Tanpa notifikasi [I]. Detail kasus: `isian.koreksi` = null, `isian.koreksi_riwayat[]` memuat `dibatalkan_pada`.

### `GET saya/beranda` (G)

```json
{
  "keputusan": 1,
  "koreksi_data_diproses": 0,
  "statistik": {"tahun": 2026, "teregistrasi": "12", "selesai": "<5", "keputusan_ditetapkan": "6"},
  "wbs_url": null
}
```

- `keputusan` = jumlah keputusan yang tampil (sama dengan `saya/keputusan.total`, BPD-10); `koreksi_data_diproses` = permohonan
  miliknya berstatus `diajukan`. Angka milik sendiri dikirim apa adanya (int).
- `statistik` (anonim, seluruh Kemenpar, tahun berjalan menurut `dis_kasus.created_at` WIB, K-54 butir 7): `teregistrasi` = semua
  kasus jalur disiplin; `selesai` = `keadaan = selesai`; `keputusan_ditetapkan` = kasus Tahap ≥ 6 atau selesai dengan Tahap 5
  diselesaikan (termasuk tidak terbukti dan dibatalkan) [P `stats()`]. Setiap angka **string**: 0–4 → `"<5"`, selain itu angka
  sebagai teks (AC-D08.6) [I].
- `wbs_url` = `Config\Disiplin::$wbsUrl` (env `disiplin.wbsUrl`), hanya URL `https://` yang sah, selain itu `null` (AC-D08.7).
- Tidak memuat nomor kasus, nama, unit, atau rincian keputusan (AC-D08.5, test bentuk JSON). Tidak mengubah data.

### Job `php spark disiplin:harian [--dry-run] [--tanggal=YYYY-MM-DD]`

Pola `layanan:status-harian` (ADR-037): run nyata selalu hari ini WIB; `--tanggal` lampau hanya bersama `--dry-run`, masa depan
ditolak. Langkah:

1. Kunci `GET_LOCK('disiplin_harian', 0)`; gagal → keluar **EXIT_ERROR** "sedang berjalan".
2. Blokir `dibuka_at IS NULL AND akhir <= tanggal` dibuka (`dibuka_at` = sekarang UTC, `alasan_buka = masa_berakhir`), satu
   transaksi per kasus (FD-14, AC-D07.10). Idempoten: baris yang sudah dibuka tidak disentuh, sehingga **N11** tidak terkirim dua
   kali.
3. **N11** sekali per kasus yang blokirnya dibuka pada run itu: tipe 3 ke terlapor "Masa hukuman berakhir; layanan tidak lagi
   diblokir" (url `/disiplin/keputusan`), tipe 4 ke PIC aktif "Masa hukuman <nomor kasus> berakhir; blokir dibuka" (url
   `/disiplin/kasus/{id}`); push sesudah commit per kasus.
4. Keluaran hanya jumlah (diperiksa, dibuka, kasus, gagal), tanpa NIP/nama; `--dry-run` tidak menulis dan tidak mengirim.

Kode keluar: `EXIT_SUCCESS` (0); `EXIT_USER_INPUT` argumen salah; `EXIT_ERROR` bila kunci sibuk, akun sistem belum siap, atau ada
kasus gagal (jalankan ulang, idempoten). Tidak mengubah tahap/keadaan kasus. Crontab dicatat di `README-deploy.md` (MAKE-513).

### Rujukan AC

AC-D07.10 (job), AC-D07.11 (koreksi batal), AC-D07.12 (`saya/keputusan` 404 + bentuk JSON), AC-D07.13 (N08, N11, N12 sesudah commit,
tanpa isi kasus), AC-D08.5–AC-D08.7 (`saya/beranda`), dasar FE AC-D08.1–AC-D08.2 (`upaya.bisa_dicatat`, dua berkas + pernyataan).

### Tahap 9 jalur pemulihan sesudah koreksi batal (keputusan 14)

`isian.penutupan`: `jalur_pemulihan` = true untuk kasus `dibatalkan`; `cek_wajib` = `cek_dokumen`, `cek_pemulihan_nama_baik` +
`cek_keuangan` bila keputusan berdampak keuangan dan kasus pernah masuk Tahap 8; `cek_label` = `{"cek_keuangan": "Pengembalian potongan oleh Biro Keuangan (atau konfirmasi tidak ada potongan)"}` untuk butir itu (objek kosong `{}` bila tidak ada label khusus). Kelengkapan dan `selesaikan` Tahap 9
mengikuti `cek_wajib`. Tidak ada kolom baru: memakai `dis_penutupan.cek_keuangan` [I].

### Kebutuhan skema

Sesudah keputusan Sahisnu: **DBV-507** (seed D6.5 + nama D6.2, opsi A) dan **DBV-508** (`dis_koreksi.dibatalkan_at`,
`dibatalkan_oleh` + CHECK, untuk keputusan 12). Keadaan kasus sebelum koreksi diturunkan dari data yang ada (DBV-508 §3); butir
pengembalian potongan memakai `dis_penutupan.cek_keuangan`. Catatan awal (sebelum keputusan):

Semua kolom tersedia di DBV-501..506 (`dis_penyampaian.dilihat_at`, `dis_upaya_administratif`, `dis_koreksi`, `dis_koreksi_data`,
`dis_penomoran.koreksi_data`, `dis_blokir.alasan_buka`, `dis_dokumen.id_koreksi`/`diunggah_peran`, `dis_kasus.mode`/`dibatalkan`),
**kecuali** jenis dokumen tanda terima: seed `dis_jenis_dokumen` hanya punya **D6.2** "Salinan surat keberatan/banding dan tanda
terima" (satu kode), padahal form terlapor memuat dua berkas terpisah [P `vKeberatan()`]. Usulan **DBV-507** (seed, tanpa ubah
struktur): tambah `D6.5` "Tanda terima pengajuan upaya administratif" (tahap 6, jalur `semua`, status 1) dan ubah nama D6.2 menjadi
"Salinan surat keberatan/banding". Bagian yang bergantung: kolom `tanda_terima` di atas.

### Asumsi [I] MAKE-516 (keputusan Sahisnu 24-12-2026)

Butir 1, 2, 3, 4, 6, 7, 8, 9, 11, 15, 16, 17, 18 **disetujui**. **5 diubah**: DTO memuat jabatan pejabat penetap dan pemutus
keberatan/banding (tetap tanpa penandatangan, pelanggaran, diktum). **10 disetujui dengan syarat**: penolakan wajib beralasan
(≤ 2000), N12 ke pemohon, audit; deviasi dari v31. **12 diubah**: ada aksi "Batalkan koreksi" selama DK.1 belum diunggah (DBV-508).
**13 disetujui dengan syarat**: nilai riwayat sebelum koreksi lengkap di audit; nomor/tanggal SK riwayat = DK.1. **14 diubah**:
koreksi batal berdampak keuangan dengan potongan sudah berjalan → Tahap 9 jalur pemulihan + butir "Pengembalian potongan oleh Biro
Keuangan" + N12 ke Biro Keuangan; tanpa realisasi langsung ditutup; riwayat disalin lengkap ke audit lalu dihapus lunak. DBV-507
opsi A. Daftar semula (untuk jejak):

1. `saya/*` difilter role 2/6/7; akun tanpa NIP pegawai → 403 `bukan_pegawai`.
2. "Keputusan tampil" = Tahap 6 fase `masa` atau `selesai` (termasuk tidak terbukti); jumlah Beranda memakai aturan yang sama.
3. Tanda terima disimpan sebagai jenis dokumen baru **D6.5** lewat DBV-507 (opsi A). Opsi B tanpa DBV: satu berkas gabungan D6.2
   (menyimpang dari dua isian v31/PRD §6.1). D6.5 tidak menjadi syarat "Tetapkan tanggal efektif" untuk upaya yang dicatat PIC.
4. Unduh dokumen terlapor lewat `GET saya/keputusan/{id}/dokumen/{idDokumen}/berkas`, hanya D5.1 dan D6.1 versi terakhir.
5. DTO `saya/keputusan` tidak memuat pejabat penetap, penandatangan, teks pelanggaran, maupun diktum.
6. `status` keputusan memakai 10 nilai di atas (termasuk `dicabut`/`dibatalkan` dari putusan upaya dan `dibatalkan_koreksi`).
7. `periode_mulai` dampak = realisasi, atau periode seharusnya; `null` sebelum Tahap 8 dimulai.
8. Terlapor yang mengunggah D6.2 saat kode itu sudah punya versi: versi berikut tanpa kode alasan (pengecualian FD-09 untuk jalur
   terlapor).
9. Koreksi Data: `id_kasus` wajib (hanya kasus berefektif miliknya), `data` berupa kode 4 pilihan v31, `penjelasan` wajib ≤ 2000;
   `GET saya/koreksi-data` menyertakan `kasus_tersedia`.
10. PIC dapat menolak permohonan (`hasil = ditolak`, kolom skema sudah ada); v31 hanya "Tandai selesai".
11. Endpoint tambahan `GET koreksi-data/{id}/bukti` (P) untuk memeriksa bukti.
12. Mulai koreksi wajib `dasar` + `hasil` (kolom NOT NULL), keduanya dapat diubah lewat `PATCH isian`; kasus selesai dibuka
    sementara (`keadaan = berjalan`, `mode = koreksi`) dengan tenggat P04; tidak ada "batalkan koreksi".
13. Koreksi `ubah`/`tanggal` kembali ke Tahap 7: centang Tahap 9 dan stempel selesai Tahap 7/8 dikosongkan; Tahap 7 tidak menulis
    riwayat baru bila baris riwayat modul masih aktif (sudah diperbarui saat koreksi).
14. Koreksi `batal` langsung menutup kasus (Tahap 9, "Selesai · dibatalkan") tanpa daftar periksa Tahap 9; riwayat hukdis modul
    dihapus status 10.
15. N12 koreksi ke Biro Keuangan hanya bila keputusan berdampak keuangan sebelum atau sesudah koreksi (FD-06: tanpa itu Biro Keuangan
    tidak dapat membuka kasus). Jejak jenis/tanggal semula koreksi disimpan di `audit_logs` dan `dis_tahap_log.catatan`, tanpa kolom baru.
16. Tipe notifikasi: N03/N08 tipe 1 (Diajukan) ke PIC; N11 tipe 3 (Perubahan) ke terlapor + tipe 4 ke PIC; N12 tipe 2 ke
    terlapor/pemohon + tipe 4 ke Biro Keuangan.
17. Statistik Beranda dikirim sebagai string ("<5" atau angka) dan angka milik sendiri sebagai int; `wbs_url` hanya `https://`.
18. Job: `--dry-run`/`--tanggal` mengikuti pola `layanan:status-harian`; N11 sekali per kasus per run walau dua baris blokir dibuka.

### Asumsi [I] baru sesudah keputusan Sahisnu (MAKE-516, 24-12-2026)

Status review Sahisnu (24-12-2026): **1 disetujui** dengan label butir pemulihan "Pengembalian potongan oleh Biro Keuangan (atau
konfirmasi tidak ada potongan)"; **2–7 disetujui**; **8 diubah**: riwayat hukdis sesudah koreksi `ubah`/`tanggal` memakai **berkas
DK.1** sebagai lampiran SK (bukan salinan D5.1), sejalan dengan nomor/tanggal DK.1, dan DK.1 diperiksa terhadap batas lampiran riwayat
saat diunggah dan saat koreksi diselesaikan. Daftar semula (untuk jejak):

1. "Potongan sudah terealisasi (Tahap 8 sudah berjalan)" = kasus **pernah memasuki Tahap 8** (ada log tahap 8), bukan hanya bila
   `periode_realisasi` terisi — lebih aman bagi pegawai (Biro Keuangan memeriksa pengembalian).
2. Butir "Pengembalian potongan oleh Biro Keuangan" memakai kolom `dis_penutupan.cek_keuangan` (label lewat `cek_label`), tanpa
   kolom baru.
3. "Batalkan koreksi" wajib `alasan` (≤ 500), disimpan di catatan log koreksi dan audit; tanpa notifikasi ke terlapor.
4. Keadaan sebelum koreksi tidak disimpan di kolom: selesai ⇔ `dis_penutupan.ditutup_at` terisi; tenggat = mulai + `batas_hari` log
   tahap berjalan (DBV-508 §3; DB Validator dapat meminta kolom snapshot).
5. Koreksi `batal` yang langsung ditutup mengisi `dis_penutupan.ditutup_at`/`ditutup_oleh` (baris dibuat bila belum ada).
6. `upaya.pemutus` = snapshot di baris upaya bila sudah dicatat, selain itu pemutus dari keputusan (banding = BPASN).
7. N11 job harian: tipe 3 ke terlapor (url `/disiplin/keputusan`) dan tipe 4 ke PIC aktif (url `/disiplin/kasus/{id}`); audit
   pembukaan blokir oleh akun sistem integrasi (`audit_logs.entity = dis_blokir`).
8. Riwayat baru yang ditulis Tahap 7 sesudah koreksi `ubah`/`tanggal` memakai nomor/tanggal DK.1 koreksi selesai terakhir; lampiran
   SK riwayat tetap salinan D5.1 (DK.1 tidak dilampirkan ke riwayat). → **Diubah** (lihat status review di atas).

### Asumsi [I] sesudah keputusan 8 (MAKE-516, 24-12-2026)

1. Saat koreksi `ubah`/`tanggal` memperbarui riwayat yang sudah ada, **semua lampiran SK (kode 7) baris riwayat itu dilepas** sesudah
   DK.1 terlampir (jadi riwayat hanya berlampiran SK DK.1); metadata lampiran lama (id, nama, ukuran, ekstensi) ikut `before_json`
   audit `dis_koreksi_riwayat`. Berkas D5.1 tetap tersimpan di dokumen kasus.
2. Batas lampiran riwayat untuk DK.1 tidak diperiksa bila hasil koreksi `batal` (riwayat dihapus lunak, tanpa lampiran baru).

Status review Sahisnu (29-12-2026, Laporan Akhir §6a): asumsi 1 dan 2 **disetujui**.

## MAKE-509 — FE irisan 3 (PRD §6.2, §7.8; murni FE, K-55)

Tanpa perubahan kontrak/BE. Layar memakai endpoint MAKE-508, CR-266, CR-268, MAKE-516 di atas apa adanya.

- **Detail Kasus (P):** panel Tahap 6 fase `ba`/`masa` (`isian.penyampaian`, `isian.upaya`), Tahap 7–8 (`isian.eksekusi`), Tahap 9
  (`isian.penutupan`: hanya butir `cek_wajib`, label `cek_label` menimpa bawaan), mode koreksi (`isian.koreksi`; DK.1/DK.2, Batalkan
  koreksi selama `bisa_dibatalkan`), panel kasus selesai (`isian.koreksi_riwayat[]`) + dialog mulai koreksi (`POST kasus/{id}/koreksi`).
- **Detail Kasus (K):** tampilan hanya baca tanpa tab Pihak/Riwayat (AC-D08.4): kartu keputusan + D5.1/D8.1/D8.2.
- **Tugas Saya (P):** tab kedua "Permohonan koreksi data" (`GET koreksi-data?status=diajukan`, `koreksi-data/{id}/bukti`,
  `koreksi-data/{id}/selesai`).
- **Menu pegawai (G):** `/disiplin/beranda` (`saya/beranda`), `/disiplin/keputusan` (`saya/keputusan`, `…/dilihat`, `…/dokumen/{id}/berkas`),
  `/disiplin/keputusan/:id/upaya` (`…/upaya-administratif`), `/disiplin/koreksi-data` (`saya/koreksi-data`). Menu tampil bila
  `saya.menu_pegawai`; guard route `wajibPegawai`.

Asumsi [I] MAKE-509 (perlu keputusan Sahisnu):

1. Akun petugas yang juga pegawai: item menu petugas dulu (Tugas Saya …), lalu item pegawai (Beranda, Keputusan Saya, Koreksi Data);
   pegawai tanpa peran petugas: Beranda pertama (AC-D08.8).
2. `/disiplin` diarahkan guard: petugas → Daftar Kasus (CR-260), pegawai → Beranda, lainnya → 403.
3. Tugas Saya: permohonan koreksi data di tab kedua (bukan kartu di bawah tabel seperti v31) supaya halaman tetap `page-fill` dengan
   satu tabel bergulir (AGENTS.md §3.4); tiap baris dua aksi cepat tombol ikon (Unduh bukti, Proses).
4. Proses koreksi data: dialog dengan hasil Selesai/Tolak; tanggapan terisi awal "Data diperbaiki sesuai keputusan" (v31); Tolak
   (keputusan 10) wajib alasan dan lewat ConfirmDialog.
5. Catat Pengajuan memuat `saya/keputusan?per_page=100` lalu mencari kasusnya (tidak ada endpoint satu keputusan).
6. Kalimat hak keberatan selalu "… kepada <pemutus> dengan tembusan kepada pejabat yang menetapkan (<jabatan pejabat penetap>)
   (PP 79/2021 Ps 3–7)"; v31 menghilangkan tembusan bila pejabat penetap = PPK, tetapi DTO tidak memuat level matriks.
   Banding: "… kepada <BPASN> dengan tembusan kepada PPK (PP 79/2021 Ps 10–11)".
7. Keputusan Saya dan Koreksi Data tidak menyebut angka P07/P03 (tidak ada di DTO pegawai): "Batas dihitung sejak keputusan Anda terima
   (<tanggal>)" dan "dalam batas waktu layanan".
8. Tahap 6 fase `masa` tanpa pengajuan: PIC dapat mencatat pengajuan dari panel (tanggal + alasan, ConfirmDialog; K-7 = A,
   `upaya_tgl_pengajuan`), selain pencatatan terlapor; v31 hanya pencatatan terlapor.
9. Tahap 9 hanya menampilkan butir `cek_wajib` server; status "Cocok/Periksa" di tabel pencocokan dihitung klien (riwayat aktif ⇔
   jalur berhukuman; pemblokiran masih terbuka pada jalur pemulihan = Periksa).
10. Dialog mulai koreksi memuat nomor & tanggal dasar (opsional, kunci kontrak `nomor_dasar`/`tgl_dasar`); v31 tidak memuatnya.
11. Biro Keuangan: nomor & tanggal keputusan dibaca dari metadata D5.1; tanpa kartu ringkas dan langkah 1–9 (seperti v31).
12. Beranda: tautan "Lihat Dashboard Disiplin" diganti teks "menyusul" sampai layar Dashboard ada (MAKE-511).
13. Tahap 8: periode realisasi sebelum bulan efektif ditolak di klien tanpa PATCH (AC-D08.3; `UiMonthPicker` belum punya batas min);
    nilai potongan "1.250.000" dikirim sebagai "1250000".

Temuan kontrak (tanpa perubahan BE di MAKE-509):

- DTO Biro Keuangan `GET kasus/{id}` tidak memuat jenis hukuman dan tanggal efektif yang ditampilkan v31 (`vDetail` keuangan).
- DTO `saya/keputusan` tidak memuat level pejabat penetap (aturan tembusan PPK v31) maupun nilai P07/P03 untuk teks pegawai.
- Bagian MAKE-516 menyebut `isian.koreksi_selesai[]`, sedangkan BE mengirim `isian.koreksi_riwayat[]` (FE memakai yang dikirim BE).

Status review Sahisnu (28-12-2026): MAKE-509 disetujui untuk digabung setelah ubahan FE kecil (sudah diterapkan):

- Menu pegawai "Beranda" → **"Beranda Disiplin"** (route tetap `/disiplin/beranda`, judul rute "Beranda Disiplin").
- Alamat WBS Kemenpar `https://wbs.kemenpar.go.id/` = nilai bawaan `Config\Disiplin::$wbsUrl` (env `disiplin.wbsUrl` tetap dapat
  menimpa); tombol "Buka WBS Kemenpar" aktif ke tab baru (`rel="noopener noreferrer"`); bila dikosongkan → nonaktif dengan tooltip
  "Tautan kanal WBS Kemenpar segera tersedia.".
- Kalimat banding merujuk PP 79/2021 Ps 10–11 (tembusan kepada PPK = Ps 11 ayat 2), keberatan Ps 3–7 (diuji Vitest).
- Asumsi 1–6 dan 8–13 **disetujui**: 5 dan 11 bersifat sementara sampai CR-270 (endpoint `GET saya/keputusan/{id}`; DTO Biro
  Keuangan); 13 dengan syarat validasi BE (periode realisasi sebelum bulan efektif → 422) di CR-270.
- Asumsi 7 **diubah**: layar pegawai menyebut lama masa upaya dari P07 ("14 hari kerja"); P03 tidak perlu. Dikerjakan di CR-270
  karena P07 belum ada di DTO `saya/keputusan`.
- Temuan kontrak 1–3 → **CR-270** (sebelum MAKE-510): DTO Biro Keuangan + jenis hukuman (nama, persen tunkin, masa bulan), tanggal
  efektif, periode potongan seharusnya/realisasi; `saya/keputusan` + level pejabat penetap (penetap PPK → tanpa kalimat tembusan) dan
  P07, + `GET saya/keputusan/{id}` untuk Catat Pengajuan; ralat README `isian.koreksi_riwayat[]`.
- **Sesudah CR-270:** asumsi 5 diganti (Catat Pengajuan memakai `GET saya/keputusan/{id}`); asumsi 6 mengikuti `level_penetap`
  (PPK → tanpa tembusan); asumsi 7 diterapkan (teks "Batas dihitung <P07> hari kerja sejak keputusan Anda terima (…)", Catat
  Pengajuan "Batas pengajuan <tgl> · <P07> hari kerja"); asumsi 11 diganti (Biro Keuangan membaca `keputusan` DTO; metadata D5.1
  hanya cadangan); syarat asumsi 13 dipenuhi (BE menolak periode realisasi sebelum bulan efektif saat PATCH, 422).

## CR-270 — DTO Biro Keuangan, level penetap + P07 di Keputusan Saya, `GET saya/keputusan/{id}`, validasi periode realisasi (review Sahisnu atas MAKE-509, 28-12-2026)

1. **`GET kasus/{id}` (K)** menambah `keputusan` [P `vDetail`] peran keuangan:

   ```json
   "keputusan": {
     "nomor": "KEP-07/BUC/XII/2026", "tanggal": "2026-12-11",
     "hukuman": {"nama": "Pemotongan tunjangan kinerja 25% selama 6 bulan", "persen_tunkin": 25, "masa_bulan": 6},
     "dampak_keuangan": "Tunjangan kinerja dipotong 25% selama 6 bulan",
     "tgl_efektif": "2027-01-06", "tgl_akhir": "2027-07-05",
     "periode_potongan": {"seharusnya": "2027-01", "realisasi": "2027-02"}
   }
   ```

   `hukuman` = snapshot `dis_keputusan.hk_*` yang berlaku (termasuk pengganti), `null` bila tidak terbukti; `tgl_efektif`/`tgl_akhir`
   dari `dis_penyampaian` (null sebelum ditetapkan); `periode_potongan` dari `dis_eksekusi` (null sebelum Tahap 8). Tetap **tanpa**
   pelanggaran/diktum, pejabat penetap, pemutus, penandatangan, isian Tahap 2–4 (BPD-2; test bentuk JSON). FE `TampilanKeuangan`:
   Jenis hukuman ("<nama> · potongan tunkin <n>% · <m> bulan"), Tanggal efektif (s.d. akhir), Nomor/Tanggal keputusan, Periode
   potongan seharusnya/realisasi, Dampak keuangan.
2. **`GET saya/keputusan`** + `keputusan.level_penetap` dan `upaya.lama_hari_kerja` (P07); **`GET saya/keputusan/{id}`** baru (lihat
   bagian MAKE-516). FE: kalimat keberatan tanpa tembusan bila `level_penetap = ppk` (banding tetap "dengan tembusan kepada PPK
   (PP 79/2021 Ps 10–11)"); Keputusan Saya "Batas dihitung <P07> hari kerja sejak keputusan Anda terima (<tgl>)"; Catat Pengajuan
   memakai endpoint satu keputusan (404 → "Keputusan tidak ditemukan") dan "Batas pengajuan <tgl> · <P07> hari kerja".
3. Ralat bagian MAKE-516: `isian.koreksi_riwayat[]`.
4. **Tahap 8 `PATCH isian`**: `periode_realisasi` sebelum bulan `tgl_efektif` → **422** `errors.periode_realisasi` "Periode realisasi
   tidak boleh sebelum bulan tanggal efektif." (seluruh PATCH ditolak); pemeriksaan saat `selesaikan` (422 `isian_tidak_konsisten`)
   tetap untuk data lama. FE tetap memvalidasi sebelum PATCH (asumsi 13 MAKE-509).

Asumsi [I] CR-270:

1. `level_penetap` dibaca dari baris matriks yang dipilih di Tahap 4 (`dis_analisis.id_matriks`), bukan snapshot: bila Super Admin
   mengubah level baris itu kemudian, kalimat tembusan ikut berubah. Snapshot kolom level di `dis_keputusan` memerlukan DBV.
2. `lama_hari_kerja` = nilai P07 saat ini (bukan nilai saat batas dihitung); `batas` tetap tanggal tersimpan.
3. DTO Biro Keuangan juga memuat teks `dampak_keuangan` dan `tgl_akhir` (selain yang diminta) karena dipakai halaman Kasus Berdampak
   Keuangan (K-50) dan rentang potongan.
4. Penetap PPK tanpa `pejabat_penetap` tetap tanpa tembusan; penetap non-PPK tanpa jabatan → "dengan tembusan kepada pejabat yang
   menetapkan" (tanpa tanda kurung).

Status review Sahisnu (28-12-2026): CR-270 **disetujui**.

- Rujukan dasar hukum di akhir kalimat upaya ("(PP 79/2021 Ps 3–7)" keberatan, "(PP 79/2021 Ps 10–11)" banding) **tidak ditampilkan**
  bila teks pemutus sudah memuat "PP 79/2021" (mis. pemutus matriks PPK "Menteri Pariwisata selaku PPK (PP 79/2021 Ps 3 ayat 2)"),
  supaya tidak ada dua rujukan berurutan; tangkapan 04 diambil ulang.
- Asumsi 2, 3, 4 **disetujui**.
- Asumsi 1 **diubah**: level pejabat penetap harus **snapshot** seperti `pejabat_penetap`/`pemutus_keberatan` (FD-17). Dikerjakan
  sebagai **DBV-509** terpisah sesudah merge CR-270: kolom snapshot level di `dis_keputusan`, diisi saat snapshot Tahap 5, baris lama
  di-backfill dari matriks. Sampai DBV-509 masuk, `level_penetap` tetap dibaca dari baris matriks Tahap 4. Tidak menahan MAKE-510.

## MAKE-510 — kontrak beku: dashboard, laporan anonim, laporan semester, validasi promosi/mutasi, Kasus Berdampak Keuangan, Jejak Audit (PRD v1.12 §6.1, §7.9; K-13, K-40, K-45, K-50..K-52, K-54)

Semua angka dihitung langsung dari tabel modul saat diminta (tanpa tabel ringkasan). Tidak ada perubahan skema, kecuali catatan
"Kebutuhan skema" di akhir bagian ini.

### Gerbang dan akses

| Endpoint | Filter route | Service |
|---|---|---|
| `GET dashboard` | role 2/6/7 (G, P, K) | PIC aktif → operasional (angka asli); selain itu (pegawai biasa, Biro Keuangan) → anonim |
| `GET laporan-anonim`, `GET laporan-semester[/{xlsx|pdf}]`, `GET validasi`, `POST validasi` | role 2 | PIC aktif, selain itu 403 `bukan_petugas_aktif` |
| `GET keuangan` | role 2 | Petugas Biro Keuangan aktif, selain itu 403 `bukan_petugas_aktif` (PIC yang bukan K juga 403) |
| `GET audit` | role 1 | Super Admin (role lain ditolak filter route, 403) |
| `GET pengaturan/petugas/kandidat` | role 1 | tidak berubah, hanya bentuk item dan batas (K-40, lihat di bawah) |

### Saringan periode (K-51, K-52, AC-D09.8)

- `periode` = `semua` \| `tahun-YYYY` \| `semester-1-YYYY` \| `semester-2-YYYY`; `YYYY` 2020..tahun berjalan (WIB) [I]. Nilai lain → 422
  `errors.periode`.
- Rentang dihitung dalam **WIB** lalu dibandingkan dengan `dis_kasus.created_at` (UTC): Semester I = 1 Januari 00:00–1 Juli 00:00
  WIB, Semester II = 1 Juli 00:00–1 Januari tahun berikutnya 00:00 WIB. Registrasi 30 Juni 23:59 WIB → Semester I; 1 Juli 00:00 WIB →
  Semester II.
- Bawaan: P → `semua`; G/K → `tahun-<tahun berjalan>`. G/K mengirim `periode=semua` → **422** `errors.periode` "Periode semua hanya
  untuk PIC Disiplin."; G/K mengirim `unit` (nilai apa pun, termasuk kosong) → **422** `errors.unit` "Saringan unit hanya untuk PIC
  Disiplin." (K-54 butir 9).
- Objek `periode` di respons: `{kode, label, dari, sampai}` — `dari`/`sampai` tanggal WIB inklusif (`null` untuk `semua`). Label:
  "Semua periode", "Tahun 2026", "Semester I 2026", "Semester II 2026".

### `GET dashboard?periode=&unit=` (G, P, K)

**P (PIC aktif) — operasional, angka asli** [P `vDashboard()`, `stats()`]. Kasus = `dis_kasus` yang lolos saringan periode
(tanggal registrasi) dan `unit` (= `dis_kasus.id_unit` snapshot, bilangan bulat; tidak cocok satu kasus pun → hasil kosong, bukan
galat).

```json
{
  "jenis": "operasional",
  "periode": {"kode": "semua", "label": "Semua periode", "dari": null, "sampai": null},
  "unit": null,
  "pilihan_unit": [{"id": 12, "nama": "Deputi Bidang Contoh"}],
  "cakupan": 14,
  "kpi": {"teregistrasi": 14, "berjalan": 6, "selesai": 6, "tidak_dilanjutkan": 2, "lewat_tenggat": 1},
  "per_tahap": [{"tahap": 1, "label": "Registrasi", "jumlah": 1}, {"tahap": 2, "label": "Verifikasi", "jumlah": 0}],
  "jenis_keputusan": {"ringan": 2, "sedang": 1, "berat": 1, "sanksi_moral": 0, "tidak_terbukti": 3, "total": 7},
  "ketepatan_waktu": {"tahap_selesai": 40, "tepat_waktu": 36, "persen": 90, "median_hari_kerja": 31, "median_dari": 9},
  "pola": [{"kode": 1, "label": "Menjadi perantara …", "jumlah": 2}, {"kode": 0, "label": "Di luar Tabel 1", "jumlah": 1}],
  "pola_lainnya_uraian": ["Menggunakan kendaraan dinas untuk keperluan pribadi …"],
  "tren": [{"bulan": "2026-07", "masuk": 3, "diputus": 1}],
  "upaya_administratif": {"diajukan": 3, "menguatkan": 1, "mengubah": 1, "membatalkan": 0, "tidak_dapat_diterima": 0, "belum_diputus": 1},
  "kepatuhan_eksekusi": {"sdm_selesai": 3, "sdm_total": 4, "blokir_aktif": 2, "potongan_tepat": 1, "potongan_total": 2, "koreksi_pemulihan": 1}
}
```

- `unit`: `{id, nama}` unit yang dipilih, atau `null`. `pilihan_unit`: semua `id_unit` (bukan NULL) yang ada di `dis_kasus` (tanpa
  saringan periode), label = `terlapor_unit` snapshot kasus terbaru unit itu, urut nama (B-19) [I].
- `kpi`: `berjalan`/`selesai`/`tidak_dilanjutkan` = `keadaan`; `lewat_tenggat` = berjalan, `batas_tahap` < hari ini (WIB), **bukan**
  menunggu putusan upaya administratif (`KasusDisiplin::sqlMenungguPutusan`, CR-266).
- `per_tahap`: kasus berjalan per tahap 1..9 (selalu 9 baris).
- `jenis_keputusan`: kasus Tahap ≥ 6 (keputusan sudah ditetapkan). `tidak_terbukti` = hasil Tahap 5 `tidak_terbukti`, **atau**
  kasus `dibatalkan` lewat koreksi, **atau** putusan upaya `mencabut`/`membatalkan` (K-54 butir 6); selain itu menurut
  `dis_keputusan.hk_tingkat` snapshot. `sanksi_moral` selalu dikirim (0 selama jalur Kode Etik belum ada, K-3). `total` = jumlah semua.
- `ketepatan_waktu`: baris `dis_tahap_log` jenis `tahap` yang sudah `selesai` dari kasus tercakup; `tepat_waktu` = `lewat` = 0
  (CR-266: masa menunggu putusan tidak membuat Tahap 6 lewat); `persen` = bulat(tepat/selesai × 100), `null` bila 0 tahap.
  `median_hari_kerja` = hari kerja (libur SIMPEG) dari tanggal registrasi (WIB) ke `dis_keputusan.tanggal`, nilai ke-⌊n/2⌋ (0-based)
  sesudah diurutkan, seperti [P `stats()`] [I]; `null` bila tidak ada keputusan bertanggal.
- `pola` (AC-D09.10): pola utama Tahap 3 (`dis_pemeriksaan.pola_utama`), atau perkiraan Tahap 2 (`dis_verifikasi.pola_perkiraan`) bila
  Tahap 3 belum mengisi; 14 baris tetap (1..13 lalu 0 "Di luar Tabel 1"); kasus tanpa pola tidak dihitung. `pola_lainnya_uraian` =
  `pola_lainnya_uraian` dari sumber pola yang sama untuk kasus berpola 0, urut id kasus.
- `tren` (AC-D09.11): 6 bulan terakhir s.d. bulan berjalan (WIB), urut naik; `masuk` = bulan registrasi, `diputus` = bulan
  `dis_keputusan.tanggal`; atas kasus yang lolos saringan.
- `upaya_administratif` (AC-D09.12): baris `dis_upaya_administratif` kasus tercakup; `menguatkan` = `memperkuat`; `mengubah` =
  `memperingan`/`memperberat`/`mengubah`; `membatalkan` = `mencabut`/`membatalkan`; `tidak_dapat_diterima` = `tidak_diterima`;
  `belum_diputus` = `putusan` NULL.
- `kepatuhan_eksekusi`: `sdm_total` = kasus terbukti (bukan dibatalkan/dicabut) ber-`tgl_efektif`; `sdm_selesai` = yang
  `dis_eksekusi.sdm_selesai_at` terisi [I]; `blokir_aktif` = kasus dengan baris `dis_blokir` `dibuka_at` NULL; `potongan_total` =
  kasus dengan Tahap 8 selesai (`keuangan_selesai_at` dan `periode_realisasi` terisi), `potongan_tepat` = yang `periode_realisasi`
  ≤ `periode_seharusnya`; `koreksi_pemulihan` = kasus dengan koreksi FD-21 yang tidak dibatalkan (DBV-508).
- AC-D09.2: tidak ada kunci keadilan/konsistensi sanksi maupun Pembelajaran Integritas.

**G dan K — anonim** (K-51, AC-D09.1) [P `vDashPeg()`]: hanya kunci di bawah, semua angka berupa teks, 0–4 → `"<5"` (FD-24).

```json
{
  "jenis": "anonim",
  "periode": {"kode": "tahun-2026", "label": "Tahun 2026", "dari": "2026-01-01", "sampai": "2026-12-31"},
  "teregistrasi": "12", "selesai": "<5", "keputusan_ditetapkan": "7",
  "keputusan_per_tingkat": {"ringan": "<5", "sedang": "<5", "berat": "<5", "tidak_terbukti": "<5"}
}
```

`keputusan_ditetapkan` = `jenis_keputusan.total` versi P (termasuk sanksi moral). Tanpa nama, NIP, unit, nomor kasus, per tahap,
lewat tenggat, pola, tren, maupun unduh.

### `GET laporan-anonim?periode=&format=` (P) — statistik anonim SK F.6 [P `vPublik()`]

- `periode` seperti di atas (bawaan `tahun-<tahun berjalan>`; `semua` boleh). Tanpa `format` → JSON pratinjau; `format=xlsx|pdf` →
  berkas (`Content-Disposition: attachment`, `Cache-Control: private, no-store`); nilai lain → 422 `errors.format`.
- Unduhan berkas dicatat di `audit_logs` entitas `dis_laporan_unduh` (event `create`, after `{laporan: "anonim", periode, format}`;
  AC-D09.7). Pratinjau JSON tidak diaudit.
- Aturan tanggal per indikator [P catatan `vPublik`] [I]: kasus = tanggal registrasi; keputusan = `dis_keputusan.tanggal`; tahap =
  tanggal `selesai` log tahap; upaya = `tgl_pengajuan`.

```json
{
  "periode": {"kode": "tahun-2026", "label": "Tahun 2026", "dari": "2026-01-01", "sampai": "2026-12-31"},
  "indikator": [
    {"kode": "teregistrasi", "label": "Kasus teregistrasi", "nilai": "12", "definisi": "Pengaduan dan temuan yang mendapat nomor kasus"},
    {"kode": "selesai", "label": "Kasus selesai", "nilai": "<5", "definisi": "Kasus teregistrasi pada periode ini yang berstatus selesai"},
    {"kode": "keputusan_per_tingkat", "label": "Keputusan ringan / sedang / berat / tidak terbukti", "nilai": "<5 / <5 / <5 / 5", "definisi": "Menurut tanggal penetapan keputusan"},
    {"kode": "tepat_waktu", "label": "Tahap selesai tepat waktu", "nilai": "90%", "definisi": "Tahap yang selesai dalam batas parameter"},
    {"kode": "median_keputusan", "label": "Median registrasi → keputusan", "nilai": "31 hari kerja", "definisi": "Dihitung dari tanggal registrasi ke tanggal keputusan"},
    {"kode": "upaya_diajukan", "label": "Keberatan/banding diajukan", "nilai": "<5", "definisi": "Terhadap keputusan yang disampaikan"}
  ]
}
```

Angka jumlah 0–4 → `"<5"`; persen `"—"` bila penyebutnya < 5 dan median `"—"` bila dihitung dari < 5 kasus (asumsi 6, diubah
Sahisnu 28-12-2026; PIC di dashboard operasional tetap angka asli, `median_dari` = jumlah kasus dasar median); tanpa data → `"—"`. XLSX: satu sheet
(Indikator, Nilai, Definisi) lewat `EksporTabel::xlsx` (sel teks `inlineStr`, tidak pernah dievaluasi sebagai rumus; AC-D09.4).
PDF: kop kementerian (`KopDokumen::html`), judul "Statistik Anonim Penanganan Disiplin", periode, tabel yang sama, kaki "Dicetak …".

### `GET laporan-semester?semester=1|2&tahun=YYYY` (+ `laporan-semester/xlsx`, `laporan-semester/pdf`) (P) [P `vSemester()`; SK F.1, F.3, F.4]

- `semester` wajib `1`\|`2`, `tahun` wajib 2020..tahun berjalan → selain itu 422 per kolom. Unduhan xlsx/pdf diaudit (`dis_laporan_unduh`,
  after `{laporan: "semester", semester, tahun, format}`).
- Aturan tanggal (AC-D09.3): kasus = tanggal registrasi; keputusan = `dis_keputusan.tanggal`; eksekusi = `tgl_efektif`; tahap = tanggal
  `selesai` log; koreksi = `mulai_at` (FD-21) / `diajukan_at` (Koreksi Data). Kasus di luar semester tidak dihitung.
- Angka asli (monitoring internal, bukan untuk publik; F.6 lewat `laporan-anonim`).

```json
{
  "semester": 1, "tahun": 2026, "dari": "2026-01-01", "sampai": "2026-06-30",
  "indikator": [
    {"acuan": "F.3", "kode": "penugasan_berisiko", "label": "Kepatuhan penugasan berisiko", "nilai": null, "data": null, "rincian": null, "catatan": "Dari modul pengendalian risiko (di luar sistem); dilengkapi manual oleh Biro SDMO."},
    {"acuan": "F.3", "kode": "laporan_per_sumber", "label": "Jumlah dan jenis laporan", "nilai": "5", "data": {"jumlah": 5}, "rincian": [{"kode": 1, "label": "Kanal pelaporan pelanggaran (WBS Kemenpar)", "jumlah": 2}], "catatan": null},
    {"acuan": "F.3/F.4", "kode": "ketepatan_waktu", "label": "Ketepatan waktu penanganan setiap tahap", "nilai": "90% dari 20 tahap", "data": {"tepat": 18, "selesai": 20, "persen": 90}, "rincian": [{"tahap": 1, "label": "Registrasi", "selesai": 4, "tepat": 4}], "catatan": null},
    {"acuan": "F.3", "kode": "pelaksanaan_sdm", "label": "Ketepatan pelaksanaan keputusan (SDM)", "nilai": "3 / 4", "data": {"selesai": 3, "total": 4}, "rincian": null, "catatan": null},
    {"acuan": "F.4", "kode": "tindak_lanjut_keuangan", "label": "Kesesuaian tindak lanjut keuangan", "nilai": "1 / 2 tepat periode", "data": {"tepat": 1, "total": 2}, "rincian": null, "catatan": null},
    {"acuan": "F.3/F.4", "kode": "koreksi", "label": "Jumlah koreksi data atau pemulihan", "nilai": "3", "data": {"koreksi_pemulihan": 1, "koreksi_data": 2}, "rincian": null, "catatan": null},
    {"acuan": "F.3", "kode": "kepatuhan_unit", "label": "Kepatuhan unit kerja", "nilai": null, "data": null, "rincian": null, "catatan": "Dari laporan unit kerja (di luar sistem); dilengkapi manual oleh Biro SDMO."},
    {"acuan": "F.4", "kode": "teregistrasi_berjalan", "label": "Kasus teregistrasi / berjalan", "nilai": "5 / 2", "data": {"teregistrasi": 5, "berjalan": 2}, "rincian": null, "catatan": null},
    {"acuan": "F.4", "kode": "rekonsiliasi", "label": "Kelengkapan rekonsiliasi", "nilai": "2 / 2 kasus selesai", "data": {"lengkap": 2, "selesai": 2}, "rincian": null, "catatan": null},
    {"acuan": "F.4", "kode": "dashboard", "label": "Dashboard", "nilai": "Tersedia dan diperbarui otomatis", "data": null, "rincian": null, "catatan": null},
    {"acuan": "C.4.f", "kode": "itikad_buruk", "label": "Laporan dinilai beritikad buruk", "nilai": "0", "data": {"jumlah": 0}, "rincian": null, "catatan": null}
  ]
}
```

- `laporan_per_sumber`: kasus teregistrasi per `sumber` 1..7 (hanya sumber berjumlah > 0).
- `ketepatan_waktu`: log tahap `selesai` dalam semester; rincian per tahap 1..9 yang punya log.
- `pelaksanaan_sdm`: kasus terbukti (bukan dibatalkan/dicabut) dengan `tgl_efektif` dalam semester; selesai = `sdm_selesai_at` terisi.
- `tindak_lanjut_keuangan`: kasus dengan `tgl_efektif` dalam semester dan Tahap 8 selesai; tepat = `periode_realisasi` ≤
  `periode_seharusnya`.
- `rekonsiliasi`: kasus teregistrasi dalam semester yang `keadaan = selesai`; lengkap = semua butir daftar periksa Tahap 9 yang wajib
  untuk jalurnya bernilai 1 (`PenyampaianPenutupan::cekWajib`).
- XLSX satu sheet (Acuan, Indikator, Nilai, Rincian/Catatan); PDF kop kementerian, judul "Laporan Pelaksanaan Semester I 2026 —
  Disiplin Terintegrasi".

### `GET validasi?nip=&jenis=` (P) — Validasi Promosi/Mutasi [P `vValidasi()`; SK E.2]

- `nip` wajib, digit 9..30 → selain itu 422 `errors.nip`; pegawai tidak ada → 404 "Pegawai tidak ditemukan.". `jenis` =
  `promosi` \| `mutasi` \| `penugasan_berisiko` → selain itu 422 `errors.jenis`.
- Butir (1) **status hukuman**: baris `dis_blokir` `jenis = promosi`, `nip`, `dibuka_at` NULL, `mulai` ≤ hari ini ≤ `akhir` (WIB) →
  `diblokir` untuk usulan **promosi dan mutasi** (SK E.2.b; AC-D09.5: blokir berakhir kemarin, meski belum dibuka job, → tidak
  menghalangi). Untuk **penugasan berisiko** dasarnya setiap hukuman yang masanya sedang berjalan (CR-408): `dis_penyampaian.tgl_efektif`
  ≤ hari ini ≤ `tgl_akhir` (WIB), hasil keputusan `terbukti`, kasus tidak `dibatalkan` dan tanpa putusan upaya `mencabut`/`membatalkan`;
  hukuman tanpa masa (`tgl_akhir` NULL, mis. teguran) tidak dihitung → `peringatan` (dasar SK D.2), bukan pemblokiran (asumsi 7b dan 12,
  diubah Sahisnu). `rincian[].akhir` = `tgl_akhir` hukuman.
  (2) **Pembelajaran Integritas** (K-13 = C): `data_belum_tersedia`, teks "Data belum tersedia", tidak memblokir. (3) **Persyaratan
  integritas lain**: teks tetap "Mengikuti kebijakan internal yang berlaku".
- `hasil` = `tidak_dapat_diproses` bila butir (1) diblokir; `dapat_diproses_dengan_catatan` bila penugasan berisiko dengan hukuman
  yang masanya berjalan (`peringatan[]` berisi catatan untuk PIC: "… usulan tetap dapat diproses dengan catatan PIC"); selain itu `dapat_diproses`
  (`peringatan` = `[]`). `pemberitahuan` (SK E.2.f) = teks untuk pegawai bila tidak dapat diproses, selain itu `null`; validasi tidak
  mengirim notifikasi. Notifikasi otomatis kepada terlapor saat pemblokiran mulai berlaku dikirim N10 (lihat "Pesan N10" di bawah).

```json
{
  "pegawai": {"nip": "199001012020011001", "nama": "Budi Contoh, S.T.", "jabatan": "Analis Contoh", "unit": "Biro Contoh"},
  "jenis": "promosi", "hasil": "tidak_dapat_diproses",
  "butir": [
    {"kode": "status_hukuman", "label": "Status hukuman", "status": "diblokir", "rincian": [{"nomor_kasus": "DT-2026-0007", "hukuman": "Penurunan pangkat …", "akhir": "2027-12-31"}], "dasar": "SK E.2.b"},
    {"kode": "pembelajaran_integritas", "label": "Kelulusan Pembelajaran Integritas", "status": "data_belum_tersedia", "rincian": [], "dasar": "SK E.2.a"},
    {"kode": "integritas_lain", "label": "Persyaratan integritas lain", "status": "kebijakan_internal", "rincian": [], "dasar": "SK E.2.b"}
  ],
  "peringatan": [],
  "pemberitahuan": "Usulan promosi belum dapat diproses karena sedang menjalani hukuman disiplin (DT-2026-0007). …",
  "catatan": "Pemblokiran adalah kontrol kelayakan administratif (SK E.2.c) …"
}
```

### `POST validasi` `{nip, jenis}` (P) → 201

- Hasil dihitung ulang di server (masukan klien selain `nip`/`jenis` diabaikan), disimpan ke `dis_validasi` (`hasil` =
  `memenuhi`/`tidak_memenuhi`, `alasan` = ringkasan sebab bila tidak memenuhi, ≤ 500) lewat model beraudit (`audit_logs` entitas
  `dis_validasi`).
- `jenis = penugasan_berisiko` dapat dicatat sejak **DBV-510** (`jenis_usulan` VARCHAR(18), CHECK + `penugasan_berisiko`): hasil
  `dapat_diproses_dengan_catatan` dicatat `hasil = memenuhi` dengan `alasan` = sebab peringatan; tanpa hukuman aktif `memenuhi` tanpa
  alasan (asumsi 13).
- Respons: `{id, jenis, hasil, alasan, dicatat_pada, validasi: <objek GET>}`.

### `GET keuangan?page=&per_page=` (K) — Kasus Berdampak Keuangan (K-50, AC-D09.13) [P `vKeu()`, `perKeu()`]

- Cakupan: kasus Tahap ≥ 6 dengan `dis_keputusan.hasil = terbukti` dan `hk_berdampak_keuangan = 1` (sama dengan cakupan lihat
  Biro Keuangan FD-06). **Bergantung pada K-45**: jenis hukuman b1/b2/b3/pb2/pb3 belum berdampak keuangan di seed sampai dikoreksi.
- Periode: `mulai` = `dis_eksekusi.periode_seharusnya`, atau dihitung dari `tgl_efektif` + P09 bila Tahap 8 belum dimulai
  (`PenyampaianPenutupan::periodeSeharusnya`); `akhir` = `mulai` + `hk_masa_bulan` − 1 bulan; masa 0/NULL → `akhir` null,
  `seterusnya` true.
- `status` (urutan uji): kasus `dibatalkan` atau putusan upaya `mencabut`/`membatalkan` → `dibatalkan` "Keputusan dibatalkan" [I];
  tanpa `tgl_efektif` → `menunggu_tanggal_efektif`; Tahap 8 berjalan → `perlu_tindak_lanjut` "Perlu tindak lanjut (Tahap 8)"; masa
  0/NULL → `gaji_dihentikan` "Gaji dan tunjangan dihentikan"; `akhir` ≥ bulan berjalan (WIB) → `potongan_berjalan`; selain itu `selesai`.
- KPI: `perlu_tindak_lanjut`, `potongan_berjalan`, `menunggu_tanggal_efektif` (jumlah status), `tepat_periode` `{tepat, total}` (total =
  Tahap 8 selesai dengan `periode_realisasi` terisi; tepat = realisasi ≤ seharusnya). Kasus `dibatalkan` tidak masuk KPI.
- Urutan daftar: `perlu_tindak_lanjut` dulu, lalu id kasus menurun; halaman dipotong sesudah diurutkan [I].
- Tanpa pelapor, uraian, pelanggaran, pejabat, maupun dokumen pemeriksaan (FD-06).

```json
{
  "kpi": {"perlu_tindak_lanjut": 1, "potongan_berjalan": 2, "menunggu_tanggal_efektif": 1, "tepat_periode": {"tepat": 3, "total": 4}},
  "items": [{
    "id": 7, "nomor": "DT-2026-0007", "tahap": 8, "keadaan": "berjalan",
    "terlapor": {"nama": "Budi Contoh, S.T.", "unit": "Biro Contoh"},
    "hukuman": {"nama": "Pemotongan tunjangan kinerja 25% selama 6 bulan", "persen_tunkin": 25, "masa_bulan": 6},
    "dampak_keuangan": "Pemotongan tunjangan kinerja 25% selama 6 bulan", "tgl_efektif": "2027-01-15",
    "periode": {"mulai": "2027-01", "akhir": "2027-06", "seterusnya": false},
    "status": "perlu_tindak_lanjut", "status_label": "Perlu tindak lanjut (Tahap 8)"
  }],
  "total": 4, "page": 1, "per_page": 20
}
```

### `GET audit?dari=&sampai=&pengguna=&jenis=&kasus=&q=&page=&per_page=` (A) — Jejak Audit (FD-33, AC-D09.6)

- Hanya baris `audit_logs.entity` berawalan `dis_`; urut terbaru dulu.
- Saringan: `dari`/`sampai` tanggal WIB inklusif (`YYYY-MM-DD`, `dari` ≤ `sampai`); `pengguna` = `id_pengguna` pelaku; `jenis` = salah satu
  entitas di `pilihan_jenis`; `kasus` = nomor kasus `DT-YYYY-NNNN` → baris yang `entity_id` = id kasus pada entitas ber-PK `id_kasus`,
  atau yang `before_json`/`after_json`-nya memuat `id_kasus` itu [I]; `q` (2..100 karakter) = nama/username/NIP pelaku atau isi
  before/after. Nilai tidak sah → 422 per kolom.
- Ringkas (before/after): kunci berisi path/berkas penyimpanan (`path`, `storage`, `path_bukti`, `path_berkas`) dibuang; identitas
  pelapor (`pelapor_nama`, `pelapor_kontak`, `nip_pelapor`) diganti `"(disamarkan)"` [I]; teks > 200 karakter dipotong dengan "…";
  nilai bersarang ditulis sebagai JSON terpotong.

```json
{
  "items": [{"id": 901, "waktu": "2026-12-28T03:15:00Z", "pengguna": {"id": 5, "nama": "Dewi Contoh", "nip": "198001012006041009"},
             "entitas": "dis_kasus", "entitas_id": "7", "event": "update", "sebelum": {"tahap": 5}, "sesudah": {"tahap": 6}}],
  "pilihan_jenis": [{"kode": "dis_kasus", "label": "Kasus"}],
  "total": 1, "page": 1, "per_page": 20
}
```

### `GET pengaturan/petugas/kandidat?q=&peran=` (A) — pola pencarian Registrasi (K-40 = B)

- Kata kunci minimal **3** karakter, hasil maksimal **6** (sebelumnya 2 dan 20; `Config\Disiplin::$kandidatCariMin`/`$kandidatMaks`).
- Item = `{id_pengguna, label, nip, nama, jabatan, unit}` (`label` lama tetap dikirim untuk kompatibilitas); FE MAKE-511 menampilkan
  "jabatan · unit" dan kartu pegawai + "Ganti". Aturan kandidat (role 2, akun & pegawai aktif, belum ditugaskan peran itu) tetap.

### Rujukan AC

AC-D09.1 (bentuk JSON per peran), AC-D09.2 (tanpa keadilan/konsistensi), AC-D09.3 (laporan semester memisah periode), AC-D09.4
(xlsx sel teks), AC-D09.5 (blokir aktif/berakhir kemarin), AC-D09.6 (audit role 1, entitas `dis_%`), AC-D09.7 (unduhan diaudit),
AC-D09.8 (batas semester WIB, 422 G/K), AC-D09.9 (unit snapshot, 422 G/K), AC-D09.10 (pola 0 + uraian, perkiraan Tahap 2), AC-D09.11
(tren), AC-D09.12 (empat kategori upaya), AC-D09.13 (keuangan status/KPI, hanya K, tanpa pelapor/uraian).

### Kebutuhan skema

- **Validasi penugasan berisiko**: `dis_validasi.jenis_usulan` VARCHAR(7) + CHECK `IN ('promosi','mutasi')` (DBV-501) tidak dapat
  menyimpan `penugasan_berisiko` (18 karakter). **DBV-510** (rancangan disetujui Sahisnu 28-12-2026; migration
  `2026-12-28-110000_AlterDisValidasiJenisUsulanDbv510.php`, dokumen `backend/docs/db-review/DBV-510-validasi-jenis-usulan.md`, menunggu
  review WS-2): kolom diperlebar ke VARCHAR(18) dan CHECK menjadi `IN ('promosi','mutasi','penugasan_berisiko')`, pola DBV-503/505.
  Sesudah DBV-510, `POST validasi` menerima ketiga jenis.

### Asumsi [I] MAKE-510

1. Tahun `periode`/`tahun` dibatasi 2020..tahun berjalan; G/K boleh memilih tahun mana pun dalam rentang itu (bukan hanya 4 pilihan
   [P `perOpts()`]).
2. Dashboard tidak menyaring `jalur` (Beranda MAKE-516 menghitung `jalur = disiplin`); angka sama selama jalur Kode Etik belum ada (K-3).
3. `pilihan_unit` diambil dari semua kasus (tanpa saringan periode); label = `terlapor_unit` kasus terbaru per `id_unit`.
4. Median registrasi → keputusan memakai nilai ke-⌊n/2⌋ sesudah diurutkan, seperti [P `stats()`].
5. Eksekusi SDM selesai = `dis_eksekusi.sdm_selesai_at` terisi (v31 memakai "tahap > 7 atau ditutup").
6. Laporan anonim: kasus selesai = kasus teregistrasi pada periode itu yang `keadaan = selesai`; keputusan per tingkat menurut tanggal
   penetapan; persen dan median tidak disamarkan; `semua` diperbolehkan.
7. Validasi: blokir dianggap aktif bila `mulai` ≤ hari ini ≤ `akhir` dan belum dibuka; blokir promosi berlaku untuk promosi, mutasi, dan
   penugasan berisiko [P]; modul tidak mengirim notifikasi pemberitahuan (SK E.2.f) — teks pemberitahuan dikembalikan untuk PIC.
8. Kasus Berdampak Keuangan yang keputusannya dibatalkan (koreksi FD-21 atau putusan Mencabut/Membatalkan) tetap tampil berstatus
   "Keputusan dibatalkan" (untuk pengembalian potongan, keputusan 14 MAKE-516) tetapi tidak masuk KPI.
9. Daftar Kasus Berdampak Keuangan diurutkan dan dipotong halamannya di aplikasi (data modul kecil).
10. Jejak Audit: saringan `jenis` = nama entitas `dis_*`; saringan `kasus` mencocokkan `entity_id` atau `id_kasus` di before/after;
    identitas pelapor disamarkan juga untuk Super Admin.
11. Kandidat petugas (K-40): batas 3 karakter / 6 hasil menggantikan 2 / 20; `label` lama tetap dikirim.

Status review Sahisnu (28-12-2026):

- Asumsi 1, 3, 4, 8, 9, 10, 11 **disetujui**; 7a (definisi blokir aktif) **disetujui**.
- **2 diubah**: Beranda (`saya/beranda`) dan dashboard memakai cakupan yang sama = semua jalur. Statistik Beranda kini dihitung oleh
  `StatistikDisiplin::ringkasAnonim()` tahun berjalan (sumber yang sama dengan dashboard G/K), sehingga `keputusan_ditetapkan` juga
  mengikuti definisi dashboard (Tahap ≥ 6 dengan keputusan); daftar Keputusan Saya tetap kasus milik sendiri (MAKE-516 asumsi 2).
- **5**: penyebut kepatuhan eksekusi SDM (`sdm_total`) = kasus terbukti yang bertanggal efektif, tanpa hasil tidak terbukti, tanpa
  yang dicabut/dibatalkan lewat upaya, dan tanpa koreksi batal (`dibatalkan`) — sudah demikian sejak MAKE-510, kini diuji khusus.
- **6 diubah**: di laporan anonim (JSON/XLSX/PDF) dan versi anonim dashboard, persen `"—"` bila penyebut < 5 dan median `"—"` bila
  dari < 5 kasus; PIC tetap angka asli. DTO anonim dashboard G/K saat ini tidak memuat persen/median. Definisi "kasus selesai",
  tanggal penetapan, dan periode `semua` **disetujui**.
- **7b diubah**: blokir hanya untuk promosi dan mutasi (SK E.2.b); penugasan berisiko = peringatan (SK D.2), hasil
  `dapat_diproses_dengan_catatan`.
- **7c**: teks pemberitahuan untuk PIC disetujui; pesan N10 kepada terlapor saat hukuman/pemblokiran mulai berlaku dilengkapi (SK
  E.2.f), juga pesan N12 sesudah koreksi `ubah`/`tanggal`:

  **Pesan N10** (`PenyampaianPenutupan::teksPemblokiran()`, ≤ 500 karakter; dasar hukum dipendekkan dengan "…" bila perlu):
  "Hukuman disiplin <jenis hukuman> (keputusan <nomor>) berlaku <tgl mulai> s.d. <tgl akhir>. Dasar pemblokiran: hukuman tersebut
  (<dasar hukum jenis>). Layanan diblokir: <KGB/kenaikan pangkat, promosi/mutasi> sejak <tgl mulai> sampai akhir masa hukuman atau
  keputusan dibatalkan; dibuka otomatis. Bila data keliru, ajukan koreksi melalui menu Koreksi Data." Tanpa pemblokiran: "… berlaku
  mulai <tgl>. Tidak ada pemblokiran layanan. Bila data keliru, …". Tanggal ditulis "1 Desember 2026".

Asumsi [I] baru sesudah review:

12. Penugasan berisiko memakai deteksi yang sama dengan promosi/mutasi (blokir `promosi` aktif) sebagai tanda "sedang menjalani
    hukuman disiplin"; hukuman tanpa blokir promosi (mis. ringan) tidak memunculkan peringatan.
13. Sesudah DBV-510, hasil penugasan berisiko dengan peringatan dicatat `hasil = memenuhi` dengan `alasan` = sebab peringatan (kolom
    `hasil` tetap `memenuhi|tidak_memenuhi`, DBV-501).

Status review Sahisnu (28-12-2026) atas asumsi 12–14 sesudah revisi:

- **12 diubah** lewat CR-408: peringatan penugasan berisiko untuk setiap hukuman yang masanya sedang berjalan (efektif ≤ hari ini ≤
  akhir), bukan hanya yang punya blokir promosi; hukuman tanpa masa (teguran) tanpa peringatan; promosi/mutasi tetap blokir promosi
  (SK E.2.b).
- **13 disetujui** dengan ubahan: `alasan` diawali "Peringatan: " (CR-408).
- **14 disetujui**: statistik anonim Beranda = definisi dashboard (Tahap ≥ 6 dengan keputusan); jumlah keputusan milik sendiri tetap
  sejak fase masa.
- DBV-510 APPROVE WS-2 @`fbcdf4e1`.

## CR-405 — `level_penetap` dari snapshot `dis_keputusan` (DBV-509; asumsi 1 CR-270 diubah Sahisnu, 28-12-2026)

Nomor CR mengikuti aturan K-57 (CR tertinggi di semua branch remote + 1; saat dikerjakan CR-404 → CR-405).

- **Skema (DBV-509, ⏳ menunggu review WS-2):** `dis_keputusan.level_penetap` VARCHAR(4) NULL sesudah `pejabat_penetap`, domain CHECK
  sama dengan `dis_matriks_kewenangan.level`; baris lama di-backfill dari baris matriks Tahap 4 (nilai saat migration). Dokumen:
  `backend/docs/db-review/DBV-509-keputusan-level-penetap.md`.
- **Snapshot:** saat Tahap 5 dimulai (`PemeriksaanKeputusan::awali()`), `level_penetap` diisi dari baris matriks Tahap 4 bersama
  `pejabat_penetap` dan `pemutus_keberatan` (FD-17). Hukuman pengganti (Tahap 6) dan koreksi FD-21 tidak mengubah pejabat penetap,
  jadi tidak menyalin/memulihkan level.
- **`GET saya/keputusan`, `GET saya/keputusan/{id}`:** `keputusan.level_penetap` dibaca dari kolom snapshot, bukan dari baris matriks
  hidup; perubahan level baris matriks sesudah Tahap 5 tidak mengubah kalimat hak upaya keputusan lama. Bentuk DTO tidak berubah.
- Asumsi 1 CR-270 di atas tergantikan oleh bagian ini (berlaku sesudah DBV-509 disetujui dan digabung).

Asumsi [I] CR-405:

1. Keputusan yang dibuat sebelum DBV-509 memakai level baris matriks Tahap 4 **saat migration dijalankan** (tidak ada riwayat level
   matriks); modul belum di `main`, jadi belum ada keputusan nyata.
2. Keputusan tanpa rujukan matriks Tahap 4 (tidak terjadi pada alur normal; pejabat wajib di Tahap 4) → `level_penetap` null →
   kalimat keberatan dengan tembusan (perilaku sama dengan level non-PPK tanpa jabatan, asumsi 4 CR-270).

Status review Sahisnu (28-12-2026): DBV-509 APPROVE WS-2 @`789672d0`; asumsi 1 dan 2 **disetujui**.

## MAKE-511 — FE irisan 4 (PRD §6.2, §7.10; kontrak MAKE-510 dan MAKE-503 Pengaturan tidak diubah)

Layar (route `frontend/src/features/disiplin/routes.disiplin.ts`, menu `nav.config.ts` + `saringMenuDisiplin`):

| Route | Peran (guard) | Endpoint |
|---|---|---|
| `/disiplin/dashboard` | G/P/K (`saya.peran` ada atau `menu_pegawai`) | `GET dashboard` (P → operasional; G/K → anonim) |
| `/disiplin/laporan` | P | `GET laporan-anonim` (+ `format=xlsx\|pdf`) |
| `/disiplin/laporan-semester` | P | `GET laporan-semester` (+ `/xlsx`, `/pdf`) |
| `/disiplin/validasi` | P | `GET validasi`, `POST validasi`; pencarian pegawai `GET pegawai?untuk=terlapor` + `GET pegawai/{nip}` |
| `/disiplin/keuangan` | K | `GET keuangan` |
| `/disiplin/pengaturan/:tab(parameter\|petugas\|hukuman\|matriks\|kode)` | A (`saya.menu_pengaturan`) | `pengaturan/*` (MAKE-503, kandidat K-40) |
| `/disiplin/audit` | A | `GET audit` |

Komponen bersama baru: `UiBarHorizontal` (`frontend/src/shared/ui`; batang horizontal satu seri, dl/dt/dd, batang `aria-hidden`,
label panjang lewat tooltip + `aria-label`, AC-D10.3/AC-D10.7). Pencarian kandidat petugas = `PilihKandidatPetugas` (pola
`PilihPegawaiDisiplin`, AC-D10.4).

Asumsi [I] MAKE-511:

1. Urutan menu per peran persis [P `MENU`] v31 (PIC: Tugas Saya, Daftar Kasus, Registrasi Temuan, Validasi Promosi/Mutasi, Dashboard
   Disiplin, Laporan Semester; Biro Keuangan: Kasus Berdampak Keuangan, Daftar Kasus, Dashboard Disiplin; pegawai: Beranda Disiplin,
   Keputusan Saya, Koreksi Data, Dashboard Disiplin; Super Admin: Pengaturan, Jejak Audit). Notifikasi = menu lonceng SIMPEG yang ada.
   Akun berperan ganda: PIC → Biro Keuangan → pegawai → Super Admin, tanpa item ganda.
2. `/disiplin` mengarah ke menu pertama: PIC → Daftar Kasus (CR-260), Biro Keuangan → Kasus Berdampak Keuangan, pegawai → Beranda
   Disiplin, Super Admin → Pengaturan.
3. Saringan periode disusun FE (2020..tahun berjalan; urutan [P `perOpts()`] lalu tahun-tahun sebelumnya); "Semua periode" hanya
   untuk PIC (G/K → 422 di server). Unduh Laporan bawaan tahun berjalan; Laporan Semester bawaan semester dan tahun berjalan.
4. Dashboard: "Sanksi moral" hanya tampil bila nilainya > 0 (jalur Kode Etik ditunda, K-3); label pola dipendekkan 40 karakter
   dengan teks lengkap di tooltip + `aria-label`; tren ditampilkan sebagai tabel (seperti v31), bukan grafik garis.
5. Validasi memakai pencarian pegawai Registrasi `untuk=terlapor` (PNS/PPPK termasuk CPNS) dan kartu terlapor; jenis usulan lewat
   `UiSelect`; hasil dimuat ulang setiap pegawai/jenis berganti. "Catat hasil validasi" aktif untuk ketiga jenis usulan, termasuk
   **penugasan berisiko** (DBV-510 sudah digabung, `POST` menerimanya; semula tombol nonaktif + tooltip sampai DBV-510).
6. Kasus Berdampak Keuangan: aksi baris tunggal tombol ikon "Buka" ke Detail Kasus tampilan Biro Keuangan; kolom "Dampak keuangan"
   = teks `dampak_keuangan`, cadangan nama hukuman.
7. Pengaturan: tab menjadi segmen URL; tambah/ubah (petugas, jenis hukuman, matriks) lewat dialog dan setiap simpan/ubah status/hapus
   lewat `ConfirmDialog` (FD-07; [P `CONF_ACT`]); parameter disimpan per baris dengan tombol ikon "Simpan" (nonaktif bila nilai belum
   berubah). Aktifkan/Nonaktifkan baris matriks memakai `PUT pengaturan/matriks/{id}` dengan isi baris lengkap (tidak ada `PATCH status`).
8. Jenis hukuman: dialog menambah pemetaan "jenis hukdis SIMPEG" (`id_jenis_hukdis`, opsi `GET master/jenis-hukdis/options`, K-28) dan
   urutan; kolom terkunci ditampilkan nonaktif dengan teks + tooltip "Sudah dipakai kasus" pada pembungkus yang bisa difokus.
9. Petugas: kolom Pegawai (`nama`, NIP) dan Jabatan (`jabatan` + `unit` di bawahnya) dari kolom terpisah DTO (CR-407; sebelumnya
   diurai dari `label`); akun tanpa data pegawai menampilkan `label`. Peran tambah petugas dipilih dulu (kandidat bergantung peran),
   ganti peran mengosongkan pegawai terpilih.
10. Jejak Audit: kotak cari (`q`, min. 2 huruf, jeda 300 ms) + panel Filter (dari/sampai, jenis data dari `pilihan_jenis`, nomor
    kasus) + chip aktif; saringan `pengguna` (id) tidak ditampilkan (lihat temuan 2), pelaku dicari lewat `q`. Kolom "Perubahan"
    meringkas maks. 4 kolom before → after.
11. Beranda Disiplin: teks "menyusul" diganti tautan aktif "Lihat Dashboard Disiplin" (`/disiplin/dashboard`).

Temuan kontrak (BE tidak diubah):

1. DTO `Petugas` hanya memuat `label` gabungan; kolom `nama`, `jabatan`, `unit` terpisah (seperti item kandidat K-40) akan
   menghindari penguraian teks di FE.
2. `GET audit` menyaring `pengguna` dengan `id_pengguna`, tetapi tidak ada daftar pelaku untuk dipilih; FE memakai `q` (nama/NIP
   pelaku). Bila saringan pelaku diperlukan, perlu `pilihan_pengguna` di respons atau endpoint pencarian akun.
3. Catatan komponen: tooltip radix (`UiTooltip`) di dalam dialog tidak terbuka oleh fokus keyboard pada pembungkus isian terkunci
   (hover tetap); karena itu alasan "Sudah dipakai kasus" juga ditulis sebagai teks bantu di bawah isian.

Status review Sahisnu (28-12-2026): asumsi 1–11 **disetujui** (9 sementara sampai CR-407: DTO `Petugas` memuat `nama`, `jabatan`,
`unit` terpisah dan FE berhenti mengurai `label`; asumsi 5 diperbarui — catat penugasan berisiko aktif sesudah DBV-510). Temuan 1 →
**CR-407**. Temuan 2 **tidak dikerjakan**: saringan pelaku cukup lewat `q` (nama/NIP), tanpa menambah daftar akun. Temuan 3: teks bantu
di bawah isian terkunci sudah tepat. Route Unduh Laporan `/disiplin/laporan` dicatat di PRD §6.2.

Sesudah CR-407: asumsi 9 tidak lagi sementara (kolom terpisah dari server).

## CR-407 — DTO `Petugas` memuat `nama`, `jabatan`, `unit` terpisah (temuan 1 MAKE-511, keputusan Sahisnu 28-12-2026)

Nomor mengikuti K-57 (dihitung ulang tepat sebelum commit pertama): CR-404..406 juga dipakai `main` pada hari yang sama, CR-408 sudah
dipakai branch Disiplin lain → CR-407.

- `GET pengaturan/petugas`, `POST pengaturan/petugas`, `PATCH pengaturan/petugas/{id}/status` → item `Petugas` + `nip`, `nama`
  (bergelar, `StrukturService::namaGelar`), `jabatan`, `unit` (dari `pegawai_mutasi_jabatan`; teks kosong → `null`), bentuk dan aturan
  sama dengan item `pengaturan/petugas/kandidat` (satu fungsi `PetugasDisiplin::pegawai()`). `label` tetap dikirim (kompatibilitas).
- FE Pengaturan › Petugas berhenti mengurai `label`: kolom Pegawai = `nama` (fallback `label` bila akun tanpa data pegawai) + NIP; kolom
  Jabatan = `jabatan` + `unit` (teks kecil); `aria-label` ⋮ "Aksi untuk <nama>". Tangkapan `make-511/17` dan `18` diambil ulang.
- Test: `PengaturanDisiplinTest` (urutan kunci DTO, isi sama dengan item kandidat, `label` tetap, daftar petugas), Vitest
  `PengaturanDisiplin.spec.ts` (kolom terpisah tanpa mengurai `label`; akun tanpa data pegawai → `label`).

## CR-408 — peringatan penugasan berisiko untuk setiap hukuman yang masanya berjalan (asumsi 12–13 MAKE-510, keputusan Sahisnu 28-12-2026)

Nomor CR mengikuti aturan K-57 (CR tertinggi di semua branch remote + 1). CR-404..406 juga dipakai pekerjaan lain di `main` pada hari
yang sama, dan CR-407 dicadangkan untuk DTO Petugas (temuan 1 MAKE-511), sehingga pekerjaan ini memakai CR-408.

- `GET validasi?jenis=penugasan_berisiko`: butir status hukuman tidak lagi membaca `dis_blokir`. Sumbernya setiap kasus terlapor dengan
  keputusan `terbukti` dan `dis_penyampaian.tgl_efektif` ≤ hari ini ≤ `tgl_akhir` (WIB), kecuali kasus `dibatalkan` (koreksi FD-21) atau
  dengan putusan upaya `mencabut`/`membatalkan`. Hukuman tanpa masa (`tgl_akhir` NULL: teguran, juga hukuman pemberhentian) tidak
  memunculkan peringatan. Bentuk DTO tidak berubah (`rincian[].akhir` = `tgl_akhir`).
- `GET validasi?jenis=promosi|mutasi`: tidak berubah (blokir `promosi` aktif, SK E.2.b).
- `POST validasi` penugasan berisiko berperingatan: `alasan` = "Peringatan: sedang menjalani hukuman disiplin (<nomor kasus, …>)."
  (`ValidasiDisiplin::AWALAN_PERINGATAN`); promosi/mutasi yang diblokir tetap "Sedang menjalani hukuman disiplin (…)."; tanpa sebab →
  `alasan` NULL.
- Test: `IrisanEmpatDisiplinTest::testPenugasanBerisikoPeringatanUntukSetiapHukumanYangMasanyaBerjalan` (hukuman sedang tanpa blokir
  promosi → peringatan, promosi/mutasi tetap dapat diproses; batas hari ini; teguran; masa berakhir kemarin; efektif besok; dibatalkan
  koreksi; putusan mencabut; putusan memperkuat tetap dihitung; awalan alasan POST) dan penyesuaian
  `testValidasiBlokirPromosiAktifDanBerakhirKemarinSertaCatatHasil`.

Asumsi [I] CR-408:

1. Hukuman pemberhentian (masa 0, `tgl_akhir` NULL) diperlakukan seperti hukuman tanpa masa: tidak memunculkan peringatan penugasan
   berisiko (pegawai berhenti; penugasan tidak relevan).
2. Kasus yang sedang dalam mode koreksi FD-21 tetap dihitung selama tanggal efektif/akhirnya berjalan (koreksi belum mengubah
   keputusan).

## CR-409 — prinsip peringatan: aturan peraturan sebagai peringatan, bukan penolakan (keputusan Sahisnu 28-12-2026)

Nomor CR mengikuti aturan K-57 (dihitung ulang tepat sebelum commit pertama: tertinggi CR-408 → CR-409). Prinsip (FD baru, PRD
register §12): **aplikasi mencatat kenyataan sesuai dokumen yang diunggah, bukan menilai keabsahannya.** Aturan peraturan
ditampilkan sebagai PERINGATAN yang tidak menghalangi; 422 hanya untuk kelengkapan, format, konsistensi data, tanggal kejadian di
masa depan, atau batas teknis. Butir yang TETAP DITOLAK tidak berubah (riwayat hukdis gagal ditulis di Tahap 7, batas berkas
D5.1/DK.1, kunci jenis hukuman K-5, daftar periksa Tahap 9, DK.1 wajib untuk koreksi, pelapor = terlapor, tanggal di masa depan).

**Pola peringatan (satu untuk seluruh modul):**

- `GET kasus/{id}` / respons `PATCH isian` → `kelengkapan.peringatan`: `{kolom, pesan}[]`, dihitung ulang dari data tersimpan setiap
  kali detail dibentuk (`AlurKasus::peringatan()`), di samping `kurang` (wajib) dan `galat` (konsistensi, menahan selesaikan).
  Peringatan **tidak** menahan `PATCH` maupun `selesaikan`. Mode koreksi: `[]`.
- Endpoint pencatatan langsung (`POST saya/keputusan/{id}/upaya-administratif`) → `peringatan: {kolom, pesan}[]` di respons 201.
- FE: ringkasan `UiNotice` nada peringatan "Peringatan — periksa kembali kesesuaian dengan dokumen (tidak menghalangi penyelesaian
  tahap)" di atas tombol selesaikan; peringatan yang punya tempat khusus tampil di kolomnya (Plt/Plh di bawah "Menandatangani
  sebagai") dan tidak diulang di ringkasan. Pencatatan terlapor: toast peringatan.

| Butir | Sebelum | Sesudah (CR-409) | Kolom |
|---|---|---|---|
| D · Plt/Plh + hukuman sedang/berat (K-44, Tahap 5) | 422 `isian_tidak_konsisten` (AC-D05.11) | peringatan "Menurut SE Kepala BKN Nomor 1/SE/I/2021, Plt/Plh hanya berwenang menjatuhkan hukuman disiplin tingkat ringan." SK yang kemudian dibatalkan → koreksi/pemulihan (FD-21). Tidak perlu konfirmasi Biro Hukum. | `penandatangan_sebagai` |
| G · pengajuan upaya sesudah batas P07 (PIC `PATCH` dan terlapor `POST`) | 422 `masa_upaya_berakhir` | dicatat + "Pengajuan <jenis> tercatat sesudah batas <tanggal Indonesia, mis. 12 Januari 2027> (masa upaya administratif P07); pemutus dapat menetapkan tidak dapat diterima." Terlapor: `upaya.bisa_dicatat` tetap `true` sesudah batas | `upaya_tgl_pengajuan` / `tgl_pengajuan` |
| G · pengajuan atas jenis tanpa hak upaya (PIC) | 422 | dicatat sebagai `keberatan` kepada pemutus keberatan matriks [I] + "Jenis hukuman ini tidak memberi hak upaya administratif; pemutus dapat menetapkan tidak dapat diterima." (terlapor tetap 422 `upaya_tidak_tersedia`) | `upaya_tgl_pengajuan` |
| I · penyampaian < keputusan; diterima < penyampaian | 422 `isian_tidak_konsisten` | "Tanggal … lebih awal dari …; pastikan sesuai dokumen." | `tgl_penyampaian`, `tgl_diterima` |
| I · pengajuan < diterima | 422 (PATCH) | peringatan | `upaya_tgl_pengajuan` / `tgl_pengajuan` |
| I · putusan < pengajuan; berlaku < diterima | 422 `isian_tidak_konsisten` | peringatan | `tgl_putusan`, `tgl_berlaku` |
| Susulan CR-408 · validasi penugasan berisiko | pemberhentian (tanpa masa) tanpa peringatan | pemberhentian **belum final** tetap memunculkan peringatan (PP 79/2021 Ps 28): Tahap 5 selesai, tanggal efektif belum ditetapkan, dan (belum disampaikan, atau hari ini ≤ batas upaya tanpa pengajuan, atau upaya diajukan dan belum diputus). `butir[0].rincian[]` + `belum_final: true`, `akhir: null`; teks peringatan ditambah "Keputusan pemberhentian belum final …". Sesudah final tanpa peringatan; promosi/mutasi tidak berubah | — |

FE: pemilih tanggal Tahap 6 tidak lagi memakai `min` dari tanggal lain (urutan = peringatan server); PIC dapat mencatat pengajuan
juga saat masa lewat atau jenis tanpa hak upaya (kotak "Catat pengajuan … oleh PIC" dengan peringatan); Keputusan Saya/Catat
Pengajuan menampilkan peringatan masa lewat dan tetap mengizinkan pencatatan. Uji: `PemeriksaanKeputusanTest::testAcD0511…`,
`PenyampaianPenutupanTest::testCr409…`, `MenuPegawaiKoreksiTest::testPengajuanUpayaOlehTerlaporDanN08`,
`IrisanEmpatDisiplinTest::testPenugasanBerisikoPemberhentianBelumFinal`; Vitest `PemeriksaanKeputusanPanel`, `PenyampaianPenutupanPanel`,
`MenuPegawai`.

Status asumsi lama yang tergantikan: AC-D05.11 (CR-265) → peringatan; AC-D07.2 bagian "sesudah batas → 422" → peringatan; asumsi 1
CR-408 diubah sebagian (pemberhentian belum final); asumsi 2 CR-408 disetujui.

Asumsi [I] CR-409:

1. Pengajuan PIC atas jenis tanpa hak upaya dicatat dengan `jenis = keberatan` (CHECK DBV-501 hanya `keberatan|banding`) dan
   `pemutus` = pemutus keberatan matriks.
2. Peringatan "sesudah batas" dinilai dari **tanggal pengajuan** (tanda terima) dibanding `batas_upaya`, bukan tanggal pencatatan;
   pengajuan bertanggal ≤ batas yang dicatat sesudah batas tidak diberi peringatan.
3. Pemberhentian dianggap final bila masa upaya lewat tanpa pengajuan walau tanggal efektif belum ditetapkan PIC.
4. Peringatan dihitung ulang dari data tersimpan (tidak disimpan); setelah data diperbaiki, peringatan hilang dengan sendirinya.
5. Penandaan "tidak ada upaya" dan penetapan tanggal efektif sebelum batas upaya lewat (`galat.batas_upaya`, AC-D07.3) tetap
   ditolak di CR ini (bagian butir F/stream lain; dilaporkan sebagai temuan penyisiran).

## CR-410 — dampak keuangan per kasus, istilah Biro Keuangan, N11 ke Biro Keuangan (butir E, B, C; keputusan Sahisnu 28-12-2026)

Nomor CR mengikuti aturan K-57 (dihitung ulang tepat sebelum commit pertama). Tanpa perubahan skema.

**E · "Berdampak keuangan? Ya/Tidak" per kasus (Tahap 5, [P v31 t=5]).**

- `PATCH isian` Tahap 5 menerima `berdampak_keuangan`: `ya|tidak` (juga `true|false|1|0`; `null`/`''` mengosongkan; selain itu 422
  `errors.berdampak_keuangan`). Disimpan di `dis_keputusan.hk_berdampak_keuangan` — kolom yang sesudah Tahap 5 menjadi snapshot dan
  dibaca semua konsumen (Tahap 7→8/9, Kasus Berdampak Keuangan, dashboard/laporan, akses Biro Keuangan, N10/N11/N12). Perubahan
  tercatat di audit (`dis_keputusan`, model beraudit).
- Terisi awal dari jenis: memilih `id_jenis_hukuman` (tanpa `berdampak_keuangan` di body) mengisi pilihan dari atribut jenis, dan teks
  `dampak_keuangan` dari `dampakBawaan()` seperti sebelumnya.
- Tidak → `dampak_keuangan` = "Tidak ada" (bila teks tidak dikirim). Ya → teks dari jenis bila teks masih kosong/"Tidak ada"; jenis
  tanpa uraian dampak → kosong (wajib diisi PIC).
- Kelengkapan (terbukti): `berdampak_keuangan` null → `kurang.isian` `berdampak_keuangan`; Ya dengan teks kosong/"Tidak ada" →
  `kurang.isian` `dampak_keuangan`; Tidak → teks tidak wajib.
- Selesai Tahap 5: snapshot atribut jenis (FD-17) dengan `hk_berdampak_keuangan` = pilihan PIC.
- DTO `isian.keputusan.berdampak_keuangan`: `ya|tidak|null`. Snapshot `hukuman.berdampak_keuangan` = pilihan PIC.
- Jenis berganti sesudah Tahap 5 (hukuman pengganti putusan upaya, koreksi `ubah`) → snapshot jenis baru (kembali mengikuti jenis);
  simpanan semula DBV-506 (`hk_semula_berdampak_keuangan`) memulihkan pilihan PIC saat pengganti dikosongkan (perilaku yang sudah ada).
- FE Tahap 5: `UiRadioGroup` "Berdampak keuangan?" Ya/Tidak di samping jenis hukuman ("Terisi dari tabel jenis hukuman; dapat
  disesuaikan"); kolom "Dampak keuangan" hanya tampil (dan wajib) bila Ya; "Jalur berikutnya" mengikuti pilihan.

**B · istilah Biro Keuangan.** `GET keuangan` status per kasus dari atribut jenis (snapshot): persen tunkin > 0 → `potongan_berjalan`
"Potongan berjalan"; bermasa tanpa persen → `penyesuaian_berjalan` "Penyesuaian berjalan" (baru); tanpa masa → `gaji_dihentikan`
"Gaji dan tunjangan dihentikan". KPI `potongan_berjalan` menghitung kedua status berjalan, label FE "Potongan/penyesuaian berjalan";
`tepat_periode` berlabel "Tindak lanjut dimulai tepat periode". Isian Tahap 8 "Nilai potongan/penyesuaian per periode (Rp)"; teks Biro
Keuangan dan kartu Dashboard ("Tindak lanjut keuangan dimulai tepat periode") disesuaikan.

**C · N11 ke Biro Keuangan.** Job `disiplin:harian`: saat blokir kasus dibuka karena masa berakhir, selain terlapor (tipe 3) dan PIC
(tipe 4), N11 tipe 4 juga dikirim ke petugas Biro Keuangan aktif bila kasus berdampak keuangan ("akhiri potongan/penyesuaian gaji
atau tunjangan sesuai periode keputusan"); tetap sekali per kasus (idempoten).

Uji: `PemeriksaanKeputusanTest::testCr410BerdampakKeuanganPerKasusTahap5`, `IrisanEmpatDisiplinTest::testCr410StatusPenyesuaian…`,
`MenuPegawaiKoreksiTest::testJobHarianMembukaBlokirBerakhirSekaliDenganN11` (N11 Biro Keuangan); Vitest `PemeriksaanKeputusanPanel`,
`IrisanEmpat`.

Asumsi [I] CR-410:

1. Pilihan per kasus disimpan di kolom snapshot yang sudah ada (`hk_berdampak_keuangan`), diisi sejak Tahap 5 berjalan; sebelum Tahap 5
   selesai nilai itu adalah isian, sesudahnya snapshot. Tidak perlu DBV.
2. Tidak → teks dampak "Tidak ada" (bukan NULL), sama dengan jenis tanpa dampak.
3. KPI `potongan_berjalan` mempertahankan kunci lama (kompatibilitas) dengan arti baru "potongan/penyesuaian berjalan".
4. N11 ke Biro Keuangan hanya terpicu bersama pembukaan blokir (pola N11 yang ada); kasus berdampak keuangan tanpa blokir tidak
   mendapat N11.

## CR-411 — tanggal efektif ditetapkan PIC, selisih periode Tahap 8, masa upaya dan pemutus, N11 Biro Keuangan (K-58 butir F dan H, penyisiran 1–2, asumsi CR-409/410; keputusan Sahisnu 28-12-2026)

Nomor CR mengikuti aturan K-57 (dihitung ulang tepat sebelum commit pertama: tertinggi CR-410 → CR-411). Skema: DBV-513
(`dis_penyampaian.alasan_tgl_efektif`, APPROVE WS-2 @`f1605b43`); tanpa migration baru.

**F · "Tetapkan tanggal efektif" (Tahap 6 fase `masa`).** `POST kasus/{id}/selesaikan` menerima `{tahap, tgl_efektif?,
alasan_tgl_efektif?}`:

- `isian.penyampaian.efektif_hitungan` = hasil hitungan (tanggal berlaku putusan selain Tidak dapat diterima/Mencabut/Membatalkan;
  selain itu `rencana_efektif` = hari kerja ke-15 PNS / ke-10 PPPK sejak diterima); `alasan_tgl_efektif` ikut di DTO.
- `tgl_efektif` kosong = hasil hitungan. Tanggal di masa depan diperbolehkan (jadwal berlaku). Format salah → 422 `errors.tgl_efektif`.
- Berbeda dari hitungan → `alasan_tgl_efektif` wajib (≤ 500): kosong → **422 `tahap_belum_lengkap`** `kurang.isian =
  ['alasan_tgl_efektif']` (tahap tidak berubah); > 500 → 422 per kolom. Sama dengan hitungan → alasan diabaikan (NULL).
- Tanggal akhir, blokir (`dis_blokir.mulai/akhir`), N10, riwayat hukdis (TMT, Tahap 7), dan periode seharusnya (P09, Tahap 8)
  mengikuti tanggal yang ditetapkan.
- Audit: `audit_logs.entity = dis_tgl_efektif` (entity_id = id kasus, label Jejak Audit "Penetapan tanggal efektif") dengan
  `{tgl_efektif_hitungan, tgl_efektif, alasan_tgl_efektif, peringatan}`; peringatan = "Tanggal efektif berbeda dari hitungan
  (<tanggal Indonesia>); pastikan sesuai dokumen." (null bila sama). Perubahan `dis_penyampaian` juga tercatat lewat model beraudit.
- FE: dialog konfirmasi "Tetapkan tanggal efektif?" memuat isian tanggal efektif (terisi hasil hitungan); bila diubah tampil
  peringatan + isian alasan wajib; nilai dikirim bersama selesaikan.

**Penyisiran 1–2 · masa upaya berjalan.** Tanpa pengajuan dan hari ini ≤ `batas_upaya` (jenis berhak upaya): `kelengkapan.peringatan`
`{kolom: 'batas_upaya', pesan: "Masa pengajuan <jenis> belum berakhir (batas <tanggal>); upaya yang masuk kemudian dalam batas
ditangani lewat koreksi/pemulihan (FD-21)."}`. "Tetapkan tanggal efektif" dan `PATCH tanpa_upaya` (kini juga untuk jenis berhak
upaya) tidak lagi ditolak (sebelumnya 422 `batas_upaya` / "tunggu batas upaya administratif berakhir"). Terlapor tidak dapat
mencatat upaya sesudah ditandai tanpa upaya (aturan yang ada); upaya yang masuk kemudian → koreksi/pemulihan.

**Asumsi 1 CR-409 (diubah Sahisnu) · pemutus upaya.** `PATCH isian` Tahap 6 fase `masa` menerima `upaya_pemutus` (teks wajib,
≤ 255) bila baris upaya sudah ada (sebelumnya: catat tanggal pengajuan lebih dulu); disimpan di `dis_upaya_administratif.pemutus`
(audit lewat model). FE: isian "Diajukan kepada" pada kotak upaya (simpan saat blur).

**H · selisih periode Tahap 8.** Lihat bagian Tahap 8 (arti `alasan_terlambat`). `kelengkapan.peringatan` Tahap 8:
`periode_realisasi` "Periode realisasi lebih awal dari bulan tanggal efektif; pastikan sesuai bukti realisasi (D8.2) dan isi alasan
selisih periode." Tahap 9 `pencocokan.realisasi_keuangan` + `seharusnya`, `sebelum_efektif`, `selisih`, `alasan_selisih`; FE baris
"Realisasi keuangan" berstatus **Periksa** bila berselisih (terlambat atau sebelum bulan efektif), beserta alasannya. KPI "Tindak
lanjut dimulai tepat periode" (Kasus Berdampak Keuangan, kepatuhan eksekusi dashboard/laporan) = bulan efektif ≤ realisasi ≤
seharusnya. Mengganti syarat asumsi 13 MAKE-509 (CR-270: PATCH 422).

**Asumsi 8 CR-410 (diubah Sahisnu) · N11 Biro Keuangan.** Job `disiplin:harian`: N11 tipe 4 ke petugas Biro Keuangan aktif dikirim
saat masa hukuman berakhir (`dis_penyampaian.tgl_akhir` ≤ tanggal job) untuk kasus berdampak keuangan (`hk_berdampak_keuangan` = 1)
yang tidak dibatalkan, **terlepas dari ada/tidaknya blokir**; sekali per kasus dengan penanda `audit_logs.entity = dis_n11_keuangan`
(entity_id = id kasus; label Jejak Audit "Masa hukuman berakhir (Biro Keuangan)"), diperiksa ulang di bawah kunci baris kasus
sehingga aman dijalankan ulang/bersamaan. N11 ke terlapor dan PIC tetap bersama pembukaan blokir. Hasil job + `keuangan`;
keluaran CLI "…; N11 Biro Keuangan dikirim n kasus." (`[dry-run]`: "akan dikirim"; tanpa menulis/mengirim).

Uji: `PenyampaianPenutupanTest::testAcD071Dan072Dan073…` (peringatan masa upaya, tanda tanpa upaya), `testCr411TanggalEfektif…`,
`testCr411PemutusUpaya…`, `testCr411SelisihPeriode`, `testAcD076Dan077…` (Tahap 8 sebelum bulan efektif + alasan, Tahap 9 selisih);
`MenuPegawaiKoreksiTest::testCr411N11BiroKeuanganSaatMasaBerakhirTanpaBlokirSekaliPerKasus`, `testJobHarian…`;
`IrisanEmpatDisiplinTest` (fixture tepat periode). Vitest `PenyampaianPenutupanPanel` (dialog tanggal efektif, pemutus, tanda tanpa
upaya selama masa, Tahap 8 sebelum efektif, baris realisasi Tahap 9), `DetailKasusView`, `PemeriksaanKeputusanPanel`.

Status asumsi lama yang tergantikan: AC-D07.3 (tanggal efektif sebelum batas upaya) → peringatan; asumsi 5 CR-409 (penyisiran 1–2
tetap ditolak) → peringatan; asumsi 13 MAKE-509 / CR-270 (PATCH periode realisasi sebelum bulan efektif 422) → peringatan + alasan;
asumsi 1 CR-409 → pemutus dapat diubah PIC; asumsi 4 CR-410 → N11 Biro Keuangan saat masa berakhir tanpa bergantung blokir.

Asumsi [I] CR-411:

1. Tanggal efektif ditetapkan lewat body `selesaikan` (bukan `PATCH isian`), karena `dis_penyampaian.tgl_efektif` yang terisi dibaca
   konsumen lain sebagai "sudah efektif" (Keputusan Saya, Biro Keuangan, validasi, koreksi); nilai hitungan diturunkan ulang, tidak
   disimpan (DBV-513 §3).
2. Alasan tanggal efektif yang dikirim tetapi tanggalnya sama dengan hitungan diabaikan (disimpan NULL).
3. "Tepat periode" mensyaratkan realisasi tidak lebih awal dari bulan efektif; realisasi lebih awal dihitung tidak tepat.
4. Tahap 9 menandai "Periksa" juga untuk realisasi terlambat (selisih periode mana pun), tidak hanya yang lebih awal dari bulan efektif.
5. Penanda N11 Biro Keuangan memakai `audit_logs` (tanpa kolom baru); kasus yang `tgl_akhir`-nya sudah lewat sebelum job pertama
   berjalan menerima N11 sekali pada run berikutnya.
6. Peringatan masa upaya berjalan tetap tampil sesudah ditandai "tidak ada upaya" selama masa upaya belum berakhir.

Status review Sahisnu (29-12-2026, Laporan Akhir §6a): asumsi 1–6 **disetujui**.

## CR-412 — penandatangan definitif, terlapor tidak aktif, D2.2 selain K04, peringatan di log penyelesaian tahap (K-58 butir J dan K, penyisiran 4 dan 7, asumsi 4 CR-409; keputusan Sahisnu 28-12-2026)

Nomor CR mengikuti aturan K-57 (dihitung ulang tepat sebelum commit pertama). Skema: DBV-512 (`penandatangan_sebagai` +
`definitif`, APPROVE WS-2 @`de3fc287`); tanpa migration baru.

**J · "Pejabat definitif lain".** `PATCH isian` Tahap 5 `penandatangan_sebagai` menerima `plt|plh|definitif` (selain itu 422
"Penandatangan sebagai harus Plt, Plh, atau pejabat definitif lain."). Tetap berpasangan dengan `penandatangan`. Peringatan SE Kepala
BKN 1/SE/I/2021 hanya untuk `plt|plh` (`SEBAGAI_SEMENTARA`); `definitif` + sedang/berat tanpa peringatan. FE: opsi "Pejabat definitif
lain" di "Menandatangani sebagai"; catatan penandatangan disesuaikan.

**K · terlapor tidak aktif (penyisiran 7 mengikuti).** Terlapor PNS/PPPK berstatus 2 (masih di `pegawai`, belum dihapus) dapat
dipilih:

- `GET pegawai?untuk=terlapor` memuat pegawai status 1 dan 2 dengan `aktif` (false = tidak aktif); status 10 tidak tampil. Pelapor
  (tanpa `untuk`) tetap hanya status 1.
- `GET pegawai/{nip}` (kartu) + `aktif`; status 1/2 → 200, lainnya 404 "Pegawai PNS/PPPK tidak ditemukan.".
- `POST kasus` / `PATCH isian` Tahap 1 menerima terlapor status 2; status 10 / bukan PNS-PPPK → 422 `PESAN_TERLAPOR` (teks baru di atas).
- `kelengkapan.peringatan` Tahap 1 (dihitung dari status saat ini): `{kolom: 'nip_terlapor', pesan: "Pegawai ini berstatus tidak aktif
  di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin."}`. `pemeriksaan_otomatis.terlapor_terdaftar` tetap `false` untuk status ≠ 1.
- FE: saran pencarian "Tidak aktif di SIMPEG · jabatan · unit"; kartu terlapor dengan lencana "Tidak aktif di SIMPEG" + peringatan
  (Registrasi dan ubah Tahap 1). Validasi promosi/mutasi memakai pencarian yang sama: lencana saja, tanpa peringatan hukuman disiplin.

**Penyisiran 4 · D2.2 di Tahap 3.** Lihat bagian unggah dokumen. Peringatan Tahap 3 `{kolom: 'D2.2', pesan: "Surat tugas pemeriksaan
(D2.2) diganti di Tahap 3 dengan alasan selain K04 (perubahan susunan tim pemeriksa); pastikan sesuai dokumen."}` bila versi aktif D2.2
(versi ≥ 2) diunggah sejak Tahap 3 dimulai dengan `kode_alasan` ≠ K04; hilang bila versi aktif berikutnya beralasan K04. FE: dialog
ganti versi D2.2 menawarkan semua alasan versi (K02–K04).

**Asumsi 4 CR-409 (ditambah Sahisnu) · peringatan di log penyelesaian tahap.** Bila `kelengkapan.peringatan` tidak kosong saat
`selesaikan`, teksnya dicatat di `dis_tahap_log.catatan` baris tahap yang diselesaikan: "Diselesaikan dengan peringatan: <pesan> <pesan>"
(digabung " · " dengan catatan lama, ≤ 500 karakter, akhiran "…"). Pembaruan baris log lewat model beraudit, jadi entri Jejak Audit
"Penyelesaian tahap" (`dis_tahap_log`, `after.catatan`) memuat teks itu; tab Riwayat menampilkannya. Tahap 6 fase berita acara → fase
masa (log belum ditutup): "Fase berita acara: Diselesaikan dengan peringatan: …" ditambahkan ke baris log yang masih terbuka. Mode
koreksi tanpa peringatan.

Uji: `PemeriksaanKeputusanTest::testAcD0511…` (definitif tanpa peringatan; catatan log + audit + riwayat), `testSuratTugasDiTahap3SelainK04Peringatan`;
`KasusDisiplinTest::testAcD032TerlaporBukanPnsPppkAtauDihapusDitolak`; `PencarianPegawaiDisiplinTest::testCr412TerlaporTidakAktif…`,
`testMaksimal6Hasil…`, `testKartuTerlapor…`; `PenyampaianPenutupanTest::testCr409…` (catatan fase berita acara + fase masa). Vitest
`PemeriksaanKeputusanPanel` (definitif, D2.2 semua alasan + peringatan), `RegistrasiView` (penanda + peringatan terlapor tidak aktif).

Status asumsi lama yang tergantikan: AC-D03.2 (terlapor tidak aktif 422) → diterima dengan peringatan; AC-D05.10 (D2.2 Tahap 3 hanya
K04) → peringatan; asumsi 4 CR-409 → disetujui dengan pencatatan di log/audit penyelesaian tahap.

Asumsi [I] CR-412:

1. "Tidak aktif" = `pegawai.status` 2; nilai di luar 1/2/10 tidak dianggap terlapor (tidak tampil, 422).
2. Peringatan terlapor tidak aktif hanya di Tahap 1 dan dihitung dari status saat ini (bukan saat registrasi); sesudah Tahap 1 tidak
   ditampilkan lagi.
3. Aturan pelapor tidak berubah: pencarian pelapor hanya pegawai aktif; pelapor pegawai cukup ada di tabel `pegawai`.
4. Validasi promosi/mutasi ikut menampilkan pegawai tidak aktif (pencarian `untuk=terlapor` yang sama) dengan lencana, tanpa peringatan.
5. Peringatan D2.2 dinilai dari versi aktif: penggantian non-K04 yang kemudian diganti lagi dengan K04 tidak lagi diperingatkan;
   "sejak Tahap 3 dimulai" = `dis_dokumen.created_at` ≥ `created_at` baris log Tahap 3 terakhir (UTC).
6. Catatan peringatan memakai kolom `dis_tahap_log.catatan` yang ada (tanpa skema baru); entri audit penyelesaian tahap = pembaruan
   baris log itu.

Status review Sahisnu (29-12-2026, Laporan Akhir §6a): asumsi 1–6 **disetujui**.

**Arti `pegawai.status` untuk terlapor (penjelasan asumsi 1, diminta Sahisnu 29-12-2026).** Kolom `pegawai.status` memakai konvensi status
proyek (AGENTS.md: 1 / 2 / 10):

| `pegawai.status` | Arti | Sebagai terlapor (Registrasi, `pegawai?untuk=terlapor`) |
|---|---|---|
| 1 | Aktif | Dapat dipilih (tanpa peringatan). |
| 2 | Tidak Aktif (masih ada di tabel `pegawai`: mis. pensiun/berhenti tercatat tidak aktif, diberhentikan sementara bila dicatat tidak aktif) | Dapat dipilih dengan peringatan "Pegawai ini berstatus tidak aktif di SIMPEG; pastikan masih dapat dijatuhi hukuman disiplin." dan lencana "Tidak aktif di SIMPEG" (K-58 butir K). |
| 10 | Dihapus (hapus lunak: baris pegawai sudah dihapus dari SIMPEG) | **Ditolak** (tidak tampil di pencarian; Registrasi 422). |
| lainnya | Di luar konvensi | Ditolak seperti status 10. |

Status 10 **tidak** ikut dianggap terlapor: keputusan K-58 butir K berlaku untuk terlapor berstatus selain 1 yang "masih ada di tabel pegawai,
belum dihapus", sedangkan status 10 = baris yang sudah dihapus. Kode: `RegistrasiKasus::STATUS_TERLAPOR` = [1, 2]
(`backend/app/Libraries/Disiplin/RegistrasiKasus.php`), `PencarianPegawaiDisiplin` menyaring `status IN (1, 2)` untuk `untuk=terlapor`.
Tugas belajar dan CLTN tetap `status = 1` (dibedakan lewat `id_jenis_status`), jadi selalu dapat dipilih tanpa peringatan.

## MAKE-513 — sinkron `main` dan penutup (29-12-2026)

- Sinkron `origin/main` ke `fitur/disiplin-make-513` (disetujui Sahisnu 29-12-2026): perubahan `main` pada berkas bersama dipertahankan
  utuh, modul Disiplin ditambahkan di atasnya. Penyesuaian akibat CR-310 `main` (kerangka dipasang sekali oleh `AppLayout`): rute
  Disiplin menjadi rute tingkat atas `/disiplin/...` (anak langsung layout), setiap view membungkus isinya dengan `<RedesignShell>`
  (`DisiplinLayout.vue` dihapus); `GET disiplin/saya` dipanggil dari `ShellKerangka.vue` (saat kerangka dipasang dan tiap PATH berpindah
  untuk akun ber-menu Disiplin; ulang paksa hanya bila `menu_petugas`). Akibat CR-366 `main`: pesan tabel kosong Disiplin memakai
  pembungkus `.isi-kosong`. URL, nama rute, `meta`, guard, dan kontrak API tidak berubah.
- Test R8 (penyisiran 3 K-58): `MenuPegawaiKoreksiTest::testTerlaporDitolakAjukanUpayaAtasJenisTanpaHakUpaya` — terlapor yang mengajukan
  upaya atas jenis tanpa hak upaya → 422 `upaya_tidak_tersedia`, tanpa baris upaya, dokumen D6.2/D6.5, maupun N08.
