<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\KoreksiDataDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Penanganan permohonan Koreksi Data oleh PIC (role 2 di filter route, PIC aktif dicek service; MAKE-516). Kontrak: README folder ini.
 */
final class KoreksiDataController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new KoreksiDataDisiplin())->daftar($this->akses(), $this->query())));
    }

    public function bukti(int|string $id): ResponseInterface
    {
        return $this->unduhan((new KoreksiDataDisiplin())->bukti($this->akses(), $this->idValid($id)));
    }

    public function selesai(int|string $id): ResponseInterface
    {
        return $this->respondSuccess((new KoreksiDataDisiplin())->selesai($this->akses(), $this->idValid($id), $this->payload()));
    }
}
