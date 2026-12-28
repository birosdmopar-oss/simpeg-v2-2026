<?php

declare(strict_types=1);

namespace App\Libraries\Auth;

use App\Constants\Role;
use App\Exceptions\TooManyRequestsException;
use App\Exceptions\ValidationException;
use App\Interfaces\CaptchaVerifierInterface;
use App\Interfaces\ResetTokenNotifierInterface;
use App\Libraries\Integrasi\Simapi\PencatatPerubahan;
use App\Models\Auth\ForgotAttemptModel;
use App\Models\Auth\PenggunaModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Exceptions\ConfigException;
use Config\Auth as AuthConfig;
use SensitiveParameter;
use Throwable;

/**
 * Lupa / reset password (A-07).
 *
 * request(): captcha Turnstile (A-03, pola login: dicek PALING AWAL, sebelum rate limit dan lookup username) →
 *            rate limit via forgot_attempts (forgotMaxPerWindow per forgotWindowMinutes) → token acak 256-bit (di DB
 *            hanya hash) → tautan {auth.resetLinkBase}#token=… dikirim lewat ResetTokenNotifierInterface. Response
 *            selalu generik (tidak membocorkan apakah username terdaftar). Token di FRAGMENT (#), bukan query: browser
 *            tidak mengirim fragment ke server, jadi token tidak tercatat di access log web server frontend maupun
 *            header Referer.
 * reset()  : token expired → ditolak; token sudah dipakai / dibatalkan → ditolak; sukses → password Argon2id baru,
 *            token ditandai used_at, token reset lain milik user dibatalkan, SELURUH refresh token dicabut.
 *            Semua tulisan dalam satu transaksi; klaim token lewat UPDATE bersyarat used_at IS NULL sehingga
 *            dua request paralel dengan token yang sama hanya satu yang berhasil (DEV-002 Bagian 8 #2).
 *
 * Transaksi reset (all-or-nothing):
 * - Urutan lock tetap: baris pengguna (FOR UPDATE) → token yang dipakai → token lain → refresh token. Reset paralel
 *   untuk akun yang sama (token sama maupun berbeda) berjalan berurutan tanpa deadlock; yang kalah mendapat 422.
 * - Di CI4 4.7 query yang gagal di dalam transaksi TIDAK melempar exception (DBDebug true maupun false): hanya
 *   mengembalikan false + transStatus false, dan transCommit() tidak memeriksa transStatus. Karena itu setiap langkah
 *   diperiksa hasilnya dan transStatus-nya; kegagalan pertama menghentikan transaksi (InnoDB bisa sudah me-rollback
 *   seluruh transaksi, mis. deadlock, sehingga statement berikutnya akan ter-commit sendiri), lalu rollback dan
 *   DatabaseException (500). Token reset tetap belum terpakai sehingga user bisa mencoba lagi.
 * - Termasuk tulisan audit_logs yang gagal (transStatus false): untuk jalur ini audit TIDAK fail-open (pengecualian
 *   F0-04) karena kegagalannya tidak bisa dibedakan dari transaksi yang sudah di-rollback server.
 *
 * Kanal pengiriman = email (K3); driver dipilih lewat auth.resetTokenNotifier (Config\Services::resetTokenNotifier):
 * 'email' (production, CR-014: hanya memasukkan job ke antrean, SMTP dikerjakan worker — waktu respons tidak
 * membedakan username), 'log' (development, tautan ditulis ke log) atau 'mock' (test) — dua terakhir ditolak di
 * production. Di production auth.resetLinkBase wajib https (CR-014). Log milik service ini TIDAK memuat token. Hanya
 * jika Config\Auth::$exposeResetTokenInResponse = true (development) token juga dikembalikan ke pemanggil; di
 * production flag itu DITOLAK (ConfigException di request(), ISSUE-021) supaya token tidak pernah bocor lewat response.
 * reset() tidak terpengaruh flag ini.
 */
class ResetPasswordService
{
    private ?int $now = null;

    public function __construct(
        private PenggunaModel $pengguna,
        private ForgotAttemptModel $attempts,
        private PasswordVerifier $passwords,
        private PasswordService $passwordService,
        private JwtService $jwt,
        private ?AuthConfig $config = null,
        private ?BaseConnection $db = null,
        private ?CaptchaVerifierInterface $captcha = null,
        private ?ResetTokenNotifierInterface $notifier = null,
        // Diisi eksplisit hanya oleh test untuk menyimulasikan production (konstanta ENVIRONMENT di PHPUnit selalu
        // 'testing'), pola guard notifier CR-008.
        private string $environment = ENVIRONMENT,
    ) {
        $this->config ??= config(AuthConfig::class);
        $this->db ??= db_connect();
    }

    public function setNow(?int $now): void
    {
        $this->now = $now;
    }

