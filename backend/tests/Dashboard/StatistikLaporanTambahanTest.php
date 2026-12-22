<?php

declare(strict_types=1);

namespace Tests\Dashboard;

use App\Constants\Role;
use App\Libraries\Dashboard\Statistik\RenderStatistikPdf;
use App\Libraries\Dashboard\Statistik\StatistikService;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\Dashboard\StatistikUjiTrait;
use Tests\Support\Database\Seeds\AuthSeeder;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;
use ZipArchive;

/**
 * CR-224 Laporan tambahan (spesifikasi `0712_cr224_spesifikasi_laporan.md`, putusan Horii 08-12): Fungsional, Agama,
 * Kinerja (bulan berjalan, total termasuk nilai liar, persentase), Detil JF (pohon per nama, PNS/PPPK dari teks), PDF
 * hanya 8 jenis legacy, unduh semua 11 sheet, role & lingkup Admin Satker. Data sintetis.
 *
 * @internal
 */
final class StatistikLaporanTambahanTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use PegawaiFixtureTrait;
    use StatistikUjiTrait;

    protected $seed = AuthSeeder::class;

    private const BASE = 'api/v1/statistik';

    /** @var array<string, int> */
    private array $sgj = [];

    /** @var array<string, int> */
    private array $agamaUji = [];

    /** @var array<string, string> */
    private array $nip = [];

    /** @var array<string, int> */
    private array $jab = [];

    private string $lahir = '';

    private string $periodeId = 'PERIODE-UJI-CR224';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clearAuthState();
        $this->pasangCacheUji();
        $this->siapkanMasterStatistik();

        if ($this->db->table('group_jabatan')->where('id_group_jabatan', 2)->countAllResults() === 0) {
            $this->db->table('group_jabatan')->insert(['id_group_jabatan' => 2, 'group_jabatan' => 'Fungsional', 'status' => 1]);
        }

        // Disisipkan bukan urut nama: seri Fungsional wajib urut nama (K-2). Sub golongan nonaktif tidak jadi kolom.
        foreach (['Pranata Uji' => 1, 'Analis Uji' => 1, 'Nonaktif Uji' => 2] as $nama => $status) {
            $this->db->table('sub_group_jabatan')->insert(['id_group_jabatan' => 2, 'sub_group_jabatan' => $nama, 'status' => $status]);
            $this->sgj[$nama] = (int) $this->db->insertID();
        }

        foreach (['Agama Uji Satu' => 1, 'Agama Uji Dua' => 2] as $nama => $order) {
            $this->db->table('agama')->insert(['agama' => $nama, 'order' => $order, 'status' => 1]);
            $this->agamaUji[$nama] = (int) $this->db->insertID();
        }

        // Jabatan JF bernama sama di dua satker (A1, B1) → satu baris di Detil JF (kelompok per NAMA).
        $jab = [];

        foreach ([['A1', 'Pranata Uji', 'Pranata Komputer Ahli'], ['B1', 'Pranata Uji', 'Pranata Komputer Ahli'], ['A1', 'Analis Uji', 'Analis Kebijakan Ahli']] as [$sat, $sg, $nama]) {
            $this->db->table('jabatan')->insert(['id_group_jabatan' => 2, 'id_sub_group_jabatan' => $this->sgj[$sg], 'id_satker' => $this->satker[$sat], 'jabatan' => $nama, 'status' => 1]);
            $jab["{$sat}|{$nama}"] = (int) $this->db->insertID();
        }

        $this->jab   = $jab;
        $lahir       = date('Y-m-d', strtotime(TanggalBisnis::hariIni() . ' -40 years -100 days'));
        $this->lahir = $lahir;
        // A1: PNS Pranata, PPPK Pranata, PNS teks "CPNS" Analis, PNS Pranata subgol nonaktif; A2: PNS tanpa agama; B1: PNS Pranata.
        $this->nip['a'] = $this->jf('A1', 1, 'PNS', 'Pranata Uji', $jab['A1|Pranata Komputer Ahli'], 'Agama Uji Satu', $lahir);
        $this->nip['b'] = $this->jf('A1', 6, 'PPPK', 'Pranata Uji', $jab['A1|Pranata Komputer Ahli'], 'Agama Uji Dua', $lahir);
        $this->nip['c'] = $this->jf('A1', 1, 'CPNS', 'Analis Uji', $jab['A1|Analis Kebijakan Ahli'], 'Agama Uji Satu', $lahir);
        $this->nip['d'] = $this->jf('A1', 1, 'PNS', 'Nonaktif Uji', null, 'Agama Uji Satu', $lahir);
        $this->nip['e'] = $this->jf('A2', 1, 'PNS', null, null, null, $lahir);
        $this->nip['f'] = $this->jf('B1', 1, 'PNS', 'Pranata Uji', $jab['B1|Pranata Komputer Ahli'], 'Agama Uji Dua', $lahir);
        // PTT dan pegawai nonaktif tidak dihitung.
        $this->jf('A1', 2, 'PTT', 'Pranata Uji', $jab['A1|Pranata Komputer Ahli'], 'Agama Uji Satu', $lahir);
        $this->jf('A1', 1, 'PNS', 'Pranata Uji', $jab['A1|Pranata Komputer Ahli'], 'Agama Uji Satu', $lahir, 2);

        // Periode BKN bulan berjalan + periode manual (diabaikan).
        $hari = TanggalBisnis::hariIni();
        $this->db->table('bkn_periode_ekinper')->insertBatch([
            ['id' => 'SKPManualUji', 'nama' => 'Manual', 'tahun' => (int) substr($hari, 0, 4), 'bulan' => substr($hari, 5, 2), 'jenis_periode' => null, 'status' => 1],
            ['id' => $this->periodeId, 'nama' => 'Periode Uji', 'tahun' => (int) substr($hari, 0, 4), 'bulan' => substr($hari, 5, 2), 'jenis_periode' => null, 'status' => 1],
        ]);
        // Normalisasi beda huruf/spasi; nilai liar ikut total; SKP periode manual tidak dihitung.
        $this->skp($this->nip['a'], ' sangat baik ');
        $this->skp($this->nip['b'], 'BAIK');
        $this->skp($this->nip['c'], 'Istimewa');
        $this->skp($this->nip['f'], 'Butuh Perbaikan');
        $this->skp($this->nip['e'], 'KURANG', 'SKPManualUji');
    }

    protected function tearDown(): void
    {
        $this->clearAuthState();
        Services::reset(true);
        parent::tearDown();
    }

    private function jf(string $satker, int $jenis, string $teksJenis, ?string $sgj, ?int $idJabatan, ?string $agama, string $lahir, int $status = 1): string
    {
        $nip = $this->pegawaiStatistik($satker, ['jenis' => $jenis, 'lahir' => $lahir, 'status' => $status]);
        $this->db->table('pegawai')->where('nip', $nip)->update([
            'jenis_pegawai' => $teksJenis,
            'id_agama'      => $agama === null ? null : $this->agamaUji[$agama],
        ]);

        if ($sgj !== null) {
            $this->db->table('pegawai_mutasi_jabatan')->where('nip', $nip)->update([
                'id_group_jabatan'     => 2,
                'id_sub_group_jabatan' => $this->sgj[$sgj],
                'id_jabatan'           => $idJabatan,
            ]);
        }

        return $nip;
    }

    private function skp(string $nip, string $hasil, ?string $periode = null, string $skp = 'x', int $status = 1): void
    {
        $this->db->table('riwayat_skp_periodik')->insert([
            'id_pns' => 'pns-' . $nip, 'periode_id' => $periode ?? $this->periodeId, 'skp_id' => 'skp-' . $nip . '-' . ($periode ?? $skp),
            'nip'    => $nip, 'nama' => 'Pegawai Uji', 'hasil_akhir' => $hasil, 'status' => $status,
        ]);
    }

    public function testFungsionalSeriUrutNamaDanSubGolonganNonaktifTidakDihitung(): void
    {
        $data = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/fungsional'));

        $this->assertSame('Formasi Fungsional', $data['judul']);
        $this->assertSame(['Analis Uji', 'Pranata Uji'], array_column($data['seri'], 'label'), 'urut nama (K-2)');
        $f = static fn (int $id): string => 'f' . $id;
        $this->assertSame([$f($this->sgj['Analis Uji']) => 1, $f($this->sgj['Pranata Uji']) => 2], $this->nilaiBaris($data, 'Unit A'));
        $this->assertSame([$f($this->sgj['Analis Uji']) => 0, $f($this->sgj['Pranata Uji']) => 1], $this->nilaiBaris($data, 'Unit B'));
        $this->assertSame(4, $data['total'], 'PTT, nonaktif, sub golongan nonaktif tidak dihitung');
    }

    public function testAgamaTanpaAgamaMasukKolomTanpaData(): void
    {
        $data  = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/agama', ['lingkup' => 'unit', 'id' => (string) $this->unit['A']]));
        $nilai = $this->nilaiBaris($data, 'Satker A1');

        $this->assertSame(3, $nilai['a' . $this->agamaUji['Agama Uji Satu']]);
        $this->assertSame(1, $nilai['a' . $this->agamaUji['Agama Uji Dua']]);
        // CR-356 (K-10): pegawai tanpa agama masuk kolom sendiri supaya total sama dengan laporan lain.
        $this->assertSame(['key' => 'a0', 'label' => 'Tanpa data'], $data['seri'][count($data['seri']) - 1]);
        $this->assertSame(0, $nilai['a0']);
        $a2 = $this->nilaiBaris($data, 'Satker A2');
        $this->assertGreaterThan(0, $a2['a0']);
        $this->assertSame($a2['a0'], array_sum($a2), 'hanya kolom Tanpa data yang terisi');
    }

    public function testKinerjaNormalisasiNilaiLiarDanPersentase(): void
    {
        $data = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/kinerja'));

        $this->assertSame(['sangat-baik', 'baik', 'butuh-perbaikan', 'kurang', 'sangat-kurang'], array_column($data['seri'], 'key'));
        $this->assertSame(['id' => $this->periodeId, 'nama' => 'Periode Uji'], $data['periode_bkn'], 'periode manual dilewati');
        $this->assertSame(['sangat-baik' => 1, 'baik' => 1, 'butuh-perbaikan' => 0, 'kurang' => 0, 'sangat-kurang' => 0], $this->nilaiBaris($data, 'Unit A'));
        $this->assertSame(3, $data['baris'][0]['total'], 'nilai liar "Istimewa" ikut total baris (K-5 legacy)');
        $this->assertSame([1, 1, 1, 0, 0], $data['subtotal']);
        $this->assertSame(4, $data['total']);
        // JSON menulis 25.0 sebagai 25: bandingkan nilai, bukan tipe.
        $this->assertEquals([25, 25, 25, 0, 0, 100], $data['persentase']);
    }

    public function testKinerjaTanpaPeriodeSemuaNolDanPersentaseNol(): void
    {
        $this->db->table('bkn_periode_ekinper')->where('id', $this->periodeId)->delete();

        $data = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/kinerja'));

        $this->assertNull($data['periode_bkn']);
        $this->assertSame(0, $data['total']);
        $this->assertEquals([0, 0, 0, 0, 0, 0], $data['persentase'], 'tanpa bagi nol (B-6)');
    }

    public function testDetailJfPohonPerNamaDanPnsPppkDariTeks(): void
    {
        $data = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/detail-jf'));

        $this->assertSame('Detail Jabatan Fungsional', $data['judul']);
        $this->assertSame(['PNS', 'PPPK', 'TOTAL'], $data['kolom']);
        $this->assertSame(['Analis Uji', 'Pranata Uji'], array_column($data['kelompok'], 'label'));
        $this->assertSame(
            [['label' => 'Analis Kebijakan Ahli', 'pns' => 0, 'pppk' => 0, 'total' => 0]],
            $data['kelompok'][0]['jabatan'],
            'teks jenis_pegawai "CPNS" tidak terhitung PNS/PPPK (K-6 legacy)',
        );
        $this->assertSame(
            [['label' => 'Pranata Komputer Ahli', 'pns' => 2, 'pppk' => 1, 'total' => 3]],
            $data['kelompok'][1]['jabatan'],
            'nama sama di dua satker digabung; PNS + PPPK satu baris (B-7 tidak ditiru)',
        );
        $this->assertSame(['pns' => 2, 'pppk' => 1, 'total' => 3], $data['grand_total']);

        $satker = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/detail-jf', ['lingkup' => 'satker', 'id' => (string) $this->satker['B1']]));
        $this->assertSame(['pns' => 1, 'pppk' => 0, 'total' => 1], $satker['grand_total']);
    }

    public function testKinerjaSkpStatus10DanNipDuaSkpTetapDihitung(): void
    {
        // K-5 = legacy: tanpa saring status SKP; NIP dengan dua SKP di periode yang sama terhitung di kedua predikat.
        $this->skp($this->nip['a'], 'BAIK', null, 'kedua', 10);

        $data = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/kinerja'));

        $this->assertSame(['sangat-baik' => 1, 'baik' => 2, 'butuh-perbaikan' => 0, 'kurang' => 0, 'sangat-kurang' => 0], $this->nilaiBaris($data, 'Unit A'));
        $this->assertSame(4, $data['baris'][0]['total'], 'jumlah sel: a dua kali + b + nilai liar');
        $this->assertSame(5, $data['total']);
    }

    public function testDetailJfSatkerNonaktifLingkupUnitDanHurufCampur(): void
    {
        // K-7: pegawai JF di satker NONAKTIF (unit aktif) tidak dihitung di lingkup kementerian.
        $this->satker['A3'] = $this->buatSatker($this->unit['A'], ['satker' => 'Satker A3 Nonaktif', 'order' => 3, 'status' => 0]);
        $this->jf('A3', 1, 'PNS', 'Pranata Uji', $this->jab['A1|Pranata Komputer Ahli'], 'Agama Uji Satu', $this->lahir);
        // Teks jenis pegawai berhuruf campur ikut collation (R1 review): "pns" = PNS.
        $this->jf('A2', 1, 'pns', 'Pranata Uji', $this->jab['A1|Pranata Komputer Ahli'], 'Agama Uji Satu', $this->lahir);

        $kem = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/detail-jf'));
        $this->assertSame(['pns' => 3, 'pppk' => 1, 'total' => 4], $kem['grand_total'], 'satker nonaktif tidak dihitung; "pns" terhitung PNS');

        $unitA = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/detail-jf', ['lingkup' => 'unit', 'id' => (string) $this->unit['A']]));
        $this->assertSame(['tipe' => 'unit', 'id' => $this->unit['A']], ['tipe' => $unitA['lingkup']['tipe'], 'id' => $unitA['lingkup']['id']]);
        $this->assertSame([['label' => 'Pranata Komputer Ahli', 'pns' => 2, 'pppk' => 1, 'total' => 3]], $unitA['kelompok'][1]['jabatan']);
        $this->assertSame(['pns' => 2, 'pppk' => 1, 'total' => 3], $unitA['grand_total']);

        $unitB = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/detail-jf', ['lingkup' => 'unit', 'id' => (string) $this->unit['B']]));
        $this->assertSame(['pns' => 1, 'pppk' => 0, 'total' => 1], $unitB['grand_total']);
    }

    public function testIsiHtmlPdfKinerjaDanDetailJf(): void
    {
        $kin  = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/kinerja'));
        $html = RenderStatistikPdf::html($kin);
        $this->assertStringContainsString('FORMASI BERDASARKAN KINERJA', $html);
        $this->assertStringContainsString('SUBTOTAL', $html);
        $this->assertStringContainsString('PERSENTASE', $html);
        $this->assertStringContainsString('>25%<', $html, 'format PDF legacy: koma, nol di belakang dibuang');
        $this->assertStringContainsString('>100%<', $html);

        $jf   = $this->dataStatistik($this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/detail-jf'));
        $html = RenderStatistikPdf::html($jf);
        $this->assertStringContainsString('JABATAN FUNGSIONAL', $html);
        $this->assertStringContainsString('GRAND TOTAL', $html);
        $this->assertStringContainsString('Pranata Komputer Ahli', $html);
        $this->assertSame('24,69%', RenderStatistikPdf::persen(24.69));
        $this->assertSame('7,4%', RenderStatistikPdf::persen(7.4));
    }

    public function testPdfHanyaUntukDelapanJenisLegacy(): void
    {
        foreach (['fungsional', 'usia', 'golongan', 'tidak-ada'] as $jenis) {
            $this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/' . $jenis . '/pdf')->assertStatus(404);
        }

        foreach (StatistikService::JENIS_PDF as $jenis) {
            $result = $this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/' . $jenis . '/pdf');
            $result->assertStatus(200);
            $result->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', (string) $result->response()->getBody(), $jenis);
        }

        $format = array_map(static fn (array $r): mixed => json_decode((string) $r['after_json'], true)['format'] ?? null, $this->db->table('audit_logs')->where('entity', 'dokumen_unduhan')->get()->getResultArray());
        $this->assertSame(array_fill(0, 8, 'pdf'), $format, 'audit unduhan PDF 8 jenis; 404 tidak diaudit');
    }

    public function testXlsxDetailJfDanKinerja(): void
    {
        $jf = $this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/detail-jf/xlsx');
        $jf->assertStatus(200);
        $sheet = $this->sheetXml((string) $jf->response()->getBody());
        $this->assertStringContainsString('JABATAN FUNGSIONAL', $sheet[0]);
        $this->assertStringContainsString('GRAND TOTAL', $sheet[0]);

        $kin   = $this->asRole(Role::SUPER_ADMIN)->get(self::BASE . '/kinerja/xlsx');
        $sheet = $this->sheetXml((string) $kin->response()->getBody());
        $this->assertStringContainsString('PERSENTASE', $sheet[0]);
        $this->assertStringContainsString('25.00%', $sheet[0], 'format XLSX legacy: titik, 2 desimal');
        $this->assertStringContainsString('>100%<', $sheet[0]);
    }

    public function testUnduhSemuaSebelasSheetUrutanLegacy(): void
    {
        $result = $this->asRole(Role::PIMPINAN)->get(self::BASE . '/semua/xlsx');
        $result->assertStatus(200);
        $this->assertMatchesRegularExpression('/filename="statistik_semua_kementerian_\d{14}\.xlsx"/', (string) $result->response()->getHeaderLine('Content-Disposition'));

        $zip = $this->zip((string) $result->response()->getBody());
        preg_match_all('/<sheet name="([^"]+)"/', (string) $zip->getFromName('xl/workbook.xml'), $m);
        $this->assertSame(['Unit Kerja', 'Jabatan', 'Struktural', 'JF', 'Gol', 'Strata', 'Agama', 'Gender', 'Usia', 'Detail JF', 'Kinerja'], $m[1]);
        $this->assertStringContainsString('GRAND TOTAL', (string) $zip->getFromName('xl/worksheets/sheet10.xml'));
        $this->assertStringContainsString('PERSENTASE', (string) $zip->getFromName('xl/worksheets/sheet11.xml'));
        $zip->close();

        $audit = $this->db->table('audit_logs')->where('entity', 'dokumen_unduhan')->where('entity_id', 'statistik_semua')->get()->getResultArray();
        $this->assertCount(1, $audit, 'satu audit untuk unduh semua');
        $this->assertSame('xlsx', json_decode((string) $audit[0]['after_json'], true)['format'] ?? null);
    }

    public function testRoleDanLingkupAdminSatker(): void
    {
        foreach ([Role::PEGAWAI, Role::PTT, Role::PPPK] as $role) {
            foreach (['/kinerja', '/detail-jf', '/agama/pdf', '/semua/xlsx'] as $rute) {
                $this->asRole($role)->get(self::BASE . $rute)->assertStatus(403);
            }
        }

        // Admin Satker ber-satker: default satkernya; kementerian/satker lain 403, juga untuk unduh semua dan PDF.
        $bearer = $this->bearerAkun($this->buatAkunUntuk($this->nip['a'], Role::ADMIN_SATKER));
        $data   = $this->dataStatistik($this->withHeaders(['Authorization' => $bearer])->get(self::BASE . '/detail-jf'));
        $this->assertSame(['tipe' => 'satker', 'id' => $this->satker['A1'], 'nama' => 'Satker A1'], $data['lingkup']);
        $this->assertSame(['pns' => 1, 'pppk' => 1, 'total' => 2], $data['grand_total']);

        foreach (['/detail-jf', '/semua/xlsx', '/kinerja/pdf'] as $rute) {
            $this->withHeaders(['Authorization' => $bearer])->get(self::BASE . $rute, ['lingkup' => 'kementerian'])->assertStatus(403);
            $this->withHeaders(['Authorization' => $bearer])->get(self::BASE . $rute, ['lingkup' => 'satker', 'id' => (string) $this->satker['B1']])->assertStatus(403);
        }

        // Admin Satker ber-unit: unit A dan satker di bawahnya.
        $this->clearAuthState();
        $unit = $this->bearerAkun($this->buatAkunUntuk($this->nip['b'], Role::ADMIN_SATKER, ['id_satker' => null, 'id_unit' => (string) $this->unit['A']]));
        $u    = $this->dataStatistik($this->withHeaders(['Authorization' => $unit])->get(self::BASE . '/kinerja'));
        $this->assertSame(['tipe' => 'unit', 'id' => $this->unit['A']], ['tipe' => $u['lingkup']['tipe'], 'id' => $u['lingkup']['id']]);
        $this->withHeaders(['Authorization' => $unit])->get(self::BASE . '/kinerja', ['lingkup' => 'satker', 'id' => (string) $this->satker['A2']])->assertStatus(200);
        $this->withHeaders(['Authorization' => $unit])->get(self::BASE . '/kinerja', ['lingkup' => 'unit', 'id' => (string) $this->unit['B']])->assertStatus(403);
    }

    /**
     * @return list<string>
     */
    private function sheetXml(string $isi): array
    {
        $zip = $this->zip($isi);
        $out = [];

        for ($i = 1; ($x = $zip->getFromName('xl/worksheets/sheet' . $i . '.xml')) !== false; $i++) {
            $out[] = (string) $x;
        }

        $zip->close();

        return $out;
    }

    private function zip(string $isi): ZipArchive
    {
        $f = (string) tempnam(sys_get_temp_dir(), 'cr224');
        file_put_contents($f, $isi);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($f) === true);

        return $zip;
    }
}
