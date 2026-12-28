<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ApiException;
use App\Libraries\ListQuery;
use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Jejak Audit modul Disiplin (FD-33, AC-D09.6, MAKE-510; [P `vAudit()`]): baca `audit_logs` entitas berawalan `dis_`, hanya Super Admin.
 * Isi before/after diringkas: kunci path/berkas penyimpanan dibuang, identitas pelapor disamarkan, teks panjang dipotong. Kontrak:
 * README bagian MAKE-510.
 */
final class JejakAuditDisiplin extends LayananDisiplin
{
    /** Entitas audit modul (tabel beraudit + catatan khusus) → label untuk saringan `jenis`. */
    public const ENTITAS = [
        'dis_kasus'               => 'Kasus',
        'dis_kasus_pelapor'       => 'Pembukaan identitas pelapor',
        'dis_verifikasi'          => 'Isian Tahap 2 Verifikasi',
        'dis_pemeriksaan'         => 'Isian Tahap 3 Pemeriksaan',
        'dis_ketentuan'           => 'Ketentuan yang dilanggar',
        'dis_analisis'            => 'Isian Tahap 4 Analisis',
        'dis_keputusan'           => 'Isian Tahap 5 Keputusan',
        'dis_penyampaian'         => 'Isian Tahap 6 Penyampaian',
        'dis_upaya_administratif' => 'Upaya administratif',
        'dis_eksekusi'            => 'Isian Tahap 7–8 Eksekusi',
        'dis_blokir'              => 'Pemblokiran',
        'dis_penutupan'           => 'Isian Tahap 9 Penutupan',
        'dis_tahap_log'           => 'Penyelesaian tahap',
        'dis_tgl_efektif'         => 'Penetapan tanggal efektif',
        'dis_n11_keuangan'        => 'Masa hukuman berakhir (Biro Keuangan)',
        'dis_dokumen'             => 'Unggah dokumen',
        'dis_dokumen_unduh'       => 'Unduh dokumen',
        'dis_koreksi'             => 'Koreksi/pemulihan',
        'dis_koreksi_batal'       => 'Pembatalan koreksi',
        'dis_koreksi_riwayat'     => 'Riwayat hukdis oleh koreksi',
        'dis_koreksi_data'        => 'Koreksi Data',
        'dis_koreksi_data_bukti'  => 'Unduh bukti Koreksi Data',
        'dis_validasi'            => 'Validasi promosi/mutasi',
        'dis_laporan_unduh'       => 'Unduhan laporan',
        'dis_parameter'           => 'Pengaturan parameter',
        'dis_jenis_hukuman'       => 'Pengaturan jenis hukuman',
        'dis_matriks_kewenangan'  => 'Pengaturan matriks kewenangan',
        'dis_petugas'             => 'Pengaturan petugas',
    ];

    /** Entitas yang `entity_id`-nya = id kasus (saringan `kasus`). */
    private const ENTITAS_KASUS = [
        'dis_kasus', 'dis_kasus_pelapor', 'dis_verifikasi', 'dis_pemeriksaan', 'dis_analisis', 'dis_keputusan', 'dis_penyampaian',
        'dis_upaya_administratif', 'dis_eksekusi', 'dis_penutupan', 'dis_tgl_efektif', 'dis_n11_keuangan',
    ];

    /** Kunci yang tidak pernah ditampilkan (lokasi berkas di penyimpanan). */
    private const KUNCI_BUANG = ['path', 'storage', 'path_bukti', 'path_berkas', 'storage_path', 'hash'];

    /** Kunci identitas pelapor (K-10) yang disamarkan. */
    private const KUNCI_SAMAR = ['pelapor_nama', 'pelapor_kontak', 'nip_pelapor'];

    private const MAKS_TEKS = 200;

