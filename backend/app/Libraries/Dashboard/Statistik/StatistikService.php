<?php

declare(strict_types=1);

namespace App\Libraries\Dashboard\Statistik;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\CacheService;
use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Kepegawaian\Pegawai\EksporTabel;
use App\Libraries\ListQuery;
use App\Libraries\MasterData\WebConfigService;
use App\Libraries\Pdf\KopDokumen;
use App\Libraries\Waktu\StempelUtc;
use App\Models\AuditLogModel;
use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\Services;
use Throwable;

/**
 * Widget Statistik Kepegawaian F-03 (PRD Fase 7 §7.1, MAKE-036): orkestrasi lingkup, scope, cache, dan ekspor XLSX.
 * Padanan legacy `controllers/hr/Chart.php` + `libraries/hr/L_chart.php`.
 *
 * Hak: role 1, 3, 4, 5, 8 (Matriks v2 `hr/chart/*`); role 3 terbatas satker/unit akun lewat `PegawaiScope` (F7-3) dan
 * hanya boleh memilih lingkup miliknya (selain itu 403). Pabrik statis: tidak ada entri di `Config\Services`
 * (aturan berkas bersama PRD §3.2).
 */
final class StatistikService
{
    public const UNIT_KERJA = 'unit-kerja';

    public const JENIS_KELAMIN = 'jenis-kelamin';

    public const JABATAN = 'jabatan';

    public const ESELON = 'eselon';

    public const PENDIDIKAN = 'pendidikan';

    public const USIA = 'usia';

    public const GOLONGAN = 'golongan';

    public const FUNGSIONAL = 'fungsional';

    public const DETAIL_JF = 'detail-jf';

    public const AGAMA = 'agama';

    public const KINERJA = 'kinerja';

    /**
     * Jenis statistik → judul (F7-1).
     *
     * @var array<string, string>
     */
    public const JENIS = [
        self::UNIT_KERJA    => 'Formasi Unit Kerja',
        self::JENIS_KELAMIN => 'Formasi Berdasarkan Jenis Kelamin',
        self::JABATAN       => 'Formasi Jabatan',
        self::ESELON        => 'Formasi Jabatan Struktural',
        self::PENDIDIKAN    => 'Formasi Strata Pendidikan',
        self::USIA          => 'Formasi Usia',
        self::GOLONGAN      => 'Formasi Golongan',
        self::FUNGSIONAL    => 'Formasi Fungsional',
        self::DETAIL_JF     => 'Detail Jabatan Fungsional',
        self::AGAMA         => 'Formasi Agama',
        self::KINERJA       => 'Formasi Berdasarkan Kinerja',
    ];

    /**
     * Jenis yang punya PDF (CR-224 K-1 = legacy: 8 laporan ber-tombol PDF). Fungsional, Usia, Golongan hanya XLSX → 404.
     *
     * @var list<string>
     */
    public const JENIS_PDF = [self::UNIT_KERJA, self::JENIS_KELAMIN, self::ESELON, self::PENDIDIKAN, self::JABATAN, self::DETAIL_JF, self::AGAMA, self::KINERJA];

    /**
     * "Unduh semua" (CR-224 K-3 = legacy `L_chart.php::download_all` :5413-6515): nama sheet → jenis, urutan tetap.
     *
     * @var array<string, string>
     */
    public const LEMBAR_SEMUA = [
        'Unit Kerja' => self::UNIT_KERJA,
        'Jabatan'    => self::JABATAN,
        'Struktural' => self::ESELON,
        'JF'         => self::FUNGSIONAL,
        'Gol'        => self::GOLONGAN,
        'Strata'     => self::PENDIDIKAN,
        'Agama'      => self::AGAMA,
        'Gender'     => self::JENIS_KELAMIN,
        'Usia'       => self::USIA,
        'Detail JF'  => self::DETAIL_JF,
        'Kinerja'    => self::KINERJA,
    ];

