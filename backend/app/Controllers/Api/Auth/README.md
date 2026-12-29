# Modul A — Autentikasi & Akun (Fase 1)

Controller REST API modul ini (`App\Controllers\Api\Auth\*`), semua extends `App\Controllers\Api\ApiController`.
Envelope: sukses `{status:'success', data}`, gagal `{status:'error', message, errors?}` (ADR-001).
Role akses mengacu Matriks Role x Endpoint Bagian 2 Modul A. Prefix seluruh path: `/api/v1`.

Error umum di seluruh endpoint (`ApiController` dan handler global `ApiExceptionHandler`, CR-007):
- query string atau body form (form-urlencoded/multipart) yang bukan UTF-8 valid → **422** `message: "Input tidak valid (encoding)."`, `errors: { <field>: ["Isian mengandung karakter yang tidak valid (bukan UTF-8)."] }` (field bersarang bernotasi titik; key ikut dicek). Ditolak sebelum menyentuh DB. Body JSON seperti itu tetap 400 "Body JSON tidak valid.".
- segmen path URL yang bukan UTF-8 valid (mis. `/master/agama/%C3`), atau memuat karakter di luar `Config\App::$permittedURIChars` (huruf/angka ASCII, spasi, `~ % . : _ -`), ditolak Router CI4 sebelum controller → **400** `message: "Permintaan tidak valid."` tanpa `errors`; segmen tidak dipantulkan (detail di log). Cek parameter route di `ApiController::_remap()` (422 "Input tidak valid (encoding)." tanpa `errors`) hanya lapis cadangan bila `permittedURIChars` dilonggarkan.
- exception yang lolos ke handler global pada path `/api/...` (dan `/`) selalu dijawab envelope ini, dengan atau tanpa header `Accept: application/json` (`Config\Exceptions::isApiRequest()` memakai route path, bukan path yang memuat `index.php`); error 4xx dari framework → "Permintaan tidak valid.".
- nilai yang ditolak MySQL strict (1406 terlalu panjang, 1264 di luar rentang, 1366, 1292, 1265, 1364) → **422** `message: "Data tidak dapat diproses karena ada isian yang tidak valid."` tanpa `errors`; pesan MySQL (kolom, nilai) hanya di log. Error DB lain (lock wait, deadlock, 1062 yang tidak diterjemahkan service, koneksi) tetap 500.
- isian body yang bukan teks/angka bulat (array/objek JSON, juga boolean/pecahan) di `POST /auth/login`, `POST /auth/forgot-password`, `POST /auth/change-password` (CR-038), dan `/auth/users` (POST, PUT, PATCH status) → **422** `message: "Validasi gagal."`, `errors: { <field>: ["Isian harus berupa teks."] }` untuk setiap field yang salah dalam satu respons, sebelum captcha/kredensial/aturan akun dicek (`ApiController::validateTextOrFail`, ISSUE-023/CR-019). Sebelumnya `[]`/`{}` lolos rule `permit_empty` CI4 lalu di-cast ke string (`status`/`id_unit`/`id_satker` akun, `captcha_token`) → 500 "Array to string conversion"; array berisi sudah 422 lewat StrictRules CI4 tetapi dengan pesan bawaan per rule. Angka JSON di field teks (mis. `name: 123`) lolos penjaga bentuk lalu ditolak rule `string`; pesannya juga "Isian harus berupa teks." lewat `app/Language/en/Validation.php` (CR-038), bukan bawaan CI4 berbahasa Inggris.

Token: access token JWT 1 jam + refresh token 7 hari (rotating, single-use), keduanya cookie httpOnly
(`access_token` path `/`, `refresh_token` path `/api/v1/auth`). Klien non-browser boleh memakai header
`Authorization: Bearer <access_token>` dan body `refresh_token`.

