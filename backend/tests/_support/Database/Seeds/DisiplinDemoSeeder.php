<?php

declare(strict_types=1);

namespace Tests\Support\Database\Seeds;

use App\Constants\Role;
use App\Exceptions\ApiException;
use App\Libraries\Auth\AuthService;
use App\Libraries\Disiplin\AksesKasus;
use App\Libraries\Disiplin\AlurKasus;
use App\Libraries\Disiplin\HariKerjaDisiplin;
use App\Libraries\Disiplin\KasusDisiplin;
use App\Libraries\Disiplin\KeputusanSaya;
use App\Libraries\Disiplin\KoreksiDataDisiplin;
use App\Libraries\Disiplin\KoreksiKasus;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;
use CodeIgniter\HTTP\Files\UploadedFile;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

/**
 * MAKE-518 — data SINTETIS modul Disiplin untuk app demo lokal (panduan `docs/disiplin/Panduan_Uji_Lokal_Disiplin.md`).
 *
 * Jalankan SESUDAH `php spark migrate --all` dan `MasterDataSeeder` (yang memuat `AuthSeeder`):
 *
 *     php spark db:seed "Tests\Support\Database\Seeds\DisiplinDemoSeeder"
 *
 * Penjaga: menolak berjalan bila nama database (grup koneksi aktif) tidak mengandung `demo` atau `test` (tanpa beda huruf besar/kecil),
 * atau bila `CI_ENVIRONMENT` = production. Idempoten: pegawai, penugasan petugas, dan pemetaan K-28 hanya ditambah bila belum ada;
 * setiap kasus contoh dikenali dari `dis_kasus.nomor_sumber` berawalan `DEMO-DIS-` dan dilewati bila sudah ada.
 *
 * Kasus dibangun lewat pustaka modul yang sama dengan endpoint (`KasusDisiplin`, `AlurKasus`, `KeputusanSaya`, `KoreksiKasus`,
 * `KoreksiDataDisiplin`), sebagai akun PIC demo, sehingga snapshot, log tahap, tenggat, kelengkapan, notifikasi, dan audit konsisten
 * dengan aturan bisnis. Tanggal kejadian dibuat di masa lalu relatif terhadap hari ini (WIB); tidak ada penulisan langsung ke tabel kasus,
 * kecuali MAKE-519: DEMO-DIS-15 dan DEMO-DIS-16 (Tahap 1) dimundurkan tanggal mulai dan tenggatnya KHUSUS data demo agar kartu KPI Tugas
 * Saya "Lewat tenggat" dan "Mendekati tenggat (≤ 2 HK)" dapat diuji visual (`mundurkanTenggat()`: `dis_kasus.tahap_mulai`,
 * `batas_tahap`, `created_at` dan `dis_tahap_log.mulai` diubah bersama, tenggat dihitung ulang dengan `HariKerjaDisiplin` + P08).
 * Tenggat dihitung terhadap tanggal seeder PERTAMA dijalankan; lama-kelamaan DEMO-DIS-16 menjadi lewat tenggat (segarkan dengan
 * reset database demo, panduan §9).
 * Semua NIP dan nama fiktif (repo publik); password akun = `AuthSeeder::PASSWORD`.
 */
class DisiplinDemoSeeder extends Seeder
{
    /** Awalan `dis_kasus.nomor_sumber` kasus contoh (penanda idempoten). */
    public const PENANDA = 'DEMO-DIS-';

    /** Akun AuthSeeder (role 2) yang ditugaskan sebagai PIC Disiplin. */
    public const NIP_PIC = '199002152015022002';

    /** Akun AuthSeeder (role 2) yang ditugaskan sebagai PIC kedua (uji dua PIC, AC-D02.6). */
    public const NIP_PIC_2 = '199112122016122009';

    /** Baris matriks kewenangan non-PPK contoh (prasyarat 0.6 checklist QA): [penetap, level, pemutus keberatan]. */
    public const MATRIKS_DEMO = ['Sekretaris Kementerian (Demo)', 'jptm', 'Menteri Pariwisata selaku PPK (Demo)'];

    /** Akun AuthSeeder (role 2) yang ditugaskan sebagai petugas Biro Keuangan. */
    public const NIP_KEUANGAN = '198809092013092010';

    /** Akun AuthSeeder Super Admin (role 1): Pengaturan dan Jejak Audit. */
    public const NIP_SUPER_ADMIN = '198501012010011001';

    /** Akun AuthSeeder (role 2) yang menjadi terlapor PNS: menu pegawai (Beranda Disiplin, Keputusan Saya, Koreksi Data). */
    public const NIP_TERLAPOR_PNS = '197611112010111011';

    /** Akun AuthSeeder PPPK (role 7) yang menjadi terlapor PPPK: Keputusan Saya dengan dampak keuangan. */
    public const NIP_TERLAPOR_PPPK = '199308082019082007';

    /** Pegawai fiktif tanpa akun, `pegawai.status` 2 (Tidak Aktif): terlapor dengan peringatan K-58 butir K. */
    public const NIP_TIDAK_AKTIF = '198203032008011901';

