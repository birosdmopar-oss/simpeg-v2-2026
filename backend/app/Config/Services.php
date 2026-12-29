<?php

declare(strict_types=1);

namespace Config;

use App\Interfaces\CaptchaVerifierInterface;
use App\Interfaces\EsignGatewayInterface;
use App\Interfaces\Kepegawaian\AttachmentServiceInterface;
use App\Interfaces\Kepegawaian\BiodataServiceInterface;
use App\Interfaces\Kepegawaian\KonketServiceInterface;
use App\Interfaces\Kepegawaian\LkhServiceInterface;
use App\Interfaces\Kepegawaian\NipCascadeInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\PegawaiServiceInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Interfaces\Kepegawaian\RiwayatServiceInterface;
use App\Interfaces\Kepegawaian\SnapshotSyncInterface;
use App\Interfaces\Kepegawaian\StorageAdapterInterface;
use App\Interfaces\Kepegawaian\StrukturServiceInterface;
use App\Interfaces\Layanan\NotifikasiLayananInterface;
use App\Interfaces\Layanan\StatusTugasBelajarInterface;
use App\Interfaces\PushNotifGatewayInterface;
use App\Interfaces\ResetTokenNotifierInterface;
use App\Interfaces\SiasnGatewayInterface;
use App\Libraries\Auth\AccountProvisioner;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Auth\AuthService;
use App\Libraries\Auth\EmailResetTokenNotifier;
use App\Libraries\Auth\JwtService;
use App\Libraries\Auth\LockoutService;
use App\Libraries\Auth\LogResetTokenNotifier;
use App\Libraries\Auth\MockCaptchaVerifier;
use App\Libraries\Auth\MockResetTokenNotifier;
use App\Libraries\Auth\PasswordService;
use App\Libraries\Auth\PasswordVerifier;
use App\Libraries\Auth\ResetPasswordService;
use App\Libraries\Auth\TurnstileVerifier;
use App\Libraries\Auth\UserService;
use App\Libraries\CacheService;
use App\Libraries\Esign\MockEsignAdapter;
use App\Libraries\Html\HtmlSanitizer;
use App\Libraries\Kepegawaian\Konket\KonketService;
use App\Libraries\Kepegawaian\Lampiran\AttachmentService;
use App\Libraries\Kepegawaian\Lampiran\LocalStorageAdapter;
use App\Libraries\Kepegawaian\Lkh\LkhService;
use App\Libraries\Kepegawaian\NipCascadeService;
use App\Libraries\Kepegawaian\Pegawai\BiodataService;
use App\Libraries\Kepegawaian\Pegawai\PegawaiService;
use App\Libraries\Kepegawaian\Riwayat\RiwayatEngine;
use App\Libraries\Kepegawaian\Riwayat\RiwayatRegistry;
use App\Libraries\Kepegawaian\Riwayat\SnapshotSync;
use App\Libraries\Kepegawaian\Scope\PegawaiScope;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\Layanan\NotifikasiService;
use App\Libraries\Layanan\Tb\StatusTugasBelajar;
use App\Libraries\MasterData\FaqService;
use App\Libraries\MasterData\MasterRegistry;
use App\Libraries\MasterData\MasterService;
use App\Libraries\Push\MockFcmAdapter;
use App\Libraries\Siasn\MockSiasnAdapter;
use App\Models\AuditLogModel;
use App\Models\Auth\ForgotAttemptModel;
use App\Models\Auth\LoginAttemptModel;
use App\Models\Auth\PenggunaModel;
use CodeIgniter\Config\BaseService;
use CodeIgniter\Exceptions\ConfigException;
use RuntimeException;

/**
 * Service container SIMPEG v2.
 *
 * Adapter integrasi eksternal di-resolve di sini berdasarkan Config\Integrations::$*['driver']
 * (ADR-015: business logic bergantung ke interface, implementasi konkret di-inject).
 * Fase 0 hanya menyediakan driver 'mock'; driver real ditambahkan di Fase 6 tanpa mengubah consumer.
 */
