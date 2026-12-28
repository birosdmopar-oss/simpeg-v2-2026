# Modul B — Kepegawaian Core (Fase 3)

Controller REST API modul ini (`App\Controllers\Api\Kepegawaian\*`). Semua controller extends `App\Controllers\Api\ApiController`. Route Fase 3 ada di `Config/RoutesRiwayat.php` (WS-1) dan `Config/RoutesPegawai.php` (WS-2), grup `api/v1` dengan filter `jwt` di level grup; filter `role:*` per route bila role endpoint seragam, izin per jenis riwayat dicek service (lihat [Route](#route)).

Dokumentasi endpoint (method, path, payload, role akses) ditulis di sini per task — SOP Bagian 2 langkah 4.

## Kontrak API Modul B (S0-A, MAKE-002)

Bagian ini **mengikat** kedua workstream Fase 3 setelah MAKE-002 masuk `main`: WS-1 (mesin riwayat) dan WS-2 (pegawai,
lingkup, lampiran, frontend). Setelah beku, kontrak di sini hanya boleh berubah **secara aditif** dan **oleh pemiliknya**
(lihat [Kepemilikan & perubahan](#kepemilikan--perubahan)). Runbook: `docs/fase3/SPRINT0_1_backend.md`. Revisi hasil
review CR 07-10-2026 (lampiran satu request, lampiran terikat NIP, filter `jwt` grup) sudah termasuk.

> **Koreksi non-aditif 12-11-2026** (PRD F-10 §7.5, MAKE-093, izin pemilik WS-2): teks lama "path arsip legacy → 404" pada
> foto, lampiran Plt/Plh, dan berkas Konket sudah usang sejak adapter MAKE-069 (K-M3 opsi A). Path legacy (`arsip/…`) kini
> dibaca lewat `PathLegacy` dari storage v2; hanya berkas yang belum disalin yang → 404. Perilaku endpoint tidak berubah
> karena koreksi ini (test `tests/Kepegawaian/PathArsipLegacyTerbacaTest.php`).

### Aturan umum

| Aturan | Isi |
|---|---|
| Prefix | Semua path di bawah relatif `api/v1/` |
| Autentikasi | Semua endpoint butuh JWT (`Authorization: Bearer …`); tanpa token → **401** |
| Envelope | Sukses `{ "status": "success", "data": … }`; gagal `{ "status": "error", "message": "…", "errors"?: { "<field>": ["…"] } }` (ADR-001) |
| Nama field | Payload & respons **= nama kolom DDL** tabelnya (snake_case, mis. `tgl_lulus`, `id_jenjang_pendidikan`, `reason_note`). Tidak ada alias camelCase. Pengecualian eksplisit: baris lampiran memakai kunci **`NIP`** huruf besar, karena nama kolom DDL `document_attachment.NIP` memang begitu |
| Waktu | Disimpan UTC (`created_at`, `updated_at`); tanggal bisnis (`tmtsk`, `tgl_lulus`, …) `YYYY-MM-DD` apa adanya |
| Audit | Tulis riwayat dicatat `audit_logs`; approve/reject dicatat sebagai aksi **`update`** (before/after) |
| `{nip}` | NIP pegawai (PK `pegawai.nip`), segmen tunggal |
| `{jenis}` | Slug jenis riwayat dari [daftar slug beku](#daftar-slug-jenis-beku) |
| `{id}` | PK baris riwayat (`id_riwayat_*`) atau `id_attachment` — **selalu milik `{nip}`**: dicari `WHERE <pk> = {id} AND <kolom nip> = {nip}`; milik NIP lain = 404 (bukan IDOR) |

### Kode status & urutan pemeriksaan

| Kode | Arti |
|---|---|
| 200 / 201 | Sukses (201 untuk `POST` yang membuat baris) |
| 401 | Tanpa token / token tidak valid (filter `jwt` grup) |
| **403** | Role tidak berhak atas aksi itu (izin Definisi riwayat), **atau** NIP di luar lingkup pemanggil (`PegawaiScope`) |
| **404** | `{jenis}`, NIP, baris, atau lampiran tidak ada / bukan milik `{nip}`; juga path yang belum didaftarkan (envelope error, bukan 500) |
| **422** | Validasi gagal — `errors` per field (nama field = kolom DDL; berkas: `berkas` / `berkas.<id_riwayat>`) |
| 501 | Fitur belum tersedia (service masih stub S0-A, `App\Exceptions\BelumTersediaException`) |

Urutan pemeriksaan (wajib, endpoint riwayat dan lampiran):

1. `{jenis}` terdaftar (lampiran: `id_riwayat` dimiliki Definisi terdaftar) → 404.
2. Izin Definisi × role pemanggil untuk aksinya → 403.
3. `PegawaiScope` atas `{nip}` (`bolehLihat` untuk baca, `bolehUbah` untuk tulis, `bolehProses` untuk Setujui/Tolak) → 403. Bagi pemanggil ber-lingkup, NIP
   yang tidak ada dan NIP di luar lingkup dijawab **sama (403)** — keberadaan NIP tidak bocor.
4. Keberadaan data: NIP (404 bila lingkup pemanggil mencakupnya), baris `{id}` milik `{nip}` → 404.
   Izin per pegawai sasaran `RiwayatDefinisi::bolehAksiUntuk()` → 403 diperiksa di tengah langkah ini: riwayat (semua
   aksi, termasuk `lihat` untuk `GET` daftar/detail/unduh berkas kolom — mis. AK/AK SIASN role 2 dan 7 hanya pejabat JF
   tertentu, MAKE-008; descriptor tab memakainya juga) sesudah keberadaan NIP, sebelum baris `{id}`; lampiran
   `POST`/`DELETE` (CR-046, tambah/ubah/hapus) sesudah `bolehUbah` (`DELETE`: sesudah baris lampiran `{id}` dibaca),
   sebelum baris riwayat `id_entri`. `GET`/unduh lampiran tidak memanggilnya.

### Endpoint

| Method & path | Pemilik | Keterangan |
|---|---|---|
| `GET pegawai` | WS-2 | Daftar pegawai, disaring lingkup (`PegawaiScope::terapkanKeQuery`) |
| `GET pegawai/{nip}` | WS-2 | Detail pegawai + `tabs` (array [descriptor tab](#descriptor-tab-beku)) |
| `GET pegawai/{nip}/riwayat` | WS-1 | **Aditif M3 (MAKE-006).** `{ "tabs": [descriptor…] }` = descriptor tab riwayat engine untuk pemanggil atas `{nip}` — fungsi yang sama dengan `data.tabs` `GET pegawai/{nip}` (`RiwayatRegistryInterface::descriptorUntuk`). Urutan: 401 → 403 lingkup (`bolehLihat`; NIP tidak ada bagi role ber-lingkup = 403) → 404 NIP. Role tanpa izin lihat jenis apa pun → `tabs: []` |
| `GET pegawai/{nip}/riwayat/{jenis}/pratinjau` | WS-1 | **Aditif MAKE-017.** Pratinjau isian yang diisi server saat tambah (`RiwayatDefinisi::pratinjauTambah($nip, $query)`, logika bersama beforeSave); izin, lingkup, dan `bolehAksiUntuk` = aksi `tambah`; jenis tanpa hook → 404. AK: `?tgl_pak=YYYY-MM-DD` (opsional; format salah → 422 `errors.tgl_pak`) → `{nama, id_jabatan, jabatan, no_induk_jf, tmt_jab, id_pangkat, pangkat, gol_ruang, tmt_pang, mker_th_jab, mker_bl_jab, mker_th_pang, mker_bl_pang, ak_kum_kp, ak_kum_next_jen, ak_terakhir}` (masa kerja null tanpa `tgl_pak`; `ak_terakhir` = bawaan AK Lama dari `pegawai_ak` jabatan + pangkat sama) |
| `GET pegawai/{nip}/riwayat/{jenis}/{id}/berkas/{kolom}` | WS-1 | **Aditif M4 (MAKE-007).** Unduh berkas kolom (`RiwayatDefinisi::kolomBerkas()`, mis. Karpeg `file_1..5`); izin `lihat` + `bolehLihat`; baris status 10, kolom tak terdaftar/kosong → 404 |
| Kolom berkas di respons riwayat/usulan | WS-1 | **CR-256.** `GET/POST/PUT pegawai/{nip}/riwayat/{jenis}[/{id}]`, `POST …/process`, `GET usulan/{jenis}` (antrean), dan `GET usulan/{jenis}/saya` **tidak pernah mengirim path berkas**. Kolom berkas Definisi (`kolomBerkas()`) dan kolom path legacy tabel yang sama (`ManifestLampiran::KOLOM`, mis. `file_tanda_terima`, `f_arsip_2`, `f_pak_siasn`) dikirim sebagai `{ "ada": bool, "format": string\|null }` (`format` = ekstensi huruf kecil, `null` bila tidak wajar; `ada` = kolom terisi, bukan jaminan berkas tersedia di storage). Unduh tetap lewat `…/{id}/berkas/{kolom}` (hanya kolom `kolomBerkas()`). Penyaji: `PenyajiKolomBerkas` (dipakai controller; engine tetap berpath) |
| `GET/POST pegawai/{nip}/riwayat/keluarga/{id}/anak`, `PUT/DELETE …/anak/{idAnak}` | WS-1 | **Aditif M4 (MAKE-007).** Anak (`detail_anak`) milik baris keluarga (service `AnakKeluarga`): urutan pemeriksaan sama dengan engine (izin `lihat`/`ubah` keluarga → lingkup → NIP → `bolehAksiUntuk` → keluarga milik NIP, bukan 10 → anak milik keluarga, 404). Akte lahir = multipart `berkas` (kode 3; wajib saat tambah dan saat ubah bila belum ada, 422 `errors.berkas`); ubah dengan berkas = `POST` + `_method=PUT`. Satu transaksi: `jumlah_anak` dihitung ulang, UL_PEGAWAI mengembalikan keluarga ke status 0, snapshot `pegawai_keluarga` bila keluarga Disetujui; kunci baris Disetujui (UL_PEGAWAI; hapus anak juga role 3). Hapus anak = hapus keras + akte (legacy) |
| `GET usulan/{karpeg,kariskarsu}` | WS-1 | **Aditif M4 (MAKE-007).** Antrean usulan (legacy `list_ad`): role ber-izin `lihat` bukan UL_PEGAWAI (1, 4, 5), tanpa lingkup (keputusan user 12-10-2026), baris status ≠ 10 + `nama`/`unit`/`satker`; `?status=` (0/1/2) opsional; `{ can_process, items }` |
| `GET usulan/{karpeg,kariskarsu}/saya` | WS-1 | **Aditif M4 (MAKE-007).** Usulan milik pemanggil (role ber-izin `tambah`: 2, 7): `{ pegawai{nip,nama,glr_*,jenis_kelamin}, can_create, can_edit, can_delete, syarat_terpenuhi, items }`. Ajukan/ubah/hapus/proses lewat endpoint riwayat engine `{jenis}` |
| `GET pegawai/{nip}/riwayat/{jenis}` | WS-1 | Daftar baris riwayat (semua status kecuali 10 Dihapus; Definisi boleh menyaring lagi lewat `saringDaftar()`, aditif MAKE-008) |
| `GET pegawai/{nip}/riwayat/{jenis}/{id}` | WS-1 | Satu baris |
| `POST pegawai/{nip}/riwayat/{jenis}` | WS-1 | Tambah, **satu request**: `multipart/form-data` berisi field data (kolom DDL) + berkas `berkas[<id_riwayat>]` per kode lampiran; JSON boleh bila jenis tanpa lampiran wajib. Status awal **0 Menunggu** untuk UL_PEGAWAI (role 2/6/7) pada alur self-service, **1 Disetujui** untuk admin. Lampiran ber-`wajib` yang tidak dikirim → 422 `errors.berkas.<id_riwayat>` |
| `PUT pegawai/{nip}/riwayat/{jenis}/{id}` | WS-1 | Ubah. JSON; dengan berkas: `POST` multipart + field `_method=PUT` (PHP tidak mem-parse multipart pada PUT; CI4 method spoofing). Berkas menambah lampiran baris itu. Baris berstatus 1 Disetujui terkunci untuk UL_PEGAWAI (`RiwayatDefinisi::kunciBarisDisetujui()`, default ya). CR-228: baris 0 Menunggu (3 Diproses bila aktif) alur self-service/usulan terkunci untuk semua role → 422 `data_sedang_ditinjau` (UL_PEGAWAI) / `data_sedang_diajukan` (admin), `errors.status`. Isi pelengkap (lampiran, anak keluarga) baris Menunggu: pemilik BOLEH (S-2, Horii 07-12-2026) dan setiap tulisan menaikkan `updated_at` induk (≥ +1 detik) sehingga proses dengan `versi` lama → 409 `pengajuan_berubah`; admin tetap 422 |
| `DELETE pegawai/{nip}/riwayat/{jenis}/{id}` | WS-1 | Hapus lunak → status **10**; snapshot dihitung ulang bila baris itu aktif |
| `POST pegawai/{nip}/riwayat/{jenis}/{id}/process` | WS-1 | Body `{ "aksi": "setujui" \| "tolak", "reason_note": "…" }`; `reason_note` wajib saat `tolak` (422). Snapshot `pegawai_*` disinkron di sini (approval final, ADR-006) |
| `GET pegawai/{nip}/lampiran?id_riwayat=&id_entri=` | WS-2 | Daftar lampiran satu baris riwayat (izin `lihat`) |
| `POST pegawai/{nip}/lampiran` | WS-2 | Tambah/ganti lampiran pada baris yang **sudah ada**: `multipart/form-data` `berkas`, `id_riwayat`, `id_entri` (izin `tambah` atau `ubah`). [K] CR-054: ekstensi nama kiriman tidak setara dengan jenis isi (mis. PDF bernama `.xlsx`) atau nama tanpa ekstensi → 422 `errors.berkas` "Jenis isi berkas tidak sesuai dengan ekstensinya."; berlaku juga untuk semua kolom berkas lain (lampiran riwayat, foto, Konket, Karpeg/Karis, penugasan) lewat `ValidasiBerkas` |
| `GET pegawai/{nip}/lampiran/{id}/unduh` | WS-2 | Unduh berkas lampiran milik `{nip}` (izin `lihat`) |
| `DELETE pegawai/{nip}/lampiran/{id}` | WS-2 | Hapus keras lampiran milik `{nip}` + audit (izin `hapus` atau `ubah`) |

Konket dan LKH **bukan** jenis engine riwayat — endpoint sendiri milik WS-2 (didokumentasikan WS-2 di README ini saat
dibuat). `karpeg` dan `kariskarsu` dipakai halaman **usulan mandiri**, bukan tab Detail Pegawai; endpoint antrean
usulan Karpeg/Karis (WS-1, M4) ditambahkan secara aditif dengan prefix `usulan/karpeg`, `usulan/kariskarsu`
(dicadangkan).

Hak akses per role per jenis disimpan sebagai data di Definisi riwayat (`RiwayatDefinisi::izin()`), mengikuti Matriks v2
(`docs/fase3/MATRIKS_ROLE_MODUL_B.md`); lingkup unit/satker/milik sendiri ditegakkan `PegawaiScope`.

Contoh daftar riwayat:

```json
{ "status": "success",
  "data": [ { "id_riwayat_pendidikan": 12, "nip": "199001012015011001", "tgl_lulus": "2012-08-30",
              "institusi_pendidikan": "…", "status": 0, "reason_note": null } ] }
```

Contoh 422 (tambah riwayat tanpa lampiran wajib):

```json
{ "status": "error", "message": "Validasi gagal.",
  "errors": { "tgl_lulus": ["Tanggal lulus wajib diisi."], "berkas.14": ["Lampiran wajib diunggah."] } }
```

### Lampiran

- **Satu request** (keputusan reviewer CR 07-10-2026): data riwayat + berkas dikirim bersama ke `POST/PUT riwayat`
  dan disimpan dalam **satu transaksi engine** (riwayat + snapshot + lampiran, WS1.md). Endpoint `pegawai/{nip}/lampiran*`
  tetap ada untuk menambah/mengganti/menghapus lampiran pada baris yang sudah ada.
- **Per kode `jenis_rwy`**: satu Definisi memuat **daftar** `AturanLampiran` (`RiwayatDefinisi::lampiran(): list`), satu per
  kode — mis. `riwayat_pendidikan` = 14 pendidikan, 39 pencantuman gelar, 40 transkrip nilai (masing-masing 5 MB, legacy
  `L_pendidikan`); `riwayat_mutasi_jabatan` = 9 jabatan, 36 jabatan_pjft, 41 perjanjian_kerja. Satu kode hanya milik satu
  Definisi (registry menolak kode ganda). `RiwayatRegistryInterface::definisiUntukLampiran(int)` /
  `aturanLampiran(int)` memetakan kode → Definisi/aturan.
- **`wajib`** ditegakkan `RiwayatService::tambah()/ubah()`: setelah request, baris wajib punya minimal satu lampiran
  untuk setiap kode ber-`wajib`.
- **Arsip Data Umum** (MAKE-014, `Lampiran/ArsipDataUmum`): kode 38 `arsip_du` dan 37 `status_du` tanpa Definisi;
  `id_entri` = NIP di request; disimpan ikut legacy dengan `id_entri` NULL (terikat kolom `NIP`, ikut koreksi NIP) dan
  daftar = NIP + kode. Lihat/unduh = `bolehLihat`. Unggah/hapus 38: role 1,
  role 3 (`bolehUbah`), role 2/6/7 NIP sendiri — `POST` + `jenis_arsip` (KTP, Paspor, BPJS, Taspen, KARIS, KARSU, KARPEG,
  NPWP, atau `Lain-lain` + `nama_arsip_lain`) → `tag`; jpg/jpeg/png/pdf 5 MB. Unggah/hapus 37: role 1 — `nama_arsip`
  opsional (bawaan "Arsip Status") → `tag`; jpg/jpeg/png/gif/pdf/doc/docx/xls/xlsx 5 MB. Tanpa lampiran wajib.
- **Otorisasi endpoint lampiran** (ditegakkan pemanggil sebelum `AttachmentService`): `id_riwayat` → Definisi pemilik
  (tidak terdaftar → 404); izin Definisi × role: `GET`/unduh = `lihat`, `POST` = `tambah` atau `ubah`, `DELETE` = `hapus`
  atau `ubah` (403); `PegawaiScope` `bolehLihat`/`bolehUbah` (403); `id_entri` wajib baris milik `{nip}` di
  `tabel()` Definisi itu (404). Contoh: role 2 tidak bisa membaca/mengunggah lampiran `hukdis` miliknya sendiri karena
  izin `hukdis` hanya role 1, 3. `POST`/`DELETE` juga memeriksa izin per pegawai `bolehAksiUntuk()` (CR-046): salah satu
  aksi yang diizinkan role (`POST` `tambah`/`ubah`; `DELETE` `hapus`/`ubah`) harus lolos hook untuk `{nip}` (403) —
  mis. role 2 tidak bisa mengunggah/menghapus lampiran Pendidikan miliknya setelah bukan CPNS lagi.
- **Berkas**: ekstensi/MIME divalidasi dari **isi** berkas (bukan nama kiriman), batas MB dari `AturanLampiran`; nama &
  path simpan dibangkitkan server, nama asli hanya `display_name`. Error 422 berkunci `berkas` (endpoint lampiran) atau
  `berkas.<id_riwayat>` (endpoint riwayat).
- **Respons lampiran** = baris `document_attachment` apa adanya (kunci `NIP` huruf besar, `id_riwayat`, `id_entri`,
  `display_name`, `file_size`, `file_ext`, …); `path` internal tidak dikirim ke klien.
- **Rincian endpoint (MAKE-009, aditif):** `GET lampiran` mewajibkan query `id_riwayat` dan `id_entri` (422
  `errors.id_riwayat` / `errors.id_entri`); `POST` selalu **menambah** lampiran — "ganti" = unggah baru **dulu**, lalu
  hapus yang lama; lampiran terakhir kode ber-`wajib` pada satu baris tidak bisa dihapus (`DELETE` → 422
  `errors.berkas`); baris riwayat status 1 Disetujui terkunci untuk UL_PEGAWAI bila `kunciBarisDisetujui()` (`POST`/
  `DELETE` → 403), baris status 10 → 404. Urutan unduh/hapus per `{id}`: `PegawaiScope::bolehLihat({nip})` (403,
  sebelum baris dibaca — pemanggil di luar lingkup mendapat 403 untuk id yang ada maupun tidak) → role tanpa izin aksi
  itu (unduh `lihat`; hapus `hapus`/`ubah`) di Definisi berlampiran mana pun (403, juga sebelum baris dibaca) → baris
  lampiran milik `{nip}` (404) → izin Definisi pemilik `id_riwayat` baris itu (+ `bolehUbah` dan `bolehAksiUntuk()`
  untuk hapus, CR-046) (403) →
  baris riwayat `id_entri` milik `{nip}`, bukan status 10 (404; unduh hanya membaca, tanpa kunci baris Disetujui) →
  hapus: kunci baris Disetujui (403) → lampiran wajib terakhir (422). `POST`/`DELETE` mengulang pemeriksaan tulis di
  dalam transaksi (baris `pegawai` `FOR UPDATE`, lampiran & baris riwayat dibaca ulang terkunci, hitungan lampiran
  wajib diulang): hasil tetap 404/403/422 bila keadaan berubah di antaranya. [V2] endpoint lampiran tidak mengubah
  status baris riwayat (legacy mengunggah hanya lewat form edit yang mengembalikan status ke 0/1), dan kunci baris
  Disetujui untuk `DELETE` lebih ketat dari `delete_da` legacy. `DELETE` menjawab
  `{ deleted: true, soft_delete: false, item: <baris> }`; unduh = isi berkas dengan
  `Content-Type` = `file_type`, `Content-Disposition: attachment` (nama = `display_name`), `X-Content-Type-Options:
  nosniff`, `Cache-Control: private, no-store`.

### Pegawai, biodata, koreksi NIP (WS-2 M2, MAKE-010, aditif)

| Method & path | Role | Isi |
|---|---|---|
| `GET pegawai?search=&status=&id_unit=&id_satker=&id_group_jabatan=&id_sub_group_jabatan=&id_jenis_pegawai=&sort=&order=&page=&per_page=` | 1, 3, 4, 5, 8 (`Role::filter`) | `{ items, total, page, per_page }`. Default `status IN (1, 2)` (legacy `L_employee::list`), `status=1\|2` menyaring; lingkup `PegawaiScope::terapkanKeQuery` (jalur daftar CR-045, mis. admin unit 20 memuat UPT). `search` = nama/NIP/NIP lama + nama unit/satker snapshot jabatan (LIKE literal; unit/satker sejak CR-298). `id_group_jabatan` / `id_sub_group_jabatan` (CR-298) menyaring kolom snapshot `pegawai_mutasi_jabatan`; nilai bukan angka = tanpa hasil (sama seperti `id_unit`). `sort` ∈ `nama` (bawaan), `nip`, `jabatan`, `unit`, `satker`, `gol_ruang`; `per_page` ≤ 100, atau nilai khusus `per_page=semua` (CR-298) = seluruh hasil dalam satu halaman dengan batas aman 20.000 baris per halaman (`per_page` di respons = 20000; hasil lebih banyak tetap berhalaman). Filter yang sama berlaku untuk `GET pegawai/export`. Item: biodata inti `pegawai` + `ada_foto` + snapshot `pegawai_mutasi_jabatan` (`id_unit`, `unit`, `id_satker`, `satker`, `id_jabatan`, `jabatan`, `tmt_jabatan`) + `pegawai_kp` (`gol_ruang`, `pangkat`) + `ada_pengajuan_biodata` (bool, CR-243 K-1 B: `EXISTS pegawai_hist` ber-`flag_update` 1 — bukan kolom `pegawai.flag_update`). **CR-308** (R1, putusan Horii 16-12) `periode_skp=<id>` = id `bkn_periode_ekinper` dari `GET pegawai/periode-skp` (status 1; id lain → 422): item + `skp_periode_awal`, `skp_periode_akhir` (`tahun-periode_awal/akhir` periode itu), `skp_hasil_kerja`, `skp_perilaku_kerja`, `skp_hasil_akhir` (`ucwords`) dari satu baris `riwayat_skp_periodik` per NIP berstatus 1 (final; `L_skp.php:779`) — tidak ada → null. Ekspor menerima kolom `skp_*` (label legacy `L_employee.php:6251`) |
| `GET pegawai/periode-skp` | 1, 3, 4, 5, 8 (`Role::filter`) | **CR-308 R1.** Pilihan Periode SKP Periodik seperti dropdown legacy (`L_employee.php:6299`): `[{ id, label }]` dari `bkn_periode_ekinper` status 1, tahun ≥ 2024, semua jenis periode, urut tahun · bulan · jenis periode |
| `GET pegawai/{nip}` | UL_ALL + `bolehLihat` | Kolom `pegawai` (tanpa `foto`/`siasn_flag`/`siasn_lu`/`deleted_at`) + `ada_foto`, `email` (akun), `jabatan_aktif` (pmj), `pangkat_aktif` (`pegawai_kp`), `pengajuan` (pengajuan biodata terakhir bila `flag_update` 1/2: `id_pegawai_hist`, `flag_update`, `reason_note`, `created_at`, `updated_at`, `notif_date`; selain itu `null`), `aksi` `{ ubah_biodata, ubah_langsung, koreksi_nip, lihat_riwayat_perubahan }` (CR-243: role 1/3 + `bolehLihat`), `tabs` (= `descriptorUntuk`, fungsi yang sama dengan `GET pegawai/{nip}/riwayat`). Urutan 401 → 403 lingkup (NIP tidak ada bagi role ber-lingkup = 403) → 404 |
| `PUT pegawai/{nip}/biodata` | 1, 2, 3, 6, 7 + `bolehUbah` | B-03 dua jalur. JSON kolom DDL `pegawai` + `email` + `jenis_kerabat_lain`; dengan foto: `POST` multipart + `_method=PUT`, berkas `foto` (jpg/jpeg/png, 5 MB). Patch: kolom yang tidak dikirim memakai nilai sekarang, kewajiban legacy diperiksa atas nilai akhir. Isian tanpa hak role yang nilainya berbeda → 422 `errors.<kolom>` (nama/gelar/tgl lahir/jenis status/TMT status hanya role 1; jenis pegawai role 1/3; `status`, `nip`, `flag_update` tidak pernah). Respons `{ jalur: 'langsung'\|'pengajuan', pegawai, pengajuan }` |
| `GET pegawai/{nip}/foto` | UL_ALL + `bolehLihat` | Foto profil terkini (`Content-Type` dari isi, `inline`, `nosniff`, `Cache-Control: private, no-store` persis, CR-151); tanpa foto → 404; path legacy dibaca lewat PathLegacy (MAKE-069); berkas belum disalin → 404 |
| `POST pegawai` | 1 (`Role::filter`) | B-05 (MAKE-011) tambah: multipart isian Super Admin + `nip` + `email` + berkas `foto` (wajib) → 201 `{ pegawai, akun: { id_pengguna, username, user_level, created, initial_password, email_skipped } }`, `Cache-Control: no-store`; status awal selalu 1. Satu transaksi: pegawai (status 1) → `pegawai_foto` → akun A-09 dengan password awal = NIP [K] (`AccountProvisioner::provisionDenganPasswordNip`), (CR-405: pegawai PTT tanpa akun, `created` false) `must_change_password` = 1 (MAKE-020 [V2]: wajib ganti saat login pertama, README Auth). 422 `errors.nip` (format/terdaftar/username akun lain), kolom biodata, `foto` |
| `DELETE pegawai/{nip}` | 1 (`Role::filter`) | B-05 (MAKE-011) hapus FISIK ikut legacy (keputusan user 13-10-2026) → `{ deleted: true, soft_delete: false, item }`. Masih ada data turunan (FK RESTRICT ke `pegawai.nip`) → 422 `errors.nip`; akun ber-NIP dilepas (`nip` NULL, nonaktif, sesi dicabut); 404 NIP |
| `GET biodata/pengajuan?search=&page=&per_page=` | 1, 3 (`Role::filter`) | B-04 (MAKE-011) antrean pengajuan menunggu (`flag_update` 1), lingkup jalur PROSES (`PegawaiScopeProsesInterface`: unit 20 tanpa UPT, unit 21 + satker BPO); item `id_pegawai_hist`, `nip`, `nama`, `glr_*`, `unit`, `satker`, `jabatan`, `tgl_permohonan` |
| `GET biodata/pengajuan/{id}` | pemroses (1/3 + `bolehProses`) atau pemilik (UL_PEGAWAI NIP sendiri) | `{ pengajuan, pegawai, perubahan: [{ kolom, lama, baru }], can_process }` (path foto tidak dikirim; `perubahan.foto` = ada/tidak; CR-228: `pengajuan.ada_foto` hanya bila kelompok `foto` diajukan atau `kolom_diajukan` NULL) |
| `GET biodata/pengajuan/{id}/foto` | sama dengan detail | Foto pada pengajuan; tanpa foto/berkas, atau pengajuan tanpa kelompok `foto` (CR-228) → 404 |
| `POST biodata/pengajuan/{id}/process` | 1, 3 (`Role::filter`) | `{ aksi: 'setujui'\|'tolak', reason_note, versi? }`. Urutan 403 role → 404 → 403 lingkup proses → 422 (`aksi`, `reason_note` wajib saat tolak) → 409 (`pengajuan_sudah_diproses`, `pengajuan_berubah`; CR-228 D-5, sebelumnya 422). Setujui: hanya kolom kelompok `kolom_diajukan` disalin ke `pegawai` (NULL = semua), email akun/galeri foto hanya bila kelompoknya diajukan, `flag_update` pegawai 3 (tetap 1 bila masih ada pengajuan aktif lain); tolak: `flag_update` 2, `pegawai` tidak berubah |
| `POST pegawai/{nip}/koreksi-nip` | 1 (`Role::filter`) | B-06 `{ nip_baru }` → `{ nip_lama, nip_baru, tabel: { "tabel.kolom": n }, dilewati: [...], sesi_dicabut }`; akun pegawai: username & password = NIP baru, `must_change_password` = 1 (MAKE-020 [V2]). 422 `errors.nip_baru` (kosong/format/sama/sudah dipakai pegawai atau akun lain; bentrok kunci unik di tabel anak — baris anak yang sudah memakai NIP baru, mis. PK `faq_rate`, `uq_petugas_layanan_jenis_nip` — dengan pesan menyebut `tabel.kolom`, seluruh koreksi di-rollback, CR-171), 404 NIP lama |
| `GET pegawai/{nip}/riwayat-perubahan?page=&per_page=` | 1, 3 (`Role::filter`) + `bolehLihat` | **CR-243.** Riwayat Perubahan biodata dari `audit_logs` (`entity='pegawai'`, event `update`, `id_log DESC`, rantai NIP lama hasil koreksi). `{ items: [{ id, waktu (UTC), sumber: langsung\|approval\|lain\|koreksi_nip, id_pengajuan, pelaku: { nama, peran }, perubahan: [{ kolom, label, lama, baru, disamarkan }] }], total, page, per_page (≤ 100), terpotong }`. Selisih per kelompok `KelompokBiodata` dihitung saat baca (hanya kolom di kedua sisi); kelas `RiwayatPerubahanBiodata::KELAS`: `tampil` / `samar` (No. HP, No. Telp Kerabat) / `hanya_tanda` (NIK, NPWP, BPJS, Taspen, Foto; kelompok tak terdaftar = `hanya_tanda`). Baris tanpa selisih dibuang sebelum paginasi; paling banyak 1.000 baris audit (`terpotong`). Tidak pernah mengirim `before_json`/`after_json`, NIP/id pelaku, IP. 403 role lain/di luar lingkup, 404 NIP. **Penanda tulis (tanpa skema):** audit `pegawai` membawa kunci non-kolom `jalur_biodata` (`langsung` dari edit Super Admin `BiodataService::ubah`; `approval` + `id_pegawai_hist` dari `ApprovalBiodata`) — baris tanpa penanda = `lain`. Rantai NIP lama hanya membaca baris sebelum koreksi NIP (NIP lama bisa dipakai ulang). `pelaku.peran` = peran akun saat ini; akun yang sudah tidak ada = "Sistem". Masker saat tulis: `PegawaiModel`/`PegawaiHistModel` `auditMaskedFields` (nik, npwp, bpjs_kes, bpjs_ket, no_taspen) + `_dimasker_berubah` (nama kolom saja; juga di model lain yang punya `auditMaskedFields`) |

Jalur biodata: role 1 → `pegawai` langsung (`flag_update` 0 bila tidak ada pengajuan aktif, email akun disinkron);
role 2/3/6/7 → `pegawai.flag_update` 1 + satu baris `pegawai_hist` BARU per pengajuan (`kolom_diajukan`, CR-228/DBV-037).
CR-228: field yang sedang diajukan → 422 `field_sedang_ditinjau` (pengaju) / `field_sedang_diajukan` (role 1; legacy
`L_employee.php:410-418` menolak pengajuan aktif tanpa alasan — tidak lagi), `errors.<kelompok>`; tanpa perubahan →
422 `tanpa_perubahan`. `POST biodata/pengajuan/{id}/process` menerima `versi` opsional (= `versi`/`updated_at` yang
dilihat): berbeda → 409 `pengajuan_berubah`; sudah diproses → 409 `pengajuan_sudah_diproses`. Approval pengajuan = B-04 (MAKE-011, endpoint
`biodata/pengajuan*`). Super Admin juga mengubah `status` pegawai 1/2 di biodata (ikut form legacy); 1 → 2
menonaktifkan akun user_level 2 (PNS) dan mencabut sesinya [K] trigger `pegawai_afUpd`; 2 → 1 tidak mengaktifkan ulang.
`GET pegawai/{nip}` → `aksi.proses_biodata` (MAKE-011) = ada pengajuan menunggu yang boleh diproses pemanggil.

### B-20 penutup: pencarian lanjutan, ekspor, DRH, Arsip Kepegawaian, tab LKH (WS-2 M6, MAKE-014, aditif)

| Method & path | Role | Isi |
|---|---|---|
| `GET pegawai/export?format=csv\|xlsx&kolom=&<filter daftar>` | 1, 3, 4, 5, 8 (`Role::filter`) | Ekspor daftar dengan filter & lingkup sama dengan `GET pegawai` (legacy DataTables sisi klien; keputusan user Q-M6-2). `kolom` = kunci kolom Daftar Pegawai FE dipisah koma (`nip_lama`, `jabatan`, `satker`, `unit`, `gol_ruang`, `pangkat`, `jenis_pegawai`, `jenis_status`, `tmt_status`, `jenis_kelamin`, `agama`; Nama + NIP selalu paling kiri). CSV UTF-8 BOM / XLSX (sel teks, NIP tidak berubah angka); nilai diawali `= + - @` TAB CR diberi apostrof (cegah formula injection). CSV tidak punya tipe sel: kolom NIP & NIP Lama ditulis `="<nilai>"` (rumus teks Excel; hanya untuk nilai berkarakter `[0-9A-Za-z./ -]`, tanpa kutip → tidak bisa menyisipkan rumus lain; nilai lain tetap apostrof) agar Excel tidak mengubahnya menjadi angka ilmiah/membuang nol depan (CR-050 QA A-F1); XLSX tetap sel teks murni. Maks 20.000 baris (lebih → 422 `kolom`); `format`/`kolom` tidak dikenal → 422 |
| `GET pegawai/pencarian/katalog` | 1, 3, 4, 5 | `{ jenis: [{ key, label, jenis_data: ['last'?, 'rwy'], atribut: [{ field, label, pilihan, hanya_rwy }] }], operator }` — whitelist port `L_employee::advsearch` (`$const_rwy`/`$const_attr`/`$const_dm`/`$const_opr`); `pilihan` = entity master options atau daftar tetap |
| `POST pegawai/pencarian` | 1, 3, 4, 5 | `{ kriteria: [{ jenis_rwy, jenis_data: last\|rwy, atribut, operator, nilai, hubung: AND\|OR }], page, per_page, sort, order }` (1–10 kriteria; IN/NOT IN dipisah koma ≤ 50) → bentuk sama dengan `GET pegawai`. Pegawai status 1 saja (legacy); kriteria riwayat = `EXISTS` baris status 1 (snapshot `pegawai_*` tanpa kolom status); [V2] role 3 dibatasi lingkup jalur daftar (legacy tidak). Atribut/operator/jenis di luar whitelist → 422 `kriteria.<i>.<kunci>` |
| `POST pegawai/pencarian/export` | 1, 3, 4, 5 | `{ format, kolom, kriteria }` → berkas seperti `GET pegawai/export` dari hasil pencarian lanjutan |
| `GET pegawai/{nip}/drh?inline=1` | UL_ALL: 2/6/7 NIP sendiri; 1/3/4/5/8 `bolehLihat` | Cetak DRH PDF (TCPDF) bagian A–L legacy `print_drh` (riwayat status 1); `attachment` `drh_<nip>_<Ymd>.pdf`. [V2] PDF saja (legacy juga HTML/DOCX + `drh_generator` ZIP role 1 — tidak dibuat). 403 di luar hak, 404 NIP |
| `GET pegawai/{nip}/data-umum?inline=1` | sama dengan DRH (UL_ALL: 2/6/7 NIP sendiri; 1/3/4/5/8 `bolehLihat`) | **CR-299.** Cetak Data Umum PDF (TCPDF), port legacy `print_du`: judul "DATA UMUM", foto (bila berkas tersedia), lalu 10 baris berurutan NAMA, NIP, PANGKAT, UNIT KERJA ES.I, UNIT KERJA ES.II, PENDIDIKAN, AGAMA, ALAMAT, TELPON, JABATAN (dari `pegawai` + snapshot `pegawai_kp` / `pegawai_mutasi_jabatan` / `pegawai_pendidikan` / `pegawai_alamat`); kop dan kaki sama dengan DRH; `attachment` `du_<nip>_<Ymd>.pdf`. [V2] PDF saja (legacy juga HTML/DOCX). 403 di luar hak, 404 NIP tidak ada |
| `GET lkh/rekap?bulan=YYYY-MM` | 1, 2, 3, 6, 7 (siapa pun yang punya bawahan) | Rekap LKH bawahan langsung per bulan: `{ bulan, ds, de, items: [{ nip, nama, jabatan, satker, menunggu, disetujui, ditolak, revisi, total }] }`; bawahan = legacy `list_rekap` (atasan terdekat per sub group / jabatan koordinasi) [V2] + pegawai ber-LKH dengan `nip_atasan` pemanggil pada bulan itu. Bulan salah/masa depan → 422 `bulan` |
| `GET lkh/rekap/{nip}?bulan=` | sama | `{ bulan, pegawai, items: [LKH bulan itu, semua status kecuali dihapus] }`; bukan bawahan → 403 |

`GET pegawai/{nip}` → `tabs` = descriptor engine **diikuti** descriptor non-engine `lkh` (`LkhServiceInterface::descriptorTab`:
pemilik, role 1, role 3 dalam lingkup; role 4/5/8 tidak). **Arsip Kepegawaian** = endpoint lampiran dengan `id_riwayat`
38 (`arsip_du`) atau 37 (`status_du`) dan `id_entri` = NIP (bagian Lampiran). [K] data sensitif detail (NIK, NPWP, BPJS,
TASPEN, HP, kerabat) tampil penuh untuk 4/5/8 (legacy tanpa penyamaran; keputusan user Q3).

### Jabatan, Plt/Plh, struktur organisasi (WS-2 M4, MAKE-012, aditif)

Riwayat jabatan B-07 = jenis engine `jabatan` (`Riwayat/Definisi/Jabatan.php`) lewat endpoint riwayat engine yang sudah
ada (`pegawai/{nip}/riwayat/jabatan…`); tidak ada endpoint khusus. Sub rumpun (MAKE-013): isian mentah
`id_subrumpun_jabatan` (JSON array, multipart `id_subrumpun_jabatan[]`, atau `''`) → respons `subrumpun_jabatan` (nama
dipisah `***`); 422 `id_subrumpun_jabatan` bila kosong (jenis 1/3), tidak valid, bukan milik rumpun, atau kembar. Endpoint
baru:

| Method & path | Role | Isi |
|---|---|---|
| `GET struktur-organisasi?id_unit_satker=&bulan=` | semua pengguna login (jwt) | B-19 ikut templat legacy so_012025 (keputusan user 13-10-2026): `{ periode, tanggal, id_unit_satker, kementerian, pilihan, judul, format, data }`. `id_unit_satker` '0' (bawaan, kementerian) / `<id_unit>` / `sat_<id_satker>` (hanya pilihan legacy; selain itu 422 `errors.id_unit_satker`). `format` ∈ `kementerian`, `sesmen`, `deputi`, `inspektorat_unit`, `inspektorat`, `pusat`, `bpo`, `upt`; `data` = dataset legacy (kotak `{ id_jabatan, jabatan, pejabat, is_plt, jenis, satker? }`). `pilihan` = `[{ value, label, level, disabled }]`. Pejabat pada `tanggal` (bulan berjalan: hari ini; bulan lalu: akhir bulan; `bulan` YYYY-MM sejak 2025-01 (keputusan user 13-10-2026; bulan sebelum 2025 menunggu port templat legacy), di luar itu 422 `errors.bulan`; `bulan_tersedia` = daftar pilihan): definitif dari riwayat jabatan, lalu Plt, lalu Plh. [V2] CR-397: bagan `sesmen` juga memuat Pusat langsung di bawah Sekretaris Kementerian (Pusat Data dan Sistem Informasi) beserta bawahannya; legacy hanya "Kepala Biro" |
| `GET struktur-organisasi/pdf?id_unit_satker=&bulan=&inline=1` | semua pengguna login | MAKE-013: PDF (TCPDF) tabel hierarki jabatan–pejabat sesuai format bagan ([V2], ADR-033 tanpa wkhtmltopdf); `application/pdf`, `attachment` (atau `inline`), `no-store` |
| `GET penugasan/{plt\|plh}?search=&status=&page=&per_page=` | 1, 3 (lingkup satker akun, atau unit bila tanpa satker), 4, 5 | `{ items, meta: { page, per_page, total }, can_create }`. Item = kolom `pegawai_plt\|plh` (tanpa path `lampiran`) + `id`, `nip`, `nama_lengkap`, `jabatan`, `jabatan_koord`, `unit`, `satker`, `ada_lampiran` |
| `GET penugasan/{plt\|plh}/{id}` | sama | satu item; 404 di luar lingkup |
| `POST penugasan/{plt\|plh}` | 1 | Tambah tanpa approval (JSON, atau multipart dengan berkas `lampiran` opsional 5 MB jpg/jpeg/png/gif/pdf/xls/xlsx/doc/docx) → 201. Isian legacy `validate_param_off_plt`: `status` 1/2, `jenis_jabatan` 1 (group, sub group, jabatan) atau 2 (`jenis_jabatan_koord` 1/2 + `id_jabatan_koord` yang jenisnya sama), `tgl_mulai` ≤ `tgl_akhir`, `id_unit`, `id_satker`, `id_group_jabatan_<jenis>`, `id_sub_group_jabatan_<jenis>`, `id_unit_<jenis>`, `id_satker_<jenis>`, `nip_<jenis>` (pegawai ada), `keterangan` ≤ 255; 422 per kolom |
| `PUT penugasan/{plt\|plh}/{id}` | 1 | Ubah (isian lengkap; dengan berkas: `POST` multipart + `_method=PUT`). Berkas lama diganti sesudah commit |
| `DELETE penugasan/{plt\|plh}/{id}` | 1 | Hapus PERMANEN ikut legacy (keputusan user 13-10-2026) → `{ deleted: true, soft_delete: false, id }`; audit_logs mencatat "before", berkas lampiran dibuang sesudah commit |
| `GET penugasan/{plt\|plh}/{id}/lampiran` | 1, 3, 4, 5 | Unduh (`attachment`, `nosniff`, `no-store`); tanpa berkas → 404; path legacy dibaca lewat PathLegacy (MAKE-069); berkas belum disalin → 404 |

### Konket, LKH, PDF (WS-2 M5, MAKE-013, aditif)

| Method & path | Role | Isi |
|---|---|---|
| `GET konket?ds=&de=&status=&search=&page=&per_page=` | 1, 2, 3, 4, 5, 6, 7 | B-13. Pegawai: pengajuan sendiri (`mode: pegawai`, urut tanggal mulai turun). [K] Role 4/5: antrean semua pegawai, lihat saja (`can_create: false`, `aksi` semua false). Role 1/3: antrean `list_ad` rentang `ds`–`de` (bawaan bulan berjalan), pegawai aktif, lingkup PegawaiScope (`mode: admin`, `rentang`). Item = kolom `absen_ijin` (tanpa path berkas) + `nama_lengkap`, `unit`, `satker`, `ada_berkas`, `aksi {ubah, hapus, proses}`; `status` W/V/X |
| `GET konket/opsi` | 1, 2, 3, 4, 5, 6, 7 | `{ mode, can_create, tanggal_minimal, hari_ini, kategori_dinas: 8, kategori_sakit: 10, jenis: [{ kategori, jenis_konket, affect_tukin }] }` (jenis per role: pegawai & role 3 tanpa id 2/4/5/6, role 1 tanpa 4/5 — [K] kunci `id_jenis_konket` seperti legacy `L_konket.php`, daftar di `Config\Konket` dan bisa di-override `.env`; dipilih PK, bukan `old_id`/nama, karena impor master mempertahankan PK sedangkan `old_id` produksi bisa NULL/ganda dan nama bisa diganti admin; arti id diverifikasi saat cutover, runbook DBV-011 2.4 #3; CR-050 QA B-F4) |
| `GET konket/{id}` | pemilik / role 1 / role 3 lingkup / role 4, 5 | + `peserta` (dinas gabungan), `aksi`; tidak terlihat → 404 |
| `POST konket` | 1, 2, 3, 6, 7 | Multipart `date_start`, `date_end`, `kategori`, `alasan`, `jenis_dinas` (kategori 8), `peserta[]` (gabungan), `affect_tukin` (role 1/3; tidak dikirim → [V2] nilai awal = `jenis_konket.affect_tukin` jenis terpilih, CR-050 QA B-F1, dok G-06 K5a; legacy selalu 1), `nip` (role 1/3), berkas `file_bukti` (wajib, 5 MB) → 201, status W. 422 per kolom (tanggal minimal, irisan, sakit, peserta; role 3: peserta di luar lingkup) |
| `PUT konket/{id}` | pemilik (status W) / role 1 / role 3 lingkup | Ubah (multipart `_method=PUT`); pegawai → kembali W; baris peserta → 422 `id_parent`. `affect_tukin` [V2] (CR-051): jenis (`kategori`) diganti → nilai master jenis baru, kecuali admin 1/3 mengirim `affect_tukin` (menimpa); jenis tetap → nilai tersimpan dipertahankan |
| `DELETE konket/{id}` | pemilik / role 1 / role 3 lingkup | Status 10 ([V2], keputusan user); dinas gabungan bersama pesertanya → `{ deleted, id, ids }` |
| `POST konket/{id}/process` | 1, 3 (lingkup proses) | `{ aksi: setujui\|tolak, reason_note }` → V/X (peserta ikut); alasan wajib saat tolak; hanya W |
| `GET konket/{id}/berkas` | yang boleh melihat | Unduh berkas bukti; path legacy dibaca lewat PathLegacy (MAKE-069); berkas belum disalin → 404 |
| `GET lkh?nip=&page=&per_page=` | 1, 2, 3, 6, 7 | B-12b LKH milik sendiri (role 1/3: `nip` lain dalam lingkup). Status 2/10 tidak ditampilkan; urut Revisi → Menunggu → Disetujui. Item: `id`, `nip`, `nama`, `tgl_laporan`, `nip_atasan`, `nama_atasan`, `status`, `catatan`, `jumlah`, `aksi {ubah, hapus, proses}` |
| `GET lkh/opsi?nip=` | 1, 2, 3, 6, 7 | `{ nip, tanggal_minimal, tanggal_maksimal, atasan: { nip, nama } \| null, punya_jabatan }` |
| `GET lkh/verifikasi?status=&ds=&de=&search=` | siapa pun (1, 2, 3, 6, 7) yang menjadi atasan langsung | Antrean `nip_atasan` = NIP pemanggil; bawaan status 0 |
| `POST lkh` | 1, 2, 3, 6, 7 | `{ nip?, nip_atasan? (hanya role 1: timpa atasan otomatis, NIP pegawai aktif), tgl_laporan, kegiatan: [{ kegiatan, output, jumlah_diselesaikan, jam_mulai, jam_selesai }] }` → 201, status 0; atasan, nama, unit/satker diisi server; 422 `tgl_laporan`, `kegiatan`, `kegiatan.<i>`, `nip_atasan`, `nip` |
| `GET/PUT/DELETE lkh/{id}` | pemilik / atasan (lihat) / role 1 / role 3 lingkup | Detail + `kegiatan`; ubah (selain role 1 → status 0; nama/unit/satker ditulis ulang; role 1 boleh `nip_atasan`); hapus status 10; kunci tukin 422 `tgl_laporan`; pegawai tidak bisa mengubah/menghapus Disetujui (403); hapus Disetujui hanya role 1 (role 3 → 403); `aksi` = penegakan server |
| `POST lkh/{id}/process` | atasan langsung | `{ aksi: setujui\|tolak\|revisi, catatan }` → 1/2/3; catatan wajib saat tolak/revisi; hanya status 0; bukan atasan → 404 |
| `GET lkh/{id}/pdf` | yang boleh melihat | PDF LKH Disetujui (TCPDF, QR kode LKH); selain Disetujui → 422 `status` |
| `GET usulan/{karpeg\|kariskarsu}/{id}/tanda-terima` | hak `detail` engine | PDF tanda terima usulan Disetujui (aditif di RoutesRiwayat/UsulanController WS-1); selain Disetujui → 422 `status` |

**Parameter daftar (CR-184, pola ISSUE-019 / CR-174).** `GET konket`, `GET penugasan/{plt|plh}`, dan `GET lkh/verifikasi` membaca `page`, `per_page`, `search`, `status` lewat `ListQuery` (ADR-001); `GET lkh` (daftar) hanya membaca `page` dan `per_page` lewat `ListQuery` (`search`/`status` diabaikan, seperti sebelumnya). Nilai berbentuk array (`?search[]=a`, `?status[]=1`) → 422 `errors.<key>` (dulu 500); begitu pula `?page[]=` / `?per_page[]=` (dulu 200 diam-diam); `page` harus angka bulat 1..1000000, selain itu 422 `errors.page` — termasuk `?page=99999999999999999999` (dulu 500) dan **perubahan disengaja** `?page=0` / `?page=abc` (dulu diam-diam halaman 1; FE selalu mengirim page numerik). `per_page` tetap dijepit 1..100 (tidak ditolak); `per_page` kosong/hanya spasi kini memakai bawaan 20 (dulu 1). Semua nilai dipangkas spasi (mis. `status= 1` kini dibaca `1`, dulu = semua). Bentuk respons, lingkup role, urutan, dan total tidak berubah. Pencarian Konket (mode admin) dan Plt/Plh kini teks biasa lewat `ListQuery::likeLiteral` (`%`, `_`, `!` bukan wildcard; LKH verifikasi sudah sejak CR-174). Status yang tidak dikenali (Konket selain W/V/X, Plt/Plh selain 1/2, LKH verifikasi di luar 0..3) tetap berarti semua, tanpa 422. LKH verifikasi: `status` **tidak dikirim** = Menunggu (0), `status=` kosong = semua — dibedakan dari keberadaan key, bukan dari isinya.

PDF memakai `App\Libraries\Pdf\Pdf::renderer()` (antarmuka `PdfRendererInterface`, ADR-033) dan `Pdf::respon()`.

### Angka kredit JF (WS-1, MAKE-021, aditif)

Keputusan user 16-10-2026 (ISSUE-041). Service: `Libraries/Kepegawaian/AngkaKredit` (README Libraries Kepegawaian).

| Method & path | Role | Isi |
|---|---|---|
| `GET pegawai/{nip}/ak/target-kp` | sama dengan melihat riwayat `ak` (izin lihat Definisi `ak`, lingkup PegawaiScope, role 2/7 hanya JF tertentu) | Target AK kenaikan pangkat PermenPAN-RB 1/2023 (port `getAKAccu` legacy): `{ nip, nama, jabatan, satker, pangkat, gol_ruang, jenjang, current_ak, ak_for_kp, ak_kurang, ak_maxed }`. Urutan cek: izin role → 403, lingkup → 403, NIP tidak ada → 404, `bolehAksiUntuk` → 403 |
| `GET ak-jf` | 1 | Daftar master `dm_ak_jf` + nama jabatan, group/sub group, jenjang JF, pangkat/gol. ruang |
| `GET ak-jf/opsi` | 1 | `{ group_jabatan (2/3), sub_group_jabatan, jenjang_jf, pangkat (aktif, cpns = 2) }` |
| `GET ak-jf/jabatan?id_group_jabatan=&id_sub_group_jabatan=&id_jenjang_jf=` | 1 | Jabatan aktif; ketiga parameter wajib bilangan positif (group 2/3) → 422 |
| `POST ak-jf` | 1 | `{ id_jabatan, id_pangkat, ak }` → 201; 422 per kolom (kembar → `id_pangkat`, pesan legacy) |
| `PUT ak-jf/{id_jabatan}/{id_pangkat}` | 1 | `{ ak }` saja; 404 bila pasangan tidak ada |

Tanpa `DELETE` [K]. Route di `Config/RoutesRiwayat.php` (grup `ak-jf` dengan filter `Role::filter(Role::SUPER_ADMIN)`).

### Arsip F-10 (WS-2, MAKE-090 + MAKE-092, aditif)

Acuan: `docs/fase7/PRD_Fase7_F10_Arsip-Digital.md` (v1.3) §5, §7.2, §8.1–§8.2, §12.1. Service:
`Libraries/Kepegawaian/Arsip` (`ArsipService`, `OtorisasiArsip`, `PenyajiUrlBerkas`, `RingkasanRiwayat`, `HeaderBerkas`,
`AksiArsip`); konfigurasi `Config\Arsip`. Tahap 1 (MAKE-090) = lihat + buka; Tahap 2 (MAKE-092) = Edit, Hubungkan, Hapus,
ekspor, `opsi-hubungkan`, filter `belum_terhubung` (PRD §6, rincian di bawah tabel).

| Method & path | Role (route) | Isi |
|---|---|---|
| `GET pegawai/{nip}/arsip` | 1–7 | `{ pegawai: { nip, nama, glr_depan, glr_belakang }, folder: [ { id_jenis_rwy, kode, label, urutan, jumlah, jumlah_hilang, jumlah_tak_dapat_dibuka } ], total, total_hilang, total_tak_dapat_dibuka, penyajian_berkas_legacy, aksi: { tulis, jenis_hubungkan: [ { id_jenis_rwy, label } ] } }` |
| `GET pegawai/{nip}/arsip/berkas?id_jenis_rwy=&belum_terhubung=&q=&sort=&order=&page=&per_page=` | 1–7 | `{ items: [ … ], total, page, per_page }` (lihat kolom di bawah) |
| `GET pegawai/{nip}/arsip/berkas/{id}/buka` | 1–7 | Isi berkas PRIVAT (unggahan v2; berkas legacy hanya saat `arsip.penyajianBerkasLegacy = privat`) |
| `GET pegawai/{nip}/arsip/ekspor?format=xlsx\|csv&<filter daftar>` | 1–7 | Berkas ekspor (T2) |
| `GET pegawai/{nip}/arsip/opsi-hubungkan?id_riwayat=` | 1, 2, 3, 6, 7 | `{ id_riwayat, butuh_data, items: [ { id_entri, ringkasan_riwayat } ] }` (T2) |
| `PATCH pegawai/{nip}/arsip/berkas/{id}` | 1, 2, 3, 6, 7 | `{ tag }` → item daftar (T2, Ubah Nama) |
| `POST pegawai/{nip}/arsip/berkas/{id}/hubungkan` | 1, 2, 3, 6, 7 | `{ id_riwayat, id_entri? }` → item daftar (T2) |
| `DELETE pegawai/{nip}/arsip/berkas/{id}` | 1, 2, 3, 6, 7 | `{ deleted: true, soft_delete: false, item: { id_attachment } }` (T2, kode 0 saja) |

- **Lingkup** = `PegawaiScope::bolehLihat` (jalur detail): 1/4/5 semua, 3 lingkup detail, 2/6/7 NIP sendiri. **Tanpa**
  izin Definisi per kode (F10-30): semua baris `document_attachment` milik NIP tampil, termasuk kode 0, 37, 38, 42–50,
  `id_riwayat` NULL, dan baris menggantung (riwayat status 10 / pengajuan / `id_entri` tidak ada, F10-16).
- **Urutan galat**: 401 → 403 role (route) → 403 lingkup (NIP tak ada bagi role ber-lingkup = 403) → 404 NIP → 404 baris
  → 422 (`id_jenis_rwy` bukan angka/`tanpa_jenis`, `sort` ∉ `id|nama|jenis|created_at`, `order` ∉ `asc|desc`, `page`)
  → `berkas`/`ekspor`: 404 "Folder tidak ditemukan." dengan `code: "folder_tidak_ditemukan"` bila `id_jenis_rwy` berupa angka yang tidak ada di master `jenis_rwy`
  (CR-127, T-01; `0` "Belum Terhubung" ada di master; `''` = semua dan `tanpa_jenis` tidak dicek), tanpa baris audit
  `arsip_lihat`. Folder (`GET pegawai/{nip}/arsip`) tidak berubah.
  `buka`: … → 404 baris (milik NIP lain juga 404) → 404 bukan akses privat / tak cocok regex / berkas hilang → 429
  throttle → baca → audit → 200.
- **Folder**: satu entri per `id_riwayat` yang punya ≥ 1 baris, urut `jenis_rwy.order`; `belum_terhubung` (kode 0) lalu
  `tanpa_jenis` (`id_jenis_rwy` null, `urutan` null) paling bawah. `jumlah_hilang` = cocok regex tetapi tidak ada di disk;
  `jumlah_tak_dapat_dibuka` = path tidak sah / tidak cocok regex. `ada()` diperiksa untuk semua baris tiap permintaan.
- **Item daftar** (kolom TERTUTUP; `path`, `url`, `basename`, `document_id`, `NIP`, `filename` tidak pernah dikirim):
  `id_attachment, nama_arsip, tag, display_name, id_riwayat, jenis_riwayat, id_entri, ringkasan_riwayat, file_type,
  created_at, berkas_ada, status_berkas (ada|hilang|tak_dapat_dibuka), akses_berkas (publik|privat|null), url_berkas,
  jenis_buka (pratinjau|unduh|null), aksi { edit, hubungkan, hapus }` (dihitung server, Tahap 2 di bawah).
  - `nama_arsip` = `tag` → `display_name` → `filename`; baris berkunci v2 tanpa `tag`/`display_name` → "Berkas <id>".
  - `url_berkas`: `publik` = `{arsip.dasarUrlBerkas}/<path ternormalisasi, tiap segmen rawurlencode>` (memuat path legacy,
    deviasi sadar F10-18 (a)); `privat` = `pegawai/<nip>/arsip/berkas/<id>/buka` (path API relatif TANPA slash awal,
    digabung klien dengan baseURL API; tanpa path/kunci); `null` bila hilang / tak dapat dibuka.
  - Nullability: `akses_berkas`, `url_berkas`, dan `jenis_buka` bernilai `null` bersamaan, tepat bila `url_berkas` null
    (`status_berkas` ≠ `ada`). Berkas yang ada tetapi tanpa ekstensi (atau ekstensi non-pratinjau) → `jenis_buka: "unduh"`.
  - Regex (`Config\Arsip`, atas `PathLegacy::normalisasi()`): kunci v2 `^[0-9]{4}/[0-9]{2}/[0-9a-f]{32}\.[a-z0-9]{1,10}$`
    (selalu privat); legacy `^arsip/(?:[^/.][^/]*/)*[^/.][^/]*$` dan `^assets/upload/(?:[^/.][^/]*/)*[^/.][^/]*$` (publik,
    atau privat saat saklar `privat`). `jenis_buka` dari ekstensi path (pdf/jpg/jpeg/png/gif = pratinjau), bukan `file_ext`.
  - `ringkasan_riwayat` = bentuk `previewRwy` legacy untuk kode 1, 3, 5, 7, 9, 36, 10, 11, 13, 14, 20, 22, 23, 32 (satu
    query per tabel per halaman); lainnya, dan baris tidak ditemukan, "—". [V2] kecil (anti-IDOR F10-09, diterima
    reviewer 12-11-2026): baris riwayat hanya diambil bila milik NIP itu (kode 3 lewat induk `riwayat_keluarga`), sedangkan
    legacy membaca menurut PK saja.
  - `q` = LIKE literal atas `tag`/`display_name`/`filename`; `per_page` bawaan 25, dijepit 1..100; urut bawaan
    `id_attachment` menurun. `sort=nama` memakai ekspresi yang sama dengan `nama_arsip` (termasuk "Berkas <id>");
    `sort=jenis` menaruh "Tanpa Jenis" selalu di belakang; seri diputus `id_attachment` menurun.
- **`buka`** (F10-34..36): `Content-Type` dari daftar tertutup menurut ekstensi path (pdf `application/pdf`, jpg/jpeg
  `image/jpeg`, png `image/png`, gif `image/gif`, lainnya `application/octet-stream`); `Content-Disposition`
  `inline` (pratinjau) / `attachment`, SELALU dengan nama = nama arsip yang diakhiri ekstensi path ternormalisasi (ditambahkan
  bila belum; berkas tanpa ekstensi = nama arsip apa adanya), cadangan ASCII + `filename*` UTF-8; `X-Content-Type-Options:
  nosniff`, `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer`, `Content-Security-Policy` =
  `Config\Arsip::CSP_BERKAS`. Isi dibaca lewat `StorageAdapterInterface::baca()` (tanpa streaming).
- **Audit**: pembukaan folder/daftar arsip pegawai LAIN oleh role 1/3/4/5 → `audit_logs` `entity` `arsip_lihat`,
  `entity_id` NIP sasaran, `after` `{ endpoint: folder|berkas|ekspor, filter: { id_jenis_rwy, belum_terhubung, ada_pencarian } }`
  (tanpa teks `q`/nama berkas), dedup 15 menit per (aktor, NIP) untuk folder/daftar, ekspor dicatat SETIAP kali (F10-26),
  fail-closed (gagal tulis → 500). Setiap `buka` 200 (semua
  role, termasuk pemilik) → `arsip_unduh`, `after` `{ id_attachment, id_riwayat, jenis_buka }`, tanpa dedup, hasil
  `record()` tidak diperiksa (pola F-09).
- **Throttle** `buka`: `arsip_unduh_<id_pengguna>`, token bucket CI4 kapasitas `Config\Arsip::BUKA_PER_MENIT` (6) per
  menit → 429 "Terlalu banyak membuka berkas arsip. Coba lagi dalam satu menit."; dicek sesudah semua 403/404.
- **Rute dev** `GET berkas/<path>` (di luar `api/v1`, `BerkasDevController`): hanya `ENVIRONMENT === 'development'` +
  `arsip.sajiBerkasDev = true`; dua pola legacy saja, tanpa cek izin, header sama dengan Nginx §7.3. Tidak ada di
  testing/production.

**Tahap 2 (MAKE-092; PRD §6.1–§6.2, F10-09, F10-26..F10-28, F10-31, F10-38).** Aturan aksi legacy [K] + pola keamanan v2:
non-GET, `tag` disanitasi, role + lingkup ubah + kepemilikan baris (`id_attachment = ? AND NIP = ?`) di setiap aksi, audit
lewat `DocumentAttachmentModel` (`document_attachment` `update`/`delete`). Izin Definisi per kode tetap tidak dipakai (F10-30).

- **Tulis** (`OtorisasiArsip::bolehTulis`): role 1, 2, 3, 6, 7 + `PegawaiScope::bolehUbah` (2/6/7 NIP sendiri, 3 lingkup
  ubah); 4/5/8 → 403. Urutan: 403 role → 403 lingkup → 404 NIP → 404 baris → 422/403 per aksi.
- **`aksi`**: folder `{ tulis, jenis_hubungkan: [ { id_jenis_rwy, label } ] }`; `jenis_hubungkan` = kode F10-28 `[1, 3, 5,
  7, 9, 10, 11, 13, 14, 20, 22, 23, 32, 36, 38]` yang boleh dituju aktor, sebagai objek berlabel (`label` =
  `jenis_rwy.jenis_rwy`), urut `jenis_rwy.order` (role 2/6/7: tanpa kode milik Definisi `kunciBarisDisetujui()` = saat ini
  hanya `{ id_jenis_rwy: 38, label: "Data Umum" }`; 4/5: `tulis: false`, `[]`). Daftar ini hanya ada di respons folder. Item: `edit` = tulis kecuali kode 37 bagi selain role 1; `hubungkan` = tulis +
  kode 0 + `jenis_hubungkan` tidak kosong; `hapus` = tulis + kode 0. FE memakainya untuk `hidden`; server tetap menegakkan.
- **Ubah Nama** (`PATCH`): semua baris [K] termasuk riwayat Disetujui, 38, dan `tanpa_jenis`; kode 37 hanya role 1
  (`ArsipDataUmum::bolehTulis`) → selain itu 403 "Anda tidak berhak mengubah arsip data umum pegawai ini.". `tag`: byte
  kontrol/format dibuang LEBIH DULU, lalu tag HTML, lalu spasi tepi (termasuk spasi Unicode); sisa `<` + huruf/`/`/`!`/`?`
  ditolak; 1–255 karakter → selain itu 422 `errors.tag`. Urutan: 404 baris → 403 → 422.
- **Hubungkan** (`POST …/hubungkan`): baris wajib kode 0 → selain itu 422 `errors.id_attachment` "Data arsip ini telah
  terhubung ke data riwayat pegawai. Silakan hubungkan data arsip lain yang belum terhubung ke data riwayat." [K];
  `id_riwayat` di luar F10-28 → 422 `errors.id_riwayat`; `id_entri` kosong atau bukan PK bulat positif kanonik (`"05"`, `"5abc"`, `"+5"` ditolak; selain 38) → 422 `errors.id_entri`; tujuan
  lewat Definisi pemilik kode (`RiwayatRegistry`; kode 3 = `detail_anak` lewat induk `riwayat_keluarga`; 9/36 berbagi
  `riwayat_mutasi_jabatan`) milik NIP berstatus Disetujui → selain itu 404; role 2/6/7 ke kode terkunci → 403 "Data yang
  sudah disetujui tidak dapat diubah.". Di transaksi: `pegawai` → `document_attachment` → baris tujuan `FOR UPDATE`, kode 0
  / Disetujui / kunci diulang. Mengisi `id_riwayat`, `nama_riwayat` (= `jenis_rwy.jenis_rwy`), `id_entri` (NULL untuk 38).
  Tanpa cek/tulis `siasn_upload_arsip` (risiko diterima §6.6).
- **Hapus** (`DELETE`): baris kode 0 saja (selain itu 422 `errors.id_attachment`, pesan sama); hanya baris DB, berkas fisik
  TERTINGGAL [K].
- **`opsi-hubungkan`**: `id_riwayat` di F10-28 (selain itu 422); kode terkunci bagi 2/6/7 → 403; baris Disetujui milik NIP
  urut per kode seperti `list_arsip_rwy_data` legacy [K] (mis. jabatan/KP/KGB/hukdis `tmtsk` menaik, pendidikan `tgl_lulus`,
  SKP `tahun, tgl_mulai`, anak `tgl_lahir`, alamat PK menurun; PK pemutus seri; `AksiArsip::URUTAN_OPSI`) dengan ringkasan; kode 38 → `butuh_data: false`, `items: []`.
- **Filter `belum_terhubung`** (`1` = kode 0; `0`/kosong = tanpa saringan; lainnya 422): digabung AND dengan
  `id_jenis_rwy` (centang + jenis lain → kosong [K]); berlaku juga untuk ekspor.
- **Ekspor**: `format` `xlsx` (bawaan) / `csv` (lainnya 422); kolom Nama Arsip, Jenis Riwayat, Data Riwayat, tanpa URL;
  filter & urutan sama dengan daftar (tanpa paginasi); `EksporTabel` (CSV UTF-8 BOM `.csv`, sel berawalan `= + - @ TAB CR`
  diberi apostrof; XLSX `inlineStr`); `Content-Disposition: attachment; filename="Arsip_<nip>_<YYYYMMDD>.<format>"`,
  `Cache-Control: no-store`, `nosniff`.

### Descriptor tab (beku)

`GET pegawai/{nip}` mengembalikan `data.tabs`: array descriptor. Frontend merender tab dan tombol aksi **hanya** dari
descriptor ini.

```json
{ "jenis": "pendidikan", "label": "Riwayat Pendidikan", "alur": "self-service",
  "can_view": true, "can_create": true, "can_edit": true, "can_delete": false, "can_process": false }
```

`data.tabs` = descriptor **engine** (dari `RiwayatRegistryInterface::descriptorUntuk(AuthContext, nip)`, urut
`urutanTab()` Definisi lalu slug) **diikuti** descriptor **non-engine** yang ditambahkan WS-2 dengan bentuk sama
(mis. `{ "jenis": "lkh", "label": "Laporan Kerja Harian", … }`). Nilai `jenis` di `tabs` ⊇ slug engine; `jenis`
non-engine tidak boleh sama dengan slug engine.

Descriptor engine:

- `can_view` = role pemanggil ada di izin `lihat` Definisi **dan** `PegawaiScope::bolehLihat`.
- `can_create` / `can_edit` / `can_delete` = izin `tambah` / `ubah` / `hapus` **dan** `PegawaiScope::bolehUbah`;
  `can_process` = izin `proses` **dan** `PegawaiScope::bolehProses` (jalur proses CR-045, sama dengan
  `RiwayatEngine::proses()`; aditif MAKE-006).
- `alur` (aditif CR-228) = nilai `AlurRiwayat` Definisi: `self-service` atau `admin`. Baris Menunggu/Diproses hanya
  terkunci (`KunciPengajuan`) pada alur `self-service`; alur `admin` tidak pernah terkunci. Descriptor non-engine
  (`lkh`) = `null`.
- Jenis yang `can_view`-nya false **tidak** dimasukkan; jenis ber-alur `usulan` (`karpeg`, `kariskarsu`) tidak pernah
  menjadi tab.
- `can_edit`/`can_delete` adalah hak umum atas jenis itu; penguncian per baris (baris Disetujui untuk UL_PEGAWAI)
  ditegakkan server per baris.

### Daftar slug `{jenis}` (beku)

Konstanta `App\Libraries\Kepegawaian\Riwayat\JenisRiwayat::SLUG`; dipakai juga sebagai nama berkas registry frontend
`riwayat/jenis/<slug>.ts`.

| Slug | Jenis | Tabel riwayat | Task |
|---|---|---|---|
| `jabatan` | Jabatan / mutasi | `riwayat_mutasi_jabatan` | B-07 (WS-2) |
| `kp` | Kenaikan pangkat | `riwayat_kp` | B-08 |
| `kgb` | Kenaikan gaji berkala | `riwayat_kgb` | B-09 |
| `pendidikan` | Pendidikan | `riwayat_pendidikan` | B-10 |
| `diklat` | Diklat | `riwayat_diklat` | B-11 |
| `seminar` | Kursus / seminar | `riwayat_seminar` | B-11 |
| `skp` | SKP tahunan | `riwayat_skp` | B-12a |
| `skp-periodik` | SKP periodik | `riwayat_skp_periodik` | B-12a |
| `hukdis` | Hukuman disiplin | `riwayat_hukdis` | B-14 |
| `ak` | Angka kredit | `riwayat_ak` | B-15 |
| `ak-siasn` | Angka kredit SIASN | `riwayat_ak_siasn` | B-15 |
| `keluarga` | Keluarga | `riwayat_keluarga` | B-16 |
| `alamat` | Alamat | `riwayat_alamat` | B-16 |
| `tanda-jasa` | Tanda jasa | `riwayat_tanda_jasa` | B-17 |
| `organisasi` | Organisasi | `riwayat_organisasi` | B-17 |
| `karpeg` | Kartu pegawai (usulan mandiri) | `riwayat_karpeg` | B-17 |
| `kariskarsu` | Karis/Karsu (usulan mandiri) | `riwayat_kariskarsu` | B-17 |

Nama tabel final per jenis ditetapkan Definisi jenisnya (`RiwayatDefinisi::tabel()`), mengikuti DDL B-02 di `main`.

### Status riwayat

`App\Libraries\Kepegawaian\Riwayat\StatusRiwayat` (kolom `status` tabel riwayat, ikut legacy):

| Nilai | Status | Catatan |
|---|---|---|
| 0 | Menunggu | Diajukan UL_PEGAWAI, menunggu proses |
| 1 | Disetujui | Satu-satunya status yang mengisi snapshot `pegawai_*` |
| 2 | Ditolak | `reason_note` terisi |
| 3 | Diproses | **Hanya** bila `Config\Kepegawaian::$statusDiprosesAktif` (default `false`) |
| 10 | Dihapus | Hapus lunak; tidak tampil di daftar |

Tabel yang CHECK status-nya `IN (0, 1, 2, 10)` di DDL main (`riwayat_ak`, `riwayat_ak_siasn`, `riwayat_alamat`,
`riwayat_karpeg`, `riwayat_kariskarsu`, `riwayat_skp_periodik`): Definisi-nya **wajib** override `pemetaanStatus()`
tanpa 3.

### Rincian engine riwayat (M1, MAKE-004, aditif)

Ketetapan perilaku `RiwayatEngine` yang melengkapi kontrak di atas (catatan review Sprint 0). Perilaku per jenis tetap
data di Definisi; default di bawah ikut legacy.

| Hal | Ketetapan |
|---|---|
| NULL di payload | String kosong (setelah trim) pada field **opsional** = `NULL` — sama untuk JSON, form, dan multipart, jadi klien boleh mengirim `""`. Field wajib kosong → 422. Field yang tidak dikirim saat `PUT` = tidak diubah (parsial) |
| Kolom sistem | `status`, `approved_by`, `reason_note`, `updated_by`, `show_*`, PK, `nip` dari klien **diabaikan** (dikelola engine). Hanya field Definisi yang ditulis. Pengecualian aditif (MAKE-005): role di `RiwayatDefinisi::rolePilihStatusSaatUbah()` boleh mengirim `status` saat `PUT` (0/1/2, 3 bila flag aktif; lainnya 422 `errors.status`; 2 wajib `reason_note` maks 255 byte → 422 `errors.reason_note`) — `kp` dan `pendidikan`: role 1, ikut legacy form edit |
| Izin per pegawai | `RiwayatDefinisi::bolehAksiUntuk()` (aditif MAKE-005) diperiksa sesudah lingkup & keberadaan NIP → 403; descriptor `can_*` ikut. `pendidikan`: role 2 hanya tambah/ubah/hapus selama pegawai CPNS (`pangkat.cpns = 1` snapshot `pegawai_kp`, legacy) |
| Lampiran di respons riwayat | **Tidak** ikut. Respons riwayat = kolom DDL tabel riwayat saja; lampiran dibaca lewat `GET pegawai/{nip}/lampiran?id_riwayat=&id_entri=` (WS-2) |
| `reason_note` saat setujui | Opsional; `""`/spasi = `NULL`, isi lain disimpan (legacy `L_kp.php:652`). Saat tolak wajib (422 `errors.reason_note`); maksimal 255 byte (TINYTEXT) |
| Proses | Hanya baris berstatus 0 Menunggu (atau 3 bila flag Diproses aktif) → selain itu 409 `pengajuan_sudah_diproses` ([V2]; legacy tidak menjaganya; CR-228 D-5, sebelumnya 422 `errors.status`); status NULL (data lama, belum pernah diajukan) → 422 `errors.status`; baris yang sudah ditarik pemilik (D-1, status 10) → 404 seperti baris dihapus lainnya. `versi` opsional (= `updated_at` baris yang dilihat) berbeda → 409 `pengajuan_berubah`. Urutan: baris milik NIP (404) → `aksi` (422) → status (409) → `reason_note` (422). `aksi` selain `setujui`/`tolak` → 422 `errors.aksi`. Mengisi `approved_by` + `updated_by` = id_pengguna pemroses, `show_ua_biro` (role 1) / `show_ua_upt` (role 3 bersatker) / `show_ua_deputi` (role 3 tanpa satker), `show_notif = 1`, `notif_date` (UTC) |
| Status saat tambah | `RiwayatDefinisi::statusAwal()`: UL_PEGAWAI (2/6/7) pada alur self-service/usulan → 0; selain itu → 1 (snapshot langsung disinkron) |
| Status saat ubah | `RiwayatDefinisi::statusSetelahUbah()`: UL_PEGAWAI → 0 (diajukan ulang); role 3 → 1; role lain (1) → tidak berubah (legacy `controllers/hr/rwy/Pendidikan.php:255-260`). Baris lama ber-status NULL diperlakukan seperti 0 (role 1 membiarkannya NULL) |
| Kunci baris Disetujui | Ubah/hapus oleh UL_PEGAWAI → 403 (bila `kunciBarisDisetujui()`); hapus oleh `roleKunciHapusDisetujui()` (default role 3, legacy `Kp.php:384`) → 403 |
| Hapus | Lunak → status 10 (audit `delete`); lampiran baris itu tidak dihapus. Respons `{ "deleted": true, "soft_delete": true }`. Baris status 10 = 404 di detail/ubah/proses |
| Daftar | Semua baris NIP itu kecuali status 10 (baris lama ber-status NULL ikut tampil), disaring lagi oleh `RiwayatDefinisi::saringDaftar(BaseBuilder)` (aditif MAKE-008; mis. SKP periodik hanya status 1, AK status 0/1 ikut legacy; detail/ubah per baris tidak ikut disaring), urut `RiwayatDefinisi::urutanDaftar()` (default PK terbaru = [V2]; jenis nyata meng-override sesuai legacy) |
| Snapshot | Disinkron bila status lama **atau** baru = 1 (termasuk ubah data baris Disetujui); pengajuan dan penolakan baris yang belum disetujui tidak menyentuhnya |
| Notifikasi | Event aplikasi `riwayatNotifikasi` sesudah commit, payload `{tipe, jenis, label, nip, id, status, aksi, reason_note}`; `tipe` 1 = diajukan, 2 = diproses, 3 = diubah (legacy `fcmQueue_rwy`). Pengirim push (FCM, H-01) berlangganan event ini |
| Berkas | `berkas[<id_riwayat>]` satu berkas per kode; kode bukan angka (kecuali nama kolom di `kolomBerkas()`, baris berikut), unggahan gagal, atau kode di luar `lampiran()` → 422 `errors.berkas.<kode>`; slot kosong (`UPLOAD_ERR_NO_FILE`) dilewati |
| Isian mentah (aditif MAKE-019) | Kunci di `RiwayatDefinisi::isianMentah()` diterima di `POST/PUT riwayat` sebagai JSON array (`[]` maupun berisi), form/multipart `kolom[]` berulang, atau `kolom=''`, diteruskan apa adanya ke hook Definisi (normalisasi & validasi oleh Definisi → 422 per kunci itu); tidak dikirim = tidak ada. Kunci ini bukan kolom tabel dan tidak muncul di respons kecuali Definisi memetakannya ke kolom nyata. Jenis tanpa isian mentah mengabaikan kunci tak dikenal seperti sebelumnya |
| Berkas kolom (aditif MAKE-007) | `berkas[<kolom>]` untuk kolom di `RiwayatDefinisi::kolomBerkas()` (path disimpan di kolom tabel riwayat lewat KolomBerkas MAKE-009; berkas lama yang diganti dihapus setelah commit); wajib per `kolomBerkasWajib()` (ada di request atau kolom sudah terisi); kolom tak dikenal → 422 `errors.berkas.<kolom>` |
| Proses (aditif MAKE-008) | Sesudah status setujui/tolak ditulis (dan sesudah snapshot + `afterApprove` saat setujui), engine memanggil `RiwayatDefinisi::afterProses(aksi, baris, auth)` di transaksi yang sama; default no-op (AK: `appr_at`/`appr_by`) |
| beforeSave saat tambah (aditif MAKE-008) | `$data` berisi juga kolom NIP pemilik, agar isian turunan per pegawai bisa diisi server (mis. AK: jabatan, pangkat, TMT, masa kerja, AK kumulatif) |
| Lampiran bersyarat & entri anak (aditif MAKE-007) | `lampiranWajib(aturan, nilai akhir)` menentukan wajib per baris (mis. KTP alamat bukan untuk kantor); kode dengan `entriLampiran()` (mis. akte 3 = `detail_anak`) tidak diminta/diterima di `POST/PUT riwayat` — diunggah lewat endpoint anak atau `POST lampiran` (`id_entri` = PK baris anak, pemilik lewat baris induk) |

### Kontrak backend (interface & service)

Lingkup `pegawaiScope` per jalur (CR-045, keputusan user 12-10-2026, ikut legacy): untuk Admin Satker (role 3) **tanpa
satker** jalur daftar, detail/ubah, dan proses memakai predikat berbeda; untuk role lain dan role 3 bersatker ketiganya
sama (`bolehProses` = `bolehUbah`). Rujukan legacy berkas:baris di README `Libraries/Kepegawaian`, bagian Scope.

| Admin role 3 tanpa satker | Daftar (`terapkanKeQuery`) | Detail/ubah/arsip/lampiran (`bolehLihat`, `bolehUbah`) | Setujui/Tolak + antrean (`bolehProses`) |
|---|---|---|---|
| unit 20 | `pmj.id_unit IN (20, 6)` | `pmj.id_unit = 20` | `pmj.id_unit = 20` |
| unit 21 | `pmj.id_unit = 21 OR pmj.id_satker IN (37, 38, 41)` | `pmj.id_unit = 21 OR (pmj.id_unit = 7 AND pmj.id_satker IN (37, 38, 41))` | `pmj.id_unit = 21 OR pmj.id_satker IN (37, 38, 41)` |
| unit lain | `pmj.id_unit` = unit admin | sama | sama |

Akibatnya pegawai yang tampil di daftar bisa 403 di detail (UPT untuk admin unit 20), dan riwayat yang bisa diproses
bisa 403 di ubah/detail (satker BPO unit bukan 7 untuk admin unit 21). Pegawai tanpa snapshot pmj ditolak di semua jalur.

Didaftarkan **sekali** di `Config\Services` (S0-A); tipe kembalian = interface. Stub produksi di
`App\Libraries\Kepegawaian\Stub` **fail-closed** (`StubPegawaiScope` menolak semua; setiap method stub lain melempar
`App\Exceptions\BelumTersediaException` → 501). Fake test hanya di `tests/_support/Kepegawaian` (`FakePegawaiScope`,
`FakeAttachmentService`, `FakeStorageAdapter`), disuntik `Services::injectMock('<nama>', $fake)`. `riwayatRegistry`
me-resolve `pegawaiScope` setiap dipakai, jadi scope yang disuntik berlaku juga untuk registry shared yang sudah
ter-resolve (tanpa `resetSingle`).

| Service | Interface (`App\Interfaces\Kepegawaian\…`) | Pemilik implementasi |
|---|---|---|
| `pegawaiScope` | `PegawaiScopeInterface`: `bolehLihat(AuthContext, nip)`, `bolehUbah(AuthContext, nip)`, `bolehProses(AuthContext, nip)` (aditif CR-045: Setujui/Tolak + antrean approval), `terapkanKeQuery(BaseBuilder, AuthContext, kolomNip = 'nip')` | WS-2 (MAKE-009) |
| `attachmentService` | `AttachmentServiceInterface`: `simpan(nip, idRiwayat, idEntri, UploadedFile, AturanLampiran): array`, `ambil(nip, idAttachment): array{lampiran, isi}`, `hapus(nip, idAttachment)`, `daftar(nip, idRiwayat, idEntri): list` — lampiran bukan milik `nip` → 404; di dalam transaksi pemanggil, kompensasi berkas bila rollback | WS-2 (MAKE-009) |
| `storageAdapter` | `StorageAdapterInterface`: `simpan`, `hapus`, `ada`, `baca` (path relatif) | WS-2 (MAKE-009) |
| `riwayatRegistry` | `RiwayatRegistryInterface`: `semua()`, `definisi(jenis)`, `definisiUntukLampiran(idRiwayat)`, `aturanLampiran(idRiwayat)`, `descriptorUntuk(AuthContext, nip)` — sudah nyata (`RiwayatRegistry`, auto-discovery) | WS-1 |
| `riwayatService` | `RiwayatServiceInterface`: `daftar`, `detail`, `tambah(…, array $data, array $berkas = [])`, `ubah(…, array $data, array $berkas = [])`, `hapus`, `proses` — `$berkas` = kode `jenis_rwy` ⇒ `UploadedFile` | WS-1 (MAKE-004) — `RiwayatEngine` |
| `snapshotSync` | `SnapshotSyncInterface`: `sinkronkan(RiwayatDefinisi, nip, ?AuthContext pelaku = null)` (parameter pelaku audit aditif MAKE-004) | WS-1 (MAKE-004) — `SnapshotSync` |
| `pegawaiService` | `PegawaiServiceInterface`: `daftar(AuthContext, filter): {items,total,page,per_page}`, `detail(AuthContext, nip)`; aditif MAKE-011: `tambah(AuthContext, data, ?UploadedFile)`, `hapus(AuthContext, nip)` — `PegawaiService` + `SiklusPegawai` | WS-2 (MAKE-010/011) |
| `biodataService` | `BiodataServiceInterface`: `ubah(AuthContext, nip, data, ?UploadedFile foto)`, `foto(AuthContext, nip)`; aditif MAKE-011: `antreanPengajuan`, `pengajuan`, `fotoPengajuan`, `prosesPengajuan` — `BiodataService` + `ApprovalBiodata` | WS-2 (MAKE-010/011) |
| `nipCascade` | `NipCascadeInterface`: `koreksi(AuthContext, nipLama, mixed nipBaru)` — `NipCascadeService` | WS-2 (MAKE-010) |
| `strukturService` | `StrukturServiceInterface`: `pohon(AuthContext, filter)`, `pdf(AuthContext, filter)` (MAKE-013) — `Struktur\StrukturService` | WS-2 (MAKE-012/013) |
| `lkhService` | `LkhServiceInterface`: `daftar`, `verifikasi`, `opsi`, `detail`, `tambah`, `ubah`, `hapus`, `proses`, `pdf` — `Lkh\LkhService` | WS-2 (MAKE-013) |
| `konketService` | `KonketServiceInterface`: `daftar`, `opsi`, `detail`, `tambah`, `ubah`, `hapus`, `proses`, `berkas` — `Konket\KonketService` | WS-2 (MAKE-013) |

**Definisi riwayat** (`App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi`, pemilik WS-1): satu berkas per jenis di
`app/Libraries/Kepegawaian/Riwayat/Definisi/`, ditemukan otomatis. Isinya data: `jenis()` (slug), `label()`, `tabel()`,
`primaryKey()`, `kolomNip()`, `kolomStatus()`, `fields()` (`MasterField`), `izin()` (aksi `lihat`/`tambah`/`ubah`/
`hapus`/`proses` → role), `alur()` (`self-service`/`admin`/`usulan`), `pemetaanStatus()`, `kunciBarisDisetujui()`,
`snapshot()` (`AturanSnapshot`: tabel target, kolom, filter, urutan, join — multi-target), `lampiran()` (**daftar**
`AturanLampiran`, satu per kode `jenis_rwy`: wajib, batas 1/2/5 MB, ekstensi), `urutanTab()`, dan hook opsional
`validate`, `beforeSave`, `afterApprove`. Aditif engine-v1: `lampiranWajib`, `kolomBerkas`/`kolomBerkasWajib`,
`entriLampiran` (MAKE-007), `saringDaftar`, `afterProses` (MAKE-008), `pratinjauTambah` (MAKE-017), `isianMentah` (MAKE-019).

**Fixture test** `Tests\Support\Kepegawaian\PegawaiFixtureTrait` (bersama, dipakai di test turunan
`Tests\Support\DatabaseTestCase` MAKE-001): `buatPegawai(array $override = [], array $pmj = []): string`,
`buatPegawaiDiSatker(int $idSatker, …): string`, `buatAkunUntuk(string $nip, int $role, …): int` (pegawai wajib ada),
`buatRiwayatMutasiJabatan(string $nip, array $override = []): int`, `buatUnit()`, `buatSatker()`, `buatJabatan()`,
`buatJabatanKoordinasi()`, `buatRumpunJabatan()`, `authUntukAkun(int)`. Hanya INSERT (bingkai transaksi uji MAKE-001
tanpa `db-isolasi-penuh`), NIP sintetis 18 digit, kolom FK diisi master G-02 yang dibuat fixture (patuh FK DBV-019),
kolom teks snapshot diisi nama master. Pemilik setelah S0: berkas bersama — WS mana pun boleh **menambah** helper
(satu helper per commit); mengubah perilaku helper yang ada butuh persetujuan reviewer CR.

### Route

Route Fase 3 di berkas terpisah lewat `Config\Routing::$routeFiles`: `Config/RoutesRiwayat.php` (WS-1) dan
`Config/RoutesPegawai.php` (WS-2). `Config/Routes.php` tidak disentuh lagi. NIP memakai `(:segment)`, bukan `(:any)`.

- Filter **`jwt` dipasang di level grup** pada kedua berkas, jadi route yang ditambahkan WS tidak pernah terbuka tanpa
  token; filter per route (mis. `Role::filter(...)`) digabung dengan `jwt`, bukan menggantinya. Dijaga
  `tests/Kepegawaian/RouteRiwayatKontrakTest.php` dan `RoutePegawaiKontrakTest.php`.
- Route riwayat memakai `jwt` saja (tanpa `role:*`); izin per role per jenis dicek service dari Definisi (403), karena
  role berbeda per jenis. Ini **penyimpangan dari §2.3.1 SPRINT0_1_backend.md yang disetujui reviewer CR 07-10-2026**.
  Route WS-2 yang role-nya seragam (mis. `GET pegawai` = 1, 3, 4, 5, 8) memakai `Role::filter(...)` per route.

### Kepemilikan & perubahan

Setelah MAKE-002 di `main`, yang berikut hanya boleh berubah aditif dan oleh pemiliknya; perubahan non-aditif butuh
persetujuan reviewer CR dan pemberitahuan ke WS lain:

1. `PegawaiScopeInterface` — WS-2
2. `AttachmentServiceInterface`, `StorageAdapterInterface` — WS-2
3. `RiwayatDefinisi` (+ `AturanLampiran`, `AturanSnapshot`, `AksiRiwayat`, `AlurRiwayat`, `StatusRiwayat`,
   `JenisRiwayat`) dan API engine — WS-1. `AturanLampiran` tetap di `Libraries/Kepegawaian/Riwayat/` dengan pemilik
   WS-1 (keputusan reviewer CR 07-10-2026); WS-2 memakainya, permintaan perubahan diajukan ke WS-1.
4. Descriptor tab + daftar slug `{jenis}` — WS-1 (descriptor non-engine: WS-2, bentuk sama)
5. Bentuk endpoint & kode status di README ini

Satu-satunya perubahan `Config/Services.php` setelah S0-A: pemilik service mengganti `new Stub…` dengan kelas nyata
(dicatat di commit milestone pemilik). Pemilik interface penanda yang menambah method juga memperbarui stub-nya
(tetap fail-closed, dijaga `tests/unit/Kepegawaian/Stub/StubFailClosedTest.php`) atau menggantinya di `Services.php`
pada commit yang sama.
