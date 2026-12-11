<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\PetugasDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `pengaturan/petugas*` (A = role 1, filter route; MAKE-503). Kontrak: README folder ini.
 */
final class PetugasController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->service()->daftar($this->query())));
    }

    public function kandidat(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->service()->kandidat($this->query())));
    }

    public function create(): ResponseInterface
    {
        return $this->respondSuccess($this->service()->tambah($this->payload()), 201);
    }

    public function status(int|string $id): ResponseInterface
    {
        return $this->respondSuccess($this->service()->setStatus($this->idValid($id), $this->payload()['status'] ?? null));
    }

    public function delete(int|string $id): ResponseInterface
    {
        return $this->respondSuccess($this->service()->hapus($this->idValid($id)));
    }

    private function service(): PetugasDisiplin
    {
        return new PetugasDisiplin();
    }
}
