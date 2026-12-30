<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\ReferensiDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `GET disiplin/referensi` (P, K; MAKE-503): opsi formulir kasus. Petugas aktif dicek di AksesKasus (403 `bukan_petugas_aktif`).
 */
final class ReferensiController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        $this->akses()->wajibPetugas();

        return $this->tanpaCache($this->respondSuccess((new ReferensiDisiplin())->semua()));
    }
}
