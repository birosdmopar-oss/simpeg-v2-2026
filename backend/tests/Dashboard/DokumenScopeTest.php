<?php

declare(strict_types=1);

namespace Tests\Dashboard;

use App\Constants\Role;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\Dashboard\DokumenUjiTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * F-09 scope (MAKE-037, PRD §7.2.11 DokumenScopeTest, F7-22): Admin Satker hanya satker/unit akun pada JSON, PDF,
 * XLSX (lingkup di audit), lingkup lain → 403; role 1/4/5/8 lintas satker.
 * CR-223 (putusan Horii 03-12 + 08-12 opsi (a), legacy `hr/Document.php` userAuth): DUK, Nominatif, Baperjakat hanya role
 * 1, 4, 5, 8; Proyeksi Pensiun 1, 3, 4, 5, 8 — sehingga lingkup Admin Satker diuji pada Pensiun.
 *
 * @internal
 */
final class DokumenScopeTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use DokumenUjiTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;

    protected $seed = AuthSeeder::class;

    private const BASE = 'api/v1/dokumen';

    private string $nipA1;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        $this->pasangCacheUji();
        $this->pasangThrottlerUji();
        $this->siapkanMasterDokumen();

        $this->nipA1 = $this->pegawaiDokumen('A1', ['nama' => 'Adi', 'jenis' => 1, 'lahir' => '1980-01-01', 'pangkat' => 'III/a']);
        $this->pegawaiDokumen('A1', ['nama' => 'Ani', 'jenis' => 1, 'lahir' => '1982-01-01', 'pangkat' => 'IV/a']);
        $this->pegawaiDokumen('A2', ['nama' => 'Bayu', 'jenis' => 1, 'lahir' => '1984-01-01', 'pangkat' => 'III/a']);
        $this->pegawaiDokumen('B1', ['nama' => 'Cici', 'jenis' => 1, 'lahir' => '1986-01-01', 'pangkat' => 'II/a']);
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        Services::reset(true);
        parent::tearDown();
    }

    public function testAdminSatkerHanyaSatkernyaPadaPensiun(): void
    {
        $bearer = $this->bearerAkun($this->buatAkunUntuk($this->nipA1, Role::ADMIN_SATKER));
        $h      = ['Authorization' => $bearer];

        $pensiun = $this->dataDokumen($this->withHeaders($h)->get(self::BASE . '/pensiun'));
        $this->assertSame(['satker', $this->satker['A1']], [$pensiun['lingkup']['tipe'], $pensiun['lingkup']['id']]);

        $this->withHeaders($h)->get(self::BASE . '/pensiun', ['lingkup' => 'kementerian'])->assertStatus(403);
        $this->withHeaders($h)->get(self::BASE . '/pensiun', ['lingkup' => 'unit', 'id' => (string) $this->unit['A']])->assertStatus(403);
        $this->withHeaders($h)->get(self::BASE . '/pensiun/pdf', ['lingkup' => 'satker', 'id' => (string) $this->satker['A2']])->assertStatus(403);
        $this->withHeaders($h)->get(self::BASE . '/pensiun/xlsx')->assertStatus(200);

        $after = json_decode((string) $this->auditUnduhan('pensiun')[0]['after_json'], true);
        $this->assertSame(['satker', $this->satker['A1']], [$after['lingkup'], $after['id']]);
    }

    public function testAdminUnitTanpaSatkerMelihatSeluruhUnitPadaPensiun(): void
    {
        $bearer = $this->bearerAkun($this->buatAkunUntuk($this->nipA1, Role::ADMIN_SATKER, ['id_satker' => null, 'id_unit' => (string) $this->unit['A']]));
        $h      = ['Authorization' => $bearer];

        $this->assertSame('unit', $this->dataDokumen($this->withHeaders($h)->get(self::BASE . '/pensiun'))['lingkup']['tipe']);
        $this->withHeaders($h)->get(self::BASE . '/pensiun', ['lingkup' => 'satker', 'id' => (string) $this->satker['A2']])->assertStatus(200);
        $this->withHeaders($h)->get(self::BASE . '/pensiun', ['lingkup' => 'satker', 'id' => (string) $this->satker['B1']])->assertStatus(403);
        $this->withHeaders($h)->get(self::BASE . '/pensiun', ['lingkup' => 'kementerian'])->assertStatus(403);
    }

    /**
     * CR-223: matriks role × jenis untuk daftar, PDF, XLSX, dan POST Baperjakat (200/403). Admin Satker yang ditolak juga
     * tidak meninggalkan audit unduhan.
     */
    public function testMatriksRolePerJenis(): void
    {
        $boleh = [
            'duk'        => [Role::SUPER_ADMIN, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN],
            'nominatif'  => [Role::SUPER_ADMIN, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN],
            'pensiun'    => [Role::SUPER_ADMIN, Role::ADMIN_SATKER, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN],
            'baperjakat' => [Role::SUPER_ADMIN, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN],
        ];
        $satker = ['lingkup' => 'satker', 'id' => (string) $this->satker['A1']];

        foreach (Role::all() as $role) {
            // Satu akun per NIP: akun uji per role di satker A1 (lingkup Admin Satker = A1).
            $h = ['Authorization' => $this->bearerAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($this->satker['A1']), $role))];

            foreach ($boleh as $jenis => $roles) {
                $harap = in_array($role, $roles, true) ? 200 : 403;
                $label = "role {$role} {$jenis}";
                $this->pasangThrottlerUji();
                $this->withHeaders($h)->get(self::BASE . "/{$jenis}")->assertStatus($harap);

                if ($jenis === 'baperjakat') {
                    foreach (['xlsx', 'pdf'] as $format) {
                        $this->assertSame($harap, $this->withHeaders($h)->withBodyFormat('json')->post(self::BASE . "/baperjakat/{$format}", ['nip' => [$this->nipA1], 'judul' => 'X'])->response()->getStatusCode(), "{$label} POST {$format}");
                    }

                    continue;
                }

                $this->assertSame($harap, $this->withHeaders($h)->get(self::BASE . "/{$jenis}/xlsx")->response()->getStatusCode(), "{$label} xlsx");
                $this->assertSame($harap, $this->withHeaders($h)->get(self::BASE . "/{$jenis}/pdf", $role === Role::ADMIN_SATKER ? [] : $satker)->response()->getStatusCode(), "{$label} pdf");
            }
        }

        // Unduhan tercatat hanya untuk role yang berhak (4 role × XLSX + PDF); yang ditolak 403 tidak meninggalkan audit.
        $this->assertCount(8, $this->auditUnduhan('duk'));
        $this->assertCount(8, $this->auditUnduhan('baperjakat'));
    }

    public function testRoleLintasSatkerMelihatSemua(): void
    {
        foreach ([Role::SUPER_ADMIN, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN] as $role) {
            $this->assertSame(4, $this->dataDokumen($this->asRole($role)->get(self::BASE . '/duk'))['total'], "role {$role}");
        }

        $this->asRole(Role::PEGAWAI)->get(self::BASE . '/duk')->assertStatus(403);
    }
}
