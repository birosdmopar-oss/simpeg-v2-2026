<?php

declare(strict_types=1);

namespace App\Libraries\Layanan\Tb;

use App\Libraries\Auth\AuthContext;
use App\Libraries\Layanan\PenandaTanganKabiro;
use App\Libraries\Layanan\PetugasLayananService;
use App\Libraries\Layanan\Studi\AturanStudi;
use App\Libraries\Layanan\StudiApprovalService;
use App\Models\Layanan\LayananModel;
use App\Models\Layanan\RiwayatTbModel;

/**
 * Proses PIC TB (PRD Fase 4 §6.7.3): PIC TB aktif (`petugas_layanan` jenis 3), status 0 → 1/2. Setujui: `no_sk`, `tgl_sk`,
 * `ds_tb`, `no_ds_tb` wajib, `tgl_ds_tb`/`perihal_ds_tb` opsional, `file_surat_tb` opsional di server (PDF 5 MB, wajib
 * di FE [K]) → `document_attachment` kode 47; efek final `id_jenis_status` (EfekTbTrait).
 * [V2] CR-397 (P-R): setujui ditolak 422 `penanda_tangan` selama Kepala Biro belum diatur, sama dengan IB.
 */
class TbApprovalService extends StudiApprovalService
{
    use EfekTbTrait {
        efekFinalSetuju as private terapkanEfekTb;
    }

    protected function jenis(): string
    {
        return AturanStudi::JENIS_TB;
    }

    protected function rolePengaju(): array
    {
        return TbService::ROLE_PENGAJU;
    }

    protected function model(): LayananModel
    {
        return new RiwayatTbModel($this->koneksi());
    }

    protected function idJenisLayanan(): int
    {
        return PetugasLayananService::JENIS_TB;
    }

    protected function kolomSkOpsional(): array
    {
        return ['tgl_ds_tb', 'perihal_ds_tb'];
    }

    protected function efekFinalSetuju(AuthContext $auth, array $row): void
    {
        (new PenandaTanganKabiro($this->koneksi()))->wajibKabiro();
        $this->terapkanEfekTb($auth, $row);
    }
}
