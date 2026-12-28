<?php

declare(strict_types=1);

namespace App\Controllers\Api\Disiplin;

use App\Libraries\Disiplin\KeputusanSaya;
use App\Libraries\Disiplin\KoreksiDataDisiplin;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Menu pegawai (role 2/6/7 di filter route; NIP pegawai dicek service, MAKE-516): `saya/keputusan*`, `saya/beranda`,
 * `saya/koreksi-data`. Kontrak: README folder ini (bagian MAKE-516).
 */
final class KeputusanSayaController extends DisiplinController
{
    public function index(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new KeputusanSaya())->daftar($this->akses(), $this->query())));
    }

    public function show(int|string $id): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new KeputusanSaya())->satu($this->akses(), $this->idValid($id))));
    }

    public function dilihat(int|string $id): ResponseInterface
    {
        return $this->respondSuccess((new KeputusanSaya())->dilihat($this->akses(), $this->idValid($id)));
    }

    public function berkas(int|string $id, int|string $idDokumen): ResponseInterface
    {
        return $this->unduhan((new KeputusanSaya())->unduh($this->akses(), $this->idValid($id), $this->idValid($idDokumen)));
    }

    public function upaya(int|string $id): ResponseInterface
    {
        $hasil = (new KeputusanSaya())->ajukanUpaya($this->akses(), $this->idValid($id), $this->form(), $this->berkasUnggah('salinan_surat'), $this->berkasUnggah('tanda_terima'));

        return $this->respondSuccess($hasil, 201);
    }

    public function beranda(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new KeputusanSaya())->beranda($this->akses())));
    }

    public function koreksiData(): ResponseInterface
    {
        return $this->tanpaCache($this->respondSuccess((new KoreksiDataDisiplin())->sayaDaftar($this->akses(), $this->query())));
    }

    public function ajukanKoreksiData(): ResponseInterface
    {
        return $this->respondSuccess((new KoreksiDataDisiplin())->ajukan($this->akses(), $this->form(), $this->berkasUnggah('bukti')), 201);
    }
}
