<?php

declare(strict_types=1);

namespace App\Libraries\Dashboard\Dokumen;

use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Dashboard\Beranda\ProyeksiTandaJasa;
use App\Libraries\Dashboard\Statistik\LingkupStatistik;
use App\Libraries\Integrasi\Stat\KalenderStat;
use App\Libraries\Integrasi\Stat\PenyajiStat;
use App\Libraries\Integrasi\Stat\RekomendasiKgb;
use App\Libraries\Integrasi\Stat\RekomendasiKp;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\ListQuery;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;

/**
 * CR-226 (putusan Horii 08-12-2026, spesifikasi `0812_cr226_spesifikasi_dokumen.md` R1): lima dokumen legacy
 * `controllers/hr/Document.php` — Daftar KP (:58-80), Daftar KGB (:106-128), Tanda Jasa (:130-152), Alamat Struktural
 * (:178-200), Ulang Tahun (:202-232); data `libraries/hr/L_document.php` + `L_employee::get_*`.
 *
 * Satu sumber baris untuk JSON dan XLSX (K-1: tanpa PDF, K-2: tanpa CSV). Baris = kolom yang diekspor legacy
 * (`exportOptions ':visible'`, K-3). Kalkulasi KP/KGB/TJ memakai ulang port murni MAKE-061/F-13 ({@see RekomendasiKp},
 * {@see RekomendasiKgb}, {@see ProyeksiTandaJasa}) dengan populasi per lingkup yang sama dengan kartu beranda
 * (`PengingatBeranda`), sehingga hitungan kartu KP/TJ di semua lingkup = jumlah baris dokumen.
 *
 * Aturan per jenis [K] (path:baris di spesifikasi):
 * - KP: PNS aktif; `tgl_kp` (deteksi `get_all_kp`) di tahun berjalan (LD:178-186); satker/unit memakai perilaku
 *   `get_all_kp`. CR-386 (K-23): PNS tanpa pangkat tidak ikut, sama dengan beranda. Filter `periode_kp` april|oktober (K-9).
 * - KGB: K-4 = B per LINGKUP (= beranda): kementerian PNS + PPPK (`id_jenis_pegawai` 1, 6), unit/satker PNS saja; TMT
 *   KGB berikutnya di tahun berjalan (LD:276-283; kartu memakai ≤, sengaja berbeda). Filter `jenis_pegawai` 1|6.
 * - Tanda Jasa: PNS aktif; tahun acuan = tahun berjalan bila bulan < 9, selain itu tahun depan (LD:341-343); baris bila
 *   tanggal penghargaan ≤ `{acuan}-08-01` (LD:346-384), semua lingkup.
 * - Alamat Struktural: aktif, jabatan Nomenklatur (`jenis_jabatan` 1), struktural (`id_group_jabatan` 1) atau
 *   koordinator/subkoordinator (`jenis_jabatan_koord` 1/2), tanpa saring jenis pegawai (LD:454-480, LE:5894-6166).
 *   Filter `eselon` 1..4 (koordinator → 3, subkoordinator → 4, B-7). Teks alamat tanpa HTML (baris dipisah "\n").
 * - Ulang Tahun: aktif, `MONTH(tgl_lahir)` = bulan (MS:220-228); K-5 = A ikut legacy: tanpa saringan lingkup akun
 *   Admin Satker (seluruh kementerian). Filter `bulan` 1..12, default bulan berjalan. Urut tanggal lalu nama (B-6).
 *
 * Urutan: urutan legacy per jenis, lalu `nama`, `nip` (deterministik). Pencarian = nama/NIP (pola F-09).
 */
final class DokumenLanjutan
{
    public const KP = 'kp';

    public const KGB = 'kgb';

    public const TANDA_JASA = 'tanda-jasa';

    public const ALAMAT = 'alamat-struktural';

    public const ULANG_TAHUN = 'ulang-tahun';

    /**
     * @var list<string>
     */
    public const JENIS = [self::KP, self::KGB, self::TANDA_JASA, self::ALAMAT, self::ULANG_TAHUN];

    /**
     * Judul halaman legacy (`$param['page']['title']`); KP memakai nama menunya (CR-397 U-38).
     *
     * @var array<string, string>
     */
    public const JUDUL = [
        self::KP          => 'Daftar Kenaikan Pangkat',
        self::KGB         => 'Kenaikan Gaji Berkala',
        self::TANDA_JASA  => 'Tanda Jasa',
        self::ALAMAT      => 'Alamat Struktural',
        self::ULANG_TAHUN => 'Ulang Tahun',
    ];

