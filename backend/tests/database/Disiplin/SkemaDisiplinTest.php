<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Database\Migrations\AlterInboxModulDisiplin;
use App\Database\Migrations\CreateDisiplinTerintegrasi;
use App\Database\Migrations\SeedMasterDisiplin;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\Support\DatabaseTestCase;
use Tests\Support\SkemaKepegawaianTestTrait;
use Throwable;

require_once APPPATH . 'Database/Migrations/2026-12-10-100000_CreateDisiplinTerintegrasi.php';
require_once APPPATH . 'Database/Migrations/2026-12-10-100100_AlterInboxModulDisiplin.php';
require_once APPPATH . 'Database/Migrations/2026-12-10-100200_SeedMasterDisiplin.php';

/**
 * DBV-501 — test skema modul Disiplin (PRD Modul Disiplin v1.1 §7.1, AC-D01.1..3; dokumen
 * backend/docs/db-review/DBV-501-skema-disiplin.md Bagian 7). Diuji:
 * - 23 tabel InnoDB + `utf8mb4_unicode_ci`; tipe kolom FK sama dengan kolom rujukan; 39 FK semua RESTRICT/RESTRICT;
 * - CHECK domain, UNIQUE, dan FK ditegakkan (contoh per kelompok tabel);
 * - penghitung nomor `dis_penomoran` (`LAST_INSERT_ID(expr)`) urut per jenis × tahun;
 * - seed master: jumlah 7/23/1/10/23, tunkin 25% PNS berstatus 2, fail-closed bila sudah berisi;
 * - `inbox.modul` menerima `'disiplin'`; down() ALTER ditolak bila ada baris `'disiplin'`;
 * - siklus down()/up() ketiga migration; up() gagal melepas hanya tabel yang dibuat pada run itu;
 * - `disiplin_ticket*` (Halo Simpeg) tidak tersentuh.
 *
 * @internal
 */
#[Group('db-isolasi-penuh')]
final class SkemaDisiplinTest extends DatabaseTestCase
{
    use SkemaKepegawaianTestTrait;

    private const CHECK = [3819, 4025];

    private const VERSI = '2026-12-10-100000';

    private const NIP = '900000000000000501';

    private const NIP_2 = '900000000000000502';

    protected function tearDown(): void
    {
        if ($this->adaYangDilepas()) {
            $this->pasangUlang();
        }

        parent::tearDown();
    }

    public function testStrukturCollationDanTipeFk(): void
    {
        $this->assertCount(23, CreateDisiplinTerintegrasi::TABEL);

        foreach (CreateDisiplinTerintegrasi::TABEL as $tabel) {
            $info = $this->skemaTableInfo($tabel);
            $this->assertSame(['InnoDB', 'utf8mb4_unicode_ci'], [$info['ENGINE'] ?? null, $info['TABLE_COLLATION'] ?? null], $tabel);

            foreach ($this->skemaStringCollations($tabel) as $kolom => $collation) {
                $this->assertSame('utf8mb4_unicode_ci', $collation, "{$tabel}.{$kolom}");
            }
        }

        $this->assertSame([
            'id_petugas'  => 'int',
            'id_pengguna' => 'int unsigned',
            'peran'       => 'varchar(10)',
            'status'      => 'tinyint',
            'created_at'  => 'datetime null',
            'updated_at'  => 'datetime null',
        ], $this->skemaColumns('dis_petugas'));
        $this->assertSame([
            'jenis'         => 'varchar(12)',
            'tahun'         => 'smallint unsigned',
            'urut_terakhir' => 'int unsigned',
        ], $this->skemaColumns('dis_penomoran'));

        [$fks] = $this->skemaForeignKeys(CreateDisiplinTerintegrasi::TABEL, []);

        foreach ($fks as $nama => [$dari, $kolom, $ke, $kolomKe]) {
            $tipeDari = (string) preg_replace('/ null$/', '', $this->skemaColumns($dari)[$kolom] ?? '');
            $tipeKe   = (string) preg_replace('/ null$/', '', $this->skemaColumns($ke)[$kolomKe] ?? '');
            $this->assertNotSame('', $tipeDari, $nama);
            $this->assertSame($tipeKe, $tipeDari, "tipe FK {$nama} ({$dari}.{$kolom} → {$ke}.{$kolomKe})");
        }
    }