    /**
     * @var list<int>
     */
    public const ROLE_LIHAT = [Role::SUPER_ADMIN, Role::ADMIN_SATKER, Role::ADMIN_VIEW_ESELON1, Role::MENTERI, Role::PIMPINAN];

    public const ENTITY_AUDIT = 'dokumen_unduhan';

    private ?KueriStatistik $kueri = null;

    public function __construct(
        private readonly ?BaseConnection $db = null,
        private readonly ?PegawaiScopeInterface $scope = null,
        private readonly ?CacheService $cache = null,
        private readonly ?WebConfigService $webConfig = null,
        private readonly ?AuditLogModel $audit = null,
    ) {
    }

    /**
     * Lingkup yang boleh dipilih akun (F7-2/F7-3): `kementerian` (null bila tidak boleh) + daftar unit beserta satker.
     * `pilih_unit` = unit itu sendiri sah sebagai lingkup; false untuk Admin Satker ber-satker (unit hanya pembungkus
     * satker miliknya, memilihnya pasti 403 — CR-064 T6; server tetap menolak).
     *
     * @return array{kementerian: array{nama: string}|null, unit: list<array{id: int, nama: string, pilih_unit: bool, satker: list<array{id: int, nama: string}>}>}
     */
    public function lingkupTersedia(AuthContext $auth): array
    {
        $this->wajibRole($auth);

        $db        = $this->koneksi();
        $unitRows  = $db->table('unit')->select('id_unit, unit')->where('status', 1)->orderBy('order', 'ASC')->orderBy('id_unit', 'ASC');
        $satRows   = $db->table('satker')->select('id_satker, id_unit, satker')->where('status', 1)->orderBy('order', 'ASC')->orderBy('id_satker', 'ASC');
        $kemen     = ['nama' => $this->namaKementerian()];
        $pilihUnit = true;

        if ($auth->role() === Role::ADMIN_SATKER) {
            $akun = $this->lingkupAkun($auth);

            if ($akun === null) {
                throw new ForbiddenException('Lingkup akun tidak valid.');
            }

            $kemen = null;

            if (isset($akun['satker'])) {
                $pilihUnit = false;
                $satRows->where('id_satker', $akun['satker']);
                $idUnit = $db->table('satker')->select('id_unit')->where('id_satker', $akun['satker'])->get()->getRow('id_unit');
                $unitRows->where('id_unit', $idUnit === null ? -1 : (int) $idUnit);
            } else {
                $satRows->where('id_unit', $akun['unit']);
                $unitRows->where('id_unit', $akun['unit']);
            }
        }

        $satkerPerUnit = [];

        foreach ($satRows->get()->getResultArray() as $s) {
            $satkerPerUnit[(string) $s['id_unit']][] = ['id' => (int) $s['id_satker'], 'nama' => (string) $s['satker']];
        }

        $unit = [];

        foreach ($unitRows->get()->getResultArray() as $u) {
            $unit[] = ['id' => (int) $u['id_unit'], 'nama' => (string) $u['unit'], 'pilih_unit' => $pilihUnit, 'satker' => $satkerPerUnit[(string) $u['id_unit']] ?? []];
        }

        return ['kementerian' => $kemen, 'unit' => $unit];
    }

    /**
     * Kop halaman cetak Laporan (CR-238): isi kop yang sama dengan PDF statistik (`KopDokumen::data`, sumber `KopDokumen::html`)
     * untuk lingkup dari query; role & lingkup sama dengan {@see statistik()} (Admin Satker lintas lingkup → 403).
     *
     * @param array<string, mixed> $query
     *
     * @return array{lingkup: array<string, mixed>, kop: array{baris1: string, baris2: string, alamat: list<string>, logo_kiri: string|null, logo_kanan: string|null}}
     */
    public function kop(AuthContext $auth, array $query): array
    {
        $this->wajibRole($auth);

        $lingkup = $this->lingkup($auth, ListQuery::from($query, ['lingkup', 'id']));

        return [
            'lingkup' => $lingkup->toArray(),
            'kop'     => KopDokumen::data(
                $lingkup->tipe === LingkupStatistik::UNIT ? $lingkup->id : null,
                $lingkup->tipe === LingkupStatistik::SATKER ? $lingkup->id : null,
                $this->db,
            ),
        ];
    }