    /**
     * Kolom yang tampil dan diekspor legacy (K-3), key → header legacy.
     *
     * @var array<string, array<string, string>>
     */
    public const KOLOM = [
        self::KP => [
            'nama'          => 'NAMA',
            'nip'           => 'NIP',
            'gol_ruang'     => 'KP (GOL)',
            'tmtsk_pangkat' => 'KP (TMT)',
            'periode_kp'    => 'PERIODE KP',
            'pangkat'       => 'PANGKAT',
            'jabatan'       => 'JABATAN',
            'satker'        => 'SATKER',
            'strata'        => 'STRATA',
        ],
        self::KGB => [
            'nama'           => 'NAMA',
            'nip'            => 'NIP',
            'tmtsk_kgb'      => 'TMT KGB',
            'kgb_th'         => 'KGB (TH)',
            'kgb_bl'         => 'KGB (BL)',
            'no_sk_last_kgb' => 'NO SK KGB TERAKHIR',
            'tmtsk_last_kgb' => 'TMT KGB TERAKHIR',
            'gaji_last_kgb'  => 'GAJI KGB TERAKHIR',
            'eselon'         => 'ESELON',
            'jabatan'        => 'JABATAN',
            'satker'         => 'SATKER',
            'gol_ruang'      => 'KP (GOL)',
            'jenis_pegawai'  => 'JENIS PEGAWAI',
        ],
        self::TANDA_JASA => [
            'nama'                     => 'NAMA',
            'nip'                      => 'NIP',
            'tmtsk_cpns'               => 'TMT CPNS',
            'lama_bekerja'             => 'LAMA BEKERJA',
            'tanda_jasa_terakhir'      => 'TANDA JASA TERAKHIR',
            'tgl_penghargaan_terakhir' => 'TGL. PENGHARGAAN TERAKHIR',
            'tanda_jasa'               => 'TANDA JASA BERIKUTNYA',
            'jabatan'                  => 'JABATAN',
            'satker'                   => 'SATKER',
        ],
        // K-3: tanpa FOTO [V2] (legacy mengekspor kolom FOTO kosong); foto lewat `ada_foto` di JSON.
        self::ALAMAT => [
            'nama'          => 'NAMA',
            'nip'           => 'NIP',
            'jabatan'       => 'JABATAN',
            'alamat_kantor' => 'ALAMAT KANTOR',
            'alamat_rumah'  => 'ALAMAT RUMAH',
            'no_hp'         => 'NO. HP',
            'email'         => 'EMAIL',
        ],
        self::ULANG_TAHUN => [
            'nama'      => 'NAMA',
            'nip'       => 'NIP',
            'tgl_lahir' => 'TGL. LAHIR',
            'usia_th'   => 'USIA (TH)',
            'satker'    => 'SATKER',
            'eselon'    => 'ESELON',
            'jabatan'   => 'JABATAN',
        ],
    ];

    /**
     * Parameter filter per jenis (selain `lingkup`, `id`, `search`, `page`, `per_page`).
     *
     * @var array<string, list<string>>
     */
    public const PARAMETER = [
        self::KP          => ['periode_kp'],
        self::KGB         => ['jenis_pegawai'],
        self::TANDA_JASA  => [],
        self::ALAMAT      => ['eselon'],
        self::ULANG_TAHUN => ['bulan'],
    ];

    /**
     * `periode_kp` → bulan legacy `kp_bl` (`date('F')`, V/kp.php:21-26).
     *
     * @var array<string, string>
     */
    public const PERIODE_KP = ['april' => 'April', 'oktober' => 'October'];

    /**
     * @var array<string, string>
     */
    public const LABEL_PERIODE_KP = ['april' => 'April', 'oktober' => 'Oktober'];

    /**
     * @var array<int, string>
     */
    public const LABEL_JENIS_PEGAWAI = ['1' => 'PNS', '6' => 'PPPK'];

    /**
     * Filter Eselon Alamat Struktural (V/alamat_st.php:47-53).
     *
     * @var array<int, string>
     */
    public const LABEL_ESELON = ['1' => 'Eselon I', '2' => 'Eselon II', '3' => 'Koordinator', '4' => 'Subkoordinator'];

    /**
     * @var array<int, string>
     */
    public const BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const BATCH = 1000;

    public function __construct(
        private readonly BaseConnection $db,
        private readonly PegawaiScopeInterface $scope,
        private readonly string $hariIni,
    ) {
    }

    public static function dikenal(string $jenis): bool
    {
        return in_array($jenis, self::JENIS, true);
    }

