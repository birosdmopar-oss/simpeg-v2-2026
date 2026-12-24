<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\AlurKasus;
use App\Libraries\Disiplin\KasusDisiplin;
use App\Libraries\Disiplin\KoreksiKasus;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `tugas`, `kasus*` (P/K = role 2 di filter route, peran petugas aktif dicek service; MAKE-504). Kontrak: README folder ini.
 */
final class KasusController extends DisiplinController
{
    public function tugas(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->kasus()->tugas($this->akses(), $this->query())));
    }

    public function index(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->kasus()->daftar($this->akses(), $this->query())));
    }

    public function create(): ResponseInterface
    {
        return $this->respondSuccess($this->kasus()->registrasi($this->akses(), $this->payload()), 201);
    }

    public function show(int|string $id): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->kasus()->detail($this->akses(), $this->idValid($id))));
    }

    public function pelapor(int|string $id): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->kasus()->pelapor($this->akses(), $this->idValid($id))));
    }

    public function riwayat(int|string $id): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess($this->kasus()->riwayat($this->akses(), $this->idValid($id))));
    }

    public function isian(int|string $id): ResponseInterface
    {
        return $this->respondSuccess((new AlurKasus())->isian($this->akses(), $this->idValid($id), $this->payload()));
    }

    public function selesaikan(int|string $id): ResponseInterface
    {
        return $this->respondSuccess((new AlurKasus())->selesaikan($this->akses(), $this->idValid($id), $this->payload()));
    }

    public function bukaKembali(int|string $id): ResponseInterface
    {
        return $this->respondSuccess((new AlurKasus())->bukaKembali($this->akses(), $this->idValid($id), $this->payload()));
    }

    public function koreksi(int|string $id): ResponseInterface
    {
        return $this->respondSuccess((new KoreksiKasus())->mulai($this->akses(), $this->idValid($id), $this->payload()));
    }

    public function batalKoreksi(int|string $id): ResponseInterface
    {
        return $this->respondSuccess((new KoreksiKasus())->batal($this->akses(), $this->idValid($id), $this->payload()));
    }

    public function dokumen(int|string $id): ResponseInterface
    {
        $in     = $this->request->getPost();
        $berkas = $this->request->getFile('berkas');
        $berkas = $berkas instanceof UploadedFile && $berkas->getError() !== UPLOAD_ERR_NO_FILE ? $berkas : null;

        return $this->respondSuccess($this->kasus()->unggahDokumen($this->akses(), $this->idValid($id), is_array($in) ? $in : [], $berkas), 201);
    }

    public function berkas(int|string $id, int|string $idDokumen): ResponseInterface
    {
        $hasil = $this->kasus()->unduhDokumen($this->akses(), $this->idValid($id), $this->idValid($idDokumen));
        $nama  = $hasil['nama'];

        return $this->response
            ->setStatusCode(200)
            ->setContentType($hasil['mime'])
            ->setHeader('Content-Disposition', 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $nama) . '"; filename*=UTF-8\'\'' . rawurlencode($nama))
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($hasil['isi']);
    }

    private function kasus(): KasusDisiplin
    {
        return new KasusDisiplin();
    }
}