class Services extends BaseService
{
    /**
     * Transport HTTP `lampiran:tarik` (MAKE-069): TLS verify, tanpa redirect, batas ukuran. Test meng-inject transport palsu.
     */
    public static function transportLampiran(int $timeoutDetik = 60, bool $getShared = true): \App\Libraries\Lampiran\TransportHttp
    {
        if ($getShared) {
            return static::getSharedInstance('transportLampiran', $timeoutDetik);
        }

        return new \App\Libraries\Lampiran\TransportCurl($timeoutDetik);
    }

    public static function authContext(bool $getShared = true): AuthContext
    {
        if ($getShared) {
            return static::getSharedInstance('authContext');
        }

        return new AuthContext();
    }

    public static function jwt(bool $getShared = true): JwtService
    {
        if ($getShared) {
            return static::getSharedInstance('jwt');
        }

        return new JwtService(config(Jwt::class));
    }

    // ------------------------------------------------------------------
    // Modul A — Autentikasi & Akun (Fase 1)
    // ------------------------------------------------------------------

    /**
     * Captcha A-03 dari Config\Auth::$captchaDriver. Driver 'mock' ditolak di production (ConfigException dari
     * MockCaptchaVerifier, ISSUE-021): authService dan resetPasswordService me-resolve captcha saat dibangun, sehingga
     * login, refresh/logout, serta lupa/reset password gagal 500 (fail-closed) sampai .env diperbaiki.
     */
    public static function captchaVerifier(bool $getShared = true): CaptchaVerifierInterface
    {
        if ($getShared) {
            return static::getSharedInstance('captchaVerifier');
        }

        $config = config(Auth::class);

        return match ($config->captchaDriver) {
            'mock'  => new MockCaptchaVerifier(),
            default => new TurnstileVerifier($config),
        };
    }

    public static function passwordVerifier(bool $getShared = true): PasswordVerifier
    {
        if ($getShared) {
            return static::getSharedInstance('passwordVerifier');
        }

        return new PasswordVerifier(new PenggunaModel(), config(Auth::class));
    }

    public static function lockoutService(bool $getShared = true): LockoutService
    {
        if ($getShared) {
            return static::getSharedInstance('lockoutService');
        }

        return new LockoutService(new LoginAttemptModel(), config(Auth::class));
    }

    public static function authService(bool $getShared = true): AuthService
    {
        if ($getShared) {
            return static::getSharedInstance('authService');
        }

        return new AuthService(
            new PenggunaModel(),
            static::passwordVerifier(),
            static::lockoutService(),
            static::captchaVerifier(),
            static::jwt(),
            new AuditLogModel(),
        );
    }

    public static function passwordService(bool $getShared = true): PasswordService
    {
        if ($getShared) {
            return static::getSharedInstance('passwordService');
        }

        return new PasswordService(new PenggunaModel(), static::passwordVerifier(), static::jwt());
    }

    public static function resetPasswordService(bool $getShared = true): ResetPasswordService
    {
        if ($getShared) {
            return static::getSharedInstance('resetPasswordService');
        }

        // Notifier sengaja tidak di-resolve di sini: driver yang ditolak (mis. log di production) hanya menggagalkan
        // forgot-password, bukan reset-password.
        return new ResetPasswordService(
            new PenggunaModel(),
            new ForgotAttemptModel(),
            static::passwordVerifier(),
            static::passwordService(),
            static::jwt(),
            config(Auth::class),
            captcha: static::captchaVerifier(),
        );
    }

