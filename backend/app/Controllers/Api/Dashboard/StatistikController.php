<?php

declare(strict_types=1);

namespace App\Controllers\Api\Dashboard;

use App\Controllers\Api\ApiController;
use App\Libraries\Dashboard\Statistik\StatistikService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * F-03 Widget Statistik Kepegawaian (MAKE-036) — padanan legacy `hr/chart/*` (`ChartController` di spek).
 * Kontrak endpoint: README modul ini. Role 1, 3, 4, 5, 8 lewat filter route; lingkup & scope di service.
 */
final class StatistikController extends ApiController
{
    private ?StatistikService $service = null;

    public function lingkup(): ResponseInterface
    {
        return $this->respondSuccess($this->service()->lingkupTersedia(service('authContext')));
    }

    /**
     * Kop halaman cetak Laporan (CR-238), lingkup dari query.
     */
    public function kop(): ResponseInterface
    {
        return $this->respondSuccess($this->service()->kop(service('authContext'), $this->query()));
    }

    public function statistik(string $jenis): ResponseInterface
    {
        return $this->respondSuccess($this->service()->statistik(service('authContext'), $jenis, $this->query()));
    }

    public function xlsx(string $jenis): ResponseInterface
    {
        return $this->unduh($this->service()->xlsx(service('authContext'), $jenis, $this->query()));
    }

    /**
     * PDF satu statistik (CR-224): hanya 8 jenis legacy ber-PDF; lainnya 404.
     */
    public function pdf(string $jenis): ResponseInterface
    {
        return $this->unduh($this->service()->pdf(service('authContext'), $jenis, $this->query()));
    }

    /**
     * Unduh semua statistik dalam satu XLSX 11 sheet (CR-224).
     */
    public function semua(): ResponseInterface
    {
        return $this->unduh($this->service()->semua(service('authContext'), $this->query()));
    }

    /**
     * @param array{isi: string, nama: string, mime: string} $berkas
     */
    private function unduh(array $berkas): ResponseInterface
    {
        return $this->response
            ->setStatusCode(200)
            ->setHeader('Content-Type', $berkas['mime'])
            ->setHeader('Content-Disposition', 'attachment; filename="' . $berkas['nama'] . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($berkas['isi']);
    }

    /**
     * @return array<string, mixed>
     */
    private function query(): array
    {
        $query = $this->request->getGet();

        return is_array($query) ? $query : [];
    }

    private function service(): StatistikService
    {
        return $this->service ??= new StatistikService();
    }
}