    /**
     * Validasi filter per jenis → nilai kanonik (422 per kolom). Ulang Tahun: `bulan` kosong = bulan berjalan.
     *
     * @return array<string, string>
     */
    public function filter(string $jenis, ListQuery $q): array
    {
        $f = [];

        switch ($jenis) {
            case self::KP:
                $v = strtolower($q->string('periode_kp'));

                if ($v !== '' && ! isset(self::PERIODE_KP[$v])) {
                    throw ValidationException::forField('periode_kp', 'Periode KP harus april atau oktober.');
                }

                $f['periode_kp'] = $v;
                break;

            case self::KGB:
                $v = $q->string('jenis_pegawai');

                if ($v !== '' && ! isset(self::LABEL_JENIS_PEGAWAI[$v])) {
                    throw ValidationException::forField('jenis_pegawai', 'Jenis pegawai harus 1 (PNS) atau 6 (PPPK).');
                }

                $f['jenis_pegawai'] = $v;
                break;

            case self::ALAMAT:
                $v = $q->string('eselon');

                if ($v !== '' && ! isset(self::LABEL_ESELON[$v])) {
                    throw ValidationException::forField('eselon', 'Eselon harus 1, 2, 3, atau 4.');
                }

                $f['eselon'] = $v;
                break;

            case self::ULANG_TAHUN:
                $v = $q->string('bulan');

                if ($v === '') {
                    $v = (string) (int) substr($this->hariIni, 5, 2);
                } elseif (preg_match('/^(0?[1-9]|1[0-2])$/', $v) !== 1) {
                    throw ValidationException::forField('bulan', 'Bulan harus 1 sampai 12.');
                }

                $f['bulan'] = (string) (int) $v;
                break;
        }

        return $f;
    }

    /**
     * Subjudul legacy (`$param['page']['subTitle']`); Tanda Jasa menyebut tahun acuan (LD:341-343).
     *
     * @param array<string, string> $filter
     */
    public function subjudul(string $jenis, array $filter): string
    {
        $tahun = $this->tahun();

        return match ($jenis) {
            self::KP         => "Daftar pegawai yang akan naik pangkat pada tahun {$tahun}",
            self::KGB        => "Daftar pegawai yang akan naik gaji pada tahun {$tahun}",
            self::TANDA_JASA => 'Daftar pegawai yang akan menerima penghargaan pada tahun ' . $this->tahunAcuanTj(),
            self::ALAMAT     => 'Daftar alamat pejabat struktural yang terdaftar di dalam SIMPEG',
            // [K] Document.php:220 (bulan ada di baris filter XLSX / `parameter`).
            default => 'Daftar pegawai yang berulang tahun per bulan',
        };
    }

    /**
     * Filter aktif sebagai teks (baris atas XLSX) — "Periode: Oktober", "Bulan: Februari", "Pencarian: …".
     *
     * @param array<string, string> $filter
     *
     * @return list<string>
     */
    public static function labelFilter(array $filter, string $search): array
    {
        $teks = [];

        if (($filter['periode_kp'] ?? '') !== '') {
            $teks[] = 'Periode: ' . self::LABEL_PERIODE_KP[$filter['periode_kp']];
        }

        if (($filter['jenis_pegawai'] ?? '') !== '') {
            $teks[] = 'Jenis Pegawai: ' . self::LABEL_JENIS_PEGAWAI[$filter['jenis_pegawai']];
        }

        if (($filter['eselon'] ?? '') !== '') {
            $teks[] = 'Eselon: ' . self::LABEL_ESELON[$filter['eselon']];
        }

        if (($filter['bulan'] ?? '') !== '') {
            $teks[] = 'Bulan: ' . self::BULAN[(int) $filter['bulan']];
        }

        if ($search !== '') {
            $teks[] = 'Pencarian: ' . $search;
        }

        return $teks;
    }

    /**
     * Bagian nama berkas dari filter utama (tanpa pencarian), mis. `_oktober`, `_pppk`, `_eselon2`, `_02`.
     *
     * @param array<string, string> $filter
     */
    public static function akhiranBerkas(array $filter): string
    {
        $bagian = '';

        if (($filter['periode_kp'] ?? '') !== '') {
            $bagian .= '_' . $filter['periode_kp'];
        }

        if (($filter['jenis_pegawai'] ?? '') !== '') {
            $bagian .= '_' . strtolower(self::LABEL_JENIS_PEGAWAI[$filter['jenis_pegawai']]);
        }

        if (($filter['eselon'] ?? '') !== '') {
            $bagian .= '_eselon' . $filter['eselon'];
        }

        if (($filter['bulan'] ?? '') !== '') {
            $bagian .= sprintf('_%02d', (int) $filter['bulan']);
        }

        return $bagian;
    }

    /**
     * Seluruh baris jenis pada lingkup sesudah filter + pencarian, sudah diurutkan. Kunci = {@see self::KOLOM} jenis itu
     * (Alamat menambah `ada_foto` '1'/'0').
     *
     * @param array<string, string> $filter hasil {@see self::filter()}
     *
     * @return list<array<string, string>>
     */
    public function baris(AuthContext $auth, string $jenis, LingkupStatistik $lingkup, array $filter, string $search): array
    {
        return match ($jenis) {
            self::KP         => $this->kp($auth, $lingkup, $filter, $search),
            self::KGB        => $this->kgb($auth, $lingkup, $filter, $search),
            self::TANDA_JASA => $this->tandaJasa($auth, $lingkup, $search),
            self::ALAMAT     => $this->alamat($auth, $lingkup, $filter, $search),
            default          => $this->ulangTahun($lingkup, $filter, $search),
        };
    }

