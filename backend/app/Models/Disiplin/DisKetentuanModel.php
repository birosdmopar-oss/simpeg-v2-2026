<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Ketentuan yang dilanggar, terstruktur (DBV-501 `dis_ketentuan`, `angka` DBV-504; Tahap 3, MAKE-506). Diganti utuh per kasus; tulis lewat model →
 * `audit_logs`.
 */
final class DisKetentuanModel extends BaseAuditableModel
{
    protected $table            = 'dis_ketentuan';
    protected $primaryKey       = 'id_ketentuan';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = true;
    protected $allowedFields    = ['id_kasus', 'peraturan', 'pasal', 'ayat', 'huruf', 'angka', 'urutan'];
}