    /**
     * Pegawai fiktif tanpa akun (terlapor/pelapor kasus contoh lain): [NIP, nama, id_jenis_pegawai]. Daftar (bukan peta ber-kunci
     * NIP): kunci string numerik diubah PHP menjadi int.
     *
     * @var list<array{0: string, 1: string, 2: int}>
     */
    public const PEGAWAI_LAIN = [
        ['198404042009011902', 'Agus Demo', 1],
        ['198505052010011903', 'Sari Demo', 1],
        ['198606062011011904', 'Tono Demo', 1],
        ['198707072012011905', 'Wati Demo', 1],
        ['198808082013011906', 'Yudi Demo', 1],
        ['198909092014011907', 'Lina Demo', 1],
        ['199010102015011908', 'Hadi Demo', 1],
        ['199111112016011909', 'Nina Demo', 1],
        ['199212122017011910', 'Eko Demo', 1],
        ['199301012018011911', 'Fajar Demo', 1],
        ['199402022019011912', 'Gita Demo', 1],
        ['199404042019011913', 'Joko Demo', 1],
        ['199505052020011914', 'Maya Demo', 1],
    ];

    /**
     * Kasus contoh: kode (= akhiran nomor sumber) => keterangan singkat (dipakai panduan dan test). Kode "10".."14" menjadi kunci
     * int (aturan kunci PHP), jadi kode selalu dibentuk ulang dengan sprintf('%02d').
     *
     * @var array<int|string, string>
     */
    public const KASUS = [
        '01' => 'Tahap 1 Registrasi berjalan; terlapor berstatus tidak aktif (peringatan K-58 K)',
        '02' => 'Tahap 2 Verifikasi berjalan; pelapor pegawai',
        '03' => 'Tahap 3 Pemeriksaan berjalan; perkiraan pola "Di luar Tabel 1" dengan uraian',
        '04' => 'Tahap 4 Analisis berjalan',
        '05' => 'Tahap 5 Keputusan berjalan; penandatangan Plt + hukuman berat (peringatan SE BKN)',
        '06' => 'Tahap 6 Penyampaian fase berita acara',
        '07' => 'Tahap 6 masa upaya; penetap non-PPK; keberatan diajukan terlapor dalam batas (menunggu putusan)',
        '08' => 'Tahap 6 masa upaya; keberatan dicatat PIC sesudah batas P07 (peringatan)',
        '09' => 'Tahap 7 Eksekusi SDM berjalan; hukuman berat berdampak keuangan',
        '10' => 'Tahap 8 Eksekusi Keuangan berjalan; PPPK potongan tunjangan kinerja',
        '11' => 'Tahap 9 Penutupan berjalan; teguran lisan',
        '12' => 'Selesai; teguran lisan milik terlapor PNS (ada permohonan Koreksi Data)',
        '13' => 'Selesai; hasil tidak terbukti (pemulihan nama baik)',
        '14' => 'Koreksi/pemulihan FD-21 berjalan (DK.1 belum diunggah, dapat dibatalkan)',
        '15' => 'Tahap 1 Registrasi; lewat tenggat (tenggat dimundurkan khusus data demo, MAKE-519)',
        '16' => 'Tahap 1 Registrasi; mendekati tenggat, sisa ≤ 2 hari kerja (tenggat dimundurkan khusus data demo, MAKE-519)',
    ];

    /** MAKE-519: kasus 15 lewat tenggat sekurang-kurangnya sekian hari kerja saat seeder dijalankan. */
    public const LEWAT_DEMO_HK = 3;

    /** Batas pencarian mundur tanggal mulai kasus 15/16 (hari kalender). */
    private const CARI_HARI_MAKS = 400;

    /** PDF minimal sah (sama dengan berkas uji modul). */
    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

    private const PP = 'PP 94/2021';

    private const TEGURAN = 'Teguran lisan';

    private const PENURUNAN_PANGKAT = 'Penurunan pangkat setingkat lebih rendah selama 1 tahun';

    private const PENURUNAN_JABATAN = 'Penurunan jabatan setingkat lebih rendah selama 12 bulan';

    private const POTONGAN_PPPK = 'Pemotongan tunjangan kinerja 25% selama 6 bulan';

    /** Pemetaan K-28 jenis hukuman Disiplin → `jenis_hukdis` MasterDataSeeder (hanya bila belum dipetakan). */
    private const PEMETAAN = [
        ['PNS', self::TEGURAN, 1],
        ['PPPK', self::POTONGAN_PPPK, 4],
        ['PNS', self::PENURUNAN_JABATAN, 5],
    ];

    private ?AksesKasus $pic = null;

    /** @var list<string> */
    private array $catatan = [];

    /**
     * Penjaga nama database demo/test: nama harus mengandung `demo` atau `test` (tanpa beda huruf besar/kecil).
     */
    public static function pastikanDatabaseDemo(string $nama, ?string $lingkungan = null): void
    {
        if (($lingkungan ?? (defined('ENVIRONMENT') ? ENVIRONMENT : '')) === 'production') {
            throw new RuntimeException('DisiplinDemoSeeder ditolak: CI_ENVIRONMENT = production.');
        }

        if (preg_match('/demo|test/i', $nama) !== 1) {
            throw new RuntimeException("DisiplinDemoSeeder ditolak: nama database \"{$nama}\" harus mengandung \"demo\" atau \"test\".");
        }
    }