    public function tahunAcuanTj(): int
    {
        return (int) substr($this->hariIni, 5, 2) >= 9 ? $this->tahun() + 1 : $this->tahun();
    }

    // ------------------------------------------------------------------
    // KP
    // ------------------------------------------------------------------

    /**
     * @param array<string, string> $filter
     *
     * @return list<array<string, string>>
     */
    private function kp(AuthContext $auth, LingkupStatistik $lingkup, array $filter, string $search): array
    {
        $perOrder = [];

        foreach ($this->db->table('pangkat')->select('id_pangkat, pangkat, gol_ruang, `order`')->where('status', 1)->orderBy('order', 'ASC')->get()->getResultArray() as $p) {
            $perOrder[(int) $p['order']] = ['id_pangkat' => $p['id_pangkat'], 'pangkat' => (string) $p['pangkat'], 'gol_ruang' => (string) $p['gol_ruang']];
        }

        $kelas = new RekomendasiKp($this->hariIni, $perOrder);
        $b     = $this->dasar($auth, $lingkup, $search, true)
            ->select('peg.nip, peg.glr_awal, peg.nama, peg.glr_akhir, pkp.gol_ruang, pkp.pangkat, pkp.tmtsk AS tmtsk_pangkat, pkp.id_jenis_kp, '
                . 'pmj.jabatan, pmj.id_sub_group_jabatan, pmj.id_satker, pmj.satker, ppen.jenjang_pendidikan_singkat')
            // CR-386 (K-23, keputusan 25-12-2026): tanpa pangkat tidak ikut; TMT kosong terbaca tahun 1970 oleh kalkulasi legacy.
            ->join('pegawai_kp pkp', "pkp.nip = peg.nip AND pkp.gol_ruang <> ''")
            ->join('pegawai_pendidikan ppen', 'ppen.nip = peg.nip', 'left')
            ->where('peg.id_jenis_pegawai', 1);
        $rows       = $b->get()->getResultArray();
        $struktural = $this->tmtStrukturalTerawal(array_column($rows, 'nip'));
        $bulan      = ($filter['periode_kp'] ?? '') === '' ? null : self::PERIODE_KP[$filter['periode_kp']];
        $hasil      = [];

        foreach ($rows as $r) {
            $nip    = (string) $r['nip'];
            $eselon = PenyajiStat::eselon($r['id_sub_group_jabatan'] ?? null);
            $subId  = RekomendasiKp::SUB_GROUP_ESELON[$eselon] ?? null;
            $det    = $kelas->deteksi([
                'gol_ruang'     => $r['gol_ruang'] ?? '',
                'tmtsk_pangkat' => $r['tmtsk_pangkat'] ?? '',
                'id_jenis_kp'   => $r['id_jenis_kp'] ?? '',
                'strata'        => $r['jenjang_pendidikan_singkat'] ?? '',
                'eselon'        => $eselon,
            ], $subId === null ? null : ($struktural[$nip][$subId] ?? null), true);

            if ($det['tgl_kp'] === '' || KalenderStat::tahunLegacy($det['tgl_kp']) !== $this->tahun()) {
                continue;
            }

            if ($bulan !== null && PenyajiStat::bulanKp($det['tgl_kp']) !== $bulan) {
                continue;
            }

            $hasil[] = [
                'nama'          => PenyajiStat::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
                'nip'           => $nip,
                'gol_ruang'     => self::teks($r['gol_ruang'] ?? null),
                'tmtsk_pangkat' => self::tanggal($r['tmtsk_pangkat'] ?? null),
                'periode_kp'    => TanggalBisnis::formatBulanSingkat($det['tgl_kp']),
                'pangkat'       => self::teks($r['pangkat'] ?? null),
                'jabatan'       => self::teks($r['jabatan'] ?? null),
                'satker'        => self::teks($r['satker'] ?? null),
                'strata'        => self::teks($r['jenjang_pendidikan_singkat'] ?? null),
                '_satker'       => self::teks($r['id_satker'] ?? null),
            ];
        }

        return self::urutGolSatker($hasil);
    }

    // ------------------------------------------------------------------
    // KGB
    // ------------------------------------------------------------------