    /**
     * @return array{accepted: bool, token: string|null, expires_at: string|null}
     *                                                                            token hanya terisi kalau exposeResetTokenInResponse=true DAN username dikenal
     */
    public function request(string $username, string $captchaToken, ?string $ip): array
    {
        // A-03 (pola login): captcha ditolak SEBELUM rate limit — percobaan tanpa captcha valid tidak tercatat di
        // forgot_attempts, sehingga bot tidak bisa menghabiskan kuota reset milik username korban.
        $this->captcha ??= service('captchaVerifier');

        if (! $this->captcha->verify($captchaToken, $ip)) {
            throw ValidationException::forField('captcha_token', 'Verifikasi captcha gagal. Silakan ulangi.');
        }

        // Konfigurasi kanal diperiksa sebelum username dicari: salah konfigurasi (mis. driver log di production atau
        // token ikut response di production) gagal sama untuk semua username, jadi tidak membocorkan username mana
        // yang terdaftar, dan tidak menulis apa pun ke forgot_attempts.
        $this->assertTokenNotExposedInProduction();
        $notifier = $this->notifier();
        $linkBase = $this->resetLinkBase();
        $now      = $this->now ?? time();

        if ($this->attempts->countRecent($username, $this->config->forgotWindowMinutes, $now) >= $this->config->forgotMaxPerWindow) {
            throw new TooManyRequestsException(sprintf(
                'Terlalu banyak permintaan reset password. Coba lagi dalam %d menit.',
                $this->config->forgotWindowMinutes,
            ));
        }

        $user      = $this->pengguna->findByUsername($username);
        $token     = null;
        $tokenHash = null;
        $expiresAt = null;

        // CR-405: akun PTT diperlakukan seperti akun nonaktif.
        if ($user !== null && (string) $user['status'] === PenggunaModel::STATUS_ACTIVE && (int) $user['user_level'] !== Role::PTT) {
            $token     = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $token);
            $expiresAt = date('Y-m-d H:i:s', $now + $this->config->resetTokenTtl);
        }

        $this->attempts->insert([
            'username'     => $username,
            'ip_address'   => $ip,
            'token_hash'   => $tokenHash,
            'expires_at'   => $expiresAt,
            'used_at'      => null,
            'requested_at' => date('Y-m-d H:i:s', $now),
        ]);

        if ($user !== null && $token !== null) {
            log_message('info', '[ResetPassword] token reset diterbitkan untuk username={username}, berlaku s.d. {exp}', [
                'username' => $username,
                'exp'      => (string) $expiresAt,
            ]);

            $this->deliver($notifier, $user, $token, $linkBase . '#token=' . rawurlencode($token), (string) $expiresAt);
        }