    public function run(): void
    {
        self::pastikanDatabaseDemo($this->db->getDatabase());

        if (! $this->db->tableExists($this->db->prefixTable('dis_kasus'), false) || $this->db->table('dis_matriks_kewenangan')->countAllResults() === 0) {
            throw new RuntimeException('DisiplinDemoSeeder: jalankan dulu "php spark migrate --all" (migration modul Disiplin belum lengkap).');
        }

        if ($this->db->table('pengguna')->where('nip', self::NIP_PIC)->countAllResults() === 0) {
            throw new RuntimeException('DisiplinDemoSeeder: akun AuthSeeder belum ada. Jalankan dulu "php spark db:seed \"Tests\\Support\\Database\\Seeds\\MasterDataSeeder\"".');
        }

        $this->siapkanPegawai();
        $this->siapkanPetugas();
        $this->siapkanPemetaan();

        try {
            foreach ($this->kodeKasus() as $kode) {
                $this->kasus($kode);
            }
        } finally {
            service('authContext')->clear();
        }

        foreach ($this->catatan as $baris) {
            $this->tulis($baris);
        }
    }

    /**
     * Kode kasus contoh yang dibuat (dua digit). Dapat dipersempit subkelas test untuk meniru seeder versi lama (MAKE-518: 01–14).
     *
     * @return list<string>
     */
    protected function kodeKasus(): array
    {
        return array_map(static fn (int|string $k): string => sprintf('%02d', $k), array_keys(self::KASUS));
    }

    // -------------------------------------------------------------------- Persiapan (idempoten)

    private function siapkanPegawai(): void
    {
        $this->pegawai(self::NIP_PIC, 'Dewi PIC Demo', 1, 1, 2, 1, 14);
        $this->pegawai(self::NIP_PIC_2, 'Sinta PIC Demo', 1, 1, 3, 1, 14);
        $this->pegawai(self::NIP_KEUANGAN, 'Rahmat Keuangan Demo', 1, 1, 4, 2, 13);
        $this->pegawai(self::NIP_TERLAPOR_PNS, 'Budi Terlapor Demo', 1, 1, 3, 2, 14);
        $this->pegawai(self::NIP_TERLAPOR_PPPK, 'Rina Terlapor PPPK Demo', 6, 1, 4, 3, null);
        $this->pegawai(self::NIP_TIDAK_AKTIF, 'Pegawai Tidak Aktif Demo', 1, 2, 4, 2, 13);

        foreach (self::PEGAWAI_LAIN as [$nip, $nama, $jenis]) {
            $this->pegawai($nip, $nama, $jenis, 1, 4, 2, 13);
        }
    }

    /**
     * Pegawai fiktif + snapshot jabatan (`pegawai_mutasi_jabatan`) + golongan PNS (`pegawai_kp`), masing-masing hanya bila belum ada.
     */
    private function pegawai(string $nip, string $nama, int $jenisPegawai, int $status, int $idJabatan, int $idSatker, ?int $idPangkat): void
    {
        if ($this->db->table('pegawai')->where('nip', $nip)->countAllResults() === 0) {
            $this->db->table('pegawai')->insert([
                'nip'              => $nip,
                'nama'             => $nama,
                'tgl_lahir'        => substr($nip, 0, 4) . '-' . substr($nip, 4, 2) . '-' . substr($nip, 6, 2),
                'jenis_kelamin'    => 1,
                'status'           => $status,
                'id_jenis_pegawai' => $jenisPegawai,
            ]);
        }

        if ($this->db->table('pegawai_mutasi_jabatan')->where('nip', $nip)->countAllResults() === 0) {
            $jabatan = $this->db->table('jabatan')->where('id_jabatan', $idJabatan)->get()->getRowArray();
            $satker  = $this->db->table('satker')->where('id_satker', $idSatker)->get()->getRowArray();

            if (! is_array($jabatan) || ! is_array($satker)) {
                throw new RuntimeException('DisiplinDemoSeeder: master jabatan/satker MasterDataSeeder tidak ditemukan.');
            }

            $unit = $this->db->table('unit')->where('id_unit', (int) $satker['id_unit'])->get()->getRowArray();

            $this->db->table('pegawai_mutasi_jabatan')->insert([
                'nip'                  => $nip,
                'jenis_jabatan'        => 1,
                'jenis_mutasi'         => 1,
                'tmtsk'                => '2020-01-01',
                'id_unit'              => (int) $satker['id_unit'],
                'id_satker'            => $idSatker,
                'id_group_jabatan'     => $jabatan['id_group_jabatan'],
                'id_sub_group_jabatan' => $jabatan['id_sub_group_jabatan'],
                'id_jabatan'           => $idJabatan,
                'unit'                 => is_array($unit) ? $unit['unit'] : null,
                'satker'               => $satker['satker'],
                'jabatan'              => $jabatan['jabatan'],
            ]);
        }

        if ($idPangkat !== null && $this->db->table('pegawai_kp')->where('nip', $nip)->countAllResults() === 0) {
            $pangkat = $this->db->table('pangkat')->where('id_pangkat', $idPangkat)->get()->getRowArray();

            if (! is_array($pangkat)) {
                throw new RuntimeException("DisiplinDemoSeeder: master pangkat {$idPangkat} MasterDataSeeder tidak ditemukan.");
            }

            $this->db->table('pegawai_kp')->insert([
                'nip'         => $nip,
                'tmtsk'       => '2022-04-01',
                'tgl_sk'      => '2022-03-15',
                'jenis_kp'    => 'Reguler',
                'id_jenis_kp' => 1,
                'id_pangkat'  => $idPangkat,
                'gol'         => $pangkat['gol'],
                'ruang'       => $pangkat['ruang'],
                'gol_ruang'   => $pangkat['gol_ruang'],
                'pangkat'     => $pangkat['pangkat'],
            ]);
        }
    }

