<?php

declare(strict_types=1);

namespace App\Controllers\Api\Konten;

use App\Controllers\Api\ApiController;
use App\Exceptions\ValidationException;
use App\Libraries\Dashboard\Konten\Berita\BeritaService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * F-07 Berita (MAKE-081; PRD Fase 7 v2.0 §5.5). Padanan legacy `hr/news/*`. Baca = semua role login; kelola = role 1, 3;
 * persetujuan = role 1. Aturan visibilitas, kepemilikan role 3, dan validasi di {@see BeritaService}. Route di
 * `Config\RoutesKonten`.
 */
final class BeritaController extends ApiController
{
    /** Portal (bawaan) atau daftar kelola bila `?kelola=1` (role 1, 3). */
    public function index(): ResponseInterface
    {
        $q    = $this->query();
        $auth = service('authContext');
        $data = ($q['kelola'] ?? '') === '1' ? $this->service()->kelola($auth, $q) : $this->service()->portal($auth, $q);

        return $this->tanpaCache($this->respondSuccess($data));
    }

    public function show(int|string $id): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->service()->detail(service('authContext'), $this->idValid($id))));
    }

    public function create(): ResponseInterface
    {
        return $this->respondSuccess($this->service()->buat(service('authContext'), $this->payload(), $this->request->getFile('lampiran'), $this->request->getFile('gambar')), 201);
    }

    public function update(int|string $id): ResponseInterface
    {
        return $this->respondSuccess($this->service()->ubah(service('authContext'), $this->idValid($id), $this->payload(), $this->request->getFile('lampiran'), $this->request->getFile('gambar')));
    }

    /** Lampiran berita (satu berkas) terautentikasi: aturan visibilitas sama dengan detail; tanpa cache. */
    public function lampiran(int|string $id): ResponseInterface
    {
        return $this->berkas($this->service()->bacaLampiran(service('authContext'), $this->idValid($id)));
    }

    /** Gambar berita terautentikasi (CR-392): aturan visibilitas sama dengan detail; tanpa cache. */
    public function gambar(int|string $id): ResponseInterface
    {
        return $this->berkas($this->service()->bacaGambar(service('authContext'), $this->idValid($id)));
    }

    /**
     * @param array{isi: string, mime: string, nama: string} $hasil
     */
    private function berkas(array $hasil): ResponseInterface
    {
        return $this->response
            ->setStatusCode(200)
            ->setContentType($hasil['mime'], '')
            ->setHeader('Content-Disposition', 'inline; filename="' . $hasil['nama'] . '"')
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($hasil['isi']);
    }

    public function delete(int|string $id): ResponseInterface
    {
        $this->service()->hapus(service('authContext'), $this->idValid($id));

        return $this->respondSuccess(null);
    }

    public function proses(int|string $id): ResponseInterface
    {
        return $this->respondSuccess($this->service()->proses(service('authContext'), $this->idValid($id), $this->payload()));
    }

    /** Pembaca membuka portal → penanda berita miliknya dihapus (Q7-09). */
    public function dibuka(): ResponseInterface
    {
        $this->service()->dibuka(service('authContext'));

        return $this->respondSuccess(null);
    }

    private function service(): BeritaService
    {
        return new BeritaService();
    }

    private function idValid(int|string $id): int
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
    private function query(): array
    {
        $q = $this->request->getGet();

        return is_array($q) ? $q : [];
    }
}