    /**
     * @param array<string, string> $filter
     *
     * @return list<array<string, string>>
     */
    private function kgb(AuthContext $auth, LingkupStatistik $lingkup, array $filter, string $search): array
    {
        $kelas = new RekomendasiKgb($this->hariIni);
        // K-4 = B: populasi per lingkup, sama dengan PengingatBeranda::kgb() (kementerian 1 + 6, unit/satker 1).
        $jenis = $lingkup->tipe === LingkupStatistik::KEMENTERIAN ? [1, 6] : [1];

        if (($filter['jenis_pegawai'] ?? '') !== '') {
            $jenis = array_values(array_intersect($jenis, [(int) $filter['jenis_pegawai']]));
        }

        if ($jenis === []) {
            return [];
        }

        $rows = $this->dasar($auth, $lingkup, $search, true)
            ->select('peg.nip, peg.glr_awal, peg.nama, peg.glr_akhir, peg.id_jenis_pegawai, peg.jenis_pegawai, '
                . 'pkgb.no_sk AS no_sk_last_kgb, pkgb.tmtsk AS tmtsk_kgb, pkgb.gaji_pokok AS gaji_last_kgb, '
                . 'pcpns.tmtsk AS tmtsk_cpns, pkp.gol_ruang, '
                . 'pmj.jabatan, pmj.id_sub_group_jabatan, pmj.id_satker, pmj.satker, pmj.tmtsk AS tmtsk_pmj, pmj.gol_pppk')
            ->join('pegawai_kgb pkgb', 'pkgb.nip = peg.nip', 'left')
            ->join('pegawai_cpns pcpns', 'pcpns.nip = peg.nip', 'left')
            ->join('pegawai_kp pkp', 'pkp.nip = peg.nip', 'left')
            ->whereIn('peg.id_jenis_pegawai', $jenis)
            ->get()->getResultArray();
        $hasil = [];

        foreach ($rows as $r) {
            $k = $kelas->hitung($r);

            if ($k['tmtsk_kgb'] === '' || KalenderStat::tahunLegacy($k['tmtsk_kgb']) !== $this->tahun()) {
                continue;
            }

            $pppk    = (string) $r['id_jenis_pegawai'] === RekomendasiKgb::JENIS_PPPK;
            $gaji    = $k['gaji_last_kgb'];
            $hasil[] = [
                'nama'           => PenyajiStat::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
                'nip'            => (string) $r['nip'],
                'tmtsk_kgb'      => self::tanggal($k['tmtsk_kgb']),
                'kgb_th'         => (string) $k['kgb_th'],
                'kgb_bl'         => (string) $k['kgb_bl'],
                'no_sk_last_kgb' => self::teks($k['no_sk_last_kgb']),
                'tmtsk_last_kgb' => $k['tmtsk_last_kgb'] === '' ? '' : self::tanggal($k['tmtsk_last_kgb']),
                // [K] LD:280 formatUang: number_format(…, 0, ',', '.') bila > 0.
                'gaji_last_kgb' => is_numeric($gaji) && (float) $gaji > 0 ? number_format((float) $gaji, 0, ',', '.') : '',
                'eselon'        => PenyajiStat::eselon($r['id_sub_group_jabatan'] ?? null),
                'jabatan'       => self::teks($r['jabatan'] ?? null),
                'satker'        => self::teks($r['satker'] ?? null),
                'gol_ruang'     => self::teks($pppk ? ($r['gol_pppk'] ?? null) : ($r['gol_ruang'] ?? null)),
                'jenis_pegawai' => self::teks($r['jenis_pegawai'] ?? null),
                '_satker'       => self::teks($r['id_satker'] ?? null),
            ];
        }

        return self::urutGolSatker($hasil);
    }

    // ------------------------------------------------------------------
    // Tanda Jasa
    // ------------------------------------------------------------------

    /**
     * @return list<array<string, string>>
     */
    private function tandaJasa(AuthContext $auth, LingkupStatistik $lingkup, string $search): array
    {
        $acuan = $this->tahunAcuanTj();
        $batas = sprintf('%04d-08-01', $acuan);
        $rows  = $this->dasar($auth, $lingkup, $search, true)
            ->select('peg.nip, peg.glr_awal, peg.nama, peg.glr_akhir, pkp.gol_ruang, pcpns.tmtsk AS tmtsk_cpns, '
                . 'pmj.jabatan, pmj.id_satker, pmj.satker')
            ->join('pegawai_kp pkp', 'pkp.nip = peg.nip', 'left')
            ->join('pegawai_cpns pcpns', 'pcpns.nip = peg.nip', 'left')
            ->where('peg.id_jenis_pegawai', 1)
            ->get()->getResultArray();
        $riwayat = $this->tandaJasaRiwayat(array_column($rows, 'nip'));
        $hasil   = [];

        foreach ($rows as $r) {
            $nip = (string) $r['nip'];
            $tj  = $riwayat[$nip] ?? ['dimiliki' => [], 'terakhir' => null];
            $p   = ProyeksiTandaJasa::berikutnya($r['tmtsk_cpns'] ?? null, $acuan, $tj['dimiliki']);

            if ($p === null || $p['tgl_penghargaan'] > $batas) {
                continue;
            }

            // [K] LE:3586-3594: tahun penuh {acuan}-08-01 ↔ TMT CPNS; "N Tahun" bila > 0 (LD:352).
            $lama    = KalenderStat::valid((string) $r['tmtsk_cpns']) ? KalenderStat::parse($batas)->diff(KalenderStat::parse((string) $r['tmtsk_cpns']))->y : 0;
            $hasil[] = [
                'nama'                     => PenyajiStat::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
                'nip'                      => $nip,
                'tmtsk_cpns'               => self::tanggal($r['tmtsk_cpns'] ?? null),
                'lama_bekerja'             => $lama > 0 ? "{$lama} Tahun" : '',
                'tanda_jasa_terakhir'      => $tj['terakhir'] === null ? '' : $tj['terakhir']['tanda_jasa'],
                'tgl_penghargaan_terakhir' => $tj['terakhir'] === null ? '' : self::tanggal($tj['terakhir']['tgl']),
                'tanda_jasa'               => $p['tanda_jasa'],
                'jabatan'                  => self::teks($r['jabatan'] ?? null),
                'satker'                   => self::teks($r['satker'] ?? null),
                '_gol'                     => self::teks($r['gol_ruang'] ?? null),
                '_satker'                  => self::teks($r['id_satker'] ?? null),
            ];
        }

        return self::urutGolSatker($hasil, '_gol');
    }