    private function siapkanPetugas(): void
    {
        foreach ([[self::NIP_PIC, 'pic'], [self::NIP_PIC_2, 'pic'], [self::NIP_KEUANGAN, 'keuangan']] as [$nip, $peran]) {
            $id = (int) $this->akun($nip)['id_pengguna'];

            if ($this->db->table('dis_petugas')->where('id_pengguna', $id)->where('peran', $peran)->countAllResults() === 0) {
                $this->db->table('dis_petugas')->insert(['id_pengguna' => $id, 'peran' => $peran, 'status' => 1]);
            }
        }
    }

    /**
     * Pemetaan K-28 (jenis hukuman → master `jenis_hukdis`) agar Tahap 7 dapat menulis riwayat hukdis; baris yang sudah dipetakan tidak
     * diubah. Ditambah satu baris matriks kewenangan non-PPK contoh bila penetap itu belum ada (seed DBV-501 hanya baris PPK).
     */
    private function siapkanPemetaan(): void
    {
        [$penetap, $level, $pemutus] = self::MATRIKS_DEMO;

        if ($this->db->table('dis_matriks_kewenangan')->where('penetap', $penetap)->countAllResults() === 0) {
            $this->db->table('dis_matriks_kewenangan')->insert([
                'penetap'    => $penetap,
                'level'      => $level,
                'pemutus'    => $pemutus,
                'penetapan'  => 'ditetapkan',
                'order'      => 2,
                'status'     => 1,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]);
        }

        foreach (self::PEMETAAN as [$untuk, $nama, $idJenisHukdis]) {
            if ($this->db->table('jenis_hukdis')->where('id_jenis_hukdis', $idJenisHukdis)->countAllResults() === 0) {
                throw new RuntimeException("DisiplinDemoSeeder: master jenis_hukdis {$idJenisHukdis} MasterDataSeeder tidak ditemukan.");
            }

            $this->db->table('dis_jenis_hukuman')->where('untuk', $untuk)->where('nama', $nama)->where('id_jenis_hukdis', null)
                ->update(['id_jenis_hukdis' => $idJenisHukdis]);
        }
    }

    // -------------------------------------------------------------------- Kasus contoh

    private function kasus(string $kode): void
    {
        $sumber = self::PENANDA . $kode;

        if ($this->db->table('dis_kasus')->where('nomor_sumber', $sumber)->countAllResults() > 0) {
            $this->catatan[] = "Kasus {$sumber} sudah ada, dilewati.";

            return;
        }

        try {
            $id = match ($kode) {
                '01'    => $this->kasusTahap1($sumber),
                '02'    => $this->kasusTahap2($sumber),
                '03'    => $this->kasusTahap3($sumber),
                '04'    => $this->kasusTahap4($sumber),
                '05'    => $this->kasusTahap5Plt($sumber),
                '06'    => $this->kasusTahap6Ba($sumber),
                '07'    => $this->kasusUpayaDalamBatas($sumber),
                '08'    => $this->kasusUpayaLewatBatas($sumber),
                '09'    => $this->kasusTahap7($sumber),
                '10'    => $this->kasusTahap8($sumber),
                '11'    => $this->kasusTahap9($sumber),
                '12'    => $this->kasusSelesai($sumber),
                '13'    => $this->kasusTidakTerbukti($sumber),
                '14'    => $this->kasusKoreksi($sumber),
                '15'    => $this->kasusLewatTenggat($sumber),
                '16'    => $this->kasusMendekatiTenggat($sumber),
                default => throw new RuntimeException("Kode kasus {$kode} tidak dikenal."),
            };
        } catch (ApiException $e) {
            throw new RuntimeException("DisiplinDemoSeeder: kasus {$sumber} gagal: " . $e->getMessage() . ' ' . json_encode($e->getErrors(), JSON_UNESCAPED_UNICODE), 0, $e);
        }

        $nomor           = (string) $this->db->table('dis_kasus')->select('nomor')->where('id_kasus', $id)->get()->getRow('nomor');
        $this->catatan[] = "Kasus {$nomor} ({$sumber}): " . self::KASUS[$kode];
    }

    private function kasusTahap1(string $sumber): int
    {
        return $this->registrasi($sumber, self::NIP_TIDAK_AKTIF, $this->hari(-2));
    }

    private function kasusTahap2(string $sumber): int
    {
        $id = $this->registrasi($sumber, '198404042009011902', $this->hari(-12), '199402022019011912');
        $this->tahap1($id);

        return $id;
    }

