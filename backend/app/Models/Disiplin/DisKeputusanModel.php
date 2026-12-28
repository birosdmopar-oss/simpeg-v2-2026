<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Isian Tahap 5 Keputusan + snapshot jenis hukuman FD-17 (DBV-501 `dis_keputusan`, PK `id_kasus`; MAKE-506; penandatangan DBV-504). Tulis lewat model →
 * `audit_logs`.
 */
final class DisKeputusanModel extends BaseAuditableModel
{
    protected $table            = 'dis_keputusan';
    protected $primaryKey       = 'id_kasus';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = [
        'id_kasus', 'nomor', 'tanggal', 'hasil', 'pejabat_penetap', 'level_penetap', 'pemutus_keberatan', 'penandatangan', 'penandatangan_sebagai',
        'id_jenis_hukuman', 'hk_nama', 'hk_dasar', 'hk_untuk', 'hk_tingkat', 'hk_upaya', 'hk_masa_bulan', 'hk_persen_tunkin',
        'hk_blokir_kgb_pangkat', 'hk_blokir_promosi', 'hk_berdampak_keuangan', 'hk_pemberhentian', 'pelanggaran', 'dampak_keuangan',
        'diputus_at', 'updated_at',
    ];
}
