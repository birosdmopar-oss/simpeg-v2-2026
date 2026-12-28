<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Constants\Role;
use App\Exceptions\ApiException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\StorageAdapterInterface;
use App\Libraries\Kepegawaian\Lampiran\ValidasiBerkas;
use App\Models\AuditLogModel;
use App\Models\Disiplin\DisPenyampaianModel;
use App\Models\Disiplin\DisUpayaAdministratifModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Disiplin;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Menu pegawai modul Disiplin (MAKE-516; PRD §7.7 menu pegawai, §7.8 Beranda; kontrak beku README bagian MAKE-516):
 * `saya/keputusan` (+ `dilihat`, unduh D5.1/D6.1, pengajuan upaya administratif oleh terlapor + N08) dan `saya/beranda`.
 *
 * - Hanya akun role 2/6/7 ber-NIP pegawai (selain itu 403 `bukan_pegawai`); data hanya milik NIP akun; kasus lain → 404 (AC-D07.12).
 * - "Keputusan tampil" = kasus jalur disiplin milik NIP akun dengan `dis_penyampaian` fase `masa`/`selesai` (asumsi 2, disetujui).
 * - DTO tanpa pelapor, uraian, isian Tahap 2–4, pelanggaran/diktum, penandatangan; memuat jabatan pejabat penetap (snapshot matriks,
 *   tanpa nama orang) dan pemutus keberatan/banding (keputusan 5 Sahisnu) untuk kalimat "Diajukan kepada <pemutus> dengan tembusan
 *   kepada pejabat yang menetapkan (PP 79/2021 Ps 3–7)".
 * - CR-270: `keputusan.level_penetap` (level baris matriks Tahap 4; `ppk` → kalimat tanpa tembusan [P `pejLvl()`]),
 *   `upaya.lama_hari_kerja` = P07, dan `GET saya/keputusan/{id}` (satu keputusan, akses sama dengan daftar).
 */
final class KeputusanSaya extends LayananDisiplin
{
    public const KODE_BUKAN_PEGAWAI = 'bukan_pegawai';

    /** Dokumen keputusan yang dapat diunduh terlapor (asumsi 4, disetujui). */
    public const DOKUMEN_TERLAPOR = ['D5.1', 'D6.1'];

    /** Kode dokumen pengajuan oleh terlapor: salinan surat (D6.2) + tanda terima (D6.5, DBV-507). */
    public const KODE_SALINAN = 'D6.2';

    public const KODE_TANDA_TERIMA = 'D6.5';

    public const PERNYATAAN = 'Saya menyatakan dokumen yang saya unggah adalah salinan pengajuan yang benar.';

    private const MAKS_ALASAN = 5000;

    private const LABEL_JENIS = ['keberatan' => 'Keberatan', 'banding' => 'Banding'];

    private readonly ?StorageAdapterInterface $storage;

    public function __construct(?BaseConnection $db = null, ?Disiplin $config = null, ?StorageAdapterInterface $storage = null)
    {
        parent::__construct($db, $config);
        $this->storage = $storage;
    }

    /** NIP akun pegawai (role 2/6/7 ber-NIP); selain itu 403 `bukan_pegawai`. */
    public static function nipPegawai(AksesKasus $akses): string
    {
        if ($akses->role === null || ! in_array($akses->role, Role::UL_PEGAWAI, true) || $akses->nip === null || $akses->nip === '') {
            throw new ApiException('Menu ini hanya untuk pegawai.', 403, null, self::KODE_BUKAN_PEGAWAI);
        }

        return $akses->nip;
    }

    /**
     * `GET saya/keputusan?page=&per_page=` (G).
     *
     * @param array<string, mixed> $query
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function daftar(AksesKasus $akses, array $query): array
    {
        $nip     = self::nipPegawai($akses);
        $p       = $this->listQuery($query, []);
        $page    = $p->page();
        $perPage = $this->perHalaman($p);
        $total   = $this->tampil($nip)->countAllResults();
        $rows    = $this->tampil($nip)->select('k.*')->orderBy('py.tgl_diterima', 'DESC')->orderBy('k.id_kasus', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return ['items' => array_map(fn (array $k): array => $this->item($k), $rows), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * `GET saya/keputusan/{id}` (G, CR-270): satu item keputusan milik akun; selain itu 404 (AC-D07.12).
     *
     * @return array<string, mixed>
     */
    public function satu(AksesKasus $akses, int $id): array
    {
        return $this->item($this->milik(self::nipPegawai($akses), $id));
    }

