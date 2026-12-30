<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\StatistikDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Dashboard (G, P, K), laporan statistik anonim SK F.6 (P), dan Laporan Semester (P) modul Disiplin (MAKE-510). Kontrak: README
 * folder ini, bagian MAKE-510.
 */
final class StatistikController extends DisiplinController
{
    public function dashboard(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new StatistikDisiplin())->dashboard($this->akses(), $this->query())));
    }

    public function laporanAnonim(): ResponseInterface
    {
        $query  = $this->query();
        $format = $query['format'] ?? '';

        if (is_string($format) && $format !== '') {
            return $this->unduhan((new StatistikDisiplin())->unduhLaporanAnonim($this->akses(), $query, $format));
        }

        return $this->tanpaCache($this->respondSuccess((new StatistikDisiplin())->laporanAnonim($this->akses(), $query)));
    }

    public function laporanSemester(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new StatistikDisiplin())->laporanSemester($this->akses(), $this->query())));
    }

    public function unduhLaporanSemester(string $format): ResponseInterface
    {
        return $this->unduhan((new StatistikDisiplin())->unduhLaporanSemester($this->akses(), $this->query(), $format));
    }
}
