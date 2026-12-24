# Kontrak API modul Disiplin Terintegrasi (`api/v1/disiplin`)

Acuan: `docs/disiplin/PRD_Disiplin.md` v1.1 (§6.1, §7.2), skema `backend/docs/db-review/DBV-501-skema-disiplin.md`. Kontrak di sini
dibekukan per task: MAKE-503 (fondasi), MAKE-504 (kasus Tahap 1–2), MAKE-506 (Tahap 3–5, §7.5). Tahap 6 dst. menyusul MAKE-508.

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

`Petugas` = `{id, id_pengguna, label, nip, peran, status, akun_memenuhi_syarat, bisa_hapus, alasan_tidak_bisa_hapus, dibuat_pada,
diubah_pada}`; `label` = "NIP - nama bergelar - jabatan".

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
  — `id_jenis_pegawai` 1 — dan PPPK 6) | kosong (pelapor: semua pegawai aktif, tidak disaring); nilai lain (termasuk `pelapor`)
  422 `errors.untuk` (CR-261).
- `{items: [{nip, nama, jabatan, unit}]}` — maksimal **6**, pegawai aktif (`pegawai.status` 1), urut nama lalu NIP. Hanya empat kolom
  itu (tanpa data pribadi lain). Validasi registrasi tetap berlaku (AC-D03.2, K-33).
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

- 422 per kolom (AC-D03.1). Terlapor harus pegawai aktif PNS (`id_jenis_pegawai` 1, CPNS termasuk) atau PPPK (6) → selain itu
  `errors.nip_terlapor` "Terlapor harus pegawai aktif berjenis PNS atau PPPK." (AC-D03.2). Pelapor pegawai tidak boleh sama dengan
  terlapor (K-33).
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
- K (BPD-2, AC-D03.10): `{kasus: {id, nomor, tahap, keadaan, mode, terlapor, nomor_arsip, dibatalkan}, dokumen: [hanya D5.1, D8.1,
  D8.2]}`; kasus tahap 1–5 = 404.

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
tugas) di Tahap 3 hanya versi baru beralasan **K04** (tanpa alasan atau kode lain → 422 `errors.alasan_versi`); sesudah Tahap 3 →
422 `errors.kode` (PRD §7.5, K-43).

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
`penandatangan` (≤ 150) + `penandatangan_sebagai` (`plt|plh`): penandatangan sebenarnya bila berbeda dari pejabat penetap hasil
snapshot (DBV-504, K-43 butir 6a); keduanya kosong = ditandatangani pejabat penetap.

`isian.keputusan` = `{nomor, tanggal, hasil, pejabat_penetap, pemutus_keberatan, penandatangan, penandatangan_sebagai, id_jenis_hukuman, pelanggaran, dampak_keuangan,
hukuman: snapshot | null, diputus_pada, diubah_pada}`; `hukuman` = `{nama, dasar, untuk, tingkat, upaya, masa_bulan, persen_tunkin,
blokir_kgb_pangkat, blokir_promosi, berdampak_keuangan, pemberhentian}` sesudah Tahap 5 selesai (FD-17).

Selesaikan: wajib `nomor`, `tanggal`, `hasil`; bila `terbukti` juga `id_jenis_hukuman`, `pelanggaran`, `dampak_keuangan` (jenis
nonaktif/tidak sesuai → `isian_tidak_konsisten`); bila salah satu dari `penandatangan`/`penandatangan_sebagai` diisi, pasangannya
masuk `kurang.isian`. **Plt/Plh (K-44, CR-265, AC-D05.11):** bila `hasil` `terbukti`, `penandatangan_sebagai` `plt|plh`, dan
tingkat jenis hukuman `sedang|berat` → 422 `isian_tidak_konsisten` `errors.penandatangan_sebagai` = "Plt/Plh hanya dapat
menjatuhkan hukuman disiplin tingkat ringan (SE Kepala BKN Nomor 1/SE/I/2021 butir 3.b.5.f)." (diperiksa saat selesaikan, bukan
saat `PATCH isian`; FE menampilkan petunjuk sisi klien). Hasil `tidak_terbukti` dengan Plt/Plh tetap boleh (butir konfirmasi Biro
Hukum, K-44). Penanda itikad buruk (K-31, AC-D05.9) hanya bila hasil `tidak_terbukti` dan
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

### Aturan Plt/Plh Tahap 5 (K-44, Sahisnu 14-12-2026, CR-265)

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
  `pemutus` = BPASN untuk banding, selain itu snapshot `pemutus_keberatan`; tidak boleh sebelum diterima; sesudah `batas_upaya` →
  **422 `masa_upaya_berakhir`** `errors.upaya_tgl_pengajuan`, AC-D07.2; tidak dapat dikosongkan [I]), `upaya_alasan` (≤ 5000),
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
- Tanpa upaya dan tanpa tanda: hari ini harus melewati `batas_upaya`, selain itu `isian_tidak_konsisten` `errors.batas_upaya`
  (AC-D07.3).
- **Mencabut/Membatalkan** → fase `selesai` tanpa tanggal efektif, **Tahap 9**, tanpa blokir/riwayat (AC-D07.4); N09 + N12.
- Selain itu: efektif = `tgl_berlaku` putusan, atau `rencana_efektif` (tanpa putusan / tidak dapat diterima); `tgl_akhir` = efektif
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
string), `alasan_terlambat` (≤ 500). Selesaikan: wajib realisasi + nilai; realisasi sebelum bulan efektif → `isian_tidak_konsisten`;
realisasi sesudah periode seharusnya → `alasan_terlambat` wajib; dokumen **D8.1 + D8.2**. → `keuangan_selesai_at`, **Tahap 9**.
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
pencatatan upaya oleh terlapor + N08 (AC-D07.12), Koreksi Data + N03, `StatusBlokirDisiplin` untuk modul layanan.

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
