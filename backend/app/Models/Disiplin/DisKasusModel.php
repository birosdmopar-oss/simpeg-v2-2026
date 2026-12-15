<?php

declare(strict_types=1);

namespace App\Models\Disiplin;

use App\Models\BaseAuditableModel;

/**
 * Kasus disiplin (DBV-501 `dis_kasus`, MAKE-504). Tulis lewat model → `audit_logs`; identitas pelapor manual disamarkan di audit
 * (K-10). Waktu UTC diisi service.
 */
final class DisKasusModel extends BaseAuditableModel
{
    protected $table         = 'dis_kasus';
    protected $primaryKey    = 'id_kasus';
    protected $returnType    = 'array';
    protected $useTimestamps = false;
    protected $allowedFields = [
        'nomor', 'tahun', 'urut', 'jalur', 'tahap', 'keadaan', 'mode', 'tahap_mulai', 'batas_tahap', 'nip_terlapor', 'terlapor_nama',
        'terlapor_jabatan', 'terlapor_unit', 'terlapor_satker', 'terlapor_pangkat_gol', 'terlapor_nama_atasan', 'id_unit', 'id_satker',
        'jenis_asn', 'penempatan', 'sumber', 'nomor_sumber', 'tgl_diterima', 'asal_bukti', 'pelapor_jenis', 'nip_pelapor', 'pelapor_nama',
        'pelapor_kontak', 'uraian', 'id_kasus_induk', 'itikad_buruk', 'itikad_buruk_catatan', 'nomor_arsip', 'dibatalkan', 'dibuat_oleh',
        'created_at', 'updated_at',
    ];

    protected array $auditMaskedFields = ['pelapor_nama', 'pelapor_kontak'];
}
