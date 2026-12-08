<?php

declare(strict_types=1);

namespace Tests\Dashboard;

use App\Constants\Role;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Pdf\KopDokumen;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\Dashboard\StatistikUjiTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * CR-238 kop halaman cetak Laporan: `GET api/v1/statistik/kop` — role & lingkup sama dengan statistik, isi = sumber kop PDF
 * statistik (`KopDokumen::html`), logo data-URI tanpa path server. Data sintetis.
 *
 * @internal
 */
final class StatistikKopTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;
    use StatistikUjiTrait;

    protected $seed = AuthSeeder::class;

    private const URL = 'api/v1/statistik/kop';

    private string $nipA1 = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        $this->pasangCacheUji();
        $this->siapkanMasterStatistik();
        $this->nipA1 = $this->pegawaiStatistik('A1', ['lahir' => date('Y-m-d', strtotime(TanggalBisnis::hariIni() . ' -40 years'))]);
        $this->db->table('satker')->where('id_satker', $this->satker['A1'])->update(['alamat_pdf_header' => 'Jl. Contoh Satu No. 1<br>Kota Contoh']);
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        Services::reset(true);
        parent::tearDown();
    }

    public function testKementerianTanpaBaris2DanLogoDataUri(): void
    {
        $data = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::URL));

        $this->assertSame('kementerian', $data['lingkup']['tipe']);
        $this->assertNotSame('', $data['kop']['baris1']);
        $this->assertSame(mb_strtoupper($data['kop']['baris1']), $data['kop']['baris1']);
        $this->assertSame('', $data['kop']['baris2']);
        $this->assertStringStartsWith('data:image/', (string) $data['kop']['logo_kiri']);
        $this->assertStringStartsWith('data:image/', (string) $data['kop']['logo_kanan']);

        $json = json_encode($data, JSON_UNESCAPED_SLASHES);
        $this->assertStringNotContainsString('Assets/Kop', (string) $json, 'tanpa path server');
        $this->assertDoesNotMatchRegularExpression('#[A-Za-z]:\\\\|/var/|/home/#', (string) $json);
    }

    public function testLingkupSatkerDanUnitSamaDenganKopPdf(): void
    {
        $satker = $this->dataStatistik($this->asRole(Role::PIMPINAN)->get(self::URL, ['lingkup' => 'satker', 'id' => (string) $this->satker['A1']]))['kop'];
        $this->assertSame('SATKER A1', $satker['baris2']);
        $this->assertSame(['Jl. Contoh Satu No. 1', 'Kota Contoh'], $satker['alamat'], 'alamat satker, <br> → baris');

        // Sumber sama dengan kop PDF: setiap teks data muncul di HTML kop yang dicetak.
        $html = KopDokumen::html(null, $this->satker['A1'], $this->db, true);
        $this->assertStringContainsString(esc($satker['baris1']), $html);
        $this->assertStringContainsString(esc($satker['baris2']), $html);

        foreach ($satker['alamat'] as $baris) {
            $this->assertStringContainsString(esc($baris), $html);
        }

        $unit = $this->dataStatistik($this->asRole(Role::MENTERI)->get(self::URL, ['lingkup' => 'unit', 'id' => (string) $this->unit['A']]))['kop'];
        $this->assertSame('UNIT A', $unit['baris2']);
        $this->assertStringContainsString(esc($unit['baris2']), KopDokumen::html($this->unit['A'], null, $this->db, true));
    }

    public function testRoleDanLingkupAdminSatker(): void
    {
        foreach ([Role::PEGAWAI, Role::PTT, Role::PPPK] as $role) {
            $this->asRole($role)->get(self::URL)->assertStatus(403);
        }

        $this->asRole(Role::SUPER_ADMIN)->get(self::URL, ['lingkup' => 'satker', 'id' => '999999'])->assertStatus(404);
        $this->asRole(Role::SUPER_ADMIN)->get(self::URL, ['lingkup' => 'x'])->assertStatus(422);

        $bearer = $this->bearerAkun($this->buatAkunUntuk($this->nipA1, Role::ADMIN_SATKER));
        $data   = $this->dataStatistik($this->withHeaders(['Authorization' => $bearer])->get(self::URL));
        $this->assertSame(['tipe' => 'satker', 'id' => $this->satker['A1']], ['tipe' => $data['lingkup']['tipe'], 'id' => $data['lingkup']['id']]);
        $this->assertSame('SATKER A1', $data['kop']['baris2']);

        foreach ([['lingkup' => 'kementerian'], ['lingkup' => 'satker', 'id' => (string) $this->satker['B1']], ['lingkup' => 'unit', 'id' => (string) $this->unit['A']]] as $q) {
            $this->withHeaders(['Authorization' => $bearer])->get(self::URL, $q)->assertStatus(403);
        }
    }
}
