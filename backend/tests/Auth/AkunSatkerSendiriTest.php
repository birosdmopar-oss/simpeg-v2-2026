<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Constants\Role;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Auth\UserService;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\CutiUjiTrait;

/**
 * CR-351 (UAT T-01) — Admin Satker membuat akun hanya untuk pegawai satkernya sendiri (jabatan saat ini). Pegawai satker
 * lain atau tanpa jabatan ditolak 422 di `nip`; Super Admin tidak dibatasi.
 *
 * @internal
 */
final class AkunSatkerSendiriTest extends DatabaseTestCase
{
    use CutiUjiTrait;

    protected $seed = MasterDataSeeder::class;

    /** @var array{auth: AuthContext, id_pengguna: int} */
    private array $admin;

    private int $satker;

    protected function setUp(): void
    {
        parent::setUp();

        $admin        = $this->buatPejabat(Role::ADMIN_SATKER);
        $this->satker = (int) $this->db->table('pegawai_mutasi_jabatan')->where('nip', $admin['nip'])->get()->getRowArray()['id_satker'];
        $this->db->table('pengguna')->where('id_pengguna', $admin['id_pengguna'])->update(['id_satker' => (string) $this->satker]);
        $this->admin = ['auth' => $this->authUntukAkun((int) $admin['id_pengguna']), 'id_pengguna' => (int) $admin['id_pengguna']];
    }

    public function testPegawaiSatkerSendiriDibuatkanAkun(): void
    {
        $nip = $this->buatPejabat(null)['nip'];
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $nip)->update(['id_satker' => $this->satker]);

        $akun = $this->service()->create($this->admin['auth'], $this->isian($nip));

        $this->assertSame((string) $this->satker, (string) $akun['id_satker']);
        $this->seeInDatabase('pengguna', ['nip' => $nip, 'user_level' => Role::PEGAWAI]);
    }

    public function testPegawaiSatkerLainDitolakTanpaAkunTerbentuk(): void
    {
        $nip = $this->buatPejabat(null)['nip'];
        $this->seeInDatabase('pegawai_mutasi_jabatan', ['nip' => $nip, 'id_satker !=' => $this->satker]);

        $this->assertDitolak(fn () => $this->service()->create($this->admin['auth'], $this->isian($nip)));
        $this->dontSeeInDatabase('pengguna', ['nip' => $nip]);
    }

    public function testPegawaiTanpaJabatanDitolak(): void
    {
        $nip = $this->buatPejabat(null)['nip'];
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $nip)->delete();

        $this->assertDitolak(fn () => $this->service()->create($this->admin['auth'], $this->isian($nip)));
    }

    public function testMenautkanNipSatkerLainLewatUbahDitolak(): void
    {
        $nip = $this->buatPejabat(null)['nip'];
        $this->db->table('pengguna')->where('id_pengguna', $this->admin['id_pengguna'])->update(['nip' => null, 'name' => 'Admin Uji']);

        $this->assertDitolak(fn () => $this->service()->update($this->admin['auth'], $this->admin['id_pengguna'], ['nip' => $nip]));
        $this->seeInDatabase('pengguna', ['id_pengguna' => $this->admin['id_pengguna'], 'nip' => null]);
    }

    public function testSuperAdminTidakDibatasiSatker(): void
    {
        $super = $this->buatPemohon(Role::SUPER_ADMIN);
        $nip   = $this->buatPejabat(null)['nip'];

        $this->service()->create($super['auth'], $this->isian($nip));

        $this->seeInDatabase('pengguna', ['nip' => $nip]);
    }

    private function service(): UserService
    {
        return service('userService', false);
    }

    /**
     * @return array<string, mixed>
     */
    private function isian(string $nip): array
    {
        return ['nip' => $nip, 'password' => 'AkunBaru2026', 'user_level' => Role::PEGAWAI];
    }

    private function assertDitolak(callable $aksi): void
    {
        try {
            $aksi();
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame(['nip' => ['Pegawai ini bukan pegawai satker Anda.']], $e->getErrors());
        }
    }
}