    /**
     * `POST saya/keputusan/{id}/dilihat` (G, BPD-10): isi `dilihat_at` sekali; berikutnya idempoten.
     *
     * @return array{dilihat_pada: string|null}
     */
    public function dilihat(AksesKasus $akses, int $id): array
    {
        $nip = self::nipPegawai($akses);
        $this->milik($nip, $id);

        $this->dalamTransaksi(function () use ($id): void {
            $this->kunci('dis_penyampaian', 'id_kasus', [$id]);
            $py = $this->penyampaian($id);

            if ($py['dilihat_at'] === null) {
                (new DisPenyampaianModel($this->db))->update($id, ['dilihat_at' => self::sekarang()]);
            }
        });

        return ['dilihat_pada' => self::iso($this->penyampaian($id)['dilihat_at'])];
    }

    /**
     * `GET saya/keputusan/{id}/dokumen/{idDokumen}/berkas` (G): hanya versi terakhir D5.1/D6.1 keputusan miliknya; diaudit (BPD-7).
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function unduh(AksesKasus $akses, int $id, int $idDokumen): array
    {
        $nip = self::nipPegawai($akses);
        $this->milik($nip, $id);
        $boleh = array_column($this->dokumen($id), 'id');

        if (! in_array($idDokumen, $boleh, true)) {
            throw new NotFoundException('Dokumen tidak ditemukan.');
        }

        $d       = (array) $this->db->table('dis_dokumen')->where('id_dokumen', $idDokumen)->get()->getRowArray();
        $storage = $this->storage();

        if (! $storage->ada((string) $d['path'])) {
            throw new NotFoundException('Berkas dokumen tidak ditemukan.');
        }

        $isi   = $storage->baca((string) $d['path']);
        $idLog = (new AuditLogModel($this->db))->record(KasusDisiplin::ENTITAS_UNDUH, $idDokumen, AuditLogModel::EVENT_CREATE, null, [
            'id_kasus' => $id, 'kode' => $d['kode'], 'versi' => (int) $d['versi'], 'peran' => 'terlapor',
        ], $akses->idPengguna, $akses->nip);

        if ($idLog <= 0) {
            throw new RuntimeException('Catatan audit modul Disiplin gagal ditulis.');
        }

        return ['isi' => $isi, 'nama' => (string) $d['nama_berkas'], 'mime' => (string) $d['mime']];
    }

    /**
     * `POST saya/keputusan/{id}/upaya-administratif` (G, multipart): pencatatan keberatan/banding oleh terlapor (K-7 = A) + N08.
     *
     * @param array<string, mixed> $in `tgl_pengajuan`, `alasan?`, `pernyataan`
     *
     * @return array<string, mixed> item keputusan
     */
    public function ajukanUpaya(AksesKasus $akses, int $id, array $in, ?UploadedFile $salinan, ?UploadedFile $tandaTerima): array
    {
        $nip    = self::nipPegawai($akses);
        $k      = $this->milik($nip, $id);
        $oleh   = (int) $akses->idPengguna;
        $errors = [];

        $tgl = self::teksDari($in, 'tgl_pengajuan', $errors);

        if (! isset($errors['tgl_pengajuan']) && $tgl === '') {
            $errors['tgl_pengajuan'] = 'Tanggal pengajuan wajib diisi.';
        } elseif (! isset($errors['tgl_pengajuan']) && ! self::tanggalValid($tgl)) {
            $errors['tgl_pengajuan'] = 'Tanggal tidak valid (YYYY-MM-DD).';
        } elseif (! isset($errors['tgl_pengajuan']) && $tgl > self::hariIni()) {
            $errors['tgl_pengajuan'] = 'Tanggal tidak boleh melewati hari ini.';
        }

        $alasan = self::teksDari($in, 'alasan', $errors);

        if (! isset($errors['alasan']) && mb_strlen($alasan) > self::MAKS_ALASAN) {
            $errors['alasan'] = 'Alasan maksimal ' . self::MAKS_ALASAN . ' karakter.';
        }

        if (! in_array($in['pernyataan'] ?? null, [true, 1, '1', 'true'], true)) {
            $errors['pernyataan'] = 'Centang pernyataan bahwa dokumen yang diunggah adalah salinan pengajuan yang benar.';
        }

        $this->periksaBerkas($salinan, ['pdf'], 'salinan_surat', 'Salinan surat wajib berupa PDF.', $errors);
        $this->periksaBerkas($tandaTerima, $this->config->berkasEkstensi, 'tanda_terima', 'Tanda terima hanya PDF, JPG, atau PNG.', $errors);
        $notif = new NotifikasiDisiplin();

        $this->dalamTransaksi(function () use ($k, $id, $tgl, $alasan, $salinan, $tandaTerima, $oleh, $errors, $notif): void {
            $this->kunci('dis_kasus', 'id_kasus', [$id]);
            $kp    = $this->keputusan($id);
            $py    = $this->penyampaian($id);
            $jenis = (string) ($kp['hk_upaya'] ?? '');

            if ($this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->countAllResults() > 0) {
                throw new ApiException('Pengajuan upaya administratif sudah dicatat.', 409, null, 'upaya_sudah_dicatat');
            }

            if (($kp['hasil'] ?? null) !== 'terbukti' || $py['fase'] !== 'masa' || ! in_array($jenis, PenyampaianPenutupan::UPAYA, true)
                || (int) $py['tanpa_upaya'] === 1 || (string) $k['mode'] !== 'normal' || (int) $k['dibatalkan'] === 1) {
                throw self::galatKode('upaya_tidak_tersedia', 'Upaya administratif tidak tersedia untuk keputusan ini.');
            }

            if (self::hariIni() > (string) $py['batas_upaya'] || ($tgl !== '' && ! isset($errors['tgl_pengajuan']) && $tgl > (string) $py['batas_upaya'])) {
                throw self::galatKode('masa_upaya_berakhir', 'Masa pengajuan ' . $jenis . ' sudah berakhir (batas ' . $py['batas_upaya'] . ').', 'tgl_pengajuan');
            }

            if (! isset($errors['tgl_pengajuan']) && $tgl < (string) $py['tgl_diterima']) {
                $errors['tgl_pengajuan'] = 'Tanggal pengajuan tidak boleh sebelum keputusan diterima.';
            }

            self::lemparBilaGalat($errors);
            $now = self::sekarang();

            (new DisUpayaAdministratifModel($this->db))->insert([
                'id_kasus'      => $id,
                'jenis'         => $jenis,
                'tgl_pengajuan' => $tgl,
                'alasan'        => $alasan === '' ? null : $alasan,
                'dicatat_peran' => 'terlapor',
                'dicatat_oleh'  => $oleh,
                'pemutus'       => $jenis === 'banding' ? PenyampaianPenutupan::PEMUTUS_BANDING : $kp['pemutus_keberatan'],
                'created_at'    => $now,
                'updated_at'    => $now,
            ]);

            $dokumen = new DokumenKasus($this->db, $this->config, $this->storage());
            $dokumen->simpan($id, ['kode' => self::KODE_SALINAN, 'tanggal' => $tgl], $salinan, $oleh, 'terlapor');
            $dokumen->simpan($id, ['kode' => self::KODE_TANDA_TERIMA, 'tanggal' => $tgl], $tandaTerima, $oleh, 'terlapor');

            $label = ucfirst($jenis);
            $notif->kirim(
                $id,
                (int) $k['tahap'],
                NotifikasiDisiplin::TIPE_DIAJUKAN,
                PetugasDisiplin::nipAktif($this->db, $this->config->rolePetugas, 'pic'),
                $label . ' dicatat terlapor · ' . $k['nomor'],
                'Terlapor mencatat pengajuan ' . $jenis . ' pada kasus ' . $k['nomor'] . '; catat putusannya di Tahap 6.',
                '/disiplin/kasus/' . $id,
            );
        });

        $notif->enqueue();

        return $this->item($this->milik($nip, $id));
    }