    public function testFkSemuaRestrict(): void
    {
        [$fks, , $bukanRestrict] = $this->skemaForeignKeys(CreateDisiplinTerintegrasi::TABEL, []);

        $this->assertSame([], $bukanRestrict, 'semua FK RESTRICT/RESTRICT');
        $this->assertCount(40, $fks, '39 DBV-501 + fk_dibatalkan_oleh_dkr_to_pengguna DBV-508');

        $luar = array_values(array_unique(array_filter(
            array_map(static fn (array $fk): string => $fk[2], $fks),
            static fn (string $ke): bool => ! str_starts_with($ke, 'dis_'),
        )));
        sort($luar);
        $this->assertSame(['jenis_hukdis', 'pegawai', 'pengguna', 'riwayat_hukdis'], $luar, 'rujukan ke luar modul');

        foreach ($this->skemaChecks(CreateDisiplinTerintegrasi::TABEL) as $nama => [$tabel]) {
            $this->assertStringStartsWith("chk_{$tabel}_", $nama);
        }
    }

    public function testCheckUniqueDanFkDitegakkan(): void
    {
        $akun = $this->akun('dbv501.a');
        $this->pegawai(self::NIP);
        $kasus = $this->kasus($akun, 1);

        // dis_petugas: peran, status, pasangan unik, FK akun.
        $this->sisip('dis_petugas', ['id_pengguna' => $akun, 'peran' => 'pic']);
        $this->assertSame(1, (int) $this->db->table('dis_petugas')->where('id_pengguna', $akun)->get()->getRow('status'), 'DEFAULT 1');
        $this->sisip('dis_petugas', ['id_pengguna' => $akun, 'peran' => 'keuangan']);
        $this->assertDbError([1062], fn () => $this->sisip('dis_petugas', ['id_pengguna' => $akun, 'peran' => 'pic']));
        $this->assertDbError(self::CHECK, fn () => $this->sisip('dis_petugas', ['id_pengguna' => $this->akun('dbv501.b'), 'peran' => 'atasan']));
        $this->assertDbError(self::CHECK, fn () => $this->sisip('dis_petugas', ['id_pengguna' => $this->akun('dbv501.c'), 'peran' => 'pic', 'status' => 3]));
        $this->assertDbError([1452], fn () => $this->sisip('dis_petugas', ['id_pengguna' => 999999, 'peran' => 'pic']));

        // dis_kasus: nomor unik, domain tahap/keadaan/jenis ASN, FK terlapor.
        $this->assertDbError([1062], fn () => $this->kasus($akun, 1));
        $this->assertDbError(self::CHECK, fn () => $this->kasus($akun, 2, ['tahap' => 10]));
        $this->assertDbError(self::CHECK, fn () => $this->kasus($akun, 3, ['keadaan' => 'ditunda']));
        $this->assertDbError(self::CHECK, fn () => $this->kasus($akun, 4, ['jenis_asn' => 'PTT']));
        $this->assertDbError(self::CHECK, fn () => $this->kasus($akun, 5, ['penempatan' => 'daerah']));
        $this->assertDbError([1452], fn () => $this->kasus($akun, 6, ['nip_terlapor' => '000']));

        // Isian 1:1 per kasus.
        $this->sisip('dis_verifikasi', ['id_kasus' => $kasus, 'hasil' => 'hentikan', 'kode_alasan' => 'H01']);
        $this->assertDbError([1062], fn () => $this->sisip('dis_verifikasi', ['id_kasus' => $kasus]));
        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_verifikasi')->where('id_kasus', $kasus)->update(['pola_perkiraan' => 14]));
        $this->assertDbError([1452], fn () => $this->db->table('dis_verifikasi')->where('id_kasus', $kasus)->update(['kode_alasan' => 'X99']));

        // Snapshot keputusan, FK ke jenis hukuman; master yang dipakai tidak bisa dihapus.
        $hukuman = (int) $this->db->table('dis_jenis_hukuman')->where(['untuk' => 'PNS', 'nama' => 'Teguran lisan'])->get()->getRow('id_jenis_hukuman');
        $this->sisip('dis_keputusan', ['id_kasus' => $kasus, 'hasil' => 'terbukti', 'id_jenis_hukuman' => $hukuman, 'hk_nama' => 'Teguran lisan']);
        $this->assertDbError([1451], fn () => $this->db->table('dis_jenis_hukuman')->where('id_jenis_hukuman', $hukuman)->delete());
        $this->assertDbError([1451], fn () => $this->db->table('dis_kode_alasan')->where('kode', 'H01')->delete());

        // Periode YYYY-MM.
        $this->sisip('dis_eksekusi', ['id_kasus' => $kasus, 'periode_seharusnya' => '2026-12']);
        $this->assertDbError(self::CHECK, fn () => $this->db->table('dis_eksekusi')->where('id_kasus', $kasus)->update(['periode_realisasi' => '2026-13']));

        // Dokumen: versi unik, mime dan ukuran (K-17).
        $dok = ['id_kasus' => $kasus, 'kode' => 'D1.2', 'path' => 'disiplin/1/a.pdf', 'nama_berkas' => 'a.pdf', 'ukuran' => 1024, 'mime' => 'application/pdf', 'sha256' => str_repeat('a', 64), 'diunggah_peran' => 'pic', 'diunggah_oleh' => $akun, 'created_at' => gmdate('Y-m-d H:i:s')];
        $this->sisip('dis_dokumen', $dok);
        $this->assertDbError([1062], fn () => $this->sisip('dis_dokumen', $dok));
        $this->assertDbError(self::CHECK, fn () => $this->sisip('dis_dokumen', ['versi' => 2, 'mime' => 'application/msword'] + $dok));
        $this->assertDbError(self::CHECK, fn () => $this->sisip('dis_dokumen', ['versi' => 3, 'ukuran' => 10485761] + $dok));
        $this->assertDbError([1452], fn () => $this->sisip('dis_dokumen', ['versi' => 4, 'kode' => 'D0.0'] + $dok));

        // Blokir dan upaya administratif.
        $this->sisip('dis_blokir', ['id_kasus' => $kasus, 'nip' => self::NIP, 'jenis' => 'promosi', 'mulai' => '2026-12-01', 'akhir' => '2027-12-01']);
        $this->assertDbError([1062], fn () => $this->sisip('dis_blokir', ['id_kasus' => $kasus, 'nip' => self::NIP, 'jenis' => 'promosi', 'mulai' => '2026-12-01', 'akhir' => '2027-12-01']));
        $this->assertDbError(self::CHECK, fn () => $this->sisip('dis_blokir', ['id_kasus' => $kasus, 'nip' => self::NIP, 'jenis' => 'kgb', 'mulai' => '2026-12-01', 'akhir' => '2027-12-01']));
        $this->assertDbError(self::CHECK, fn () => $this->sisip('dis_upaya_administratif', ['id_kasus' => $kasus, 'jenis' => 'keberatan', 'tgl_pengajuan' => '2026-12-10', 'dicatat_peran' => 'terlapor', 'dicatat_oleh' => $akun, 'putusan' => 'ditunda']));
    }

