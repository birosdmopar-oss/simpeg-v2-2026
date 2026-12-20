<?php

declare(strict_types=1);

namespace Tests\Layanan\Dashboard;

use App\Constants\Role;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Layanan\LayananDashboardService;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\DashboardUjiTrait;
use Tests\Support\Layanan\LayananStudiUjiTrait;
use Tests\Support\Layanan\SisipMinimalTrait;

/**
 * CR-331 (DBV-040): Status Layanan memakai top-N per cabang + urut ulang dan total = jumlah COUNT per cabang. Hasil wajib
 * identik dengan kueri lama (UNION penuh, `ORDER BY created_at DESC, jenis ASC, id DESC`): urutan & total di setiap halaman
 * (pertama, tengah, terakhir parsial, di luar jangkauan), `created_at` kembar di dalam dan lintas jenis, `created_at` NULL
 * (cuti), filter jenis/status/search/satker, role 1 dan role 3, serta ekspor.
 *
 * @internal
 */
final class LayananStatusParitasTest extends DatabaseTestCase
{
    use DashboardUjiTrait;
    use LayananStudiUjiTrait;
    use SisipMinimalTrait;

    protected $seed = MasterDataSeeder::class;

    private const TABEL = [
        'cuti' => ['riwayat_cuti', 'id_riwayat_cuti'],
        'tb'   => ['riwayat_tb', 'id_riwayat_tb'],
        'ib'   => ['riwayat_ib', 'id_riwayat_ib'],
        'pmk'  => ['riwayat_pmk_req', 'id_riwayat_pmk_req'],
    ];

    private AuthContext $admin;

    private AuthContext $adminSatker;

    private string $nipSatker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanLayananStudi();

        [, $this->admin]       = $this->aktorStudi(Role::SUPER_ADMIN);
        $satker                = $this->buatSatker();
        [, $this->adminSatker] = $this->aktorStudi(Role::ADMIN_SATKER, [], $satker);
        $this->nipSatker       = $this->buatPegawaiDiSatker($satker, ['id_jenis_pegawai' => 1]);
        [$nipLain]             = $this->aktorStudi(Role::PEGAWAI);

        $kembar = '2026-10-21 01:00:00';

        foreach ([[$nipLain, $kembar, 0], [$this->nipSatker, $kembar, 1], [$nipLain, '2026-10-25 09:00:00', 2], [$this->nipSatker, '2026-10-19 08:00:00', 0], [$nipLain, $kembar, 0]] as [$nip, $waktu, $status]) {
            $this->sisipCuti($nip, ['created_at' => $waktu, 'status' => $status]);
        }

        // created_at NULL (hanya kolom cuti yang boleh NULL) → paling akhir.
        $this->sisipCuti($this->nipSatker, ['created_at' => null]);

        foreach (['tb', 'ib'] as $jenis) {
            foreach ([[$this->nipSatker, $kembar, 0], [$nipLain, '2026-10-24 01:00:00', 1], [$nipLain, $kembar, 0]] as [$nip, $waktu, $status]) {
                $this->sisipStudi($jenis, $nip, ['created_at' => $waktu, 'status' => $status]);
            }
        }

        foreach ([[$nipLain, $kembar, 0], [$this->nipSatker, '2026-10-23 01:00:00', 3], [$nipLain, '2026-10-18 01:00:00', 0]] as [$nip, $waktu, $status]) {
            $this->sisipPmk($nip, ['created_at' => $waktu, 'status' => $status]);
        }
    }

    protected function tearDown(): void
    {
        $this->bersihkanLayananStudi();
        parent::tearDown();
    }

    public function testRole1TanpaFilterSamaDenganUnionPenuhLama(): void
    {
        $lama = $this->kunciLama();
        $this->assertCount(15, $lama);
        $this->assertSame(['cuti', null], [$lama[14][0], $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $lama[14][1])->get()->getRowArray()['created_at']], 'NULL paling akhir');

        $this->assertSama($this->admin, [], $lama);
    }

    public function testFilterDanRole3SamaDenganDaftarPenuh(): void
    {
        foreach ([
            [$this->admin, ['status' => 'berjalan']],
            [$this->admin, ['status' => 'selesai']],
            [$this->admin, ['jenis' => 'cuti']],
            [$this->admin, ['jenis' => 'cuti', 'status' => '0']],
            [$this->admin, ['search' => substr($this->nipSatker, -6)]],
            [$this->adminSatker, []],
            [$this->adminSatker, ['status' => 'berjalan']],
        ] as [$auth, $filter]) {
            $this->assertSama($auth, $filter, $this->kunci($this->dasbor($auth, $filter + ['per_page' => '100'])['items']));
        }

        $this->assertSame([$this->nipSatker], array_values(array_unique(array_column($this->dasbor($this->adminSatker, ['per_page' => '100'])['items'], 'nip'))), 'role 3 hanya satkernya');
    }

    public function testEksporMemuatSemuaBaris(): void
    {
        $berkas = (new LayananDashboardService())->ekspor($this->admin, ['format' => 'csv']);
        $baris  = array_values(array_filter(explode("\n", str_replace("\r", '', $berkas['isi']))));
        $this->assertCount(16, $baris, 'header + 15 baris');
    }

    /**
     * Setiap ukuran halaman: gabungan halaman = urutan acuan, total sama, halaman di luar jangkauan kosong.
     *
     * @param array<string, string>         $filter
     * @param list<array{0: string, 1: int}> $acuan
     */
    private function assertSama(AuthContext $auth, array $filter, array $acuan): void
    {
        $label = json_encode($filter);

        foreach ([1, 2, 4, 7, 15, 20] as $per) {
            $gabung = [];
            $jumlah = max(1, (int) ceil(count($acuan) / $per));

            for ($hal = 1; $hal <= $jumlah + 1; $hal++) {
                $hasil = $this->dasbor($auth, $filter + ['per_page' => (string) $per, 'page' => (string) $hal]);
                $this->assertSame(count($acuan), $hasil['total'], "total {$label} per {$per} hal {$hal}");
                $this->assertSame(array_slice($acuan, ($hal - 1) * $per, $per), $this->kunci($hasil['items']), "urutan {$label} per {$per} hal {$hal}");
                $gabung = [...$gabung, ...$this->kunci($hasil['items'])];
            }

            $this->assertSame($acuan, $gabung, "gabungan halaman {$label} per {$per}");
        }
    }

    /**
     * Kueri lama (sebelum CR-331), role 1 tanpa filter: UNION penuh lalu urut.
     *
     * @return list<array{0: string, 1: int}>
     */
    private function kunciLama(): array
    {
        $cabang = [];

        foreach (self::TABEL as $jenis => [$tabel, $pk]) {
            $cabang[] = "(SELECT '{$jenis}' AS jenis, x.{$pk} AS id, x.created_at FROM {$this->db->prefixTable($tabel)} x)";
        }

        $rows = $this->db->query('SELECT u.* FROM (' . implode(' UNION ALL ', $cabang) . ') u ORDER BY u.created_at DESC, u.jenis ASC, u.id DESC')->getResultArray();

        return array_map(static fn (array $r): array => [(string) $r['jenis'], (int) $r['id']], $rows);
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return list<array{0: string, 1: int}>
     */
    private function kunci(array $items): array
    {
        return array_map(static fn (array $i): array => [(string) $i['jenis'], (int) $i['id']], $items);
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<string, mixed>
     */
    private function dasbor(AuthContext $auth, array $query = []): array
    {
        return (new LayananDashboardService())->status($auth, $query);
    }
}