    private function kasusTahap3(string $sumber): int
    {
        $id = $this->registrasi($sumber, '198505052010011903', $this->hari(-20));
        $this->tahap1($id);
        $this->tahap2($id, 0);
        $this->unggahSemua($id, ['D3.1', 'D3.2']);

        return $id;
    }

    private function kasusTahap4(string $sumber): int
    {
        $id = $this->registrasi($sumber, '198606062011011904', $this->hari(-30));
        $this->tahap1($id);
        $this->tahap2($id, 2);
        $this->tahap3($id, 'terbukti');

        return $id;
    }

    private function kasusTahap5Plt(string $sumber): int
    {
        $id = $this->sampaiTahap5($sumber, '198707072012011905', $this->hari(-40), 'berat');
        $this->isian($id, [
            'nomor'                 => 'KEP-DEMO/05',
            'tanggal'               => $this->hari(-1),
            'hasil'                 => 'terbukti',
            'id_jenis_hukuman'      => $this->jenis('PNS', self::PENURUNAN_JABATAN),
            'penandatangan'         => 'Plt. Kepala Biro Demo',
            'penandatangan_sebagai' => 'plt',
        ]);
        $this->unggah($id, 'D5.1', ['nomor' => 'KEP-DEMO/05']);

        return $id;
    }

    private function kasusTahap6Ba(string $sumber): int
    {
        $id = $this->sampaiTahap5($sumber, '198808082013011906', $this->hari(-45), 'sedang');
        $this->keputusan($id, 'terbukti', 'PNS', self::PENURUNAN_PANGKAT, $this->hari(-3), 'KEP-DEMO/06');

        return $id;
    }

    private function kasusUpayaDalamBatas(string $sumber): int
    {
        // Penetap non-PPK: Keputusan Saya menampilkan kalimat keberatan dengan tembusan kepada pejabat yang menetapkan. Jenis yang
        // terpetakan K-28 dan berdampak keuangan, supaya penguji dapat meneruskannya sampai Tahap 7–9 (alur E3 checklist QA).
        $id = $this->sampaiTahap5($sumber, self::NIP_TERLAPOR_PNS, $this->hari(-30), 'berat', self::MATRIKS_DEMO[0]);
        $this->keputusan($id, 'terbukti', 'PNS', self::PENURUNAN_JABATAN, $this->hari(-3), 'KEP-DEMO/07');
        $this->penyampaian($id, $this->hari(0));

        // Keberatan diajukan sendiri oleh terlapor (menu Keputusan Saya), dalam batas P07.
        $akses = $this->akses(self::NIP_TERLAPOR_PNS);
        $this->denganBerkas(['salinan.pdf', 'tanda-terima.pdf'], function (array $berkas) use ($akses, $id): void {
            (new KeputusanSaya($this->db))->ajukanUpaya($akses, $id, [
                'tgl_pengajuan' => $this->hari(0),
                'alasan'        => 'Keberatan atas penilaian fakta (data demo).',
                'pernyataan'    => '1',
            ], $berkas[0], $berkas[1]);
        });
        $this->aksesPic();

        return $id;
    }

    private function kasusUpayaLewatBatas(string $sumber): int
    {
        $id = $this->sampaiTahap5($sumber, '198909092014011907', $this->hari(-90), 'sedang');
        $this->keputusan($id, 'terbukti', 'PNS', self::PENURUNAN_PANGKAT, $this->hari(-45), 'KEP-DEMO/08');
        $this->penyampaian($id, $this->hari(-40));

        // Dicatat PIC sesudah batas P07: tersimpan dengan peringatan (K-58 butir G).
        $this->isian($id, ['upaya_tgl_pengajuan' => $this->hari(0), 'upaya_alasan' => 'Keberatan diterima Biro SDMO sesudah batas (data demo).']);

        return $id;
    }

    private function kasusTahap7(string $sumber): int
    {
        $id = $this->sampaiTahap5($sumber, '199010102015011908', $this->hari(-120), 'berat');
        $this->keputusan($id, 'terbukti', 'PNS', self::PENURUNAN_JABATAN, $this->hari(-60), 'KEP-DEMO/09');
        $this->penyampaian($id, $this->hari(-55));
        $this->selesaikan($id, 6);

        return $id;
    }

    private function kasusTahap8(string $sumber): int
    {
        $id = $this->sampaiTahap5($sumber, self::NIP_TERLAPOR_PPPK, $this->hari(-120), 'sedang');
        $this->keputusan($id, 'terbukti', 'PPPK', self::POTONGAN_PPPK, $this->hari(-60), 'KEP-DEMO/10');
        $this->penyampaian($id, $this->hari(-55));
        $this->selesaikan($id, 6);
        $this->selesaikan($id, 7);

        return $id;
    }

    private function kasusTahap9(string $sumber): int
    {
        $id = $this->sampaiTahap5($sumber, '199111112016011909', $this->hari(-120), 'ringan');
        $this->keputusan($id, 'terbukti', 'PNS', self::TEGURAN, $this->hari(-60), 'KEP-DEMO/11');
        $this->penyampaian($id, $this->hari(-55));
        $this->selesaikan($id, 6);
        $this->selesaikan($id, 7);

        return $id;
    }

