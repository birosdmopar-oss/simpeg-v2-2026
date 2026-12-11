<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\PencarianPegawaiDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `GET pegawai?q=&untuk=` (K-35, CR-260): pencarian pegawai untuk terlapor/pelapor Tahap 1. Role 2 di filter route; PIC aktif
 * dicek service. Kontrak: README folder ini.
 */
final class PegawaiController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new PencarianPegawaiDisiplin())->cari($this->akses(), $this->query())));
    }
}
