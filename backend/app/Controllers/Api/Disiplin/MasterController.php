<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\ReferensiDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `pengaturan/kode-alasan`, `pengaturan/jenis-dokumen` (A, P; MAKE-503): daftar tetap, hanya baca.
 */
final class MasterController extends DisiplinController
{
    public function kodeAlasan(): ResponseInterface
    {
        $this->akses()->wajibAdminAtauPic();

        return $this->tanpaCache($this->respondSuccess((new ReferensiDisiplin())->kodeAlasan()));
    }

    public function jenisDokumen(): ResponseInterface
    {
        $this->akses()->wajibAdminAtauPic();

        return $this->tanpaCache($this->respondSuccess((new ReferensiDisiplin())->jenisDokumen()));
    }
}
