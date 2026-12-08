<?php

declare(strict_types=1);

namespace App\Libraries\Kepegawaian\Stub;

use App\Exceptions\BelumTersediaException;
use App\Interfaces\Kepegawaian\BiodataServiceInterface;
use App\Libraries\Auth\AuthContext;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Stub S0-A (MAKE-002). Implementasi nyata `App\Libraries\Kepegawaian\Pegawai\BiodataService` sejak MAKE-010 (dipasang
 * di Services.php); stub tetap fail-closed (BelumTersediaException → 501).
 */
final class StubBiodataService implements BiodataServiceInterface
{
    public function ubah(AuthContext $auth, string $nip, array $data, ?UploadedFile $foto = null): array
    {
        throw new BelumTersediaException('ubah biodata');
    }

    public function foto(AuthContext $auth, string $nip): array
    {
        throw new BelumTersediaException('foto pegawai');
    }

    public function fotoSistem(string $nip): ?array
    {
        throw new BelumTersediaException('foto pegawai');
    }

    public function antreanPengajuan(AuthContext $auth, array $filter = []): array
    {
        throw new BelumTersediaException('antrean pengajuan biodata');
    }

    public function pengajuan(AuthContext $auth, int $idHist): array
    {
        throw new BelumTersediaException('pengajuan biodata');
    }

    public function fotoPengajuan(AuthContext $auth, int $idHist): array
    {
        throw new BelumTersediaException('foto pengajuan biodata');
    }

    public function prosesPengajuan(AuthContext $auth, int $idHist, string $aksi, ?string $reasonNote, ?string $versi = null): array
    {
        throw new BelumTersediaException('proses pengajuan biodata');
    }
}
