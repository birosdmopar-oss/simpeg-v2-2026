<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Isian Tahap 4 Analisis Kepegawaian dan Hukum (DBV-501 + DBV-503 `dis_analisis`, PK `id_kasus`; MAKE-506). Tulis lewat model →
 * `audit_logs`.
 */
final class DisAnalisisModel extends BaseAuditableModel
{
    protected $table            = 'dis_analisis';
    protected $primaryKey       = 'id_kasus';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = ['id_kasus', 'usulan_tingkat', 'id_matriks', 'catatan_kepegawaian', 'catatan_hukum', 'updated_at'];
}
