<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\ValidasiDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Validasi Promosi/Mutasi (SK E.2, MAKE-510): periksa (`GET validasi`) dan catat hasil (`POST validasi`). Kontrak: README folder ini.
 */
final class ValidasiController extends DisiplinController
{
    public function show(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new ValidasiDisiplin())->periksa($this->akses(), $this->query())));
    }

    public function create(): ResponseInterface
    {
        return $this->respondSuccess((new ValidasiDisiplin())->catat($this->akses(), $this->payload()), 201);
    }
}
