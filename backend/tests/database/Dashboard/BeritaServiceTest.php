<?php

declare(strict_types=1);

namespace Tests\Database\Dashboard;

use App\Constants\Role;
use App\Exceptions\ApiException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Dashboard\Konten\Berita\BeritaService;
use App\Libraries\Dashboard\Konten\Berita\SanitasiBerita;
use App\Libraries\Dashboard\Konten\JenisMaster;
use App\Libraries\Dashboard\Konten\MasterKontenService;
use DateTimeImmutable;
use DateTimeZone;
use Tests\Support\DatabaseTestCase;
use Tests\Support\Kepegawaian\PegawaiFixtureTrait;

/**
 * F-07 Berita (MAKE-081; PRD Fase 7 v2.0 §5.5, Q7-07..10): sanitasi isi, visibilitas menurut target & jadwal terbit (portal =
 * detail), alur role 3 → menunggu → persetujuan role 1, kepemilikan role 3, penanda `news_flag`, dan master kategori/jenis.
 *
 *
 * @internal
 */
final class BeritaServiceTest extends DatabaseTestCase
{
    use PegawaiFixtureTrait;

    private int $unitA;

    private int $satkerA;

    private int $unitB;

    private int $satkerB;

    private int $kategori;

    private int $kategoriAp;

    private AuthContext $admin;

    private AuthContext $satker3A;

    private AuthContext $satker3B;

    private AuthContext $pegawaiA;

    private AuthContext $pegawaiB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unitA   = $this->buatUnit();
        $this->satkerA = $this->buatSatker($this->unitA);
        $this->unitB   = $this->buatUnit();
        $this->satkerB = $this->buatSatker($this->unitB);

        $this->kategori   = $this->buatKategori('Umum', 2);
        $this->kategoriAp = $this->buatKategori('Pengumuman Satker', 1);

