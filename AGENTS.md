# Aturan untuk coder & agen AI — SIMPEG v2

File ini dibaca oleh setiap coder dan agen AI (Claude Code lewat `CLAUDE.md`, Codex, Cursor, Copilot, dll.) yang
mengerjakan repo ini. Aturan di sini **wajib** diikuti; bila ada aturan yang bertentangan dengan permintaan tugas,
tanyakan dulu ke reviewer CR sebelum menyimpang.

## 1. UI: aksi baris tabel lewat menu titik tiga (⋮) atau tombol ikon langsung

Tujuannya supaya semua tabel **sama/seragam**, tanpa menyembunyikan aksi tunggal/cepat di balik menu (MAKE-098).

**Berlaku untuk:** setiap aksi per baris di halaman tabel / daftar data (Master Data, Manajemen Akun, Hari Libur,
FAQ admin, notifikasi, dan semua tabel baru di fase berikutnya).

**Tidak berlaku untuk:** menu navigasi, top bar, sidebar, tombol level halaman (mis. "Tambah …"), filter & pencarian,
paginasi, serta tombol di dalam form atau dialog.

**Pilih tampilan aksi baris:**

- **Menu ⋮ (`RowActionsMenu`)** untuk **tabel kelola data** (CRUD, master, konfigurasi): baris yang punya aksi Edit /
  ubah status / urutan / Pulihkan / Hapus, atau punya ≥ 3 aksi. Butir 1–7 di bawah berlaku penuh.
- **Tombol ikon langsung (`UiIconButton` di `frontend/src/shared/ui`)** untuk:
  - **daftar umpan** (notifikasi, kotak masuk, antrean persetujuan);
  - baris yang hanya punya **satu** aksi (mis. "Lihat detail", "Buka", "Proses");
  - baris yang punya **dua aksi cepat yang tidak destruktif** (mis. "Lihat laporan" + "Unduh PDF").
- Ketentuan tombol ikon:
  - Label kata kerja yang sama dengan butir 3 menjadi `aria-label` "<Aksi> <nama baris>" dan teks `UiTooltip`.
  - Urutan mengikuti butir 2. Aksi destruktif paling kanan, merah, dan tetap memakai `ConfirmDialog`.
  - Aksi yang tidak berlaku tidak ditampilkan; aksi yang berlaku tetapi sedang tidak boleh → disabled dengan tooltip
    alasannya.
  - Kolom Aksi tetap paling kanan (sticky seperti tabel lain); `testid` `<fitur>-<aksi>-<id>`.
  - Bila baris semacam itu bisa memiliki ≥ 3 aksi atau aksi Edit/status, kembali ke menu ⋮.
- **Jangan** mencampur ⋮ dan tombol ikon di kolom Aksi yang sama.

Wajib (pola menu ⋮):

1. Semua aksi baris tabel kelola ada di **satu tombol ⋮** di kolom **Aksi** paling kanan, memakai komponen
   `frontend/src/shared/components/RowActionsMenu.vue` (tipe `RowAction` di `rowActions.ts`). Jangan membuat tautan aksi
   atau switch status terpisah per baris, dan jangan memecah aksi tabel kelola menjadi tombol ikon.
2. Urutan item: **Edit** → ubah status (**Aktifkan** / **Nonaktifkan**) → urutan (**Naikkan urutan** /
   **Turunkan urutan**) → aksi lain (mis. **Pulihkan**) → aksi destruktif (**Hapus**) paling bawah dengan
   `danger: true` (merah, otomatis diberi garis pemisah).
3. Label item: kata kerja Bahasa Indonesia yang sama persis di semua tabel — "Edit", "Aktifkan", "Nonaktifkan",
   "Naikkan urutan", "Turunkan urutan", "Pulihkan", "Hapus". Aksi baru memakai kata kerja singkat yang serupa.
4. Aksi yang tidak berlaku untuk baris itu → `hidden: true` (mis. Pulihkan pada baris aktif). Aksi yang berlaku tetapi
   sedang tidak boleh → `disabled: true` (mis. menghapus akun sendiri, baris pertama tidak bisa dinaikkan, sedang
   memproses).
