<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ValidationException;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;

/**
 * `GET disiplin/pegawai?q=&untuk=` (K-35, CR-260): pencarian pegawai aktif untuk isian terlapor dan pelapor pegawai di Tahap 1
 * (prototipe `ac()`). Hanya PIC aktif [I]; kata kunci 3–50 karakter (nama atau NIP); maksimal 6 hasil; kolom hanya NIP, nama
 * bergelar, jabatan, unit (tanpa data pribadi lain). `untuk=terlapor` membatasi ke PNS (termasuk CPNS)/PPPK (CR-261); tanpa `untuk` (pelapor) tidak disaring.
 */
final class PencarianPegawaiDisiplin extends LayananDisiplin
{
    /** `id_jenis_pegawai` yang boleh menjadi terlapor (PNS termasuk CPNS, PPPK), sama dengan `RegistrasiKasus`. */
    /** `id_jenis_pegawai` 1 = PNS termasuk CPNS (CPNS tidak punya jenis sendiri; dibedakan lewat pangkat), 6 = PPPK. */
    private const JENIS_TERLAPOR = [1, 6];

    /**
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array{nip: string, nama: string, jabatan: string|null, unit: string|null}>}
     */
    public function cari(AksesKasus $akses, array $query): array
    {
        $akses->wajibPetugas('pic');

        $p     = ListQuery::from($query, ['q', 'untuk']);
        $cari  = trim($p->string('q'));
        $untuk = $p->string('untuk');

        if (mb_strlen($cari) < $this->config->pegawaiCariMin) {
            throw ValidationException::forField('q', "Kata kunci minimal {$this->config->pegawaiCariMin} karakter.");
        }

        if (mb_strlen($cari) > $this->config->pegawaiCariMaks) {
            throw ValidationException::forField('q', "Kata kunci maksimal {$this->config->pegawaiCariMaks} karakter.");
        }

        // CR-261: hanya terlapor yang disaring; pencarian pelapor pegawai dikirim tanpa `untuk`.
        if (! in_array($untuk, ['', 'terlapor'], true)) {
            throw ValidationException::forField('untuk', 'Nilai untuk tidak valid.');
        }

        $like    = ListQuery::likeLiteral($this->db, $cari);
        $builder = $this->db->table('pegawai p')
            ->select('p.nip, p.glr_awal, p.nama, p.glr_akhir, pmj.jabatan, pmj.unit')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            ->where('p.status', 1)
            ->groupStart()->like('p.nama', $like, 'both', null, true)->orLike('p.nip', $like, 'both', null, true)->groupEnd();

        if ($untuk === 'terlapor') {
            $builder->whereIn('p.id_jenis_pegawai', self::JENIS_TERLAPOR);
        }

        $rows = $builder->orderBy('p.nama', 'ASC')->orderBy('p.nip', 'ASC')->limit($this->config->pegawaiMaks)->get()->getResultArray();

        return ['items' => array_map(static fn (array $r): array => [
            'nip'     => (string) $r['nip'],
            'nama'    => StrukturService::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
            'jabatan' => self::kosongNull($r['jabatan']),
            'unit'    => self::kosongNull($r['unit']),
        ], $rows)];
    }

    private static function kosongNull(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