Sesi NIP basi (CR-175): access token dan refresh token membawa claim `nip`. Bila akun `sub` tidak lagi memegang NIP itu
(sesudah koreksi NIP B-06, atau hapus pegawai yang melepas `pengguna.nip` ke NULL), setiap endpoint ber-filter `jwt` →
**401** `{ status:"error", message:"Unauthorized" }` (generik, sama dengan token tidak valid), dicek sebelum 403
`password_change_required`. `POST /auth/refresh` dengan claim seperti itu → 401 "tidak dikenal", baris token dihapus dan
cookie refresh dihapus; klien lalu login ulang (dengan NIP baru). `POST /auth/logout` dengan access token basi → 401 dari
filter, sama seperti access token kedaluwarsa. Satu kueri tambahan per request hanya untuk token ber-NIP; token akun tanpa
NIP tidak menambah kueri. Akun dihapus/nonaktif/ganti role belum ikut dicek di sini (QA-21). Request yang lolos filter
sesaat sebelum koreksi/hapus di-commit lalu kena FK 1452 ber-NIP lama → 401 dengan body yang sama (jaring terpusat
`ApiController::_remap`, CR-185).

Identitas akun (DBV-010/CR-013 ✅, di main `6bb29b5`): akun role 1/3/4/5/8 boleh tanpa NIP (K2), jadi identitas akun = `id_pengguna`.
- Claims JWT: `sub` = id_pengguna (string bilangan bulat), `nip` = NIP akun (null untuk akun tanpa NIP), `ver` = 2,
  `role`, `id_unit`, `id_satker`. Token tanpa `ver` = 2 (format lama, `sub` = NIP) → 401.
- Baris `token` menyimpan `id_pengguna` (+ `nip` sebagai jejak); pencabutan massal dan reuse detection per akun.
- Saat deploy DBV-010 tabel `token` dikosongkan dan token lama ditolak: FE mendapat 401 → refresh 401 → halaman login,
  sehingga setiap pengguna login ulang satu kali. `jwt.secret` tidak perlu dirotasi.
- Koneksi aplikasi strict (`strictOn = true`) dan tabel auth `utf8mb4_unicode_ci`: username `strasse` dan `straße`
  dianggap sama (UNIQUE).

## Endpoint

| Method | Path | Role | Controller | Task |
|---|---|---|---|---|
| POST | `/auth/login` | Publik (Guest) | `LoginController::login` | A-02, A-03, A-04, A-02b |
| POST | `/auth/refresh` | Publik (butuh cookie refresh_token) | `TokenController::refresh` | A-05 |
| POST | `/auth/logout` | UL_ALL | `TokenController::logout` | A-05 |
| GET | `/auth/me` | UL_ALL | `TokenController::me` | (route guard FE, ADR-024) |
| POST | `/auth/change-password` | UL_ALL | `PasswordController::change` | A-06 |
| POST | `/auth/forgot-password` | Publik | `ResetPasswordController::forgot` | A-07 |
| POST | `/auth/reset-password` | Publik | `ResetPasswordController::reset` | A-07 |
| GET | `/auth/users` | 1, 3 | `UserController::index` | A-08 |
| POST | `/auth/users` | 1, 3 | `UserController::create` | A-08 |
| GET | `/auth/users/{id}` | 1, 3 | `UserController::show` | A-08 |
| PUT | `/auth/users/{id}` | 1, 3 | `UserController::update` | A-08 |
| PATCH | `/auth/users/{id}/status` | 1, 3 | `UserController::setStatus` | A-08 |
| DELETE | `/auth/users/{id}` | 1, 3 | `UserController::delete` | A-08 |

Endpoint dummy `/_rbac/*` (Fase 0) tetap ada di non-production untuk regresi RoleFilter.

## Payload & response

### POST /auth/login
Request `{ "username": "198501012010011001", "password": "Password123!", "captcha_token": "<cf-turnstile-response>" }`
`username` = NIP (akun pegawai, default A-09) atau username bebas (akun non-pegawai), maks. 100 karakter (legacy).