    /**
     * Tanda jasa 26/27/28 berstatus 1 per NIP: id yang dimiliki dan yang terakhir (`tgl_sertifikat` terbaru, LE:3509-3540).
     *
     * @param list<mixed> $nips
     *
     * @return array<string, array{dimiliki: list<int>, terakhir: array{tanda_jasa: string, tgl: string}|null}>
     */
    private function tandaJasaRiwayat(array $nips): array
    {
        $hasil = [];

        foreach (array_chunk(array_values(array_unique(array_map('strval', $nips))), self::BATCH) as $potongan) {
            $rows = $this->db->table('riwayat_tanda_jasa')->select('nip, id_tanda_jasa, tanda_jasa, tgl_sertifikat')
                ->whereIn('nip', $potongan)
                ->whereIn('id_tanda_jasa', [ProyeksiTandaJasa::ID_XXX, ProyeksiTandaJasa::ID_XX, ProyeksiTandaJasa::ID_X])
                ->where('status', 1)
                ->orderBy('nip', 'ASC')->orderBy('id_riwayat_tanda_jasa', 'ASC')
                ->get()->getResultArray();

            foreach ($rows as $r) {
                $nip = (string) $r['nip'];
                $hasil[$nip] ??= ['dimiliki' => [], 'terakhir' => null];
                $hasil[$nip]['dimiliki'][] = (int) $r['id_tanda_jasa'];
                $tgl                       = (string) $r['tgl_sertifikat'];
                $lama                      = $hasil[$nip]['terakhir'];

                // [K] hanya diganti bila strictly lebih baru (LE:3519-3524).
                if ($lama === null || $tgl > $lama['tgl']) {
                    $hasil[$nip]['terakhir'] = ['tanda_jasa' => (string) ($r['tanda_jasa'] ?? ''), 'tgl' => $tgl];
                }
            }
        }

        return $hasil;
    }

    // ------------------------------------------------------------------
    // Alamat Struktural
    // ------------------------------------------------------------------