    /**
     * `GET audit?dari=&sampai=&pengguna=&jenis=&kasus=&q=&page=&per_page=` (A).
     *
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array<string, mixed>>, pilihan_jenis: list<array{kode: string, label: string}>, total: int, page: int, per_page: int}
     */
    public function daftar(AksesKasus $akses, array $query): array
    {
        if (! $akses->superAdmin()) {
            throw new ApiException('Jejak Audit hanya untuk Super Admin.', 403, null, 'bukan_super_admin');
        }

        $p       = $this->listQuery($query, ['dari', 'sampai', 'pengguna', 'jenis', 'kasus', 'q']);
        $page    = $p->page();
        $perPage = $this->perHalaman($p);
        $saring  = $this->saringan($p);

        $kueri = function () use ($saring): BaseBuilder {
            $b = $this->db->table('audit_logs a')->like('a.entity', ListQuery::likeLiteral($this->db, 'dis_'), 'after', null, true)
                ->join('pengguna u', 'u.id_pengguna = a.id_pengguna_actor', 'left');

            if ($saring['dari'] !== null) {
                $b->where('a.created_at >=', $saring['dari']);
            }

            if ($saring['sampai'] !== null) {
                $b->where('a.created_at <', $saring['sampai']);
            }

            if ($saring['pengguna'] !== null) {
                $b->where('a.id_pengguna_actor', $saring['pengguna']);
            }

            if ($saring['jenis'] !== null) {
                $b->where('a.entity', $saring['jenis']);
            }

            if ($saring['kasus'] !== null) {
                // JSON_EXTRACT, bukan LIKE: MySQL menormalkan kolom JSON (spasi sesudah ':'), MariaDB menyimpan teks apa adanya.
                $id = (int) $saring['kasus'];
                $b->groupStart()
                    ->groupStart()->whereIn('a.entity', self::ENTITAS_KASUS)->where('a.entity_id', (string) $id)->groupEnd()
                    ->orWhere("JSON_EXTRACT(a.after_json, '\$.id_kasus') = {$id}", null, false)
                    ->orWhere("JSON_EXTRACT(a.before_json, '\$.id_kasus') = {$id}", null, false)
                    ->groupEnd();
            }

            if ($saring['q'] !== null) {
                $like = ListQuery::likeLiteral($this->db, $saring['q']);
                $b->groupStart()->like('u.name', $like, 'both', null, true)->orLike('u.username', $like, 'both', null, true)
                    ->orLike('a.nip_actor', $like, 'both', null, true)->orLike('a.after_json', $like, 'both', null, true)
                    ->orLike('a.before_json', $like, 'both', null, true)->groupEnd();
            }

            return $b;
        };

        $total = $kueri()->countAllResults();
        $rows  = $kueri()->select('a.id_log, a.id_pengguna_actor, a.nip_actor, a.entity, a.entity_id, a.event, a.before_json, a.after_json, a.created_at, u.name, u.username')
            ->orderBy('a.id_log', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        $pilihan = [];

        foreach (self::ENTITAS as $kode => $label) {
            $pilihan[] = ['kode' => $kode, 'label' => $label];
        }

        return [
            'items' => array_map(static fn (array $r): array => [
                'id'       => (int) $r['id_log'],
                'waktu'    => self::iso($r['created_at']),
                'pengguna' => $r['id_pengguna_actor'] === null ? null : [
                    'id'   => (int) $r['id_pengguna_actor'],
                    'nama' => trim((string) ($r['name'] ?? '')) !== '' ? trim((string) $r['name']) : $r['username'],
                    'nip'  => $r['nip_actor'],
                ],
                'entitas'    => (string) $r['entity'],
                'entitas_id' => (string) $r['entity_id'],
                'event'      => (string) $r['event'],
                'sebelum'    => self::ringkas($r['before_json']),
                'sesudah'    => self::ringkas($r['after_json']),
            ], $rows),
            'pilihan_jenis' => $pilihan,
            'total'         => $total,
            'page'          => $page,
            'per_page'      => $perPage,
        ];
    }

    /**
     * @return array{dari: string|null, sampai: string|null, pengguna: int|null, jenis: string|null, kasus: int|null, q: string|null}
     */
    private function saringan(ListQuery $p): array
    {
        $errors = [];
        $dari   = $p->string('dari');
        $sampai = $p->string('sampai');

        foreach (['dari' => $dari, 'sampai' => $sampai] as $kolom => $tgl) {
            if ($tgl !== '' && ! self::tanggalValid($tgl)) {
                $errors[$kolom] = 'Tanggal tidak valid.';
            }
        }

        if (! isset($errors['dari']) && ! isset($errors['sampai']) && $dari !== '' && $sampai !== '' && $dari > $sampai) {
            $errors['sampai'] = 'Tanggal sampai tidak boleh sebelum tanggal dari.';
        }

        $pengguna = $p->string('pengguna');

        if ($pengguna !== '' && preg_match('/^[1-9][0-9]{0,9}\z/', $pengguna) !== 1) {
            $errors['pengguna'] = 'Pengguna tidak valid.';
        }

        $jenis = $p->string('jenis');

        if ($jenis !== '' && ! array_key_exists($jenis, self::ENTITAS)) {
            $errors['jenis'] = 'Jenis aktivitas tidak valid.';
        }

        $nomor = $p->string('kasus');
        $kasus = null;

        if ($nomor !== '') {
            if (preg_match('/^DT-\d{4}-\d{4,6}\z/', $nomor) !== 1) {
                $errors['kasus'] = 'Nomor kasus tidak valid.';
            } else {
                $kasus = (int) ($this->db->table('dis_kasus')->select('id_kasus')->where('nomor', $nomor)->get()->getRow('id_kasus') ?? 0);
            }
        }

        $q = trim($p->string('q'));

        if ($q !== '' && (mb_strlen($q) < 2 || mb_strlen($q) > 100)) {
            $errors['q'] = 'Kata kunci 2–100 karakter.';
        }

        self::lemparBilaGalat($errors);

        return [
            'dari'     => $dari === '' ? null : self::utc($dari),
            'sampai'   => $sampai === '' ? null : self::utc((new DateTimeImmutable($sampai))->modify('+1 day')->format('Y-m-d')),
            'pengguna' => $pengguna === '' ? null : (int) $pengguna,
            'jenis'    => $jenis === '' ? null : $jenis,
            'kasus'    => $kasus,
            'q'        => $q === '' ? null : $q,
        ];
    }

    /** 00:00 WIB tanggal `$tgl` → UTC `Y-m-d H:i:s`. */
    private static function utc(string $tgl): string
    {
        return (new DateTimeImmutable($tgl . ' 00:00:00', new DateTimeZone('Asia/Jakarta')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function ringkas(mixed $json): ?array
    {
        if (! is_string($json) || $json === '') {
            return null;
        }

        $data = json_decode($json, true);

        if (! is_array($data)) {
            return null;
        }

        $hasil = [];

        foreach ($data as $kunci => $nilai) {
            $kunci = (string) $kunci;

            if (in_array($kunci, self::KUNCI_BUANG, true) || str_starts_with($kunci, 'path_')) {
                continue;
            }

            if (in_array($kunci, self::KUNCI_SAMAR, true)) {
                $hasil[$kunci] = $nilai === null ? null : '(disamarkan)';

                continue;
            }

            if (is_array($nilai)) {
                $nilai = (string) json_encode($nilai, JSON_UNESCAPED_UNICODE);
            }

            $hasil[$kunci] = is_string($nilai) && mb_strlen($nilai) > self::MAKS_TEKS ? mb_substr($nilai, 0, self::MAKS_TEKS) . '…' : $nilai;
        }

        return $hasil;
    }
}
