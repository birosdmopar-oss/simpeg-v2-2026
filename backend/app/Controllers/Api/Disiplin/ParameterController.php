<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\ParameterDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `pengaturan/parameter*` (MAKE-503): GET = Super Admin atau PIC aktif; PUT = Super Admin (filter route).
 */
final class ParameterController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        $this->akses()->wajibAdminAtauPic();

        return $this->tanpaCache($this->respondSuccess((new ParameterDisiplin())->daftar()));
    }

    public function update(string $kode): ResponseInterface
    {
        return $this->respondSuccess((new ParameterDisiplin())->ubah($kode, $this->payload()));
    }
}