    /**
     * @param array<string, string> $filter
     *
     * @return list<array<string, string>>
     */
    private function alamat(AuthContext $auth, LingkupStatistik $lingkup, array $filter, string $search): array
    {
        $rows = $this->dasar($auth, $lingkup, $search, true)
            ->select('peg.nip, peg.glr_awal, peg.nama, peg.glr_akhir, peg.no_hp, peg.foto, pkp.gol_ruang, pkp.tmtsk AS tmtsk_pangkat, '
                . 'pmj.id_group_jabatan, pmj.id_sub_group_jabatan, pmj.kelas_jabatan, pmj.jabatan, pmj.jenis_jabatan_koord, pmj.jabatan_koord, '
                . 'pal.kelurahan, pal.kelurahan_lain, pal.kecamatan, pal.kecamatan_lain, pal.kabupaten_kota, pal.kabupaten_kota_lain, '
                . 'pal.provinsi, pal.provinsi_lain, pal.alamat, pal.kd_pos, '
                . 'pak.id_provinsi AS pak_id_provinsi, pak.provinsi AS pak_provinsi, pak.provinsi_lain AS pak_provinsi_lain, '
                . 'pak.id_kabupaten_kota AS pak_id_kabupaten_kota, pak.kabupaten_kota AS pak_kabupaten_kota, pak.kabupaten_kota_lain AS pak_kabupaten_kota_lain, '
                . 'pak.id_kecamatan AS pak_id_kecamatan, pak.kecamatan AS pak_kecamatan, pak.kecamatan_lain AS pak_kecamatan_lain, '
                . 'pak.id_kelurahan AS pak_id_kelurahan, pak.kelurahan AS pak_kelurahan, pak.kelurahan_lain AS pak_kelurahan_lain, '
                . 'pak.kd_pos AS pak_kd_pos, pak.alamat AS pak_alamat, pak.nama_kantor AS pak_nama_kantor, pak.lantai AS pak_lantai, '
                . 'pak.telp AS pak_telp, pak.faks AS pak_faks, akun.email, unt.`order` AS unit_order, sat.`order` AS satker_order')
            ->join('pegawai_kp pkp', 'pkp.nip = peg.nip', 'left')
            ->join('pegawai_alamat pal', 'pal.nip = peg.nip', 'left')
            ->join('pegawai_alamat_kantor pak', 'pak.nip = peg.nip', 'left')
            ->join('unit unt', 'unt.id_unit = pmj.id_unit', 'left')
            ->join('satker sat', 'sat.id_satker = pmj.id_satker', 'left')
            ->join('pengguna akun', 'akun.nip = peg.nip', 'left')
            ->where('pmj.jenis_jabatan', 1)
            ->groupStart()->where('pmj.id_group_jabatan', 1)->orWhereIn('pmj.jenis_jabatan_koord', [1, 2])->groupEnd()
            ->get()->getResultArray();
        $hasil = [];

        foreach ($rows as $r) {
            $struktural = (string) $r['id_group_jabatan'] === '1';
            // [K] LE:5947: struktural = sub group asli; koordinator → 3, subkoordinator → 4 (B-7).
            $sub = $struktural ? self::teks($r['id_sub_group_jabatan'] ?? null) : ((string) $r['jenis_jabatan_koord'] === '1' ? '3' : '4');

            if (($filter['eselon'] ?? '') !== '' && $sub !== $filter['eselon']) {
                continue;
            }

            $hasil[] = [
                'nama'          => PenyajiStat::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
                'nip'           => (string) $r['nip'],
                'jabatan'       => self::teks($struktural ? ($r['jabatan'] ?? null) : ($r['jabatan_koord'] ?? null)),
                'alamat_kantor' => AlamatDokumen::kantor($r),
                'alamat_rumah'  => AlamatDokumen::rumah($r),
                'no_hp'         => self::teks($r['no_hp'] ?? null),
                'email'         => self::teks($r['email'] ?? null),
                'ada_foto'      => self::teks($r['foto'] ?? null) === '' ? '0' : '1',
                '_kelas'        => (string) ((int) ($r['kelas_jabatan'] ?? 0) > 0 ? (int) $r['kelas_jabatan'] : 0),
                '_gol'          => self::teks($r['gol_ruang'] ?? null),
                '_tmt'          => self::teks($r['tmtsk_pangkat'] ?? null),
                '_unit'         => (string) ($r['unit_order'] ?? '') !== '' ? (string) (int) $r['unit_order'] : '100',
                '_sat'          => (string) ($r['satker_order'] ?? '') !== '' ? (string) (int) $r['satker_order'] : '100',
            ];
        }

        // [K] LE:6159-6164: kelas DESC, gol DESC, TMT pangkat ASC, unit.order ASC, satker.order ASC; lalu nama, NIP.
        usort($hasil, static fn (array $a, array $b): int => [(int) $b['_kelas'], $b['_gol'], $a['_tmt'], (int) $a['_unit'], (int) $a['_sat'], $a['nama'], $a['nip']]
            <=> [(int) $a['_kelas'], $a['_gol'], $b['_tmt'], (int) $b['_unit'], (int) $b['_sat'], $b['nama'], $b['nip']]);

        return self::buangBantu($hasil);
    }

    // ------------------------------------------------------------------
    // Ulang Tahun
    // ------------------------------------------------------------------

    /**
     * K-5 = A (putusan Horii 08-12-2026, ikut legacy MS:220-228): TANPA `PegawaiScope` — Admin Satker melihat seluruh
     * kementerian; lingkup hanya saringan pilihan pengguna.
     *
     * @param array<string, string> $filter
     *
     * @return list<array<string, string>>
     */
    private function ulangTahun(LingkupStatistik $lingkup, array $filter, string $search): array
    {
        $rows = $this->dasarTanpaScope($lingkup, $search)
            ->select('peg.nip, peg.glr_awal, peg.nama, peg.glr_akhir, peg.tgl_lahir, pmj.satker, pmj.id_sub_group_jabatan, pmj.jabatan')
            ->where('MONTH(peg.tgl_lahir)', (int) ($filter['bulan'] ?? 0))
            ->get()->getResultArray();
        $hasil = [];
        $kini  = KalenderStat::parse($this->hariIni);

        foreach ($rows as $r) {
            $tgl = (string) ($r['tgl_lahir'] ?? '');

            if (! KalenderStat::valid($tgl)) {
                continue;
            }

            $hasil[] = [
                'nama'      => PenyajiStat::namaGelar($r['glr_awal'], (string) $r['nama'], $r['glr_akhir']),
                'nip'       => (string) $r['nip'],
                'tgl_lahir' => self::tanggal($tgl),
                // [K] LD:497-500: umur pada hari ini (`DateTime::diff`).
                'usia_th' => (string) $kini->diff(KalenderStat::parse($tgl))->y,
                'satker'  => self::teks($r['satker'] ?? null),
                'eselon'  => PenyajiStat::eselon($r['id_sub_group_jabatan'] ?? null),
                'jabatan' => self::teks($r['jabatan'] ?? null),
                '_hari'   => substr($tgl, 8, 2),
            ];
        }

        // B-6 [V2]: legacy tanpa ORDER BY; tanggal (hari) ASC, lalu nama, NIP.
        usort($hasil, static fn (array $a, array $b): int => [$a['_hari'], $a['nama'], $a['nip']] <=> [$b['_hari'], $b['nama'], $b['nip']]);

        return self::buangBantu($hasil);
    }

