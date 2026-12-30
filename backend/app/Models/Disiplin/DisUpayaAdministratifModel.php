<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Keberatan/banding administratif Tahap 6 fase `masa`, 1:1 per kasus (DBV-501 `dis_upaya_administratif`; MAKE-508). Tulis lewat model → `audit_logs`.
 */
final class DisUpayaAdministratifModel extends BaseAuditableModel
{
    protected $table            = 'dis_upaya_administratif';
    protected $primaryKey       = 'id_kasus';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = [
        'id_kasus', 'jenis', 'tgl_pengajuan', 'alasan', 'dicatat_peran', 'dicatat_oleh', 'pemutus', 'putusan', 'nomor_putusan',
        'tgl_putusan', 'tgl_berlaku', 'id_jenis_hukuman_semula', 'hk_semula_nama', 'hk_semula_dasar', 'hk_semula_untuk',
        'hk_semula_tingkat', 'hk_semula_upaya', 'hk_semula_masa_bulan', 'hk_semula_persen_tunkin', 'hk_semula_blokir_kgb_pangkat',
        'hk_semula_blokir_promosi', 'hk_semula_berdampak_keuangan', 'hk_semula_pemberhentian', 'dampak_keuangan_semula',
        'created_at', 'updated_at',
    ];
}
