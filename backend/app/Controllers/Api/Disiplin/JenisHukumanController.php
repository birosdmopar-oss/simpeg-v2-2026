<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\JenisHukumanDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `pengaturan/jenis-hukuman*` (MAKE-503): GET = Super Admin atau PIC aktif; tulis = Super Admin (filter route).
 */
final class JenisHukumanController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        $this->akses()->wajibAdminAtauPic();

        return $this->tanpaCache($this->respondSuccess($this->service()->daftar($this->query())));
    }

    public function create(): ResponseInterface
    {
        return $this->respondSuccess($this->service()->buat($this->payload()), 201);
    }

    public function update(int|string $id): ResponseInterface
    {
        return $this->respondSuccess($this->service()->ubah($this->idValid($id), $this->payload()));
    }

    public function status(int|string $id): ResponseInterface
    {
        return $this->respondSuccess($this->service()->setStatus($this->idValid($id), $this->payload()['status'] ?? null));
    }

    private function service(): JenisHukumanDisiplin
    {
        return new JenisHukumanDisiplin();
    }
}
