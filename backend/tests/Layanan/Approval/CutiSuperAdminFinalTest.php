<?php

declare(strict_types=1);

namespace Tests\Layanan\Approval;

use App\Exceptions\ValidationException;
use App\Interfaces\Layanan\TokenSuratCutiInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Layanan\Cuti\CutiService;
use App\Libraries\Layanan\Cuti\EsignCutiService;
use App\Libraries\Layanan\Cuti\SuratCutiService;
use App\Libraries\Layanan\Cuti\TteAtasNama;
use App\Libraries\Layanan\Cuti\VerifikasiSuratCutiService;
use Tests\Support\Database\Seeds\MasterDataSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Layanan\EsignUjiTrait;

/**
 * CR-297 (diminta Horii, keputusan K-3; menyimpang dari legacy) — persetujuan Super Admin atas nama langsung final tanpa
 * approval lanjutan, dan surat cuti yang difinalkan Super Admin ditandatangani Atasan Langsung (AL kosong → PyB):
 * - setujui di status 0 (tahap AL) dan status 3 (tahap PyB) → status 1, efek final (saldo), audit atas nama tercatat;
 * - penanda tangan = AL: aksi `esign` milik AL (bukan PyB), TTE atas nama memakai identitas AL, tag koordinat TTE di kotak
 *   AL surat, verifikasi publik menampilkan nama AL;
 * - AL kosong (langkah tunggal) → penanda tangan PyB; alur pejabat sendiri (AL → PyB) tetap PyB.
 *
 * @internal
 */
final class CutiSuperAdminFinalTest extends DatabaseTestCase
{
    use EsignUjiTrait;

    private const NIK_AL = '3171000000000297';

    protected $seed = MasterDataSeeder::class;

    /**
     * Cuti dua langkah lewat alur nyata: AL role $roleAl, PyB role $rolePyb (4 = tak terjangkau).
     *
     * @return array{id: int, a: array<string, mixed>, admin: array<string, mixed>}
     */
    private function ajukan(int $roleAl, int $rolePyb): array
    {
        $a     = $this->buatAlurDuaLangkah($roleAl, $rolePyb);
        $admin = $this->buatPemohon(1);
        $this->buatSaldo($a['pemohon']['nip'], 2026);
        $this->db->table('pegawai')->where('nip', $a['al']['nip'])->update(['nik' => self::NIK_AL]);
        $id = (int) $this->cutiService()->tambah($a['pemohon']['auth'], $this->isianCuti($a['al']['nip'], $a['pyb']['nip']), null)['id_riwayat_cuti'];

        return ['id' => $id, 'a' => $a, 'admin' => $admin];
    }

    /**
     * @return array<string, mixed>
     */
    private function baris(int $id): array
    {
        return (array) $this->cutiService()->ambil($id);
    }

