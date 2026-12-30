<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Parameter tenggat modul Disiplin (DBV-501 `dis_parameter`, FD-18). Hanya `nilai` yang diubah aplikasi; perubahan diaudit (AC-D02.9). Waktu UTC diisi service.
 */
final class DisParameterModel extends BaseAuditableModel
{
    protected $table            = 'dis_parameter';
    protected $primaryKey       = 'kode';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = false;
    protected $allowedFields    = ['nilai', 'updated_at'];
}