        return [
            'accepted'   => true,
            'token'      => $this->config->exposeResetTokenInResponse ? $token : null,
            'expires_at' => $this->config->exposeResetTokenInResponse ? $expiresAt : null,
        ];
    }

    public function reset(string $token, string $newPassword, string $confirmation): void
    {
        $now = $this->now ?? time();
        $row = $token === '' ? null : $this->attempts->findByTokenHash(hash('sha256', $token));

        if ($row === null) {
            throw ValidationException::forField('token', 'Token reset tidak valid.');
        }

        if ($row['used_at'] !== null) {
            throw self::consumedToken($row);
        }

        if ($row['expires_at'] === null || strtotime((string) $row['expires_at']) <= $now) {
            throw ValidationException::forField('token', 'Token reset sudah kedaluwarsa.');
        }

        $user = $this->pengguna->findByUsername((string) $row['username']);

        if ($user === null || (string) $user['status'] !== PenggunaModel::STATUS_ACTIVE || (int) $user['user_level'] === Role::PTT) {
            throw ValidationException::forField('token', 'Token reset tidak valid.');
        }

        $this->passwordService->assertNewPassword($newPassword, $confirmation);

        // Hash Argon2id (lambat) dihitung di luar transaksi agar lock baris tidak lama.
        $hash    = $this->passwords->hash($newPassword);
        $userId  = (int) $user['id_pengguna'];
        $tokenId = (int) $row['id'];

        if (! $this->db->transBegin()) {
            throw new DatabaseException('Reset password gagal: transaksi tidak dapat dimulai.');
        }

        try {
            // Lock pertama selalu baris pengguna: reset paralel untuk akun yang sama (token sama atau berbeda)
            // menunggu di sini, bukan saling mengunci baris forgot_attempts dengan urutan berlawanan (deadlock).
            if (! $this->pengguna->lockForUpdate($userId)) {
                throw ValidationException::forField('token', 'Token reset tidak valid.');
            }

            // Single-use: cek used_at di atas hanya jalur cepat. UPDATE bersyarat used_at IS NULL yang menentukan
            // pemenang; request paralel yang kalah mendapat affected rows 0 → ditolak, transaksi di-rollback.
            if (! $this->attempts->markUsed($tokenId, $now)) {
                throw self::consumedToken($this->attempts->find($tokenId) ?? $row);
            }

            $lamaSimapi = PencatatPerubahan::baca($this->db, 'pengguna', 'id_pengguna', $userId);

            // Tidak ada sesi login pada jalur reset → actor audit = pemilik akun (ISSUE-005).
            $updated = $this->pengguna->withActor($user, fn (): bool => $this->pengguna->update($userId, [
                'password'            => $hash,
                'password_legacy'     => null,
                'password_changed_at' => date('Y-m-d H:i:s', $now),
                // MAKE-020 [V2]: reset lewat token email = pemilik memilih password sendiri → penanda dilepas.
                'must_change_password' => 0,
            ] + PasswordExpiry::forPasswordChange((string) $user['status'], $now)));
            $this->assertStep($updated, 'password baru tidak tersimpan');
            PencatatPerubahan::sesudahUbah($this->db, 'pengguna', 'id_pengguna', $userId, $lamaSimapi); // MAKE-076 (simapi_update password)

            $invalidated = $this->attempts->invalidateOtherTokens((string) $row['username'], $tokenId, $now);
            $this->assertStep($invalidated >= 0, 'token reset lain tidak dapat dibatalkan');

            $this->assertStep($this->jwt->revokeAllForUser($userId) >= 0, 'refresh token tidak dapat dicabut');

            if (! $this->db->transStatus() || ! $this->db->transCommit()) {
                throw new DatabaseException('Reset password gagal disimpan.');
            }
        } catch (Throwable $e) {
            $this->rollBack();

            throw $e;
        }

        $this->db->resetTransStatus();
    }

    /**
     * Kegagalan kirim tidak mengubah respons (tetap generik, token tetap tercatat): pemohon tidak boleh bisa
     * membedakan username terdaftar dari yang tidak. Kegagalan dicatat di log (tanpa token) untuk ditindaklanjuti.
     *
     * @param array<string, mixed> $user
     */
    private function deliver(
        ResetTokenNotifierInterface $notifier,
        array $user,
        #[SensitiveParameter]
        string $token,
        #[SensitiveParameter]
        string $link,
        string $expiresAt,
    ): void {
        try {
            $notifier->send($user, $token, $link, $expiresAt);
        } catch (Throwable $e) {
            log_message('error', '[ResetPassword] tautan reset untuk username={username} gagal dikirim: {msg}', [
                'username' => (string) $user['username'],
                'msg'      => $e->getMessage(),
            ]);
        }
    }

    private function notifier(): ResetTokenNotifierInterface
    {
        return $this->notifier ??= service('resetTokenNotifier');
    }

    /**
     * auth.exposeResetTokenInResponse hanya untuk development (uji end-to-end tanpa kanal). Di production token hanya
     * boleh sampai ke pengguna lewat kanal pengiriman, jadi flag true ditolak (ISSUE-021).
     *
     * @throws ConfigException
     */
    private function assertTokenNotExposedInProduction(): void
    {
        if ($this->environment === 'production' && $this->config->exposeResetTokenInResponse) {
            throw new ConfigException(
                'auth.exposeResetTokenInResponse = true tidak boleh dipakai di production (token reset akan bocor di response).',
            );
        }
    }

    /**
     * auth.resetLinkBase wajib URL absolut http(s) tanpa query/fragment; token ditambahkan sebagai fragment #token=….
     * Di production wajib https (CR-014, untuk semua driver): tautan berisi token tidak boleh dibuka lewat http.
     *
     * @throws ConfigException
     */
    private function resetLinkBase(): string
    {
        $base = trim($this->config->resetLinkBase);

        if (preg_match('#^https?://[^\s?\#]+$#i', $base) !== 1) {
            throw new ConfigException('auth.resetLinkBase wajib berisi URL absolut (http/https, tanpa query) halaman reset password frontend.');
        }

        if ($this->environment === 'production' && preg_match('#^https://#i', $base) !== 1) {
            throw new ConfigException('auth.resetLinkBase wajib https di production (tautan reset berisi token).');
        }

        return $base;
    }

    /**
     * Hentikan transaksi pada langkah pertama yang gagal: hasil tulis false ATAU transStatus false (query lain di
     * langkah itu gagal, termasuk INSERT audit_logs dari event model).
     */
    private function assertStep(bool $ok, string $reason): void
    {
        if (! $ok || ! $this->db->transStatus()) {
            throw new DatabaseException('Reset password gagal: ' . $reason . '.');
        }
    }

    private function rollBack(): void
    {
        try {
            $this->db->transRollback();
        } catch (Throwable $e) {
            // Koneksi putus dsb.: server me-rollback transaksi yang tidak di-commit; exception asal tetap diteruskan.
            log_message('error', '[ResetPassword] rollback gagal: {msg}', ['msg' => $e->getMessage()]);
        } finally {
            $this->db->resetTransStatus();
        }
    }

    /**
     * 422 untuk token yang used_at-nya sudah terisi: dibedakan antara benar-benar dipakai reset dan dibatalkan oleh
     * reset lain milik user yang sama (ForgotAttemptModel::isInvalidated()).
     *
     * @param array<string, mixed> $row
     */
    private static function consumedToken(array $row): ValidationException
    {
        return ValidationException::forField('token', ForgotAttemptModel::isInvalidated($row)
            ? 'Token reset sudah tidak berlaku lagi.'
            : 'Token reset sudah pernah dipakai.');
    }
}
