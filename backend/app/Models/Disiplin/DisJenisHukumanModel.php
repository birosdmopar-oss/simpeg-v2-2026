<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Jenis hukuman modul Disiplin (DBV-501 `dis_jenis_hukuman`, FD-16). Tulis lewat model → `audit_logs` (AC-D02.9). Waktu UTC diisi service.
 */
final class DisJenisHukumanModel extends BaseAuditableModel
{
    protected $table         = 'dis_jenis_hukuman';
    protected $primaryKey    = 'id_jenis_hukuman';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['id_jenis_hukdis', 'untuk', 'tingkat', 'kelompok', 'nama', 'dasar', 'masa_bulan', 'persen_tunkin', 'upaya', 'blokir_kgb_pangkat', 'blokir_promosi', 'berdampak_keuangan', 'keterangan_keuangan', 'pemberhentian', 'order', 'status', 'created_at', 'updated_at'];
}
