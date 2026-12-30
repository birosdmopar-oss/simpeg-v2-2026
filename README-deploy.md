# SIMPEG v2 — Deploy ke Server Dev (F0-18)

Pipeline deploy dev memakai **git bare repo + hook `post-receive`** (Tech Spec 1.4 [P]). Tidak ada CI/CD server (ADR-017): quality gate dijalankan lokal lewat `./check.sh` sebelum merge ke `main`.

**Gerbang migration (ISSUE-014 opsi A, keputusan user 29-09-2026; CR-021):** server Dev hanya dideploy dari `main` (tetap di hook, tidak bisa dikonfigurasi), hook **tidak menjalankan migration** (`RUN_MIGRATIONS=0` default), dan migration dijalankan manual lewat runbook setelah approval DB Validator. Release yang membawa migration tertunda dibangun tetapi **ditahan** (tidak diaktifkan) sampai migrate manual selesai, supaya kode baru tidak berjalan di atas skema lama; `rollback.sh` juga menolak mengaktifkan release yang migration-nya masih tertunda.

```
operator ── git push dev (main) ──▶ bare repo (server dev) ── hook post-receive ──▶ build release baru
                                                                          composer install --no-dev
                                                                          npm ci && npm run build
                                                                          php spark migrate:status (hanya membaca)
                                                                           ├─ tidak ada yang tertunda → symlink current -> release baru
                                                                           └─ ada yang tertunda       → release DITAHAN, migrate manual (§3a)
```

File terkait di repo ini:

| File | Fungsi |
|---|---|
| `deploy/post-receive` | Hook yang dipasang di `<BARE_REPO>/hooks/post-receive` di server dev |
| `deploy/rollback.sh` | Pindahkan symlink `current` ke release sebelumnya / release tertentu (juga untuk mengaktifkan release yang ditahan); menolak release yang migration-nya masih tertunda |
| `check.sh` | Quality gate lokal (wajib lolos sebelum merge) |

---

## 1. Setup satu kali di server dev

Prasyarat di server: `git`, `php` dengan patch aman (+ ext mysqli, intl, mbstring, json), `composer`, `node` dengan patch aman + `npm`, MySQL 8.x, web server (nginx/Apache).

**Versi minimum aman (CR-094, ISSUE-053 dan ISSUE-054) — ditegakkan sejak CR-154:**

| Runtime | Seri yang diterima | Alasan |
|---|---|---|
| PHP | 8.4.x ≥ **8.4.27** (dipakai proyek dan CI); 8.3.x ≥ **8.3.36** | PHP2Shell, CVE-2026-109618 / CVE-2026-109619 (RCE di PHP core) |
| Node.js | 24.x ≥ **24.22.1** (dipakai proyek dan CI, lihat `frontend/.nvmrc`); 26.x ≥ **26.15.1** (Active LTS, mis. mesin dev); 22.x ≥ **22.23.4** | Node2Shell, CVE-2026-111497 (dekoder Brotli). Seri 26: CVE-2026-143945 (RCE `JSON.parse()` di V8, 26.x ≤ 26.15.0; seri 22/24 tidak terdampak; CR-335). Node 20 sudah EOL dan tidak mendapat patch. |

Seri lain ditolak (default aman), termasuk seri yang sudah dipatch tetapi tidak diuji proyek (PHP 8.2.35 / 8.5.12, Node 25).

**Menambah seri baru** (atau menaikkan minimum sesudah CVE baru) = satu CR yang mengubah bersamaan:
1. `deploy/cek-versi-runtime.sh` — **satu-satunya tempat** daftar seri: blok `case "$runtime:$seri"` (mis. tambah baris
   `php:8.5) minimum=8.5.12 ;;` atau `node:28.*) minimum=28.x.y ;;`), lalu teks `aman=` dan komentar daftar di kepala berkas;
2. `deploy/cek-versi-runtime.test.sh` — kasus seri baru: tepat minimum → 0, satu patch di bawahnya → 1 (hapus kasus "ditolak" lama
   seri itu);
3. Node saja: `frontend/package.json` + entri root `package-lock.json` `engines.node` (mis. `… || >=28.x.y <29`), dan
   `NODE_VERSION`/`.nvmrc` bila proyek pindah seri;
4. tabel di atas.

CI menjalankan `cek-versi-runtime.test.sh` (job static), jadi daftar dan kasus uji yang tidak cocok langsung merah.

Penegakan:
- **CI** (`.github/workflows/quality-gate.yml`): langkah "Guard versi PHP/Node aman" sesudah setup PHP/Node gagal bila runtime runner di
  luar tabel. Logika guard diuji dengan versi tiruan (`deploy/cek-versi-runtime.test.sh`).
- **Deploy** (`deploy/post-receive`): sebelum `composer install`, hook menjalankan `deploy/cek-versi-runtime.sh` dari release untuk
  `PHP_BIN` dan `NODE_BIN` (deploy.env; default `node` di direktori `NPM_BIN` bila berupa path; bila `NODE_BIN` berupa path,
  direktorinya disisipkan di depan `PATH` supaya `npm ci`/`npm run build` memakai node yang sama). Ditolak → build gagal, release dihapus,
  `current` dan database tidak disentuh.
- **npm** (`frontend/.npmrc` `engine-strict=true`, `engines.node` `>=22.23.4 <23 || >=24.22.1 <25 || >=26.15.1 <27`): `npm ci` menolak Node di luar rentang.
- `composer.json` tetap `php ^8.2`: menaikkan batasnya mengubah hash `composer.lock` (perlu `composer update --lock`), jadi tidak
  dilakukan di CR-154; guard CI + post-receive sudah menolak PHP rentan.

Verifikasi di server (tanpa build), dari checkout repo atau release terbaru:

```bash
PHP_BIN=/path/ke/php bash deploy/cek-versi-runtime.sh php
NODE_BIN=/path/ke/node bash deploy/cek-versi-runtime.sh node
```

Keluaran `==> [cek-versi-runtime] … aman` = lolos; `!!  … DITOLAK` (exit 1) = perbarui runtime dulu.

PHP untuk unduhan PDF dokumen F-09 (MAKE-037, ADR-034): `memory_limit` ≥ 256M dan batas waktu request ≥ 30 detik (`max_execution_time` PHP-FPM serta timeout proxy web server, mis. `fastcgi_read_timeout`). PDF 1.700 baris terukur ±238 MB dan ±10 detik di mesin dev.

PHP untuk impor Slip Gaji (CR-177): `memory_limit` ≥ **512M**, batas waktu request ≥ 60 detik, dan RAM bebas ±1 GB per impor yang berjalan bersamaan. Template resmi terisi penuh (10.000 baris, 360.036 sel) terukur ±8 detik, puncak memori PHP +214 MB, dan puncak RSS proses ±612 MB; berkas sah terberat yang masih diterima (390 ribu sel teks pendek) PHP +258 MB (fatal pada 256M) dan RSS ±925 MB. RSS jauh di atas `memory_limit` karena pohon XML yang dibangun PhpSpreadsheet (libxml) tidak dihitung `memory_limit`. Berkas di luar anggaran ditolak 422 sebelum dimuat; rincian: `backend/app/Libraries/Presensi/README.md` BB-1..BB-11.

Database: koneksi aplikasi berjalan strict (`strictOn = true`) dan tabel memakai `utf8mb4_unicode_ci`. Sebelum deploy yang memuat DBV-010 (migration `2026-09-25-1300xx`), ikuti runbook `backend/docs/db-review/A-01-auth-schema.md` Bagian 9.8: cek versi/`sql_mode`/collation server (MySQL 8 vs MariaDB 10.4, D-11), `ALTER DATABASE` oleh DBA, bersihkan data QA, deploy di luar jam kerja (semua pengguna login ulang sekali). Migration-nya sendiri dijalankan manual (§3a), bukan oleh hook.

```bash
# 1) Bare repo
sudo mkdir -p /srv/git/simpeg-v2.git && cd /srv/git/simpeg-v2.git
sudo git init --bare
# main di server Dev hanya boleh maju: tolak force-push dan penghapusan branch
sudo git config receive.denyNonFastForwards true
sudo git config receive.denyDeletes true
sudo chown -R deploy:deploy /srv/git/simpeg-v2.git

# 2) Struktur aplikasi
sudo mkdir -p /var/www/simpeg-v2/{releases,shared/writable,logs}
sudo chown -R deploy:deploy /var/www/simpeg-v2

# 3) .env backend (berisi secret — TIDAK dari git). Isi dari backend/.env.example
cp backend/.env.example /var/www/simpeg-v2/shared/backend.env
vi /var/www/simpeg-v2/shared/backend.env      # CI_ENVIRONMENT=production (JANGAN development di server: Debug Toolbar + berkas debugbar per request), database.*, jwt.secret, cors.allowedOrigins, dst.
# Lupa password (ISSUE-006): auth.resetLinkBase = URL frontend server ini + /reset-password (production: https).
# Driver auth.resetTokenNotifier=log menulis tautan reset ke writable/logs dan DITOLAK di production; production memakai
# auth.resetTokenNotifier=email + blok email.* + encryption.key + worker antrean (§1a).
# Di production juga DITOLAK: auth.captchaDriver=mock dan auth.exposeResetTokenInResponse=true (ISSUE-021).

# (opsional) .env.local frontend — VITE_PASSWORD_RESET_ENABLED=true hanya kalau kanal reset di backend aktif
printf 'VITE_API_BASE_URL=https://simpegdev.example.go.id/api/v1\n' > /var/www/simpeg-v2/shared/frontend.env.local

# 4) writable/ persisten (cache, logs, uploads) — salin dari backend/writable repo
cp -r backend/writable/. /var/www/simpeg-v2/shared/writable/ && chmod -R ug+rw /var/www/simpeg-v2/shared/writable

# 5) Pasang hook + konfigurasinya
cp deploy/post-receive /srv/git/simpeg-v2.git/hooks/post-receive
chmod +x /srv/git/simpeg-v2.git/hooks/post-receive
cat > /srv/git/simpeg-v2.git/hooks/deploy.env <<'EOF'
DEPLOY_ROOT=/var/www/simpeg-v2
KEEP_RELEASES=5
# 0 = hook tidak menjalankan migration; migrate manual lewat runbook setelah approval DBV (§3a)
RUN_MIGRATIONS=0
# PHP_BIN=/usr/bin/php8.4  COMPOSER_BIN=/usr/local/bin/composer  NPM_BIN=/opt/node-24/bin/npm  NODE_BIN=/opt/node-24/bin/node
# NODE_BIN berupa path → direktorinya disisipkan di depan PATH, jadi npm memakai node yang sama dengan yang dicek guard (CR-154)
# Tidak ada DEPLOY_BRANCH: hook selalu mendeploy main (ISSUE-014)
EOF

# 6) rollback helper + konfigurasi yang sama dengan hook (DEPLOY_ROOT, PHP_BIN)
cp deploy/rollback.sh /var/www/simpeg-v2/rollback.sh && chmod +x /var/www/simpeg-v2/rollback.sh
ln -sfn /srv/git/simpeg-v2.git/hooks/deploy.env /var/www/simpeg-v2/deploy.env
```

`RUN_MIGRATIONS` hanya dibaca dari `deploy.env`; nilai dari environment proses git diabaikan. `RUN_MIGRATIONS` selain `0`/`1` membuat hook menolak deploy (`DIBATALKAN`, tanpa build dan tanpa menyentuh database). `RUN_MIGRATIONS=1` (hook menjalankan `php spark migrate --all` setelah build) hanya untuk kasus khusus, mis. server uji sekali pakai tanpa prasyarat runbook; server Dev memakai `0`.

Branch yang dideploy selalu `main` dan tidak bisa diubah. `deploy.env` lama yang masih berisi `DEPLOY_BRANCH` dengan nilai selain `main` (dulu default hook `dev`) juga membuat hook menolak deploy (`DIBATALKAN`); hapus barisnya.

`rollback.sh` membaca `deploy.env` di sampingnya (symlink langkah 6) sama seperti hook: `DEPLOY_ROOT` dan `PHP_BIN` diambil dari sana. Tanpa file itu, `DEPLOY_ROOT` = direktori tempat `rollback.sh` dipasang; nilai `DEPLOY_ROOT` dari environment shell diabaikan.

Web server mengarah ke symlink `current`. Dengan OPcache aktif, symlink **wajib** di-resolve lewat `$realpath_root` dan/atau php-fpm di-reload sesudah switch (§1o butir 3); tanpa itu worker bisa mencampur kode release lama dan baru:

- API (CI4): document root `/var/www/simpeg-v2/current/backend/public`
- SPA (Vue): root `/var/www/simpeg-v2/current/frontend/dist` dengan fallback `try_files $uri /index.html`

Contoh nginx (ringkas):

```nginx
# konteks http (sekali): Content-Disposition berkas arsip legacy (§1l)
map $uri $disposisi_berkas {
    ~*\.(pdf|jpe?g|png|gif)$  inline;
    default                   attachment;
}

server {
    server_name simpegdev.example.go.id;
    root /var/www/simpeg-v2/current/frontend/dist;
    location / { try_files $uri $uri/ /index.html; }

    location /api/ {
        root /var/www/simpeg-v2/current/backend/public;
        try_files $uri /index.php$is_args$args;
    }

    # Jalur kompatibilitas legacy untuk sistem lain (SIMAPI, MuDig, E-Talenta), §1h–§1j. WAJIB ke PHP, bukan ke SPA:
    # tanpa dua blok ini `/simapi/...` dan `/services/...` jatuh ke `location /` dan klien menerima index.html (CR-158).
    location /simapi/ {
        root /var/www/simpeg-v2/current/backend/public;
        try_files $uri /index.php$is_args$args;
    }
    location /services/ {
        root /var/www/simpeg-v2/current/backend/public;
        try_files $uri /index.php$is_args$args;
    }

    # F-10 (PRD F-10 §7, F10-18 (a)): berkas arsip LEGACY lewat URL publik, persis legacy. Tanpa PHP, tanpa listing (§1l).
    # Berkas unggahan v2 (kunci YYYY/MM/<32 hex>) SENGAJA tidak ada di sini: privat lewat endpoint aplikasi `buka`.
    # Prefix ^~ wajib, supaya blok regex PHP di bawah tidak pernah terpakai untuk /berkas/.
    location ^~ /berkas/ {
        autoindex off;
        access_log off;
        log_not_found off;
        disable_symlinks on from=/var/www/simpeg-v2/shared/writable/uploads/lampiran;
        types { application/pdf pdf; image/jpeg jpg jpeg; image/png png; image/gif gif; }
        default_type application/octet-stream;

        location ~ "^/berkas/(?<kunci>arsip/(?:[^/.][^/]*/)*[^/.][^/]*)$" {
            alias /var/www/simpeg-v2/shared/writable/uploads/lampiran/$kunci;
            include snippets/simpeg-berkas-header.conf;
        }
        location ~ "^/berkas/(?<kunci>assets/upload/(?:[^/.][^/]*/)*[^/.][^/]*)$" {
            alias /var/www/simpeg-v2/shared/writable/uploads/lampiran/$kunci;
            include snippets/simpeg-berkas-header.conf;
        }
        return 404;
    }

    location ~ ^/(api/)?index\.php {
        root /var/www/simpeg-v2/current/backend/public;
        # Batas body untuk SEMUA request PHP (/api/ dan /services/ berakhir di sini lewat try_files): §1o butir 5 (usulan)
        client_max_body_size 13M;
        include fastcgi_params;
        # §1h: header Basic/Bearer klien layanan dan token SIMAPI harus sampai ke PHP (tanpa ini: "Authentication failed")
        fastcgi_param HTTP_AUTHORIZATION $http_authorization;
        # $realpath_root = path release nyata di balik symlink `current` (§1o butir 3, usulan)
        fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        # php8.4-fpm harus ≥ 8.4.27 (seri 8.3: ≥ 8.3.36) — PHP2Shell, CVE-2026-109618/109619; daftar = deploy/cek-versi-runtime.sh (CR-154)
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
}
```

