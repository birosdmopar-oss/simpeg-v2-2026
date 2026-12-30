<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\PetugasDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `GET disiplin/saya` (role 1–7, MAKE-503): peran petugas aktif + flag menu + jumlah tugas. Kontrak: README folder ini.
 */
final class SayaController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        $auth = service('authContext');

        return $this->tanpaCache($this->respondSuccess((new PetugasDisiplin())->saya($auth->idPengguna(), $auth->role(), $auth->nip())));
    }
}
