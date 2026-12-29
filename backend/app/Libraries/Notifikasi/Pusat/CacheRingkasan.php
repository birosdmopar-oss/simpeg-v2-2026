<?php

declare(strict_types=1);

namespace App\Libraries\Notifikasi\Pusat;

use App\Libraries\Auth\AuthContext;
use App\Libraries\CacheService;
use Closure;
use Throwable;

/**
 * CR-311 (audit optimasi 17-12 P1-2) — micro-cache angka lonceng per pengguna: `notifikasi/ringkasan` (F-08) dan
 * `halo-simpeg/tiket/ringkasan` (Fase 8). Isi cache tidak pernah dipakai lintas pengguna.
 *
 * - Kunci per NIP (`n<nip>`) bila akun ber-NIP, selain itu per akun (`u<id_pengguna>`), supaya pengirim notifikasi cukup tahu
 *   NIP penerima untuk membuang cache-nya ({@see self::lupakanNip()}). Nilai tersimpan membawa sidik `id_pengguna|role|nip`;
 *   sidik berbeda (akun lain dengan NIP sama, role berubah) = dianggap kosong dan dihitung ulang.
 * - TTL ≤ 0 = tanpa cache. Galat handler cache tidak pernah menggagalkan permintaan (dihitung langsung).
 */
final class CacheRingkasan
{
    public const JENIS_NOTIFIKASI = 'notif_ringkasan';

    public const JENIS_TIKET = 'tiket_ringkasan';

    private const SEMUA_JENIS = [self::JENIS_NOTIFIKASI, self::JENIS_TIKET];

    /** @var array<string, true> NIP penerima yang cache-nya dibuang sesudah commit */
    private static array $nipTertunda = [];

    public function __construct(private readonly ?CacheService $cache = null)
    {
    }

    /**
     * @template T
     *
     * @param Closure(): T $hitung
     *
     * @return T
     */
    public function ingat(string $jenis, AuthContext $auth, int $ttl, Closure $hitung): mixed
    {
        $kunci = self::kunci($jenis, $auth->nip(), $auth->idPengguna());

        if ($ttl <= 0 || $kunci === null) {
            return $hitung();
        }

        \App\Libraries\Database\SesudahCommit::jalankanBilaBebas();
        $sidik = self::sidik($auth);

        try {
            $simpan = $this->cache()->get($kunci);

            if (is_array($simpan) && ($simpan['sidik'] ?? null) === $sidik && array_key_exists('data', $simpan)) {
                return $simpan['data'];
            }
        } catch (Throwable) {
            return $hitung();
        }

        $data = $hitung();

        try {
            $this->cache()->set($kunci, ['sidik' => $sidik, 'data' => $data], $ttl);
        } catch (Throwable) {
            // cache gagal ditulis: angka tetap benar, hanya tidak tersimpan
        }

        return $data;
    }

    /**
     * Buang semua angka lonceng milik pengguna ini (dipanggil sesudah ia mengubah data).
     */
    public function lupakan(AuthContext $auth): void
    {
        foreach (self::SEMUA_JENIS as $jenis) {
            $this->buang(self::kunci($jenis, $auth->nip(), $auth->idPengguna()));
        }
    }

    /**
     * CR-326: buang angka lonceng penerima SESUDAH transaksi pengirim selesai (dulu langsung, sebelum commit: poll di antaranya
     * bisa menyimpan lagi angka lama sampai TTL). NIP dikumpulkan; dijalankan {@see SesudahCommit}.
     */
    public static function lupakanNipSesudahCommit(?\CodeIgniter\Database\BaseConnection $db, string ...$nips): void
    {
        foreach ($nips as $nip) {
            self::$nipTertunda[$nip] = true;
        }

        if (self::$nipTertunda === []) {
            return;
        }

        \App\Libraries\Database\SesudahCommit::jalankan($db, 'ringkasan-lonceng', static function (): void {
            $nips              = array_map('strval', array_keys(self::$nipTertunda));
            self::$nipTertunda = [];
            (new self())->lupakanNip(...$nips);
        });
    }

    /**
     * Buang angka lonceng pemilik NIP (penerima notifikasi baru).
     */
    public function lupakanNip(string ...$nips): void
    {
        foreach ($nips as $nip) {
            foreach (self::SEMUA_JENIS as $jenis) {
                $this->buang(self::kunci($jenis, $nip, null));
            }
        }
    }

    /**
     * Kunci aman untuk semua handler (karakter `{}()/\@:` dilarang CI4): NIP dibersihkan ke [0-9A-Za-z_-].
     */
    public static function kunci(string $jenis, ?string $nip, ?int $idPengguna): ?string
    {
        $nip = trim((string) $nip);

        if ($nip !== '') {
            return $jenis . '_n' . preg_replace('/[^0-9A-Za-z_-]/', '_', $nip);
        }

        return $idPengguna === null ? null : $jenis . '_u' . $idPengguna;
    }

    private static function sidik(AuthContext $auth): string
    {
        return $auth->idPengguna() . '|' . $auth->role() . '|' . trim((string) $auth->nip());
    }

    private function buang(?string $kunci): void
    {
        if ($kunci === null) {
            return;
        }

        try {
            $this->cache()->invalidate($kunci);
        } catch (Throwable) {
            // dibiarkan basi sampai TTL
        }
    }

    private function cache(): CacheService
    {
        return $this->cache ?? service('cacheService');
    }
}