    /**
     * `GET saya/beranda` (G, K-49, AC-D08.5–AC-D08.7): jumlah milik sendiri + statistik anonim tahun berjalan + alamat WBS.
     *
     * @return array{keputusan: int, koreksi_data_diproses: int, statistik: array{tahun: int, teregistrasi: string, selesai: string, keputusan_ditetapkan: string}, wbs_url: string|null}
     */
    public function beranda(AksesKasus $akses): array
    {
        $nip      = self::nipPegawai($akses);
        $tahun    = (int) substr(self::hariIni(), 0, 4);
        $wib      = new DateTimeZone('Asia/Jakarta');
        $utc      = new DateTimeZone('UTC');
        $awal     = (new DateTimeImmutable("{$tahun}-01-01 00:00:00", $wib))->setTimezone($utc)->format('Y-m-d H:i:s');
        $akhir    = (new DateTimeImmutable(($tahun + 1) . '-01-01 00:00:00', $wib))->setTimezone($utc)->format('Y-m-d H:i:s');
        $tahunIni = fn (): BaseBuilder => $this->db->table('dis_kasus')->where('jalur', 'disiplin')->where('created_at >=', $awal)->where('created_at <', $akhir);

        return [
            'keputusan'             => $this->tampil($nip)->countAllResults(),
            'koreksi_data_diproses' => $this->db->table('dis_koreksi_data')->where('nip_pemohon', $nip)->where('status', 'diajukan')->countAllResults(),
            'statistik'             => [
                'tahun'                => $tahun,
                'teregistrasi'         => self::samar($tahunIni()->countAllResults()),
                'selesai'              => self::samar($tahunIni()->where('keadaan', 'selesai')->countAllResults()),
                'keputusan_ditetapkan' => self::samar($tahunIni()->where('tahap >=', 6)->countAllResults()),
            ],
            'wbs_url' => self::urlWbs($this->config->wbsUrl),
        ];
    }