| Status | Kapan | Body |
|---|---|---|
| 200 | sukses | `data: { user:{id_pengguna,nip (null untuk akun tanpa NIP),username,name,email,user_level,id_unit,id_satker,status,last_login_at,...}, access_token, access_expires_at, refresh_expires_at }` + Set-Cookie |
| 422 | captcha kosong/invalid (dicek SEBELUM kredensial) / field wajib kosong | `errors: { captcha_token:[...] }` |
| 423 | akun terkunci (5x gagal berturut-turut, `auth.lockoutMaxAttempts`) | `message: "Akun terkunci sementara ... Coba lagi dalam N menit."` |
| 401 | username tidak terdaftar / password salah / akun nonaktif | `message: "Username atau password salah."` (generik) |

Lazy rehash (A-02b): kalau `password` NULL, verifikasi ke `password_legacy` (MD5); cocok → `password` diisi Argon2id, `password_legacy` NULL.

Captcha (A-03) dipilih `auth.captchaDriver`: `turnstile` (Cloudflare, butuh `auth.turnstileSecretKey`; secret kosong → semua captcha ditolak 422 + log error) atau `mock` (lokal/test: token kosong/`invalid` ditolak, selain itu diterima). `mock` **ditolak di production** (ISSUE-021, ConfigException): login, refresh/logout, serta lupa/reset password gagal 500 sampai `.env` diperbaiki.

### POST /auth/refresh
Tanpa body (cookie `refresh_token`) atau `{ "refresh_token": "..." }`. 200 `data: { access_token, access_expires_at, refresh_expires_at }` + cookie baru.
401 kalau token tidak ada / tidak dikenal (termasuk sudah di-logout, dicabut massal, atau berformat lama sebelum DBV-010 — barisnya dihapus) / kedaluwarsa / **sudah pernah dipakai (reuse) → seluruh sesi akun (per `id_pengguna`) dicabut**.
Setiap 401 dari endpoint ini juga menghapus cookie `refresh_token` (Set-Cookie kedaluwarsa) agar tab/perangkat lama berhenti mengirim token mati; error lain (500) tidak menghapus cookie.

Token kedaluwarsa yang ditolak (401 "Token sudah kedaluwarsa.") barisnya **dihapus** (bukan `revoked=1`); bila dikirim lagi (retry klien body, tab paralel) → 401 "Refresh token tidak dikenal." tanpa mencabut sesi lain.
Pencabutan sesi: `token.revoked=1` hanya untuk token yang sudah dirotasi (dan sesi yang dicabut reuse detection), sehingga memakai lagi token seperti itu = reuse.
Logout, ganti/reset password, serta perubahan/penghapusan akun oleh admin **menghapus baris token** — token lama terbaca "tidak dikenal" (401) dan tidak mencabut sesi baru setelah pengguna login ulang.

### POST /auth/logout
Baris refresh token (cookie/body) **dihapus dari DB** (bukan `revoked=1`), cookie access & refresh dihapus, audit `logout`. 200 `data: { logged_out: true }`.
Replay token itu → 401 "Refresh token tidak dikenal."; sesi di perangkat lain tidak terpengaruh.

### GET /auth/me
200 `data: { user, claims:{ role, id_unit, id_satker, exp } }` — akun dicari per `id_pengguna` (claim `sub`).
`user.must_change_password` (boolean, juga di respons login dan daftar akun) — lihat bagian berikut.

### POST /auth/change-password
Request `{ "old_password", "new_password", "new_password_confirmation" }`.
200 `data: { changed:true, sessions_revoked:true }` (seluruh baris refresh token akun dihapus, cookie dihapus → login ulang).
422 `errors: { old_password | new_password | new_password_confirmation }`.
Kebijakan password (K4, ikut legacy; satu sumber `App\Libraries\Auth\PasswordPolicy`, dicerminkan frontend `PASSWORD_RULES`): min `auth.passwordMinLength` (8) karakter, minimal 1 huruf besar, 1 huruf kecil, dan 1 angka; untuk ganti password juga harus beda dari password lama. Berlaku untuk semua jalur yang menetapkan password (ganti, reset, admin buat/ubah akun, password awal A-09). Login tidak memeriksa kebijakan: password lama yang tidak memenuhi aturan tetap bisa dipakai dan tidak dipaksa diganti.