    private function kasusSelesai(string $sumber): int
    {
        $id = $this->sampaiTahap5($sumber, self::NIP_TERLAPOR_PNS, $this->hari(-150), 'ringan');
        $this->keputusan($id, 'terbukti', 'PNS', self::TEGURAN, $this->hari(-90), 'KEP-DEMO/12');
        $this->penyampaian($id, $this->hari(-85));
        $this->selesaikan($id, 6);
        $this->selesaikan($id, 7);
        $this->tutup($id);

        // Permohonan Koreksi Data oleh terlapor (tampil di Tugas Saya PIC, tab Permohonan koreksi data).
        $akses = $this->akses(self::NIP_TERLAPOR_PNS);
        $this->denganBerkas(['bukti.pdf'], function (array $berkas) use ($akses, $id): void {
            (new KoreksiDataDisiplin($this->db))->ajukan($akses, [
                'id_kasus'   => (string) $id,
                'data'       => 'tanggal_masa',
                'tercatat'   => 'Tanggal berlaku tercatat di riwayat (data demo)',
                'seharusnya' => 'Tanggal berlaku sesuai keputusan (data demo)',
                'penjelasan' => 'Permohonan koreksi contoh untuk uji lokal (data demo).',
            ], $berkas[0]);
        });
        $this->aksesPic();

        return $id;
    }

    private function kasusTidakTerbukti(string $sumber): int
    {
        $id = $this->registrasi($sumber, '199301012018011911', $this->hari(-100));
        $this->tahap1($id);
        $this->tahap2($id, 5);
        $this->tahap3($id, 'tidak_terbukti');
        $this->tahap4($id, 'tidak_terbukti');
        $this->keputusan($id, 'tidak_terbukti', 'PNS', null, $this->hari(-50), 'KEP-DEMO/13');
        $this->penyampaian($id, $this->hari(-45));
        $this->tutup($id);

        return $id;
    }

    private function kasusKoreksi(string $sumber): int
    {
        $id = $this->sampaiTahap5($sumber, '199212122017011910', $this->hari(-150), 'ringan');
        $this->keputusan($id, 'terbukti', 'PNS', self::TEGURAN, $this->hari(-90), 'KEP-DEMO/14');
        $this->penyampaian($id, $this->hari(-85));
        $this->selesaikan($id, 6);
        $this->selesaikan($id, 7);
        $this->tutup($id);

        (new KoreksiKasus($this->db))->mulai($this->aksesPic(), $id, ['dasar' => KoreksiKasus::DASAR[0], 'hasil' => 'tanggal']);

        return $id;
    }

    /** MAKE-519: Tahap 1 dengan tenggat sudah lewat ≥ LEWAT_DEMO_HK hari kerja (khusus data demo). */
    private function kasusLewatTenggat(string $sumber): int
    {
        $hariIni = $this->hari(0);
        $p08     = (new KasusDisiplin($this->db))->batasHari('P08');

        for ($d = 1; $d <= self::CARI_HARI_MAKS; $d++) {
            $mulai = $this->hari(-$d);
            $batas = HariKerjaDisiplin::kalenderTambah($mulai, $p08);

            if ($batas < $hariIni && HariKerjaDisiplin::kalenderSelisih($batas, $hariIni) >= self::LEWAT_DEMO_HK) {
                return $this->kasusTenggatDemo($sumber, '199404042019011913', $mulai, $batas);
            }
        }

        throw new RuntimeException('DisiplinDemoSeeder: tanggal mulai DEMO-DIS-15 (lewat tenggat) tidak ditemukan.');
    }

    /**
     * MAKE-519: Tahap 1 dengan tenggat dalam jendela KPI CR-268 (hari ini ≤ tenggat < hari kerja ke-3 sesudah hari ini). Tanggal mulai
     * dicari mundur dari kemarin; yang pertama masuk jendela memberi sisa terbesar (biasanya 2 HK), sehingga kasus bertahan paling lama
     * sebagai "mendekati" sebelum menjadi lewat.
     */
    private function kasusMendekatiTenggat(string $sumber): int
    {
        $hariIni = $this->hari(0);
        $p08     = (new KasusDisiplin($this->db))->batasHari('P08');
        $jendela = HariKerjaDisiplin::kalenderTambah($hariIni, KasusDisiplin::BATAS_MENDEKATI_TENGGAT_HK + 1);

        for ($d = 1; $d <= self::CARI_HARI_MAKS; $d++) {
            $mulai = $this->hari(-$d);
            $batas = HariKerjaDisiplin::kalenderTambah($mulai, $p08);

            if ($batas < $jendela) {
                if ($batas < $hariIni) {
                    break;
                }

                return $this->kasusTenggatDemo($sumber, '199505052020011914', $mulai, $batas);
            }
        }

        throw new RuntimeException('DisiplinDemoSeeder: tenggat DEMO-DIS-16 tidak dapat ditempatkan di jendela "mendekati" (periksa hari libur).');
    }

