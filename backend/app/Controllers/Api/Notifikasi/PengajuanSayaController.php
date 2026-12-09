<?php

declare(strict_types=1);

namespace App\Controllers\Api\Notifikasi;

use App\Controllers\Api\ApiController;
use App\Libraries\Notifikasi\Pengajuan\PengajuanSayaService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * CR-242 — History Pengajuan pegawai (tab di halaman Notifikasi, role 2/6/7) dan Detail Pengajuan. Kontrak: README modul
 * ini. Panel lonceng memanggil daftar `per_page=5` saat dibuka (K-5 c); `notifikasi/ringkasan` tidak berubah.
 */
final class PengajuanSayaController extends ApiController
{
    private ?PengajuanSayaService $service = null;

    public function index(): ResponseInterface
    {
        $query = $this->request->getGet();

        return $this->tanpaCache($this->respondSuccess($this->service()->daftar(service('authContext'), is_array($query) ? $query : [])));
    }

    public function show(string $jenis, int|string $id): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->service()->detail(service('authContext'), $jenis, (int) $id)));
    }

    private function service(): PengajuanSayaService
    {
        return $this->service ??= new PengajuanSayaService();
    }
}
