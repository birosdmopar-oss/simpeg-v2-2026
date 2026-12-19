<?php

declare(strict_types=1);

namespace Tests\Database\Integrasi;

use App\Libraries\Database\SesudahCommit;
use App\Libraries\Integrasi\CacheIntegrasi;
use App\Libraries\Integrasi\Simapi\AturanTrigger;
use App\Libraries\Integrasi\Simapi\PencatatPerubahan;
use App\Libraries\Integrasi\Simapi\PenyajiSinkron;
use App\Libraries\Integrasi\Stat\PenyajiStat;
use App\Libraries\Integrasi\Stat\StatService;
use App\Models\Kepegawaian\PegawaiModel;
use CodeIgniter\Events\Events;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\FakeStorageAdapter;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * CR-327: cache respons `ambil_riwayat_mutasi` dan populasi `s_stat` — respons identik dengan/tanpa cache, kueri berat tidak
 * diulang, dan pembuangan terarah sesudah commit lewat jalur tulis tercatat (`PencatatPerubahan::catat`, `PegawaiModel`).
 * Data fiktif.
 *
 * @internal
 */
final class CacheIntegrasiTest extends DatabaseTestCase
{
    use PegawaiFixtureTrait;

    private const HARI_INI = '2026-03-10';

    protected function tearDown(): void
    {
        SesudahCommit::jalankanSemua();
        parent::tearDown();
    }

    public function testPetaPerubahanTerarah(): void
    {
        $rmj = ['nip' => '1', 'tmtsk' => '2020-01-01', 'id_sub_group_jabatan' => 2, 'keterangan' => 'a', 'status' => 1];

        $this->assertSame([CacheIntegrasi::MUTASI, CacheIntegrasi::STAT], CacheIntegrasi::untukPerubahan('riwayat_mutasi_jabatan', null, $rmj), 'insert');
        $this->assertSame([CacheIntegrasi::MUTASI, CacheIntegrasi::STAT], CacheIntegrasi::untukPerubahan('riwayat_mutasi_jabatan', $rmj, ['tmtsk' => '2021-01-01'] + $rmj));
        $this->assertSame([CacheIntegrasi::STAT], CacheIntegrasi::untukPerubahan('riwayat_mutasi_jabatan', $rmj, ['id_sub_group_jabatan' => 3] + $rmj));
        $this->assertSame([], CacheIntegrasi::untukPerubahan('riwayat_mutasi_jabatan', $rmj, ['keterangan' => 'b'] + $rmj), 'kolom tak dibaca');
        $this->assertSame([CacheIntegrasi::MUTASI, CacheIntegrasi::STAT], CacheIntegrasi::untukPerubahan('riwayat_mutasi_jabatan', $rmj, ['status' => 10] + $rmj), 'hapus lunak');

        $peg = ['nip' => '1', 'nama' => 'A', 'no_hp' => '0811', 'status' => 1];
        $this->assertSame([CacheIntegrasi::STAT], CacheIntegrasi::untukPerubahan('pegawai', $peg, ['nama' => 'B'] + $peg));
        $this->assertSame([], CacheIntegrasi::untukPerubahan('pegawai', $peg, ['no_hp' => '0822'] + $peg));
        $this->assertSame([CacheIntegrasi::STAT], CacheIntegrasi::untukPerubahan('pegawai_kp', ['nip' => '1'], ['nip' => '1', 'x' => 1]));
        $this->assertSame([], CacheIntegrasi::untukPerubahan('riwayat_kgb', null, ['nip' => '1']), 'tabel tak dibaca');
    }