    /**
     * Registrasi lewat pustaka modul (Tahap 1, tanpa dokumen), lalu tanggal mulai dan tenggatnya dimundurkan KHUSUS data demo:
     * `dis_kasus.tahap_mulai`/`batas_tahap`/`created_at` dan `dis_tahap_log.mulai`/`created_at` diubah bersama sehingga tenggat =
     * `HariKerjaDisiplin::kalenderTambah(tahap_mulai, P08)`, sama dengan hitungan aplikasi.
     */
    private function kasusTenggatDemo(string $sumber, string $terlapor, string $mulai, string $batas): int
    {
        $diterima = (new DateTimeImmutable($mulai, new DateTimeZone('Asia/Jakarta')))->modify('-3 day')->format('Y-m-d');
        $id       = $this->registrasi($sumber, $terlapor, $diterima);
        $dibuat   = $mulai . ' 01:00:00';

        $this->db->table('dis_kasus')->where('id_kasus', $id)->update(['tahap_mulai' => $mulai, 'batas_tahap' => $batas, 'created_at' => $dibuat]);
        $this->db->table('dis_tahap_log')->where('id_kasus', $id)->where('jenis', 'tahap')->where('tahap', 1)->where('selesai', null)
            ->update(['mulai' => $mulai, 'created_at' => $dibuat]);

        return $id;
    }

    // -------------------------------------------------------------------- Langkah alur (sebagai PIC)

    private function registrasi(string $sumber, string $terlapor, string $tglDiterima, ?string $pelapor = null): int
    {
        $in = [
            'sumber'       => $pelapor === null ? 2 : 1,
            'nomor_sumber' => $sumber,
            'tgl_diterima' => $tglDiterima,
            'nip_terlapor' => $terlapor,
            'uraian'       => 'Uraian dugaan pelanggaran disiplin (data demo, fiktif).',
        ] + ($pelapor === null
            ? ['pelapor_jenis' => 'anonim', 'asal_bukti' => 'Surat tanpa nama melalui kotak pengaduan (data demo)']
            : ['pelapor_jenis' => 'pegawai', 'nip_pelapor' => $pelapor]);

        $data = (new KasusDisiplin($this->db))->registrasi($this->aksesPic(), $in);

        return (int) $data['kasus']['id'];
    }

    private function tahap1(int $id): void
    {
        $this->unggahSemua($id, ['D1.2', 'D1.3']);
        $this->selesaikan($id, 1);
    }

    private function tahap2(int $id, int $polaPerkiraan): void
    {
        $this->unggahSemua($id, ['D2.1', 'D2.2']);
        $this->isian($id, ['hasil' => 'lanjut', 'kewenangan' => 'tim', 'benturan' => 'tidak', 'pola_perkiraan' => $polaPerkiraan] + ($polaPerkiraan === 0
            ? ['pola_lainnya_uraian' => 'Menggunakan kendaraan dinas untuk keperluan pribadi (data demo).']
            : []));
        $this->selesaikan($id, 2);
    }

    private function tahap3(int $id, string $rekomendasi): void
    {
        $this->unggahSemua($id, ['D3.1', 'D3.2', 'D3.3', 'D3.4', 'D3.5']);
        $this->isian($id, [
            'pelaksanaan'     => 'bap',
            'indikasi_pidana' => 'tidak',
            'pola_utama'      => 2,
            'keterkaitan'     => 'kuat',
            'rekomendasi'     => $rekomendasi,
            'dampak'          => 'unit',
            'hal_memberatkan' => 'Dilakukan berulang (data demo).',
            'ketentuan'       => [['peraturan' => self::PP, 'pasal' => '5', 'huruf' => 'a']],
        ]);
        $this->selesaikan($id, 3);
    }

    private function tahap4(int $id, string $usulan, ?string $penetap = null): void
    {
        $q = $this->db->table('dis_matriks_kewenangan')->select('id_matriks')->where('status', 1)->where('penetapan', 'ditetapkan');

        if ($penetap !== null) {
            $q->where('penetap', $penetap);
        }

        $matriks = (int) $q->orderBy('order', 'ASC')->get()->getRow('id_matriks');
        $this->isian($id, ['usulan_tingkat' => $usulan, 'id_matriks' => $matriks]);
        $this->selesaikan($id, 4);
    }

    private function sampaiTahap5(string $sumber, string $terlapor, string $tglDiterima, string $usulan, ?string $penetap = null): int
    {
        $id = $this->registrasi($sumber, $terlapor, $tglDiterima);
        $this->tahap1($id);
        $this->tahap2($id, 2);
        $this->tahap3($id, 'terbukti');
        $this->tahap4($id, $usulan, $penetap);

        return $id;
    }

    /** Tahap 5 lengkap lalu diselesaikan (ke Tahap 6 fase berita acara). */
    private function keputusan(int $id, string $hasil, string $untuk, ?string $jenis, string $tanggal, string $nomor): void
    {
        $this->isian($id, ['nomor' => $nomor, 'tanggal' => $tanggal, 'hasil' => $hasil]
            + ($jenis === null ? [] : ['id_jenis_hukuman' => $this->jenis($untuk, $jenis)]));
        $this->unggah($id, 'D5.1', ['nomor' => $nomor]);
        $this->selesaikan($id, 5);
    }

    /** Berita acara penyampaian (terlapor hadir) lalu diselesaikan: terbukti → fase masa; tidak terbukti → Tahap 9. */
    private function penyampaian(int $id, string $tanggal): void
    {
        $this->isian($id, ['tgl_penyampaian' => $tanggal, 'hadir' => true]);
        $this->unggah($id, 'D6.1', ['nomor' => 'BA-DEMO/' . $id]);
        $this->selesaikan($id, 6);
    }

