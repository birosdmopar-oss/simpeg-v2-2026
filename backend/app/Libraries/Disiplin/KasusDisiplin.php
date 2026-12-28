<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ApiException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\StorageAdapterInterface;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;
use App\Models\AuditLogModel;
use App\Models\Disiplin\DisKasusModel;
use App\Models\Disiplin\DisTahapLogModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Disiplin;
use RuntimeException;

/**
 * Kasus disiplin — registrasi, daftar, detail, dokumen, riwayat (D-03, MAKE-504; PRD Disiplin v1.1 §6.1, §7.3). Kontrak:
 * `Controllers/Api/Disiplin/README.md`. Penyelesaian tahap dan buka kembali: `AlurKasus`.
 *
 * - Akses lewat `AksesKasus` (BPD-1): P = PIC aktif, K = Biro Keuangan aktif (hanya kasus tahap ≥ 6 berdampak keuangan, DTO
 *   terbatas BPD-2/FD-06). Kasus di luar cakupan = 404.
 * - Identitas pelapor (NIP/nama/kontak) tidak pernah ada di daftar/detail; dibuka lewat `pelapor()` yang dicatat di audit (K-10 = A).
 * - Tenggat = tanda, bukan penghalang (FD-19): `batas_tahap` = mulai tahap + P08 hari kerja (Tahap 5: P02, MAKE-506);
 *   `lewat_hari` = hari kerja sesudah batas;
 *   `sisa_hari_kerja` = hari kerja sampai batas (null bila lewat/tidak berjalan, CR-262).
 */
final class KasusDisiplin extends LayananDisiplin
{
    public const SARING = ['aktif', 'lewat', 'selesai', 'tidak', 'semua'];

    public const ENTITAS_PELAPOR = 'dis_kasus_pelapor';

    public const ENTITAS_UNDUH = 'dis_dokumen_unduh';

    private const PESAN_TIDAK_BERJALAN = 'Kasus ini tidak sedang berjalan.';

    /**
     * CR-268 (K-48): KPI Tugas Saya "Mendekati tenggat" = kasus berjalan dengan sisa 0..n hari kerja sampai `batas_tahap`.
     * Konstanta kode [I], bukan parameter Disiplin.
     */
    public const BATAS_MENDEKATI_TENGGAT_HK = 2;

    /**
     * D2.2 surat tugas pemeriksaan: versi baru di Tahap 3 seharusnya dengan alasan K04 (peringatan bila tidak, penyisiran 4 CR-412);
     * sesudah Tahap 3 terkunci.
     */
    private const DOKUMEN_SURAT_TUGAS = 'D2.2';

    private const ALASAN_SURAT_TUGAS = 'K04';

    /** Penyisiran 4 (CR-412): D2.2 diganti di Tahap 3 dengan alasan selain K04 → peringatan, bukan 422. */
    public const PESAN_SURAT_TUGAS = 'Surat tugas pemeriksaan (D2.2) diganti di Tahap 3 dengan alasan selain K04 (perubahan susunan tim pemeriksa); pastikan sesuai dokumen.';

    private readonly ?StorageAdapterInterface $storage;

    public function __construct(?BaseConnection $db = null, ?Disiplin $config = null, ?StorageAdapterInterface $storage = null)
    {
        parent::__construct($db, $config);
        $this->storage = $storage;
    }

