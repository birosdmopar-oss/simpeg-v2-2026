<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\PencarianPegawaiDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * `GET pegawai?q=&untuk=` (K-35, CR-260): pencarian pegawai untuk terlapor/pelapor Tahap 1. Role 2 di filter route; PIC aktif
 * dicek service. `GET pegawai/{nip}` (K-41, CR-262): kartu terlapor (snapshot registrasi). Kontrak: README folder ini.
 * NIP dari route selalu string (castNumericParams mati: NIP 18 digit tidak boleh menjadi int).
 */
final class PegawaiController extends DisiplinController
{
    protected bool $castNumericParams = false;

    public function index(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new PencarianPegawaiDisiplin())->cari($this->akses(), $this->query())));
    }

    public function show(string $nip): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new PencarianPegawaiDisiplin())->kartu($this->akses(), $nip)));
    }
}
