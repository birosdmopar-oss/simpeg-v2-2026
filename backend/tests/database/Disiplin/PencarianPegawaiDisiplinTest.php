<?php

declare(strict_types=1);

namespace Tests\Database\Disiplin;

use App\Constants\Role;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Tests\Support\AuthTestTrait;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * CR-260 (K-35) — `GET disiplin/pegawai?q=&untuk=`: hanya PIC aktif, kata kunci ≥ 3 karakter, maks 6 hasil, kolom terbatas
 * (NIP, nama, jabatan, unit), pegawai tidak aktif tidak tampil, `untuk=terlapor` hanya PNS/PPPK. Data uji sintetis.
 *
 * @internal
 */
final class PencarianPegawaiDisiplinTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    private const URL = 'api/v1/disiplin/pegawai';

    protected $seed = MasterDataSeeder::class;

    private string $pic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        $this->pic = $this->petugas('pic');
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        parent::tearDown();
    }

    public function testHanyaPicAktif(): void
    {
        $this->buatPegawai(['nama' => 'Zulkarnain Cariuji']);

        $bukanPetugas = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $this->buatAkunUntuk($bukanPetugas, Role::PEGAWAI);
        $this->harapGalat($this->asNip($bukanPetugas)->get(self::URL . '?q=Cariuji'), 403, 'bukan_petugas_aktif');
        $this->harapGalat($this->asNip($this->petugas('keuangan'))->get(self::URL . '?q=Cariuji'), 403, 'bukan_petugas_aktif');

        $this->asNip($this->pic)->get(self::URL . '?q=Cariuji')->assertStatus(200);
    }

    public function testKataKunciMinimal3Karakter(): void
    {
        foreach (['', 'ab', '  ab  '] as $q) {
            $res = $this->asNip($this->pic)->get(self::URL . '?q=' . rawurlencode($q));
            $res->assertStatus(422);
            $this->assertSame(['Kata kunci minimal 3 karakter.'], $this->json($res)['errors']['q'] ?? null, $q);
        }

        $res = $this->asNip($this->pic)->get(self::URL . '?q=' . str_repeat('a', 51));
        $this->assertSame(['Kata kunci maksimal 50 karakter.'], $this->json($res)['errors']['q'] ?? null);
    }

    public function testMaksimal6HasilKolomTerbatasDanTanpaPegawaiTidakAktif(): void
    {
        for ($i = 1; $i <= 7; $i++) {
            $this->buatPegawai(['nama' => "Cariuji Pegawai {$i}"]);
        }

        $tidakAktif = $this->buatPegawai(['nama' => 'Aaa Cariuji Pensiun', 'status' => 2]);

        $items = $this->items($this->asNip($this->pic)->get(self::URL . '?q=cariuji'));
        $this->assertCount(6, $items);
        $this->assertNotContains($tidakAktif, array_column($items, 'nip'));
        $this->assertSame('Cariuji Pegawai 1', $items[0]['nama'], 'urut nama, tanpa beda huruf besar/kecil');

        foreach ($items as $item) {
            $this->assertSame(['jabatan', 'nama', 'nip', 'unit'], $this->kunci($item));
            $this->assertNotNull($item['jabatan']);
        }
    }

    public function testCariNipDanUntukTerlapor(): void
    {
        $pns     = $this->buatPegawai(['nama' => 'Cariuji Pns', 'id_jenis_pegawai' => 1]);
        $honorer = $this->buatPegawai(['nama' => 'Cariuji Honorer', 'id_jenis_pegawai' => 2]);

        $this->assertSame([$pns], array_column($this->items($this->asNip($this->pic)->get(self::URL . '?q=' . $pns)), 'nip'));

        $semua = array_column($this->items($this->asNip($this->pic)->get(self::URL . '?q=Cariuji')), 'nip');
        sort($semua);
        $harap = [$pns, $honorer];
        sort($harap);
        $this->assertSame($harap, $semua, 'pelapor: semua pegawai aktif');

        $this->assertSame([$pns], array_column($this->items($this->asNip($this->pic)->get(self::URL . '?q=Cariuji&untuk=terlapor')), 'nip'));
        $this->asNip($this->pic)->get(self::URL . '?q=Cariuji&untuk=lain')->assertStatus(422);
        // CR-261: pelapor tidak disaring dan dicari tanpa `untuk`; nilai `pelapor` tidak lagi diterima.
        $this->asNip($this->pic)->get(self::URL . '?q=Cariuji&untuk=pelapor')->assertStatus(422);
    }

    /** CR-261: CPNS (`id_jenis_pegawai` 1, pangkat CPNS) ikut saringan terlapor dan dapat diregistrasi sebagai terlapor (jenis PNS). */
    public function testCpnsTermasukTerlaporDanDapatDiregistrasi(): void
    {
        $cpns = $this->buatPegawai(['nama' => 'Cpnsuji Contoh', 'id_jenis_pegawai' => 1]);
        $this->db->table('riwayat_kp')->insert(['nip' => $cpns, 'tmtsk' => '2025-01-01', 'id_jenis_kp' => 1, 'id_pangkat' => 7, 'status' => 1]);
        $idRiwayat = (int) $this->db->insertID();
        $snapshot  = [
            'nip'           => $cpns,
            'id_riwayat_kp' => $idRiwayat,
            'tmtsk'         => '2025-01-01',
            'tgl_sk'        => '2025-01-01',
            'jenis_kp'      => 'Pengangkatan CPNS',
            'gol'           => 'III',
            'ruang'         => 'a',
            'gol_ruang'     => 'CPNS III/a',
            'pangkat'       => 'Penata Muda',
        ];
        $this->db->table('pegawai_cpns')->insert($snapshot);
        $this->db->table('pegawai_kp')->insert($snapshot + ['id_jenis_kp' => 1, 'id_pangkat' => 7]);

        $this->assertSame([$cpns], array_column($this->items($this->asNip($this->pic)->get(self::URL . '?q=Cpnsuji&untuk=terlapor')), 'nip'));

        $res = $this->asNip($this->pic)->withBodyFormat('json')->post('api/v1/disiplin/kasus', [
            'sumber'        => 3,
            'tgl_diterima'  => '2026-01-05',
            'pelapor_jenis' => 'anonim',
            'asal_bukti'    => 'Surat tanpa nama (uji)',
            'nip_terlapor'  => $cpns,
            'uraian'        => 'Uraian dugaan pelanggaran (uji).',
        ]);
        $res->assertStatus(201);
        $terlapor = $this->json($res)['data']['kasus']['terlapor'];
        $this->assertSame(['PNS', 'Penata Muda (CPNS III/a)'], [$terlapor['jenis_asn'], $terlapor['pangkat_gol']]);
    }

    /** K-41 (CR-262): kartu terlapor = snapshot registrasi (pangkat, atasan, jenis ASN); hanya PIC; selain PNS/PPPK aktif → 404. */
    public function testKartuTerlaporSnapshotRegistrasi(): void
    {
        $kabag = $this->buatJabatan()['id_jabatan'];
        $this->buatPegawai(['nama' => 'Kabag Kartuuji', 'id_jenis_pegawai' => 1], ['id_jabatan' => $kabag]);
        $nip = $this->buatPegawai(['nama' => 'Terlapor Kartuuji', 'id_jenis_pegawai' => 6], [
            'id_atasan_es_1' => null,
            'id_atasan_es_2' => null,
            'id_atasan_es_3' => null,
            'id_atasan_es_4' => $kabag,
            'gol_pppk'       => 'IX',
        ]);

        $res = $this->asNip($this->pic)->get(self::URL . '/' . $nip);
        $res->assertStatus(200);
        $kartu = $this->json($res)['data'];
        $this->assertSame(['nip', 'nama', 'jabatan', 'unit', 'satker', 'pangkat_gol', 'nama_atasan', 'jenis_asn', 'penempatan', 'status_kepegawaian'], array_keys($kartu));
        $this->assertSame([$nip, 'Terlapor Kartuuji', 'IX', 'Kabag Kartuuji', 'PPPK', 'PPPK'], [$kartu['nip'], $kartu['nama'], $kartu['pangkat_gol'], $kartu['nama_atasan'], $kartu['jenis_asn'], $kartu['status_kepegawaian']]);

        $ptt = $this->buatPegawai(['id_jenis_pegawai' => 2]);
        $this->asNip($this->pic)->get(self::URL . '/' . $ptt)->assertStatus(404);
        $this->asNip($this->pic)->get(self::URL . '/bukan-nip')->assertStatus(404);
        $this->harapGalat($this->asNip($this->petugas('keuangan'))->get(self::URL . '/' . $nip), 403, 'bukan_petugas_aktif');
    }

    /** CR-263: status CPNS dari master `pangkat.cpns` = 1 lewat `pegawai_kp.id_pangkat`, bukan dari teks pangkat. */
    public function testKartuStatusCpnsDariKolomPangkatCpns(): void
    {
        // Teks pangkat sengaja tanpa "CPNS": status tetap dari kolom pangkat.cpns (id 7 = CPNS III/a, id 13 = III/a).
        $cpns    = $this->pegawaiBerpangkat('Cpnskolom Uji', 7);
        $pns     = $this->pegawaiBerpangkat('Pnskolom Uji', 13);
        $tanpaKp = $this->buatPegawai(['nama' => 'Tanpakp Uji', 'id_jenis_pegawai' => 1]);

        $status = fn (string $nip): string => $this->json($this->asNip($this->pic)->get(self::URL . '/' . $nip))['data']['status_kepegawaian'];

        $this->assertSame(['CPNS', 'PNS', 'PNS'], [$status($cpns), $status($pns), $status($tanpaKp)]);
        $this->assertSame('Penata Muda (III/a)', $this->json($this->asNip($this->pic)->get(self::URL . '/' . $cpns))['data']['pangkat_gol']);
    }

    private function pegawaiBerpangkat(string $nama, int $idPangkat): string
    {
        $nip = $this->buatPegawai(['nama' => $nama, 'id_jenis_pegawai' => 1]);
        $this->db->table('riwayat_kp')->insert(['nip' => $nip, 'tmtsk' => '2025-01-01', 'id_jenis_kp' => 3, 'id_pangkat' => $idPangkat, 'status' => 1]);
        $this->db->table('pegawai_kp')->insert([
            'nip'           => $nip,
            'id_riwayat_kp' => (int) $this->db->insertID(),
            'tmtsk'         => '2025-01-01',
            'tgl_sk'        => '2025-01-01',
            'jenis_kp'      => 'Reguler',
            'id_jenis_kp'   => 3,
            'id_pangkat'    => $idPangkat,
            'gol'           => 'III',
            'ruang'         => 'a',
            'gol_ruang'     => 'III/a',
            'pangkat'       => 'Penata Muda',
        ]);

        return $nip;
    }

    private function petugas(string $peran): string
    {
        $nip  = $this->buatPegawai(['id_jenis_pegawai' => 1]);
        $akun = $this->buatAkunUntuk($nip, Role::PEGAWAI);
        $this->db->table('dis_petugas')->insert(['id_pengguna' => $akun, 'peran' => $peran, 'status' => 1]);

        return $nip;
    }

    private function harapGalat(TestResponse $res, int $status, string $kode): void
    {
        $res->assertStatus($status);
        $this->assertSame($kode, $this->json($res)['code'] ?? null, (string) $res->getJSON());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function items(TestResponse $res): array
    {
        $res->assertStatus(200);

        return $this->json($res)['data']['items'];
    }

    /**
     * @param array<string, mixed> $a
     *
     * @return list<string>
     */
    private function kunci(array $a): array
    {
        $k = array_keys($a);
        sort($k);

        return $k;
    }
}