    /**
     * Statistik satu jenis untuk lingkup dari query (`lingkup`, `id`), lewat cache (F7-12).
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function statistik(AuthContext $auth, string $jenis, array $query): array
    {
        $this->wajibRole($auth);
        $this->wajibJenis($jenis);

        $lingkup = $this->lingkup($auth, ListQuery::from($query, ['lingkup', 'id']));
        $key     = StatistikCache::key($this->kunciJenis($jenis), $lingkup, $auth);
        // CR-326: pembuangan yang diantre sesudah commit dijalankan dulu sebelum membaca.
        \App\Libraries\Database\SesudahCommit::jalankanBilaBebas();
        $cache       = $this->cacheService();
        $tersimpan   = null;
        $bolehSimpan = false;

        // Satu baca cache per permintaan (CR-166; dulu has() lalu remember() = dua baca). Perilaku yang dijaga: nilai bukan
        // array dihitung ulang TANPA ditimpa, dan cache yang gagal dibaca tidak dicoba ditulis.
        try {
            $tersimpan   = $cache->get($key);
            $bolehSimpan = $tersimpan === null;
        } catch (Throwable $e) {
            log_message('warning', '[dashboard] cache statistik {key} gagal: {msg}', ['key' => $key, 'msg' => $e->getMessage()]);
        }

        $hit   = is_array($tersimpan);
        $hasil = $hit ? $tersimpan : $this->hitung($auth, $jenis, $lingkup);

        if ($bolehSimpan) {
            try {
                $cache->set($key, $hasil, StatistikCache::TTL);
            } catch (Throwable $e) {
                log_message('warning', '[dashboard] cache statistik {key} gagal: {msg}', ['key' => $key, 'msg' => $e->getMessage()]);
            }
        }

        $hasil['cache'] = ['hit' => $hit, 'ttl' => StatistikCache::TTL];

        return $hasil;
    }

    /**
     * Ekspor XLSX satu statistik (F7-11) + audit unduhan (F7-27).
     *
     * @param array<string, mixed> $query
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function xlsx(AuthContext $auth, string $jenis, array $query): array
    {
        $laporan = $this->statistik($auth, $jenis, $query);
        $lembar  = self::lembar($laporan);
        $nama    = sprintf('statistik_%s_%s%s_%s.xlsx', $jenis, $laporan['lingkup']['tipe'], $laporan['lingkup']['id'] ?? '', StempelUtc::sekarangWib('YmdHis'));
        $isi     = EksporTabel::xlsx($lembar['header'], $lembar['baris'], mb_substr((string) $laporan['judul'], 0, 31));

        $this->catatUnduhan($auth, 'statistik_' . $jenis, EksporTabel::XLSX, $laporan, $lembar['jumlah']);

        return ['isi' => $isi, 'nama' => $nama, 'mime' => EksporTabel::MIME[EksporTabel::XLSX]];
    }

    /**
     * PDF satu statistik (CR-224 K-1): hanya {@see JENIS_PDF}; jenis lain yang dikenal → 404 seperti jenis tidak dikenal.
     *
     * @param array<string, mixed> $query
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function pdf(AuthContext $auth, string $jenis, array $query): array
    {
        $this->wajibRole($auth);

        if (! in_array($jenis, self::JENIS_PDF, true)) {
            throw new NotFoundException('PDF tidak tersedia untuk statistik ini.');
        }

        $laporan = $this->statistik($auth, $jenis, $query);
        $isi     = (new RenderStatistikPdf($this->db))->render($laporan, $this->pencetak($auth));
        $nama    = sprintf('statistik_%s_%s%s_%s.pdf', $jenis, $laporan['lingkup']['tipe'], $laporan['lingkup']['id'] ?? '', StempelUtc::sekarangWib('YmdHis'));

        $this->catatUnduhan($auth, 'statistik_' . $jenis, 'pdf', $laporan, self::lembar($laporan)['jumlah']);

        return ['isi' => $isi, 'nama' => $nama, 'mime' => 'application/pdf'];
    }

    /**
     * "Unduh semua" (CR-224 K-3): satu XLSX, sheet {@see LEMBAR_SEMUA} untuk lingkup yang sama.
     *
     * @param array<string, mixed> $query
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function semua(AuthContext $auth, array $query): array
    {
        $this->wajibRole($auth);

        $sheet   = [];
        $pertama = null;
        $jumlah  = 0;

        foreach (self::LEMBAR_SEMUA as $judul => $jenis) {
            $laporan = $this->statistik($auth, $jenis, $query);
            $pertama ??= $laporan;
            $lembar = self::lembar($laporan);
            $jumlah += $lembar['jumlah'];
            $sheet[] = ['judul' => $judul, 'header' => $lembar['header'], 'baris' => $lembar['baris']];
        }

        /** @var array<string, mixed> $pertama */
        $nama = sprintf('statistik_semua_%s%s_%s.xlsx', $pertama['lingkup']['tipe'], $pertama['lingkup']['id'] ?? '', StempelUtc::sekarangWib('YmdHis'));
        $isi  = EksporTabel::xlsxBanyak($sheet);