    /** Tahap 9: centang semua butir wajib jalur kasus lalu tutup. */
    private function tutup(int $id): void
    {
        $detail = (new KasusDisiplin($this->db))->detail($this->aksesPic(), $id);
        $wajib  = $detail['isian']['penutupan']['cek_wajib'] ?? [];
        $this->isian($id, array_fill_keys(is_array($wajib) ? $wajib : [], 1));
        $this->selesaikan($id, 9);
    }

    /**
     * @param array<string, mixed> $in
     */
    private function isian(int $id, array $in): void
    {
        (new AlurKasus($this->db))->isian($this->aksesPic(), $id, $in);
    }

    private function selesaikan(int $id, int $tahap): void
    {
        (new AlurKasus($this->db))->selesaikan($this->aksesPic(), $id, ['tahap' => $tahap]);
    }

    /**
     * @param list<string> $kode
     */
    private function unggahSemua(int $id, array $kode): void
    {
        foreach ($kode as $k) {
            $this->unggah($id, $k, ['nomor' => 'ND-DEMO/' . $k]);
        }
    }

    /**
     * @param array<string, string> $in metadata dokumen (nomor, dsb.)
     */
    private function unggah(int $id, string $kode, array $in): void
    {
        $akses = $this->aksesPic();
        $this->denganBerkas([strtolower(str_replace('.', '-', $kode)) . '-demo.pdf'], function (array $berkas) use ($akses, $id, $kode, $in): void {
            (new KasusDisiplin($this->db))->unggahDokumen($akses, $id, ['kode' => $kode] + $in, $berkas[0]);
        });
    }

    // -------------------------------------------------------------------- Bantuan

    /**
     * Berkas PDF sementara sebagai `UploadedFile` (jalur unggah yang sama dengan endpoint); berkas sementara dihapus sesudahnya.
     *
     * @param list<string>                       $nama
     * @param callable(list<UploadedFile>): void $kerja
     */
    private function denganBerkas(array $nama, callable $kerja): void
    {
        $paths  = [];
        $berkas = [];

        try {
            foreach ($nama as $n) {
                $path = tempnam(sys_get_temp_dir(), 'disdemo');

                if ($path === false || file_put_contents($path, self::PDF) === false) {
                    throw new RuntimeException('DisiplinDemoSeeder: gagal membuat berkas PDF sementara.');
                }

                $paths[]  = $path;
                $berkas[] = new UploadedFile($path, $n, 'application/pdf', strlen(self::PDF), UPLOAD_ERR_OK);
            }

            $kerja($berkas);
        } finally {
            foreach ($paths as $p) {
                if (is_file($p)) {
                    @unlink($p);
                }
            }
        }
    }

    /** Akses + sesi (audit) sebagai PIC demo. */
    private function aksesPic(): AksesKasus
    {
        return $this->pic = $this->akses(self::NIP_PIC);
    }

    /** Akses modul Disiplin untuk akun AuthSeeder `$nip`; klaim sesi (`authContext`) dipasang agar audit mencatat pelaku. */
    private function akses(string $nip): AksesKasus
    {
        $akun = $this->akun($nip);
        service('authContext')->setClaims(AuthService::claimsFor($akun));

        if ($nip === self::NIP_PIC && $this->pic !== null) {
            return $this->pic;
        }

        return new AksesKasus($this->db, (int) $akun['id_pengguna'], (int) $akun['user_level'], $nip);
    }

    /**
     * @return array<string, mixed>
     */
    private function akun(string $nip): array
    {
        $akun = $this->db->table('pengguna')->where('nip', $nip)->get()->getRowArray();

        if (! is_array($akun)) {
            throw new RuntimeException("DisiplinDemoSeeder: akun {$nip} tidak ada (jalankan MasterDataSeeder/AuthSeeder lebih dulu).");
        }

        if (! in_array((int) $akun['user_level'], [Role::SUPER_ADMIN, Role::PEGAWAI, Role::PPPK], true)) {
            throw new RuntimeException("DisiplinDemoSeeder: akun {$nip} ber-role tidak terduga.");
        }

        return $akun;
    }

    private function jenis(string $untuk, string $nama): int
    {
        $id = $this->db->table('dis_jenis_hukuman')->select('id_jenis_hukuman')->where('untuk', $untuk)->where('nama', $nama)->get()->getRow('id_jenis_hukuman');

        if ($id === null) {
            throw new RuntimeException("DisiplinDemoSeeder: jenis hukuman {$untuk} \"{$nama}\" tidak ditemukan (sudah diubah Super Admin?).");
        }

        return (int) $id;
    }

    /** Tanggal WIB `$selisih` hari dari hari ini (negatif = lampau). */
    private function hari(int $selisih): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify(sprintf('%+d day', $selisih))->format('Y-m-d');
    }

    private function tulis(string $baris): void
    {
        if (ENVIRONMENT === 'testing') {
            return;
        }

        try {
            CLI::write($baris);
        } catch (Throwable) {
            // Keluaran informasi saja.
        }
    }
}
