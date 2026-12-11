<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Isian Tahap 3 Pemeriksaan (DBV-501 `dis_pemeriksaan`, PK `id_kasus`). MAKE-504 hanya membuat barisnya saat Tahap 3 dimulai;
 * isiannya milik MAKE-506.
 */
final class DisPemeriksaanModel extends BaseAuditableModel
{
    protected $table            = 'dis_pemeriksaan';
    protected $primaryKey       = 'id_kasus';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = ['id_kasus', 'updated_at'];
}