    public function testPenomoranUrutPerJenisDanTahun(): void
    {
        $this->assertSame([1, 2, 3], [$this->nomor('kasus', 2026), $this->nomor('kasus', 2026), $this->nomor('kasus', 2026)]);
        $this->assertSame(1, $this->nomor('kasus', 2027), 'tahun baru mulai dari 1');
        $this->assertSame(1, $this->nomor('koreksi_data', 2026), 'jenis lain punya penghitung sendiri');
        $this->assertSame(4, $this->nomor('kasus', 2026));
        $this->assertDbError(self::CHECK, fn () => $this->sisip('dis_penomoran', ['jenis' => 'arsip', 'tahun' => 2026]));
    }

    public function testSeedMaster(): void
    {
        $this->assertSame(7, $this->db->table('dis_parameter')->countAllResults());
        $this->assertSame(23, $this->db->table('dis_jenis_hukuman')->countAllResults());
        $this->assertSame(1, $this->db->table('dis_matriks_kewenangan')->countAllResults());
        $this->assertSame(10, $this->db->table('dis_kode_alasan')->countAllResults());
        $this->assertSame(24, $this->db->table('dis_jenis_dokumen')->countAllResults(), '23 seed DBV-501 + D6.5 DBV-507');

        $this->assertSame([3, 10], [$this->nilai('P05'), $this->nilai('P08')], 'K-1 = A');
        $this->assertSame(0, $this->db->table('dis_parameter')->where('kode', 'P06')->countAllResults(), 'P06 gugur bersama verifikator');

        $jumlah = fn (array $where): int => $this->db->table('dis_jenis_hukuman')->where($where)->countAllResults();
        $this->assertSame([12, 9, 2], [$jumlah(['untuk' => 'PNS']), $jumlah(['untuk' => 'PPPK']), $jumlah(['untuk' => 'KE'])]);
        $this->assertSame(3, $jumlah(['untuk' => 'PNS', 'kelompok' => 'ditunda', 'status' => 2]), 'K-11: tunkin 25% PNS nonaktif');
        $this->assertSame(3, $jumlah(['status' => 2]), 'hanya tunkin 25% PNS yang nonaktif');
        $this->assertSame(3, $jumlah(['pemberhentian' => 1]));
        $this->assertSame(23, $jumlah(['id_jenis_hukdis' => null]), 'pemetaan K-28 lewat command, bukan seed');

        $matriks = $this->db->table('dis_matriks_kewenangan')->get()->getRowArray() ?? [];
        $this->assertSame(['ppk', 'ditetapkan', '1'], [$matriks['level'] ?? null, $matriks['penetapan'] ?? null, (string) ($matriks['status'] ?? '')]);

        $this->assertSame(2, $this->db->table('dis_jenis_dokumen')->where('tahap', null)->countAllResults(), 'DK.1, DK.2');
        $this->assertSame(2, $this->db->table('dis_jenis_dokumen')->where('jalur', 'kode_etik')->countAllResults(), 'D4.3, D6.4');
    }