    /**
     * Kanal pengiriman tautan reset password (A-07, ISSUE-006) dari Config\Auth::$resetTokenNotifier:
     * 'email' (production, CR-014: antrean `email` + worker `php spark queue:work email`, guard email.* dan
     * encryption.key di constructor), 'log' (development), 'mock' (test). Driver yang salah konfigurasi atau tidak
     * dikenal → ConfigException saat di-resolve (ResetPasswordService::request(), sebelum username dicari).
     */
    public static function resetTokenNotifier(bool $getShared = true): ResetTokenNotifierInterface
    {
        if ($getShared) {
            return static::getSharedInstance('resetTokenNotifier');
        }

        $driver = config(Auth::class)->resetTokenNotifier;

        return match ($driver) {
            'email' => new EmailResetTokenNotifier(config(Email::class), config(Encryption::class)),
            'mock'  => new MockResetTokenNotifier(),
            'log'   => new LogResetTokenNotifier(),
            default => throw new ConfigException("Driver auth.resetTokenNotifier '{$driver}' tidak dikenal (log|mock|email)."),
        };
    }

    public static function userService(bool $getShared = true): UserService
    {
        if ($getShared) {
            return static::getSharedInstance('userService');
        }

        return new UserService(new PenggunaModel(), static::passwordVerifier(), static::jwt());
    }

    public static function accountProvisioner(bool $getShared = true): AccountProvisioner
    {
        if ($getShared) {
            return static::getSharedInstance('accountProvisioner');
        }

        return new AccountProvisioner(new PenggunaModel(), static::passwordVerifier());
    }

    // ------------------------------------------------------------------
    // Modul G — Master Data (Fase 2)
    // ------------------------------------------------------------------

    public static function masterRegistry(bool $getShared = true): MasterRegistry
    {
        if ($getShared) {
            return static::getSharedInstance('masterRegistry');
        }

        return new MasterRegistry(config(MasterData::class));
    }

    public static function masterService(bool $getShared = true): MasterService
    {
        if ($getShared) {
            return static::getSharedInstance('masterService');
        }

        return new MasterService(static::masterRegistry(), static::cacheService());
    }

    /**
     * G-08 — hari libur (DBV-003/CR-010): daftar/detail role 1/4/5/8, tulis role 1, tanggalLibur() untuk Fase 5.
     */
    public static function hariLiburService(bool $getShared = true): \App\Libraries\MasterData\HariLiburService
    {
        if ($getShared) {
            return static::getSharedInstance('hariLiburService');
        }

        return new \App\Libraries\MasterData\HariLiburService();
    }

    /**
     * G-09 — web config bertipe (DBV-006/CR-030): CRUD role 1 + value()/values() untuk modul lain (cache diinvalidasi saat
     * tulis).
     */
    public static function webConfigService(bool $getShared = true): \App\Libraries\MasterData\WebConfigService
    {
        if ($getShared) {
            return static::getSharedInstance('webConfigService');
        }

        return new \App\Libraries\MasterData\WebConfigService(static::cacheService());
    }

    /**
     * G-10 — baca FAQ (UL_ALL) + rating artikel (UL_PEGAWAI). CRUD admin FAQ tetap lewat masterService.
     */
    public static function faqService(bool $getShared = true): FaqService
    {
        if ($getShared) {
            return static::getSharedInstance('faqService');
        }

        return new FaqService();
    }

    /**
     * Sanitasi HTML konten admin (HTMLPurifier whitelist, DBV-002). Shared: definisi purifier dibangun sekali.
     */
    public static function htmlSanitizer(bool $getShared = true): HtmlSanitizer
    {
        if ($getShared) {
            return static::getSharedInstance('htmlSanitizer');
        }

        return new HtmlSanitizer();
    }

    // ------------------------------------------------------------------
    // Modul B — Kepegawaian Core (Fase 3). Didaftarkan sekali di S0-A (MAKE-002); kontrak:
    // app/Controllers/Api/Kepegawaian/README.md. Tipe kembalian = interface. Setelah S0-A, satu-satunya perubahan yang
    // diizinkan di sini: pemilik service mengganti `new Stub...` dengan kelas nyata (dicatat di commit milestone-nya).
    // Stub di App\Libraries\Kepegawaian\Stub fail-closed (scope menolak semua, service lain → 501); fake untuk test
    // hanya di tests/_support/Kepegawaian, disuntik lewat Services::injectMock().
    // ------------------------------------------------------------------

