<?php

declare(strict_types=1);

namespace App\Models\Kepegawaian;

use App\Models\BaseAuditableModel;

/**
 * Tabel `pegawai` (B-01 DBV-012, PK `nip`) untuk tulis biodata B-03/B-04/B-05 WS-2 (MAKE-010) dengan audit otomatis
 * create/update/delete. `updated_at` diisi service dalam UTC; `created_at` default DB. Koreksi NIP (B-06) tidak lewat
 * model ini (NipCascadeService: salin + arahkan ulang + hapus dalam satu transaksi, audit manual).
 * Hook opt-in Model Events (F0-14, Fase 7 MAKE-036 PRD F7-12b): tulis lewat model ini membuang cache dashboard sesudah commit.
 * CR-326: insert/delete → keempat domain (`invalidasiStatistik`); update → hanya domain yang membaca kolom yang berubah
 * (`invalidasiPerKolom`, peta `InvalidasiCacheDomain::KOLOM_PEGAWAI`). Handler audit BaseAuditableModel ditambahkan konstruktor induk.
 */
class PegawaiModel extends BaseAuditableModel
{
    use PelakuAuditTrait;

    /**
     * CR-243 (putusan Horii 10-12): identitas pribadi tidak disimpan mentah di `audit_logs` untuk penulisan baru. Baris
     * audit lama tidak diubah (K-10). Nama kolom yang berubah tercatat di `_dimasker_berubah`.
     *
     * @var list<string>
     */
    protected array $auditMaskedFields = ['nik', 'npwp', 'bpjs_kes', 'bpjs_ket', 'no_taspen'];

    protected $table            = 'pegawai';
    protected $primaryKey       = 'nip';
    protected $useAutoIncrement = false;
    protected $returnType       = 'array';
    protected $useTimestamps    = false;
    protected $allowedFields    = [
        'nip', 'id_provinsi_lahir', 'id_kabupaten_kota_lahir', 'id_agama', 'id_jenis_pegawai', 'id_jenis_status', 'nip_lama',
        'nama', 'glr_awal', 'glr_akhir', 'tgl_lahir', 'provinsi_lahir', 'provinsi_lahir_lain', 'kabupaten_kota_lahir',
        'kabupaten_kota_lahir_lain', 'agama', 'jenis_kelamin', 'npwp', 'nik', 'bpjs_kes', 'bpjs_ket', 'no_taspen', 'no_hp',
        'jenis_kerabat', 'no_telp_kerabat', 'status_pernikahan', 'jenis_pegawai', 'jenis_status', 'tmt_status', 'foto',
        'keterangan', 'status', 'flag_update', 'id_pns_siasn', 'siasn_flag', 'siasn_lu', 'created_at', 'updated_at',
        'updated_by', 'deleted_at',
    ];

    protected $afterInsert = ['invalidasiStatistik'];

    protected $afterUpdate = ['invalidasiPerKolom'];

    protected $afterDelete = ['invalidasiStatistik'];

    /**
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    public function invalidasiStatistik(array $eventData): array
    {
        // CR-326: insert/delete → keempat domain (cache dibuang sesudah commit).
        \App\Libraries\Dashboard\InvalidasiCacheDomain::tandai($this->db, ...\App\Libraries\Dashboard\InvalidasiCacheDomain::SEMUA);
        \App\Libraries\Integrasi\CacheIntegrasi::dariKolomPegawai($this->db, null); // CR-327

        return $eventData;
    }

    /**
     * CR-326: update → hanya domain yang membaca kolom yang berubah; data kosong/tak terbaca (builder `set()`) → keempat domain.
     *
     * @param array<string, mixed> $eventData
     *
     * @return array<string, mixed>
     */
    public function invalidasiPerKolom(array $eventData): array
    {
        $data  = $eventData['data'] ?? null;
        $kolom = is_array($data) && $data !== [] ? array_map('strval', array_keys($data)) : null;
        \App\Libraries\Dashboard\InvalidasiCacheDomain::tandai($this->db, ...\App\Libraries\Dashboard\InvalidasiCacheDomain::untukKolomPegawai($kolom));
        \App\Libraries\Integrasi\CacheIntegrasi::dariKolomPegawai($this->db, $kolom); // CR-327

        return $eventData;
    }
}
