<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Controllers\Api\ApiController;
use App\Exceptions\ValidationException;
use App\Libraries\Disiplin\AksesKasus;

/**
 * Basis controller modul Disiplin Terintegrasi (MAKE-503): validasi id path, query, akses akun. Role kasar dicek filter route
 * (`Config/RoutesDisiplin.php`); peran petugas dan aturan di service `App\Libraries\Disiplin\*` (BPD-1). Kontrak: README folder ini.
 */
abstract class DisiplinController extends ApiController
{
    protected function idValid(int|string $id): int
    {
        $s = (string) $id;

        if (preg_match('/^[1-9][0-9]{0,9}\z/', $s) !== 1) {
            throw ValidationException::forField('id', 'ID tidak valid.');
        }

        return (int) $s;
    }

    /**
     * @return array<string, mixed>
     */
    protected function query(): array
    {
        $q = $this->request->getGet();

        return is_array($q) ? $q : [];
    }

    protected function akses(): AksesKasus
    {
        return service('aksesKasusDisiplin');
    }
}