    public function testSeedFailClosedBilaSudahBerisi(): void
    {
        try {
            (new SeedMasterDisiplin())->up();
            $this->fail('seed kedua seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah berisi', $e->getMessage());
        }

        $this->assertSame(23, $this->db->table('dis_jenis_hukuman')->countAllResults(), 'tidak ada baris ganda (AC-D01.2)');
    }

    public function testInboxMenerimaModulDisiplin(): void
    {
        $this->pegawai(self::NIP);
        $this->sisip('inbox', $this->barisInbox('disiplin'));
        $this->assertDbError(self::CHECK, fn () => $this->sisip('inbox', $this->barisInbox('lainnya')));

        $klausa = $this->skemaChecks(['inbox'])['chk_inbox_modul'][1] ?? '';
        $this->assertStringContainsString('disiplin', $klausa);

        try {
            (new AlterInboxModulDisiplin())->down();
            $this->fail('down() seharusnya ditolak selama ada notifikasi disiplin');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("'disiplin'", $e->getMessage());
        }

        $this->assertStringContainsString('disiplin', $this->skemaChecks(['inbox'])['chk_inbox_modul'][1] ?? '', 'CHECK tidak berubah');
    }

    public function testDownLaluUpKembali(): void
    {
        $this->lepasSejak(self::VERSI);

        foreach (CreateDisiplinTerintegrasi::TABEL as $tabel) {
            $this->assertFalse($this->skemaTableExists($tabel), $tabel);
        }

        foreach (['disiplin_ticket', 'disiplin_ticket_msg', 'inbox', 'jenis_hukdis', 'riwayat_hukdis'] as $tabel) {
            $this->assertTrue($this->skemaTableExists($tabel), "{$tabel} tidak tersentuh");
        }

        $this->assertStringNotContainsString('disiplin', $this->skemaChecks(['inbox'])['chk_inbox_modul'][1] ?? '', 'CHECK lama kembali');
        $this->pegawai(self::NIP_2);
        $this->assertDbError(self::CHECK, fn () => $this->sisip('inbox', ['nip_penerima' => self::NIP_2] + $this->barisInbox('disiplin')));

        $this->pasangUlang();

        foreach (CreateDisiplinTerintegrasi::TABEL as $tabel) {
            $this->assertTrue($this->skemaTableExists($tabel), $tabel);
        }

        $this->assertSame(23, $this->db->table('dis_jenis_hukuman')->countAllResults());
        $this->assertStringContainsString('disiplin', $this->skemaChecks(['inbox'])['chk_inbox_modul'][1] ?? '');
    }