        $this->admin    = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($this->satkerA), Role::SUPER_ADMIN));
        $this->satker3A = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($this->satkerA), Role::ADMIN_SATKER));
        $this->satker3B = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($this->satkerB), Role::ADMIN_SATKER));
        $this->pegawaiA = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($this->satkerA), Role::PEGAWAI));
        $this->pegawaiB = $this->authUntukAkun($this->buatAkunUntuk($this->buatPegawaiDiSatker($this->satkerB), Role::PEGAWAI));
    }

    public function testAdminMembuatBeritaTerbitDenganIsiDisanitasi(): void
    {
        $r = $this->service()->buat($this->admin, $this->input([
            'isi' => '<p onclick="x()">Halo <strong>dunia</strong><script>alert(1)</script> <a href="javascript:alert(1)">jahat</a> <a href="https://contoh.test" target="_blank">baik</a> <img src="x.png"></p>',
        ]));

        $this->assertSame(1, $r['status']);
        $this->assertStringContainsString('<strong>dunia</strong>', $r['isi']);
        $this->assertDoesNotMatchRegularExpression('/script|onclick|javascript:|<img|target=/i', $r['isi']);
        $this->assertStringContainsString('href="https://contoh.test"', $r['isi']);
        $this->assertSame('0', $r['target']);
    }

    public function testValidasi(): void
    {
        foreach ([
            'judul'       => ['judul' => ' '],
            'id_kategori' => ['id_kategori' => 9999],
            'isi'         => ['isi' => '<p><script>x()</script></p>'],
            'publish_at'  => ['publish_at' => '31-12-2026'],
            'target'      => ['target' => 'abc'],
        ] as $field => $ubah) {
            try {
                $this->service()->buat($this->admin, $this->input($ubah));
                $this->fail("Harus 422: {$field}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->getErrors() ?? [], $field);
            }
        }

        $this->assertSame(0, $this->db->table('news')->countAllResults());
    }

    /**
     * CR-213 (pemeriksaan sanitasi Berita): payload XSS umum dibuang saat simpan, dan yang tampil (detail/daftar/ringkasan)
     * hanya hasil bersih; judul disimpan sebagai teks polos apa adanya (di-escape saat tampil, tidak pernah dirender HTML).
     */
    public function testXssUmumDibuangSaatSimpanDanTampil(): void
    {
        $payload = '<p>Aman</p><img src=x onerror=alert(1)><svg onload=alert(1)><iframe src="https://x.test"></iframe>'
            . '<a href="JaVaScRiPt:alert(1)">a</a><a href="java&#115;cript:alert(1)">b</a><a href="data:text/html;base64,PHNjcmlwdD4=">c</a>'
            . '<a href=" javascript:alert(1)">d</a><p style="background:url(javascript:alert(1))">e</p><details open ontoggle=alert(1)>f</details>'
            . '<object data="x.swf"></object><form action="x"><input></form><a href="https://ok.test" onmouseover="x()">ok</a>';
        $svc = $this->service();
        $id  = $svc->buat($this->admin, $this->input(['judul' => '<script>alert(1)</script> Judul', 'isi' => $payload]))['id'];

        $simpan = (string) $this->db->table('news')->where('id_news', $id)->get()->getRow('news');
        $this->assertDoesNotMatchRegularExpression('/<script|onerror|onload|ontoggle|onmouseover|<iframe|<svg|<img|<object|<form|<input|javascript|data:|style=|<details/i', $simpan);
        $this->assertStringContainsString('<a href="https://ok.test">ok</a>', $simpan);

        $detail = $svc->detail($this->admin, $id);
        $this->assertSame($simpan, $detail['isi']);
        $this->assertSame('<script>alert(1)</script> Judul', $detail['judul'], 'judul teks polos (FE menginterpolasi, tanpa v-html)');
        $this->assertDoesNotMatchRegularExpression('/<|>/', SanitasiBerita::ringkasan($simpan), 'ringkasan teks polos');
    }

    /** CR-213: tanggal terbit hanya `Y-m-d` / `Y-m-d H:i` yang sah, tahun 1900..9999; selain itu 422 (bukan 500/tanggal sampah). */
    public function testTanggalTerbitTidakSahDitolak422(): void
    {
        foreach (['2026-02-30', '2026-13-01', '31-12-2026', '02/12/2026', '2026-12-02T10:00', '2026-12-02 25:00', '0001-01-01', '0999-12-31', '1899-12-31', '10000-01-01', '', ' ', 'abc', '2026-1-5'] as $tgl) {
            try {
                $this->service()->buat($this->admin, $this->input(['publish_at' => $tgl]));
                $this->fail("Harus 422: '{$tgl}'");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('publish_at', $e->getErrors() ?? [], $tgl);
            }
        }

        $this->assertSame(0, $this->db->table('news')->countAllResults());
        $this->assertGreaterThan(0, $this->service()->buat($this->admin, $this->input(['publish_at' => '2026-12-02 08:30']))['id']);
    }

    /** CR-213: judul berbyte UTF-8 tidak sah / berkarakter kontrol ditolak 422 (bukan galat DB / teks rusak tersimpan). */
    public function testJudulTidakSahDitolak(): void
    {
        foreach (["Judul \xC3\x28 rusak", "Judul\x00nol", "Judul\x1Bescape", "Judul\nbaru"] as $judul) {
            try {
                $this->service()->buat($this->admin, $this->input(['judul' => $judul]));
                $this->fail('Harus 422: ' . bin2hex($judul));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('judul', $e->getErrors() ?? []);
            }
        }

        $this->assertSame(0, $this->db->table('news')->countAllResults());
    }

    /** Review CR-213 L-3: tab di tengah judul (berita lama) diubah menjadi spasi, tidak ditolak — berita lama tetap bisa diedit. */
    public function testJudulBerTabDiubahMenjadiSpasi(): void
    {
        $svc = $this->service();
        $id  = $svc->buat($this->admin, $this->input(['judul' => "Judul\tlama\tber-tab"]))['id'];
        $this->assertSame('Judul lama ber-tab', $svc->detail($this->admin, $id)['judul']);

        // Baris lama yang tersimpan ber-tab (impor legacy) tetap bisa diubah dengan judul yang sama.
        $this->db->table('news')->where('id_news', $id)->update(['title' => "Judul\tlama"]);
        $svc->ubah($this->admin, $id, $this->input(['judul' => "Judul\tlama"]));
        $this->assertSame('Judul lama', $svc->detail($this->admin, $id)['judul']);
    }

    public function testBeritaAdminShowNotifNolTanpaNotifDate(): void
    {
        $r   = $this->service()->buat($this->admin, $this->input());
        $row = $this->db->table('news')->where('id_news', $r['id'])->get()->getRowArray();

        $this->assertSame(0, (int) $row['show_notif'], 'NOT NULL DEFAULT 0 (DBV-032)');
        $this->assertNull($row['notif_date']);
    }

    public function testTargetUnitSatkerNonaktifAtauTidakAdaDitolak(): void
    {
        $this->db->table('unit')->where('id_unit', $this->unitB)->update(['status' => 2]);
        $this->db->table('satker')->where('id_satker', $this->satkerB)->update(['status' => 2]);

        foreach ([
            'unit nonaktif'   => (string) $this->unitB,
            'satker nonaktif' => 'sat_' . $this->satkerB,
            'unit tak ada'    => '99999999',
            'satker tak ada'  => 'sat_99999999',
        ] as $label => $token) {
            try {
                $this->service()->buat($this->admin, $this->input(['target' => $token]));
                $this->fail("Harus 422: {$label}");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('target', $e->getErrors() ?? [], $label);
            }
        }

        $this->assertSame(0, $this->db->table('news')->countAllResults());
    }

    public function testAsalPembuatRole3NonaktifDitolak(): void
    {
        $this->db->table('satker')->where('id_satker', $this->satkerA)->update(['status' => 2]);

        try {
            $this->service()->buat($this->satker3A, $this->input(['id_kategori' => $this->kategoriAp]));
            $this->fail('Satker pembuat nonaktif harus ditolak');
        } catch (ApiException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame(0, $this->db->table('news')->countAllResults());
    }

    public function testBarisLegacyKategoriNullTetapTerbaca(): void
    {
        $r = $this->service()->buat($this->admin, $this->input(['judul' => 'Legacy']));
        $this->db->table('news')->where('id_news', $r['id'])->update(['id_news_category' => null]);

        $d = $this->service()->detail($this->admin, $r['id']);
        $this->assertNull($d['id_kategori']);
        $this->assertSame('', $d['kategori']);
        $this->assertSame(['Legacy'], array_column($this->service()->kelola($this->admin, [])['items'], 'judul'));
        $this->assertSame(['Legacy'], array_column($this->service()->portal($this->pegawaiA, [])['items'], 'judul'));
    }

    public function testVisibilitasMenurutTargetJadwalDanPortalSamaDenganDetail(): void
    {
        $svc   = $this->service();
        $semua = $svc->buat($this->admin, $this->input(['judul' => 'Semua']));
        $unitA = $svc->buat($this->admin, $this->input(['judul' => 'Unit A', 'target' => (string) $this->unitA]));
        $satB  = $svc->buat($this->admin, $this->input(['judul' => 'Satker B', 'target' => "sat_{$this->satkerB}"]));
        $nanti = $svc->buat($this->admin, $this->input(['judul' => 'Nanti', 'publish_at' => '2026-12-01']));

        $judul = static fn (array $r): array => array_column($r['items'], 'judul');

        $this->assertEqualsCanonicalizing(['Semua', 'Unit A'], $judul($svc->portal($this->pegawaiA, [])));
        $this->assertEqualsCanonicalizing(['Semua', 'Satker B'], $judul($svc->portal($this->pegawaiB, [])));
        $this->assertEqualsCanonicalizing(['Semua', 'Unit A', 'Satker B'], $judul($svc->portal($this->admin, [])), 'role 1 melihat semua yang terbit');

        // detail memakai aturan yang sama (perbaikan anomali legacy)
        $this->assertSame('Unit A', $svc->detail($this->pegawaiA, $unitA['id'])['judul']);
        foreach ([[$this->pegawaiB, $unitA['id']], [$this->pegawaiA, $satB['id']], [$this->pegawaiA, $nanti['id']]] as [$auth, $id]) {
            try {
                $svc->detail($auth, $id);
                $this->fail('Harus 404');
            } catch (NotFoundException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertNotSame($semua['id'], $nanti['id']);
    }

    public function testPencarianDanFilterKategori(): void
    {
        $svc = $this->service();
        $svc->buat($this->admin, $this->input(['judul' => 'Cuti tahunan', 'isi' => '<p>aturan cuti</p>']));
        $svc->buat($this->admin, $this->input(['judul' => 'Gaji', 'isi' => '<p>kenaikan</p>', 'id_kategori' => $this->kategoriAp]));

        $this->assertSame(['Cuti tahunan'], array_column($svc->portal($this->pegawaiA, ['q' => 'cuti'])['items'], 'judul'));
        $this->assertSame(['Gaji'], array_column($svc->portal($this->pegawaiA, ['kategori' => (string) $this->kategoriAp])['items'], 'judul'));
        $this->assertSame(0, $svc->portal($this->pegawaiA, ['q' => '%'])['total'], 'wildcard dicari sebagai karakter biasa');
    }

    public function testPenulisAsalDanRingkasanUntukPortalDanDetail(): void
    {
        $svc    = $this->service();
        $pusat  = $svc->buat($this->admin, $this->input(['isi' => '<h2>Sub</h2><p>Isi berita</p>']));
        $satker = $svc->buat($this->satker3A, $this->input(['id_kategori' => $this->kategoriAp]));
        $asal   = $this->db->table('news')->where('id_news', $satker['id'])->get()->getRow()->id_satker_creator;

        $this->assertSame(['', 'Sub Isi berita'], [$pusat['asal'], $pusat['ringkasan']]);
        $this->assertSame((string) $this->db->table('satker')->where('id_satker', $asal)->get()->getRow()->satker, $satker['asal']);
        $this->assertNotSame('', $satker['asal']);

        // Pembuat tanpa satker → nama unit.
        $this->db->table('news')->where('id_news', $satker['id'])->update(['id_satker_creator' => null, 'id_unit_creator' => $this->unitA]);
        $this->assertSame((string) $this->db->table('unit')->where('id_unit', $this->unitA)->get()->getRow()->unit, $svc->detail($this->admin, $satker['id'])['asal']);

        $this->assertSame($pusat['penulis'], $svc->portal($this->pegawaiA, [])['items'][0]['penulis']);
        $this->assertNotSame('', $pusat['penulis']);
    }

    public function testRole3MenungguPersetujuanLaluDisetujui(): void
    {
        $svc = $this->service();

        try {
            $svc->buat($this->satker3A, $this->input(['id_kategori' => $this->kategori]));
            $this->fail('Kategori tanpa allow_ap harus ditolak untuk role 3');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('id_kategori', $e->getErrors() ?? []);
        }

        $r = $svc->buat($this->satker3A, $this->input(['id_kategori' => $this->kategoriAp, 'judul' => 'Dari satker']));
        $this->assertSame(0, $r['status']);
        $this->assertSame([], array_column($svc->portal($this->pegawaiA, [])['items'], 'judul'), 'menunggu tidak tampil di portal');
        $this->assertSame(0, $this->db->table('news_flag')->countAllResults());

        // pemilik melihat; satker lain tidak
        $this->assertSame('Dari satker', $svc->detail($this->satker3A, $r['id'])['judul']);
        $this->assertSame(1, $svc->kelola($this->satker3A, [])['total']);
        $this->assertSame(0, $svc->kelola($this->satker3B, [])['total']);
        $this->assertSame(1, $svc->kelola($this->admin, ['status' => '0'])['total']);

        // hanya role 1 yang memproses; alasan wajib saat tolak; hanya status 0
        foreach ([[$this->satker3A, ['aksi' => 'setuju']], [$this->pegawaiA, ['aksi' => 'setuju']]] as [$auth, $in]) {
            try {
                $svc->proses($auth, $r['id'], $in);
                $this->fail('Harus 403');
            } catch (ApiException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }

        try {
            $svc->proses($this->admin, $r['id'], ['aksi' => 'tolak']);
            $this->fail('Alasan wajib');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('alasan', $e->getErrors() ?? []);
        }

        $ok = $svc->proses($this->admin, $r['id'], ['aksi' => 'setuju']);
        $this->assertSame(1, $ok['status']);
        $row = $this->db->table('news')->where('id_news', $r['id'])->get()->getRowArray();
        $this->assertSame(1, (int) $row['show_notif']);
        $this->assertNotNull($row['notif_date'], 'notif_date diisi saat diproses (DBV-032)');
        $this->assertNotNull($row['approved_at']);
        $this->assertNotNull($this->db->table('news_flag')->where('id_news', $r['id'])->get()->getRow()->created_at, 'created_at flag diisi aplikasi');
        $this->assertSame(['Dari satker'], array_column($svc->portal($this->pegawaiA, [])['items'], 'judul'));
        $this->assertGreaterThan(0, $this->db->table('news_flag')->where('id_news', $r['id'])->countAllResults());

        try {
            $svc->proses($this->admin, $r['id'], ['aksi' => 'tolak', 'alasan' => 'x']);
            $this->fail('Sudah diproses');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function testTolakMenyimpanAlasanDanTidakTerbit(): void
    {
        $svc = $this->service();
        $r   = $svc->buat($this->satker3A, $this->input(['id_kategori' => $this->kategoriAp]));
        $t   = $svc->proses($this->admin, $r['id'], ['aksi' => 'tolak', 'alasan' => 'Kurang lengkap']);

        $this->assertSame(2, $t['status']);
        $this->assertSame('Kurang lengkap', $t['alasan']);
        $this->assertSame(['Kurang lengkap'], array_column($svc->kelola($this->satker3A, [])['items'], 'alasan'), 'penulis membaca alasannya di daftar (CR-390)');
        $row = $this->db->table('news')->where('id_news', $r['id'])->get()->getRowArray();
        $this->assertSame(1, (int) $row['show_notif'], 'pembuat role 3 diberi notifikasi juga saat ditolak');
        $this->assertNotNull($row['notif_date'], 'notif_date diisi juga saat tolak');
        $this->assertSame([], array_column($svc->portal($this->pegawaiA, [])['items'], 'judul'));
    }

    /**
     * CR-356 (K-09, putusan Horii 22-12): berita ditolak yang disimpan lagi oleh pembuatnya = diajukan ulang.
     */
    public function testBeritaDitolakDisimpanRole3KembaliMenunggu(): void
    {
        $svc = $this->service();
        $r   = $svc->buat($this->satker3A, $this->input(['id_kategori' => $this->kategoriAp]));
        $svc->proses($this->admin, $r['id'], ['aksi' => 'tolak', 'alasan' => 'Kurang lengkap']);

        $u = $svc->ubah($this->satker3A, $r['id'], $this->input(['id_kategori' => $this->kategoriAp, 'judul' => 'Sudah lengkap']));
        $this->assertSame([0, 'Sudah lengkap'], [$u['status'], $u['judul']]);
        $this->assertSame(1, $svc->proses($this->admin, $r['id'], ['aksi' => 'setuju'])['status'], 'bisa diproses lagi');
    }

    public function testRole3HanyaMengubahMilikSendiriDanKembaliMenungguBilaSaklarAktif(): void
    {
        $konfig = config(\Config\Konten::class);
        $semula = $konfig->beritaUbahRole3KembaliMenunggu;

        $konfig->beritaUbahRole3KembaliMenunggu = true; // [V2] opsional; default = false (paritas legacy, keputusan Horii)

        try {
            $this->jalankanUbahRole3KembaliMenunggu();
        } finally {
            $konfig->beritaUbahRole3KembaliMenunggu = $semula;
        }
    }

    private function jalankanUbahRole3KembaliMenunggu(): void
    {
        $svc = $this->service();
        $r   = $svc->buat($this->satker3A, $this->input(['id_kategori' => $this->kategoriAp]));
        $svc->proses($this->admin, $r['id'], ['aksi' => 'setuju']);

        try {
            $svc->ubah($this->satker3B, $r['id'], $this->input(['id_kategori' => $this->kategoriAp]));
            $this->fail('Bukan milik satker B');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        try {
            $svc->hapus($this->satker3B, $r['id']);
            $this->fail('Bukan milik satker B');
        } catch (NotFoundException) {
            $this->addToAssertionCount(1);
        }

        $u = $svc->ubah($this->satker3A, $r['id'], $this->input(['id_kategori' => $this->kategoriAp, 'judul' => 'Revisi']));
        $this->assertSame(0, $u['status'], '[V2] ubah oleh role 3 kembali ke menunggu');
        $this->assertSame(0, $this->db->table('news_flag')->where('id_news', $r['id'])->countAllResults(), 'penanda dicabut');

        $svc->hapus($this->satker3A, $r['id']);
        $this->assertSame(0, $this->db->table('news')->countAllResults());
    }

    public function testDefaultParitasLegacyUbahRole3TidakMengembalikanKeMenunggu(): void
    {
        // Keputusan Horii (10-11): default langsung berlaku seperti legacy L_news.php:489/:877 [K].
        $this->assertFalse(config(\Config\Konten::class)->beritaUbahRole3KembaliMenunggu);

        $svc = $this->service();
        $r   = $svc->buat($this->satker3A, $this->input(['id_kategori' => $this->kategoriAp]));
        $svc->proses($this->admin, $r['id'], ['aksi' => 'setuju']);

        $u = $svc->ubah($this->satker3A, $r['id'], $this->input(['id_kategori' => $this->kategoriAp, 'judul' => 'Revisi legacy']));

        $this->assertSame(1, $u['status'], 'paritas legacy: status tetap terbit');
        $this->assertSame('Revisi legacy', $u['judul']);
        $this->assertGreaterThan(0, $this->db->table('news_flag')->where('id_news', $r['id'])->countAllResults(), 'penanda tetap');
    }

    public function testAdminUbahTargetMenghitungUlangPenanda(): void
    {
        $svc          = $this->service();
        $r            = $svc->buat($this->admin, $this->input());
        $semuaPenanda = $this->db->table('news_flag')->where('id_news', $r['id'])->countAllResults();
        $this->assertGreaterThanOrEqual(5, $semuaPenanda);

        $svc->ubah($this->admin, $r['id'], $this->input(['target' => "sat_{$this->satkerA}"]));
        $idA = $this->db->table('pengguna')->where('id_satker', (string) $this->satkerA)->countAllResults();
        $this->assertSame($idA, $this->db->table('news_flag')->where('id_news', $r['id'])->countAllResults());
    }

    public function testDibukaMenghapusPenandaPembaca(): void
    {
        $svc = $this->service();
        $svc->buat($this->admin, $this->input(['judul' => 'Satu']));
        $svc->buat($this->admin, $this->input(['judul' => 'Dua']));

        $this->assertSame(2, $svc->jumlahBelumDibuka($this->pegawaiA));
        $svc->dibuka($this->pegawaiA);
        $this->assertSame(0, $svc->jumlahBelumDibuka($this->pegawaiA));
        $this->assertSame(2, $svc->jumlahBelumDibuka($this->pegawaiB), 'penanda pembaca lain tetap');
    }

    /** CR-364: penanda berita terjadwal tidak ikut terhapus saat portal dibuka. */
    public function testDibukaMempertahankanPenandaBeritaTerjadwal(): void
    {
        $svc = $this->service();
        $svc->buat($this->admin, $this->input(['judul' => 'Terbit']));
        $jadwal = $svc->buat($this->admin, $this->input(['judul' => 'Terjadwal', 'publish_at' => '2026-12-01']));

        $svc->dibuka($this->pegawaiA);
        $sisa = $this->db->table('news_flag')->select('id_news')->where('id_user', $this->pegawaiA->idPengguna())->get()->getResultArray();
        $this->assertSame([$jadwal['id']], array_map('intval', array_column($sisa, 'id_news')));
    }

    /** CR-364: target dicocokkan dengan jabatan terakhir pegawai, walau salinan unit/satker di akun masih lama. */
    public function testTargetMengikutiJabatanTerakhirBukanAkun(): void
    {
        $this->db->table('pegawai_mutasi_jabatan')->where('nip', $this->pegawaiA->nip())->update(['id_unit' => $this->unitB, 'id_satker' => $this->satkerB]);
        $svc     = $this->service();
        $untukB  = $svc->buat($this->admin, $this->input(['judul' => 'Satker B', 'target' => "sat_{$this->satkerB}"]));
        $unitB   = $svc->buat($this->admin, $this->input(['judul' => 'Unit B', 'target' => (string) $this->unitB]));
        $untukA  = $svc->buat($this->admin, $this->input(['judul' => 'Satker A', 'target' => "sat_{$this->satkerA}"]));
        $penanda = array_map('intval', array_column($this->db->table('news_flag')->select('id_news')->where('id_user', $this->pegawaiA->idPengguna())->get()->getResultArray(), 'id_news'));

        $this->assertEqualsCanonicalizing([$untukB['id'], $unitB['id']], $penanda);
        $this->assertSame(2, $svc->jumlahBelumDibuka($this->pegawaiA));
        $this->assertNotContains($untukA['id'], $penanda);
        $this->assertSame('Satker B', $svc->detail($this->pegawaiA, $untukB['id'])['judul']);

        $this->expectException(\App\Exceptions\NotFoundException::class);
        $svc->detail($this->pegawaiA, $untukA['id']);
    }

    public function testKelolaDitolakUntukRoleLain(): void
    {
        $this->expectException(ApiException::class);
        $this->service()->kelola($this->pegawaiA, []);
    }

    public function testMasterKategoriTanpaAllowApDisimpanSebagaiDua(): void
    {
        $m     = new MasterKontenService(JenisMaster::BeritaKategori, $this->db);
        $tanpa = $m->simpan(null, 'Tanpa Persetujuan', 0, 1);

        $this->assertSame(2, $tanpa['allow_ap'], 'allow_ap 1 = role 3 boleh, 2 = tidak (DBV-032)');
        $this->assertSame(2, (int) $this->db->table('news_category')->where('id_news_category', $tanpa['id'])->get()->getRow()->allow_ap);
        $this->assertSame(1, $m->simpan(null, 'Dengan Persetujuan', 1, 1)['allow_ap']);
    }

    public function testMasterKategoriNamaUnikUrutanStatusDanHapus(): void
    {
        $m = new MasterKontenService(JenisMaster::BeritaKategori, $this->db);

        $baru = $m->simpan(null, 'Kesehatan', 1, 1);
        $this->assertSame(['Kesehatan', 1, 1], [$baru['nama'], $baru['allow_ap'], $baru['status']]);

        try {
            $m->simpan(null, 'Kesehatan', 0, 1);
            $this->fail('Nama harus unik');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        $urut = array_column($m->daftar($this->admin), 'nama');
        $this->assertSame('Kesehatan', end($urut));
        $m->geser($baru['id'], 'naik', 1);
        $this->assertSame($baru['id'], $m->daftar($this->admin)[1]['id']);

        $m->setStatus($baru['id'], '2', 1);
        $this->assertSame([], array_values(array_filter($m->aktif(), static fn (array $a): bool => $a['nama'] === 'Kesehatan')));
        $m->setStatus($baru['id'], '1', 1);

        // kategori yang dipakai berita tidak bisa dihapus; yang belum dipakai dihapus lunak (status 10) dan bisa dipulihkan
        $this->service()->buat($this->admin, $this->input(['id_kategori' => $this->kategori]));

        try {
            $m->hapus($this->kategori, 1);
            $this->fail('Masih dipakai');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $m->hapus($baru['id'], 1);
        $this->assertSame(10, (int) $this->db->table('news_category')->where('id_news_category', $baru['id'])->get()->getRow()->status);
        $m->setStatus($baru['id'], '1', 1);
        $this->assertSame(1, (int) $this->db->table('news_category')->where('id_news_category', $baru['id'])->get()->getRow()->status);
    }

    public function testRole3HanyaMelihatKategoriAllowApDanTidakBolehMenulis(): void
    {
        $m = new MasterKontenService(JenisMaster::BeritaKategori, $this->db);

        $this->assertSame(['Pengumuman Satker'], array_column($m->daftar($this->satker3A), 'nama'));

        $this->expectException(ApiException::class);
        (new MasterKontenService(JenisMaster::DiboJenis, $this->db))->daftar($this->satker3A);
    }

    // ------------------------------------------------------------------

    private function service(): BeritaService
    {
        return new BeritaService(
            $this->db,
            null,
            static fn (): DateTimeImmutable => new DateTimeImmutable('2026-11-15 05:00:00', new DateTimeZone('UTC')),
        );
    }

    /**
     * @param array<string, mixed> $o
     *
     * @return array<string, mixed>
     */
    private function input(array $o = []): array
    {
        return $o + ['judul' => 'Judul uji', 'id_kategori' => $this->kategori, 'isi' => '<p>Isi berita</p>', 'publish_at' => '2026-11-01', 'target' => '0'];
    }

    private function buatKategori(string $nama, int $allowAp): int
    {
        $this->db->table('news_category')->insert(['category' => $nama, 'allow_ap' => $allowAp, 'order' => (int) $this->db->table('news_category')->countAllResults() + 1]);

        return (int) $this->db->insertID();
    }
}
