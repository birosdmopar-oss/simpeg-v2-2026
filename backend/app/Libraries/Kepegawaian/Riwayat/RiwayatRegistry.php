<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Riwayat;

use App\Constants\Role;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Libraries\Auth\AuthContext;
use Closure;
use LogicException;
use ReflectionClass;

/**
 * Registry Definisi riwayat dengan auto-discovery (S0-A MAKE-002; pemilik WS-1).
 *
 * temukan() memindai satu folder: setiap `*.php` = satu kelas `<namespace>\<nama berkas>` turunan RiwayatDefinisi
 * (kelas abstrak dilewati, boleh dipakai sebagai basis bersama). Definisi yang salah bentuk — slug di luar
 * JenisRiwayat::SLUG, slug ganda, nama tabel/kolom tidak valid, aksi/role izin tidak dikenal — ditolak LogicException
 * saat registry dibangun (kesalahan kode, gagal keras, bukan diam-diam). Kode lampiran `jenis_rwy` juga wajib unik
 * antar-Definisi.
 *
 * Scope boleh diberikan sebagai Closure yang dipanggil setiap descriptorUntuk(): Config\Services memakai
 * `static fn () => service('pegawaiScope')` sehingga `Services::injectMock('pegawaiScope', $fake)` berlaku juga untuk
 * registry shared yang sudah ter-resolve.
 */
final class RiwayatRegistry implements RiwayatRegistryInterface
{
    private const IDENTIFIER = '/^[a-z][a-z0-9_]*$/';

    /**
     * @var array<string, RiwayatDefinisi> slug => definisi, urut urutanTab() lalu slug
     */
    private array $definisi = [];

    /**
     * @var array<int, array{0: RiwayatDefinisi, 1: AturanLampiran}> kode jenis_rwy => [definisi pemilik, aturan]
     */
    private array $lampiran = [];

    /**
     * @param PegawaiScopeInterface|Closure(): PegawaiScopeInterface $scope
     * @param list<RiwayatDefinisi>                                  $definisi
     */
    public function __construct(private readonly PegawaiScopeInterface|Closure $scope, array $definisi)
    {
        foreach ($definisi as $d) {
            self::periksa($d);

            if (isset($this->definisi[$d->jenis()])) {
                throw new LogicException("Definisi riwayat '{$d->jenis()}' terdaftar lebih dari sekali.");
            }

            $this->definisi[$d->jenis()] = $d;

            foreach ($d->lampiran() as $aturan) {
                if (isset($this->lampiran[$aturan->idRiwayat])) {
                    $pemilik = $this->lampiran[$aturan->idRiwayat][0]->jenis();

                    throw new LogicException("Kode lampiran jenis_rwy {$aturan->idRiwayat} dipakai '{$pemilik}' dan '{$d->jenis()}'.");
                }

                $this->lampiran[$aturan->idRiwayat] = [$d, $aturan];
            }
        }

        uasort(
            $this->definisi,
            static fn (RiwayatDefinisi $a, RiwayatDefinisi $b): int => [$a->urutanTab(), $a->jenis()] <=> [$b->urutanTab(), $b->jenis()],
        );
    }

    /**
     * @param PegawaiScopeInterface|Closure(): PegawaiScopeInterface $scope
     */
    public static function dariFolder(PegawaiScopeInterface|Closure $scope, string $folder, string $namespace): self
    {
        return new self($scope, self::temukan($folder, $namespace));
    }

    /**
     * Auto-discovery Definisi di $folder. Folder tidak ada atau kosong → [].
     *
     * @return list<RiwayatDefinisi>
     */
    public static function temukan(string $folder, string $namespace): array
    {
        if (! is_dir($folder)) {
            return [];
        }

        $files = glob(rtrim($folder, '/\\') . DIRECTORY_SEPARATOR . '*.php') ?: [];
        sort($files, SORT_STRING);

        $hasil = [];

        foreach ($files as $file) {
            $class = rtrim($namespace, '\\') . '\\' . basename($file, '.php');

            if (! class_exists($class)) {
                throw new LogicException("Berkas Definisi riwayat {$file} tidak memuat kelas {$class}.");
            }

            $reflection = new ReflectionClass($class);

            if (! $reflection->isSubclassOf(RiwayatDefinisi::class)) {
                throw new LogicException("Kelas {$class} di folder Definisi riwayat bukan turunan RiwayatDefinisi.");
            }

            if ($reflection->isAbstract()) {
                continue;
            }

            /** @var RiwayatDefinisi $definisi */
            $definisi = $reflection->newInstance();
            $hasil[]  = $definisi;
        }

        return $hasil;
    }

    public function semua(): array
    {
        return array_values($this->definisi);
    }

