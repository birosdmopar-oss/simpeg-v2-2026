<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\MatriksKewenangan;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `pengaturan/matriks*` (MAKE-503): GET = Super Admin atau PIC aktif; tulis = Super Admin (filter route).
 */
final class MatriksController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        $this->akses()->wajibAdminAtauPic();

        return $this->tanpaCache($this->respondSuccess($this->service()->daftar()));
    }

    public function create(): ResponseInterface
    {
        return $this->respondSuccess($this->service()->buat($this->payload()), 201);
    }

    public function update(int|string $id): ResponseInterface
    {
        return $this->respondSuccess($this->service()->ubah($this->idValid($id), $this->payload()));
    }

    public function delete(int|string $id): ResponseInterface
    {
        return $this->respondSuccess($this->service()->hapus($this->idValid($id)));
    }

    private function service(): MatriksKewenangan
    {
        return new MatriksKewenangan();
    }
}