### Wajib ganti password (MAKE-020, ISSUE-044) [V2]
Kolom `pengguna.must_change_password` (DBV-020 bagian 4) menandai akun yang passwordnya diatur sistem atau admin, bukan
dipilih pemiliknya.

| Jalur | Penanda |
|---|---|
| Akun baru A-09 (`AccountProvisioner`: tambah pegawai B-05 password = NIP, password acak/awal dari pemanggil) | 1 |
| Admin buat akun (`POST /auth/users`) | 1 |
| Admin mengubah password akun lain (`PUT /auth/users/{id}` dengan `password`) | 1 |
| Admin mengubah password akunnya sendiri lewat Manajemen Akun | 0 (pemilik memilih sendiri) |
| Koreksi NIP B-06 (password = NIP baru) | 1 |
| Ganti password sendiri A-06 / reset lewat token email A-07 | 0 |
| Login (termasuk lazy rehash A-02b), ubah akun tanpa `password` | tidak berubah |

Penegakan:

- Login membaca penanda dari DB dan memasukkannya ke claim `must_change_password` (hanya ada bila true). Refresh
  menyalin claim itu. Setiap perubahan penanda mencabut seluruh sesi akun (reset admin, koreksi NIP, ganti/reset
  password), jadi sesi berikutnya selalu memakai nilai terbaru. Access token yang sudah terbit tetap berlaku sampai
  kedaluwarsa, seperti perubahan role — kecuali sesudah koreksi NIP: access token lama membawa NIP lama dan langsung
  ditolak 401 (CR-175, lihat "Sesi NIP basi" di atas).
- Selama claim aktif, `JwtAuthFilter` hanya meloloskan route berargumen `jwt:ganti_password`: `GET /auth/me`,
  `POST /auth/change-password`, `POST /auth/logout` (`POST /auth/refresh` tanpa filter jwt). Endpoint lain →
  **403** `{ status:"error", code:"password_change_required", message:"Password wajib diganti sebelum melanjutkan." }`.
  Route baru otomatis ikut ditolak (fail-closed).
- Frontend: route guard mengunci ke `/ganti-password` dan menyembunyikan menu. Setelah ganti password, sesi dicabut dan
  login ulang berjalan normal (penanda 0).

Legacy (`core/MY_Controller.php:214-221`) hanya memunculkan popup ganti password bila password role 2/6 masih = NIP
(md5) dan tidak memblokir menu. v2 memaksa ganti untuk semua jalur di atas, untuk semua role (deviasi [V2], ISSUE-044).

### Umur password (`expired_at`, MAKE-028) [K]

`pengguna.expired_at` = batas berlaku PASSWORD, bukan masa berlaku akun. Legacy (`core/MY_Controller.php:223-230`,
`libraries/hr/L_user.php:207`): `now > expired_at` → pengguna hanya diminta mengganti password (popup `fcp`); login
tidak ditolak. `NULL` = tidak kedaluwarsa (`new DateTime(NULL)` dibuat sesudah `$dtNow`, jadi `$dtNow > $dtPassExp`
false). Nilainya diisi trigger DB legacy (`simpeg01_struktur_lengkap_20261001.sql:8364-8382`): `pengguna_beIns` — akun
dibuat berstatus aktif → `NOW() + 1 YEAR`; `pengguna_beUpd` — password berubah dan status akhir aktif →
`NOW() + 3 MONTH`. v2 tidak memakai trigger; aturannya ada di satu titik, `App\Libraries\Auth\PasswordExpiry`
(interval di `Config\Auth::$newAccountValidityMonths` = 12 dan `$passwordValidityMonths` = 3; penambahan bulan ala MySQL,
hari dijepit ke akhir bulan).

| Jalur | `expired_at` |
|---|---|
| Akun baru aktif (A-09 `AccountProvisioner`, admin `POST /auth/users`) | now + 12 bulan (nonaktif: tidak diisi) |
| Ganti password sendiri A-06, reset lewat token email A-07 | now + 3 bulan |
| Admin mengatur password akun (lain atau sendiri) lewat `PUT /auth/users/{id}` | now + 3 bulan bila status AKHIR aktif (aktivasi + password sekaligus ikut) |
| Koreksi NIP B-06 (password = NIP baru) | now + 3 bulan untuk akun aktif |
| Akun status bukan aktif | tidak disentuh |
| Lazy rehash saat login (hash diganti, password sama), ubah akun tanpa `password` | tidak berubah |

