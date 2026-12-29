<?php

declare(strict_types=1);

namespace Tests\Kepegawaian;

use App\Constants\Role;
use App\Exceptions\ApiException;
use App\Libraries\CacheService;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Models\Kepegawaian\PegawaiPltModel;
use Closure;
use CodeIgniter\Events\Events;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;
use Tests\Support\AuthTestTrait;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\RiwayatUjiTrait;

/**
 * B-19 Struktur Organisasi ikut templat legacy so_012025 (WS-2 M4 MAKE-012; keputusan user 13-10-2026): format
 * kementerian / unit (deputi) / satker (UPT), pejabat definitif dari riwayat jabatan (aturan legacy), Plt lalu Plh,
 * teks "Nama, Gol, NIP", pilihan unit/satker, akses semua pengguna login.
 *
 * @internal
 */
final class StrukturOrganisasiTest extends DatabaseTestCase
{
    use AuthTestTrait;
    use FeatureTestTrait;
    use RiwayatUjiTrait;

    private int $idPeriode;
    private int $unitSek;
    private int $unitDep;
    private int $satSek;
    private int $satDep;

    /**
     * @var array<string, int>
     */
    private array $jab = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->pastikan('group_jabatan', ['id_group_jabatan' => 1, 'group_jabatan' => 'Struktural', 'status' => 1]);
        $this->pastikan('jenis_status', ['id_jenis_status' => 1, 'jenis_status' => 'Aktif Bekerja', 'status_pegawai' => 1]);
        $this->pastikan('sub_group_jabatan', ['id_sub_group_jabatan' => 1, 'id_group_jabatan' => 1, 'sub_group_jabatan' => 'Eselon I', 'need_satker' => 1, 'status' => 1]);

        $this->unitSek = $this->buatUnit(['unit' => 'Sekretariat Uji']);
        $this->unitDep = $this->buatUnit(['unit' => 'Deputi Uji']);
        $this->satSek  = $this->buatSatker($this->unitSek, ['satker' => 'Biro Uji']);
        $this->satDep  = $this->buatSatker($this->unitDep, ['satker' => 'Direktorat Uji']);

        $this->db->table('periode_struktur_jabatan')->insert(['periode_struktur_jabatan' => 'Periode Lama Uji', 'status' => 2]);
        $this->db->table('periode_struktur_jabatan')->insert(['periode_struktur_jabatan' => 'Periode Uji ' . $this->unitSek, 'status' => 1]);
        $this->idPeriode = (int) $this->db->insertID();