5. Kolom **Status** hanya menampilkan badge (Aktif / Tidak Aktif / Dihapus); perubahan status lewat menu ⋮.
6. Aksi destruktif atau berisiko tetap memakai `ConfirmDialog` sebelum dijalankan.
7. Tombol ⋮ wajib diberi `label` "Aksi untuk <nama baris>" (jadi aria-label) dan `testid` `<fitur>-actions-<id>`.
   Test Vitest membuka menu lalu memilih item berdasarkan `data-action`. Untuk pola tombol ikon, test mengklik tombol
   lewat `testid` `<fitur>-<aksi>-<id>` dan memeriksa `aria-label`-nya.

## 2. Aturan proyek yang sudah berlaku (ringkas)

- **Commit & PR:** pesan Bahasa Indonesia gaya `feat(scope): …` / `fix(scope): …` dengan key pekerjaan. Jangan menyebut
  AI/assistant/tool apa pun dan jangan menambah trailer `Co-Authored-By`.
- **Key pekerjaan (berlaku sejak 07-10-2026):**
  - `MAKE-###` — pekerjaan **baru**: fitur/task fase, tooling, CI, infrastruktur test, dokumen/rencana (mis.
    `feat(kepegawaian): MAKE-004 …`). Penomoran berurutan mulai `MAKE-001`.
  - `CR-###` — **hanya** perbaikan hasil code review / QA (temuan review, kartu ISSUE, temuan QA). Key CR lama
    (`CR-001`..`CR-044`) tetap seperti di riwayat; nomor CR berikutnya `CR-045`.
  - `DBV-###` — perubahan skema yang direview DB Validator (tidak berubah).
- **Rahasia:** jangan commit `.env`, kredensial, token, password, atau API key.
- **Alur merge:** hanya `[CR]` dan/atau `[MAKE]` (tanpa skema) → langsung ke `main` setelah quality gate lolos; bila ada
  `[DBV]` bersama `[CR]`/`[MAKE]` → PR, DB Validator review/approve, reviewer CR yang merge; hanya `[DBV]` → PR, DB
  Validator yang merge.
- **Quality gate:** `./check.sh` (PHPStan level 5, PHP-CS-Fixer, PHPUnit, ESLint, vue-tsc, Vitest, build) harus lolos
  sebelum push ke `main` — cara menjalankannya secara efisien ada di bagian 4.
- **Skema database:** ikut kode & DDL legacy (label `[K]` / `[V2]` / `[I]`), status 1 / 2 / 10, collation
  `utf8mb4_unicode_ci`, migration yang sudah ada di `main` tidak diedit, dan setiap perubahan skema direview DB
  Validator lewat dokumen di `backend/docs/db-review/`.

## 3. UI: komponen custom (bukan tampilan bawaan browser)

Tujuannya supaya seluruh aplikasi tampil dan berperilaku sama di semua browser, mengikuti desain Figma acuan SIMPEG v2
(layout, warna, transparansi/blur, bayangan, radius, spasi), bukan tampilan bawaan browser/OS.

Wajib:

1. **Semua komponen interaktif memakai komponen custom proyek di `frontend/src/shared/ui`**, mengikuti Figma acuan:
   dropdown/select, menu, checkbox/radio, input tanggal/waktu, tooltip, scrollbar, dialog, dan sejenisnya. **Dilarang**
   menampilkan tampilan bawaan browser di halaman: `<select>` native yang terlihat, popup `<input type="date|time|month">`
   bawaan, scrollbar default, atribut `title` sebagai tooltip, `<datalist>`, dialog `window.confirm/alert/prompt`, dsb.
   Input native boleh tetap ada **hanya sebagai pembawa nilai/aksesibilitas yang disembunyikan** di dalam komponen custom
   (mis. checkbox `opacity-0` di `UiCheckbox`), tidak pernah sebagai tampilan.
   Pengecualian yang dicatat: widget Turnstile mode `mock` (hanya development/test) dan `<input type="file">` tersembunyi
   (`sr-only`) di balik tombol/dropzone unggah (`UiFileField`, `ArsipTable`). Daftar komponen yang tersedia: `UiSelect`
   (dropdown/listbox, `searchable` opsional), `UiTooltip`, `UiTextField` (type `date`/`time`/`month` = `UiDatePicker`/
   `UiTimePicker`/`UiMonthPicker`, `suggestions` = `UiCombobox`), `UiCheckbox`, `UiRadioGroup` (`appearance="pill"` = pil
   bersegmen, mis. penghubung DAN/ATAU), `UiFileField`, `UiExportMenu`, `RowActionsMenu`, `UiDrawer` (panel samping kanan:
   dialog berjudul dengan slot `tabs` dan `footer`, mis. panel Filter), `UiChip` (pil teks dengan tombol × berlabel, mis.
   chip filter aktif), `UiSortableTh` (kepala kolom `<th>` ber-`aria-sort` dengan tombol urut); nilai picker tetap string
   `YYYY-MM-DD` / `HH:mm` / `YYYY-MM` dan perhitungan tanggal memakai komponen kalender lokal (tanpa `toISOString()`).
