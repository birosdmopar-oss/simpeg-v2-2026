<?php

declare(strict_types=1);

namespace App\Controllers\Api\Notifikasi;

use App\Controllers\Api\ApiController;
use App\Libraries\Notifikasi\Pengajuan\PenyajiPengajuan;
use App\Libraries\Notifikasi\Pusat\AntreanApproval;
use App\Libraries\Notifikasi\Pusat\DetailApproval;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;
use Config\Kepegawaian;

/**
 * CR-241 (P-6) — Detail Review / detail History Approval role 1/3 (`GET notifikasi/approval/{jenis}/{id}`) dan unduh berkas
 * berlingkup proses (`…/berkas/{kunci}`, K-10). Kontrak: README modul ini.
 */
final class DetailApprovalController extends ApiController
{
    private ?DetailApproval $service = null;

    public function show(string $jenis, int|string $id): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->service()->detail(service('authContext'), $jenis, (int) $id)));
    }

    public function berkas(string $jenis, int|string $id, string $kunci): ResponseInterface
    {
        $hasil = $this->service()->berkas(service('authContext'), $jenis, (int) $id, $kunci);
        // R1 F-5: pola LampiranController — `filename` ASCII-aman + `filename*` UTF-8.
        $nama  = $hasil['nama'] !== '' ? $hasil['nama'] : 'berkas';
        $ascii = (string) preg_replace('/[^A-Za-z0-9._-]+/', '_', $nama);

        return $this->response
            ->setStatusCode(200)
            ->setContentType($hasil['mime'])
            ->setHeader('Content-Disposition', 'attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nama))
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($hasil['isi']);
    }

    private function service(): DetailApproval
    {
        if ($this->service === null) {
            $db       = Database::connect();
            $registry = service('riwayatRegistry');
            $scope    = service('pegawaiScope');

            $this->service = new DetailApproval(
                $db,
                $scope,
                new AntreanApproval($db, $registry, $scope),
                new PenyajiPengajuan($db, $registry, $scope, config(Kepegawaian::class)->statusDiprosesAktif),
            );
        }

        return $this->service;
    }
}