Penegakan memakai mekanisme wajib ganti password di atas (tanpa tabel/kolom baru): bila `expired_at` tidak NULL dan
`now > expired_at` (strict), login menambahkan claim `must_change_password`, dan `user.must_change_password` pada
login/`auth/me`/daftar akun bernilai true. **Dihitung ulang di setiap login DAN refresh** (kolom dibaca dari DB), jadi sesi
yang sudah berjalan terkena begitu `expired_at` terlewati dan refresh berikutnya terjadi. Login/refresh tetap berhasil;
access token yang sudah terbit berlaku sampai TTL-nya habis (seperti perubahan role). Penanda DB `must_change_password`
tidak dinyalakan oleh kedaluwarsa; mengganti password (A-06/A-07) melepas penanda MAKE-020 sekaligus memperpanjang
`expired_at` +3 bulan, dan password yang diatur admin/sistem menyalakan penanda DAN mengisi `expired_at` baru.

### POST /auth/forgot-password
Request `{ "username", "captcha_token": "<cf-turnstile-response>" }`. 200 selalu generik `data: { accepted:true, message }`; di development (`auth.exposeResetTokenInResponse=true`) ditambah `token`, `expires_at`. Flag itu **ditolak di production** (ISSUE-021): sesudah captcha valid, forgot-password gagal 500 (ConfigException) yang sama untuk semua username tanpa menulis `forgot_attempts`; reset-password tidak terpengaruh.
422 captcha kosong/invalid — dicek PALING AWAL seperti login, sehingga percobaan tanpa captcha valid tidak tercatat di `forgot_attempts` dan tidak menghabiskan kuota username korban.
429 kalau > `auth.forgotMaxPerWindow` (3) permintaan per `auth.forgotWindowMinutes` (60) untuk username yang sama.

Pengiriman tautan (ISSUE-006, kanal final = email/K3): untuk akun aktif, tautan `{auth.resetLinkBase}#token=<token>` dikirim lewat `App\Interfaces\ResetTokenNotifierInterface`; driver dipilih `auth.resetTokenNotifier`. Token sengaja di **fragment** (`#`), bukan query: browser tidak mengirim fragment ke server, sehingga token tidak tercatat di access log web server frontend maupun header Referer (halaman reset frontend masih menerima `?token=` gaya legacy sebagai cadangan).

| Driver | Untuk | Perilaku |
|---|---|---|
| `log` (default) | development | tautan (berisi token) ditulis ke `writable/logs` — **ditolak di production** |
| `mock` | test (PHPUnit) | tautan disimpan di memori — **ditolak di production** |
| `email` | production (CR-014) | job terenkripsi ke queue `email`, dikirim SMTP oleh worker `php spark queue:work email` (cron, `README-deploy.md` §1a); butuh `email.*` + `encryption.key` |

Driver email (CR-014, `App\Libraries\Auth\EmailResetTokenNotifier`):

