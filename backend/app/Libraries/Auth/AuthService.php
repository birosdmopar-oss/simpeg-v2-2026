<?php

declare(strict_types=1);

namespace App\Libraries\Auth;

use App\Constants\Role;
use App\Exceptions\AuthException;
use App\Exceptions\LockedException;
use App\Exceptions\ValidationException;
use App\Interfaces\CaptchaVerifierInterface;
use App\Models\AuditLogModel;
use App\Models\Auth\PenggunaModel;
use CodeIgniter\Events\Events;
use Throwable;

/**
 * Orkestrasi login / logout / refresh (A-02, A-03, A-04, A-05, A-10).
 *
 * Urutan login: captcha → lockout → cari akun aktif → verifikasi password (lazy rehash) → token → audit.
 * Kredensial salah, username tidak terdaftar, dan akun nonaktif menghasilkan 401 dengan pesan
 * generik yang sama (tidak membocorkan mana yang salah), dan tetap dihitung sebagai kegagalan lockout.
 */
class AuthService
{
    public const EVENT_LOGIN  = 'login';
    public const EVENT_LOGOUT = 'logout';

    /** Nama event aplikasi (`Events::trigger`) setelah login sukses; bukan nilai kolom audit. */
    public const EVENT_LOGIN_SUKSES = 'auth.login';

    public function __construct(
        private PenggunaModel $pengguna,
        private PasswordVerifier $passwords,
        private LockoutService $lockout,
        private CaptchaVerifierInterface $captcha,
        private JwtService $jwt,
        private AuditLogModel $audit,
    ) {
    }

    /**
     * @return array{user: array<string, mixed>, tokens: array{access_token: string, refresh_token: string, access_expires_at: int, refresh_expires_at: int}, password_path: string}
     */
    public function login(string $username, string $password, string $captchaToken, ?string $ip): array
    {
        // A-03: captcha ditolak SEBELUM kredensial dicek.
        if (! $this->captcha->verify($captchaToken, $ip)) {
            throw ValidationException::forField('captcha_token', 'Verifikasi captcha gagal. Silakan ulangi.');
        }

        // A-04: lockout.
        $locked = $this->lockout->lockedForSeconds($username);

        if ($locked > 0) {
            throw new LockedException(
                sprintf('Akun terkunci sementara karena terlalu banyak percobaan gagal. Coba lagi dalam %d menit.', (int) ceil($locked / 60)),
                $locked,
            );
        }

        $user = $this->pengguna->findByUsername($username);

        if ($user === null) {
            $this->passwords->samakanWaktu($password);
            $this->lockout->recordFailure($username, $ip);

            throw AuthException::invalidCredentials(AuthException::REASON_NOT_FOUND);
        }

        // DBV-027 T3: akun sistem integrasi bukan akun manusia — ditolak walau diaktifkan/diberi password.
        if (\App\Constants\AkunSistem::adalah($user)) {
            $this->passwords->samakanWaktu($password);
            $this->lockout->recordFailure($username, $ip);

            throw AuthException::invalidCredentials(AuthException::REASON_INACTIVE);
        }

        // CR-405: akun PTT tidak dipakai lagi — ditolak walau statusnya belum dinonaktifkan (mis. sesudah impor legacy).
        if ((string) $user['status'] !== PenggunaModel::STATUS_ACTIVE || (int) $user['user_level'] === Role::PTT) {
            $this->passwords->samakanWaktu($password);
            $this->lockout->recordFailure($username, $ip);

            throw AuthException::invalidCredentials(AuthException::REASON_INACTIVE);
        }

        $result = $this->passwords->verify($user, $password);

        if (! $result['ok']) {
            if ($result['path'] !== 'argon2id') {
                $this->passwords->samakanWaktu($password);
            }
            $this->lockout->recordFailure($username, $ip);

            throw AuthException::invalidCredentials();
        }

        // Sukses: reset lockout, catat last_login (via Model → audit update), audit event login.
        // Login belum punya sesi (AuthContext kosong) → actor audit update = pemilik akun, bukan NULL (A-10, T-02).
        // Lazy rehash di PasswordVerifier::verify() di atas memakai actor yang sama.
        $this->lockout->recordSuccess($username, $ip);
        $this->pengguna->withActor(
            $user,
            fn (): bool => $this->pengguna->update((int) $user['id_pengguna'], ['last_login_at' => date('Y-m-d H:i:s')]),
        );

        $claims = self::claimsFor($user, $this->jwt->now());
        $tokens = $this->jwt->issueTokenPair($claims);

        $this->audit->record('pengguna', (string) $user['id_pengguna'], self::EVENT_LOGIN, null, [
            'username'      => $user['username'],
            'user_level'    => (int) $user['user_level'],
            'ip_address'    => $ip,
            'password_path' => $result['path'],
            'rehashed'      => $result['rehashed'],
        ], (int) $user['id_pengguna'], self::nipOf($user));

        // Aditif (PRD Fase 4 §6.4.7): pemberitahuan login sukses bagi listener modul lain. Kegagalan listener tidak
        // pernah menggagalkan login; respons, claim, dan audit di atas tidak bergantung padanya.
        try {
            Events::trigger(self::EVENT_LOGIN_SUKSES, ['id_pengguna' => (int) $user['id_pengguna'], 'nip' => self::nipOf($user)]);
        } catch (Throwable $e) {
            log_message('error', 'Listener auth.login gagal: {class}', ['class' => $e::class]);
        }

        $fresh = $this->pengguna->find((int) $user['id_pengguna']) ?? $user;

        return ['user' => $fresh, 'tokens' => $tokens, 'password_path' => $result['path']];
    }