    public function testRiwayatMutasiDiCacheIdentikDanDibuangSesudahCommit(): void
    {
        $nip = $this->buatPegawai();
        $id  = $this->buatRiwayatMutasiJabatan($nip, ['tmtsk' => '2010-01-01', 'rumpun_jabatan' => 'Rumpun A']);
        $p   = new PenyajiSinkron($this->db);

        $awal = $p->riwayatMutasi();
        $this->assertSame(0, $this->hitungKueri('riwayat_mutasi_jabatan', static fn () => $p->riwayatMutasi()), 'panggilan kedua dari cache');
        $this->assertSame($awal, $p->riwayatMutasi(), 'respons identik');

        // Ubah lewat jalur tercatat di dalam transaksi: sebelum commit cache lama tetap; sesudah commit dibuang.
        $lama = PencatatPerubahan::baca($this->db, 'riwayat_mutasi_jabatan', 'id_riwayat_mutasi_jabatan', $id);
        $this->db->transStart();
        $this->db->table('riwayat_mutasi_jabatan')->where('id_riwayat_mutasi_jabatan', $id)->update(['rumpun_jabatan' => 'Rumpun B']);
        PencatatPerubahan::catat($this->db, 'riwayat_mutasi_jabatan', AturanTrigger::UPDATE, $lama, PencatatPerubahan::baca($this->db, 'riwayat_mutasi_jabatan', 'id_riwayat_mutasi_jabatan', $id));
        $this->assertSame($awal, $p->riwayatMutasi(), 'belum commit: cache lama');
        $this->db->transComplete();

        $this->assertSame(['Rumpun B'], array_column($p->riwayatMutasi(), 'rumpun_jabatan'));
    }

    public function testPopulasiStatDiCacheDanDibuangPerKolomPegawai(): void
    {
        if ($this->db->table('jenis_pegawai')->where('id_jenis_pegawai', 1)->countAllResults() === 0) {
            $this->db->table('jenis_pegawai')->insert(['id_jenis_pegawai' => 1, 'jenis_pegawai' => 'PNS', 'status' => 1]);
        }

        $nip   = $this->buatPegawai(['tgl_lahir' => '1968-03-15', 'id_jenis_pegawai' => 1, 'glr_awal' => null, 'glr_akhir' => null]);
        $idJab = (int) $this->db->table('pegawai_mutasi_jabatan')->select('id_jabatan')->where('nip', $nip)->get()->getRow('id_jabatan');
        $this->db->table('jabatan')->where('id_jabatan', $idJab)->update(['umur_pensiun' => 58]);
        $service = new StatService($this->db, new FakeStorageAdapter(), new PenyajiStat('http://uji.test/'), 'Uji');

        $awal = $service->rekomendasiPensiun(self::HARI_INI);
        $this->assertSame([$nip], array_column($awal, 'nip'));
        $this->assertSame(0, $this->hitungKueri('pegawai_mutasi_jabatan', static fn () => $service->rekomendasiPensiun(self::HARI_INI)), 'populasi dari cache');
        $this->assertSame($awal, $service->rekomendasiPensiun(self::HARI_INI), 'respons identik');

        // Kolom yang tidak dibaca populasi → cache tetap.
        (new PegawaiModel($this->db))->update($nip, ['no_hp' => '081200000000']);
        $this->assertSame(0, $this->hitungKueri('pegawai_mutasi_jabatan', static fn () => $service->rekomendasiPensiun(self::HARI_INI)));

        // Kolom yang dibaca (nama) → dibuang, respons baru.
        (new PegawaiModel($this->db))->update($nip, ['nama' => 'Nama Baru Uji']);
        $baru = $service->rekomendasiPensiun(self::HARI_INI);
        $this->assertSame('Nama Baru Uji', $baru[0]['nama']);
    }

    private function hitungKueri(string $tabel, callable $f): int
    {
        $n      = 0;
        $dengar = static function ($q) use (&$n, $tabel): void {
            if (str_contains((string) $q, $tabel)) {
                $n++;
            }
        };
        Events::on('DBQuery', $dengar);

        try {
            $f();
        } finally {
            Events::removeListener('DBQuery', $dengar);
        }

        return $n;
    }
}