        $this->jabatan('sekretaris', 'Sekretaris Kementerian', $this->satSek, 1, null, 2);
        $this->jabatan('staf_ahli', 'Staf Ahli Menteri Bidang Uji', $this->satSek, 1, null, 2);
        $this->jabatan('deputi', 'Deputi Bidang Uji', $this->satDep, 1, null, 2);
        $this->jabatan('kabiro', 'Kepala Biro Uji', $this->satSek, 2, 'sekretaris', 3);
        $this->jabatan('sesdep', 'Sekretaris Deputi Uji', $this->satDep, 2, 'deputi', 3);
        $this->jabatan('direktur', 'Direktur Uji', $this->satDep, 2, 'deputi', 3);
        $this->jabatan('subdit', 'Kepala Subdirektorat Uji', $this->satDep, 3, 'direktur', 4);
        $this->jabatan('seksi', 'Kepala Seksi Uji', $this->satDep, 4, 'subdit', 5);
    }

    public function testKementerianPejabatDefinitifPltPlhDanLowong(): void
    {
        $sek = $this->pejabatDefinitif('sekretaris', ['nama' => 'Budi', 'glr_awal' => 'Dr.', 'glr_akhir' => 'M.Si.'], 'IV/e');
        // Pegawai nonaktif (status 2, TMT status lampau) tidak dihitung → Plt mengisi Kepala Biro.
        $this->pejabatDefinitif('kabiro', ['status' => 2, 'tmt_status' => '2020-01-01']);
        $this->penugasan('plt', $this->buatPegawai(['nama' => 'Pelaksana Tugas']), 'kabiro');
        // Plt kedaluwarsa dan Plt berstatus 2 (Tidak Aktif, [V2]) diabaikan; Plh berlaku → Deputi.
        $this->penugasan('plt', $this->buatPegawai(), 'deputi', '-30 days', '-1 day');
        $this->penugasan('plt', $this->buatPegawai(['nama' => 'Plt Nonaktif']), 'deputi', status: 2);
        $this->penugasan('plh', $this->buatPegawai(['nama' => 'Pelaksana Harian']), 'deputi');

        $hasil = (new StrukturService())->pohon($this->admin());

        $this->assertSame(['kementerian', '0', $this->idPeriode], [$hasil['format'], $hasil['id_unit_satker'], $hasil['periode']['id_periode_struktur_jabatan'] ?? null]);
        $data = $hasil['data'];
        $this->assertSame("Dr. Budi, M.Si., IV/e, {$sek}", $data['sekretaris']['pejabat']);
        $this->assertFalse($data['sekretaris']['is_plt']);
        $this->assertSame(['Kepala Biro Uji'], array_column($data['sekretaris']['list_es2'], 'jabatan'));
        $kabiro = $data['sekretaris']['list_es2'][0];
        $this->assertSame(['plt', true, 'Biro Uji'], [$kabiro['jenis'], $kabiro['is_plt'], $kabiro['satker']]);
        $this->assertStringStartsWith('Plt. Pelaksana Tugas', $kabiro['pejabat']);
        $this->assertSame(['Staf Ahli Menteri Bidang Uji'], array_column($data['staf_ahli'], 'jabatan'));
        $this->assertSame('', $data['staf_ahli'][0]['pejabat'], 'lowong');
        $this->assertSame(['Deputi Bidang Uji'], array_column($data['deputi'], 'jabatan'));
        $this->assertStringStartsWith('Plh. Pelaksana Harian', $data['deputi'][0]['pejabat']);
        $this->assertSame(['Sekretaris Deputi Uji', 'Direktur Uji'], array_column($data['deputi'][0]['list_es2'], 'jabatan'));
    }

    public function testUnitDeputiBerjenjangDenganSesdep(): void
    {
        $this->pejabatDefinitif('seksi', ['nip' => '123456789100000001', 'nama' => 'Akun Dummy']);

        $hasil = (new StrukturService())->pohon($this->admin(), ['id_unit_satker' => (string) $this->unitDep]);

        $this->assertSame(['deputi', 'Deputi Uji'], [$hasil['format'], $hasil['judul']]);
        $data = $hasil['data'];
        $this->assertSame('Deputi Bidang Uji', $data['es1']['jabatan']);
        $this->assertSame(['Sekretariat Deputi Uji'], array_column($data['es2_sek'], 'jabatan'), 'Sekretaris → Sekretariat');
        $this->assertSame(['Direktur Uji'], array_column($data['es2'], 'jabatan'));
        $this->assertSame(['Subdirektorat Uji'], array_column($data['es2'][0]['es3'], 'jabatan'), 'awalan "Kepala " dibuang');
        $this->assertSame(['Seksi Uji'], array_column($data['es2'][0]['es3'][0]['es4'], 'jabatan'));
        $this->assertSame('Akun Dummy', $data['es2'][0]['es3'][0]['es4'][0]['pejabat'], 'NIP dummy legacy → nama saja');
    }

    public function testSesmenMemuatPusatDiBawahSekretarisCr397(): void
    {
        service('webConfigService')->set('id_unit_kepegawaian', ['config_value' => (string) $this->unitSek]);
        $satPusat = $this->buatSatker($this->unitSek, ['satker' => 'Pusat Data Uji']);
        $this->jabatan('kapus', 'Kepala Pusat Data dan Sistem Informasi Uji', $satPusat, 2, 'sekretaris', 3);
        $this->jabatan('bagian_kapus', 'Kepala Bagian Tata Usaha Pusat Uji', $satPusat, 3, 'kapus', 4);
        $this->jabatan('subbag_kapus', 'Kepala Subbagian Umum Pusat Uji', $satPusat, 4, 'bagian_kapus', 5);
        // Bukan bawahan langsung Sekretaris, dan jabatan selain Biro/Pusat: tetap tidak tampil (legacy).
        $this->jabatan('kapus_lain', 'Kepala Pusat Lain Uji', $satPusat, 2, 'staf_ahli', 3);
        $this->jabatan('lain', 'Asisten Khusus Uji', $satPusat, 2, 'sekretaris', 3);

        $hasil = (new StrukturService())->pohon($this->admin(), ['id_unit_satker' => (string) $this->unitSek]);

        $this->assertSame('sesmen', $hasil['format']);
        $this->assertSame(['Biro Uji', 'Pusat Data dan Sistem Informasi Uji'], array_column($hasil['data']['es2'], 'jabatan'));
        $pusat = $hasil['data']['es2'][1];
        $this->assertSame(['Bagian Tata Usaha Pusat Uji'], array_column($pusat['es3'], 'jabatan'));
        $this->assertSame(['Subbagian Umum Pusat Uji'], array_column($pusat['es3'][0]['es4'], 'jabatan'));
    }

    public function testSatkerUptEs3DenganEs4(): void
    {
        // Satker hanya bisa dipilih bila legacy menawarkannya: semua satker unit 6.
        $this->pastikan('unit', ['id_unit' => 6, 'unit' => 'UPT Uji', 'status' => 1]);
        $satUpt = $this->buatSatker(6, ['satker' => 'Balai Uji']);
        $this->jabatan('kabalai', 'Kepala Balai Uji', $satUpt, 2, null, 3);
        $this->jabatan('kasubbag', 'Kepala Subbagian Uji', $satUpt, 3, 'kabalai', 4);
        $this->jabatan('kaurusan', 'Kepala Urusan Uji', $satUpt, 4, 'kasubbag', 5);

        $hasil = (new StrukturService())->pohon($this->admin(), ['id_unit_satker' => "sat_{$satUpt}"]);

        $this->assertSame(['upt', 'Balai Uji'], [$hasil['format'], $hasil['judul']]);
        $this->assertSame('Balai Uji', $hasil['data']['es2']['jabatan']);
        $this->assertSame(['Subbagian Uji'], array_column($hasil['data']['es3'], 'jabatan'));
        $this->assertSame(['Urusan Uji'], array_column($hasil['data']['es3'][0]['es4'], 'jabatan'));
        $this->assertContains("sat_{$satUpt}", array_column($hasil['pilihan'], 'value'));
        $this->assertTrue($hasil['pilihan'][array_search('6', array_column($hasil['pilihan'], 'value'), true)]['disabled'], 'unit 6 tidak bisa dipilih langsung (legacy)');
    }

    /**
     * Data uji CR-314: pejabat definitif + Plt + Plh + kasus tepi pemilihan "baris terbaru per NIP" (baris terbaru bukan simpul
     * bagan → NIP tidak jadi pejabat meski baris lamanya struktural) + banyak riwayat jabatan non-simpul sebagai noise.
     */
    private function dataParitasCr314(): void
    {
        $this->pejabatDefinitif('sekretaris', ['nama' => 'Budi'], 'IV/e');
        $this->pejabatDefinitif('deputi', ['nama' => 'Dedi'], 'IV/d');

        // Baris struktural lama, tetapi baris TERBARU NIP ini jabatan non-struktural (group 2) → bukan pejabat Direktur.
        $pindah = $this->pejabatDefinitif('direktur', ['nama' => 'Pindah Fungsional'], null, '2021-01-01');
        $this->buatRiwayatMutasiJabatan($pindah, ['id_jabatan' => $this->jab['sekretaris'], 'id_group_jabatan' => 2, 'tmtsk' => '2024-01-01']);

        // Baris terbaru struktural menggantikan baris lama di jabatan lain.
        $naik = $this->pejabatDefinitif('kabiro', ['nama' => 'Naik Jabatan'], null, '2021-01-01');
        $this->buatRiwayatMutasiJabatan($naik, ['id_jabatan' => $this->jab['sesdep'], 'id_group_jabatan' => 1, 'tmtsk' => '2023-01-01']);

        $this->penugasan('plt', $this->buatPegawai(['nama' => 'Pelaksana Tugas']), 'direktur');
        $this->penugasan('plh', $this->buatPegawai(['nama' => 'Pelaksana Harian']), 'kabiro');

        // Noise: pegawai dengan riwayat jabatan group 2 pada jabatan lain.
        for ($i = 0; $i < 12; $i++) {
            $nip = $this->buatPegawai(['id_jenis_status' => 1, 'created_at' => '2020-01-01 00:00:00']);
            $this->buatRiwayatMutasiJabatan($nip, ['id_jabatan' => $this->jab['seksi'], 'id_group_jabatan' => 2, 'tmtsk' => '2022-01-01']);
        }
    }

    private function cacheUji(): CacheService
    {
        return new CacheService(service('cache'), '');
    }

    /**
     * @return list<string> SQL setiap query selama $kerja
     */
    private function sqlSelama(Closure $kerja): array
    {
        $sql      = [];
        $pencatat = static function ($query) use (&$sql): void {
            $sql[] = (string) $query->getQuery();
        };
        Events::on('DBQuery', $pencatat);

        try {
            $kerja();
        } finally {
            Events::removeListener('DBQuery', $pencatat);
        }

        return $sql;
    }

    public function testCacheCr314HasilIdentikDanKunjunganKeduaTanpaMemuatPejabat(): void
    {
        $admin = $this->admin();
        $this->dataParitasCr314();
        $cache  = $this->cacheUji();
        $tanpa  = new StrukturService();
        $dengan = new StrukturService(null, static fn (): CacheService => $cache);

        foreach ([[], ['id_unit_satker' => (string) $this->unitDep], ['id_unit_satker' => (string) $this->unitSek], ['bulan' => '2026-04']] as $filter) {
            $this->assertSame($tanpa->pohon($admin, $filter), $dengan->pohon($admin, $filter), 'paritas (kunjungan pertama) ' . json_encode($filter));
        }

        $data     = $tanpa->pohon($admin)['data'];
        $direktur = array_values(array_filter($data['deputi'][0]['list_es2'], static fn (array $e): bool => $e['jabatan'] === 'Direktur Uji'))[0];
        $this->assertSame('plt', $direktur['jenis'], 'NIP yang baris terbarunya non-struktural tidak jadi pejabat → Plt mengisi');

        $pertama = $this->sqlSelama(fn () => $tanpa->pohon($admin));
        $kedua   = $this->sqlSelama(fn () => $dengan->pohon($admin));

        $this->assertSame($tanpa->pohon($admin), $dengan->pohon($admin), 'paritas (dari cache)');
        $this->assertLessThan(count($pertama), count($kedua), 'kunjungan kedua menjalankan lebih sedikit query');
        $this->assertSame([], array_values(array_filter($kedua, static fn (string $q): bool => str_contains($q, 'riwayat_mutasi_jabatan'))), 'tanpa memuat riwayat jabatan');
        $this->assertSame([], array_values(array_filter($kedua, static fn (string $q): bool => str_contains($q, 'pegawai_plt'))));
    }

    /**
     * CR-314 R2 — pemetaan baris terbaru per NIP: baris koordinator/subkoordinator (`jenis_jabatan_koord` 1/2) dipetakan ke kunci
     * `koord_*` (apa pun grupnya) yang TIDAK dibaca bagan (hanya `struk_*` / `ll_*`). Akibatnya: koordinator berjabatan pokok
     * fungsional tidak muncul di simpul mana pun (kode lama maupun baru), dan NIP yang baris TERBARUNYA koordinator tidak lagi
     * menjadi pejabat struktural meski baris lamanya struktural. Dijaga identik dengan kode lama (kandidat NIP tidak perlu memuat
     * koordinator murni karena hasilnya tak pernah dipakai bagan).
     */
    public function testKoordinatorTidakMengubahBaganParitasCr314R2(): void
    {
        $admin = $this->admin();

        // Koordinator berjabatan pokok fungsional (grup 2): baris koordinator pada id_jabatan simpul → tidak mengisi simpul.
        $jf = $this->buatPegawai(['nama' => 'Koordinator JF', 'id_jenis_status' => 1, 'created_at' => '2020-01-01 00:00:00']);
        $this->buatRiwayatMutasiJabatan($jf, ['id_jabatan' => $this->jab['kabiro'], 'id_group_jabatan' => 2, 'jenis_jabatan_koord' => 1, 'tmtsk' => '2022-01-01']);

        // Pernah struktural (Staf Ahli) lalu baris TERBARU koordinator (grup 1): tidak boleh tampil sebagai pejabat Staf Ahli.
        $pernah = $this->pejabatDefinitif('staf_ahli', ['nama' => 'Pernah Struktural'], null, '2021-01-01');
        $this->buatRiwayatMutasiJabatan($pernah, ['id_jabatan' => $this->jab['staf_ahli'], 'id_group_jabatan' => 1, 'jenis_jabatan_koord' => 2, 'tmtsk' => '2024-01-01']);

        // Struktural biasa tetap tampil (kontrol).
        $this->pejabatDefinitif('sekretaris', ['nama' => 'Sekretaris Kontrol']);

        $baru = new StrukturService();
        $data = $baru->pohon($admin)['data'];

        $this->assertStringContainsString('Sekretaris Kontrol', $data['sekretaris']['pejabat']);
        $this->assertSame('', $data['staf_ahli'][0]['pejabat'], 'baris terbaru koordinator → bukan pejabat struktural (sama dengan kode lama)');
        $this->assertSame('', $data['sekretaris']['list_es2'][0]['pejabat'], 'koordinator JF tidak mengisi simpul (kunci koord_* tak dibaca bagan)');
        $this->assertStringNotContainsString('Koordinator JF', json_encode($data, JSON_THROW_ON_ERROR));
        $this->assertStringNotContainsString('Pernah Struktural', json_encode($data, JSON_THROW_ON_ERROR));
    }

    public function testCacheCr314PdfBerbagiHasilDenganLayar(): void
    {
        $admin = $this->admin();
        $this->dataParitasCr314();
        $cache  = $this->cacheUji();
        $dengan = new StrukturService(null, static fn (): CacheService => $cache);
        $dengan->pohon($admin, ['id_unit_satker' => (string) $this->unitDep]);

        $sql = $this->sqlSelama(fn () => $dengan->pdf($admin, ['id_unit_satker' => (string) $this->unitDep]));

        $this->assertSame([], array_values(array_filter($sql, static fn (string $q): bool => str_contains($q, 'riwayat_mutasi_jabatan'))), 'PDF memakai hasil bagan yang sama dari cache');
    }

    public function testCacheCr314InvalidasiMenghapusHasilBasi(): void
    {
        $admin = $this->admin();
        $this->dataParitasCr314();
        $cache  = $this->cacheUji();
        $dengan = new StrukturService(null, static fn (): CacheService => $cache);
        $kosong = $dengan->pohon($admin);
        $this->pejabatDefinitif('staf_ahli', ['nama' => 'Staf Baru']);

        // `pilihan` (opsi unit/satker) selalu dibaca segar dan fixture pegawai bisa menambah unit, jadi yang dibandingkan isi bagan.
        $this->assertSame($kosong['data'], $dengan->pohon($admin)['data'], 'masih dari cache sebelum invalidasi');

        StrukturService::invalidasi($cache);
        $this->assertStringContainsString('Staf Baru', $dengan->pohon($admin)['data']['staf_ahli'][0]['pejabat']);

        // Hook model Plt/Plh memanggil invalidasi yang sama (tulis lewat model → cache bagan dibuang).
        Services::injectMock('cacheService', $cache);
        $cache->set(StrukturService::PREFIKS_CACHE . 'x', ['y' => 1]);
        (new PegawaiPltModel())->invalidasiStruktur([]);
        $this->assertNull($cache->get(StrukturService::PREFIKS_CACHE . 'x'));
    }

    public function testKementerianEs1AktifTanpaStrukturTetapTampilCr339(): void
    {
        // Staf Ahli aktif tanpa baris struktur periode aktif; baris struktur menunjuk jabatan lama yang nonaktif (data nyata: bernama sama; di v2 nama unik per satker).
        $this->db->table('jabatan')->insert(['id_group_jabatan' => 1, 'id_sub_group_jabatan' => 1, 'id_satker' => $this->satSek, 'jabatan' => 'Staf Ahli Bidang Regulasi Uji', 'status' => 2]);
        $lama = (int) $this->db->insertID();
        $this->db->table('struktur_jabatan')->insert([
            'id_periode_struktur_jabatan' => $this->idPeriode, 'id_jabatan' => $lama, 'id_jabatan_atasan' => null,
            'periode_struktur_jabatan'    => 'Periode Uji', 'jabatan' => 'Staf Ahli Bidang Regulasi Uji', 'level_struktur' => 2, 'urutan' => 2, 'status' => 1,
        ]);
        $this->db->table('jabatan')->insert(['id_group_jabatan' => 1, 'id_sub_group_jabatan' => 1, 'id_satker' => $this->satSek, 'jabatan' => 'Staf Ahli Bidang Regulasi Uji Baru', 'status' => 1]);
        $this->jab['staf_ahli_baru'] = (int) $this->db->insertID();
        $pejabat                     = $this->pejabatDefinitif('staf_ahli_baru', ['nama' => 'Ahli Regulasi'], 'IV/d');

        $data = (new StrukturService())->pohon($this->admin())['data'];

        $staf = array_column($data['staf_ahli'], null, 'id_jabatan');
        $this->assertSame([$this->jab['staf_ahli_baru'], $this->jab['staf_ahli']], array_keys($staf), 'tanpa struktur paling depan (sj NULL)');
        $this->assertArrayNotHasKey($lama, $staf, 'jabatan nonaktif tetap tidak tampil');
        $this->assertSame("Ahli Regulasi, IV/d, {$pejabat}", $staf[$this->jab['staf_ahli_baru']]['pejabat']);
        $this->assertSame(['Deputi Bidang Uji'], array_column($data['deputi'], 'jabatan'), 'Es.I lain tidak berlipat');
        $this->assertSame('Sekretaris Kementerian', $data['sekretaris']['jabatan']);
    }

    public function testPilihanTidakTersediaDitolakDanTanpaPeriodeKosong(): void
    {
        $this->assertSame(422, $this->statusDari(fn () => (new StrukturService())->pohon($this->admin(), ['id_unit_satker' => "sat_{$this->satDep}"])));
        // Unit 6 tampil di pilihan tetapi `disabled` (legacy) → ditolak; nilai non-string → 422.
        $this->pastikan('unit', ['id_unit' => 6, 'unit' => 'UPT Uji', 'status' => 1]);
        $this->assertSame(422, $this->statusDari(fn () => (new StrukturService())->pohon($this->admin(), ['id_unit_satker' => '6'])));
        $this->assertSame(422, $this->statusDari(fn () => (new StrukturService())->pohon($this->admin(), ['id_unit_satker' => ['0']])));

        $this->db->table('periode_struktur_jabatan')->where('status', 1)->update(['status' => 2]);
        $hasil = (new StrukturService())->pohon($this->admin());
        $this->assertNull($hasil['periode']);
        $this->assertSame([], $hasil['data']['deputi']);
    }

    public function testPerBulanPejabatPadaTanggalAcuanDanPdf(): void
    {
        Time::setTestNow('2026-10-13 10:00:00', 'Asia/Jakarta');

        try {
            $nip = $this->pejabatDefinitif('sekretaris', ['nama' => 'Baru Dilantik'], 'IV/c', '2026-05-02');

            $april = (new StrukturService())->pohon($this->admin(), ['bulan' => '2026-04']);
            $this->assertSame(['2026-04', '2026-04-30', ''], [$april['bulan'], $april['tanggal'], $april['data']['sekretaris']['pejabat']], 'belum dilantik pada akhir April');

            $kini = (new StrukturService())->pohon($this->admin());
            $this->assertSame(['2026-10', '2026-10-13'], [$kini['bulan'], $kini['tanggal']]);
            $this->assertStringContainsString($nip, $kini['data']['sekretaris']['pejabat']);
            // Keputusan user 13-10-2026: mulai 2025-01 sampai templat legacy lama di-port.
            $this->assertSame(['2026-10', '2025-01'], [$kini['bulan_tersedia'][0]['value'], $kini['bulan_tersedia'][count($kini['bulan_tersedia']) - 1]['value']]);

            // CR-050 (QA C-F1): bentuk array juga 422 (bukan diam-diam bulan berjalan).
            foreach (['2024-12', '2026-11', 'Okt', ['2026-09'], 5] as $salah) {
                $this->assertSame(422, $this->statusDari(fn () => (new StrukturService())->pohon($this->admin(), ['bulan' => $salah])), (string) json_encode($salah));
            }

            $pdf = (new StrukturService())->pdf($this->admin(), ['id_unit_satker' => (string) $this->unitDep]);
            $this->assertStringStartsWith('%PDF-', $pdf['isi']);
            $this->assertSame("struktur_organisasi_{$this->unitDep}_2026-10.pdf", $pdf['nama']);

            // CR-349: PDF = bagan vektor satu halaman A4 lanskap (bukan tabel).
            $this->assertSame(1, substr_count($pdf['isi'], '/Type /Page '), 'satu halaman per bagan');
            $this->assertStringContainsString('/MediaBox [0.000000 0.000000 841.890000 595.276000]', $pdf['isi'], 'A4 lanskap');

            // Kop teks ikut frame Flow 43 (tanpa logo): kementerian tanpa baris unit; unit → baris 2 = nama unit bagan.
            $unit     = (new StrukturService())->isiPdf($this->admin(), ['id_unit_satker' => (string) $this->unitDep]);
            $kem      = (new StrukturService())->isiPdf($this->admin());
            $namaUnit = mb_strtoupper((string) $this->db->table('unit')->select('unit')->where('id_unit', $this->unitDep)->get()->getRow('unit'));
            $this->assertSame($namaUnit, $unit['kop2']);
            $this->assertSame('STRUKTUR ORGANISASI ' . $namaUnit, $unit['judul']);
            $this->assertSame('', $kem['kop2']);
            $this->assertNotSame('', $kem['kop1']);
            $this->assertStringStartsWith('Kondisi 13 Oktober 2026 · Periode struktur Periode Uji', $kem['keterangan']);
            $this->assertSame('SIMPEG v2, 13 Oktober 2026, 10:00', $kem['kaki']);

            // Simpul bertingkat (warna per eselon): unit Es.I → Es.II → Es.III → Es.IV; kementerian Es.II ditumpuk.
            $this->assertSame(['es1', 'Deputi Bidang Uji'], [$unit['simpul'][0]['tingkat'], $unit['simpul'][0]['jabatan']]);
            $this->assertSame(['es2', 'es2'], array_column($unit['simpul'][0]['anak'], 'tingkat'));
            $direktur = $unit['simpul'][0]['anak'][1];
            $this->assertSame(['es3'], array_column($direktur['anak'], 'tingkat'));
            $this->assertSame(['es4'], array_column($direktur['anak'][0]['anak'], 'tingkat'));
            $this->assertSame('menteri', $kem['simpul'][0]['tingkat']);
            $sekretaris = array_values(array_filter($kem['simpul'][0]['anak'], static fn (array $n): bool => $n['jabatan'] === 'Sekretaris Kementerian'))[0];
            $this->assertSame([true, 'es1', ['es2']], [$sekretaris['tumpuk'], $sekretaris['tingkat'], array_column($sekretaris['anak'], 'tingkat')]);

            [, , $akun] = $this->aktor(Role::PEGAWAI);
            $res        = $this->asUser($akun)->get('api/v1/struktur-organisasi/pdf?bulan=2026-09');
            $res->assertStatus(200);
            $this->assertStringStartsWith('%PDF-', (string) $res->response()->getBody());
        } finally {
            Time::setTestNow();
        }
    }

    /**
     * CR-084 (B CR-083): pejabat definitif hanya bila `created_at < tanggal acuan` (so_012025 :6430-6460) — jam dinding WIB
     * atas `created_at` UTC. Acuan April 2026 = 30-04: dibuat `2026-04-29 16:59:59` UTC (29-04 23:59:59 WIB) tampil;
     * `2026-04-29 17:00:00` UTC (30-04 00:00 WIB) tidak. Dua pejabat di jabatan berbeda agar tidak saling menimpa.
     */
    public function testPejabatBatasZonaWaktuCreatedAt(): void
    {
        $sek = $this->pejabatDefinitif('sekretaris', ['nama' => 'Dibuat Sebelum', 'created_at' => '2026-04-29 16:59:59']);
        $dep = $this->pejabatDefinitif('deputi', ['nama' => 'Dibuat Tepat', 'created_at' => '2026-04-29 17:00:00']);

        $data = (new StrukturService())->pohon($this->admin(), ['bulan' => '2026-04'])['data'];

        $this->assertStringContainsString($sek, $data['sekretaris']['pejabat'], '29-04 23:59:59 WIB < 30-04');
        $this->assertSame('', $data['deputi'][0]['pejabat'], '30-04 00:00 WIB tidak < 30-04');
        $this->assertStringNotContainsString($dep, (string) json_encode($data));
    }

    public function testEndpointTanpaLogin401(): void
    {
        $this->get('api/v1/struktur-organisasi')->assertStatus(401);
    }

    public function testEndpointSemuaRoleLogin(): void
    {
        foreach (Role::all() as $role) {
            [, , $akun] = $this->aktor($role);
            $this->asUser($akun)->get('api/v1/struktur-organisasi')->assertStatus(200);
        }

        [, , $akun] = $this->aktor(Role::PEGAWAI);
        $this->asUser($akun)->get('api/v1/struktur-organisasi?id_unit_satker=abc')->assertStatus(422);
    }

    /**
     * @param array<string, mixed> $baris
     */
    private function pastikan(string $tabel, array $baris): void
    {
        $pk = (string) array_key_first($baris);

        if ($this->db->table($tabel)->where($pk, $baris[$pk])->countAllResults() === 0) {
            $this->db->table($tabel)->insert($baris);
        }
    }

    private function jabatan(string $kunci, string $nama, int $satker, int $eselon, ?string $atasan, int $level): void
    {
        $sub = $eselon === 1 ? 1 : $this->subGroup($eselon);
        $this->db->table('jabatan')->insert(['id_group_jabatan' => 1, 'id_sub_group_jabatan' => $sub, 'id_satker' => $satker, 'jabatan' => $nama, 'status' => 1]);
        $this->jab[$kunci] = (int) $this->db->insertID();
        $this->db->table('struktur_jabatan')->insert([
            'id_periode_struktur_jabatan' => $this->idPeriode,
            'id_jabatan'                  => $this->jab[$kunci],
            'id_jabatan_atasan'           => $atasan === null ? null : $this->jab[$atasan],
            'periode_struktur_jabatan'    => 'Periode Uji',
            'jabatan'                     => $nama,
            'level_struktur'              => $level,
            'urutan'                      => 1,
            'status'                      => 1,
        ]);
    }

    private function subGroup(int $eselon): int
    {
        $nama = "Eselon {$eselon} Uji";
        $row  = $this->db->table('sub_group_jabatan')->where('sub_group_jabatan', $nama)->get()->getRowArray();

        if ($row !== null) {
            return (int) $row['id_sub_group_jabatan'];
        }

        $this->db->table('sub_group_jabatan')->insert(['id_group_jabatan' => 1, 'sub_group_jabatan' => $nama, 'need_satker' => 1, 'status' => 1]);

        return (int) $this->db->insertID();
    }

    /**
     * Pegawai (jenis status 1, dibuat 2020) + riwayat jabatan disetujui pada jabatan $kunci.
     *
     * @param array<string, mixed> $pegawai
     */
    private function pejabatDefinitif(string $kunci, array $pegawai = [], ?string $gol = null, string $tmt = '2021-01-01'): string
    {
        $nip = $this->buatPegawai($pegawai + ['id_jenis_status' => 1, 'created_at' => '2020-01-01 00:00:00']);
        $this->buatRiwayatMutasiJabatan($nip, ['id_jabatan' => $this->jab[$kunci], 'id_group_jabatan' => 1, 'tmtsk' => $tmt]);

        if ($gol !== null) {
            $this->db->table('riwayat_kp')->insert(['nip' => $nip, 'gol_ruang' => $gol, 'tmtsk' => '2020-04-01', 'status' => 1]);
        }

        return $nip;
    }

    private function penugasan(string $jenis, string $nip, string $jabatan, string $mulai = '-1 day', string $akhir = '+30 days', int $status = 1): void
    {
        $this->db->table("pegawai_{$jenis}")->insert([
            "nip_{$jenis}"  => $nip,
            'jenis_jabatan' => 1,
            'id_jabatan'    => $this->jab[$jabatan],
            'tgl_mulai'     => Time::today()->modify($mulai)->toDateString(),
            'tgl_akhir'     => Time::today()->modify($akhir)->toDateString(),
            'status'        => $status,
        ]);
    }

    private function statusDari(Closure $aksi): int
    {
        try {
            $aksi();
        } catch (ApiException $e) {
            return $e->getStatusCode();
        }

        return 200;
    }
}
