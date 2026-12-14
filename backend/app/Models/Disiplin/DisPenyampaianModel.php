<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Isian Tahap 6 Penyampaian (DBV-501 `dis_penyampaian`, PK `id_kasus`). MAKE-506 hanya membuat barisnya (fase `ba`) saat Tahap 5
 * selesai; isiannya milik MAKE-508.
 */
final class DisPenyampaianModel extends BaseAuditableModel
{
    protected $table            = 'dis_penyampaian';
    protected $primaryKey       = 'id_kasus';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = ['id_kasus', 'fase', 'updated_at'];
}
