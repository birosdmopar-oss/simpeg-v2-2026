<?php

declare(strict_types=1);

namespace Tests\Layanan\Ib;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\ValidationException;
use App\Libraries\Layanan\Ib\IbService;
use App\Libraries\Layanan\PetugasLayananService;
use App\Libraries\Layanan\Studi\AturanStudi;
use App\Libraries\Layanan\Studi\BerkasStudi;
use Closure;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\LayananStudiUjiTrait;

/**
 * C-08 Izin Belajar CRUD (PRD Fase 4 §5.3, §6.8.1; AC-08.1, AC-08.2): role 2/7 diri sendiri, role 1/3 input admin (3
 * lingkup) dengan berkas berfungsi (IB-01); status selalu 0 (role 1 status 1 → 422); tiga slot berkas wajib semua role
 * termasuk role 1; tanpa slot `file_3`; slot dari kolom impor lolos; hak ubah/hapus sama TB; hapus fisik + berkas.
 *
 * @internal
 */
final class IbCrudTest extends DatabaseTestCase
{
    use LayananStudiUjiTrait;

    protected $seed = MasterDataSeeder::class;

    private const IB = AturanStudi::JENIS_IB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanLayananStudi();
    }

    protected function tearDown(): void
    {
        $this->bersihkanLayananStudi();
        parent::tearDown();
    }

    public function testPnsMengajukanDenganTigaBerkasStatus0(): void
    {
        [$nip, $auth] = $this->aktorStudi(Role::PEGAWAI);

        $ib = (new IbService())->tambah($auth, $this->isianStudi(), $this->berkasSemuaSlot(self::IB));

        $this->assertSame([$nip, 0, 'Menunggu PIC'], [$ib['nip'], (int) $ib['status'], $ib['label_status']]);
        $this->assertSame(['file_1', 'file_2', 'file_sp'], $this->tagLampiran(BerkasStudi::KODE_IB, (int) $ib['id_riwayat_ib']));
        $this->assertArrayNotHasKey('status_penuh', $ib, 'IB tanpa efek presensi');
        $this->assertArrayNotHasKey('perpanjangan', $ib);
    }

    public function testInputAdminSelaluStatus0DanBerkasWajib(): void
    {
        [$nip]  = $this->aktorStudi(Role::PEGAWAI);
        [, $su] = $this->aktorStudi(Role::SUPER_ADMIN);

        $this->assertSame(['file_1', 'file_2', 'file_sp'], $this->kunci(fn () => (new IbService())->tambah($su, $this->isianStudi(['nip' => $nip]), [])), 'role 1 tidak dibebaskan [K L_ib.php:705]');
        $this->assertSame(['status'], $this->kunci(fn () => (new IbService())->tambah($su, $this->isianStudi(['nip' => $nip, 'status' => '1']), $this->berkasSemuaSlot(self::IB))));

        $ib = (new IbService())->tambah($su, $this->isianStudi(['nip' => $nip]), $this->berkasSemuaSlot(self::IB));
        $this->assertSame([$nip, 0], [$ib['nip'], (int) $ib['status']], 'input admin berfungsi dengan berkas (IB-01)');
    }

    /** CR-404 (putusan Horii 28-12): hanya PNS; Admin Satker dan PPPK tidak mengajukan. */
    public function testHanyaPnsYangDapatMengajukan(): void
    {
        $idSatker     = $this->buatSatker();
        [, $admin]    = $this->aktorStudi(Role::ADMIN_SATKER, [], $idSatker);
        [$pns]        = $this->aktorStudi(Role::PEGAWAI, [], $idSatker);
        [$pppk, $a7]  = $this->aktorStudi(Role::PPPK, ['id_jenis_pegawai' => 6]);
        [, $bukanPns] = $this->aktorStudi(Role::PEGAWAI, ['id_jenis_pegawai' => 6]);
        [, $su]       = $this->aktorStudi(Role::SUPER_ADMIN);
        $svc          = new IbService();

        foreach ([$su, $bukanPns] as $auth) {
            $this->assertSame(['nip'], $this->kunci(fn () => $svc->tambah($auth, $this->isianStudi(['nip' => $pppk]), $this->berkasSemuaSlot(self::IB))));
        }

        foreach ([$admin, $a7] as $auth) {
            $this->assertFalse($svc->bolehMengajukan($auth));

            try {
                $svc->tambah($auth, $this->isianStudi(['nip' => $pns]), $this->berkasSemuaSlot(self::IB));
                $this->fail('Seharusnya 403');
            } catch (ForbiddenException) {
            }
        }

        $this->assertSame(0, $this->db->table('riwayat_ib')->countAllResults());
    }

    /** CR-404: pengajuan lama PPPK tetap terbaca oleh pemiliknya. */
    public function testPengajuanLamaPppkTetapTerlihat(): void
    {
        [$nip, $auth] = $this->aktorStudi(Role::PEGAWAI);
        $id           = (int) (new IbService())->tambah($auth, $this->isianStudi(), $this->berkasSemuaSlot(self::IB))['id_riwayat_ib'];
        [$pppk, $a7]  = $this->aktorStudi(Role::PPPK, ['id_jenis_pegawai' => 6]);
        $this->db->table('riwayat_ib')->where('id_riwayat_ib', $id)->update(['nip' => $pppk]);

        $daftar = (new IbService())->daftar($a7, []);
        $this->assertSame([1, false], [$daftar['total'], $daftar['can_create']]);
        $this->assertSame($pppk, (new IbService())->detail($a7, $id)['nip']);

        // Super Admin tetap bisa membuka form ubah pengajuan lama itu, tetapi tidak membuat yang baru untuk non-PNS.
        [, $su] = $this->aktorStudi(Role::SUPER_ADMIN);
        $opsi   = (new IbService())->opsi($su, $pppk);
        $this->assertSame([$pppk, false], [$opsi['pegawai']['nip'], $opsi['can_create']]);
        $this->assertTrue((new IbService())->opsi($su, $nip)['can_create']);
        $this->assertNotSame($nip, $pppk);
    }

    public function testSlotIbTanpaFile3DanSlotImporLolos(): void
    {
        [, $auth] = $this->aktorStudi(Role::PEGAWAI);
        $id       = (int) (new IbService())->tambah($auth, $this->isianStudi(), $this->berkasSemuaSlot(self::IB))['id_riwayat_ib'];

        $this->assertSame(['file_1', 'file_2', 'file_sp'], $this->tagLampiran(BerkasStudi::KODE_IB, $id));

        $this->db->table('document_attachment')->where('id_riwayat', BerkasStudi::KODE_IB)->where('id_entri', (string) $id)->where('tag', 'file_2')->delete();
        $this->assertSame(['file_2'], $this->kunci(fn () => (new IbService())->ubah($auth, $id, $this->isianStudi(), [])));

        $this->db->table('riwayat_ib')->where('id_riwayat_ib', $id)->update(['file_2' => 'arsip/ib/2.pdf']);
        $this->assertSame('Universitas Uji', (new IbService())->ubah($auth, $id, $this->isianStudi(), [])['institusi_pendidikan']);
    }

    /**
     * CR-254: kolom path berkas IB (impor legacy) dikirim sebagai boolean di daftar, detail, dan respons ubah.
     */
    public function testPathBerkasIbTidakKeluar(): void
    {
        [, $auth] = $this->aktorStudi(Role::PEGAWAI);
        $id       = (int) (new IbService())->tambah($auth, $this->isianStudi(), $this->berkasSemuaSlot(self::IB))['id_riwayat_ib'];
        $this->db->table('riwayat_ib')->where('id_riwayat_ib', $id)->update([
            'file_sp' => 'arsip/rahasia/sp.pdf', 'file_1' => null, 'sp_admin_deputi' => 'arsip/rahasia/deputi.pdf', 'file_surat_ib' => 'arsip/rahasia/surat.pdf',
        ]);

        $detail = (new IbService())->detail($auth, $id);
        $item   = (new IbService())->daftar($auth, [])['items'][0];
        $ubah   = (new IbService())->ubah($auth, $id, $this->isianStudi(), []);

        foreach ([$detail, $item, $ubah] as $r) {
            $this->assertSame([true, false, true, true], [$r['file_sp'], $r['file_1'], $r['sp_admin_deputi'], $r['file_surat_ib']]);
        }

        $this->assertStringNotContainsString('arsip/rahasia', (string) json_encode([$detail, $item, $ubah]));
    }

    public function testHapusMenghapusBerkas(): void
    {
        [, $auth] = $this->aktorStudi(Role::PEGAWAI);
        $id       = (int) (new IbService())->tambah($auth, $this->isianStudi(), $this->berkasSemuaSlot(self::IB))['id_riwayat_ib'];

        (new IbService())->hapus($auth, $id);

        $this->assertSame(0, $this->db->table('riwayat_ib')->where('id_riwayat_ib', $id)->countAllResults());
        $this->assertSame([], $this->tagLampiran(BerkasStudi::KODE_IB, $id));
    }

    /**
     * @return list<string>
     */
    private function kunci(Closure $aksi): array
    {
        try {
            $aksi();
        } catch (ValidationException $e) {
            $kunci = array_keys($e->getErrors() ?? []);
            sort($kunci);

            return $kunci;
        }

        $this->fail('Seharusnya 422');
    }

    public function testOpsiMemuatPenandaAdalahPicIb(): void
    {
        [, $auth]       = $this->aktorStudi(Role::PPPK);
        [$picNip, $pic] = $this->aktorStudi(Role::PPPK);
        $this->jadikanPic($picNip, PetugasLayananService::JENIS_IB);

        $this->assertFalse((new IbService())->opsi($auth, null)['adalah_pic']);
        $this->assertTrue((new IbService())->opsi($pic, null)['adalah_pic']);
    }
}