- Request forgot-password **tidak** menghubungi SMTP: hanya INSERT job `reset-password-email` ke `queue_jobs` (queue `email`), sehingga waktu respons tidak membedakan username terdaftar dan hasil SMTP tidak pernah mengubah respons. Antrean gagal → dicatat di log (tanpa pesan DB), respons tetap generik.
- Isi job terenkripsi (CI4 Encryption, `encryption.key`, sama untuk web dan worker; rotasi lewat `encryption.previousKeys`): `queue_jobs` dan `queue_jobs_failed` tidak memuat token, tautan, maupun alamat email. Alamat dibaca ulang worker dari `pengguna.email`.
- Worker memeriksa ulang **setiap percobaan**: token masih ada, belum dipakai/dibatalkan, belum kedaluwarsa, pemiliknya (lewat username baris token) = akun job; akun belum dihapus dan aktif; email valid. Gagal syarat → tidak dikirim, tidak dicoba ulang. **Akun aktif tanpa email** tetap di-enqueue (respons identik) lalu dilewati worker dengan log `warning` "tidak memiliki email valid" — bahan admin melengkapi email.
- SMTP gagal → dicoba ulang tiap 60 detik sampai 5 percobaan (di dalam TTL 30 menit), lalu pindah ke `queue_jobs_failed` dengan exception tersanitasi (ringkasan balasan SMTP, tanpa tautan/alamat). `php spark queue:retry` aman karena pemeriksaan diulang.
- Email HTML + teks Bahasa Indonesia, subjek "Permohonan Reset Password SIMPEG": sapaan nama akun (atau "Bapak/Ibu"), username, tombol + tautan utuh, masa berlaku (menit dan jam WIB), sekali pakai, abaikan bila tidak meminta, jangan diteruskan. Tanpa gambar eksternal; nilai di-escape.
- Guard konfigurasi (ConfigException saat driver di-resolve, sebelum lookup username → 500 sama untuk semua username; pesan hanya menyebut nama key): `email.protocol` = smtp, `email.SMTPHost`, `email.SMTPPort` 1..65535, `email.fromEmail` valid, `email.SMTPUser`/`email.SMTPPass` keduanya atau tidak sama sekali, `email.SMTPTimeout` 1..30, `email.SMTPAuthMethod` login/plain, port 465 tidak boleh + `tls`, `encryption.key` ≥ 32 byte. Production: transport terenkripsi (587 + `tls` atau 465) dan `email.fromName` wajib.
- Log tidak pernah memuat token, tautan, isi email, atau `email.SMTPPass`; alamat dimasking (`b***@domain`). Jangan memasang listener `Events::on('email')` (archive event itu memuat SMTPPass dan isi email).
- Smoke test dari server: `php spark email:test <alamat>` (email uji tanpa token).

`auth.resetLinkBase` wajib URL absolut http(s) halaman `/reset-password` frontend tanpa query/fragment; **production wajib https** (CR-014, untuk semua driver; http → 500 sama untuk semua username). Log milik service tidak memuat token; kegagalan kirim dicatat di log dan respons tetap generik. Frontend menyembunyikan halaman lupa password (`VITE_PASSWORD_RESET_ENABLED=false` → "Hubungi Admin") sampai kirim nyata lolos di Dev.

### POST /auth/reset-password
Request `{ "token", "new_password", "new_password_confirmation" }`. 200 `data: { reset:true }`.
Sukses: password baru, token ditandai terpakai, **token reset lain milik akun yang sama dibatalkan**, seluruh baris refresh token akun dihapus — semuanya dalam satu transaksi (all-or-nothing).
422 `errors.token`: "tidak valid" / "sudah pernah dipakai" / "sudah tidak berlaku lagi" (token dibatalkan karena reset lain sudah sukses) / "sudah kedaluwarsa" (TTL `auth.resetTokenTtl`, default 30 menit).
Dua request paralel untuk akun yang sama (token sama atau berbeda): hanya satu yang 200, sisanya 422.
500 bila penyimpanan gagal (error database: lock wait timeout, deadlock, dll.) — tidak ada yang tersimpan dan token belum terpakai, jadi bisa dicoba lagi.

### /auth/users (A-08)
Query index: `search` (username/nip/name LIKE), `user_level`, `status`, `id_satker` (role 1 saja), `sort` (username|nip|name|user_level|status|created_at|last_login_at), `order`, `page`, `per_page` (≤100).
Response index: `data: { items:[user...], total, page, per_page }`; `user` = `{ id_pengguna, nip (null untuk akun tanpa NIP), username, name, email, user_level, id_unit, id_satker, status, last_login_at, created_at, updated_at }`.

Parameter daftar diperiksa `App\Libraries\ListQuery` — aturan sama persis dengan daftar master `/master/{entity}` (ISSUE-019/CR-016):