2. **Komponen yang belum ada dibuat dulu di `shared/ui`** (diekspor dari `shared/ui/index.ts`) lalu dipakai ulang. Jangan
   membuat versi lokal per fitur, dan jangan membungkus ulang elemen native di dalam fitur.
3. **Aksesibel dan teruji.** Komponen custom wajib bisa dioperasikan lewat keyboard (Tab, Enter/Spasi, Esc, panah, Home/End),
   memakai role/ARIA yang benar (mis. `listbox`/`option`, `combobox`, `dialog`) dengan label, dan fokus selalu terlihat.
   Setiap komponen punya test Vitest di `shared/ui/__tests__` yang menguji keyboard dan ARIA, bukan hanya klik.
   **Jangan membungkus pemicu Dropdown/Popover/Select/Combobox dengan `UiTooltip`** (radix-vue memakai satu konteks Popper,
   sehingga konten popper itu tertahan di luar layar, CR-068); pakai pemicu di luar: `<DropdownMenuTrigger as-child>
   <UiTooltip …><button …/></UiTooltip></DropdownMenuTrigger>` — UiTooltip meneruskan atributnya ke elemen pemicu.
4. **Scrollbar custom ramping berlaku global** (`assets/main.css`). Area yang panjang (menu samping, daftar, tabel, dialog)
   punya **area gulir mandiri**: menggulir menu tidak menggulir data dan sebaliknya; area lain tidak ikut tergulir.
   **Halaman daftar ber-tabel:** hanya body tabel yang menggulir; judul, tombol, filter, header kolom, dan paginasi tetap
   terlihat. Pakai pola `page-fill` (halaman) + `table-fill` (wadah tabel) dari `assets/main.css`, `UiCard fill`, dan
   header `thead` sticky otomatis (CR-069). Batasannya: `page-fill` (yang memotong tinggi dan `overflow: hidden`) hanya
   untuk halaman yang isinya tabel/daftar; halaman berisi grafik, formulir, atau kartu tinggi (mis. tab Impor, ringkasan
   besar) tetap menggulir normal di halaman, tanpa `page-fill`, agar konten di bawahnya tidak terkunci.
   Di layar < 1024 px (CR-070) halaman tetap menggulir normal, tetapi wadah `table-fill` menempel di bawah navbar
   (`--sticky-top`) dan bertinggi maksimum = sisa viewport di bawah navbar, sehingga tabel punya area gulir sendiri dan
   header kolom sticky di dalamnya.
5. **Top navbar sticky** di semua halaman (layout bersama), tidak tertutup konten saat menggulir.
6. **Halaman tanpa frame Figma:** ikuti pola halaman lain yang sudah sesuai Figma, lalu catat di laporan pekerjaan bahwa
   Figma halaman itu belum ada.

## 4. Quality gate efisien (gate penuh sekali, gate cepat di tahap lain)

Tujuannya supaya satu perubahan tidak di-gate penuh berulang kali (PHPUnit penuh ±80 menit di mesin lokal).

**Gate penuh — hanya SEKALI, tepat sebelum push ke `main`**, pada commit yang benar-benar akan di-push (untuk PR:
commit merge-nya). `./check.sh` / setara: PHPStan, PHP-CS-Fixer, **PHPUnit penuh**, ESLint, vue-tsc, Vitest, build.

**Gate penuh di CI (CR-044).** Workflow `.github/workflows/quality-gate.yml` (GitHub Actions) menjalankan gate penuh
pada setiap push ke branch mana pun dan PR dari fork: PHPStan + CS-Fixer, frontend, dan PHPUnit ter-shard di
**MySQL 8.0** dan **MariaDB 10.4**. Gate CI ini **menggantikan** gate penuh lokal — di lokal cukup gate cepat. Push
branch dulu, tunggu CI **hijau** untuk SHA itu, baru push SHA yang sama ke `main` / merge PR. **Jangan push/merge ke
`main` bila CI merah atau belum selesai.** Perubahan yang hanya dokumen (`*.md`, `docs/**`) tidak memicu CI.