> Catatan infrastruktur (ADR Bagian 5): BSrE dan server Arsip berada di jaringan internal — server dev harus berada di jaringan yang sama / VPN saat integrasi real (Fase 6).
>
> Keputusan reviewer CR 16-10-2026 (saran DB Validator, review PR #27 §7): satu alamat host DB internal yang tersisa di komentar migration `2026-09-23-000000_AlterBatch1KeSkemaLegacy.php` dan di riwayat git **diterima sebagai risiko rendah** (alamat privat, tidak terjangkau dari luar). Komentar migration tidak diedit (aturan migration di `main`) dan riwayat git tidak ditulis ulang; dokumen baru tetap tidak boleh memuat alamat/host internal (CR-048).

### 1a. Email tautan reset password (CR-014, ISSUE-006)

Driver `auth.resetTokenNotifier = email` **tidak** mengirim SMTP di dalam request forgot-password: request hanya memasukkan job terenkripsi ke queue `email` (tabel `queue_jobs`), lalu worker antrean yang mengirim. **Tanpa worker, email reset tidak pernah terkirim** (respons forgot-password tetap sukses generik).

1. Isi di `shared/backend.env` (jangan commit; kredensial SMTP legacy di `constants.php` lama **tidak dipakai ulang** dan wajib dirotasi):

   ```ini
   auth.resetTokenNotifier = email
   auth.resetLinkBase = https://simpegdev.example.go.id/reset-password
   encryption.key = <keluaran php spark key:generate --show, sudah berawalan hex2bin:>   # minimal 32 byte; SAMA untuk web dan worker
   email.protocol = smtp
   email.fromEmail = <alamat pengirim domain instansi>
   email.fromName = SIMPEG
   email.SMTPHost = <host relay instansi>
   email.SMTPPort = 587          # 587 + tls (STARTTLS) atau 465 + '' (TLS implisit)
   email.SMTPCrypto = tls
   email.SMTPUser = <akun SMTP>  # kosongkan bersama SMTPPass bila relay per IP
   email.SMTPPass = <password SMTP>
   email.SMTPTimeout = 10
   ```

   `.env` disalin hook ke setiap release saat deploy, jadi perubahan `shared/backend.env` baru berlaku sesudah deploy berikutnya (atau salin manual ke `current/backend/.env`). Salah konfigurasi membuat forgot-password gagal 500 yang sama untuk semua username (pesan log hanya menyebut nama key). Pengirim wajib domain instansi lewat relay instansi (Gmail dengan `fromEmail` domain kementerian gagal SPF/DKIM dan masuk spam). Sertifikat server SMTP harus valid: jangan mematikan verifikasi TLS.

2. Worker lewat cron user `deploy` (pakai symlink `current`, jadi kode baru ikut terpakai sesudah deploy; `flock` mencegah dua worker berjalan bersamaan):

   ```bash
   # /etc/cron.d/simpeg-v2-queue-email
   * * * * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-queue-email.lock php spark queue:work email --stop-when-empty --max-time 55 >> /var/www/simpeg-v2/logs/queue-email.log 2>&1
   ```

   Job dicoba ulang tiap 60 detik sampai 5 percobaan (masih di dalam masa berlaku token 30 menit). Setiap percobaan memeriksa ulang token (belum dipakai/kedaluwarsa) dan akun (aktif, email valid); akun tanpa email dilewati dengan log `warning` "tidak memiliki email valid" — bahan admin melengkapi email akun.

3. Smoke test sesudah konfigurasi: `cd /var/www/simpeg-v2/current/backend && php spark email:test <alamat uji>` (email uji tanpa token; hanya mencetak hasil dan ringkasan balasan SMTP, tidak pernah password). Lalu uji alur penuh dari halaman lupa password dan periksa `php spark queue:failed` (job gagal permanen; isi tetap terenkripsi). Setelah gagal diperbaiki: `php spark queue:retry all -queue email` aman karena pemeriksaan token diulang.

4. Pantau: baris `queue_jobs` queue `email` yang lebih tua dari 10 menit berarti worker tidak berjalan. `VITE_PASSWORD_RESET_ENABLED=true` di frontend baru dinyalakan setelah kirim nyata lolos di Dev. Hook `post-receive` tidak menjalankan worker (ranah CR-021).

### 1b. Push notifikasi layanan (MAKE-023, PRD Fase 4 §6.6.3)

Notifikasi layanan (cuti, TB, IB, PMK) ditulis ke `inbox`/`inbox_msg` v2 di dalam transaksi bisnis; push-nya **tidak** dikirim di dalam request, melainkan satu job `push-notif` per `inbox_msg` di queue `push` (tabel `queue_jobs`) yang diantrekan sesudah commit. Di Fase 4 adapter push = mock (tidak ada koneksi jaringan; payload hanya tercatat di log), jadi tanpa worker notifikasi `inbox` tetap tersimpan tetapi `inbox_msg.push_status` tinggal `0` (antre).

Worker lewat cron user `deploy` (pola sama dengan §1a):

```bash
# /etc/cron.d/simpeg-v2-queue-push
* * * * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-queue-push.lock php spark queue:work push --stop-when-empty --max-time 55 >> /var/www/simpeg-v2/logs/queue-push.log 2>&1
```

Job dicoba ulang tiap 60 detik sampai 5 percobaan, lalu pindah ke `queue_jobs_failed` (`php spark queue:failed`); tidak retry selamanya. Penerima tanpa token perangkat (`firebase_token`) ditandai `push_status = 3` tanpa galat. Pantau: baris `queue_jobs` queue `push` yang lebih tua dari 10 menit berarti worker tidak berjalan; `inbox_msg.push_status = 2` berarti push gagal (log `[NotifikasiService]` / `[MockFcmAdapter]`).

### 1c. E-sign BSrE (MAKE-065, PRD Fase 6 §7.2 H-02)

Driver real: `integrations.esign.driver = bsre` di `.env` server, dengan `baseUrl` (alamat gateway BSrE), `username`/`password` (client id/secret Basic), `tlsVerify`, `caBundle`, dan `timeout`. Nilai hanya di `.env` server, tidak di repo. Konfigurasi kosong atau tidak sah membuat `esignGateway` gagal saat dibuat (pesan menyebut nama kunci, tanpa nilai).

**TLS — keputusan Horii 03-11-2026 (kartu Catatan Teknis): ikut legacy.** `integrations.esign.tlsVerify = false` diizinkan **khusus e-sign**. Dengan nilai itu peer dan host gateway tidak diverifikasi, sama dengan legacy. Bawaan repo tetap `true`, dan BKN selalu wajib `true`. Risikonya: koneksi bisa disadap/dipalsukan oleh pihak di jaringan antara server dan gateway (*man-in-the-middle*), padahal NIK dan passphrase ikut terkirim. Selama `false`, aplikasi menulis peringatan sekali per proses di log, dan `php spark integrasi:status` serta `php spark integrasi:uji-koneksi esign` menampilkan `TLS BSrE: TIDAK DIVERIFIKASI`. Pengaman lain tetap berlaku: NIK, passphrase, dan kredensial disensor dari semua log; passphrase tidak disimpan; tanda tangan sukses hanya bila balasan berupa PDF; redirect tidak diikuti.

Langkah upgrade ke TLS ketat (cukup lewat `.env`, tanpa ubah kode):

1. Pastikan gateway diakses lewat `https://` dan cek sertifikatnya, mis. `openssl s_client -connect <host>:443 -showcerts` dari server aplikasi. Catat penerbitnya; jangan tulis host/IP di repo.
2. Bila sertifikat diterbitkan CA internal, simpan berkas CA (PEM) **di luar repo dan webroot**, lalu isi `integrations.esign.caBundle = <path berkas>`. Kosongkan bila CA publik (memakai CA sistem).
3. Set `integrations.esign.tlsVerify = true`.
4. Jalankan `php spark integrasi:uji-koneksi esign`: harus `TLS BSrE: diverifikasi.` dan `Uji koneksi esign OK`. Path `caBundle` yang salah gagal saat konfigurasi dibaca.
5. Lakukan satu tanda tangan uji (surat cuti uji oleh PyB bersertifikat), lalu periksa `esign_hist` status `1`.

**URL publik QR surat cuti (Q6-22/Q6-23).** Isi `layanan.urlPublikSurat = https://<alamat publik SIMPEG>/` di `.env` server **sebelum tanda tangan pertama**. QR kaki surat berisi `<dasar>/verify/surat-cuti/{token}` dan QR tanda tangan berisi `<dasar>/api/v1/publik/surat-cuti/{token}/pdf`; keduanya dibekukan permanen di PDF ber-TTE, jadi alamat ini tidak boleh berubah sesudah dipakai. Di production nilai kosong, bukan URL absolut, atau bukan `https` membuat layanan token gagal saat dibuat (pesan menyebut kunci, tanpa nilai). Di luar production nilai kosong memakai `app.baseURL`.

**Cabut akses publik satu surat cuti** (mis. surat dibatalkan, PDF beredar ke pihak yang tidak berhak). Akses berlaku sampai dicabut (Q6-22):

```bash
php spark surat-cuti:token --id=<id_riwayat_cuti>             # lihat status: aktif / nonaktif / belum ada
php spark surat-cuti:token --id=<id_riwayat_cuti> --nonaktif  # halaman verifikasi + PDF publik → 404
php spark surat-cuti:token --id=<id_riwayat_cuti> --aktif     # pulihkan token yang sama
```

Setiap perubahan tercatat di `audit_logs` (`entity` `surat_cuti_token`, `jenis_audit` `cuti.token_surat`, `sumber` `cli`). Keluaran hanya status, tanpa token, URL, atau NIP. Token surat yang sudah ber-TTE tidak bisa diganti (DBV-030 Q3), hanya dinonaktifkan. Menghapus cuti menghapus tokennya juga (DBV-030 Q2).

**`services/s_esign` untuk MuDig (F6-16, MAKE-065 B4b).** Endpoint `GET|POST services/s_esign/check_user?nik=` dan `POST services/s_esign/sign_pdf` (multipart) memakai gateway yang sama (`integrations.esign.*`); NIK dikirim MuDig langsung, bukan dari `pegawai.nik`.

1. Prasyarat §1h: Nginx meneruskan `/services/` ke backend v2 dan header `Authorization` sampai ke PHP.
2. Buat klien MuDig dengan hak `esign` (bisa digabung dengan `stat`/`dm` pada klien yang sama):
   `php spark integrasi:klien buat --nama="MuDig" --username=<huruf-kecil> --jenis=3 --hak=esign[,stat,dm] [--ip=<ip/cidr>]`.
3. Batas unggahan (`Config\EsignMudig`, bisa diubah lewat `.env` `esignmudig.pdfMaks`/`esignmudig.gambarMaks` — prefiks HURUF KECIL, byte): PDF maks 10 MB,
   gambar tanda tangan (`imageTTD`, JPEG/PNG) maks 2 MB. Nginx `client_max_body_size` minimal 12 MB (disarankan 13M karena overhead
   multipart) di blok yang menjalankan PHP, `location ~ ^/(api/)?index\.php` contoh §1 — blok `location /services/` dan `/api/` di
   contoh itu hanya `try_files` ke `index.php` (§1j), jadi batas yang dipasang di sana tidak berlaku (§1o butir 5) — dan PHP
   `upload_max_filesize`/`post_max_size` setara; kalau tidak, permintaan besar ditolak sebelum
   sampai aplikasi. Lewat batas di aplikasi → `status` "2" "Invalid parameter.".
4. Kontrak untuk PIC MuDig (PN-4, re-handshake): parameter, parameter wajib (`nik`, `passphrase`, `file`, `imageTTD`), dan amplop
   `{"status":"1"|"2","msg","data"}` (status string) sama dengan legacy. Yang berubah: auth (username + rahasia baru, gagal → HTTP 401),
   `file` dan `imageTTD` dikirim sebagai **unggahan berkas** (bukan path server), dan PDF ber-TTE dikembalikan sebagai base64 di
   `data.signed_file` (bukan path server).
5. Setiap percobaan tanda tangan tercatat di `esign_hist`; `modul` bawaan `MuDig` bila tidak dikirim. Pengecualian: bila pencatatan gagal
   sesudah BSrE mengembalikan PDF ber-TTE, PDF tetap dikembalikan ke MuDig dan kegagalan hanya ada di log aplikasi (`[s_esign] esign_hist
   gagal dicatat`) — periksa log itu bila riwayat tanda tangan tidak lengkap.
6. **Wajib di `php.ini` produksi: `zend.exception_ignore_args = On`** (bawaan php.ini-production). Tanpa ini argumen fungsi (mis. baris
   SQL berisi NIK) dapat ikut tercetak di trace exception/log; `#[\SensitiveParameter]` hanya melindungi parameter yang ditandai.
7. Keterbatasan (ikut legacy): tidak ada pembatas percobaan passphrase per penanda tangan di `s_esign`; yang berlaku hanya throttle per
   klien (§1h).

### 1d. Push FCM HTTP v1 (Fase 6 H-04, MAKE-066)

Driver `fcm` mengganti mock dengan FCM **HTTP v1** (OAuth2 service account; FCM Legacy API/server key legacy sudah dihentikan Google). Worker tetap cron `queue:work push` di §1b; job di queue `push`:

| Job | Isi | Kanal |
|---|---|---|
| `push-notif` | notifikasi layanan (`inbox_msg`) cuti/TB/IB/PMK [K `fcmQueue_layanan`] | web (akun ber-NIP penerima) |
| `push-riwayat` | riwayat/usulan/LKH/Konket ke penerima legacy (admin pembawah, atasan LKH, petugas Karpeg/Kariskarsu, pegawai) | web |
| `push-pesan` | Android dengan teks & `data` legacy `andr_notif_queue`: cuti (ajukan/ubah → atasan, keputusan → pemohon + PyB), LKH (ajukan/ubah → atasan, proses → pegawai), Konket (proses → pemohon + peserta dinas gabungan); titik sambung Halo Simpeg Fase 8 | Android (`firebase_token.platform` 2, per NIP) |
| `fcm-topik` | keanggotaan topik `pegawai_blm_masuk` / `pegawai_blm_pulang` / `pegawai_blm_lkh` sesudah presensi/LKH | Android |

1. Proyek Firebase **sama dengan legacy** (PN-3): topik presensi dan app Android memakai proyek itu. Pesan ke topik tetap dikirim **di luar SIMPEG** (Firebase console / penjadwal luar) seperti legacy.
2. Buat service account dengan peran pengirim FCM, unduh berkas JSON-nya ke server di **luar repo dan luar webroot**, mis. `/etc/simpeg-v2/fcm-sa.json`, pemilik user PHP-FPM/`deploy`, `chmod 600`. Jangan pernah commit berkas ini atau menempelkan isinya ke tiket/chat.
3. Isi `shared/backend.env`:

   ```ini
   integrations.push.driver = fcm
   integrations.push.projectId = <ID proyek Firebase>
   integrations.push.credentialsPath = /etc/simpeg-v2/fcm-sa.json
   ```

   Konfigurasi kosong atau berkas tidak terbaca → adapter gagal saat dibuat (job masuk `queue_jobs_failed`, pesan menyebut nama key saja).

   Uji dari server sesudah konfigurasi (CR-101): `php spark integrasi:uji-koneksi fcm` — meminta token akses OAuth baru lalu
   `messages:send` dengan `validate_only` ke topik uji, jadi **tidak ada pesan yang sampai ke perangkat**. Harus
   `Uji koneksi fcm OK`. `GAGAL: token akses OAuth …` = berkas/kunci service account salah atau dicabut; `PERMISSION_DENIED`
   = service account tanpa peran pengirim FCM; `NOT_FOUND` = `projectId` salah. Keluaran tanpa projectId/token/kunci.
4. Frontend (web push): isi konfigurasi web Firebase proyek yang sama di `frontend/.env.production` (`VITE_FIREBASE_*`, lihat `frontend/.env.example`). Nilai web Firebase bukan rahasia, tetapi tetap tidak disalin dari `header.php` legacy; ambil dari Firebase console.
5. Token web (`platform` 1) didaftarkan SPA lewat `POST api/v1/integrasi/fcm-token`. **Token Android (`platform` 2) tidak punya endpoint di SIMPEG v2** (legacy pun tidak): backend app mobile di luar repo yang menulis `firebase_token` legacy harus diarahkan menulis ke `firebase_token` DB v2 — `nip` pemilik, `platform` = 2, `fcm_token`, `token_hash` = SHA-256 heks token (unik per `nip` + `token_hash`), `id_pengguna` NULL. Siapa dan bagaimana caranya = pertanyaan cutover DEPLOY-001.1 (PRD Fase 6 §7.4); sampai terjawab, push Android dan topik presensi tidak punya penerima. Token yang dilaporkan FCM tidak terdaftar dihapus otomatis.
   Kontrak `data` push Android mengikuti legacy apa adanya (`{title, body, data: JSON baris sumber + kolom tambahan legacy}`, mis. cuti `file_bukti_url` + `status_str`) karena app Android bergantung padanya; TB/IB/PMK tidak dikirim ke Android (legacy pun tidak).
6. Berkas service account wajib ber-`token_uri` `https://oauth2.googleapis.com/token` (berkas lain ditolak). Kunci privat dibaca dari berkas hanya saat menandatangani JWT; **token akses OAuth (±1 jam) disimpan di cache aplikasi** (handler cache CI4, bawaan berkas di `writable/cache`) — pastikan `writable/` tidak terjangkau dari web dan hanya dibaca user PHP (satu-satunya pengecualian: dua pola berkas arsip legacy di bawah `uploads/lampiran`, §1l; `writable/cache` tidak pernah).
7. Batas [V2]: maks 10 token web per akun (yang terlama dibuang), pendaftaran token dibatasi 20 permintaan/60 detik per akun (429).
8. Pantau: `integrasi_log` layanan `fcm` (status code + pesan teredaksi; token tidak pernah tercatat) dan `php spark queue:failed`; galat per token pada topik presensi (HTTP 200 dengan `results[].error`) tercatat sebagai `warning` `[fcm-topik]` di log aplikasi dan hitungannya ada di hasil job.

### 1e. BKN e-Kinerja & SIASN (Fase 6 H-10/H-03, MAKE-063/064/067)

Integrasi keluar ke BKN berjalan lewat command terjadwal dan satu worker antrean, tanpa panggilan BKN di dalam request
pengguna. Ringkasan modul: `backend/app/Libraries/Bkn/README.md`, `backend/app/Libraries/Siasn/README.md`.

**Urutan aktivasi (sekali, sesudah cutover data):**

1. Isi `shared/backend.env` (nilai hanya di server; daftar kunci lengkap di `backend/.env.example` blok "BKN e-Kinerja &
   SIASN"): `integrations.bkn.baseUrlApi`, `baseUrlEkinerja`, `tokenUrlGateway`, `tokenUrlSso`, `clientId`/`clientSecret`,
   `ssoClientId`/`ssoUsername`/`ssoPassword` (+ `ssoTotp` bila dipakai), token e-Kinerja (`ekinerjaToken` statis **atau**
   `ekinerjaApiUser`/`ekinerjaApiPass` + `ekinerjaSso*`), untuk dorong jabatan `siasnInstansiId`/`siasnSatkerId`/
   `siasnUnorBawaan`, lalu `integrations.siasn.driver = bkn`. `integrations.bkn.tlsVerify` **wajib** `true` (berbeda
   dengan e-sign §1c). Konfigurasi kosong/tidak sah → command/job gagal dengan nama kunci saja, tanpa nilai.
2. **Sesudah impor `pengguna` dan sebelum cron diaktifkan:** `php spark integrasi:siapkan-akun-sistem` (idempoten). Akun
   `sistem.integrasi` dipakai sebagai pelaku `updated_by`; tanpa akun ini semua command BKN/SIASN keluar 1 (DBV-027 §4,
   Z-1 opsi c). Akun menyimpang dilaporkan nama kolomnya saja dan tidak diperbaiki otomatis.
3. Uji koneksi manual dari server: `php spark integrasi:uji-koneksi bkn` (token e-Kinerja + `GET referensi/periode`, hanya
   baca) dan `php spark integrasi:uji-koneksi siasn` (token gateway + SSO, tanpa data pegawai). Uji ini **tidak** bagian
   `check.sh`.
4. Uji kering satu per satu dengan `--dry-run` (tanpa tulis; permintaan GET ke BKN tetap dikirim untuk `siasn:tarik`), lalu
   aktifkan cron di bawah.

**Worker antrean `integrasi`** — job `bkn-tarik` dari tombol admin "tarik ulang e-Kinerja" (`POST api/v1/integrasi/bkn/tarik`,
super admin). Pola sama dengan §1a/§1b (antrean ini terpisah dari `push`):

```bash
# /etc/cron.d/simpeg-v2-queue-integrasi
* * * * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-queue-integrasi.lock php spark queue:work integrasi --stop-when-empty --max-time 55 >> /var/www/simpeg-v2/logs/queue-integrasi.log 2>&1
```

**Jadwal command (PRD Fase 6 §6.4).** Jam = WIB; sesuaikan bila zona waktu server bukan WIB. Jadwal SIASN di bawah adalah
**usulan sementara** dengan batas usang legacy (6 jam / 1 hari [K `SS/*`]) dan wajib dicocokkan dengan crontab server
legacy (**PN-5**) sebelum go-live. Pola baku crontab (lock, log, pemantauan) ditetapkan ADR-037 (Jalur A); bila ADR-037
berbeda, ADR-037 yang berlaku dan baris di bawah disesuaikan.

```bash
# /etc/cron.d/simpeg-v2-integrasi-bkn  (contoh; variabel lingkungan cron, satu per baris)
B=/var/www/simpeg-v2/current/backend
L=/var/www/simpeg-v2/logs
# e-Kinerja (H-10): periode baru harian; SKP periodik periode terpilih + satu periode sebelumnya (--sebelumnya)
0  1 * * *   deploy cd $B && flock -n /tmp/simpeg-v2-bkn-tarik-periode.lock php spark bkn:tarik-periode                   >> $L/bkn.log 2>&1
0  2 * * *   deploy cd $B && flock -n /tmp/simpeg-v2-bkn-tarik-skp-periodik.lock php spark bkn:tarik-skp-periodik --sebelumnya >> $L/bkn.log 2>&1
# SIASN tarik (H-03): batch kecil berulang; tiap jalan hanya mengambil NIP yang sudah usang (data utama 1 hari, lainnya 6 jam)
*/15 * * * * deploy cd $B && php spark siasn:tarik --jenis=data-utama --limit=50 >> $L/siasn.log 2>&1
3-59/15 * * * * deploy cd $B && php spark siasn:tarik --jenis=golongan   --limit=50 >> $L/siasn.log 2>&1
6-59/15 * * * * deploy cd $B && php spark siasn:tarik --jenis=skp        --limit=50 >> $L/siasn.log 2>&1
9-59/15 * * * * deploy cd $B && php spark siasn:tarik --jenis=pendidikan --limit=50 >> $L/siasn.log 2>&1
12-59/30 * * * * deploy cd $B && php spark siasn:tarik --jenis=pmk       --limit=50 >> $L/siasn.log 2>&1
27-59/30 * * * * deploy cd $B && php spark siasn:tarik --jenis=ak        --limit=50 >> $L/siasn.log 2>&1
30 4 * * *   deploy cd $B && php spark siasn:tarik --jenis=ref-unor                >> $L/siasn.log 2>&1
# SIASN dorong (H-03): berkala, tidak bersamaan dengan tarik jenis yang sama (skp vs skp22)
10 */2 * * * deploy cd $B && php spark siasn:dorong --jenis=jabatan     >> $L/siasn.log 2>&1
20 */2 * * * deploy cd $B && php spark siasn:dorong --jenis=diklat      >> $L/siasn.log 2>&1
25 */2 * * * deploy cd $B && php spark siasn:dorong --jenis=sertifikasi >> $L/siasn.log 2>&1
35 */2 * * * deploy cd $B && php spark siasn:dorong --jenis=kursus      >> $L/siasn.log 2>&1
50 */2 * * * deploy cd $B && php spark siasn:dorong --jenis=skp22       >> $L/siasn.log 2>&1
# Arsip SIASN: unggah 1 baris tiap menit [K "every minute" limit 1]; antre lebih jarang, di luar menit dorong jabatan/sertifikasi
* * * * *    deploy cd $B && php spark siasn:unggah-arsip --langkah=unggah >> $L/siasn-arsip.log 2>&1
45 * * * *   deploy cd $B && php spark siasn:unggah-arsip --langkah=antre  >> $L/siasn-arsip.log 2>&1
# Pemeliharaan & pemantauan log integrasi (F6-24)
0  4 * * 0   deploy cd $B && flock -n /tmp/simpeg-v2-integrasi-bersihkan-log.lock php spark integrasi:bersihkan-log >> $L/integrasi.log 2>&1
5  * * * *   deploy cd $B && php spark integrasi:status --jam=1 > /dev/null 2>&1 || echo "integrasi:status: ada kegagalan/peringatan" | logger -t simpeg-v2
```

Command `siasn:*` memegang kunci DB (`GET_LOCK`) per jenis: jalan kedua jenis yang sama ditolak "sedang berjalan" (exit 1,
tanpa panggilan API), jadi tumpang tindih tidak merusak data, tetapi baris log exit 1 itu tanda jadwal terlalu rapat.
`bkn:tarik-periode`, `bkn:tarik-skp-periodik`, dan `integrasi:bersihkan-log` **tidak** memegang `GET_LOCK` (dicek CR-156), jadi
barisnya memakai `flock -n` seperti cron lain; `flock` yang sibuk keluar 1 tanpa menjalankan command.
`--limit` bawaan 20 baris/NIP per jalan (tarik maks 500); naikkan hanya bila antrean menumpuk.

**Kode keluar & pemantauan.** `0` = berhasil (termasuk sebagian NIP/baris gagal di sisi BKN, tercatat); `1` = konfigurasi
belum lengkap, akun sistem belum siap, driver bukan `bkn`, jenis yang sama sedang berjalan, galat DB, token/otorisasi BKN
ditolak pada `siasn:dorong` / `siasn:unggah-arsip` (batch dihentikan tanpa menulis baris), jawaban gagal apa pun pada
`siasn:tarik --jenis=ref-unor` (timeout, koneksi, token, HTTP; tanpa tulis, kode `gagal_<status>`), atau batch `siasn:tarik`
(jenis lain) **DIPUTUS**; `7` = opsi salah. Keluaran dan `integrasi_log` hanya jumlah, tanpa NIP/nama/token.

Batch `siasn:tarik` **DIPUTUS** (CR-162) = SIASN tidak terjangkau 3× beruntun (timeout, koneksi, atau token BKN gagal
diperoleh) atau anggaran 600 detik per batch habis. Di `siasn:tarik` token yang gagal dicatat per NIP (status `token`) dan
ikut dihitung pemutus, jadi batch tidak berhenti di NIP pertama. Log cron memuat baris
`Tarik SIASN <jenis> DIPUTUS: N NIP tidak dicoba (gagal transport M); dicoba lagi pada jalan berikutnya.` sesudah baris
ringkasan. Data NIP yang sudah dicoba tetap ditulis; NIP sisanya kembali ke antrean dan otomatis dicoba lagi pada jalan
berikutnya, jadi **tidak perlu tindakan manual** bila hanya sesekali. Bila muncul terus di beberapa jalan berturut-turut, cek
konektivitas/token BKN dengan `php spark integrasi:uji-koneksi siasn`. Ringkasan `integrasi_log` batch itu berstatus gagal
dengan kode `diputus` (sebagian NIP gagal tanpa putus = kode `sebagian_gagal`, exit 0), sehingga ikut dilaporkan
`integrasi:status` (cron pemantauan di atas). Rincian: `backend/app/Libraries/Siasn/README.md`.

`php spark integrasi:status` keluar 1 bila ada kegagalan dalam jendela atau periode Tukin berjalan belum punya
SKP periodik e-Kinerja (F6-15). Job `bkn-tarik` yang gagal permanen ada di `php spark queue:failed`.

**Risiko duplikat di BKN (wajib dibaca operator).** POST ke SIASN (dorong riwayat, unggah dokumen) tidak pernah di-retry
otomatis, tetapi BKN bisa sudah memproses permintaan yang balasannya tidak sampai:

- `status_tidak_diketahui` di ringkasan `dorong_<jenis>` / `unggah_arsip` = timeout/koneksi putus saat POST. Periksa riwayat
  itu di SIASN sebelum didorong lagi; jabatan gagal otomatis dicoba lagi setelah 6 jam [K], jenis lain tidak.
- `hasil_tidak_tersimpan` (`integrasi_log` kode itu, `ref_id` = `<tabel>:<id>` atau `siasn_upload_arsip:<id>`) = POST
  terkirim tetapi hasilnya gagal ditulis ke DB v2 (dicoba dua kali, juga log `critical`). Baris sengaja **tidak** dipilih
  lagi (sekali-dorong flag 3 + `siasn_error` "Hasil tidak tersimpan…"; jabatan flag 3/1 dengan `siasn_lu` sekarang; arsip
  tetap status 3). Operator memeriksa SIASN, lalu menyetel baris itu secara manual sesuai hasilnya.
- 5xx berulang pada `siasn_error` jabatan = kemungkinan riwayat ganda di BKN (legacy pun begitu); periksa di SIASN.

**Lokasi berkas rahasia.** Semua kredensial BKN/BSrE/FCM hanya di `shared/backend.env`. Berkas service account FCM dan
CA bundle BSrE disimpan **di luar repo dan luar webroot** (mis. `/etc/simpeg-v2/`, `chmod 600`, pemilik user PHP) — lihat
§1c dan §1d. Uji koneksi FCM: `php spark integrasi:uji-koneksi fcm` (validate_only, tanpa kirim ke perangkat, §1d).

### 1f. Job terjadwal Fase 6 (ADR-037, PRD Fase 6 §6.4) — bagian Jalur A

Job = command `php spark` + `cron.d` user `deploy` + `flock -n` (tanpa endpoint HTTP cron). Jam di bawah mengikuti zona waktu server: pastikan server berzona WIB (Asia/Jakarta) atau geser jamnya. Kode keluar ≠ 0 berarti ada yang gagal. Keluaran hanya jumlah, tanpa NIP/nama.

| Command | Jadwal (WIB) | Task |
|---|---|---|
| `layanan:status-harian` | 00:30 setiap hari | H-11 (MAKE-062) |
| `pengguna:sinkron-nama` | 01:00 setiap hari (USULAN, PN-5: dicocokkan dengan crontab legacy) | F6-21 bersyarat (MAKE-062) |
| `cuti:saldo-tahunan "<tahun UTC>"` | 08:00 waktu server setiap 1 Januari (keputusan Horii 19-11-2026, opsi (a); jam dipilih aman untuk server WIB maupun UTC, lihat catatan) | PRD Fase 4 §6.3.6 (CR-158) |
| `cache:bersihkan-kedaluwarsa` | 03:30 setiap hari | CR-334: hapus berkas cache aplikasi (`writable/cache`, handler `file`) yang TTL-nya habis; berkas non-cache/rusak dilewati; no-op bila handler bukan `file` |

```bash
# /etc/cron.d/simpeg-v2-status-harian
30 0 * * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-status-harian.lock php spark layanan:status-harian >> /var/www/simpeg-v2/logs/status-harian.log 2>&1
# /etc/cron.d/simpeg-v2-sinkron-nama (usulan)
0 1 * * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-sinkron-nama.lock php spark pengguna:sinkron-nama >> /var/www/simpeg-v2/logs/sinkron-nama.log 2>&1
# /etc/cron.d/simpeg-v2-cache-bersihkan — berkas cache kedaluwarsa (CR-334); aman diulang
30 3 * * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-cache-bersihkan.lock php spark cache:bersihkan-kedaluwarsa >> /var/www/simpeg-v2/logs/cache-bersihkan.log 2>&1
# /etc/cron.d/simpeg-v2-cuti-saldo-tahunan — saldo cuti tahun baru, 1 Januari 08:00 waktu server. Tahun diambil dalam UTC (`date -u`),
# sama dengan PHP (`appTimezone` = UTC). `%` wajib di-escape (`\%`) di cron.d, kalau tidak cron memotong baris di `%`.
0 8 1 1 * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-cuti-saldo-tahunan.lock php spark cuti:saldo-tahunan "$(date -u +\%Y)" >> /var/www/simpeg-v2/logs/cuti.log 2>&1
```

`cuti:saldo-tahunan` (PRD Fase 4 §6.3.6, Q-02; command sejak Fase 4, jadwalnya di runbook ini sesuai docblock command, PRD Fase 4 dan
ADR-037; CR-158):

- **Fungsi.** Membentuk baris `pegawai_sisa_cuti` tahun baru (N, N-1, N-2; rumus `calculate_yearly_sc_2` + lantai N ≥ 0) untuk
  pegawai `status = 1` dan `id_jenis_pegawai IN (1, 6)`. Tanpa baris itu pegawai tidak bisa mengajukan cuti tahunan di tahun baru.
  Legacy: cron `calculate_yearly_sc` 1 Januari.
- **Argumen tahun wajib** (tanpa angka → `EXIT_USER_INPUT`) dan harus **≤ tahun berjalan menurut UTC**
  (`SaldoTahunanService::jalankan`: `$tahun > (int) date('Y')` ditolak; PHP memakai `appTimezone` = UTC, `Config/App.php`). Eksekusi
  tulis hanya untuk tahun ≥ 2027 (saldo 2026 sengaja tidak otomatis). Command **tidak** memegang `GET_LOCK`, jadi barisnya memakai `flock -n`.
- **Zona waktu (kenapa 08:00 dan `date -u`).** Jam cron mengikuti zona waktu server, tetapi tahun berjalan dihitung PHP dalam UTC.
  Server WIB: 08:00 WIB = 01:00 UTC 1 Januari. Server UTC: 08:00 UTC = 15:00 WIB 1 Januari. Pada kedua kasus tahun UTC sudah tahun baru,
  dan `date -u` memberi tahun yang sama dengan PHP. Jadwal lebih awal (mis. 01:00 WIB = 31 Desember 18:00 UTC) membuat argumen tahun
  baru > tahun berjalan PHP → ditolak `EXIT_USER_INPUT` dan saldo **tidak** terbentuk. 1 Januari hari libur, jadi saldo yang terbentuk
  pagi/siang hari tidak mengganggu pengajuan cuti.
- **Langkah tahunan operator.** Sesudah cron 1 Januari: cek `logs/cuti.log` (jumlah dibuat/dilewati, distribusi N-1/N-2, kode keluar 0)
  dan serahkan ringkasannya ke Biro SDM. `--dry-run` untuk tahun baru **tidak bisa** dijalankan sebelum tahun berganti (validasi tahun
  berjalan lebih dulu dari cek dry-run). Opsi bila Biro SDM ingin pratinjau: `php spark cuti:saldo-tahunan <tahun_baru> --dry-run`
  pada 1 Januari ≥ 07:00 WIB (= 00:00 UTC) dan sebelum cron 08:00 (server WIB).
- **Pemulihan.** Gagal (kode keluar ≠ 0, mis. DB tidak terjangkau) → jalankan ulang perintah yang sama secara manual. Idempoten: NIP
  yang sudah punya baris `(nip, tahun)` dilewati.
- **Pegawai baru di tengah tahun.** Dengan opsi (a), pegawai yang masuk sesudah 1 Januari tidak mendapat baris saldo tahun berjalan dan
  Biro SDM mengisinya manual (menu Tambah saldo), sama dengan legacy dan keputusan 2026. Opsi (b), **belum dipilih, tanpa baris cron
  aktif**: ulang idempoten tiap tanggal 1 (mis. `30 8 1 * *` — jam ≥ 08:00 alasan yang sama dengan zona waktu di atas — lock dan argumen `date -u` sama) sehingga pegawai baru mendapat baris otomatis
  (pool 0, N = 12); bila kelak dipilih, jadikan pertanyaan Trello Question lebih dulu.

`layanan:status-harian` (H-11, Q6-24..Q6-27):

1. Prasyarat: `php spark integrasi:siapkan-akun-sistem` sudah dijalankan sesudah impor `pengguna` (pelaku audit = akun sistem; belum siap → kode keluar 1 tanpa menulis). `--dry-run` tidak butuh akun.
2. **Run pertama di lingkungan baru WAJIB `--dry-run`** dan jumlahnya direview Biro SDM sebelum run nyata: `php spark layanan:status-harian --dry-run`. Baris INFO "status 2/3 tanpa riwayat pendukung" = pegawai berstatus TB/CLTN tanpa riwayat TB/CLTN (isian manual/impor) yang sengaja tidak disentuh; "bentrok TB+CLTN" dan "celah TB" dilaporkan untuk ditinjau.
3. `--tanggal=YYYY-MM-DD` hanya bersama `--dry-run` untuk tanggal lampau (dihitung terhadap status pegawai SAAT INI); tanggal masa depan ditolak. Run nyata selalu hari ini WIB dan aman diulang (idempoten); run yang terlewat cukup dijalankan ulang hari itu.
4. Hanya `pegawai.id_jenis_status` 1/2/3 dari pegawai berstatus aktif yang diubah; setiap perubahan tercatat di `audit_logs` (`jenis_audit` `layanan.status_harian`).

`pengguna:sinkron-nama` (padanan legacy `sync_nama_pengguna`): menyamakan `pengguna.name` akun pegawai (role 2, status aktif, ber-NIP, pegawai aktif) dengan nama bergelar; hanya mengubah yang berbeda, idempoten, akun sistem dikecualikan, `--dry-run` tersedia, prasyarat akun sistem sama. Jadwal di atas masih usulan.

**Server berzona UTC.** Jam `cron.d` mengikuti zona server. Bila server UTC, geser 7 jam: `layanan:status-harian` pukul 00:30 WIB = `30 17 * * *` (hari sebelumnya, UTC) dan `pengguna:sinkron-nama` pukul 01:00 WIB = `0 18 * * *`; atau pasang `CRON_TZ=Asia/Jakarta` di baris pertama berkas `cron.d` bila cron server mendukungnya. Run nyata `layanan:status-harian` selalu memakai tanggal WIB hari ini dari aplikasi, bukan dari jam cron.

**Pemantauan.** Kode keluar ≠ 0 berarti ada kegagalan (`1` = galat/kunci sibuk/akun sistem belum siap/ada pegawai gagal, `7` = opsi salah). Pantau dengan pembungkus yang mengirim peringatan bila keluar ≠ 0 (mis. `|| echo "layanan:status-harian gagal" | mail ...` atau pemantau cron yang ada) dan lihat baris `ERROR` di `writable/logs` (cabang, kelas, kode; tanpa NIP/nama). Baris INFO "celah TB" = hari ini jatuh di celah antara akhir TB (atau perpanjangan) dan perpanjangan berikutnya; "segmen riwayat tidak sah" = riwayat TB/CLTN bertanggal rusak yang dilewati (perlu ditinjau Biro SDM).

### 1g. Auto-approval LKH tanggal 5 (H-12, MAKE-068, PRD Fase 6 §6.4, §7.10, F6-25)

Job = command `php spark` + `cron.d` user `deploy` + `flock -n` (tanpa endpoint HTTP cron). Jam mengikuti zona waktu
server: pastikan server berzona WIB (Asia/Jakarta) atau geser jamnya. Kode keluar ≠ 0 berarti ada yang gagal. Keluaran
hanya jumlah, tanpa NIP/nama.

| Command | Jadwal (WIB) | Task |
|---|---|---|
| `lkh:auto-approval` | tanggal 5 pukul 00:30, ulang 01:00 / 01:30 / 02:00 | H-12 (MAKE-068) |

```bash
# /etc/cron.d/simpeg-v2-lkh-auto-approval
30 0 5 * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-lkh-auto-approval.lock php spark lkh:auto-approval >> /var/www/simpeg-v2/logs/lkh-auto-approval.log 2>&1
0 1 5 * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-lkh-auto-approval.lock php spark lkh:auto-approval >> /var/www/simpeg-v2/logs/lkh-auto-approval.log 2>&1
30 1 5 * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-lkh-auto-approval.lock php spark lkh:auto-approval >> /var/www/simpeg-v2/logs/lkh-auto-approval.log 2>&1
0 2 5 * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-lkh-auto-approval.lock php spark lkh:auto-approval >> /var/www/simpeg-v2/logs/lkh-auto-approval.log 2>&1
```

`lkh:auto-approval` (H-12):

1. Prasyarat: `php spark integrasi:siapkan-akun-sistem` sudah dijalankan sesudah impor `pengguna` (pelaku = akun sistem; belum
   siap → kode keluar 1 tanpa menulis). `--dry-run` tidak butuh akun.
2. Hanya LKH bulan lalu berstatus 0 (menunggu atasan) yang disetujui: `status=1`, `auto_approval=1`. Status 3 (revisi) tidak
   diproses. PDF tidak dibuat atau disimpan oleh job; PDF LKH Disetujui dibuat saat diminta (CR-093).
3. Run nyata hanya untuk bulan lalu. `--bulan=YYYY-MM` dan `--dry-run` dipakai untuk pemeriksaan: `--dry-run` boleh bulan
   lampau lain, bulan berjalan/masa depan ditolak. Jalankan `--dry-run` dahulu di lingkungan baru dan periksa jumlahnya.
4. Aman diulang: run kedua tidak menyetujui apa pun dan tidak menambah audit. Ulangan 01:00–02:00 hanya menutup LKH yang
   terlewat atau gagal sebelumnya.

### 1h. Auth antar-sistem — klien layanan dan token SIMAPI (MAKE-058, ADR-036) — bagian Jalur A

Semua endpoint masuk dari sistem lain (SIMAPI `/simapi/v1/*` dan `services/*`) wajib auth; klien dibuat operator, bukan diimpor (F6-08).

1. **Header `Authorization` harus sampai ke PHP.** Nginx: pada blok PHP (`location ~ ^/(api/)?index\.php` contoh §1, sudah memuat barisnya) pasang `fastcgi_param HTTP_AUTHORIZATION $http_authorization;`
   (Apache: `SetEnvIf Authorization "(.*)" HTTP_AUTHORIZATION=$1`). Tanpa ini semua klien Basic ditolak "Authentication failed". Uji:
   panggil endpoint dengan kredensial sah dari alamat yang diizinkan dan pastikan bukan 401.
2. **Buat klien** (rahasia tampil SEKALI; kirim lewat kanal aman di luar repo, jangan ditempel di tiket/chat):
   ```bash
   php spark integrasi:klien buat --nama="<sistem>" --username=<huruf-kecil> --jenis=<1|2|3> --hak=<simapi|stat|dm|esign|sinkron,…> [--ip=<ip/cidr,…>]
   ```
   Jenis 1/2 (SIMAPI) wajib berhak `simapi`; jenis 3 (layanan) tidak boleh. Tanpa `--ip` = semua IP; isi `--ip` dengan IP/CIDR keluar klien bila
   diketahui (kosong ditolak). Lainnya: `rotasi <username>` (rahasia baru, token dicabut), `nonaktif|aktifkan|hapus <username>`, `daftar`.
3. **Re-handshake klien** (cutover): beri tiap klien username + rahasia baru dan alamat endpoint baru; kredensial lama tidak berlaku.
4. **Pembersihan token kedaluwarsa** (mingguan, idempoten; `--dry-run` untuk menghitung):
   ```bash
   # /etc/cron.d/simpeg-v2-bersihkan-token
   15 4 * * 0 deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-bersihkan-token.lock php spark integrasi:klien bersihkan-token >> /var/www/simpeg-v2/logs/bersihkan-token.log 2>&1
   ```
   Retensi bawaan 7 hari sejak kedaluwarsa (`Config\KlienLayanan::$tokenRetensiHari`). Jam mengikuti zona waktu server (lihat §1f).
5. **IP klien di belakang proxy/load balancer (wajib dicek sebelum go-live).** Allowlist dan bucket kegagalan memakai `getIPAddress()` CI4. Bila server
   di belakang proxy, `REMOTE_ADDR` = IP proxy: allowlist membandingkan IP proxy dan semua klien berbagi satu bucket (satu penyerang anonim dapat
   mengunci semua klien). Cek topologi dulu. Bila ada proxy/LB, buat `REMOTE_ADDR` = IP asli klien di **Nginx** (modul `real_ip`), TANPA
   konfigurasi aplikasi (`$proxyIPs` di `Config/App.php` tidak dapat diisi lewat `.env`):
   ```nginx
   set_real_ip_from <CIDR proxy/LB tepercaya>;
   real_ip_header X-Forwarded-For;
   real_ip_recursive on;
   ```
   Hanya CIDR proxy tepercaya yang boleh di `set_real_ip_from` (header dari sumber lain diabaikan, jadi klien tidak dapat memalsukan IP).
   Uji pasca-deploy (wajib): (a) klien dengan allowlist yang HANYA berisi IP proxy/LB harus DITOLAK; (b) klien dengan allowlist berisi IP asli
   klien harus DITERIMA; (c) 6 percobaan gagal dari satu IP uji tidak boleh mengunci klien lain.
6. **Pemantauan.** Kegagalan auth tercatat di `integrasi_log` (arah masuk; kode `tidak_sah`, `tidak_aktif`, `ip_ditolak`, `hak_kurang`,
   `token_tidak_sah`, `throttle_*`; tanpa username/rahasia/IP). Lonjakan `tidak_sah` dari satu klien = rahasia salah/dirotasi; `ip_ditolak` =
   IP keluar klien berubah.

### 1i. Endpoint kompatibilitas legacy SIMAPI dan `services/s_dm` (MAKE-059) — bagian Jalur A

1. **Routing web server.** Path tetap sama dengan legacy: `/simapi/v1/...` dan `/services/...` harus diteruskan ke `backend/public/index.php`
   v2 (front controller CI4), sama seperti `/api/`. Tanpa ini klien SIMAPI/layanan menerima 404 dari web server. Uji: `GET /simapi/v1/a_dm/jabatan`
   tanpa token harus menjawab HTTP 200 `{"status":"02","msg":"Token is not valid",...}` dari v2.
2. **Endpoint yang sengaja tidak ada di v2** (404): `simapi/v1/a_sinkron/ambil_seluruh_pengguna`, `services/s_dm/p_web_config`. Klien yang masih
   memanggilnya diberi tahu saat re-handshake (§1h langkah 3).
   Sampaikan juga: `a_sinkron/ambil_riwayat_mutasi` kini menjawab token salah/kedaluwarsa dengan "Token is not valid" (legacy: "Invalid Token or
   IP Address"/"Token Expired"), dan `a_dm/jabatan` kini butuh token.
   Foto pegawai (`foto` di `data_umum`/`detil`) kini URL `simapi/v1/a_employee/foto/{nip}` yang WAJIB dipanggil dengan token SIMAPI; foto yang
   belum dimigrasi ke storage v2 bernilai "".
3. **Klien `services/s_dm`** dibuat dengan hak `dm` (§1h langkah 2); seluruh method `s_dm` kini butuh Basic, termasuk `p_*` yang di legacy publik.

### 1j. Nginx `/simapi/` dan `/services/`, daftar re-handshake klien (A7, Jalur A)

Kedua jalur kompatibilitas ini dilayani aplikasi yang sama dengan `api/v1` (rute di `Config/RoutesSimapi.php` dan `Config/RoutesServices.php`,
tanpa JWT/CORS SPA); auth ada di filter `klienLayanan:<hak>` dan `simapiToken` (§1h, ADR-036).

1. **Routing.** Contoh §1 sudah memuat blok `location /simapi/` dan `location /services/` yang meneruskan ke `index.php`
   (`try_files $uri /index.php$is_args$args`, pola yang sama dengan `/api/`); **jangan dihapus**. Tanpa blok itu, kedua jalur jatuh ke
   `location /` dan klien menerima `index.html` SPA (HTTP 200 HTML) alih-alih JSON. `/simapi/` mencakup `simapi/v1/*` dan
   `simapi/a_pegawai/*` (`Config/RoutesSimapi.php`), `/services/` mencakup `s_stat`, `s_dm`, `s_esign` (`Config/RoutesServices.php`).
   - Blok prefix `/simapi/` dan `/services/` lebih spesifik daripada `location /`, jadi menang tanpa `^~`; blok regex PHP tidak cocok dengan
     `/simapi/...`/`/services/...`, jadi tidak bentrok. Internal redirect ke `/index.php` mempertahankan `REQUEST_URI`, dan CI4 merutekan
     dari path asli (`simapi/v1/...`).
   - `client_max_body_size 13M` di blok PHP (§1o butir 5) berlaku juga untuk `services/s_esign/sign_pdf`.
   - Izinkan metode GET dan POST (SIMAPI legacy menerima keduanya). Header `Authorization` harus diteruskan ke PHP (§1h langkah 1; baris
     `fastcgi_param HTTP_AUTHORIZATION` di blok PHP contoh §1) dan IP klien asli harus sampai sebagai `REMOTE_ADDR` (§1h langkah 5).
   - **Uji sesudah pasang** (baca saja, tanpa kredensial): yang dicek terutama `content_type` = `application/json` (respons aplikasi),
     bukan `text/html` (SPA).

     ```bash
     curl -s -o /dev/null -w '%{http_code} %{content_type}\n' https://<host>/simapi/v1/a_employee/change_history
     curl -s -o /dev/null -w '%{http_code} %{content_type}\n' https://<host>/services/s_stat/rekomendasi_kp
     ```

     Harapan: SIMAPI `200 application/json` berisi `{"status":"02", …}` (pola legacy: galat token tetap HTTP 200,
     `ResponsAuthKlien::gagal`); `services/*` `401 application/json` dengan `WWW-Authenticate: Basic`. `200 text/html` = masih ke SPA
     (blok §1 belum terpasang); `404` HTML Nginx = path/`root` salah.
2. **Jangan mencatat kredensial.** Format log akses Nginx untuk dua jalur ini tidak boleh memuat header `Authorization` maupun query yang
   berisi token/NIP bila dapat dihindari; log aplikasi sudah tanpa username/rahasia/IP (ADR-036).
3. **Batas waktu dan ukuran respons.** `s_stat/rekomendasi_*` dan `a_sinkron/ambil_riwayat_mutasi` mengembalikan daftar tanpa paginasi (ikut
   legacy, untuk sinkron MuDig/E-Talenta). Ukur waktu dan ukuran respons pada data nyata saat uji klien; naikkan `fastcgi_read_timeout`/`send_timeout`
   untuk dua jalur ini bila perlu, jangan global: lewat blok PHP khusus atau `location` regex terpisah untuk path itu, bukan di blok PHP
   umum contoh §1 (angka ditetapkan dari hasil ukur). `limit_req` Nginx per IP boleh dipasang di atas throttle aplikasi (bukan penggantinya).
4. **Pembatasan jaringan.** Allowlist IP klien di aplikasi (`integrasi:klien buat --ip=...`) adalah pagar utama; bila infrastruktur
   mengizinkan, tambahkan pembatasan firewall/ACL ke alamat keluar klien yang diketahui.
5. **Job terjadwal Jalur A** (ringkasan; rinci di §1f-§1h): `layanan:status-harian` 00:30, `pengguna:sinkron-nama` 01:00 (usulan, PN-5),
   `lkh:auto-approval` tanggal 5 00:30 (+ ulang 01:00/01:30/02:00), `integrasi:klien bersihkan-token` mingguan.

**Daftar langkah re-handshake klien (cutover; tanpa nama host dan kredensial di repo).** Kredensial dan token lama TIDAK diimpor (F6-08):

| Langkah | Isi |
|---|---|
| 1 | Inventaris klien aktif di legacy (SIMAPI lama/Pusdatin → jenis 1, SIMAPI baru/Simanta → jenis 2, MuDig → jenis 3 dengan hak `stat`/`dm`/`esign`, penarik sinkron E-Talenta) dan IP keluar masing-masing |
| 2 | Operator membuat klien baru dengan `integrasi:klien buat` (username huruf kecil, hak sesuai jenis, `--ip` bila diketahui); rahasia dikirim lewat kanal aman di luar repo |
| 3 | Klien mengganti alamat dasar dan kredensial; SIMAPI: `GET/POST simapi/v1/a_auth/token` dengan Basic, lalu `Authorization: <skema> <token>` (token 30 karakter, 1 jam); `services/*`: Basic di setiap permintaan |
| 4 | Uji bersama klien dengan data uji: token, satu method tiap kelompok, dan endpoint `services/*` yang dipakai |
| 5 | Cabut/nonaktifkan akses legacy saat cutover (legacy read-only, ADR-031); klien yang belum pindah mendapat "Authentication failed" |

Perubahan perilaku yang HARUS diberitahukan ke klien (daftar pemberitahuan re-handshake, PN-4):
- Semua endpoint wajib auth; endpoint yang publik di legacy (`a_dm/jabatan`, `s_stat/*` selain `rekomendasi_kp`, `s_dm/p_*`) kini butuh kredensial.
- Kegagalan auth: SIMAPI HTTP 200 `{"status":"02"}` ("Authentication failed" / "Token is not valid", pesan seragam termasuk untuk
  `ambil_riwayat_mutasi`); `services/*` HTTP 401. Throttle HTTP 429 dengan `Retry-After`.
- `a_sinkron/ambil_seluruh_pengguna` dan `s_dm/p_web_config` tidak tersedia (404).
- URL berkas arsip dan foto tidak lagi terbuka tanpa login (kecuali berkas arsip legacy lewat `/berkas/`, §1l). `services/s_stat` (MuDig): kolom `arsip_*`/`file_*` berisi URL ke
  `GET services/s_stat/berkas/{jenis}/{nip}/{id}[/{kolom}]` yang butuh Basic klien `stat` (Q6-38). SIMAPI `a_employee`: `foto` berisi URL
  `GET simapi/v1/a_employee/foto/{nip}` yang butuh token SIMAPI di header `Authorization` (Q6-39). Klien harus mengirim kredensial/token
  saat mengambil berkas dan menyesuaikan bentuk URL; berkas/foto yang belum dimigrasikan mengembalikan 404 seragam.
- Bentuk `a_auth/token`: `data` hanya berisi `token` (tanpa `expired_at`, Q6-02); kegagalan bisnis SIMAPI memakai `data: []`.
- `a_employee/detil` `unit_es_3`/`unit_es_4` tetap kosong seperti legacy (bug legacy yang sengaja tidak diubah, Q6-36).
- `rekomendasi_kp_uns` dengan `id_satker`/`id_unit` mengembalikan `data: []` seperti legacy (Q6-37).
- Tanggal bisnis dan waktu simpan: DB menyimpan UTC; respons SIMAPI `change_history` (A5) menampilkan WIB seperti legacy.

---

### 1k. Beranda per role (F-13, MAKE-087, PRD Fase 7 v2.0 §5.10)

Kunci `.env` backend (opsional; tanpa isi = perilaku bawaan):

```ini
# Q7-41 (ikut legacy $whereHide_nip): NIP yang dikecualikan dari hitungan beranda, dipisah koma. RAHASIA — hanya di
# shared/backend.env server, tidak pernah di repo. Kosong = tanpa pengecualian.
dashboard.nipDisembunyikan =
# Q-D12 (ikut legacy): id_pengguna yang TIDAK memakai pengecualian di atas, dipisah koma. RAHASIA. Kosong = semua akun memakai.
dashboard.penggunaLihatSemua =
# Q-D18 (ikut legacy getTodayBday/getTomorrowBday): NIP yang tidak ditampilkan di kartu ulang tahun (fotonya juga 404),
# dipisah koma; operator mengisi dari legacy. RAHASIA. Kosong = tanpa pengecualian.
dashboard.nipDikecualikanUlangTahun =
# Q7-36: tampilan komposisi pegawai di beranda admin. donut (bawaan, [V2]) | angka (persis legacy, rollback tanpa deploy kode).
dashboard.tampilanKomposisi = donut
# Deviasi [V2] Horii 10-11-2026: kartu Tanda Jasa satker/unit memakai tahun acuan kementerian. true = persis legacy (≈0 Sep–Des).
dashboard.tandaJasaIkutLegacy = false
```

Cache ringkasan beranda per lingkup (`Config\Dashboard::$ttlRingkasanDetik`, 900 detik) memakai cache aplikasi; perubahan
`dashboard.nipDisembunyikan` / `dashboard.penggunaLihatSemua` langsung berlaku (sidik daftar yang berlaku untuk akun ada di
kunci cache). Kartu Pengingat (Pensiun/KP/Tanda Jasa/KGB) berlaku sampai pergantian hari WIB (CR-329).

**Cache aplikasi lain (CR-313..330).** Semua memakai handler cache CI4 (`Config\Cache`, bawaan berkas `writable/cache`):

| Isi | Awalan kunci | TTL | Dibuang saat |
|---|---|---|---|
| Statistik dashboard | `dashboard_stat_` | 900 dtk | perubahan data yang dibaca (per domain, sesudah commit; CR-326) |
| Ulang tahun Beranda | `beranda_ultah_` | 3600 dtk | perubahan tgl lahir/data pegawai terkait (CR-313, CR-326) |
| Bagan Struktur | `struktur_bagan_` | 600 dtk (bulan berjalan) / 3600 dtk (bulan lampau) | perubahan jabatan, master struktur/periode, Web Config (CR-314, CR-326) |
| Populasi Dokumen | `dokumen_populasi_` | `dashboard.ttlDokumenDetik` (900) | perubahan KP/jabatan/pendidikan/KGB/diklat/tanda jasa/alamat, master jabatan (CR-320, CR-326, CR-329) |
| Ringkasan lonceng per pengguna | (CacheRingkasan) | `notifikasi.ttlRingkasanDetik` (60) | notifikasi baru/dibaca untuk penerima (CR-311) |
| Ringkasan tiket Halo | (TiketService) | `halosimpeg.ttlRingkasanTiketDetik` (30) | perubahan tiket (CR-311) |
| SIMAPI riwayat mutasi / populasi `s_stat` | `simapi_mutasi_`, `stat_populasi_` (berversi) | 3600 dtk | tulis tercatat SIMAPI, PegawaiModel, master (CR-327) |
| Rekap Uang Makan | `rekap_uma_` (versi `rekap_uma_versi_<bulan>`) | 300 dtk (bulan berjalan) / 3600 dtk (bulan lampau) | presensi manual, izin, cuti, TB, hari libur bulan itu (CR-315, CR-329) |

Kunci berversi dibuang dengan mengganti versi (tanpa memindai folder cache). Kunci lama `dashboard_stat_*` dari release
sebelum CR-326 tidak perlu dihapus manual: habis sendiri oleh TTL. Impor cutover yang menulis langsung ke DB tidak
membuang cache → kosongkan `writable/cache` sesudah impor.

### 1l. Nginx `/berkas/`: berkas arsip legacy lewat URL publik (F-10, MAKE-093, PRD F-10 §7)

**Keputusan.** Horii memutuskan ini pada 12-11-2026: F10-18, pilihan "PB-2 + audit PB-1"; ADR-038.
- **Berkas legacy** adalah berkas hasil salinan MAKE-069 yang path-nya berpola `arsip/…` atau `assets/upload/…`. Berkas ini dibuka **persis legacy**: lewat URL publik yang disajikan Nginx langsung dari akar lampiran, **tanpa** cek login atau izin. Siapa pun yang tahu URL-nya bisa membuka berkas itu. Ini keputusan sadar (risiko R1–R7, R9, R10 di ADR-038), **bukan** bug.
- **Berkas unggahan v2** (kunci `YYYY/MM/<32 hex>.<ext>`, termasuk lampiran layanan 42–50 dan surat cuti ber-TTE) **tidak** disajikan Nginx. Berkas ini privat dan hanya dibuka lewat endpoint aplikasi `GET api/v1/pegawai/<nip>/arsip/berkas/<id>/buka`, dengan JWT, lingkup pegawai, audit `arsip_unduh`, dan throttle.

**Yang terjangkau web hanya dua pola ini, di bawah `shared/writable/uploads/lampiran`.** Ketentuan "`writable/` tidak boleh terjangkau dari web" (§1d butir 6 dan lain-lain) tetap berlaku untuk semua isi lainnya, yaitu:
- `writable/cache` (berisi token OAuth FCM);
- `writable/logs`, `writable/session`;
- `uploads/konten`, `uploads/slip-impor`;
- di bawah akar lampiran: kunci v2 `YYYY/MM/…`, `kolom/…`, dan `form-digital/…`.

Pengecualiannya sempit dan disengaja: **hanya** blok `location ^~ /berkas/` di §1 yang boleh menunjuk ke dalam `writable/`.

**Catatan Halo Simpeg (PRD Fase 8 v1.2, H8-5 (a); ADR-038 §8).** Lampiran tiket Halo Simpeg lama ber-path `arsip/<nip>/inbox/…`,
jadi ikut cocok dengan pola `arsip/` di bawah dan tersaji lewat `/berkas/` seperti legacy (risiko sadar). Aplikasi **tidak**
membuka lampiran tiket lewat `/berkas/`: lampiran lama dan baru selalu lewat endpoint ber-otorisasi
`GET api/v1/halo-simpeg/tiket/<id>/pesan/<idPesan>/lampiran` (E-04), sehingga tetap terbuka bagi petugas walau rollback `privat`
di bawah dipakai. Pola dan blok Nginx tidak berubah karena catatan ini.

**Pola yang disajikan.** Kedua regex legacy di tabel ini **sama persis** dengan konstanta di `backend/app/Config/Arsip.php`, dan dijaga oleh test pembanding string `backend/tests/unit/Deploy/ReadmeBerkasNginxTest.php`. Bila salah satu diubah, ubah README, contoh Nginx §1, `Config\Arsip`, dan Nginx server **bersamaan**. Regex kunci v2 sengaja tidak ditulis di README ini.

| Pola (atas path relatif akar lampiran) | Contoh URL | Hasil |
|---|---|---|
| `^arsip/(?:[^/.][^/]*/)*[^/.][^/]*$` | `/berkas/arsip/<nip>/<sub>/<nama>.pdf` | Disajikan (berkas legacy server arsip) |
| `^assets/upload/(?:[^/.][^/]*/)*[^/.][^/]*$` | `/berkas/assets/upload/<…>/<nama>.jpg` | Disajikan (berkas legacy server aplikasi, F10-33) |
| lainnya: kunci v2, `kolom/`, `form-digital/`, segmen berawalan `.` | `/berkas/2026/11/<kunci>.pdf` | **404** |

**Langkah pasang (server dev, lalu produksi; B10-3).**

1. **Snippet header** `/etc/nginx/snippets/simpeg-berkas-header.conf`. `add_header` di blok dalam menimpa header blok luar, jadi snippet ini di-`include` di **setiap** blok dalam (§1):

   ```nginx
   add_header X-Content-Type-Options nosniff always;
   add_header Cache-Control "no-store" always;
   add_header Referrer-Policy no-referrer always;
   add_header Content-Disposition $disposisi_berkas always;
   add_header Content-Security-Policy "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; object-src 'self'" always;
   ```

   - `map $disposisi_berkas` (konteks `http`, §1) memberi `inline` untuk pdf/jpg/jpeg/png/gif, dan `attachment` untuk lainnya.
   - `types` di blok `/berkas/` hanya mengenal empat tipe pratinjau. Ekstensi lain (doc, xls, zip, html, svg, …) selalu dikirim sebagai `application/octet-stream` dan diunduh (F10-25, F10-32). Ini mencegah berkas HTML/SVG legacy berjalan sebagai halaman di alamat aplikasi.
   - CSP **tanpa** `sandbox`. Bila nilai CSP mematahkan pratinjau PDF/gambar di salah satu browser uji (langkah 6), **pratinjau didahulukan** (F10-10). Dalam hal itu, longgarkan atau hapus baris CSP saja; `nosniff`, `types`, dan `map` tetap dipasang. Catat nilai akhirnya di tabel hasil verifikasi.
2. **Blok server.** Tambahkan `map` dan `location ^~ /berkas/` seperti contoh §1. Ketentuannya:
   - letakkan **sebelum** blok regex PHP;
   - prefix `^~` wajib;
   - tanpa `fastcgi_pass`;
   - `autoindex off`;
   - `return 404` untuk path selain dua pola.

   Path `/var/www/simpeg-v2/…` di contoh adalah contoh generik dan disesuaikan dengan `DEPLOY_ROOT`. `alias` dan `disable_symlinks … from=` menunjuk **langsung** ke `shared/writable/uploads/lampiran`, bukan lewat symlink `current/backend/writable`.
3. **Tanpa log akses.** Di blok `/berkas/` pasang `access_log off;` dan `log_not_found off;`, karena URL dan path memuat NIP. Akses ke `error_log` server tetap dibatasi ke operator, karena bisa berisi path.
4. **Tanpa symlink di dalam akar lampiran** (`disable_symlinks on from=<akar>`, B10-1). Symlink `writable → shared/writable` di **atas** akar tidak berpengaruh.
   - Di **dalam** akar tidak boleh ada symlink. PHP (`realpath`) mengizinkan symlink yang tetap di dalam akar, sedangkan Nginx menolaknya, sehingga badge "berkas ada" di halaman Arsip bisa berbeda dengan kenyataan.
   - Bila disk berkas dipindah, mount **langsung** ke path akar, bukan lewat symlink.
   - Cek: `find /var/www/simpeg-v2/shared/writable/uploads/lampiran -type l` harus kosong.
5. **Hak baca user Nginx.**
   - PHP menulis berkas dengan hak `0640` dan folder `0750`, begitu juga hasil `lampiran:tarik`. Hak ini **tidak diubah**.
   - User worker Nginx harus bisa membaca subtree `arsip/` dan `assets/upload/`. Caranya: masukkan user Nginx ke grup pemilik berkas (user PHP-FPM/deploy), atau jalankan keduanya dengan user yang sama. Contoh: `usermod -aG <grup-php> <user-nginx>`, lalu restart Nginx.
   - Kunci v2 dibaca PHP, bukan Nginx.
   - Uji: `sudo -u <user-nginx> test -r <akar>/arsip/<contoh berkas> && echo OK`.
6. **`nginx -t && systemctl reload nginx`**, lalu jalankan daftar periksa deploy di bawah. Hasilnya dicatat di tabel hasil verifikasi (baris server, saat deploy).

**`.env` backend** (`shared/backend.env`):

```ini
# F10-24 saklar khusus berkas legacy: publik (bawaan, F10-18 (a)) | privat (rollback: berkas legacy juga lewat endpoint `buka`)
arsip.penyajianBerkasLegacy = publik
# Dasar URL publik berkas legacy; bawaan /berkas (relatif ke host aplikasi). Ganti hanya bila berkas dipindah ke alamat lain (ADR-038)
arsip.dasarUrlBerkas = /berkas
# Rute PHP pengganti Nginx khusus mesin dev (ENVIRONMENT = development). JANGAN diaktifkan di server
arsip.sajiBerkasDev = false
```

**Verifikasi (G10-4 sudah dijalankan di Nginx lokal, K-12 di `docs/fase7/Checklist_QA_Lapis1_F10.md`; di setiap server saat deploy cukup daftar periksa deploy di bawah: server dev, lalu produksi = B10-3).** `<host>` adalah host aplikasi. Contoh berkas diambil dari salinan MAKE-069. Jangan tempel NIP atau nama berkas nyata di laporan; sebut "berkas legacy PDF contoh" dan sejenisnya.

```bash
H=https://<host>
curl -sI "$H/berkas/arsip/<nip>/<sub>/<nama>.pdf"         # 200, application/pdf, inline
curl -sI "$H/berkas/arsip/<nip>/<sub>/<nama>.PDF"         # 200, application/pdf, inline (ekstensi huruf besar)
curl -sI "$H/berkas/assets/upload/<…>/<nama>.jpg"         # 200, image/jpeg, inline
curl -sI "$H/berkas/arsip/<nip>/<sub>/<nama>.docx"        # 200, application/octet-stream, attachment
curl -sI "$H/berkas/arsip/<nip>/<sub>/<tidak-ada>.pdf"    # 404
curl -sI "$H/berkas/2026/11/<kunci v2 yang ADA di disk>.pdf"   # 404 (kunci v2 tidak disajikan Nginx)
curl -sI "$H/berkas/kolom/<…>"  "$H/berkas/form-digital/<…>"   # 404
curl -sI "$H/berkas/arsip/<nip>/"                         # 404 (tanpa listing)
curl -sI "$H/berkas/arsip/<nip>/.htaccess"                # 404 (segmen berawalan titik)
curl -sI "$H/berkas/arsip/%2e%2e/%2e%2e/cache/<…>"        # 400, atau halaman SPA bila Nginx menormalisasi path keluar dari /berkas/; tidak pernah isi writable/cache
curl -sI "$H/berkas/arsip/<nip>/<sub>/<nama>.php"         # octet-stream attachment, TIDAK dieksekusi
```

Untuk setiap respons 200, periksa header berikut:
- `X-Content-Type-Options: nosniff`;
- `Cache-Control: no-store`;
- `Referrer-Policy: no-referrer`;
- `Content-Security-Policy` sesuai snippet;
- `Content-Disposition` sesuai tipe.

Periksa juga bahwa `tail` log akses Nginx tidak memuat request `/berkas/`, kecuali request traversal `%2e%2e` yang
dinormalisasi keluar dari `/berkas/` dan dicatat blok lain (tanpa NIP).

Uji browser di **Chrome, Edge, dan Firefox** (desktop):

1. **Jalur publik (berkas legacy).** Buka halaman Arsip, lalu ⋮ → Buka pada berkas legacy PDF, JPG, dan PNG. Popup harus menampilkan pratinjau. Tombol unduh dan cetak penampil PDF harus berfungsi.
2. **Jalur privat (berkas unggahan v2).**
   - Buka berkas PDF/JPG/PNG lewat ⋮ → Buka (popup + blob). Pratinjau harus tampil.
   - Sejak PRD F-10 v1.6 (F10-37 (5)) popup memuat tombol "Unduh" bernama arsip, dan object URL hidup selama popup terbuka.
     Coba tombol "Unduh" itu serta tombol unduh dan cetak penampil PDF segera dan sesudah lebih dari 60 detik.
   - Buka juga URL `api/v1/pegawai/<nip>/arsip/berkas/<id>/buka` langsung sebagai tab, dalam keadaan login, untuk menguji CSP endpoint (F10-34 (4)).
3. Bila CSP mematahkan pratinjau, terapkan langkah pasang butir 1.

**Daftar periksa deploy (setiap server; produksi = B10-3).** Butir 1–2 tidak bisa diuji di Nginx Windows saat G10-4 lokal
(K-12: butir N10 dan N11 checklist QA F-10), jadi **wajib** diperiksa operator; butir 3–5 adalah cek cepat sesudah langkah
pasang:

1. Hak baca user Nginx (langkah 5): `sudo -u <user-nginx> test -r <akar>/arsip/<contoh berkas> && echo OK`; hak `0640`/`0750`
   tidak diubah.
2. Tanpa symlink di dalam akar lampiran (langkah 4): `find <akar> -type l` kosong, dan `disable_symlinks` terpasang
   (`nginx -t` lolos).
3. Cek cepat `curl -sI`: satu berkas legacy PDF → 200 `inline` dengan lima header; satu kunci v2 yang ada di disk → 404;
   `/berkas/kolom/<…>` → 404. Lalu `tail` log akses tanpa baris `/berkas/`.
4. Uji browser cukup satu berkas legacy PDF dan satu berkas unggahan v2 lewat ⋮ → Buka, karena perilaku Chromium (Brave) dan
   Edge sudah diuji di G10-4 lokal. **Firefox belum diuji** (diterima Horii, K-12): bila pengguna memakai Firefox, uji kedua
   jalur di Firefox juga.
5. Ponsel asli (R6 checklist QA F-10, K-12): ⋮ → Buka satu berkas legacy dan satu berkas unggahan v2 → terbuka sebagai tab.

Hasil verifikasi (baris lokal = G10-4, K-12; baris server diisi operator saat deploy; tanpa host, NIP, atau nama berkas):

| Tanggal | Server | `curl -I` (header + 404 kunci v2) | Hak baca user Nginx | Chrome | Edge | Firefox | Nilai CSP akhir | Catatan |
|---|---|---|---|---|---|---|---|---|
| 16-11-2026 | lokal (Nginx 1.22 Windows; blok §1 tanpa `disable_symlinks`; data sintetis) | ✅ lima header lengkap; 404 untuk kunci v2, `kolom/`, `form-digital/`, segmen titik, folder; `.php` dikirim mentah sebagai `attachment` | — (Windows; daftar periksa deploy) | ✅ (Brave/Chromium) | ✅ | — tidak diuji (diterima Horii) | Sesuai snippet, tanpa pelonggaran | Folder pegawai yang ada tanpa garis miring → 301 lalu 404 (T-05 checklist QA F-10, dicatat) |
| | dev | | | | | | | |

**Rollback ke privat (tanpa deploy kode; ADR-038).** Rollback berlaku untuk berkas legacy dan dilakukan dalam dua langkah:

1. Set `arsip.penyajianBerkasLegacy = privat` di `shared/backend.env`, lalu reload PHP-FPM.
   - Halaman Arsip kemudian membuka berkas legacy lewat endpoint `buka`, dengan audit dan throttle yang sama.
   - Sebelum dipakai, cek ukuran berkas legacy terbesar dari D1/manifest. Endpoint `buka` memuat seluruh isi berkas ke memori PHP, tanpa streaming (R10).
2. Hapus blok `location ^~ /berkas/` (dan `map`), lalu `nginx -t && systemctl reload nginx`. Semua URL publik lama menjadi 404.

### 1m. Chatbot Vanya: kunci token penilaian (Fase 8 E-10, MAKE-094, PRD Fase 8 F8-35)

Penilaian 👍/👎 jawaban Vanya dijaga token HMAC per log (log percakapan anonim, tanpa identitas pengirim). Kuncinya
`chatbot.kunciTokenFeedback` di `.env` server; nilainya **tidak** di repo dan **bukan** `jwt.secret`.

**Daftar periksa deploy (wajib, setiap server):**
1. Isi `chatbot.kunciTokenFeedback` dengan minimal 32 byte acak, mis. hasil `php -r "echo bin2hex(random_bytes(32));"`.
2. Sesudah deploy, cek `writable/logs`: **tidak boleh** ada baris `[chatbot] kunci token feedback tidak tersedia`. Baris itu
   berarti kunci kosong atau kurang dari 32 byte. Akibatnya Vanya tetap menjawab, tetapi tombol 👍/👎 tidak tampil
   (`bisa_feedback = false`) dan penilaian ditolak 403. Salah konfigurasi ini tidak membuat galat lain, jadi harus diperiksa.
3. Mengganti kunci membatalkan semua token yang sedang berlaku (masa berlaku 24 jam). Pengguna cukup bertanya lagi.

Kunci dan token tidak pernah ditulis ke log aplikasi.

### 1n. Cutover Halo Simpeg helpdesk (Fase 8 E-01..E-09, MAKE-074 penutup BE)

Runbook penutup helpdesk. Langkah impor dan kuerinya **tidak** diulang di sini: sumbernya runbook T12b MAKE-097
(`docs/migrasi/MAKE-069-rencana.md` bagian "Runbook cutover T12b", langkah 1–6) dan berkas audit baca-saja DBV-028
(`backend/docs/db-review/sql/DBV-028-audit-legacy.sql`, `…/DBV-028-audit-v2.sql`; DBV-028 Bagian 6). Semua kueri **ditulis,
tidak dijalankan** oleh pelaksana repo di server dev/produksi. Operator menjalankannya di **salinan/gladi** dengan akun baca-saja,
tanpa `--force`. Hasilnya hanya angka (COUNT), tanpa isi percakapan, nama, atau NIP.

**Urutan gladi (sebelum cutover):**
1. Impor master T12b (tier 12, MAKE-097):
   - `support_officer.id_user` **disalin apa adanya**, tanpa tabel pemetaan UP-1 (K-M11);
   - baris yang `id_user`-nya tidak ada di `pengguna` v2 **dibuang dan dihitung** di laporan impor (K-M12, PRD F8-21, H8-6),
     beserta `officer_category` miliknya;
   - pencocokan angka dengan audit legacy mengikuti langkah 2–3 runbook T12b.
2. Impor tiket lama (T13, MAKE-086), lalu audit v2 (langkah 4 runbook T12b) dan isi lembar hasil di bawah.
3. Lampiran tiket lama (T-8, MAKE-097): `lampiran:manifest` → `lampiran:tarik` → `lampiran:periksa`. Path lampiran lama tetap
   ber-path legacy (`arsip/<nip>/inbox/…`). Aplikasi menyajikannya lewat endpoint E-04
   `GET api/v1/halo-simpeg/tiket/{id}/pesan/{idPesan}/lampiran` (cek akses BP8-2). Berkas yang sama juga ikut tersaji publik lewat
   alias `/berkas/` §1l (risiko sadar H8-5 (a), PRD R8-6). Saklar `arsip.penyajianBerkasLegacy = privat` tidak memutus akses
   petugas, karena E-04 tidak memakai URL `/berkas/`.
4. Syarat DBV-028 Q8 (a) (langkah 5 runbook T12b): Q-H19 + `EXPLAIN ANALYZE` (MySQL 8) / `ANALYZE FORMAT=JSON` (MariaDB)
   untuk kueri daftar `peran=petugas` (bentuk di README beku `backend/app/Controllers/Api/HaloSimpeg/README.md` bagian tiket),
   dua varian: tanpa filter status, dan Open.

**Lembar hasil gladi Halo Simpeg** (disalin ke berkas kerja gladi, lalu angkanya dilaporkan ke reviewer/Horii; jangan isi di
repo publik):

| Butir | Kueri | Ambang / tindak lanjut | Hasil |
|---|---|---|---|
| Petugas dibuang impor (yatim/kosong) | laporan impor T12b | dicatat (K-M12) | … |
| `officer_category` dibuang | laporan impor T12b | rumus rekonsiliasi langkah 3 runbook T12b | … |
| Tiket berkategori NULL | Q-H11 | dicatat; tetap terlihat dan dapat ditutup pemiliknya saja, tidak ikut ekspor (H8-16 (a1)) | … |
| **B6:** irisan NULL + Open + pengirim yatim | Q-H12 | dicatat; tiket ini tidak terlihat siapa pun (sama dengan legacy). > 0 → Horii dapat memilih tutup otomatis khusus irisan itu saat cutover (keputusan data, di luar Fase 8) | … |
| **B7:** lampiran ber-path anomali | Q-H13 (pembanding Q-H14) | dicatat; berkasnya tidak dihapus fisik saat tiket dihapus (Q-A0-6 (a')); bandingkan dengan `tidak_sah` `lampiran:manifest` | … |
| Tiket Open di kategori tanpa petugas aktif | Q-H15 + Q-H15b (S12, di bawah tabel) | Q-H15b > 0 → admin menugaskan petugas sebelum go-live | … |
| Tiket tanpa pesan (anomali impor; dicatat bersama B6) | Q-H16 | dicatat; tampil di akhir daftar, tidak menghasilkan baris ekspor (MAKE-074 V6) | … |
| **Q-H19:** tiket terbanyak yang terlihat satu petugas aktif | Q-H19 | **> 5.000** → kartu DBV `last_msg_at` wajib di `main` sebelum go-live (DBV-028 Q8 (b)) | … |
| EXPLAIN daftar petugas, tanpa filter status | langkah 5 runbook T12b | catat `key`, `key_len`, baris, waktu (ms); **> 100 ms** → idem Q8 (b) | … |
| EXPLAIN daftar petugas, Open | idem | idem | … |

**Q-H15 dengan syarat S12.** Q-H15 di `DBV-028-audit-v2.sql` mendefinisikan petugas aktif tanpa syarat role, sedangkan kode memakai
petugas aktif = `support_officer.status = 1`, akun aktif, **dan** `user_level` 1–7 (S12). Jalankan juga varian baca-saja ini di DB
gladi dan isi angkanya di baris Q-H15 (bila lebih besar dari Q-H15, selisihnya = kategori yang hanya dipegang petugas ber-role 8):

```sql
SELECT 'Q-H15b INFO tiket Open di kategori tanpa petugas aktif (S12)' AS butir, COUNT(*) AS jumlah
FROM disiplin_ticket t
WHERE t.status = 0 AND t.id_question_category IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM officer_category oc
                  JOIN support_officer so ON so.id_support_officer = oc.id_support_officer AND so.status = 1
                  JOIN pengguna p ON p.id_pengguna = so.id_user AND p.status = '1' AND p.deleted_at IS NULL
                                 AND p.user_level BETWEEN 1 AND 7
                  WHERE oc.id_question_category = t.id_question_category);
```

**Butir cutover lain (dicatat, bukan syarat sign-off Fase 8):**
- Konfirmasi Biro SDM atas satker kepegawaian (Web Config) yang menentukan kandidat petugas (H8-7).
- Uji push real ke perangkat (payload terbatas F8-16, H8-8 belum ada) = DEPLOY-001.1. Penulis token Android v2 tetap pertanyaan
  cutover yang sama (§1d butir 5).
- Kunci token penilaian chatbot (§1m).
- Rilis menu Halo Simpeg (CR-135: `ACTIVE_PHASE` 5 → 8, item `halo` diberi `to`/`roles`), sesudah sign-off Fase 8.
- Ekspor rekap petugas (E-09): batas 10.000 baris pesan dan 5.000.000 karakter per berkas (`.env`:
  `halosimpeg.eksporMaksBaris`, `halosimpeg.eksporMaksKarakter`, prefix **huruf kecil** seperti `arsip.`/`jwt.`; penulisan
  `haloSimpeg.` tidak terbaca CI4). Puncak memori terukur ≤ ±106 MB per request di ambang (README ekspor). Syarat
  `memory_limit` ≥ 256M yang sudah berlaku untuk unduhan PDF (§1) juga mencukupi ekspor ini. **Bila `memory_limit` produksi
  < 256M, `halosimpeg.eksporMaksKarakter` wajib diturunkan.** Sesudah `.env` diubah, periksa nilai efektif dengan
  `php spark config:check HaloSimpeg` (baris `eksporMaksKarakter` harus menampilkan nilai baru). Mengubah ambang (naik atau turun)
  wajib diukur ulang (`RUN_VOLUME_TEST=1`, `EksporTiketVolumeTest`).

### 1o. Baseline runtime produksi (usulan, CR-156)

> **Semua nilai di bagian ini = usulan.** Nilai final ditetapkan TL/infra sesudah melihat spesifikasi server dan hasil ukur
> (gladi/awal go-live). Bagian ini hanya dokumentasi; `deploy/post-receive` dan kode aplikasi tidak diubah di CR-156.

**1. PHP: OPcache, realpath cache, PHP-FPM**

| Setelan | Usulan | Catatan |
|---|---|---|
| `opcache.enable` | `1` | |
| `opcache.validate_timestamps` | `0` | **Syarat:** php-fpm di-reload (graceful) sesudah setiap switch symlink deploy/rollback, dan/atau Nginx memakai `$realpath_root` (butir 3). Tanpa keduanya, worker terus menjalankan kode release lama dari cache. Dengan `$realpath_root` saja, kode baru terbaca (path release berbeda), tetapi entri release lama tetap memenuhi cache sampai reload. |
| `opcache.memory_consumption` | `192`–`256` (MB) | Naikkan bila `opcache_get_status()['memory_usage']['free_memory']` mendekati 0 atau `oom_restarts` > 0. |
| `opcache.max_accelerated_files` | ≥ jumlah berkas PHP satu release × 2 | Hitung, jangan pakai angka mati (lihat di bawah). Kali 2 karena sesaat sesudah switch, release lama dan baru sama-sama ada di cache. PHP membulatkan ke bilangan prima berikutnya. |
| `opcache.interned_strings_buffer` | `16`–`32` (MB) | |
| `realpath_cache_size` | `4096K` | Banyak berkas vendor + symlink `current`. |
| `realpath_cache_ttl` | `600` | Aman karena path release tidak berubah sesudah dibuat; switch symlink ditangani `$realpath_root` + reload (butir 3). |
| `memory_limit` | ≥ `512M` | Wajib (§1): impor Slip Gaji butuh 512M (CR-177); unduhan PDF F-09 dan ekspor Halo Simpeg §1n cukup 256M. |

Menghitung berkas PHP release aktif (baca saja):

```bash
find /var/www/simpeg-v2/current/backend -name '*.php' | wc -l   # app + vendor + system CI4; × 2 → max_accelerated_files
```

PHP-FPM (`pm = dynamic` atau `static`, usulan):

```
pm.max_children = RAM yang disediakan untuk FPM ÷ RSS rata-rata satu worker
```

- RSS rata-rata diukur di server sesudah beban nyata, mis. `ps -o rss= -C php-fpm8.4 | awk '{s+=$1; n++} END {print s/n/1024 " MB"}'`.
- Sisakan RAM untuk OS, Nginx, cron/worker `php spark`, dan MySQL bila satu server.
- Batas atas per request tetap `memory_limit` (≥ 512M; impor Slip Gaji juga memakai RSS sampai ±1 GB di luar hitungan itu, §1); `pm.max_children × memory_limit` boleh melebihi RAM hanya bila TL menerima
  risiko puncak serentak (kebanyakan request jauh di bawah `memory_limit`).
- Usulan awal `pm.max_requests = 500` (mendaur ulang worker, mencegah memori bocor menumpuk).

Cara cek (baca saja):

```bash
php -i | grep -Ei '^(opcache\.(enable|validate_timestamps|memory_consumption|max_accelerated_files)|realpath_cache_(size|ttl)|memory_limit) '
php -r 'var_export(function_exists("opcache_get_status") ? opcache_get_status(false) : "opcache tidak aktif di CLI");'
```

`php -i` dan CLI membaca `php.ini` **CLI**, bukan pool FPM. Untuk FPM: cek `php-fpm8.4 -i` (bila tersedia) atau berkas ini di pool
(`/etc/php/8.4/fpm/…`). `opcache_get_status()` sisi FPM hanya terlihat lewat request web: pakai endpoint lokal **sementara** yang
hanya terjangkau dari server itu sendiri (mis. berkas PHP di luar document root aplikasi, `allow` hanya alamat loopback lalu `deny all;`), lalu **hapus** sesudah dicek.
Jangan menaruhnya di repo atau di `current/backend/public`.

**2. gzip di Nginx (usulan)**

```nginx
gzip on;
gzip_comp_level 5;
gzip_min_length 1024;
gzip_vary on;
gzip_proxied any;
gzip_types application/json application/javascript text/css image/svg+xml;
```

`zlib.output_compression` PHP **wajib off**: aplikasi melempar `FrameworkException` (pre_system,
`backend/app/Config/Events.php:43-46`) bila aktif. Kompresi dilakukan Nginx, bukan PHP.

**3. Deploy/rollback lewat symlink + OPcache**

`deploy/post-receive` dan `rollback.sh` memindah symlink `current` secara atomik. Dengan OPcache, path skrip di-cache per path
**sesudah** symlink di-resolve oleh PHP saat request pertama. Akibatnya, tanpa langkah di bawah, worker FPM bisa terus menjalankan
release lama, atau mencampur berkas release lama dan baru dalam satu request (autoload memuat kelas dari release yang berbeda).

Lakukan **keduanya** (usulan):
1. Nginx meneruskan path nyata: `fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;` dan `fastcgi_param DOCUMENT_ROOT
   $realpath_root;` (contoh §1 sudah memakainya). Request baru langsung memakai release baru.
2. Reload graceful php-fpm sesudah switch symlink (deploy sukses, aktivasi release DITAHAN, rollback):
   `sudo systemctl reload php8.4-fpm`. Worker lama menyelesaikan request yang berjalan; OPcache dibersihkan.

Hook saat ini **tidak** me-reload php-fpm (butuh hak sudo terbatas untuk user `deploy`). Selama itu belum diputus TL/infra, operator
me-reload manual sesudah `==> [deploy] SUKSES` atau `rollback.sh`. Cron `php spark` (CLI) tidak terdampak: tiap jalan memakai proses baru
lewat `current`.

**4. Cache aset frontend (usulan)**

```nginx
location = /index.html { add_header Cache-Control "no-cache" always; try_files $uri =404; }
location /assets/ {
    # nama berkas ber-hash Vite: aman di-cache setahun
    add_header Cache-Control "public, max-age=31536000, immutable" always;
    try_files $uri =404;
}
```

Fallback SPA (`try_files $uri $uri/ /index.html`) tetap; `index.html` yang dikirim lewat fallback juga perlu `no-cache` (header di
`location /` atau `location = /index.html`). Tanpa `no-cache`, browser bisa memakai `index.html` lama yang merujuk aset release lama.

`add_header` di dalam sebuah `location` **menimpa semua** `add_header` dari level `server` (tidak digabung). Bila TL memasang header
keamanan di level server (mis. `X-Content-Type-Options: nosniff`, `Referrer-Policy`), header itu wajib diulang di
`location = /index.html` dan `location /assets/`, paling rapi lewat satu snippet `include` seperti `snippets/simpeg-berkas-header.conf`
di §1l.

**5. Batas unggah (usulan)**

Berkas terbesar yang diterima endpoint `/api/` = **5 MB per berkas**: lampiran riwayat/layanan
(`AturanLampiran::BATAS_MB` = 1/2/5, `backend/app/Libraries/Kepegawaian/Riwayat/AturanLampiran.php`), lampiran tiket Halo Simpeg
(`Config\HaloSimpeg::$lampiranMaksMb` = 5), gambar konten (`Config\Konten::$gambarMaksMb` = 5), impor slip presensi
(`Config\Presensi::$maksUkuranImporByte` = 5 MB), impor QnA chatbot 2 MB. Form digital boleh memuat beberapa pertanyaan berkas
(masing-masing ≤ 5 MB, `SkemaForm::MAKS_MB_BERKAS`) dalam satu kiriman.

| Setelan | Usulan | Alasan |
|---|---|---|
| Nginx `client_max_body_size` di `location ~ ^/(api/)?index\.php` (atau level `server`) | `13M` | Satu nilai untuk semua request PHP: kebutuhan terbesar = PDF e-sign 10 MB + TTD 2 MB di `/services/` (§1c); `/api/` (5 MB per berkas, dua berkas form digital sekaligus) ikut tercakup. Bawaan Nginx 1 MB menolak sebagian besar unggahan (413). Form digital dengan lebih banyak pertanyaan berkas → TL menaikkan nilai atau membatasi jumlah berkas per form. |
| PHP `upload_max_filesize` | `11M` | Ikut kebutuhan terbesar (PDF e-sign 10 MB, §1c); PHP satu nilai untuk semua lokasi. |
| PHP `post_max_size` | `13M` | ≥ total body terbesar (§1c); harus ≥ `upload_max_filesize`. |

Web Config **Batas ukuran unggah (MB)** berlaku per berkas (bawaan 5 MB, rentang 1–10 MB). Untuk mendukung lebih dari 10 MB, naikkan batas aplikasi, Nginx `client_max_body_size`, serta PHP `upload_max_filesize` dan `post_max_size`. Hitung ukuran total untuk formulir dengan beberapa berkas.

**Di blok mana `client_max_body_size` dipasang.** Nginx memeriksa batas body di `location` yang **akhirnya menangani** request.
`location /api/`, `location /simapi/`, dan `location /services/` pada contoh §1 hanya `try_files … /index.php$is_args$args` (internal
redirect, §1j), jadi semuanya berakhir di `location ~ ^/(api/)?index\.php` (fastcgi_pass). Batas yang dipasang di blok prefix yang tidak
menjalankan PHP **diabaikan**; pasang di blok fastcgi itu (contoh §1) atau di level `server`. Bila kelak salah satu jalur diberi blok
sendiri yang langsung `fastcgi_pass`, batasnya dipasang di blok itu juga.

**6. Cron tanpa kunci internal**

Hasil cek CR-156: `bkn:tarik-periode`, `bkn:tarik-skp-periodik` (e-Kinerja), dan `integrasi:bersihkan-log` **tidak** memegang
`GET_LOCK` (hanya `siasn:*` yang memegangnya). Baris cron ketiganya di §1e kini memakai `flock -n /tmp/simpeg-v2-<nama>.lock`, sama
dengan cron lain. Untuk `siasn:*`, `GET_LOCK` sudah mencegah run ganda jenis yang sama; `flock` tidak ditambahkan supaya jenis yang
berbeda tetap bisa berjalan bersamaan.

**7. Versi PHP di contoh**

Contoh Nginx §1 memakai `php8.4-fpm` (seri 8.4 ≥ 8.4.27). Server dengan seri 8.3 harus ≥ 8.3.36. Seri lain ditolak guard
`deploy/cek-versi-runtime.sh` (CR-154, tabel versi §1).

**8. MySQL 8 (usulan)**

| Setelan | Usulan | Catatan |
|---|---|---|
| `slow_query_log` | `ON` selama awal go-live | Log ke berkas di server DB; tinjau berkala, lalu matikan atau naikkan ambang sesudah stabil. |
| `long_query_time` | `0.5` (detik) awal go-live | Rendah supaya kueri lambat terlihat; dinaikkan sesudah stabil. |
| `innodb_buffer_pool_size` | ±50–70% RAM server DB khusus; lebih kecil bila DB berbagi server dengan PHP-FPM | Idealnya ≥ ukuran data + indeks aktif. |
| `max_connections` | ≥ total `pm.max_children` semua pool FPM + proses cron/worker `php spark` serentak + margin (mis. +20) | Satu worker FPM = paling banyak satu koneksi DB per request. |
| `innodb_lock_wait_timeout` (sesi web) | **diukur dulu**, belum ada angka | Bawaan 50 detik. Ukur durasi kunci transaksi nyata (gladi/slow log) sebelum menurunkannya; menurunkan tanpa data bisa memunculkan galat 1205 di alur berkunci (helpdesk, LKH, cuti). |

**9. Ditunda (catatan)**

- `php spark optimize` / config cache **belum dipakai**: `writable/` dipakai bersama lintas release (`shared/writable`,
  `deploy/post-receive` §build_release), jadi cache konfigurasi satu release bisa terbaca release lain; `.env` juga tetap di-parse per
  request. Dibahas lagi bila cache dipisah per release.
- Threshold logger produksi: `Config\Logger::$threshold` = 4 di `production` (hanya `error` ke atas). Langkah cek deploy §1m
  ("tidak boleh ada baris `[chatbot] kunci token feedback tidak tersedia`") mencari baris level `warning`
  (`ChatbotService`), dan peringatan lain (mis. push Halo Simpeg gagal diantre) juga `warning`. Dengan threshold 4 baris itu
  **tidak pernah tertulis**, jadi cek §1m selalu "lolos". Selaraskan sebelum go-live: naikkan threshold produksi (mis. ke 5 untuk
  `warning`) atau ubah langkah cek; keputusan TL/infra.


### 1p. Modul Disiplin Terintegrasi (MAKE-501..517, PRD `docs/disiplin/PRD_Disiplin.md`)

Modul baru; tidak ada padanan legacy. Rincian modul: `docs/disiplin/README.md`; checklist uji: `docs/disiplin/Checklist_QA_Disiplin.md`.

**1. Migration (urutan versi; semuanya lewat §3a, DB Validator sudah APPROVE).** Jalankan dari release yang ditahan, lalu cek
`php spark migrate:status` (semua ber-Batch):

| Versi | Kelas | DBV | Isi |
|---|---|---|---|
| `2026-12-10-100000` | `CreateDisiplinTerintegrasi` | DBV-501 | tabel `dis_*` |
| `2026-12-10-100100` | `AlterInboxModulDisiplin` | DBV-501 | CHECK `inbox.modul` + `disiplin` |
| `2026-12-10-100200` | `SeedMasterDisiplin` | DBV-501 | parameter, jenis hukuman, matriks, kode alasan, jenis dokumen |
| `2026-12-11-100000` | `AlterDisVerifikasiBenturanNull` | DBV-502 | |
| `2026-12-14-100000` | `AlterDisPemeriksaanAnalisisDbv503` | DBV-503 | |
| `2026-12-14-110000` | `AlterDisKetentuanKeputusanDbv504` | DBV-504 | |
| `2026-12-14-120000` | `AlterDisPolaLainnyaDbv505` | DBV-505 | |
| `2026-12-15-100000` | `AlterDisUpayaSemulaDbv506` | DBV-506 | |
| `2026-12-24-100000` | `SeedDisJenisDokumenDbv507` | DBV-507 | seed D6.5, nama D6.2 |
| `2026-12-24-110000` | `AlterDisKoreksiBatalDbv508` | DBV-508 | |
| `2026-12-28-100000` | `AlterDisKeputusanLevelPenetapDbv509` | DBV-509 | + backfill `level_penetap` dari matriks |
| `2026-12-28-110000` | `AlterDisValidasiJenisUsulanDbv510` | DBV-510 | |
| `2026-12-28-120000` | `SeedDisJenisHukumanKeuanganDbv511` | DBV-511 | seed b1/b2/b3/pb2/pb3 berdampak keuangan (K-45) |
| `2026-12-28-130000` | `AlterDisKeputusanPenandatanganDefinitifDbv512` | DBV-512 | |
| `2026-12-28-140000` | `AlterDisPenyampaianAlasanEfektifDbv513` | DBV-513 | |

Versi Disiplin berselang-seling dengan migration `main` (mis. DBV-039..042 bertanggal 17–26 Desember); CI4 menjalankan semua yang
belum tercatat menurut urutan versi, jadi tidak perlu urutan khusus. Semua `down()` modul ini fail-closed (menolak bila data akan
terbuang); rollback DB hanya lewat runbook dokumen DBV masing-masing.

**2. DBV-511: baris jenis hukuman yang dilewati.** Seed hanya mengubah baris yang masih bernilai seed DBV-501 (dikenali dari `untuk` +
`nama`); baris yang nama/nilainya sudah diubah Super Admin dilewati dan dicatat `log_message('warning', 'DBV-511: … dilewati …')`.
**Catatan:** `Config\Logger::$threshold` produksi = 4 (hanya `error` ke atas, lihat §1o), sehingga baris `warning` itu **tidak
tertulis** di produksi. Sesudah migrate, periksa langsung:

```sql
SELECT untuk, nama, berdampak_keuangan, keterangan_keuangan
FROM dis_jenis_hukuman
WHERE (untuk = 'PNS'  AND nama IN ('Penurunan jabatan setingkat lebih rendah selama 12 bulan',
                                   'Pembebasan dari jabatan menjadi pelaksana selama 12 bulan',
                                   'Pemberhentian dengan hormat tidak atas permintaan sendiri sebagai PNS'))
   OR (untuk = 'PPPK' AND nama IN ('Pemutusan hubungan perjanjian kerja dengan hormat tidak atas permintaan sendiri',
                                   'Pemutusan hubungan perjanjian kerja tidak dengan hormat'));
-- Harapan: 5 baris, berdampak_keuangan = 1 dan teks dampak K-45. Kurang dari 5 baris = nama sudah diubah (dilewati);
-- berdampak_keuangan = 0 = nilai sudah diubah sebelum migrate. Laporkan ke Biro SDMO untuk disesuaikan lewat Pengaturan.
```

**3. Job harian `disiplin:harian`** (MAKE-516, pola §1f). Prasyarat: `php spark integrasi:siapkan-akun-sistem` (run nyata memakai
pelaku akun sistem; belum siap → kode keluar 1 tanpa menulis). Run nyata memegang `GET_LOCK` sendiri; `flock -n` tetap dipasang
agar dua cron tidak bertumpuk.

| Command | Jadwal (WIB) | Task |
|---|---|---|
| `disiplin:harian` | 00:45 setiap hari (usulan; sesudah `layanan:status-harian` 00:30) | MAKE-516, AC-D07.10, AC-D07.19 |

```bash
# /etc/cron.d/simpeg-v2-disiplin-harian
45 0 * * * deploy cd /var/www/simpeg-v2/current/backend && flock -n /tmp/simpeg-v2-disiplin-harian.lock php spark disiplin:harian >> /var/www/simpeg-v2/logs/disiplin-harian.log 2>&1
```

- **Run pertama di lingkungan baru:** `php spark disiplin:harian --dry-run` dan review jumlahnya (blokir yang akan dibuka, N11 Biro
  Keuangan yang akan dikirim) bersama PIC Disiplin. `--tanggal=YYYY-MM-DD` lampau hanya bersama `--dry-run`; masa depan ditolak.
- Fungsi: membuka blokir yang `akhir` ≤ hari ini dan mengirim N11 (terlapor + PIC; Biro Keuangan untuk kasus berdampak keuangan saat
  `tgl_akhir` tercapai, terlepas dari ada/tidaknya blokir). Idempoten: N11 sekali per kasus (penanda di `audit_logs`). Kasus yang
  `tgl_akhir`-nya sudah lewat sebelum run pertama menerima N11 sekali pada run berikutnya.
- Kode keluar: `0` sukses; `1` galat/kunci sibuk/akun sistem belum siap/ada kasus gagal; `7` opsi salah. Keluaran hanya jumlah
  (tanpa NIP/nama). Server UTC: geser jam seperti catatan §1f (`45 17 * * *` atau `CRON_TZ=Asia/Jakarta`).

**4. Konfigurasi (`shared/backend.env`, opsional).**

```ini
# Alamat kanal WBS Kemenpar di Beranda Disiplin. Bawaan kode: https://wbs.kemenpar.go.id/ (Config\Disiplin::$wbsUrl).
# Hanya URL https:// yang dikirim ke layar; nilai kosong = tombol nonaktif dengan tooltip.
# disiplin.wbsUrl = https://wbs.kemenpar.go.id/
```

**5. Data awal oleh Super Admin (lewat aplikasi, bukan SQL).** Menu Disiplin Terintegrasi › Pengaturan:

1. **Petugas dan peran:** tunjuk minimal satu **PIC Disiplin** dan satu petugas **Biro Keuangan** (pencarian nama/NIP pegawai aktif).
   Tanpa PIC aktif, notifikasi N03/N08/N11 tidak punya penerima petugas.
2. **Parameter tenggat:** periksa P02, P03, P04, P05, P07, P08, P09 (nilai awal seed: 3, 5, 5, 3, 14, 10 HK, P09 = 20). P05 dan P08
   kebijakan internal.
3. **Matriks kewenangan:** isi pejabat penetap ↔ pemutus keberatan (Biro Hukum, K-2) dan level (`ppk|jptm|jptp|adm|pgw|dir`); seed
   hanya memuat baris PPK.
4. **Jenis hukuman:** petakan setiap jenis ke master `jenis_hukdis` SIMPEG (K-28); tanpa pemetaan, Tahap 7 menolak menulis riwayat
   hukdis. Periksa hasil DBV-511 (langkah 2).
5. Pastikan Master Hari Libur tahun berjalan terisi (status 1) — tenggat dan tanggal efektif dihitung dalam hari kerja.

**6. Verifikasi pasca-deploy (smoke test, data uji fiktif lalu dihapus/diarsipkan sesuai kebijakan).**

1. `php spark migrate:status` tanpa `---`; query langkah 2 menghasilkan 5 baris sesuai K-45.
2. Akun PIC: menu grup "Disiplin Terintegrasi" tampil (Tugas Saya pertama); akun pegawai biasa: Beranda Disiplin pertama, tombol
   "Buka WBS Kemenpar" aktif; akun Biro Keuangan: Kasus Berdampak Keuangan pertama; Super Admin: Pengaturan dan Jejak Audit.
3. PIC: Registrasi Temuan (terlapor uji) → unggah D1.2/D1.3 → selesaikan Tahap 1 → kasus tampil di Daftar Kasus dengan tenggat.
4. `php spark disiplin:harian --dry-run` → kode keluar 0, keluaran hanya jumlah.
5. Jejak Audit (Super Admin) memuat entri `dis_*` dari langkah 3; tidak ada baris `ERROR` modul Disiplin di `writable/logs`.
6. Pasang cron (langkah 3) sesudah smoke test lolos.

## 2. Cara push (operator deploy)

Satu kali: tambahkan remote ke bare repo server dev.

```bash
git remote add dev deploy@simpegdev.example.go.id:/srv/git/simpeg-v2.git
```

Yang dideploy hanya `main` yang sudah di-merge lewat alur review (`AGENTS.md`: CR langsung ke `main` setelah quality gate; perubahan skema lewat PR yang disetujui DB Validator). **Jangan push branch kerja ke server Dev** — migration di branch kerja belum lolos DBV.

```bash
git fetch origin
git log -1 --oneline origin/main              # pastikan commit yang akan dideploy
git push dev origin/main:refs/heads/main      # ref tujuan ditulis lengkap: aman juga untuk push pertama
```

Output hook tampil langsung di terminal `git push` (`remote: ==> [deploy] ...`). Baris `==> [deploy]` terakhir menentukan hasilnya (`git push` sendiri tetap sukses, karena ref sudah diterima sebelum hook berjalan):

| Baris `==> [deploy]` terakhir | Arti | Tindakan |
|---|---|---|
| `==> [deploy] SUKSES: current -> <release-id>` | tidak ada migration tertunda, release baru aktif | smoke test |
| `==> [deploy] DITAHAN: release <release-id> ...` | ada migration tertunda; release dibangun tetapi tidak aktif, `current` tetap | §3a |
| `==> [deploy] GAGAL ...` | build atau migrate gagal; `current` tetap | §3 |
| `==> [deploy] DIBATALKAN: ...` | `deploy.env` tidak valid (`RUN_MIGRATIONS` bukan `0`/`1`, atau `DEPLOY_BRANCH` selain `main`); tidak ada yang dibangun | perbaiki `deploy.env` |

Push ke branch selain `main` **tidak** memicu build. Bare repo menolak force-push dan penghapusan branch (`receive.denyNonFastForwards`, `receive.denyDeletes`, §1), jadi `main` di server Dev hanya bisa maju; kalau push ditolak `non-fast-forward`, `main` lokal/`origin/main` Anda tertinggal atau berbeda — `git fetch origin` lalu ulangi, jangan dipaksa.

---

## 3. Kalau deploy gagal

Hook atomic **hanya untuk kode**: symlink `current` baru dipindah setelah semua langkah lolos, jadi aplikasi yang sedang jalan tetap versi sebelumnya. **Database tidak ikut atomic** — migration tidak dibungkus satu transaksi (DDL MySQL auto-commit per statement) dan tidak ikut di-rollback oleh hook maupun `rollback.sh`. Karena itu hook membedakan dua jenis kegagalan.

**a. Gagal sebelum migrate — database tidak diubah.** `composer install`, `npm ci`, dan `npm run build` berjalan sebelum hook menyentuh database, lalu `php spark migrate:status` hanya membaca. Kalau salah satunya gagal (termasuk status migration yang tidak bisa dibaca, mis. DB tidak terjangkau), direktori release baru dihapus:

```
remote: ==> [deploy] GAGAL (exit 1): build 20260916143000-ab12cd34 dihentikan sebelum migrate — database tidak diubah. current tetap -> /var/www/simpeg-v2/releases/20260916120000-9f8e7d6c
remote:     lihat log: /var/www/simpeg-v2/logs/deploy-20260916143000-ab12cd34.log
```

Langkah: baca log (`less /var/www/simpeg-v2/logs/deploy-<release-id>.log`), perbaiki lewat alur review biasa sampai di `main`, lalu push ulang (§2). Tidak perlu rollback.

Satu-satunya efek `migrate:status` ke database: pada DB yang belum punya tabel `migrations` (deploy pertama), CI4 membuat tabel pencatat itu dalam keadaan kosong.

**b. Gagal saat atau setelah migrate — database bisa sudah berubah sebagian.** Terjadi bila `RUN_MIGRATIONS=1`, atau saat migrate manual (§3a). Migration sebelum yang gagal tetap ter-apply, dan migration yang gagal bisa meninggalkan sebagian perubahannya (mis. tabel sudah dibuat tetapi belum tercatat di tabel `migrations`). `php spark migrate` **keluar dengan kode 0 walau migration gagal**; hook karenanya memeriksa ulang `migrate:status` sesudah migrate, dan operator yang menjalankan migrate manual juga wajib memeriksanya. `current` tidak diubah dan release **disimpan**, karena file migration beserta `down()`-nya hanya ada di release itu:

```
remote: ==> [deploy] GAGAL saat/setelah migrate (exit 1): current tetap -> /var/www/simpeg-v2/releases/20260916120000-9f8e7d6c
remote:     DATABASE BISA SUDAH BERUBAH SEBAGIAN (DDL MySQL auto-commit). Release 20260916143000-ab12cd34 DISIMPAN untuk
remote:     migrate:status / migrate:rollback manual dari /var/www/simpeg-v2/releases/20260916143000-ab12cd34/backend — README-deploy.md §3.
```

Langkah:

1. `cd /var/www/simpeg-v2/releases/<release-id>/backend && php spark migrate:status` — baris dengan Batch `---` belum tercatat; bandingkan dengan log.
2. Ikuti bagian rollback di runbook dokumen DBV migration itu (`backend/docs/db-review/`, mis. A-01 Bagian 9.8 langkah 10). Sisa perubahan dari migration yang gagal tidak tercatat, jadi tidak ikut dibatalkan `migrate:rollback`; bereskan sesuai runbook. Batch yang sudah tercatat dibatalkan dari release ini: `php spark migrate:rollback -b <N>` (kembali ke batch N).
3. Jangan aktifkan release ini sebelum `migrate:status` bersih dan runbook terpenuhi. Perbaikan migration masuk lewat PR DBV baru ke `main`, lalu deploy ulang.

Tangani segera: release yang disimpan ikut dipangkas (`KEEP_RELEASES`) setelah beberapa deploy sukses berikutnya. Release ini tidak bertanda `.deploy-ditahan`, jadi tidak ikut dihapus saat release baru ditahan (§3a). `rollback.sh` menolak mengaktifkannya selama `migrate:status`-nya masih punya baris `---`.

## 3a. Migration tertunda: release DITAHAN (`RUN_MIGRATIONS=0`, default)

Bila `migrate:status` menemukan migration yang belum dijalankan, hook mencetak daftarnya dan menahan release. Release itu diberi tanda `releases/<release-id>/.deploy-ditahan` (isinya daftar migration tertunda saat ditahan):

```
remote: !!  Ada migration tertunda:
remote:       App  2026-09-25-130000  AlterAuthKeUnicodeCi
remote:       ...
remote: ==> [deploy] DITAHAN: release 20260930190000-ab12cd34 sudah dibangun tetapi TIDAK diaktifkan — ada migration tertunda,
```

Migration dijalankan manual oleh operator, di luar hook:

1. Pastikan setiap migration di daftar itu sudah disetujui DB Validator (masuk `main` lewat PR DBV) dan baca runbook di dokumen review-nya (`backend/docs/db-review/<dokumen>.md`, mis. A-01 Bagian 9.8): pengecekan server, langkah DBA, backup, pra-cek data, jadwal/pengumuman.
2. Dari release yang ditahan (bukan dari `current`):
   ```bash
   cd /var/www/simpeg-v2/releases/<release-id>/backend
   php spark migrate:status          # daftar harus sama dengan output hook
   php spark migrate --all
   php spark migrate:status          # semua baris harus punya Batch (tidak ada `---`); exit code spark tidak cukup
   ```
   Pastikan grup `database.default.*` di `releases/<release-id>/backend/.env` menunjuk database target (`-g` tidak memindahkan koneksi). File itu salinan `shared/backend.env` saat build — mengubah `shared/backend.env` sesudah release dibangun tidak berpengaruh ke release ini.
3. Verifikasi sesuai runbook (mis. `SHOW CREATE TABLE`, query `information_schema`).
4. Aktifkan release: `/var/www/simpeg-v2/rollback.sh <release-id>` (current -> release itu; release lama jadi `previous`; tanda `.deploy-ditahan` dihapus). `rollback.sh` menjalankan `migrate:status` dari release itu lebih dulu dan **menolak** (`DIBATALKAN`, `current` tidak diubah) bila masih ada migration tertunda atau status tidak bisa dibaca. Jadi langkah ini tidak bisa mendahului langkah 2.
5. Smoke test sesuai runbook.

Kalau langkah 2 gagal: jangan aktifkan release; ikuti §3 bagian **b** (gagal saat atau setelah migrate). Selama langkah 2–4, kode lama (`current`) berjalan di atas skema baru; karena itu runbook menjadwalkan migration di luar jam kerja.

**Selama menunggu approval DBV atau langkah DBA, server Dev tidak menerima kode baru.** Setiap push `main` berikutnya, termasuk perbaikan CR saja, juga `DITAHAN`, karena release barunya memuat migration yang sama. Supaya release yang ditahan tidak menumpuk, hook menghapus release `DITAHAN` yang lebih lama setiap kali release baru ditahan atau diaktifkan. Yang dihapus hanya release bertanda `.deploy-ditahan` dengan id lebih lama. `current`, `previous`, release yang disimpan karena migrate gagal (§3 bagian b), dan release yang sudah diaktifkan tidak disentuh. Aman karena `main` di server Dev hanya maju (§1), jadi release terbaru memuat semua commit dan migration release yang digantikannya. Akibatnya:

- Selalu pakai release-id dari pesan `DITAHAN` **terakhir**.
- **Jangan push ke server Dev selama langkah 2–4 berjalan**, karena release yang sedang dipakai untuk migrate bisa terhapus. Kalau release itu terhapus setelah migrate, `rollback.sh` hanya gagal dengan `Release tidak ditemukan` (tidak ada yang diaktifkan). Kalau terhapus di tengah migrate, migrate bisa berhenti di tengah; perlakukan sebagai §3 bagian b. Dalam kedua kasus, lanjutkan langkah 2–4 dari release `DITAHAN` terbaru. Release itu memuat migration yang sama, dan migration yang sudah tercatat tidak dijalankan ulang.

Membersihkan manual release yang tidak dipakai lagi (mis. release yang disimpan karena migrate gagal, setelah DB dibereskan): pastikan bukan target `current`/`previous` (`readlink -f current previous`), lalu `rm -rf /var/www/simpeg-v2/releases/<release-id>`. Log build di `logs/` boleh tetap ada.

## 4. Rollback (release yang sudah aktif ternyata bermasalah)

Setiap deploy sukses menyimpan release sebelumnya di symlink `previous`, dan `KEEP_RELEASES` release terakhir tetap ada di `releases/`.

```bash
# di server dev
cd /var/www/simpeg-v2
./rollback.sh                          # current -> previous
./rollback.sh 20260916120000-9f8e7d6c  # atau ke release tertentu (ls releases/)
./rollback.sh --force <release-id>     # DARURAT: lewati pemeriksaan migration (lihat di bawah)
```

Sebelum memindah symlink, `rollback.sh` menjalankan `php spark migrate:status` dari release tujuan dan menolak bila ada migration tertunda. Rollback ke release lama tetap lolos, karena semua migration release lama sudah tercatat di database. Pemeriksaan ini fail-closed: kalau status tidak bisa dibaca (mis. database mati) atau formatnya tidak dikenal, `rollback.sh` juga menolak. Dalam keadaan darurat (DB tidak terjangkau tetapi kode harus dikembalikan), pakai `--force`. Opsi ini melewati pemeriksaan, jadi operator sendiri yang memastikan skema database cocok dengan release tujuan. Jangan pakai `--force` untuk mengaktifkan release `DITAHAN` sebelum migrate (§3a).

Rollback hanya memindahkan symlink (detik). **Database tidak ikut di-rollback**: kalau release bermasalah membawa migration yang harus dibatalkan, ikuti runbook DBV-nya dan jalankan dari direktori release **yang membawa migration itu**. Dari release lama CI4 menolak dengan `There is a gap in the migration sequence`, karena file migration-nya tidak ada di sana.

```bash
cd /var/www/simpeg-v2/releases/<release-bermasalah>/backend
php spark migrate:status            # lihat batch terakhir
php spark migrate:rollback -b <N>   # kembali ke batch N (batch > N dibatalkan)
```

Untuk maju lagi setelah perbaikan: merge perbaikan ke `main`, lalu push seperti §2.

---

## 5. Verifikasi lokal hook (tanpa server)

Alur di atas bisa disimulasikan di mesin lokal (dipakai saat validasi F0-18 dan CR-021). Pakai database uji sekali pakai, jangan database dev/test yang sedang dipakai, dan jangan push ke remote mana pun selain bare repo sementara ini.

```bash
BARE=/tmp/simpeg-bare.git; ROOT=/tmp/simpeg-deploy
git init --bare "$BARE"
git -C "$BARE" config receive.denyNonFastForwards true && git -C "$BARE" config receive.denyDeletes true
mkdir -p "$ROOT/shared/writable" && cp -r backend/writable/. "$ROOT/shared/writable/"
cp backend/.env.example "$ROOT/shared/backend.env"   # isi database.default.* (DB uji kosong) & jwt.secret lokal
cp deploy/post-receive "$BARE/hooks/post-receive" && chmod +x "$BARE/hooks/post-receive"
cp deploy/rollback.sh "$ROOT/rollback.sh"
printf 'DEPLOY_ROOT=%s\n' "$ROOT" > "$BARE/hooks/deploy.env"   # main, RUN_MIGRATIONS=0 (default)
ln -s "$BARE/hooks/deploy.env" "$ROOT/deploy.env"             # rollback.sh membaca konfigurasi yang sama
git push "$BARE" HEAD:refs/heads/main   # DB kosong → semua migration tertunda → DITAHAN
ls "$ROOT/releases"                     # release ada, symlink current belum ada
```

Di Windows (Git Bash), jalankan dengan `export MSYS=winsymlinks:nativestrict` (Developer Mode aktif) agar `ln -s` membuat symlink asli, dan pakai path gaya `/tmp/...` untuk `DEPLOY_ROOT` agar hasil `readlink -f` sebanding. Hapus database uji dengan nama persis (``DROP DATABASE `<nama>` ``, bukan pola `LIKE`) dan hapus folder simulasi (berisi salinan `.env`) setelah selesai.

`migration_tertunda` (parser `migrate:status`) sengaja disalin identik di `deploy/post-receive` dan `deploy/rollback.sh`, karena keduanya dipasang terpisah. Setelah mengubah salah satunya, pastikan keduanya masih sama:

```bash
diff <(sed -n '/^migration_tertunda() {/,/^}/p' deploy/post-receive) <(sed -n '/^migration_tertunda() {/,/^}/p' deploy/rollback.sh)
```

Skenario minimal yang diuji ulang bila hook atau `rollback.sh` diubah:

| Skenario | Cara | Harapan |
|---|---|---|
| Push biasa, ada migration tertunda | `RUN_MIGRATIONS` tidak diisi | `DITAHAN`; migration tidak dijalankan; `current` tidak berubah; ada `.deploy-ditahan` |
| Push lagi saat masih ditahan | commit apa pun | `DITAHAN`; release `DITAHAN` lama dihapus, release yang disimpan karena migrate gagal tetap ada |
| Aktifkan sebelum migrate | `rollback.sh <release-ditahan>` | `DIBATALKAN` berisi daftar migration tertunda; `current` tidak berubah |
| Migrate manual + aktifkan | §3a langkah 2 dan 4 dari release yang ditahan | migrate bersih; `current` -> release itu; `previous` tidak dibuat bila sebelumnya belum ada `current`; tanda `.deploy-ditahan` hilang |
| Push biasa tanpa migration baru | commit tanpa migration | `SUKSES`; tabel `migrations` tidak berubah |
| Rollback ke release lama | `rollback.sh` tanpa argumen setelah release pembawa migration aktif | lolos pemeriksaan (migration release lama sudah tercatat) |
| Status tidak terbaca / format asing | DB release tidak ada; `PHP_BIN` palsu yang mengganti header `Batch` | hook: `GAGAL ... sebelum migrate`; `rollback.sh`: `DIBATALKAN`; `--force` melewati pemeriksaan |
| Build gagal | commit dengan impor modul frontend yang tidak ada, `RUN_MIGRATIONS=1`, plus migration baru | `GAGAL ... database tidak diubah`; release dihapus; migration baru tidak jalan |
| Runtime rentan (CR-154) | `deploy.env` `PHP_BIN`/`NODE_BIN` menunjuk biner tiruan yang mencetak versi rentan (mis. `8.4.2`, `v24.22.0`) atau pra-rilis (`8.4.27-dev`) | `!!  [cek-versi-runtime] DITOLAK` lalu `GAGAL` sebelum `composer install`; release dihapus; `current` dan database tetap |
| `RUN_MIGRATIONS=1` eksplisit | `deploy.env` berisi `RUN_MIGRATIONS=1` | migrate setelah build, lalu `SUKSES` |
| Migration gagal di tengah | `RUN_MIGRATIONS=1`, migration yang melempar exception | `GAGAL saat/setelah migrate`; release disimpan tanpa `.deploy-ditahan`; `current` tetap |
| Branch lain / konfigurasi salah | push ke branch lain; `DEPLOY_BRANCH=dev` di `deploy.env`; `RUN_MIGRATIONS=yes`; `RUN_MIGRATIONS=1`/`DEPLOY_BRANCH=dev` hanya di environment `git push` | dilewati; `DIBATALKAN`; `DIBATALKAN`; diabaikan (tetap `main`, `0`) |
| Force-push / hapus branch | `git push --force ... HEAD~1:refs/heads/main`; `git push ... :refs/heads/main` | ditolak bare repo (`non-fast-forward`, `deletion prohibited`) |
| `DEPLOY_ROOT` rollback | panggil `rollback.sh` dengan `DEPLOY_ROOT=/salah` di environment, dengan dan tanpa symlink `deploy.env` | environment diabaikan; root dari `deploy.env` atau lokasi skrip |