    /**
     * @return array<string, bool>
     */
    private function aksi(?AuthContext $auth, int $id): array
    {
        $this->assertNotNull($auth);

        return $this->cutiService()->itemDetail($auth, $this->baris($id))['aksi'];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function auditAtasNama(int $id): array
    {
        $hasil = [];

        foreach ($this->db->table('audit_logs')->where(['entity' => 'riwayat_cuti', 'entity_id' => (string) $id])->orderBy('id_log', 'ASC')->get()->getResultArray() as $r) {
            $after = json_decode((string) $r['after_json'], true);

            if (is_array($after) && ($after['jenis_audit'] ?? null) === 'cuti.process_atas_nama') {
                $hasil[] = $after + ['_actor' => $r['id_pengguna_actor']];
            }
        }

        return $hasil;
    }

    private function ttdDiKotakAl(int $id): bool
    {
        $m = new \ReflectionMethod(SuratCutiService::class, 'ttdDiKotakAl');

        return (bool) $m->invoke(new SuratCutiService($this->db, $this->lampiranUji), $this->baris($id));
    }

    private function namaVerifikasi(int $id): ?string
    {
        $token = bin2hex(random_bytes(32));
        $svc   = new VerifikasiSuratCutiService(new class ([$token => $id]) implements TokenSuratCutiInterface {
            /** @param array<string, int> $aktif */
            public function __construct(private readonly array $aktif)
            {
            }

            public function idCutiAktif(string $tokenMentah): ?int
            {
                return $this->aktif[$tokenMentah] ?? null;
            }
        }, new SuratCutiService($this->db, $this->lampiranUji), $this->db);

        return $svc->verifikasi($token)['penanda_tangan'];
    }

    public function testSetujuiStatus0LangsungFinalAuditDanPenandaTanganAl(): void
    {
        // AL tak terjangkau (role 4), PyB terjangkau: dulu Super Admin hanya meneruskan ke PyB (status 3).
        ['id' => $id, 'a' => $a, 'admin' => $admin] = $this->ajukan(4, 2);

        $hasil = $this->approvalService()->process($admin['auth'], $id, ['aksi' => 'setujui', 'atas_nama' => true, 'reason_note' => 'Atasan cuti panjang']);

        $this->assertSame(1, (int) $hasil['status']);
        $this->seeInDatabase('riwayat_cuti', ['id_riwayat_cuti' => $id, 'status' => 1, 'status_al' => 1, 'status_pyb' => 0, 'approved_by' => $admin['id_pengguna']]);
        $this->seeInDatabase('pegawai_sisa_cuti', ['nip' => $a['pemohon']['nip'], 'sisa_cuti_n2' => 3]);

        $audit = $this->auditAtasNama($id);
        $this->assertCount(1, $audit);
        $this->assertSame(['setujui', 'al', 1, true, 'Atasan cuti panjang', $a['al']['nip']], [$audit[0]['aksi'], $audit[0]['tahap'], $audit[0]['status'], $audit[0]['langsung_final'], $audit[0]['reason_note'], $audit[0]['nip_approver']]);
        $this->assertSame((int) $admin['id_pengguna'], (int) $audit[0]['_actor']);

        // Tanpa approval lanjutan: PyB tidak punya aksi proses, dan memproses ulang ditolak.
        $this->assertFalse($this->aksi($a['pyb']['auth'], $id)['proses']);

        try {
            $this->approvalService()->process($a['pyb']['auth'], $id, ['aksi' => 'setujui']);
            $this->fail('cuti final tidak boleh diproses PyB');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->getErrors());
        }

        // K-3: penanda tangan Atasan Langsung.
        $baris = $this->baris($id);
        $this->assertTrue(TteAtasNama::finalAtasNama($this->db, $baris));
        $this->assertSame($a['al']['nip'], EsignCutiService::penandaTanganCuti($this->db, $baris));
        $this->assertTrue($this->aksi($a['al']['auth'], $id)['esign'], 'AL pemilik tugas TTE');
        $this->assertFalse($this->aksi($a['pyb']['auth'], $id)['esign'], 'PyB bukan penanda tangan');
        $this->assertTrue($this->aksi($admin['auth'], $id)['esign_atas_nama']);
        $this->assertTrue($this->ttdDiKotakAl($id), 'tag TTE di kotak AL');
        $this->assertSame('Atasan Uji', $this->namaVerifikasiDenganNama($id));
    }

    public function testSetujuiStatus3OlehSuperAdminFinalDanTteAtasNamaMemakaiIdentitasAl(): void
    {
        // AL terjangkau menyetujui sendiri → 3; PyB tak terjangkau → Super Admin atas nama → final.
        ['id' => $id, 'a' => $a, 'admin' => $admin] = $this->ajukan(2, 4);
        $svc                                        = $this->approvalService();

        $this->assertSame(3, (int) $svc->process($a['al']['auth'], $id, ['aksi' => 'setujui'])['status']);
        $hasil = $svc->process($admin['auth'], $id, ['aksi' => 'setujui', 'atas_nama' => true, 'reason_note' => 'PyB tidak punya akses']);

        $this->assertSame(1, (int) $hasil['status']);
        $this->seeInDatabase('riwayat_cuti', ['id_riwayat_cuti' => $id, 'status' => 1, 'status_al' => 1, 'status_pyb' => 1]);
        $audit = $this->auditAtasNama($id);
        $this->assertSame(['pyb', 1, true], [$audit[0]['tahap'], $audit[0]['status'], $audit[0]['langsung_final']]);

        $this->assertSame($a['al']['nip'], EsignCutiService::penandaTanganCuti($this->db, $this->baris($id)));
        $this->assertTrue($this->ttdDiKotakAl($id));

        // TTE atas nama oleh Super Admin: identitas gateway = AL.
        $this->esignService()->terbitkan($admin['auth'], $id, ['passphrase' => self::PASSPHRASE_UJI, 'atas_nama' => true], null, null);
        $this->assertCount(1, $this->lampiranUji->daftar($a['pemohon']['nip'], CutiService::ID_SURAT_TTE, $id));
        $hist = $this->db->table('esign_hist')->where('id_rw', $id)->get()->getResultArray();
        $this->assertSame([['1', $a['al']['nip'], self::NIK_AL]], array_map(static fn (array $h): array => [$h['status'], $h['nip'], $h['nik']], $hist));
    }

