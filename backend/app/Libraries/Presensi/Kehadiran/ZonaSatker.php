<?php

declare(strict_types=1);

namespace App\Libraries\Presensi\Kehadiran;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Waktu lokal presensi per pegawai (PRD 5A §7.5.2, F5-11, PO-1..PO-3 [K]): satker = `pegawai_mutasi_jabatan.id_satker`
 * jabatan saat ini → `satker.zonasi` (menit) dibaca langsung tanpa filter status satker (G-02 catatan). Tanpa jabatan/satker
 * → zonasi 0 [K] (Q5A-24). Waktu lokal = waktu Asia/Jakarta + zonasi menit bila > 0 [K PO-2]; disimpan apa adanya (bukan
 * UTC). Waktu dari klien tidak pernah dipakai — "sekarang" disuntik pemanggil (service memakai jam server).
 */
final class ZonaSatker
{
    public const ZONA = 'Asia/Jakarta';

    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * Zonasi (menit) satker jabatan saat ini pegawai; 0 bila tidak ada jabatan/satker.
     */
    public function zonasi(string $nip): int
    {
        $row = $this->db->table('pegawai_mutasi_jabatan pmj')
            ->select('s.zonasi')
            ->join('satker s', 's.id_satker = pmj.id_satker')
            ->where('pmj.nip', $nip)
            ->get(1)->getRowArray();

        $zonasi = (int) ($row['zonasi'] ?? 0);

        return $zonasi > 0 ? $zonasi : 0;
    }

    /**
     * CR-321: satu kueri per request untuk ZonaSatker + {@see ResolverLokasiPresensi} — `pegawai` (tanpa saring status) ⟕
     * `pegawai_mutasi_jabatan` (PK `nip`, FK ke `pegawai`) ⟕ `satker`. Hasil identik dengan dua kueri lama: zonasi dari
     * jabatan saat ini (satker tak ada → 0), data pegawai resolver hanya bila `status = 1`.
     *
     * @return array{zonasi: int, pegawai: array<string, mixed>|null}
     */
    public function konteks(string $nip): array
    {
        $row = $this->db->table('pegawai p')
            ->select('p.nip, p.status, p.id_jenis_pegawai, pmj.id_unit, pmj.id_satker, s.zonasi')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            ->join('satker s', 's.id_satker = pmj.id_satker', 'left')
            ->where('p.nip', $nip)
            ->get(1)->getRowArray();

        $zonasi  = (int) ($row['zonasi'] ?? 0);
        $pegawai = $row !== null && (int) $row['status'] === 1
            ? ['nip' => $row['nip'], 'id_jenis_pegawai' => $row['id_jenis_pegawai'], 'id_unit' => $row['id_unit'], 'id_satker' => $row['id_satker']]
            : null;

        return ['zonasi' => $zonasi > 0 ? $zonasi : 0, 'pegawai' => $pegawai];
    }

    /**
     * Waktu lokal satker dari instan `$sekarang` (zona apa pun).
     */
    public static function waktuLokal(DateTimeInterface $sekarang, int $zonasi): DateTimeImmutable
    {
        $wib = DateTimeImmutable::createFromInterface($sekarang)->setTimezone(new DateTimeZone(self::ZONA));

        return $zonasi > 0 ? $wib->modify("+{$zonasi} minutes") : $wib;
    }
}