    // ------------------------------------------------------------------
    // Bersama
    // ------------------------------------------------------------------

    /** Tanggal tabel berbulan Indonesia (CR-358, U-11); `PenyajiStat` tetap berformat legacy untuk API stat. */
    private static function tanggal(?string $ymd): string
    {
        return KalenderStat::valid($ymd) ? TanggalBisnis::formatSingkat((string) $ymd) : '';
    }

    /**
     * Pegawai aktif + snapshot jabatan (LEFT) pada lingkup, pencarian nama/NIP, dan `PegawaiScope` (F7-22).
     */
    private function dasar(AuthContext $auth, LingkupStatistik $lingkup, string $search, bool $scope): BaseBuilder
    {
        $b = $this->dasarTanpaScope($lingkup, $search);

        if ($scope) {
            $this->scope->terapkanKeQuery($b, $auth, 'peg.nip');
        }

        return $b;
    }

    private function dasarTanpaScope(LingkupStatistik $lingkup, string $search): BaseBuilder
    {
        $b = $this->db->table('pegawai peg')
            ->join('pegawai_mutasi_jabatan pmj', 'pmj.nip = peg.nip', 'left')
            ->where('peg.status', 1);

        if ($lingkup->tipe === LingkupStatistik::UNIT) {
            $b->where('pmj.id_unit', $lingkup->id);
        } elseif ($lingkup->tipe === LingkupStatistik::SATKER) {
            $b->where('pmj.id_satker', $lingkup->id);
        }

        if ($search !== '') {
            $s = ListQuery::likeLiteral($this->db, $search);
            $b->groupStart()->like('peg.nama', $s)->orLike('peg.nip', $s)->groupEnd();
        }

        return $b->orderBy('peg.nip', 'ASC');
    }

    /**
     * TMT jabatan struktural terawal per eselon (sama dengan `PengingatBeranda`/`StatService`, MAKE-061).
     *
     * @param list<mixed> $nips
     *
     * @return array<string, array<int, string|null>>
     */
    private function tmtStrukturalTerawal(array $nips): array
    {
        $hasil = [];

        foreach (array_chunk(array_values(array_unique(array_map('strval', $nips))), self::BATCH) as $potongan) {
            $rows = $this->db->table('riwayat_mutasi_jabatan')
                ->select('nip, id_sub_group_jabatan, tmtsk')
                ->whereIn('nip', $potongan)
                ->whereIn('id_sub_group_jabatan', [1, 2, 3, 4])
                ->where('status', 1)
                ->orderBy('nip', 'ASC')->orderBy('id_sub_group_jabatan', 'ASC')->orderBy('tmtsk', 'ASC')
                ->get()->getResultArray();

            foreach ($rows as $r) {
                $nip = (string) $r['nip'];
                $sub = (int) $r['id_sub_group_jabatan'];

                if (! array_key_exists($sub, $hasil[$nip] ?? [])) {
                    $hasil[$nip][$sub] = $r['tmtsk'] === null ? null : (string) $r['tmtsk'];
                }
            }
        }

        return $hasil;
    }

    /**
     * [K] LD:173-175 dkk.: `gol_ruang` DESC, `id_satker` ASC; lalu nama, NIP (deterministik).
     *
     * @param list<array<string, string>> $hasil
     *
     * @return list<array<string, string>>
     */
    private static function urutGolSatker(array $hasil, string $kolomGol = 'gol_ruang'): array
    {
        usort($hasil, static fn (array $a, array $b): int => [$b[$kolomGol], $a['_satker'], $a['nama'], $a['nip']]
            <=> [$a[$kolomGol], $b['_satker'], $b['nama'], $b['nip']]);

        return self::buangBantu($hasil);
    }

    /**
     * Kolom bantu urutan (awalan `_`) dibuang.
     *
     * @param list<array<string, string>> $hasil
     *
     * @return list<array<string, string>>
     */
    private static function buangBantu(array $hasil): array
    {
        return array_map(static fn (array $r): array => array_filter($r, static fn (string $k): bool => $k[0] !== '_', ARRAY_FILTER_USE_KEY), $hasil);
    }

    private static function teks(mixed $v): string
    {
        return $v === null ? '' : trim((string) $v);
    }

    private function tahun(): int
    {
        return (int) substr($this->hariIni, 0, 4);
    }
}