        $this->catatUnduhan($auth, 'statistik_semua', EksporTabel::XLSX, $pertama, $jumlah);

        return ['isi' => $isi, 'nama' => $nama, 'mime' => EksporTabel::MIME[EksporTabel::XLSX]];
    }

    /**
     * Isi lembar ekspor satu statistik (F7-11): judul sebagai header sel tunggal, lalu nama lingkup, periode, baris kosong,
     * header tabel, data, SUBTOTAL (+ PERSENTASE Kinerja) atau pohon Detil JF dengan GRAND TOTAL.
     *
     * @param array<string, mixed> $laporan
     *
     * @return array{header: list<string>, baris: list<list<string>>, jumlah: int}
     */
    public static function lembar(array $laporan): array
    {
        // CR-237: "Periode: 8 Desember 2026" seperti legacy (`dateToUserFull_local`, `L_chart.php` judul Excel).
        $periode = TanggalBisnis::valid((string) $laporan['periode']) ? TanggalBisnis::formatIndonesia((string) $laporan['periode']) : TanggalBisnis::formatIndonesia(TanggalBisnis::hariIni());
        $header  = [(string) $laporan['judul']];
        $baris   = [
            [(string) $laporan['lingkup']['nama']],
            ['Periode: ' . $periode],
            [],
        ];

        if (isset($laporan['kelompok'])) {
            $baris[] = ['NO', 'JABATAN FUNGSIONAL', 'PNS', 'PPPK', 'TOTAL'];

            foreach ($laporan['kelompok'] as $i => $k) {
                $baris[] = [(string) ($i + 1), (string) $k['label'], (string) $k['pns'], (string) $k['pppk'], (string) $k['total']];

                foreach ($k['jabatan'] as $jab) {
                    $baris[] = ['', '   ' . $jab['label'], (string) $jab['pns'], (string) $jab['pppk'], (string) $jab['total']];
                }
            }

            $g       = $laporan['grand_total'];
            $baris[] = ['', 'GRAND TOTAL', (string) $g['pns'], (string) $g['pppk'], (string) $g['total']];

            return ['header' => $header, 'baris' => $baris, 'jumlah' => count($laporan['kelompok'])];
        }

        $baris[] = ['NO', mb_strtoupper((string) $laporan['label_kategori']), ...array_map(static fn (array $s): string => mb_strtoupper($s['label']), $laporan['seri']), 'TOTAL'];

        foreach ($laporan['baris'] as $i => $b) {
            $baris[] = [(string) ($i + 1), (string) $b['label'], ...array_map('strval', $b['nilai']), (string) $b['total']];
        }

        $baris[] = ['', 'SUBTOTAL', ...array_map('strval', $laporan['subtotal']), (string) $laporan['total']];

        if (isset($laporan['persentase'])) {
            // Format XLSX legacy (`L_chart.php`:5243-5257): `number_format(x, 2) . '%'` (titik desimal, "25.00%"); kolom total
            // "100%" (0.00% bila total 0, B-6 tidak ditiru).
            $persen  = $laporan['persentase'];
            $totalP  = (float) array_pop($persen);
            $baris[] = ['', 'PERSENTASE', ...array_map(static fn ($p): string => number_format((float) $p, 2, '.', '') . '%', $persen), $totalP > 0 ? '100%' : '0.00%'];
        }

        return ['header' => $header, 'baris' => $baris, 'jumlah' => count($laporan['baris'])];
    }

    // ------------------------------------------------------------------
    // Lingkup
    // ------------------------------------------------------------------

    /**
     * Lingkup dari query: validasi bentuk (422), keberadaan unit/satker status 1 (404), hak akun (403). Tanpa `lingkup`
     * → kementerian (role 1/4/5/8) atau satker/unit akun (role 3).
     */
    public function lingkup(AuthContext $auth, ListQuery $query, bool $tanpaBatasAkun = false): LingkupStatistik
    {
        $tipe = $query->string('lingkup');
        // CR-226 K-5 (Ulang Tahun ikut legacy): Admin Satker tidak dibatasi satker/unit akun → seperti role lintas satker.
        $batasi = $auth->role() === Role::ADMIN_SATKER && ! $tanpaBatasAkun;
        $akun   = $batasi ? $this->lingkupAkun($auth) : null;

        if ($batasi && $akun === null) {
            throw new ForbiddenException('Lingkup akun tidak valid.');
        }

        if ($tipe === '') {
            if ($akun === null) {
                return new LingkupStatistik(LingkupStatistik::KEMENTERIAN, null, $this->namaKementerian());
            }

            return isset($akun['satker'])
                ? $this->lingkupSatker($akun['satker'])
                : $this->lingkupUnit($akun['unit']);
        }

        if (! in_array($tipe, LingkupStatistik::TIPE, true)) {
            throw ValidationException::forField('lingkup', 'Lingkup harus kementerian, unit, atau satker.');
        }

        if ($tipe === LingkupStatistik::KEMENTERIAN) {
            if ($akun !== null) {
                throw new ForbiddenException('Lingkup di luar hak akses.');
            }

            return new LingkupStatistik(LingkupStatistik::KEMENTERIAN, null, $this->namaKementerian());
        }

        $id = $query->string('id');

        if (preg_match('/^[1-9][0-9]{0,9}$/', $id) !== 1) {
            throw ValidationException::forField('id', 'Id unit/satker wajib berupa angka.');
        }

        $lingkup = $tipe === LingkupStatistik::UNIT ? $this->lingkupUnit((int) $id) : $this->lingkupSatker((int) $id);

        if ($akun !== null && ! $this->bolehLingkup($akun, $lingkup)) {
            throw new ForbiddenException('Lingkup di luar hak akses.');
        }

        return $lingkup;
    }

    private function lingkupUnit(int $id): LingkupStatistik
    {
        $row = $this->koneksi()->table('unit')->select('unit')->where('id_unit', $id)->where('status', 1)->get()->getRowArray();

        if (! is_array($row)) {
            throw new NotFoundException('Unit tidak ditemukan.');
        }

        return new LingkupStatistik(LingkupStatistik::UNIT, $id, (string) $row['unit']);
    }

    private function lingkupSatker(int $id): LingkupStatistik
    {
        $row = $this->koneksi()->table('satker')->select('satker')->where('id_satker', $id)->where('status', 1)->get()->getRowArray();

        if (! is_array($row)) {
            throw new NotFoundException('Satker tidak ditemukan.');
        }

        return new LingkupStatistik(LingkupStatistik::SATKER, $id, (string) $row['satker']);
    }

    /**
     * Admin Satker: satker akun → hanya satker itu; unit akun → unit itu atau satker di bawahnya.
     *
     * @param array{satker: int}|array{unit: int} $akun
     */
    private function bolehLingkup(array $akun, LingkupStatistik $lingkup): bool
    {
        if (isset($akun['satker'])) {
            return $lingkup->tipe === LingkupStatistik::SATKER && $lingkup->id === $akun['satker'];
        }

        if ($lingkup->tipe === LingkupStatistik::UNIT) {
            return $lingkup->id === $akun['unit'];
        }

        $idUnit = $this->koneksi()->table('satker')->select('id_unit')->where('id_satker', $lingkup->id)->get()->getRow('id_unit');

        return $idUnit !== null && (int) $idUnit === $akun['unit'];
    }

    /**
     * Lingkup akun Admin Satker dari claims, aturan yang sama dengan `PegawaiScope` (satker menang; satker ada tetapi bukan
     * angka kanonik positif, termasuk `'0'` → fail-closed, CR-178).
     *
     * @return array{satker: int}|array{unit: int}|null
     */
    private function lingkupAkun(AuthContext $auth): ?array
    {
        $satker = self::keInt($auth->idSatker());

        if ($satker !== null) {
            return ['satker' => $satker];
        }

        if ($auth->idSatker() !== null && $auth->idSatker() !== '') {
            return null;
        }

        $unit = self::keInt($auth->idUnit());

        return $unit === null ? null : ['unit' => $unit];
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function hitung(AuthContext $auth, string $jenis, LingkupStatistik $lingkup): array
    {
        $hariIni = TanggalBisnis::hariIni();
        $kueri   = $this->kueri();

        if ($jenis === self::DETAIL_JF) {
            return self::susunPohon($jenis, self::JENIS[$jenis], $lingkup, $kueri->detailJf($auth, $lingkup), $hariIni);
        }

        if ($jenis === self::KINERJA) {
            $hasil = $kueri->kinerja($auth, $lingkup, $hariIni);

            return self::susunKinerja(
                BentukLaporan::susun($jenis, self::JENIS[$jenis], $lingkup, $kueri->kategori($lingkup), $hasil['seri'], $hasil['matriks'], $hariIni),
                $hasil['liar'],
                $hasil['periode_bkn'],
            );
        }

        $hasil = $kueri->hitung($auth, $jenis, $lingkup, $hariIni);

        return BentukLaporan::susun($jenis, self::JENIS[$jenis], $lingkup, $kueri->kategori($lingkup), $hasil['seri'], $hasil['matriks'], $hariIni);
    }

    /**
     * Kinerja (CR-224 K-5 = legacy opsi a): total baris = jumlah SEMUA sel termasuk `hasil_akhir` di luar 5 predikat
     * ("liar", tidak punya kolom; `L_chart.php`:4864-4866); PERSENTASE per predikat = subtotal / total × 100 (2 desimal,
     * kolom total 100), 0 bila total 0 (B-6 bagi nol tidak ditiru).
     *
     * @param array<string, mixed>                 $laporan
     * @param array<string, int>                   $liar
     * @param array{id: string, nama: string}|null $periodeBkn
     *
     * @return array<string, mixed>
     */
    private static function susunKinerja(array $laporan, array $liar, ?array $periodeBkn): array
    {
        foreach ($laporan['baris'] as $i => $b) {
            $laporan['baris'][$i]['total'] += $liar[(string) $b['kategori_id']] ?? 0;
        }

        $total            = array_sum(array_column($laporan['baris'], 'total'));
        $laporan['total'] = $total;
        $persen           = array_map(static fn (int $n): float => $total > 0 ? round($n / $total * 100, 2) : 0.0, $laporan['subtotal']);
        $persen[]         = $total > 0 ? 100.0 : 0.0;

        $laporan['persentase']  = $persen;
        $laporan['periode_bkn'] = $periodeBkn;

        return $laporan;
    }

    /**
     * Bentuk pohon Detil JF (CR-224 §7.2).
     *
     * @param list<array{label: string, pns: int, pppk: int, total: int, jabatan: list<array{label: string, pns: int, pppk: int, total: int}>}> $kelompok
     *
     * @return array<string, mixed>
     */
    private static function susunPohon(string $jenis, string $judul, LingkupStatistik $lingkup, array $kelompok, string $periode): array
    {
        return [
            'jenis'       => $jenis,
            'judul'       => $judul,
            'lingkup'     => $lingkup->toArray(),
            'kolom'       => ['PNS', 'PPPK', 'TOTAL'],
            'kelompok'    => $kelompok,
            'grand_total' => [
                'pns'   => array_sum(array_column($kelompok, 'pns')),
                'pppk'  => array_sum(array_column($kelompok, 'pppk')),
                'total' => array_sum(array_column($kelompok, 'total')),
            ],
            'periode' => $periode,
        ];
    }

    /**
     * Kunci cache per jenis; Kinerja menyertakan bulan berjalan supaya pergantian bulan tidak menyajikan periode lama.
     */
    private function kunciJenis(string $jenis): string
    {
        return $jenis === self::KINERJA ? $jenis . str_replace('-', '', substr(TanggalBisnis::hariIni(), 0, 7)) : $jenis;
    }

    private function pencetak(AuthContext $auth): string
    {
        $id = $auth->idPengguna();

        if ($id !== null) {
            $username = $this->koneksi()->table('pengguna')->select('username')->where('id_pengguna', $id)->get()->getRow('username');

            if (is_string($username) && $username !== '') {
                return $username;
            }
        }

        return $auth->nip() ?? ('akun #' . ($id ?? 0));
    }

    /**
     * @param array<string, mixed> $laporan
     */
    private function catatUnduhan(AuthContext $auth, string $jenis, string $format, array $laporan, int $jumlahBaris): void
    {
        ($this->audit ?? new AuditLogModel())->record(self::ENTITY_AUDIT, $jenis, 'create', null, [
            'jenis'        => $jenis,
            'format'       => $format,
            'lingkup'      => $laporan['lingkup']['tipe'],
            'id'           => $laporan['lingkup']['id'],
            'parameter'    => ['periode' => $laporan['periode']],
            'jumlah_baris' => $jumlahBaris,
        ], $auth->idPengguna(), $auth->nip());
    }

    private function wajibRole(AuthContext $auth): void
    {
        if (! $auth->isAuthenticated() || ! in_array($auth->role(), self::ROLE_LIHAT, true)) {
            throw new ForbiddenException('Anda tidak berhak melihat statistik kepegawaian.');
        }
    }

    private function wajibJenis(string $jenis): void
    {
        if (! isset(self::JENIS[$jenis])) {
            throw new NotFoundException('Jenis statistik tidak dikenal.');
        }
    }

    private function namaKementerian(): string
    {
        try {
            $nama = ($this->webConfig ?? Services::webConfigService())->value('nama_kementerian');
        } catch (Throwable) {
            $nama = null;
        }

        return is_string($nama) && trim($nama) !== '' ? trim($nama) : 'Kementerian';
    }

    private function kueri(): KueriStatistik
    {
        return $this->kueri ??= new KueriStatistik($this->koneksi(), $this->scope ?? Services::pegawaiScope());
    }

    private function koneksi(): BaseConnection
    {
        return $this->db ?? Database::connect();
    }

    private function cacheService(): CacheService
    {
        return $this->cache ?? Services::cacheService();
    }

    private static function keInt(?string $nilai): ?int
    {
        // Sama dengan PegawaiScope::keInt: tanpa regex `$` (yang menerima "12\n"), round-trip kanonik, > 0 (CR-178).
        if ($nilai === null || $nilai === '' || ! ctype_digit($nilai) || (string) (int) $nilai !== $nilai || (int) $nilai <= 0) {
            return null;
        }

        return (int) $nilai;
    }
}
