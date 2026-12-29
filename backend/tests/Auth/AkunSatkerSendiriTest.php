<?php

declare(strict_types=1);

namespace Tests\Auth;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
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

    /**
     * CR-359 (UAT O-01): yang mengelola akun = admin satker jabatan saat ini, bukan satker lama yang tercatat di akun.
     */
    public function testAkunPegawaiPindahSatkerDikelolaSatkerBaru(): void
    {
        $keluar = $this->akunPegawai((string) $this->satker, null);
        $masuk  = $this->akunPegawai('999', $this->satker);
        $polos  = $this->akunPegawai((string) $this->satker, null);
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $polos['nip'])->update(['id_satker' => null]);
        $auth = $this->admin['auth'];

        $daftar = array_column($this->service()->list($auth, ['per_page' => 100])['items'], 'id_pengguna');
        $this->assertNotContains($keluar['id'], array_map('intval', $daftar));

        foreach ([$masuk['id'], $polos['id'], $this->admin['id_pengguna']] as $id) {
            $this->assertContains($id, array_map('intval', $daftar));
        }

        foreach ([
            fn () => $this->service()->get($auth, $keluar['id']),
            fn () => $this->service()->update($auth, $keluar['id'], ['password' => 'AkunBaru2026']),
            fn () => $this->service()->setStatus($auth, $keluar['id'], false),
            fn () => $this->service()->delete($auth, $keluar['id']),
        ] as $aksi) {
            $this->assertTerlarang($aksi);
        }
        $this->seeInDatabase('pengguna', ['id_pengguna' => $keluar['id'], 'status' => '1', 'deleted_at' => null]);

        // Form edit mengirim satker akun apa adanya.
        $this->service()->update($auth, $masuk['id'], ['name' => 'Pegawai Pindahan', 'id_satker' => '999']);
        $this->seeInDatabase('pengguna', ['id_pengguna' => $masuk['id'], 'name' => 'Pegawai Pindahan']);
    }

    /**
     * CR-359 (UAT O-02): unit akun menentukan lingkup aturan pejabat penyetuju cuti, jadi Admin Satker tidak mengubahnya.
     */
    public function testAdminSatkerTidakMengubahUnitAkun(): void
    {
        $sendiri = $this->admin['id_pengguna'];
        $unit    = (string) $this->db->table('pengguna')->where('id_pengguna', $sendiri)->get()->getRowArray()['id_unit'];

        $this->assertTerlarang(fn () => $this->service()->update($this->admin['auth'], $sendiri, ['id_unit' => '987']));
        $this->service()->update($this->admin['auth'], $sendiri, ['id_unit' => $unit, 'name' => 'Admin Uji']);
        $this->assertSame($unit, (string) $this->db->table('pengguna')->where('id_pengguna', $sendiri)->get()->getRowArray()['id_unit']);

        $nip = $this->buatPejabat(null)['nip'];
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $nip)->update(['id_satker' => $this->satker]);
        $this->assertTerlarang(fn () => $this->service()->create($this->admin['auth'], ['id_unit' => '987'] + $this->isian($nip)));
    }

    public function testSatkerHarusDiBawahUnitYangDipilih(): void
    {
        $super  = $this->buatPemohon(Role::SUPER_ADMIN)['auth'];
        $akun   = $this->akunPegawai((string) $this->satker, null);
        $satker = $this->db->table('satker')->where('id_unit >', 0)->get()->getRowArray();
        $isi    = ['id_satker' => (string) $satker['id_satker']];

        try {
            $this->service()->update($super, $akun['id'], $isi + ['id_unit' => (string) ($satker['id_unit'] + 5000)]);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame(['id_satker' => ['Satker tidak berada di unit yang dipilih.']], $e->getErrors());
        }
        $this->service()->update($super, $akun['id'], $isi + ['id_unit' => (string) $satker['id_unit']]);
        $this->seeInDatabase('pengguna', ['id_pengguna' => $akun['id']] + $isi);
    }

    /**
     * @return array{id: int, nip: string}
     */
    private function akunPegawai(string $satkerAkun, ?int $satkerJabatan): array
    {
        $pejabat = $this->buatPejabat(Role::PEGAWAI);
        $this->db->table('pengguna')->where('id_pengguna', $pejabat['id_pengguna'])->update(['id_satker' => $satkerAkun]);

        if ($satkerJabatan !== null) {
            $this->db->table('pegawai_mutasi_jabatan')->where('nip', $pejabat['nip'])->update(['id_satker' => $satkerJabatan]);
        }

        return ['id' => (int) $pejabat['id_pengguna'], 'nip' => $pejabat['nip']];
    }

    private function assertTerlarang(callable $aksi): void
    {
        try {
            $aksi();
            $this->fail('Seharusnya 403.');
        } catch (ForbiddenException) {
            $this->addToAssertionCount(1);
        }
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
