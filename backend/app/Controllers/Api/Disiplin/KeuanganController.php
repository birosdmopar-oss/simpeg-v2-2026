<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\KeuanganDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Halaman Biro Keuangan "Kasus Berdampak Keuangan" (K-50, MAKE-510). Kontrak: README folder ini, bagian MAKE-510.
 */
final class KeuanganController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new KeuanganDisiplin())->daftar($this->akses(), $this->query())));
    }
}