    /**
     * Refresh rotating (A-05). Reuse → JwtService mencabut SELURUH sesi akun tsb (id_pengguna) lalu 401.
     *
     * @return array{access_token: string, refresh_token: string, access_expires_at: int, refresh_expires_at: int}
     */
    public function refresh(string $refreshToken): array
    {
        // MAKE-028: kedaluwarsa password dihitung ulang dari DB di setiap refresh (waktu berjalan tanpa peristiwa yang
        // mencabut sesi), sehingga sesi lama pun terkena begitu `expired_at` terlewati. CR-057: dua arah — claim juga
        // dilepas bila DB tidak lagi mewajibkan (expired_at diperpanjang, penanda 0).
        // CR-175: klaim `nip` yang tidak lagi dipegang akun (koreksi NIP / hapus pegawai tanpa pencabutan sesi) → baris
        // dihapus seperti logout lalu "tidak dikenal", simetris dengan JwtAuthFilter (access token basi → 401).
        return $this->jwt->refresh($refreshToken, function (array $claims) use ($refreshToken): array {
            // CR-405: sesi akun PTT yang masih berjalan tidak diperpanjang lagi.
            if (! $this->nipKlaimMasihSesuai($claims) || $this->akunPtt($claims)) {
                $this->jwt->deleteRefreshToken($refreshToken);

                throw AuthException::unknownToken();
            }

            return $this->withPasswordExpiry($claims);
        });
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function akunPtt(array $claims): bool
    {
        $id   = JwtService::subjectToId($claims['sub'] ?? null);
        $user = $id === null ? null : $this->pengguna->find($id);

        return is_array($user) && (int) $user['user_level'] === Role::PTT;
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function nipKlaimMasihSesuai(array $claims): bool
    {
        $nip = $claims['nip'] ?? null;

        if ($nip === null || $nip === '') {
            return true;
        }

        $id = JwtService::subjectToId($claims['sub'] ?? null);

        return $id !== null && $this->pengguna->masihMemegangNip($id, (string) $nip);
    }

    /**
     * @param array<string, mixed> $claims
     *
     * @return array<string, mixed>
     */
    private function withPasswordExpiry(array $claims): array
    {
        $id   = JwtService::subjectToId($claims['sub'] ?? null);
        $user = $id === null ? null : $this->pengguna->find($id);

        // Akun tidak ditemukan: claim apa adanya (aturan pencabutan/penolakan sesi refresh tidak diubah di sini).
        if (! is_array($user)) {
            return $claims;
        }

        // Dihitung penuh dari DB, bukan hanya ditambah (CR-057 T-1): penanda MAKE-020 ATAU password kedaluwarsa memasang
        // claim; selain itu claim dihapus, sehingga `expired_at` yang diperpanjang langsung di DB (mis. koreksi DBA)
        // melepas sesi berjalan pada refresh berikutnya tanpa login ulang.
        if (PenggunaModel::wajibGantiPassword($user) || PasswordExpiry::isExpired($user['expired_at'], $this->jwt->now())) {
            $claims['must_change_password'] = true;
        } else {
            unset($claims['must_change_password']);
        }

        return $claims;
    }

    /**
     * Logout: hapus refresh token dari DB (bukan cuma hapus cookie) + audit logout (pelaku = akun yang logout).
     */
    public function logout(?string $refreshToken, ?int $actorId, ?string $ip): bool
    {
        $deleted = false;

        if ($refreshToken !== null && $refreshToken !== '') {
            $deleted = $this->jwt->deleteRefreshToken($refreshToken);
        }

        if ($actorId !== null) {
            $user = $this->pengguna->withDeleted()->find($actorId);

            $this->audit->record(
                'pengguna',
                (string) $actorId,
                self::EVENT_LOGOUT,
                null,
                ['ip_address' => $ip, 'refresh_token_deleted' => $deleted],
                $actorId,
                is_array($user) ? self::nipOf($user) : null,
            );
        }

        return $deleted;
    }

    /**
     * Claims sesi (DBV-010/CR-013): `sub` = id_pengguna, `nip` = NIP akun (NULL untuk akun tanpa NIP). JwtService
     * menambahkan `ver`. `must_change_password` bila penanda MAKE-020 = 1 ATAU password kedaluwarsa (MAKE-028,
     * `expired_at` < $now; NULL = tidak kedaluwarsa).
     *
     * @param array<string, mixed> $user
     *
     * @return array<string, mixed>
     */
    public static function claimsFor(array $user, ?int $now = null): array
    {
        return [
            'sub'       => (string) (int) $user['id_pengguna'],
            'nip'       => self::nipOf($user),
            'role'      => (int) $user['user_level'],
            'id_unit'   => $user['id_unit'] ?? null,
            'id_satker' => $user['id_satker'] ?? null,
        ] + (PenggunaModel::wajibGantiPassword($user) || PasswordExpiry::isExpired($user['expired_at'] ?? null, $now ?? time()) ? ['must_change_password' => true] : []);
    }

    /**
     * @param array<string, mixed> $user
     */
    private static function nipOf(array $user): ?string
    {
        $nip = $user['nip'] ?? null;

        return $nip === null || $nip === '' ? null : (string) $nip;
    }
}
