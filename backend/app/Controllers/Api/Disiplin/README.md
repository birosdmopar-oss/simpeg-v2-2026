# Kontrak API modul Disiplin Terintegrasi (`api/v1/disiplin`)

Acuan: `docs/disiplin/PRD_Disiplin.md` v1.1 (§6.1, §7.2), skema `backend/docs/db-review/DBV-501-skema-disiplin.md`. Kontrak di sini
dibekukan per task; bagian MAKE-503 (fondasi) di bawah. Endpoint kasus (`tugas`, `kasus*`) menyusul MAKE-504 dst.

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
- `jumlah_tugas` (badge) = untuk PIC: kasus `keadaan = berjalan` + permohonan koreksi data `diajukan`; selain PIC 0 [I, disempurnakan
  MAKE-504/MAKE-508].

### `GET referensi` (P, K)

```json
{
  "sumber": [{"kode": 1, "label": "…"}],          // 7, SK C.1.a
  "pola": [{"kode": 1, "label": "…"}, {"kode": 0, "label": "Tidak terkait Tabel 1 …"}], // 14
  "keterkaitan": [{"kode": "sangat_kuat", "label": "Sangat kuat"}],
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
