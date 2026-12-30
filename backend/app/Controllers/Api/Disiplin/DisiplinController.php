<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Controllers\Api\ApiController;
use App\Exceptions\ValidationException;
use App\Libraries\Disiplin\AksesKasus;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\ResponseInterface;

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

    /**
     * Data teks form multipart (`getPost`).
     *
     * @return array<string, mixed>
     */
    protected function form(): array
    {
        $in = $this->request->getPost();

        return is_array($in) ? $in : [];
    }

    /** Berkas unggahan `$kolom`; tidak dikirim → null. */
    protected function berkasUnggah(string $kolom): ?UploadedFile
    {
        $berkas = $this->request->getFile($kolom);

        return $berkas instanceof UploadedFile && $berkas->getError() !== UPLOAD_ERR_NO_FILE ? $berkas : null;
    }

    /**
     * Respons unduhan berkas privat (BPD-6): `attachment`, `nosniff`, `private, no-store`.
     *
     * @param array{isi: string, nama: string, mime: string} $hasil
     */
    protected function unduhan(array $hasil): ResponseInterface
    {
        $nama = $hasil['nama'];

        return $this->response
            ->setStatusCode(200)
            ->setContentType($hasil['mime'])
            ->setHeader('Content-Disposition', 'attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]+/', '_', $nama) . '"; filename*=UTF-8\'\'' . rawurlencode($nama))
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->removeHeader('Cache-Control')
            ->setHeader('Cache-Control', 'private, no-store')
            ->setBody($hasil['isi']);
    }
}