    /**
     * Lingkup akses pegawai — WS-2 (MAKE-009).
     */
    public static function pegawaiScope(bool $getShared = true): PegawaiScopeInterface
    {
        if ($getShared) {
            return static::getSharedInstance('pegawaiScope');
        }

        return new PegawaiScope();
    }

    /**
     * Lampiran riwayat B-18 — WS-2 (MAKE-009).
     */
    public static function attachmentService(bool $getShared = true): AttachmentServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('attachmentService');
        }

        return new AttachmentService(static::storageAdapter());
    }

    /**
     * Penyimpanan berkas lampiran (LocalStorageAdapter) — WS-2 (MAKE-009).
     */
    public static function storageAdapter(bool $getShared = true): StorageAdapterInterface
    {
        if ($getShared) {
            return static::getSharedInstance('storageAdapter');
        }

        return new LocalStorageAdapter();
    }

    /**
     * Registry Definisi riwayat (auto-discovery folder Config\Kepegawaian::$definisiRiwayatPath) — WS-1.
     */
    public static function riwayatRegistry(bool $getShared = true): RiwayatRegistryInterface
    {
        if ($getShared) {
            return static::getSharedInstance('riwayatRegistry');
        }

        $config = config(Kepegawaian::class);

        // Scope di-resolve setiap dipakai (bukan ditangkap sekali) agar Services::injectMock('pegawaiScope') di test
        // berlaku juga untuk registry shared yang sudah ter-resolve.
        return RiwayatRegistry::dariFolder(
            static fn (): PegawaiScopeInterface => static::pegawaiScope(),
            $config->definisiRiwayatPath,
            $config->definisiRiwayatNamespace,
        );
    }

    /**
     * RiwayatEngine — WS-1 (MAKE-004).
     */
    public static function riwayatService(bool $getShared = true): RiwayatServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('riwayatService');
        }

        return new RiwayatEngine();
    }

    /**
     * SnapshotSync — WS-1 (MAKE-004).
     */
    public static function snapshotSync(bool $getShared = true): SnapshotSyncInterface
    {
        if ($getShared) {
            return static::getSharedInstance('snapshotSync');
        }

        return new SnapshotSync();
    }

    /**
     * Daftar & detail pegawai — WS-2 (MAKE-010/MAKE-014).
     */
    public static function pegawaiService(bool $getShared = true): PegawaiServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('pegawaiService');
        }

        return new PegawaiService();
    }

    /**
     * Biodata dua jalur + approval draft B-03/B-04 — WS-2 (MAKE-010/MAKE-011).
     */
    public static function biodataService(bool $getShared = true): BiodataServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('biodataService');
        }

        return new BiodataService();
    }

    /**
     * Koreksi NIP cascade B-06 — WS-2 (MAKE-010).
     */
    public static function nipCascade(bool $getShared = true): NipCascadeInterface
    {
        if ($getShared) {
            return static::getSharedInstance('nipCascade');
        }

        return new NipCascadeService();
    }

    /**
     * Struktur organisasi B-19 — WS-2 (MAKE-012).
     */
    public static function strukturService(bool $getShared = true): StrukturServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('strukturService');
        }

        return new StrukturService(null, static fn () => service('cacheService'));
    }

    /**
     * LKH B-12b — WS-2 (MAKE-013).
     */
    public static function lkhService(bool $getShared = true): LkhServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('lkhService');
        }

        return new LkhService();
    }

    /**
     * Konket B-13 — WS-2 (MAKE-013).
     */
    public static function konketService(bool $getShared = true): KonketServiceInterface
    {
        if ($getShared) {
            return static::getSharedInstance('konketService');
        }

        return new KonketService();
    }

    // ------------------------------------------------------------------
    // Fondasi (Fase 0)
    // ------------------------------------------------------------------

    public static function cacheService(bool $getShared = true): CacheService
    {
        if ($getShared) {
            return static::getSharedInstance('cacheService');
        }

        return new CacheService(static::cache());
    }

    public static function esignGateway(bool $getShared = true): EsignGatewayInterface
    {
        if ($getShared) {
            return static::getSharedInstance('esignGateway');
        }

        $driver = config(Integrations::class)->esign['driver'];

        return match ($driver) {
            'mock' => new MockEsignAdapter(),
            // Fase 6 Jalur B (MAKE-065, H-02): BSrE real; konfigurasi kosong/tidak sah gagal saat dibuat (AC-K.4).
            // `tlsVerify = false` DIIZINKAN khusus e-sign (keputusan Horii 03-11-2026, ikut legacy) dengan peringatan log
            // sekali per proses; lihat README-deploy §1c.
            'bsre'  => new \App\Libraries\Esign\BsreEsignAdapter(static::klienHttp(), config(Integrations::class)->esign),
            default => throw new RuntimeException("Esign driver '{$driver}' belum tersedia."),
        };
    }

    /**
     * Gateway e-sign untuk `services/s_esign` (MuDig, MAKE-065 B4b, F6-16): pemanggil mengirim NIK penanda tangan langsung
     * [K `S_esign.php`], jadi argumen `$nip` kontrak {@see EsignGatewayInterface} diperlakukan sebagai NIK — adapter BSrE
     * tanpa pencarian `pegawai.nik`, mock tanpa menulis pengenal ke log. Kontrak interface tidak berubah.
     */
    public static function esignGatewayNikLangsung(bool $getShared = true): EsignGatewayInterface
    {
        if ($getShared) {
            return static::getSharedInstance('esignGatewayNikLangsung');
        }

        $driver = config(Integrations::class)->esign['driver'];

        return match ($driver) {
            'mock'  => new MockEsignAdapter([], false),
            'bsre'  => new \App\Libraries\Esign\BsreEsignAdapter(static::klienHttp(), config(Integrations::class)->esign, static fn (#[\SensitiveParameter] string $nik): ?string => trim($nik) !== '' ? trim($nik) : null),
            default => throw new RuntimeException("Esign driver '{$driver}' belum tersedia."),
        };
    }

    public static function siasnGateway(bool $getShared = true): SiasnGatewayInterface
    {
        if ($getShared) {
            return static::getSharedInstance('siasnGateway');
        }

        $driver = config(Integrations::class)->siasn['driver'];

        return match ($driver) {
            'mock' => new MockSiasnAdapter(),
            // Fase 6 Jalur B (MAKE-067, H-03): SIASN BKN nyata; alamat & token dari blok `integrations.bkn.*`
            // (`baseUrlApi` + token gateway/SSO), konfigurasi kosong gagal saat dibuat (AC-K.4).
            'bkn'   => new \App\Libraries\Siasn\SiasnAdapter(static::tokenBkn(), (string) config(Integrations::class)->bkn['baseUrlApi']),
            default => throw new RuntimeException("SIASN driver '{$driver}' belum tersedia."),
        };
    }

    public static function pushNotifGateway(bool $getShared = true): PushNotifGatewayInterface
    {
        if ($getShared) {
            return static::getSharedInstance('pushNotifGateway');
        }

        $driver = config(Integrations::class)->push['driver'];

        return match ($driver) {
            'mock' => new MockFcmAdapter(),
            // Fase 6 MAKE-066 (F6-11): FCM HTTP v1; konfigurasi kosong gagal saat dibuat (AC-K.4).
            'fcm'   => new \App\Libraries\Push\FcmV1Adapter(static::klienHttp(), static::cacheService(), config(Integrations::class)->push),
            default => throw new RuntimeException("Push driver '{$driver}' belum tersedia (adapter real dikerjakan di Fase 6)."),
        };
    }

    /**
     * Penulis log integrasi bersama Jalur A & B (PRD Fase 6 §7.0.2, kontrak CR-091; tabel `integrasi_log` DBV-027).
     */
    public static function integrasiLog(bool $getShared = true): \App\Interfaces\Integrasi\IntegrasiLogInterface
    {
        if ($getShared) {
            return static::getSharedInstance('integrasiLog');
        }

        return new \App\Libraries\Integrasi\Log\IntegrasiLog(\Config\Database::connect());
    }

    /**
     * Identitas klien layanan yang lolos filter `klienLayanan`/`simapiToken` pada request berjalan (MAKE-058, ADR-036).
     */
    public static function klienSaatIni(bool $getShared = true): \App\Libraries\Integrasi\Klien\KlienSaatIni
    {
        if ($getShared) {
            return static::getSharedInstance('klienSaatIni');
        }

        return new \App\Libraries\Integrasi\Klien\KlienSaatIni();
    }

    /**
     * Klien HTTP keluar bersama Fase 6 (BP-3/BP-5, MAKE-063): transport cURL + log integrasi + redaksi.
     */
    public static function klienHttp(bool $getShared = true): \App\Libraries\Integrasi\Http\KlienHttp
    {
        if ($getShared) {
            return static::getSharedInstance('klienHttp');
        }

        return new \App\Libraries\Integrasi\Http\KlienHttp(new \App\Libraries\Integrasi\Http\CurlTransport(), static::integrasiLog());
    }

    /**
     * Penyedia token BKN (gateway/SSO SIASN, token e-Kinerja) — MAKE-063, bentuk ikut legacy (CR-092/Q6-17).
     */
    public static function tokenBkn(bool $getShared = true): \App\Libraries\Bkn\TokenBkn
    {
        if ($getShared) {
            return static::getSharedInstance('tokenBkn');
        }

        return new \App\Libraries\Bkn\TokenBkn(static::klienHttp(), static::cacheService(), config(Integrations::class)->bkn);
    }

    /**
     * Penerbit surat cuti belum-TTE saat efek final (PRD Fase 4 §6.5.2): SuratCutiService (MAKE-023; di M3 berupa no-op).
     */
    public static function penerbitSuratCuti(bool $getShared = true): \App\Interfaces\Layanan\PenerbitSuratCutiInterface
    {
        if ($getShared) {
            return static::getSharedInstance('penerbitSuratCuti');
        }

        return new \App\Libraries\Layanan\Cuti\SuratCutiService();
    }

    /**
     * Penerbitan surat cuti ber-TTE (PRD Fase 4 §6.5, MAKE-023): adapter dari `esignGateway` (driver mock di Fase 4).
     */
    public static function esignCutiService(bool $getShared = true): \App\Libraries\Layanan\Cuti\EsignCutiService
    {
        if ($getShared) {
            return static::getSharedInstance('esignCutiService');
        }

        return new \App\Libraries\Layanan\Cuti\EsignCutiService(
            db_connect(),
            static::cutiService(),
            new \App\Libraries\Layanan\Cuti\SuratCutiService(null, static::attachmentService()),
            static::esignGateway(),
            static::cutiNotifikasiService(),
            static::tokenSuratCuti(),
            static::cacheService(),
        );
    }

    /**
     * Token publik surat cuti (PRD Fase 6 v1.0f Q6-22/Q6-23, MAKE-065; tabel DBV-030). Dasar URL publik =
     * `layanan.urlPublikSurat` (gagal-cepat bila tidak sah; wajib https di production, review B4a P5): verifikasi
     * `verify/surat-cuti/{token}` (halaman SPA) dan PDF `api/v1/publik/surat-cuti/{token}/pdf`.
     */
    public static function tokenSuratCuti(bool $getShared = true): \App\Libraries\Layanan\Cuti\TokenSuratCutiService
    {
        if ($getShared) {
            return static::getSharedInstance('tokenSuratCuti');
        }

        $dasar = rtrim(config(\Config\Layanan::class)->urlPublikSurat(), '/');

        return new \App\Libraries\Layanan\Cuti\TokenSuratCutiService(db_connect(), $dasar . '/verify/surat-cuti/', $dasar . '/api/v1/publik/surat-cuti/');
    }

    /**
     * Verifikasi & PDF publik surat cuti ber-token (Q6-22/Q6-23, AC-02.7/AC-02.8).
     */
    public static function verifikasiSuratCutiService(bool $getShared = true): \App\Libraries\Layanan\Cuti\VerifikasiSuratCutiService
    {
        if ($getShared) {
            return static::getSharedInstance('verifikasiSuratCutiService');
        }

        return new \App\Libraries\Layanan\Cuti\VerifikasiSuratCutiService(
            static::tokenSuratCuti(),
            new \App\Libraries\Layanan\Cuti\SuratCutiService(null, static::attachmentService()),
        );
    }

    /**
     * Cuti online (MAKE-022 M3): kabel service ber-DB (PRD Fase 4 §6.2–§6.4).
     */
    public static function cutiService(bool $getShared = true): \App\Libraries\Layanan\Cuti\CutiService
    {
        if ($getShared) {
            return static::getSharedInstance('cutiService');
        }

        $db     = db_connect();
        $aturan = config(\Config\Cuti::class)->aturan();
        $kuota  = new \App\Libraries\Layanan\Cuti\KuotaCutiService($db, $aturan, new \App\Libraries\MasterData\HariLiburService($db));

        return new \App\Libraries\Layanan\Cuti\CutiService(
            $db,
            $aturan,
            $kuota,
            new \App\Libraries\Layanan\Cuti\EfekFinalCutiService($db, $kuota, static::penerbitSuratCuti()),
            new \App\Libraries\Layanan\Cuti\AtasanLangsungCuti($db),
            new \App\Libraries\Layanan\Cuti\PejabatBerwenangCuti($db),
            new \App\Libraries\Layanan\Cuti\ApproverTerjangkau($db),
            static::pegawaiScope(),
            static::attachmentService(),
            null,
            null,
            static::cutiNotifikasiService(),
        );
    }

    /**
     * Persetujuan berjenjang cuti (MAKE-022 M3): state machine, efek final, tunda, atas nama.
     */
    public static function cutiApprovalService(bool $getShared = true): \App\Libraries\Layanan\Cuti\CutiApprovalService
    {
        if ($getShared) {
            return static::getSharedInstance('cutiApprovalService');
        }

        $db     = db_connect();
        $aturan = config(\Config\Cuti::class)->aturan();
        $kuota  = new \App\Libraries\Layanan\Cuti\KuotaCutiService($db, $aturan, new \App\Libraries\MasterData\HariLiburService($db));

        return new \App\Libraries\Layanan\Cuti\CutiApprovalService(
            $db,
            $aturan,
            static::cutiService(),
            $kuota,
            new \App\Libraries\Layanan\Cuti\EfekFinalCutiService($db, $kuota, static::penerbitSuratCuti()),
            new \App\Libraries\Layanan\Cuti\ApproverTerjangkau($db),
            static::cutiNotifikasiService(),
        );
    }

    /**
     * Titik kirim notifikasi cuti (PRD Fase 4 §6.6.2, MAKE-023 M4).
     */
    public static function cutiNotifikasiService(bool $getShared = true): \App\Libraries\Layanan\Cuti\CutiNotifikasiService
    {
        if ($getShared) {
            return static::getSharedInstance('cutiNotifikasiService');
        }

        $db = db_connect();

        return new \App\Libraries\Layanan\Cuti\CutiNotifikasiService(
            static::notifikasiLayanan(),
            new \App\Libraries\Layanan\Cuti\ApproverTerjangkau($db),
            new \App\Libraries\Layanan\Notifikasi\PenerimaNotifikasi($db),
        );
    }

    /**
     * Kelola saldo cuti tahunan (MAKE-022 M3, PRD Fase 4 §6.3.6).
     */
    public static function saldoCutiService(bool $getShared = true): \App\Libraries\Layanan\Cuti\SaldoCutiService
    {
        if ($getShared) {
            return static::getSharedInstance('saldoCutiService');
        }

        return new \App\Libraries\Layanan\Cuti\SaldoCutiService(db_connect(), config(\Config\Cuti::class)->aturan(), new PegawaiScope());
    }

    /**
     * Petugas approval cuti `pa_layanan` (MAKE-022 M3, PRD Fase 4 §6.4.8).
     */
    public static function petugasApprovalCutiService(bool $getShared = true): \App\Libraries\Layanan\Cuti\PetugasApprovalCutiService
    {
        if ($getShared) {
            return static::getSharedInstance('petugasApprovalCutiService');
        }

        return new \App\Libraries\Layanan\Cuti\PetugasApprovalCutiService(db_connect());
    }

    // Modul C — Layanan TB/IB/PMK (Fase 4, MAKE-024 M5).

    /**
     * Titik sambung notifikasi cuti/TB/IB/PMK (PRD §6.6.1): NotifikasiService (MAKE-023 M4) menggantikan
     * NotifikasiNoOp tanpa mengubah pemanggil TB/IB/PMK.
     */
    public static function notifikasiLayanan(bool $getShared = true): NotifikasiLayananInterface
    {
        if ($getShared) {
            return static::getSharedInstance('notifikasiLayanan');
        }

        return new NotifikasiService();
    }

    /**
     * Kontrak "TB penuh bebas presensi" untuk Fase 5 D-06 (PRD §6.7.5).
     */
    public static function statusTugasBelajar(bool $getShared = true): StatusTugasBelajarInterface
    {
        if ($getShared) {
            return static::getSharedInstance('statusTugasBelajar');
        }

        return new StatusTugasBelajar();
    }

    // Modul F Jalur C — Pusat Notifikasi F-08 (Fase 7, MAKE-085; PRD Fase 7 v2.0 §7).

    /**
     * Sumber notifikasi berita (F-07 Jalur A, MAKE-081): tabel `news` ada di skema utama sejak DBV-032.
     */
    public static function sumberNotifikasiBerita(bool $getShared = true): \App\Interfaces\Notifikasi\SumberNotifikasiInterface
    {
        if ($getShared) {
            return static::getSharedInstance('sumberNotifikasiBerita');
        }

        return new \App\Libraries\Dashboard\Konten\Berita\SumberBerita(db_connect());
    }

    /**
     * Penghitung tiket Halo Simpeg untuk lonceng (Q8-06 = B, BP8-1; PRD Fase 8 v1.3 §6.2, AC-E06.9, MAKE-071): angka = `total`
     * `GET halo-simpeg/tiket/ringkasan`; role di luar 1–7 = 0.
     */
    public static function ringkasanTiket(bool $getShared = true): \App\Interfaces\Notifikasi\RingkasanTiketInterface
    {
        if ($getShared) {
            return static::getSharedInstance('ringkasanTiket');
        }

        return new \App\Libraries\HaloSimpeg\RingkasanTiket(db_connect());
    }

    // Modul Disiplin Terintegrasi (MAKE-503; PRD Disiplin v1.1 BPD-1).

    /**
     * Kewenangan modul Disiplin untuk akun yang sedang login (peran petugas aktif, cakupan kasus, DTO per peran). Tidak dibagi
     * antarpermintaan secara bawaan karena bergantung pada `authContext`.
     */
    public static function aksesKasusDisiplin(bool $getShared = false): \App\Libraries\Disiplin\AksesKasus
    {
        if ($getShared) {
            return static::getSharedInstance('aksesKasusDisiplin');
        }

        return \App\Libraries\Disiplin\AksesKasus::dariKonteks();
    }
}
