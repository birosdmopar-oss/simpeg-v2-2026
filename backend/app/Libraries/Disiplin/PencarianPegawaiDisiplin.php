<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;

/**
 * `GET disiplin/pegawai?q=&untuk=` (K-35, CR-260): pencarian pegawai untuk isian terlapor dan pelapor pegawai di Tahap 1
 * (prototipe `ac()`). Hanya PIC aktif [I]; kata kunci 3–50 karakter (nama atau NIP); maksimal 6 hasil; kolom hanya NIP, nama
 * bergelar, jabatan, unit + penanda `aktif` (tanpa data pribadi lain). `untuk=terlapor` membatasi ke PNS (termasuk CPNS)/PPPK
 * (CR-261) berstatus 1 atau 2 (pegawai tidak aktif ikut tampil dengan `aktif: false`, K-58 butir K/CR-412); tanpa `untuk`
 * (pelapor) hanya pegawai aktif, jenis tidak disaring.
 *
 * `GET disiplin/pegawai/{nip}` (K-41, CR-262): kartu terlapor sebelum kasus dibuat = snapshot registrasi yang akan disalin
 * (`RegistrasiKasus::snapshot()`): nama, jabatan, unit, satker, pangkat/golongan, atasan langsung, jenis ASN, penempatan, `aktif`.
 * Hanya pegawai PNS (termasuk CPNS)/PPPK berstatus 1/2; selain itu 404. Daftar pencarian tetap 4 kolom + penanda (K-35).
 */
final class PencarianPegawaiDisiplin extends LayananDisiplin
{
    /** `id_jenis_pegawai` yang boleh menjadi terlapor, sama dengan `RegistrasiKasus`: 1 = PNS termasuk CPNS (CPNS tidak punya jenis sendiri; dibedakan lewat pangkat), 6 = PPPK. */
    private const JENIS_TERLAPOR = [1, 6];

    /**
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array{nip: string, nama: string, jabatan: string|null, unit: string|null, aktif: bool}>}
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
            ->select('p.nip, p.glr_awal, p.nama, p.glr_akhir, p.status, pmj.jabatan, pmj.unit')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = p.nip', 'left')
            ->groupStart()->like('p.nama', $like, 'both', null, true)->orLike('p.nip', $like, 'both', null, true)->groupEnd();

        if ($untuk === 'terlapor') {
            // CR-412 (K-58 butir K): pegawai tidak aktif (status 2) tetap dapat dipilih sebagai terlapor; yang dihapus (10) tidak.
            $builder->whereIn('p.id_jenis_pegawai', self::JENIS_TERLAPOR)->whereIn('p.status', RegistrasiKasus::STATUS_TERLAPOR);
        } else {
            $builder->where('p.status', 1);
        }

        $rows = $builder->orderBy('p.nama', 'ASC')->orderBy('p.nip', 'ASC')->limit($this->config->pegawaiMaks)->get()->getResultArray();

        return ['items' => array_map(static fn (array $r): array => [
            'nip'     => (string) $r['nip'],
            'nama'    => StrukturService::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
            'jabatan' => self::kosongNull($r['jabatan']),
            'unit'    => self::kosongNull($r['unit']),
            'aktif'   => (int) $r['status'] === 1,
        ], $rows)];
    }

    /**
     * Kartu terlapor (K-41): bentuk sama dengan `kasus.terlapor` pada detail kasus, ditambah `status_kepegawaian` (CR-263):
     * `CPNS` bila PNS dan pangkat KP Disetujui terakhir (`pegawai_kp.id_pangkat`) ber-`pangkat.cpns` = 1, `PNS` untuk PNS lain,
     * `PPPK` untuk PPPK.
     *
     * `aktif` (CR-412): false bila `pegawai.status` = 2 (FE menampilkan peringatan `RegistrasiKasus::PESAN_TERLAPOR_TIDAK_AKTIF`).
     *
     * @return array{nip: string, nama: mixed, jabatan: mixed, unit: mixed, satker: mixed, pangkat_gol: mixed, nama_atasan: mixed, jenis_asn: mixed, penempatan: mixed, status_kepegawaian: string, aktif: bool}
     */
    public function kartu(AksesKasus $akses, string $nip): array
    {
        $akses->wajibPetugas('pic');

        $aktif    = false;
        $snapshot = preg_match('/^\d{9,30}\z/', $nip) === 1 ? (new RegistrasiKasus($this->db, $this->config))->snapshot($nip, $aktif) : null;

        if ($snapshot === null) {
            throw new NotFoundException('Pegawai PNS/PPPK tidak ditemukan.');
        }

        return [
            'nip'                => $nip,
            'nama'               => $snapshot['terlapor_nama'],
            'jabatan'            => $snapshot['terlapor_jabatan'],
            'unit'               => $snapshot['terlapor_unit'],
            'satker'             => $snapshot['terlapor_satker'],
            'pangkat_gol'        => $snapshot['terlapor_pangkat_gol'],
            'nama_atasan'        => $snapshot['terlapor_nama_atasan'],
            'jenis_asn'          => $snapshot['jenis_asn'],
            'penempatan'         => $snapshot['penempatan'],
            'status_kepegawaian' => $this->statusKepegawaian($nip, (string) $snapshot['jenis_asn']),
            'aktif'              => $aktif,
        ];
    }

    /** CR-263: CPNS dikenali dari master `pangkat.cpns` = 1 (bukan dari teks pangkat). */
    private function statusKepegawaian(string $nip, string $jenisAsn): string
    {
        if ($jenisAsn !== 'PNS') {
            return $jenisAsn;
        }

        $cpns = $this->db->table('pegawai_kp kp')->select('pg.cpns')
            ->join('pangkat pg', 'pg.id_pangkat = kp.id_pangkat', 'inner')
            ->where('kp.nip', $nip)->get()->getRowArray();

        return is_array($cpns) && (int) $cpns['cpns'] === 1 ? 'CPNS' : 'PNS';
    }

    private static function kosongNull(mixed $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