| Aturan | Perilaku |
|---|---|
| **Nilai tunggal** | Setiap parameter daftar (`search`, `user_level`, `status`, `id_satker`, `sort`, `order`, `page`, `per_page`) hanya boleh berisi satu nilai teks/angka. Bentuk array atau objek — `?search[]=a`, `?status[]=1`, `?sort[]=nip`, yang sah menurut PHP — → **422** `message: "Parameter daftar tidak valid."`, `errors: { <key>: ["Parameter ini hanya boleh berisi satu nilai teks atau angka."] }`. Beberapa key salah sekaligus dikumpulkan jadi **satu** respons yang memuat semuanya. Sebelumnya 500 (`Array to string conversion`) |
| **`page`** | Bilangan bulat **1..1.000.000**. Selain itu (0, negatif, bukan angka, atau nilai yang melewati jangkauan int seperti `?page=99999999999999999999`) → **422** `errors: { page: ["Halaman harus berupa angka bulat 1 sampai 1000000."] }`; sebelumnya nilai sebesar itu membuat offset `(page - 1) * per_page` meluap → 500. Tidak dikirim atau `?page=` kosong = halaman 1 |
| **Halaman di luar data** | Halaman **valid** yang melewati jumlah data **bukan** error: tetap **200** dengan `items: []`, sedangkan `total` tetap berisi jumlah seluruh akun yang cocok |
| **`per_page`** | **Dijepit** ke 1..100 (bawaan 20), tidak ditolak: `?per_page=9999` → 100, `?per_page=0` → 1 |
| **`search`** | Dipangkas spasi di awal/akhir. `%`, `_`, dan `!` dicari sebagai **teks biasa**, bukan wildcard LIKE (`!` = ESCAPE char Query Builder CI4) — `?search=%` mencari karakter `%` dan tidak lagi mencocokkan seluruh akun |
| **Filter lain** | `user_level`, `status`, dan `id_satker` dipangkas spasi; nilai kosong = tidak menyaring. `sort` di luar allowlist → `username`, `order` selain `desc` → `ASC` (tidak berubah) |

Create `{ nip?, name?, email?, username?, password, user_level (1-8), id_unit?, id_satker?, status? }` → 201 `data: user`. Aturan akun (DBV-010/CR-013, ikut legacy `L_user`):
- `nip` angka, maks. 18 digit (NIK 16 digit Non-PNS diterima); **wajib** untuk role 2/6/7 (UL_PEGAWAI), opsional untuk role 1/3/4/5/8 (`null`/kosong = akun tanpa NIP).
- `nip` yang diisi harus terdaftar di tabel `pegawai` → bila tidak, 422 `errors.nip: ["NIP tidak terdaftar sebagai pegawai."]` (MAKE-015, prasyarat FK masuk DBV-019; berlaku juga saat menautkan NIP lewat Update).
- akun tanpa NIP wajib `name` (≤ 150) dan `username`; `username` default = NIP, maks. 100, unik, tanpa karakter
  kontrol/tak terlihat (`\p{C}`, mis. zero-width space). Pembatasan ASCII ditunda sampai audit data produksi.
- setiap field (`nip`, `name`, `email`, `username`, `password`, `user_level`, `id_unit`, `id_satker`, `status`) harus teks atau angka bulat: array/objek/boolean → 422 `errors.<field>: ["Isian harus berupa teks."]` (juga di Update dan PATCH status; `UserService` menolak ulang untuk pemanggil selain controller — tanpa itu `user_level: ["5"]` ter-cast menjadi role 1).
- `email` opsional, harus valid, ≤ 150, dan **unik** di antara akun yang belum dihapus (aktif maupun nonaktif), dibandingkan collation `utf8mb4_unicode_ci` (huruf besar/kecil dianggap sama) → 422 `errors.email: ["Email sudah dipakai akun lain."]` tanpa menyebut pemilik/satkernya (syarat DBV-010 D-6, CR-019). Kosong/`null` boleh untuk banyak akun; email akun terhapus tidak dibandingkan (belum ada fitur pulihkan akun). Kolom DB tetap tanpa UNIQUE sampai audit data legacy, jadi dua admin yang menyimpan email sama pada saat bersamaan masih bisa lolos.

