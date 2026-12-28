<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Catatan hasil Validasi Promosi/Mutasi (DBV-501 `dis_validasi`; MAKE-510, SK E.2). Tulis lewat model → `audit_logs`.
 */
final class DisValidasiModel extends BaseAuditableModel
{
    protected $table            = 'dis_validasi';
    protected $primaryKey       = 'id_validasi';
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $useAutoIncrement = true;
    protected $allowedFields    = ['nip', 'jenis_usulan', 'hasil', 'alasan', 'dicatat_oleh', 'created_at'];
}