    public function testUpGagalMelepasTabelYangDibuatSaja(): void
    {
        $this->lepasSejak(self::VERSI);
        // Tabel TERAKHIR sudah ada → 22 tabel pertama sempat dibuat pada run ini lalu wajib di-DROP.
        $this->db->query('CREATE TABLE ' . $this->skemaQuoted('dis_validasi') . ' (`id` INT NOT NULL PRIMARY KEY) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        try {
            $this->db->table('dis_validasi')->insert(['id' => 7]);

            try {
                (new CreateDisiplinTerintegrasi())->up();
                $this->fail('up() seharusnya gagal (1050)');
            } catch (Throwable $e) {
                $this->assertSame(1050, $this->kodeGalat($e, [1050]), $e->getMessage());
            }

            foreach (array_slice(CreateDisiplinTerintegrasi::TABEL, 0, -1) as $tabel) {
                $this->assertFalse($this->skemaTableExists($tabel), "{$tabel} dibuat run ini → di-DROP");
            }

            $this->assertSame(1, $this->db->table('dis_validasi')->where('id', 7)->countAllResults(), 'tabel lama + barisnya utuh');
            $this->assertSame(['id' => 'int'], $this->skemaColumns('dis_validasi'), 'struktur tabel lama tidak disentuh');
        } finally {
            foreach (array_reverse(CreateDisiplinTerintegrasi::TABEL) as $tabel) {
                $this->db->query('DROP TABLE IF EXISTS ' . $this->skemaQuoted($tabel));
            }
        }
    }

    /**
     * Ambil nomor berikutnya seperti layanan registrasi (DBV-501 Bagian 3.1).
     */
    private function nomor(string $jenis, int $tahun): int
    {
        $this->db->query(
            'INSERT INTO ' . $this->skemaQuoted('dis_penomoran') . ' (`jenis`, `tahun`, `urut_terakhir`) VALUES (?, ?, LAST_INSERT_ID(1))
             ON DUPLICATE KEY UPDATE `urut_terakhir` = LAST_INSERT_ID(`urut_terakhir` + 1)',
            [$jenis, $tahun],
        );

        return (int) $this->db->query('SELECT LAST_INSERT_ID() AS n')->getRow('n');
    }

    private function nilai(string $kode): int
    {
        return (int) $this->db->table('dis_parameter')->where('kode', $kode)->get()->getRow('nilai');
    }

    /**
     * @param array<string, mixed> $ubah
     */
    private function kasus(int $akun, int $urut, array $ubah = []): int
    {
        return $this->sisip('dis_kasus', $ubah + [
            'nomor'         => sprintf('DT-2026-%04d', $urut),
            'tahun'         => 2026,
            'urut'          => $urut,
            'tahap_mulai'   => '2026-12-10',
            'nip_terlapor'  => self::NIP,
            'jenis_asn'     => 'PNS',
            'sumber'        => 1,
            'tgl_diterima'  => '2026-12-09',
            'pelapor_jenis' => 'anonim',
            'uraian'        => 'Uraian uji',
            'dibuat_oleh'   => $akun,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function barisInbox(string $modul): array
    {
        return ['nip_penerima' => self::NIP, 'modul' => $modul, 'id_rwy' => 1, 'judul' => 'Uji', 'url' => '/disiplin', 'created_at' => gmdate('Y-m-d H:i:s')];
    }

    private function pegawai(string $nip): void
    {
        $this->db->table('pegawai')->insert(['nip' => $nip, 'nama' => 'Pegawai Uji DBV-501', 'tgl_lahir' => '1990-01-01', 'jenis_kelamin' => 1, 'status' => 1]);
    }

    private function akun(string $username): int
    {
        $this->db->table('pengguna')->insert(['username' => $username, 'user_level' => 1]);

        return (int) $this->db->insertID();
    }

    /**
     * @param array<string, mixed> $baris
     */
    private function sisip(string $tabel, array $baris): int
    {
        $this->db->table($tabel)->insert($baris);

        return (int) $this->db->insertID();
    }

    /**
     * @param list<int> $kode
     */
    private function kodeGalat(Throwable $e, array $kode): ?int
    {
        for ($t = $e; $t !== null; $t = $t->getPrevious()) {
            if (in_array((int) $t->getCode(), $kode, true)) {
                return (int) $t->getCode();
            }
        }

        return null;
    }
}