Update `{ nip?, name?, email?, username?, user_level?, id_unit?, id_satker?, status?, password? }` → 200 `data: user`. `nip` hanya boleh **diisi** untuk akun yang belum punya NIP (menautkan akun ke pegawai); mengubah/menghapus NIP yang sudah ada → 422 (ganti NIP = fitur B-06). Mengubah role ke 2/6/7 tanpa NIP atau mengosongkan nama akun tanpa NIP → 422. Mengisi NIP atau mengubah role/status/password/satker mencabut seluruh sesi akun tsb (baris refresh token dihapus). Mengubah `username` membatalkan token reset password yang masih tertunda untuk username lama (token reset dipetakan ke akun lewat username). Username lama yang tidak diubah tidak dinilai ulang aturan karakter. Keunikan email hanya dinilai bila email **berubah** menurut collation (form edit selalu mengirim email): akun hasil impor yang sudah terlanjur berbagi email tetap bisa diubah field lain/dinonaktifkan, dan mengganti huruf besar/kecil saja diterima. Balapan dua admin memakai NIP/username yang sama → 422 per field (pelanggaran UNIQUE dicek ulang), bukan 500.
Status `{ "status": "0"|"1" }`. Delete → soft delete (`deleted_at`) + sesi dicabut (baris refresh token dihapus). Tidak boleh menghapus atau menonaktifkan akun sendiri (dibandingkan per `id_pengguna`).

Scoping: role 3 hanya melihat/mengubah akun dengan `id_satker` = satker di claims JWT-nya; akun lain → **403**. Di satkernya pun role 3 hanya melihat/membaca/mengubah/menonaktifkan/menghapus akun Pegawai/PTT/PPPK (2/6/7) dan akunnya sendiri; akun role 1/3/4/5/8 lain tidak muncul di daftar dan → **403** (CR-017, legacy `User::edit`/`delete`). Role 3 hanya dapat membuat akun / memberi role Pegawai/PPPK (2/7, legacy `L_user::validate_param`) dan tidak dapat mengubah role akunnya sendiri → **403**; role yang dikirim tanpa perubahan tetap diterima.
**Role PTT (6) tidak dipakai lagi (CR-405, putusan Horii 28-12-2026):** membuat akun PTT, mengubah role ke PTT, atau mengaktifkan kembali akun PTT → 422 (`errors.user_level` / `errors.status`: "Akun PTT sudah tidak digunakan."); login akun PTT selalu ditolak seperti akun nonaktif. Akun lama tetap terlihat dan dapat diubah, dihapus, atau diganti rolenya. `php spark pengguna:nonaktifkan-ptt [--dry-run]` menonaktifkan semua akun PTT yang masih aktif.
Validasi: 422 `errors` per-field (nip, name, email, username, user_level, id_unit, id_satker, password, status).

## Audit trail (A-10)
`audit_logs` — `login` dan `logout` ditulis eksplisit oleh `AuthService` (entity `pengguna`, pelaku = akun ybs); ganti password, reset password, dan seluruh CRUD akun tercatat otomatis lewat `PenggunaModel` (turunan `BaseAuditableModel`) dengan kolom hash password dimasking `***`.
Pelaku (DBV-010): `id_pengguna_actor` = id_pengguna pelaku; `nip_actor` = NIP pelaku saat kejadian (null untuk akun tanpa NIP). Keduanya null untuk proses sistem/CLI.
Jalur tanpa sesi login memakai pemilik akun sebagai pelaku (`PenggunaModel::withActor($row)`): reset password, serta update `last_login_at` dan lazy rehash saat login — setiap baris audit yang ditulis selama login ber-actor pemilik akun, bukan hanya event `login`. Pengecualian fail-open F0-04: bila INSERT audit reset gagal, reset ikut dibatalkan (500), karena di dalam transaksi kegagalannya tidak bisa dibedakan dari transaksi yang sudah di-rollback server.