    /** Angka statistik anonim: 0–4 → "<5" (AC-D08.6, FD-24). */
    public static function samar(int $n): string
    {
        return $n < 5 ? '<5' : (string) $n;
    }

    /** Alamat WBS hanya URL `https://` yang sah, selain itu null (AC-D08.7). */
    public static function urlWbs(string $url): ?string
    {
        $url = trim($url);

        return str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL) !== false ? $url : null;
    }

    /**
     * Kasus berefektif milik NIP (pilihan form Koreksi Data, asumsi 9).
     *
     * @return list<array{id: int, nomor: string, hukuman: string|null}>
     */
    public function kasusBerefektif(string $nip): array
    {
        $rows = $this->tampil($nip)->select('k.id_kasus, k.nomor, dkp.hk_nama')
            ->join('dis_keputusan dkp', 'dkp.id_kasus = k.id_kasus', 'left')
            ->where('py.tgl_efektif IS NOT NULL', null, false)->orderBy('k.id_kasus', 'DESC')->get()->getResultArray();

        return array_map(static fn (array $r): array => ['id' => (int) $r['id_kasus'], 'nomor' => (string) $r['nomor'], 'hukuman' => $r['hk_nama']], $rows);
    }

    /**
     * Baris kasus milik NIP yang keputusannya tampil; selain itu 404 (AC-D07.12).
     *
     * @return array<string, mixed>
     */
    public function milik(string $nip, int $id): array
    {
        $k = $this->tampil($nip)->select('k.*')->where('k.id_kasus', $id)->get()->getRowArray();

        if (! is_array($k)) {
            throw new NotFoundException('Keputusan tidak ditemukan.');
        }

        return $k;
    }

    /** Kueri dasar "keputusan tampil" milik NIP (asumsi 2). */
    private function tampil(string $nip): BaseBuilder
    {
        return $this->db->table('dis_kasus k')->join('dis_penyampaian py', 'py.id_kasus = k.id_kasus', 'inner')
            ->where('k.nip_terlapor', $nip)->where('k.jalur', 'disiplin')->whereIn('py.fase', ['masa', 'selesai']);
    }

    /**
     * Item keputusan (DTO pegawai, AC-D07.12).
     *
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>
     */
    private function item(array $k): array
    {
        $id       = (int) $k['id_kasus'];
        $kp       = $this->keputusan($id);
        $py       = $this->penyampaian($id);
        $u        = $this->db->table('dis_upaya_administratif')->where('id_kasus', $id)->get()->getRowArray();
        $hariIni  = self::hariIni();
        $terbukti = ($kp['hasil'] ?? null) === 'terbukti';
        $status   = $this->status($k, $kp, $py, is_array($u) ? $u : null, $hariIni);
        $jenis    = $terbukti && in_array($kp['hk_upaya'] ?? null, PenyampaianPenutupan::UPAYA, true) ? (string) $kp['hk_upaya'] : null;
        $batal    = in_array($status, ['dibatalkan_koreksi', 'dicabut', 'dibatalkan'], true);

        return [
            'id'      => $id,
            'nomor'   => (string) $k['nomor'],
            'judul'   => $batal ? 'Keputusan dibatalkan' : ($terbukti ? 'Hukuman disiplin ' . $kp['hk_tingkat'] : 'Tidak terbukti melakukan pelanggaran'),
            'hasil'   => $kp['hasil'] ?? null,
            'status'  => $status,
            'hukuman' => $terbukti ? [
                'nama'       => $kp['hk_nama'],
                'tingkat'    => $kp['hk_tingkat'],
                'masa_bulan' => $kp['hk_masa_bulan'] === null ? null : (int) $kp['hk_masa_bulan'],
            ] : null,
            // Keputusan 5 Sahisnu: jabatan pejabat penetap (snapshot matriks, tanpa nama orang); tanpa penandatangan/pelanggaran/diktum.
            // CR-270: level baris matriks pejabat penetap (aturan tembusan [P `pejLvl()`]: `ppk` → tanpa kalimat tembusan).
            'keputusan' => [
                'nomor'           => $kp['nomor'] ?? null,
                'tanggal'         => $kp['tanggal'] ?? null,
                'pejabat_penetap' => $kp['pejabat_penetap'] ?? null,
                'level_penetap'   => $this->levelPenetap($id),
            ],
            'penyampaian' => [
                'tgl_penyampaian' => $py['tgl_penyampaian'],
                'hadir'           => $py['hadir'] === null ? null : (int) $py['hadir'] === 1,
                'tgl_diterima'    => $py['tgl_diterima'],
            ],
            'upaya'             => $terbukti ? $this->upaya($k, $kp, $py, is_array($u) ? $u : null, $jenis, $hariIni) : null,
            'rencana_efektif'   => $py['rencana_efektif'],
            'tgl_efektif'       => $py['tgl_efektif'],
            'tgl_akhir'         => $py['tgl_akhir'],
            'kemajuan'          => self::kemajuan($py, is_array($u) ? $u : null, $jenis),
            'dampak'            => $py['tgl_efektif'] === null ? null : $this->dampak($id, $kp),
            'dokumen'           => array_map(static fn (array $d): array => ['id' => $d['id'], 'kode' => $d['kode'], 'nama' => $d['nama']], $this->dokumen($id)),
            'bisa_koreksi_data' => $py['tgl_efektif'] !== null,
            'dilihat_pada'      => self::iso($py['dilihat_at']),
        ];
    }

    /**
     * @param array<string, mixed>      $k
     * @param array<string, mixed>      $kp
     * @param array<string, mixed>      $py
     * @param array<string, mixed>|null $u
     */
    private function status(array $k, array $kp, array $py, ?array $u, string $hariIni): string
    {
        $putusan = $u['putusan'] ?? null;

        return match (true) {
            (int) $k['dibatalkan'] === 1                                                                      => 'dibatalkan_koreksi',
            $putusan === 'mencabut'                                                                           => 'dicabut',
            $putusan === 'membatalkan'                                                                        => 'dibatalkan',
            ($kp['hasil'] ?? null) !== 'terbukti'                                                             => 'tidak_terbukti',
            (string) $k['mode'] === 'koreksi'                                                                 => 'koreksi',
            $py['tgl_efektif'] !== null && $py['tgl_akhir'] !== null && (string) $py['tgl_akhir'] <= $hariIni => 'berakhir',
            $py['tgl_efektif'] !== null                                                                       => 'efektif',
            $u !== null && $putusan === null                                                                  => 'menunggu_putusan',
            $u !== null                                                                                       => 'upaya_diputus',
            $py['fase'] === 'masa' && in_array($kp['hk_upaya'] ?? null, PenyampaianPenutupan::UPAYA, true) && (int) $py['tanpa_upaya'] === 0
                && is_string($py['batas_upaya']) && $hariIni <= $py['batas_upaya'] => 'masa_upaya',
            default                                                                => 'menunggu_efektif',
        };
    }

    /**
     * @param array<string, mixed>      $k
     * @param array<string, mixed>      $kp
     * @param array<string, mixed>      $py
     * @param array<string, mixed>|null $u
     *
     * @return array<string, mixed>
     */
    private function upaya(array $k, array $kp, array $py, ?array $u, ?string $jenis, string $hariIni): array
    {
        $batas = is_string($py['batas_upaya']) ? $py['batas_upaya'] : null;
        $lewat = $batas !== null && $hariIni > $batas;
        $sisa  = $batas === null || $lewat ? null : HariKerjaDisiplin::selisih($hariIni, $batas, service('hariLiburService')->tanggalLibur($hariIni, $batas));

        $alasan = match (true) {
            $jenis === null                                                  => 'Jenis hukuman ini tanpa upaya administratif.',
            $u !== null                                                      => 'Pengajuan ' . $jenis . ' sudah dicatat.',
            (int) $py['tanpa_upaya'] === 1                                   => 'Keputusan ditandai tanpa upaya administratif.',
            $py['fase'] !== 'masa'                                           => 'Masa upaya administratif sudah selesai.',
            $lewat                                                           => 'Masa pengajuan ' . $jenis . ' sudah berakhir.',
            (string) $k['mode'] !== 'normal' || (int) $k['dibatalkan'] === 1 => 'Upaya administratif tidak tersedia.',
            default                                                          => null,
        };

        return [
            'jenis'             => $jenis,
            'lama_hari_kerja'   => $jenis === null ? null : (new ParameterDisiplin($this->db, $this->config))->nilai('P07'),
            'pemutus'           => $jenis === null ? null : ($u !== null && $u['pemutus'] !== null ? $u['pemutus'] : ($jenis === 'banding' ? PenyampaianPenutupan::PEMUTUS_BANDING : $kp['pemutus_keberatan'])),
            'batas'             => $batas,
            'sisa_hari_kerja'   => $sisa,
            'masa_lewat'        => $lewat,
            'bisa_dicatat'      => $alasan === null,
            'alasan_tidak_bisa' => $alasan,
            'pengajuan'         => $u === null ? null : [
                'jenis'         => (string) $u['jenis'],
                'tgl_pengajuan' => $u['tgl_pengajuan'],
                'dicatat_peran' => (string) $u['dicatat_peran'],
                'putusan'       => $u['putusan'],
                'putusan_label' => $u['putusan'] === null ? null : (PenyampaianPenutupan::LABEL_PUTUSAN[(string) $u['putusan']] ?? null),
                'nomor_putusan' => $u['nomor_putusan'],
                'tgl_putusan'   => $u['tgl_putusan'],
                'tgl_berlaku'   => $u['tgl_berlaku'],
            ],
        ];
    }

    /**
     * Bar kemajuan 4 langkah [P `vKeputusan()`].
     *
     * @param array<string, mixed>      $py
     * @param array<string, mixed>|null $u
     *
     * @return list<array{langkah: string, label: string, keterangan: string|null, selesai: bool}>
     */
    private static function kemajuan(array $py, ?array $u, ?string $jenis): array
    {
        $label = self::LABEL_JENIS[$jenis ?? ''] ?? null;

        if ($u !== null) {
            $diputus  = $u['putusan'] !== null;
            $langkahU = [
                'langkah'    => 'upaya',
                'label'      => ($label ?? 'Upaya') . ($diputus ? ' diputus' : ' diproses'),
                'keterangan' => $diputus ? (PenyampaianPenutupan::LABEL_PUTUSAN[(string) $u['putusan']] ?? null) : null,
                'selesai'    => $diputus,
            ];
        } else {
            $langkahU = [
                'langkah'    => 'upaya',
                'label'      => $label === null ? 'Masa upaya administratif' : 'Masa ' . strtolower($label),
                'keterangan' => $label === null ? 'Tidak tersedia' : (is_string($py['batas_upaya']) ? 's.d. ' . $py['batas_upaya'] : null),
                'selesai'    => $py['fase'] === 'selesai' || $py['tgl_efektif'] !== null,
            ];
        }

        return [
            ['langkah' => 'disampaikan', 'label' => 'Disampaikan', 'keterangan' => $py['tgl_penyampaian'], 'selesai' => $py['tgl_penyampaian'] !== null],
            ['langkah' => 'diterima', 'label' => 'Diterima', 'keterangan' => $py['tgl_diterima'], 'selesai' => $py['tgl_diterima'] !== null],
            $langkahU,
            ['langkah' => 'efektif', 'label' => 'Efektif', 'keterangan' => $py['tgl_efektif'], 'selesai' => $py['tgl_efektif'] !== null],
        ];
    }

    /**
     * Dampak sesudah efektif: keuangan + blokir (asumsi 7: periode mulai = realisasi ?? seharusnya; null sebelum Tahap 8).
     *
     * @param array<string, mixed> $kp
     *
     * @return array<string, mixed>
     */
    private function dampak(int $id, array $kp): array
    {
        $e     = $this->db->table('dis_eksekusi')->select('periode_seharusnya, periode_realisasi')->where('id_kasus', $id)->get()->getRowArray();
        $mulai = is_array($e) ? ($e['periode_realisasi'] ?? $e['periode_seharusnya']) : null;
        $masa  = (int) ($kp['hk_masa_bulan'] ?? 0);
        $akhir = is_string($mulai) && $masa > 0 ? (new DateTimeImmutable($mulai . '-01'))->modify('+' . ($masa - 1) . ' month')->format('Y-m') : null;
        $rows  = $this->db->table('dis_blokir')->where('id_kasus', $id)->orderBy('jenis', 'ASC')->get()->getResultArray();

        return [
            'berdampak_keuangan' => (int) ($kp['hk_berdampak_keuangan'] ?? 0) === 1,
            'dampak_keuangan'    => $kp['dampak_keuangan'] ?? null,
            'periode_mulai'      => is_string($mulai) ? $mulai : null,
            'periode_akhir'      => $akhir,
            'blokir'             => array_map(static fn (array $b): array => [
                'jenis'       => (string) $b['jenis'],
                'label'       => $b['jenis'] === 'kgb_pangkat' ? 'KGB dan kenaikan pangkat' : 'Promosi/mutasi',
                'mulai'       => $b['mulai'],
                'akhir'       => $b['akhir'],
                'dibuka_pada' => self::iso($b['dibuka_at']),
            ], $rows),
        ];
    }

    /**
     * Level baris matriks pejabat penetap yang dipilih di Tahap 4 (`dis_analisis.id_matriks`; CR-270). Kolom level tidak di-snapshot di
     * `dis_keputusan`, jadi dibaca dari baris matriks itu [I].
     */
    private function levelPenetap(int $id): ?string
    {
        $level = $this->db->table('dis_analisis a')->select('m.level')
            ->join('dis_matriks_kewenangan m', 'm.id_matriks = a.id_matriks', 'inner')
            ->where('a.id_kasus', $id)->get()->getRow('level');

        return is_string($level) && $level !== '' ? $level : null;
    }

    /**
     * Versi terakhir D5.1/D6.1.
     *
     * @return list<array{id: int, kode: string, nama: string}>
     */
    private function dokumen(int $id): array
    {
        $nama  = array_column($this->db->table('dis_jenis_dokumen')->select('kode, nama')->whereIn('kode', self::DOKUMEN_TERLAPOR)->get()->getResultArray(), 'nama', 'kode');
        $hasil = [];

        foreach (self::DOKUMEN_TERLAPOR as $kode) {
            $d = $this->db->table('dis_dokumen')->select('id_dokumen')->where('id_kasus', $id)->where('kode', $kode)->orderBy('versi', 'DESC')->limit(1)->get()->getRowArray();

            if (is_array($d)) {
                $hasil[] = ['id' => (int) $d['id_dokumen'], 'kode' => $kode, 'nama' => (string) ($nama[$kode] ?? $kode)];
            }
        }

        return $hasil;
    }

    /**
     * @param list<string>          $ekstensi
     * @param array<string, string> $errors
     */
    private function periksaBerkas(?UploadedFile $berkas, array $ekstensi, string $field, string $pesanJenis, array &$errors): void
    {
        if ($berkas === null) {
            $errors[$field] = 'Berkas wajib diunggah.';

            return;
        }

        try {
            ValidasiBerkas::periksaImpor($berkas, $ekstensi, $this->config->berkasMaksMb * 1024 * 1024, $pesanJenis, "Ukuran berkas melebihi {$this->config->berkasMaksMb} MB.", $field);
        } catch (ValidationException $e) {
            $errors[$field] = (string) ($e->getErrors()[$field][0] ?? $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function keputusan(int $id): array
    {
        return $this->db->table('dis_keputusan')->where('id_kasus', $id)->get()->getRowArray() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private function penyampaian(int $id): array
    {
        return (array) $this->db->table('dis_penyampaian')->where('id_kasus', $id)->get()->getRowArray();
    }

    private function storage(): StorageAdapterInterface
    {
        return $this->storage ?? service('storageAdapter');
    }
}