    /**
     * `GET tugas` (P): KPI + kasus berjalan diurut tenggat (FD-05, FD-19; `mendekati_tenggat` CR-268). `perlu_ditindak` + `koreksi_data` = badge `saya.jumlah_tugas`.
     *
     * @param array<string, mixed> $query `page`, `per_page`
     *
     * @return array<string, mixed>
     */
    public function tugas(AksesKasus $akses, array $query): array
    {
        $akses->wajibPetugas('pic');
        $p       = $this->listQuery($query, []);
        $page    = $p->page();
        $perPage = $this->perHalaman($p);
        $hariIni = self::hariIni();

        // CR-268: sisa 0..2 HK = hari ini ≤ batas < hari kerja ke-3 sesudah hari ini (akhir pekan/libur sesudah hari kerja ke-2 tetap
        // bersisa 2 HK, sama dengan `sisa_hari_kerja`). Kasus menunggu putusan upaya administratif (CR-266) tidak dihitung.
        $batasMendekati = HariKerjaDisiplin::kalenderTambah($hariIni, self::BATAS_MENDEKATI_TENGGAT_HK + 1);

        $berjalan  = fn (): BaseBuilder => $this->db->table('dis_kasus k')->where('k.keadaan', 'berjalan');
        $total     = $berjalan()->countAllResults();
        $mendekati = $berjalan()->where('k.batas_tahap >=', $hariIni)->where('k.batas_tahap <', $batasMendekati)
            ->where('NOT ' . $this->sqlMenungguPutusan('k'), null, false)->countAllResults();
        $rows = $berjalan()->orderBy('batas_tahap IS NULL', '', false)->orderBy('batas_tahap', 'ASC')->orderBy('id_kasus', 'ASC')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return [
            'kpi' => [
                'perlu_ditindak'    => $total,
                'lewat_tenggat'     => $berjalan()->where('k.batas_tahap <', $hariIni)->where('NOT ' . $this->sqlMenungguPutusan('k'), null, false)->countAllResults(),
                'mendekati_tenggat' => $mendekati,
                'koreksi_data'      => $this->db->table('dis_koreksi_data')->where('status', 'diajukan')->countAllResults(),
            ],
            'items'    => $this->ringkas($akses, $rows),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * `GET kasus?q=&tahap=&saring=&page=` (P, K). Biro Keuangan hanya kasus tahap ≥ 6 berdampak keuangan (FD-06).
     *
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function daftar(AksesKasus $akses, array $query): array
    {
        $akses->wajibPetugas();
        $p       = $this->listQuery($query, ['q', 'tahap', 'saring']);
        $q       = $p->string('q');
        $tahap   = $p->string('tahap');
        $saring  = $p->string('saring') === '' ? 'semua' : $p->string('saring');
        $page    = $p->page();
        $perPage = $this->perHalaman($p);
        $hariIni = self::hariIni();

        if (! in_array($saring, self::SARING, true)) {
            throw ValidationException::forField('saring', 'Saringan tidak valid.');
        }

        if ($tahap !== '' && preg_match('/^[1-9]\z/', $tahap) !== 1) {
            throw ValidationException::forField('tahap', 'Tahap tidak valid.');
        }

        $kueri = function () use ($akses, $q, $tahap, $saring, $hariIni): BaseBuilder {
            $b = $this->db->table('dis_kasus k');

            if (! $akses->pic()) {
                $b->where('k.tahap >=', AksesKasus::TAHAP_KEUANGAN)->where('EXISTS (SELECT 1 FROM ' . $this->db->prefixTable('dis_keputusan')
                    . ' dkp WHERE dkp.id_kasus = k.id_kasus AND dkp.hk_berdampak_keuangan = 1)', null, false);
            }

            if ($q !== '') {
                $like = ListQuery::likeLiteral($this->db, $q);
                $b->groupStart()->like('k.nomor', $like, 'both', null, true)->orLike('k.terlapor_nama', $like, 'both', null, true)
                    ->orLike('k.nip_terlapor', $like, 'both', null, true)->groupEnd();
            }

            if ($tahap !== '') {
                $b->where('k.tahap', (int) $tahap);
            }

            if ($saring === 'aktif' || $saring === 'lewat') {
                $b->where('k.keadaan', 'berjalan');
            } elseif ($saring === 'selesai') {
                $b->where('k.keadaan', 'selesai');
            } elseif ($saring === 'tidak') {
                $b->where('k.keadaan', 'tidak_dilanjutkan');
            }

            if ($saring === 'lewat') {
                // CR-266: kasus yang menunggu putusan upaya administratif tidak dihitung lewat tenggat.
                $b->where('k.batas_tahap <', $hariIni)->where('NOT ' . $this->sqlMenungguPutusan('k'), null, false);
            }

            return $b;
        };

        $total = $kueri()->countAllResults();
        $rows  = $kueri()->select('k.*')->orderBy('k.id_kasus', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return ['items' => $this->ringkas($akses, $rows), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * `POST kasus` (P): registrasi Tahap 1 (AC-D03.1..AC-D03.3). Nomor `DT-YYYY-NNNN` dari `dis_penomoran` (tahun WIB).
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed> detail kasus
     */
    public function registrasi(AksesKasus $akses, array $in): array
    {
        $akses->wajibPetugas('pic');
        $kolom = (new RegistrasiKasus($this->db, $this->config))->kolom($in);
        $oleh  = (int) $akses->idPengguna;

        $id = (int) $this->dalamTransaksi(function () use ($kolom, $oleh): int {
            $hariIni = self::hariIni();
            $tahun   = (int) substr($hariIni, 0, 4);
            $urut    = (new PenomoranDisiplin($this->db))->ambil('kasus', $tahun);
            $batas   = $this->batasHari();
            $now     = self::sekarang();

            $id = (int) (new DisKasusModel($this->db))->insert(array_merge($kolom, [
                'nomor'       => PenomoranDisiplin::nomorKasus($tahun, $urut),
                'tahun'       => $tahun,
                'urut'        => $urut,
                'jalur'       => 'disiplin',
                'tahap'       => 1,
                'keadaan'     => 'berjalan',
                'mode'        => 'normal',
                'tahap_mulai' => $hariIni,
                'batas_tahap' => HariKerjaDisiplin::kalenderTambah($hariIni, $batas),
                'dibuat_oleh' => $oleh,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]), true);

            $this->bukaLog($id, 1, $hariIni, $batas, $oleh);

            return $id;
        });

        return $this->detail($akses, $id);
    }

    /**
     * `GET kasus/{id}` (P, K). PIC: data kasus (tanpa identitas pelapor, K-10), isian tahap, kelengkapan tahap berjalan, tenggat,
     * dokumen aktif + versi, kasus induk/tergabung, pemeriksaan otomatis. Biro Keuangan: DTO terbatas (BPD-2).
     *
     * @return array<string, mixed>
     */
    public function detail(AksesKasus $akses, int $id): array
    {
        $kasus = $akses->lihatKasus($id);

        if (! $akses->pic()) {
            return [
                'kasus'     => self::kasusKeuangan($akses->dtoKasus($kasus)),
                'keputusan' => $this->keputusanKeuangan($id),
                'dokumen'   => $this->dokumen($akses, $id),
            ];
        }

        $alur  = new AlurKasus($this->db, $this->config);
        $isian = ['verifikasi' => $alur->isianVerifikasi($id)] + (new PemeriksaanKeputusan($this->db, $this->config))->isian($kasus)
            + (new PenyampaianPenutupan($this->db, $this->config))->isian($kasus)
            + (new KoreksiKasus($this->db, $this->config))->isian($id);

        return [
            'kasus'                => $this->kasusPic($kasus),
            'isian'                => $isian,
            'kelengkapan'          => (string) $kasus['keadaan'] === 'berjalan' ? $alur->kelengkapan($kasus) : null,
            'dokumen'              => $this->dokumen($akses, $id),
            'pemeriksaan_otomatis' => $this->pemeriksaanOtomatis($kasus),
        ];
    }

    /**
     * `GET kasus/{id}/pelapor` (P): identitas pelapor; setiap pembukaan dicatat di audit (K-10 = A, BPD-7).
     *
     * @return array{jenis: string, nip: string|null, nama: string|null, kontak: string|null}
     */
    public function pelapor(AksesKasus $akses, int $id): array
    {
        $akses->wajibPetugas('pic');
        $k    = $akses->lihatKasus($id);
        $nama = $k['pelapor_nama'];

        if ($k['pelapor_jenis'] === 'pegawai' && $k['nip_pelapor'] !== null) {
            $p    = $this->db->table('pegawai')->select('glr_awal, nama, glr_akhir')->where('nip', $k['nip_pelapor'])->get()->getRowArray();
            $nama = is_array($p) ? StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir']) : null;
        }

        $this->catatAudit(self::ENTITAS_PELAPOR, $id, ['id_kasus' => $id, 'nomor' => $k['nomor'], 'pelapor_jenis' => $k['pelapor_jenis']], $akses);

        return [
            'jenis'  => (string) $k['pelapor_jenis'],
            'nip'    => $k['nip_pelapor'],
            'nama'   => $nama,
            'kontak' => $k['pelapor_kontak'],
        ];
    }

    /**
     * `GET kasus/{id}/riwayat` (P): jejak tahap (`dis_tahap_log`) dan semua versi dokumen, urut waktu.
     *
     * @return array{tahap: list<array<string, mixed>>, dokumen: list<array<string, mixed>>}
     */
    public function riwayat(AksesKasus $akses, int $id): array
    {
        $akses->wajibPetugas('pic');
        $akses->lihatKasus($id);

        $log = $this->db->table('dis_tahap_log l')->select('l.*, u.name AS nama_akun, u.username')
            ->join('pengguna u', 'u.id_pengguna = l.oleh', 'left')
            ->where('l.id_kasus', $id)->orderBy('l.id_tahap_log', 'ASC')->get()->getResultArray();

        $dok = $this->db->table('dis_dokumen d')->select('d.id_dokumen, u.name AS nama_akun, u.username')
            ->join('pengguna u', 'u.id_pengguna = d.diunggah_oleh', 'left')
            ->where('d.id_kasus', $id)->orderBy('d.id_dokumen', 'ASC')->get()->getResultArray();
        $dokumen = new DokumenKasus($this->db, $this->config, $this->storage());

        return [
            'tahap' => array_map(static fn (array $r): array => [
                'id'          => (int) $r['id_tahap_log'],
                'jenis'       => (string) $r['jenis'],
                'tahap'       => $r['tahap'] === null ? null : (int) $r['tahap'],
                'mulai'       => $r['mulai'],
                'selesai'     => $r['selesai'],
                'hari_kerja'  => $r['hari_kerja'] === null ? null : (int) $r['hari_kerja'],
                'batas_hari'  => $r['batas_hari'] === null ? null : (int) $r['batas_hari'],
                'lewat'       => (int) $r['lewat'] === 1,
                'oleh'        => self::namaAkun($r),
                'catatan'     => $r['catatan'],
                'dibuat_pada' => self::iso($r['created_at']),
            ], $log),
            'dokumen' => array_map(static fn (array $r): array => $dokumen->detail((int) $r['id_dokumen']) + ['oleh' => self::namaAkun($r)], $dok),
        ];
    }

    /**
     * `POST kasus/{id}/dokumen` (P, multipart): versi baru bila kode sudah ada (FD-09). Hanya kasus berjalan, jenis dokumen jalur
     * kasus dengan tahap ≤ tahap berjalan [I].
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function unggahDokumen(AksesKasus $akses, int $id, array $in, ?UploadedFile $berkas): array
    {
        $akses->wajibPetugas('pic');
        $kasus = $akses->lihatKasus($id);

        if ((string) $kasus['keadaan'] !== 'berjalan') {
            throw self::galatKode('kasus_tidak_berjalan', self::PESAN_TIDAK_BERJALAN);
        }

        $kode  = is_string($in['kode'] ?? null) ? trim($in['kode']) : '';
        $jenis = $this->db->table('dis_jenis_dokumen')->where('kode', $kode)->where('status', self::STATUS_AKTIF)->get()->getRowArray();

        // MAKE-516: dokumen koreksi DK.* (tahap NULL) hanya selama koreksi/pemulihan berjalan, ditautkan ke koreksi aktif.
        if (is_array($jenis) && $jenis['tahap'] === null) {
            $koreksi = (string) $kasus['mode'] === 'koreksi' ? (new KoreksiKasus($this->db, $this->config))->aktif($id) : null;

            if ($koreksi === null) {
                throw ValidationException::forField('kode', 'Dokumen koreksi hanya dapat diunggah selama koreksi/pemulihan berjalan.');
            }

            return (new DokumenKasus($this->db, $this->config, $this->storage()))->simpan($id, $in, $berkas, (int) $akses->idPengguna, 'pic', (int) $koreksi['id_koreksi']);
        }

        if (is_array($jenis) && ((int) $jenis['tahap'] > (int) $kasus['tahap'] || ! in_array($jenis['jalur'], ['semua', $kasus['jalur']], true)
            || ($kode === self::DOKUMEN_SURAT_TUGAS && (int) $kasus['tahap'] > 3))) {
            throw ValidationException::forField('kode', 'Dokumen ini tidak dapat diunggah pada tahap kasus saat ini.');
        }

        // Penyisiran 4 (CR-412, prinsip peringatan): surat tugas pemeriksaan di Tahap 3 diganti dengan alasan versi apa pun yang aktif
        // (K02–K04, diperiksa `DokumenKasus`); selain K04 → peringatan Tahap 3 (`peringatanSuratTugas`). Batas tahap tetap.
        return (new DokumenKasus($this->db, $this->config, $this->storage()))->simpan($id, $in, $berkas, (int) $akses->idPengguna);
    }

    /**
     * `GET kasus/{id}/dokumen/{idDokumen}/berkas` (P; K untuk D5.1/D8.1/D8.2): isi berkas + nama + MIME; unduhan dicatat (BPD-7).
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function unduhDokumen(AksesKasus $akses, int $id, int $idDokumen): array
    {
        $akses->lihatKasus($id);
        $d = $this->db->table('dis_dokumen')->where('id_dokumen', $idDokumen)->where('id_kasus', $id)->get()->getRowArray();

        if (! is_array($d) || ! $akses->bolehLihatDokumen((string) $d['kode'])) {
            throw new NotFoundException('Dokumen tidak ditemukan.');
        }

        $storage = $this->storage();

        if (! $storage->ada((string) $d['path'])) {
            throw new NotFoundException('Berkas dokumen tidak ditemukan.');
        }

        $isi = $storage->baca((string) $d['path']);
        $this->catatAudit(self::ENTITAS_UNDUH, $idDokumen, ['id_kasus' => $id, 'kode' => $d['kode'], 'versi' => (int) $d['versi']], $akses);

        return ['isi' => $isi, 'nama' => (string) $d['nama_berkas'], 'mime' => (string) $d['mime']];
    }

    /**
     * Peringatan Tahap 3 (penyisiran 4, CR-412): versi aktif D2.2 yang diunggah selama Tahap 3 berjalan dengan alasan selain K04.
     *
     * @param array<string, mixed> $k baris `dis_kasus`
     *
     * @return list<array{kolom: string, pesan: string}>
     */
    public function peringatanSuratTugas(array $k): array
    {
        $id  = (int) $k['id_kasus'];
        $dok = $this->db->table('dis_dokumen')->select('versi, kode_alasan, created_at')->where('id_kasus', $id)->where('kode', self::DOKUMEN_SURAT_TUGAS)
            ->orderBy('versi', 'DESC')->limit(1)->get()->getRowArray();

        if (! is_array($dok) || (int) $dok['versi'] < 2 || (string) $dok['kode_alasan'] === self::ALASAN_SURAT_TUGAS) {
            return [];
        }

        $log = $this->db->table('dis_tahap_log')->select('created_at')->where('id_kasus', $id)->where('jenis', 'tahap')->where('tahap', 3)
            ->orderBy('id_tahap_log', 'DESC')->limit(1)->get()->getRowArray();

        return is_array($log) && (string) $dok['created_at'] >= (string) $log['created_at']
            ? [['kolom' => self::DOKUMEN_SURAT_TUGAS, 'pesan' => self::PESAN_SURAT_TUGAS]]
            : [];
    }

    /** Nilai parameter tenggat tahap (hari kerja) saat tahap dimulai: P08 lama setiap tahap; P02 untuk Tahap 5 (AC-D05.8). */
    public function batasHari(string $kode = 'P08'): int
    {
        return (new ParameterDisiplin($this->db, $this->config))->nilai($kode);
    }

    /** Baris `dis_tahap_log` tahap baru terbuka. */
    public function bukaLog(int $idKasus, int $tahap, string $mulai, int $batasHari, int $oleh): void
    {
        (new DisTahapLogModel($this->db))->insert([
            'id_kasus'   => $idKasus,
            'jenis'      => 'tahap',
            'tahap'      => $tahap,
            'mulai'      => $mulai,
            'batas_hari' => $batasHari,
            'lewat'      => 0,
            'oleh'       => $oleh,
            'created_at' => self::sekarang(),
        ]);
    }

    /**
     * Item daftar/tugas per peran (tanpa uraian dan identitas pelapor).
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function ringkas(AksesKasus $akses, array $rows): array
    {
        if (! $akses->pic()) {
            return array_map(static fn (array $r): array => self::kasusKeuangan($akses->dtoKasus($r)), $rows);
        }

        $tenggat = $this->penghitungTenggat($rows);

        return array_map(static function (array $r) use ($tenggat): array {
            $t = $tenggat($r);

            return [
                'id'               => (int) $r['id_kasus'],
                'nomor'            => (string) $r['nomor'],
                'jalur'            => (string) $r['jalur'],
                'tahap'            => (int) $r['tahap'],
                'keadaan'          => (string) $r['keadaan'],
                'mode'             => (string) $r['mode'],
                'terlapor'         => self::terlapor($r),
                'sumber'           => (int) $r['sumber'],
                'tgl_diterima'     => $r['tgl_diterima'],
                'tahap_mulai'      => $r['tahap_mulai'],
                'batas_tahap'      => $r['batas_tahap'],
                'lewat_hari'       => $t['lewat'],
                'sisa_hari_kerja'  => $t['sisa'],
                'menunggu_putusan' => $t['menunggu_putusan'],
                'nomor_arsip'      => $r['nomor_arsip'],
                'dibuat_pada'      => self::iso($r['created_at']),
            ];
        }, $rows);
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private function kasusPic(array $k): array
    {
        $tenggat = $this->penghitungTenggat([$k])($k);

        $induk = $k['id_kasus_induk'] === null ? null
            : $this->db->table('dis_kasus')->select('id_kasus, nomor')->where('id_kasus', (int) $k['id_kasus_induk'])->get()->getRowArray();
        $anak = $this->db->table('dis_kasus')->select('id_kasus, nomor')->where('id_kasus_induk', (int) $k['id_kasus'])
            ->orderBy('id_kasus', 'ASC')->get()->getResultArray();

        return [
            'id'                   => (int) $k['id_kasus'],
            'nomor'                => (string) $k['nomor'],
            'tahun'                => (int) $k['tahun'],
            'jalur'                => (string) $k['jalur'],
            'tahap'                => (int) $k['tahap'],
            'keadaan'              => (string) $k['keadaan'],
            'mode'                 => (string) $k['mode'],
            'tahap_mulai'          => $k['tahap_mulai'],
            'batas_tahap'          => $k['batas_tahap'],
            'lewat_hari'           => $tenggat['lewat'],
            'sisa_hari_kerja'      => $tenggat['sisa'],
            'menunggu_putusan'     => $tenggat['menunggu_putusan'],
            'terlapor'             => self::terlapor($k),
            'sumber'               => (int) $k['sumber'],
            'nomor_sumber'         => $k['nomor_sumber'],
            'tgl_diterima'         => $k['tgl_diterima'],
            'asal_bukti'           => $k['asal_bukti'],
            'pelapor_jenis'        => (string) $k['pelapor_jenis'],
            'uraian'               => (string) $k['uraian'],
            'kasus_induk'          => is_array($induk) ? ['id' => (int) $induk['id_kasus'], 'nomor' => (string) $induk['nomor']] : null,
            'kasus_tergabung'      => array_map(static fn (array $r): array => ['id' => (int) $r['id_kasus'], 'nomor' => (string) $r['nomor']], $anak),
            'itikad_buruk'         => (int) $k['itikad_buruk'] === 1,
            'itikad_buruk_catatan' => $k['itikad_buruk_catatan'],
            'nomor_arsip'          => $k['nomor_arsip'],
            'dibatalkan'           => (int) $k['dibatalkan'] === 1,
            'dibuat_pada'          => self::iso($k['created_at']),
            'diubah_pada'          => self::iso($k['updated_at']),
        ];
    }

    /**
     * Ringkasan keputusan untuk Biro Keuangan (CR-270, [P `vDetail`] peran keuangan): nomor/tanggal keputusan, jenis hukuman yang
     * berlaku (nama, persen tunkin, masa bulan), teks dampak keuangan, tanggal efektif/akhir, dan periode potongan
     * seharusnya/realisasi. Tanpa pelanggaran/diktum, pejabat penetap, penandatangan, maupun isian Tahap 2–4 (BPD-2).
     *
     * @return array{nomor: string|null, tanggal: string|null, hukuman: array{nama: string|null, persen_tunkin: int|null, masa_bulan: int|null}|null, dampak_keuangan: string|null, tgl_efektif: string|null, tgl_akhir: string|null, periode_potongan: array{seharusnya: string|null, realisasi: string|null}}
     */
    private function keputusanKeuangan(int $id): array
    {
        $kp = $this->db->table('dis_keputusan')->select('nomor, tanggal, hasil, hk_nama, hk_persen_tunkin, hk_masa_bulan, dampak_keuangan')
            ->where('id_kasus', $id)->get()->getRowArray() ?? [];
        $py = $this->db->table('dis_penyampaian')->select('tgl_efektif, tgl_akhir')->where('id_kasus', $id)->get()->getRowArray() ?? [];
        $e  = $this->db->table('dis_eksekusi')->select('periode_seharusnya, periode_realisasi')->where('id_kasus', $id)->get()->getRowArray() ?? [];

        return [
            'nomor'   => $kp['nomor'] ?? null,
            'tanggal' => $kp['tanggal'] ?? null,
            'hukuman' => ($kp['hasil'] ?? null) === 'terbukti' ? [
                'nama'          => $kp['hk_nama'] ?? null,
                'persen_tunkin' => isset($kp['hk_persen_tunkin']) ? (int) $kp['hk_persen_tunkin'] : null,
                'masa_bulan'    => isset($kp['hk_masa_bulan']) ? (int) $kp['hk_masa_bulan'] : null,
            ] : null,
            'dampak_keuangan'  => $kp['dampak_keuangan'] ?? null,
            'tgl_efektif'      => $py['tgl_efektif'] ?? null,
            'tgl_akhir'        => $py['tgl_akhir'] ?? null,
            'periode_potongan' => ['seharusnya' => $e['periode_seharusnya'] ?? null, 'realisasi' => $e['periode_realisasi'] ?? null],
        ];
    }

    /**
     * DTO kasus Biro Keuangan dari kolom `AksesKasus::dtoKasus()` (BPD-2).
     *
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private static function kasusKeuangan(array $k): array
    {
        return [
            'id'          => (int) $k['id_kasus'],
            'nomor'       => (string) $k['nomor'],
            'tahap'       => (int) $k['tahap'],
            'keadaan'     => (string) $k['keadaan'],
            'mode'        => (string) $k['mode'],
            'terlapor'    => self::terlapor($k),
            'nomor_arsip' => $k['nomor_arsip'],
            'dibatalkan'  => (int) $k['dibatalkan'] === 1,
        ];
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private static function terlapor(array $k): array
    {
        return [
            'nip'         => (string) $k['nip_terlapor'],
            'nama'        => $k['terlapor_nama'] ?? null,
            'jabatan'     => $k['terlapor_jabatan'] ?? null,
            'unit'        => $k['terlapor_unit'] ?? null,
            'satker'      => $k['terlapor_satker'] ?? null,
            'pangkat_gol' => $k['terlapor_pangkat_gol'] ?? null,
            'nama_atasan' => $k['terlapor_nama_atasan'] ?? null,
            'jenis_asn'   => $k['jenis_asn'] ?? null,
            'penempatan'  => $k['penempatan'] ?? null,
        ];
    }

    /**
     * Dokumen per kode: versi aktif (terakhir) + semua versi; Biro Keuangan hanya kode `DOKUMEN_KEUANGAN`.
     *
     * @return list<array<string, mixed>>
     */
    private function dokumen(AksesKasus $akses, int $id): array
    {
        $nama = array_column($this->db->table('dis_jenis_dokumen')->select('kode, nama')->get()->getResultArray(), 'nama', 'kode');
        $rows = $this->db->table('dis_dokumen')->select('id_dokumen, kode')->where('id_kasus', $id)
            ->orderBy('kode', 'ASC')->orderBy('versi', 'DESC')->get()->getResultArray();
        $svc = new DokumenKasus($this->db, $this->config, $this->storage());
        $per = [];

        foreach ($rows as $r) {
            $kode = (string) $r['kode'];

            if (! $akses->bolehLihatDokumen($kode)) {
                continue;
            }

            $per[$kode] ??= ['kode' => $kode, 'nama' => (string) ($nama[$kode] ?? $kode), 'aktif' => null, 'versi' => []];
            $dto = $svc->detail((int) $r['id_dokumen']);
            $per[$kode]['aktif'] ??= $dto;
            $per[$kode]['versi'][] = $dto;
        }

        return array_values($per);
    }

    /**
     * Pemeriksaan otomatis registrasi [P `autoChk`]: status terlapor saat ini dan peringatan kasus aktif lain (bukan penghalang).
     *
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private function pemeriksaanOtomatis(array $k): array
    {
        $p    = $this->db->table('pegawai')->select('status, id_jenis_pegawai')->where('nip', $k['nip_terlapor'])->get()->getRowArray();
        $lain = $this->db->table('dis_kasus')->select('id_kasus, nomor, tahap')->where('nip_terlapor', $k['nip_terlapor'])
            ->where('keadaan', 'berjalan')->where('id_kasus !=', (int) $k['id_kasus'])->orderBy('id_kasus', 'ASC')->get()->getResultArray();

        return [
            'terlapor_terdaftar' => is_array($p) && (int) $p['status'] === 1 && in_array((int) ($p['id_jenis_pegawai'] ?? 0), [1, 6], true),
            'jenis_asn'          => (string) $k['jenis_asn'],
            'penempatan'         => (string) $k['penempatan'],
            'kasus_aktif_lain'   => array_map(static fn (array $r): array => ['id' => (int) $r['id_kasus'], 'nomor' => (string) $r['nomor'], 'tahap' => (int) $r['tahap']], $lain),
        ];
    }

    /**
     * CR-266 (asumsi 6 MAKE-508): kasus Tahap 6 yang upaya administratifnya sudah diajukan (baris `dis_upaya_administratif` ada,
     * `tgl_pengajuan` NOT NULL) dan putusannya belum dicatat. Kasus ini tidak dihitung lewat tenggat (KPI, saringan, ketepatan
     * waktu SK F.3); tenggat tampil "Menunggu putusan".
     */
    public function sqlMenungguPutusan(string $alias): string
    {
        return "({$alias}.tahap = 6 AND EXISTS (SELECT 1 FROM " . $this->db->prefixTable('dis_upaya_administratif')
            . " dua WHERE dua.id_kasus = {$alias}.id_kasus AND dua.putusan IS NULL))";
    }

    /**
     * Penghitung tenggat per baris kasus (FD-19, CR-262): `lewat` = hari kerja sesudah `batas_tahap` sampai hari ini (WIB);
     * `sisa` = hari kerja sesudah hari ini sampai `batas_tahap` (0 bila batas = hari ini; null bila lewat/tidak berjalan/tanpa
     * batas). Hari libur SIMPEG dimuat sekali untuk rentang semua baris. CR-266: kasus yang menunggu putusan upaya
     * administratif → `menunggu_putusan` true, `lewat` 0, `sisa` null.
     *
     * @param list<array<string, mixed>> $rows
     *
     * @return callable(array<string, mixed>): array{lewat: int, sisa: int|null, menunggu_putusan: bool}
     */
    private function penghitungTenggat(array $rows): callable
    {
        $hariIni = self::hariIni();
        $batas   = [];
        $tahap6  = [];

        foreach ($rows as $r) {
            if ($r['keadaan'] === 'berjalan' && is_string($r['batas_tahap'])) {
                $batas[] = $r['batas_tahap'];
            }

            if ($r['keadaan'] === 'berjalan' && (int) $r['tahap'] === 6) {
                $tahap6[] = (int) $r['id_kasus'];
            }
        }

        $menunggu = $tahap6 === [] ? [] : array_fill_keys(array_map('intval', array_column(
            $this->db->table('dis_upaya_administratif')->select('id_kasus')->whereIn('id_kasus', $tahap6)->where('putusan', null)->get()->getResultArray(),
            'id_kasus',
        )), true);
        $libur = $batas === [] ? [] : service('hariLiburService')->tanggalLibur(min([...$batas, $hariIni]), max([...$batas, $hariIni]));

        return static function (array $r) use ($hariIni, $libur, $menunggu): array {
            if ($r['keadaan'] === 'berjalan' && (int) $r['tahap'] === 6 && isset($menunggu[(int) $r['id_kasus']])) {
                return ['lewat' => 0, 'sisa' => null, 'menunggu_putusan' => true];
            }

            if ($r['keadaan'] !== 'berjalan' || ! is_string($r['batas_tahap'])) {
                return ['lewat' => 0, 'sisa' => null, 'menunggu_putusan' => false];
            }

            if ($r['batas_tahap'] < $hariIni) {
                return ['lewat' => HariKerjaDisiplin::selisih($r['batas_tahap'], $hariIni, $libur), 'sisa' => null, 'menunggu_putusan' => false];
            }

            return ['lewat' => 0, 'sisa' => HariKerjaDisiplin::selisih($hariIni, $r['batas_tahap'], $libur), 'menunggu_putusan' => false];
        };
    }

    /**
     * @param array<string, mixed> $after
     */
    private function catatAudit(string $entitas, int $id, array $after, AksesKasus $akses): void
    {
        $idLog = (new AuditLogModel($this->db))->record($entitas, $id, AuditLogModel::EVENT_CREATE, null, $after, $akses->idPengguna, $akses->nip);

        if ($idLog <= 0) {
            throw new RuntimeException('Catatan audit modul Disiplin gagal ditulis.');
        }
    }

    /**
     * @param array<string, mixed> $r
     */
    private static function namaAkun(array $r): ?string
    {
        $nama = trim((string) ($r['nama_akun'] ?? ''));

        return $nama !== '' ? $nama : ($r['username'] ?? null);
    }

    private function storage(): StorageAdapterInterface
    {
        return $this->storage ?? service('storageAdapter');
    }

    /** 409 `tahap_berubah` (BPD-4). */
    public static function galatTahapBerubah(): ApiException
    {
        return new ApiException('Tahap kasus sudah berubah. Muat ulang halaman.', 409, null, 'tahap_berubah');
    }
}
