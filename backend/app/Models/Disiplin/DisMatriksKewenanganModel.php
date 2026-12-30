<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Matriks kewenangan penetap ↔ pemutus keberatan (DBV-501 `dis_matriks_kewenangan`, K-2). Tulis lewat model → `audit_logs` (AC-D02.9). Waktu UTC diisi service.
 */
final class DisMatriksKewenanganModel extends BaseAuditableModel
{
    protected $table         = 'dis_matriks_kewenangan';
    protected $primaryKey    = 'id_matriks';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = ['penetap', 'level', 'pemutus', 'penetapan', 'order', 'status', 'created_at', 'updated_at'];
}