    public function testAlKosongPenandaTanganPyb(): void
    {
        // Langkah tunggal tanpa AL: PyB tak terjangkau → Super Admin atas nama → final; penanda tangan PyB.
        $pemohon = $this->buatPemohon(2);
        $pyb     = $this->buatPejabat(4);
        $admin   = $this->buatPemohon(1);
        $this->buatSaldo($pemohon['nip'], 2026);
        $id = $this->buatBarisCuti($pemohon['nip'], [
            'nip_atasan_langsung' => null, 'nama_atasan_langsung' => null,
            'nip_yang_menyetujui' => $pyb['nip'], 'nama_yang_menyetujui' => 'Pejabat Uji', 'jabatan_yang_menyetujui' => 'Karo',
        ]);

        $this->assertSame(1, (int) $this->approvalService()->process($admin['auth'], $id, ['aksi' => 'setujui', 'atas_nama' => true, 'reason_note' => 'PyB nonaktif'])['status']);

        $baris = $this->baris($id);
        $this->assertTrue(TteAtasNama::finalAtasNama($this->db, $baris));
        $this->assertSame($pyb['nip'], EsignCutiService::penandaTanganCuti($this->db, $baris));
        $this->assertFalse($this->ttdDiKotakAl($id), 'tag TTE tetap di kotak PyB');
        $this->assertSame('Pejabat Uji', $this->namaVerifikasi($id));
    }

    public function testAlurNormalOlehPejabatTetapPenandaTanganPyb(): void
    {
        ['id' => $id, 'a' => $a] = $this->ajukan(2, 2);
        $svc                     = $this->approvalService();

        $this->assertSame(3, (int) $svc->process($a['al']['auth'], $id, ['aksi' => 'setujui'])['status']);
        $this->assertSame(1, (int) $svc->process($a['pyb']['auth'], $id, ['aksi' => 'setujui'])['status']);

        $baris = $this->baris($id);
        $this->assertSame([], $this->auditAtasNama($id));
        $this->assertFalse(TteAtasNama::finalAtasNama($this->db, $baris));
        $this->assertSame($a['pyb']['nip'], EsignCutiService::penandaTanganCuti($this->db, $baris));
        $this->assertTrue($this->aksi($a['pyb']['auth'], $id)['esign']);
        $this->assertFalse($this->aksi($a['al']['auth'], $id)['esign']);
        $this->assertFalse($this->ttdDiKotakAl($id));
    }

    public function testTolakSuperAdminDiStatus0LangsungFinalTanpaTte(): void
    {
        ['id' => $id, 'a' => $a, 'admin' => $admin] = $this->ajukan(4, 2);

        $hasil = $this->approvalService()->process($admin['auth'], $id, ['aksi' => 'tolak', 'atas_nama' => true, 'reason_note' => 'Tidak memenuhi syarat']);

        $this->assertSame(2, (int) $hasil['status']);
        $this->assertSame([2, true], [$this->auditAtasNama($id)[0]['status'], $this->auditAtasNama($id)[0]['langsung_final']]);
        $this->assertFalse($this->aksi($a['pyb']['auth'], $id)['proses']);
        $this->assertFalse($this->aksi($a['al']['auth'], $id)['esign']);
        $this->assertFalse($this->aksi($admin['auth'], $id)['esign_atas_nama']);
    }

    public function testTemplatSuratMemindahkanTagTteKeKotakAl(): void
    {
        ['id' => $id] = $this->cutiFinal();
        $baris        = $this->baris($id);

        foreach ([[true, 'Atasan Uji'], [false, 'Pejabat Uji']] as [$ttdAl, $namaDiTag]) {
            $html = view('pdf/surat_cuti', ['dataset' => $baris, 'tglSurat' => '2026-11-02', 'qr' => '', 'ttdAl' => $ttdAl], ['saveData' => false]);
            $this->assertSame(1, substr_count($html, '##'), 'tepat satu tag koordinat');
            $this->assertMatchesRegularExpression('/##<\/div>.{0,120}?' . $namaDiTag . '/s', $html);
        }
    }

    /**
     * Nama penanda tangan di verifikasi publik sebelum TTE; baris uji diberi nama AL/PyB yang dapat dibedakan.
     */
    private function namaVerifikasiDenganNama(int $id): ?string
    {
        $this->db->table('riwayat_cuti')->where('id_riwayat_cuti', $id)->update(['nama_atasan_langsung' => 'Atasan Uji', 'nama_yang_menyetujui' => 'Pejabat Uji']);

        return $this->namaVerifikasi($id);
    }
}
