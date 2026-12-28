<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\JejakAuditDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Jejak Audit modul Disiplin (FD-33, MAKE-510): hanya Super Admin (role 1). Kontrak: README folder ini, bagian MAKE-510.
 */
final class AuditController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new JejakAuditDisiplin())->daftar($this->akses(), $this->query())));
    }
}
