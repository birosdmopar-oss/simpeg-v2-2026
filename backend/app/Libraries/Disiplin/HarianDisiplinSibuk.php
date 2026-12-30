<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use RuntimeException;

/**
 * MAKE-516 — run nyata `disiplin:harian` lain sedang berjalan (kunci `GET_LOCK` dipegang). Pesan disusun aplikasi tanpa NIP.
 */
final class HarianDisiplinSibuk extends RuntimeException
{
}