    public function definisi(string $jenis): ?RiwayatDefinisi
    {
        return $this->definisi[$jenis] ?? null;
    }

    public function definisiUntukLampiran(int $idRiwayat): ?RiwayatDefinisi
    {
        return $this->lampiran[$idRiwayat][0] ?? null;
    }

    public function aturanLampiran(int $idRiwayat): ?AturanLampiran
    {
        return $this->lampiran[$idRiwayat][1] ?? null;
    }

    public function descriptorUntuk(AuthContext $auth, string $nip): array
    {
        $role  = $auth->role();
        $scope = $this->scope instanceof Closure ? ($this->scope)() : $this->scope;
        // Lingkup ditanya sekali per permintaan, bukan per jenis.
        $lihat  = null;
        $ubah   = null;
        $proses = null;
        $hasil  = [];

        foreach ($this->definisi as $d) {
            if ($d->alur() === AlurRiwayat::Usulan || ! $d->boleh(AksiRiwayat::Lihat, $role)) {
                continue;
            }

            $lihat ??= $scope->bolehLihat($auth, $nip);

            if (! $lihat || ! $d->bolehAksiUntuk($auth, AksiRiwayat::Lihat, $nip)) {
                continue;
            }

            // CR-228 (review integrasi P-1, aditif): FE meniru KunciPengajuan — alur `admin` tidak dikunci saat Menunggu.
            $descriptor = ['jenis' => $d->jenis(), 'label' => $d->label(), 'alur' => $d->alur()->value];

            foreach (AksiRiwayat::cases() as $aksi) {
                $boleh = $d->boleh($aksi, $role);

                // can_process memakai jalur proses (bolehProses, CR-045) — sama dengan RiwayatEngine::proses().
                if ($boleh && $aksi === AksiRiwayat::Proses) {
                    $proses ??= $scope->bolehProses($auth, $nip);
                    $boleh = $proses;
                } elseif ($boleh && $aksi->mengubah()) {
                    $ubah ??= $scope->bolehUbah($auth, $nip);
                    $boleh = $ubah;
                }

                // Izin per pegawai sasaran (RiwayatDefinisi::bolehAksiUntuk, aditif MAKE-005).
                $boleh = $boleh && $d->bolehAksiUntuk($auth, $aksi, $nip);

                $descriptor[$aksi->kunciDescriptor()] = $boleh;
            }

            /** @var array{jenis: string, label: string, alur: string|null, can_view: bool, can_create: bool, can_edit: bool, can_delete: bool, can_process: bool} $descriptor */
            $hasil[] = $descriptor;
        }

        return $hasil;
    }

    private static function periksa(RiwayatDefinisi $d): void
    {
        $nama = $d::class;

        if (! JenisRiwayat::valid($d->jenis())) {
            throw new LogicException("Definisi {$nama}: slug '{$d->jenis()}' tidak ada di JenisRiwayat::SLUG.");
        }

        if (trim($d->label()) === '') {
            throw new LogicException("Definisi {$nama}: label wajib diisi.");
        }

        foreach ([$d->tabel(), $d->primaryKey(), $d->kolomNip(), $d->kolomStatus()] as $identifier) {
            if (preg_match(self::IDENTIFIER, $identifier) !== 1) {
                throw new LogicException("Definisi {$nama}: nama tabel/kolom '{$identifier}' tidak valid.");
            }
        }

        // Isian mentah (MAKE-019): nama sah, tidak bentrok dengan field fields(), kolom berkas, maupun kolom sistem.
        $terpakai = [
            ...array_map(static fn ($field): string => $field->name, $d->fields()),
            ...array_keys($d->kolomBerkas()),
            $d->kolomNip(),
            $d->kolomStatus(),
            $d->primaryKey(),
        ];

        foreach ($d->isianMentah() as $kunci) {
            if (preg_match(self::IDENTIFIER, $kunci) !== 1) {
                throw new LogicException("Definisi {$nama}: nama isian mentah '{$kunci}' tidak valid.");
            }

            if (in_array($kunci, $terpakai, true)) {
                throw new LogicException("Definisi {$nama}: isian mentah '{$kunci}' bentrok dengan field, kolom berkas, atau kolom sistem.");
            }
        }

        foreach ($d->izin() as $aksi => $roles) {
            if (AksiRiwayat::tryFrom($aksi) === null) {
                throw new LogicException("Definisi {$nama}: aksi izin '{$aksi}' tidak dikenal.");
            }

            foreach ($roles as $role) {
                if (! Role::isValid($role)) {
                    throw new LogicException("Definisi {$nama}: role {$role} pada izin '{$aksi}' tidak dikenal.");
                }
            }
        }
    }
}