**Gate cepat — untuk tahap lain** (mengerjakan PR, perbaikan review, sinkron branch dengan `main`), ±5–10 menit:

1. PHPStan level 5 + PHP-CS-Fixer dry-run (`cd backend && composer analyse && composer cs-check`).
2. Frontend bila ada perubahan frontend (`cd frontend && npm run check`).
3. PHPUnit **hanya file/folder yang disentuh** dan area yang bersinggungan, mis.
   `cd backend && vendor/bin/phpunit --no-coverage tests/MasterData/LokasiPresensiTest.php tests/MasterData/MasterGenericTcTest.php`.

**Kapan gate penuh TIDAK perlu diulang:**

- `main` bergeser **hanya karena dokumen** (`*.md`, `docs/**`) setelah gate penuh lolos → cukup rebase/merge, tanpa gate ulang.
- Tree commit yang akan di-push **identik** dengan commit yang sudah lolos gate penuh (cek `git diff --stat <commit-gate> HEAD` kosong,
  atau hanya berisi dokumen).
- `main` bergeser karena **kode** → cukup PHPUnit terarah pada area yang bersinggungan dengan perubahan baru di `main`;
  gate penuh ulang hanya bila keduanya menyentuh berkas/modul yang sama.

**Jalankan gate panjang sebagai proses lepas (detached).** Jangan jalankan gate penuh sebagai proses anak yang bisa
terhenti oleh batas waktu terminal/agen (umumnya 60–120 menit) — gate yang terpotong harus diulang dari awal.
Jalankan sebagai proses terpisah dengan output ke berkas log, lalu pantau lognya, mis.:

```powershell
Start-Process -FilePath bash -ArgumentList '-lc', './check.sh > gate.log 2>&1; echo "EXIT=$?" >> gate.log' -WindowStyle Hidden
```

```bash
nohup ./check.sh > gate.log 2>&1 &
```

Tambahan:

- **Satu gate penuh pada satu waktu** per mesin; gate paralel di satu MySQL membuat semuanya lambat. Tunggu gate lain selesai.
- Reviewer/verifikator **tidak** menjalankan gate penuh — cukup test terarah; gate penuh dijalankan sekali oleh yang akan push.
- Gate memakai **database test/scratch tersendiri**, bukan database dev; jangan menyalin `.env` dev ke worktree lain.
- Instance MySQL test terpisah (port 3307, durability dilonggarkan) bisa dipakai agar gate tidak membebani MySQL dev:
  `tools/mysql-test/` (README, `start.ps1`/`stop.ps1`); arahkan `.env` uji ke `database.tests.hostname = 127.0.0.1`,
  `database.tests.port = 3307`.

**Menulis test database (MAKE-001).**

- Test yang memakai DB **wajib** `extends Tests\Support\DatabaseTestCase` (bukan `CIUnitTestCase` + `use DatabaseTestTrait`
  + `$refresh = true`). Cukup isi `$seed` bila perlu. Migrate jalan sekali per proses; seed ditulis sekali per kelas;
  tiap test berjalan di dalam transaksi yang di-rollback (AUTO_INCREMENT ikut dipulihkan), jadi tidak perlu bersih-bersih
  data di `tearDown()`.
- Transaksi aplikasi (`transStart()`/`transBegin()`) tetap berperilaku sama (dijalankan sebagai SAVEPOINT).
- Tandai `#[Group('db-isolasi-penuh')]` (di method, atau di kelas bila semua test-nya) bila test: menjalankan DDL
  (`down()`/`up()` migration, CREATE/ALTER/DROP/TRUNCATE/RENAME, trigger, `ALTER TABLE … AUTO_INCREMENT`), memakai
  koneksi DB kedua atau proses worker yang harus melihat/menunggu/menulis data test, atau memakai FULLTEXT atas data
  yang ditulis test. Test bertanda menulis & commit sungguhan, lalu database dipulihkan sebelum test berikutnya.
- DDL tanpa tanda memutus transaksi uji; test itu gagal dengan pesan "memutus bingkai transaksi uji". Jangan
  "memperbaikinya" dengan melonggarkan assertion — tambahkan tandanya.
- Atribut PHPUnit di sebuah method mematikan anotasi docblock (`@dataProvider` dst.) di method itu: saat menambah
  `#[Group]`, ubah anotasinya menjadi atribut (`#[DataProvider('…')]`).
