<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ValidationException;
use App\Libraries\Dashboard\Dokumen\RenderDokumenPdf;
use App\Libraries\Kepegawaian\Pegawai\EksporTabel;
use App\Libraries\ListQuery;
use App\Libraries\Pdf\DokumenPdf;
use App\Libraries\Pdf\KopDokumen;
use App\Libraries\Pdf\Pdf;
use App\Models\AuditLogModel;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

/**
 * Dashboard, laporan statistik anonim (SK F.6), dan Laporan Semester (SK F.1, F.3, F.4) modul Disiplin (MAKE-510; PRD §7.9, K-51,
 * K-52, K-54; [P `stats()`, `vDashboard()`, `vDashPeg()`, `vPublik()`, `vSemester()`]). Kontrak: README bagian MAKE-510.
 *
 * - Dashboard: PIC aktif → operasional (angka asli); pegawai biasa dan Biro Keuangan → DTO anonim terbatas (0–4 → "<5", FD-24).
 *   Semua angka dashboard menurut tanggal registrasi (saringan periode) dan `id_unit` snapshot (saringan unit, hanya P).
 * - Laporan (hanya P): aturan tanggal per indikator (kasus = registrasi, keputusan = tanggal penetapan, eksekusi = tanggal efektif,
 *   tahap = tanggal selesai log; AC-D09.3); unduhan xlsx/pdf dicatat di `audit_logs` (`dis_laporan_unduh`, AC-D09.7).
 * - Angka dihitung saat diminta dari tabel modul (tanpa tabel ringkasan); data modul kecil, jadi kasus dan tabel terkait dimuat
 *   sekali lalu dihitung di PHP.
 */
final class StatistikDisiplin extends LayananDisiplin
{
    public const ENTITAS_UNDUH = 'dis_laporan_unduh';

    public const NAMA_TAHAP = [
        1 => 'Registrasi',
        2 => 'Verifikasi',
        3 => 'Pemeriksaan',
        4 => 'Analisis Kepegawaian dan Hukum',
        5 => 'Keputusan',
        6 => 'Penyampaian',
        7 => 'Eksekusi SDM',
        8 => 'Eksekusi Keuangan',
        9 => 'Penutupan',
    ];

    public const TINGKAT = ['ringan', 'sedang', 'berat', 'sanksi_moral'];

    /** Pemetaan putusan upaya administratif → kategori (K-54 butir 6, keputusan Sahisnu 15-12-2026; AC-D09.12). */
    public const KATEGORI_PUTUSAN = [
        'memperkuat'     => 'menguatkan',
        'memperingan'    => 'mengubah',
        'memperberat'    => 'mengubah',
        'mengubah'       => 'mengubah',
        'mencabut'       => 'membatalkan',
        'membatalkan'    => 'membatalkan',
        'tidak_diterima' => 'tidak_dapat_diterima',
    ];

    public const FORMAT = ['xlsx', 'pdf'];

    private const LABEL_POLA_LAINNYA = 'Di luar Tabel 1';

    private const LABEL_SEMESTER = [1 => 'I', 2 => 'II'];

    private const BATAS_ID = 500;

    /** Batas penyamaran keluaran anonim: angka 0–4 → "<5"; persen/median dari < 5 → "—" (FD-24, asumsi 6 MAKE-510). */
    private const BATAS_ANONIM = 5;

    // ------------------------------------------------------------------ Dashboard

    /**
     * `GET dashboard?periode=&unit=` (G, P, K).
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function dashboard(AksesKasus $akses, array $query): array
    {
        $p    = ListQuery::from($query, ['periode', 'unit']);
        $pic  = $akses->pic();
        $kode = $p->string('periode');

        if (! $pic) {
            if ($kode === PeriodeDisiplin::SEMUA) {
                throw ValidationException::forField('periode', 'Periode semua hanya untuk PIC Disiplin.');
            }

            if (array_key_exists('unit', $query)) {
                throw ValidationException::forField('unit', 'Saringan unit hanya untuk PIC Disiplin.');
            }
        }

        $periode = $kode === '' ? ($pic ? PeriodeDisiplin::semua() : PeriodeDisiplin::tahunBerjalan()) : PeriodeDisiplin::dari($kode);
        $unit    = null;

        if ($pic && $p->string('unit') !== '') {
            if (preg_match('/^[1-9][0-9]{0,9}\z/', $p->string('unit')) !== 1) {
                throw ValidationException::forField('unit', 'Unit tidak valid.');
            }

            $unit = (int) $p->string('unit');
        }

        if (! $pic) {
            return ['jenis' => 'anonim', 'periode' => $periode->dto()] + $this->ringkasAnonim($periode);
        }

        $kasus = $this->kasus($periode, $unit);
        $d     = $this->muat(array_keys($kasus));

        $pilihan = $this->pilihanUnit();
        $pola    = self::pola($kasus, $d);

        return [
            'jenis'               => 'operasional',
            'periode'             => $periode->dto(),
            'unit'                => $unit === null ? null : ['id' => $unit, 'nama' => self::namaUnit($pilihan, $unit)],
            'pilihan_unit'        => $pilihan,
            'cakupan'             => count($kasus),
            'kpi'                 => $this->kpi($kasus, $d),
            'per_tahap'           => self::perTahap($kasus),
            'jenis_keputusan'     => $this->hitungTingkat($kasus, $d),
            'ketepatan_waktu'     => $this->ketepatan($kasus, $d, null),
            'pola'                => $pola['pola'],
            'pola_lainnya_uraian' => $pola['uraian'],
            'tren'                => self::tren($kasus, $d),
            'upaya_administratif' => self::upaya($d['upaya']),
            'kepatuhan_eksekusi'  => $this->kepatuhan($kasus, $d),
        ];
    }

    /**
     * Ringkasan anonim menurut tanggal registrasi, satu sumber untuk dashboard G/K dan Beranda Disiplin (`saya/beranda`), dengan cakupan
     * sama = semua jalur (asumsi 2 MAKE-510 diubah Sahisnu 28-12-2026). Angka 0–4 → "<5" (FD-24).
     *
     * @return array{teregistrasi: string, selesai: string, keputusan_ditetapkan: string, keputusan_per_tingkat: array{ringan: string, sedang: string, berat: string, tidak_terbukti: string}}
     */
    public function ringkasAnonim(PeriodeDisiplin $periode): array
    {
        $kasus   = $this->kasus($periode, null);
        $d       = $this->muat(array_keys($kasus));
        $tingkat = $this->hitungTingkat($kasus, $d);

        return [
            'teregistrasi'          => KeputusanSaya::samar(count($kasus)),
            'selesai'               => KeputusanSaya::samar(count(array_filter($kasus, static fn (array $k): bool => $k['keadaan'] === 'selesai'))),
            'keputusan_ditetapkan'  => KeputusanSaya::samar($tingkat['total']),
            'keputusan_per_tingkat' => [
                'ringan'         => KeputusanSaya::samar($tingkat['ringan']),
                'sedang'         => KeputusanSaya::samar($tingkat['sedang']),
                'berat'          => KeputusanSaya::samar($tingkat['berat']),
                'tidak_terbukti' => KeputusanSaya::samar($tingkat['tidak_terbukti']),
            ],
        ];
    }

    /**
     * Persen untuk keluaran anonim: "—" bila penyebut < 5 atau belum ada (asumsi 6 MAKE-510 diubah Sahisnu 28-12-2026).
     */
    public static function persenAnonim(?int $persen, int $penyebut): string
    {
        return $persen === null || $penyebut < self::BATAS_ANONIM ? '—' : $persen . '%';
    }

    /** Median untuk keluaran anonim: "—" bila dihitung dari < 5 kasus (asumsi 6 MAKE-510). */
    public static function medianAnonim(?int $median, int $jumlah, string $satuan): string
    {
        return $median === null || $jumlah < self::BATAS_ANONIM ? '—' : $median . ' ' . $satuan;
    }

    // ------------------------------------------------------------------ Laporan anonim (SK F.6)

    /**
     * `GET laporan-anonim?periode=` (P): pratinjau JSON.
     *
     * @param array<string, mixed> $query
     *
     * @return array{periode: array<string, mixed>, indikator: list<array{kode: string, label: string, nilai: string, definisi: string}>}
     */
    public function laporanAnonim(AksesKasus $akses, array $query): array
    {
        $akses->wajibPetugas('pic');
        $p       = ListQuery::from($query, ['periode', 'format']);
        $periode = $p->string('periode') === '' ? PeriodeDisiplin::tahunBerjalan() : PeriodeDisiplin::dari($p->string('periode'));
        $kasus   = $this->kasus(null, null);
        $d       = $this->muat(array_keys($kasus));

        $reg     = array_filter($kasus, static fn (array $k): bool => $periode->memuatTanggal($k['tgl_reg']));
        $putus   = array_filter($kasus, static fn (array $k): bool => $periode->memuatTanggal($d['kp'][$k['id']]['tanggal'] ?? null));
        $tingkat = $this->hitungTingkat($putus, $d);
        $tepat   = $this->ketepatan($kasus, $d, $periode);
        $upaya   = array_filter($d['upaya'], static fn (array $u): bool => $periode->memuatTanggal($u['tgl_pengajuan']));
        $s       = KeputusanSaya::samar(...);

        return [
            'periode'   => $periode->dto(),
            'indikator' => [
                ['kode' => 'teregistrasi', 'label' => 'Kasus teregistrasi', 'nilai' => $s(count($reg)), 'definisi' => 'Pengaduan dan temuan yang mendapat nomor kasus'],
                ['kode' => 'selesai', 'label' => 'Kasus selesai', 'nilai' => $s(count(array_filter($reg, static fn (array $k): bool => $k['keadaan'] === 'selesai'))), 'definisi' => 'Kasus teregistrasi pada periode ini yang berstatus selesai'],
                ['kode' => 'keputusan_per_tingkat', 'label' => 'Keputusan ringan / sedang / berat / tidak terbukti', 'nilai' => implode(' / ', array_map($s, [$tingkat['ringan'], $tingkat['sedang'], $tingkat['berat'], $tingkat['tidak_terbukti']])), 'definisi' => 'Menurut tanggal penetapan keputusan'],
                ['kode' => 'tepat_waktu', 'label' => 'Tahap selesai tepat waktu', 'nilai' => self::persenAnonim($tepat['persen'], $tepat['tahap_selesai']), 'definisi' => 'Tahap yang selesai dalam batas parameter'],
                ['kode' => 'median_keputusan', 'label' => 'Median registrasi → keputusan', 'nilai' => self::medianAnonim($tepat['median_hari_kerja'], $tepat['median_dari'], 'hari kerja'), 'definisi' => 'Dihitung dari tanggal registrasi ke tanggal keputusan'],
                ['kode' => 'upaya_diajukan', 'label' => 'Keberatan/banding diajukan', 'nilai' => $s(count($upaya)), 'definisi' => 'Terhadap keputusan yang disampaikan'],
            ],
        ];
    }

    /**
     * `GET laporan-anonim?periode=&format=xlsx|pdf` (P): berkas + audit unduhan (AC-D09.7).
     *
     * @param array<string, mixed> $query
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function unduhLaporanAnonim(AksesKasus $akses, array $query, string $format): array
    {
        $akses->wajibPetugas('pic');
        self::cekFormat($format);
        $lap     = $this->laporanAnonim($akses, $query);
        $judul   = 'Statistik Anonim Penanganan Disiplin';
        $baris   = array_map(static fn (array $i): array => [$i['label'], $i['nilai'], $i['definisi']], $lap['indikator']);
        $nama    = 'laporan-anonim-disiplin-' . $lap['periode']['kode'] . '.' . $format;
        $catatan = 'Angka di bawah 5 ditampilkan sebagai "<5"; persen dan median yang dihitung dari kurang dari 5 ditampilkan "—". Kasus dihitung menurut tanggal registrasi; keputusan menurut tanggal penetapan; '
            . 'tahap menurut tanggal selesai (SK Sesmen 116/2026 Lampiran huruf F angka 6).';

        $hasil = $this->berkas($format, $judul, $lap['periode']['label'], ['Indikator', 'Nilai', 'Definisi'], $baris, $catatan, $nama, $akses);
        $this->catatUnduh($akses, 'anonim-' . $lap['periode']['kode'], ['laporan' => 'anonim', 'periode' => $lap['periode']['kode'], 'format' => $format]);

        return $hasil;
    }

    // ------------------------------------------------------------------ Laporan semester (SK F.1, F.3, F.4)

    /**
     * `GET laporan-semester?semester=&tahun=` (P).
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function laporanSemester(AksesKasus $akses, array $query): array
    {
        $akses->wajibPetugas('pic');
        $p      = ListQuery::from($query, ['semester', 'tahun']);
        $errors = [];

        if (! in_array($p->string('semester'), ['1', '2'], true)) {
            $errors['semester'] = 'Semester harus 1 atau 2.';
        }

        if (preg_match('/^\d{4}\z/', $p->string('tahun')) !== 1 || ! PeriodeDisiplin::tahunSah((int) $p->string('tahun'))) {
            $errors['tahun'] = 'Tahun tidak valid.';
        }

        self::lemparBilaGalat($errors);

        $semester = (int) $p->string('semester');
        $tahun    = (int) $p->string('tahun');
        $per      = PeriodeDisiplin::semester($semester, $tahun);
        $kasus    = $this->kasus(null, null);
        $d        = $this->muat(array_keys($kasus));
        $reg      = array_filter($kasus, static fn (array $k): bool => $per->memuatTanggal($k['tgl_reg']));
        $efektif  = array_filter($kasus, static fn (array $k): bool => $per->memuatTanggal($d['efektif'][$k['id']] ?? null));

        // F.3 jumlah dan jenis laporan per sumber.
        $sumber = [];

        foreach ($reg as $k) {
            $sumber[$k['sumber']] = ($sumber[$k['sumber']] ?? 0) + 1;
        }

        ksort($sumber);
        $rincianSumber = [];

        foreach ($sumber as $kode => $n) {
            $rincianSumber[] = ['kode' => $kode, 'label' => ReferensiDisiplin::SUMBER[$kode] ?? (string) $kode, 'jumlah' => $n];
        }

        // F.3/F.4 ketepatan waktu per tahap.
        $tepat  = $this->ketepatan($kasus, $d, $per);
        $perLog = [];

        foreach ($d['log'] as $l) {
            if (! $per->memuatTanggal($l['selesai'])) {
                continue;
            }

            $t = (int) $l['tahap'];
            $perLog[$t] ??= ['tahap' => $t, 'label' => self::NAMA_TAHAP[$t] ?? (string) $t, 'selesai' => 0, 'tepat' => 0];
            $perLog[$t]['selesai']++;
            $perLog[$t]['tepat'] += (int) $l['lewat'] === 0 ? 1 : 0;
        }

        ksort($perLog);

        // F.3 pelaksanaan keputusan (SDM) dan F.4 tindak lanjut keuangan — menurut tanggal efektif.
        $sdm        = array_filter($efektif, fn (array $k): bool => $this->terbukti($k, $d));
        $sdmSelesai = count(array_filter($sdm, static fn (array $k): bool => ($d['ek'][$k['id']]['sdm_selesai_at'] ?? null) !== null));
        $keu        = self::potongan($efektif, $d);

        // F.3/F.4 koreksi.
        $koreksi  = $this->db->table('dis_koreksi')->select('mulai_at')->where('dibatalkan_at', null)->get()->getResultArray();
        $nKoreksi = count(array_filter($koreksi, static fn (array $r): bool => $per->memuatTanggal(PeriodeDisiplin::tanggalWib($r['mulai_at']))));
        $kd       = $this->db->table('dis_koreksi_data')->select('diajukan_at')->get()->getResultArray();
        $nKd      = count(array_filter($kd, static fn (array $r): bool => $per->memuatTanggal(PeriodeDisiplin::tanggalWib($r['diajukan_at']))));

        // F.4 kasus teregistrasi / berjalan dan rekonsiliasi.
        $berjalan = count(array_filter($reg, static fn (array $k): bool => $k['keadaan'] === 'berjalan'));
        $selesai  = array_filter($reg, static fn (array $k): bool => $k['keadaan'] === 'selesai');
        $lengkap  = count(array_filter($selesai, fn (array $k): bool => $this->rekonsiliasiLengkap($k['id'])));
        $itikad   = count(array_filter($reg, static fn (array $k): bool => $k['itikad_buruk'] === 1));
        $nSumber  = count($reg);

        return [
            'semester'  => $semester,
            'tahun'     => $tahun,
            'dari'      => $per->dari,
            'sampai'    => $per->sampai,
            'indikator' => [
                self::indikator('F.3', 'penugasan_berisiko', 'Kepatuhan penugasan berisiko', null, null, null, 'Dari modul pengendalian risiko (di luar sistem); dilengkapi manual oleh Biro SDMO.'),
                self::indikator('F.3', 'laporan_per_sumber', 'Jumlah dan jenis laporan', (string) $nSumber, ['jumlah' => $nSumber], $rincianSumber),
                self::indikator('F.3/F.4', 'ketepatan_waktu', 'Ketepatan waktu penanganan setiap tahap', $tepat['persen'] === null ? '—' : $tepat['persen'] . '% dari ' . $tepat['tahap_selesai'] . ' tahap', ['tepat' => $tepat['tepat_waktu'], 'selesai' => $tepat['tahap_selesai'], 'persen' => $tepat['persen']], array_values($perLog)),
                self::indikator('F.3', 'pelaksanaan_sdm', 'Ketepatan pelaksanaan keputusan (SDM)', $sdmSelesai . ' / ' . count($sdm), ['selesai' => $sdmSelesai, 'total' => count($sdm)]),
                self::indikator('F.4', 'tindak_lanjut_keuangan', 'Kesesuaian tindak lanjut keuangan', $keu['tepat'] . ' / ' . $keu['total'] . ' tepat periode', $keu),
                self::indikator('F.3/F.4', 'koreksi', 'Jumlah koreksi data atau pemulihan', (string) ($nKoreksi + $nKd), ['koreksi_pemulihan' => $nKoreksi, 'koreksi_data' => $nKd]),
                self::indikator('F.3', 'kepatuhan_unit', 'Kepatuhan unit kerja', null, null, null, 'Dari laporan unit kerja (di luar sistem); dilengkapi manual oleh Biro SDMO.'),
                self::indikator('F.4', 'teregistrasi_berjalan', 'Kasus teregistrasi / berjalan', $nSumber . ' / ' . $berjalan, ['teregistrasi' => $nSumber, 'berjalan' => $berjalan]),
                self::indikator('F.4', 'rekonsiliasi', 'Kelengkapan rekonsiliasi', $lengkap . ' / ' . count($selesai) . ' kasus selesai', ['lengkap' => $lengkap, 'selesai' => count($selesai)]),
                self::indikator('F.4', 'dashboard', 'Dashboard', 'Tersedia dan diperbarui otomatis'),
                self::indikator('C.4.f', 'itikad_buruk', 'Laporan dinilai beritikad buruk', (string) $itikad, ['jumlah' => $itikad]),
            ],
        ];
    }

    /**
     * `GET laporan-semester/{xlsx|pdf}?semester=&tahun=` (P): berkas + audit unduhan.
     *
     * @param array<string, mixed> $query
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    public function unduhLaporanSemester(AksesKasus $akses, array $query, string $format): array
    {
        $akses->wajibPetugas('pic');
        self::cekFormat($format);
        $lap     = $this->laporanSemester($akses, $query);
        $label   = 'Semester ' . self::LABEL_SEMESTER[$lap['semester']] . ' ' . $lap['tahun'];
        $baris   = array_map(static fn (array $i): array => [$i['acuan'], $i['label'], $i['nilai'] ?? '—', self::teksRincian($i)], $lap['indikator']);
        $nama    = 'laporan-semester-' . $lap['semester'] . '-' . $lap['tahun'] . '-disiplin.' . $format;
        $catatan = 'Indikator dihitung otomatis dari data sistem (SK Sesmen 116/2026 Lampiran huruf F angka 1). Kasus menurut tanggal '
            . 'registrasi; keputusan menurut tanggal penetapan; eksekusi menurut tanggal efektif. Indikator dari luar sistem dilengkapi manual.';

        $hasil = $this->berkas($format, 'Laporan Pelaksanaan ' . $label . ' — Disiplin Terintegrasi', $label, ['Acuan', 'Indikator', 'Nilai', 'Rincian/Catatan'], $baris, $catatan, $nama, $akses);
        $this->catatUnduh($akses, 'semester-' . $lap['semester'] . '-' . $lap['tahun'], ['laporan' => 'semester', 'semester' => $lap['semester'], 'tahun' => $lap['tahun'], 'format' => $format]);

        return $hasil;
    }

    // ------------------------------------------------------------------ Data

    /**
     * Kasus tercakup (kunci = id). `tgl_reg` = tanggal registrasi WIB.
     *
     * @return array<int, array{id: int, tahap: int, keadaan: string, batas_tahap: string|null, tgl_reg: string|null, id_unit: int|null, dibatalkan: int, itikad_buruk: int, sumber: int}>
     */
    private function kasus(?PeriodeDisiplin $periode, ?int $unit): array
    {
        $b = $this->db->table('dis_kasus')->select('id_kasus, tahap, keadaan, batas_tahap, created_at, id_unit, dibatalkan, itikad_buruk, sumber');

        if ($periode !== null && $periode->awalUtc() !== null) {
            $b->where('created_at >=', $periode->awalUtc())->where('created_at <', $periode->akhirUtc());
        }

        if ($unit !== null) {
            $b->where('id_unit', $unit);
        }

        $hasil = [];

        foreach ($b->orderBy('id_kasus', 'ASC')->get()->getResultArray() as $r) {
            $id         = (int) $r['id_kasus'];
            $hasil[$id] = [
                'id'           => $id,
                'tahap'        => (int) $r['tahap'],
                'keadaan'      => (string) $r['keadaan'],
                'batas_tahap'  => $r['batas_tahap'],
                'tgl_reg'      => PeriodeDisiplin::tanggalWib($r['created_at']),
                'id_unit'      => $r['id_unit'] === null ? null : (int) $r['id_unit'],
                'dibatalkan'   => (int) $r['dibatalkan'],
                'itikad_buruk' => (int) $r['itikad_buruk'],
                'sumber'       => (int) $r['sumber'],
            ];
        }

        return $hasil;
    }

    /**
     * Tabel terkait kasus `$ids` (kunci = id kasus).
     *
     * @param list<int> $ids
     *
     * @return array{kp: array<int, array<string, mixed>>, upaya: array<int, array<string, mixed>>, ver: array<int, array<string, mixed>>, per: array<int, array<string, mixed>>, log: list<array<string, mixed>>, efektif: array<int, string|null>, ek: array<int, array<string, mixed>>, blokir: array<int, true>, koreksi: array<int, true>}
     */
    private function muat(array $ids): array
    {
        $kp = $this->peta('dis_keputusan', 'id_kasus, hasil, hk_tingkat, tanggal', $ids);
        $up = $this->peta('dis_upaya_administratif', 'id_kasus, putusan, tgl_pengajuan', $ids);
        $vr = $this->peta('dis_verifikasi', 'id_kasus, pola_perkiraan, pola_lainnya_uraian', $ids);
        $pr = $this->peta('dis_pemeriksaan', 'id_kasus, pola_utama, pola_lainnya_uraian', $ids);
        $py = $this->peta('dis_penyampaian', 'id_kasus, tgl_efektif', $ids);
        $ek = $this->peta('dis_eksekusi', 'id_kasus, sdm_selesai_at, periode_seharusnya, periode_realisasi, keuangan_selesai_at', $ids);

        $log = $blokir = $koreksi = [];

        foreach (array_chunk($ids, self::BATAS_ID) as $bagian) {
            array_push($log, ...$this->db->table('dis_tahap_log')->select('id_kasus, tahap, selesai, lewat')->where('jenis', 'tahap')
                ->where('selesai IS NOT NULL', null, false)->whereIn('id_kasus', $bagian)->get()->getResultArray());

            foreach ($this->db->table('dis_blokir')->select('id_kasus')->where('dibuka_at', null)->whereIn('id_kasus', $bagian)->get()->getResultArray() as $r) {
                $blokir[(int) $r['id_kasus']] = true;
            }

            foreach ($this->db->table('dis_koreksi')->select('id_kasus')->where('dibatalkan_at', null)->whereIn('id_kasus', $bagian)->get()->getResultArray() as $r) {
                $koreksi[(int) $r['id_kasus']] = true;
            }
        }

        return [
            'kp'      => $kp,
            'upaya'   => $up,
            'ver'     => $vr,
            'per'     => $pr,
            'log'     => $log,
            'efektif' => array_map(static fn (array $r): ?string => $r['tgl_efektif'], $py),
            'ek'      => $ek,
            'blokir'  => $blokir,
            'koreksi' => $koreksi,
        ];
    }

    /**
     * Baris `$tabel` untuk kasus `$ids`, kunci = `id_kasus`.
     *
     * @param list<int> $ids
     *
     * @return array<int, array<string, mixed>>
     */
    private function peta(string $tabel, string $kolom, array $ids): array
    {
        $hasil = [];

        foreach (array_chunk($ids, self::BATAS_ID) as $bagian) {
            foreach ($this->db->table($tabel)->select($kolom)->whereIn('id_kasus', $bagian)->get()->getResultArray() as $r) {
                $hasil[(int) $r['id_kasus']] = $r;
            }
        }

        return $hasil;
    }

    /**
     * @return list<array{id: int, nama: string}>
     */
    private function pilihanUnit(): array
    {
        $rows = $this->db->table('dis_kasus')->select('id_unit, terlapor_unit')->where('id_unit IS NOT NULL', null, false)
            ->orderBy('id_kasus', 'DESC')->get()->getResultArray();
        $unit = [];

        foreach ($rows as $r) {
            $id = (int) $r['id_unit'];
            $unit[$id] ??= trim((string) ($r['terlapor_unit'] ?? '')) !== '' ? trim((string) $r['terlapor_unit']) : 'Unit ' . $id;
        }

        $hasil = [];

        foreach ($unit as $id => $nama) {
            $hasil[] = ['id' => $id, 'nama' => $nama];
        }

        usort($hasil, static fn (array $a, array $b): int => strcmp($a['nama'], $b['nama']) ?: $a['id'] <=> $b['id']);

        return $hasil;
    }

    /**
     * @param list<array{id: int, nama: string}> $pilihan
     */
    private static function namaUnit(array $pilihan, int $id): ?string
    {
        foreach ($pilihan as $u) {
            if ($u['id'] === $id) {
                return $u['nama'];
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ Hitungan

    /**
     * @param array<int, array<string, mixed>> $kasus
     * @param array<string, mixed>             $d
     *
     * @return array{teregistrasi: int, berjalan: int, selesai: int, tidak_dilanjutkan: int, lewat_tenggat: int}
     */
    private function kpi(array $kasus, array $d): array
    {
        $hariIni = self::hariIni();
        $n       = ['teregistrasi' => count($kasus), 'berjalan' => 0, 'selesai' => 0, 'tidak_dilanjutkan' => 0, 'lewat_tenggat' => 0];

        foreach ($kasus as $k) {
            if (isset($n[$k['keadaan']])) {
                $n[$k['keadaan']]++;
            }

            // CR-266: kasus yang menunggu putusan upaya administratif tidak dihitung lewat tenggat.
            if ($k['keadaan'] === 'berjalan' && is_string($k['batas_tahap']) && $k['batas_tahap'] < $hariIni && ! self::menungguPutusan($k, $d)) {
                $n['lewat_tenggat']++;
            }
        }

        return $n;
    }

    /**
     * @param array<int, array<string, mixed>> $kasus
     *
     * @return list<array{tahap: int, label: string, jumlah: int}>
     */
    private static function perTahap(array $kasus): array
    {
        $n = array_fill(1, 9, 0);

        foreach ($kasus as $k) {
            if ($k['keadaan'] === 'berjalan' && isset($n[$k['tahap']])) {
                $n[$k['tahap']]++;
            }
        }

        $hasil = [];

        foreach ($n as $t => $jumlah) {
            $hasil[] = ['tahap' => $t, 'label' => self::NAMA_TAHAP[$t], 'jumlah' => $jumlah];
        }

        return $hasil;
    }

    /**
     * Jenis keputusan menurut tingkat; `tidak_terbukti` termasuk dibatalkan lewat koreksi atau putusan Mencabut/Membatalkan.
     *
     * @param array<int, array<string, mixed>> $kasus
     * @param array<string, mixed>             $d
     *
     * @return array{ringan: int, sedang: int, berat: int, sanksi_moral: int, tidak_terbukti: int, total: int}
     */
    private function hitungTingkat(array $kasus, array $d): array
    {
        $n = ['ringan' => 0, 'sedang' => 0, 'berat' => 0, 'sanksi_moral' => 0, 'tidak_terbukti' => 0, 'total' => 0];

        foreach ($kasus as $k) {
            $t = self::tingkat($k, $d);

            if ($t !== null) {
                $n[$t]++;
                $n['total']++;
            }
        }

        return $n;
    }

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $d
     */
    public static function tingkat(array $k, array $d): ?string
    {
        $kp = $d['kp'][$k['id']] ?? null;

        if ($k['tahap'] < 6 || $kp === null || ! is_string($kp['hasil'])) {
            return null;
        }

        if ($kp['hasil'] === 'tidak_terbukti' || $k['dibatalkan'] === 1 || self::dicabut($k, $d)) {
            return 'tidak_terbukti';
        }

        return in_array($kp['hk_tingkat'], self::TINGKAT, true) ? (string) $kp['hk_tingkat'] : null;
    }

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $d
     */
    private static function dicabut(array $k, array $d): bool
    {
        return in_array($d['upaya'][$k['id']]['putusan'] ?? null, PenyampaianPenutupan::PUTUSAN_PULIH, true);
    }

    /**
     * Hukuman terbukti yang tetap berlaku (bukan dibatalkan/dicabut).
     *
     * @param array<string, mixed> $k
     * @param array<string, mixed> $d
     */
    private function terbukti(array $k, array $d): bool
    {
        return ($d['kp'][$k['id']]['hasil'] ?? null) === 'terbukti' && $k['dibatalkan'] !== 1 && ! self::dicabut($k, $d);
    }

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $d
     */
    private static function menungguPutusan(array $k, array $d): bool
    {
        return $k['tahap'] === 6 && isset($d['upaya'][$k['id']]) && $d['upaya'][$k['id']]['putusan'] === null;
    }

    /**
     * Ketepatan waktu (log tahap selesai; `$periode` = saring tanggal selesai log dan tanggal keputusan) + median registrasi →
     * keputusan (hari kerja, nilai ke-⌊n/2⌋ [P `stats()`]).
     *
     * @param array<int, array<string, mixed>> $kasus
     * @param array<string, mixed>             $d
     *
     * @return array{tahap_selesai: int, tepat_waktu: int, persen: int|null, median_hari_kerja: int|null, median_dari: int}
     */
    private function ketepatan(array $kasus, array $d, ?PeriodeDisiplin $periode): array
    {
        $selesai = $tepat = 0;

        foreach ($d['log'] as $l) {
            if (! isset($kasus[(int) $l['id_kasus']]) || ($periode !== null && ! $periode->memuatTanggal($l['selesai']))) {
                continue;
            }

            $selesai++;
            $tepat += (int) $l['lewat'] === 0 ? 1 : 0;
        }

        $pasangan = [];

        foreach ($kasus as $k) {
            $tgl = $d['kp'][$k['id']]['tanggal'] ?? null;

            if (is_string($tgl) && $k['tgl_reg'] !== null && ($periode === null || $periode->memuatTanggal($tgl))) {
                $pasangan[] = [$k['tgl_reg'], $tgl];
            }
        }

        $median = null;

        if ($pasangan !== []) {
            $semua = array_merge(...$pasangan);
            $libur = service('hariLiburService')->tanggalLibur(min($semua), max($semua));
            $hk    = array_map(static fn (array $p): int => HariKerjaDisiplin::selisih($p[0], $p[1], $libur), $pasangan);
            sort($hk);
            $median = $hk[intdiv(count($hk), 2)];
        }

        return [
            'tahap_selesai'     => $selesai,
            'tepat_waktu'       => $tepat,
            'persen'            => $selesai === 0 ? null : (int) round($tepat / $selesai * 100),
            'median_hari_kerja' => $median,
            'median_dari'       => count($pasangan),
        ];
    }

    /**
     * Kasus per pola (pola utama Tahap 3, atau perkiraan Tahap 2) + uraian pola di luar Tabel 1 (AC-D09.10).
     *
     * @param array<int, array<string, mixed>> $kasus
     * @param array<string, mixed>             $d
     *
     * @return array{pola: list<array{kode: int, label: string, jumlah: int}>, uraian: list<string>}
     */
    private static function pola(array $kasus, array $d): array
    {
        $n      = array_fill_keys(array_keys(ReferensiDisiplin::POLA), 0);
        $uraian = [];

        foreach ($kasus as $k) {
            $sumber = isset($d['per'][$k['id']]) && $d['per'][$k['id']]['pola_utama'] !== null
                ? ['pola' => $d['per'][$k['id']]['pola_utama'], 'uraian' => $d['per'][$k['id']]['pola_lainnya_uraian']]
                : (isset($d['ver'][$k['id']]) && $d['ver'][$k['id']]['pola_perkiraan'] !== null
                    ? ['pola' => $d['ver'][$k['id']]['pola_perkiraan'], 'uraian' => $d['ver'][$k['id']]['pola_lainnya_uraian']]
                    : null);

            if ($sumber === null || ! array_key_exists((int) $sumber['pola'], $n)) {
                continue;
            }

            $kode = (int) $sumber['pola'];
            $n[$kode]++;

            if ($kode === ReferensiDisiplin::POLA_LAINNYA && is_string($sumber['uraian']) && trim($sumber['uraian']) !== '') {
                $uraian[] = trim($sumber['uraian']);
            }
        }

        $pola = [];

        foreach ($n as $kode => $jumlah) {
            $pola[] = ['kode' => $kode, 'label' => $kode === ReferensiDisiplin::POLA_LAINNYA ? self::LABEL_POLA_LAINNYA : ReferensiDisiplin::POLA[$kode], 'jumlah' => $jumlah];
        }

        return ['pola' => $pola, 'uraian' => $uraian];
    }

    /**
     * Tren 6 bulan terakhir s.d. bulan berjalan (WIB): masuk = bulan registrasi, diputus = bulan tanggal keputusan (AC-D09.11).
     *
     * @param array<int, array<string, mixed>> $kasus
     * @param array<string, mixed>             $d
     *
     * @return list<array{bulan: string, masuk: int, diputus: int}>
     */
    private static function tren(array $kasus, array $d): array
    {
        $awal  = new DateTimeImmutable(substr(self::hariIni(), 0, 7) . '-01', new DateTimeZone('UTC'));
        $bulan = [];

        for ($i = 5; $i >= 0; $i--) {
            $bulan[$awal->modify("-{$i} month")->format('Y-m')] = ['masuk' => 0, 'diputus' => 0];
        }

        foreach ($kasus as $k) {
            $m = substr((string) $k['tgl_reg'], 0, 7);

            if (isset($bulan[$m])) {
                $bulan[$m]['masuk']++;
            }

            $p = substr((string) ($d['kp'][$k['id']]['tanggal'] ?? ''), 0, 7);

            if (isset($bulan[$p])) {
                $bulan[$p]['diputus']++;
            }
        }

        $hasil = [];

        foreach ($bulan as $m => $n) {
            $hasil[] = ['bulan' => $m] + $n;
        }

        return $hasil;
    }

    /**
     * @param array<int, array<string, mixed>> $upaya
     *
     * @return array{diajukan: int, menguatkan: int, mengubah: int, membatalkan: int, tidak_dapat_diterima: int, belum_diputus: int}
     */
    private static function upaya(array $upaya): array
    {
        $n = ['diajukan' => count($upaya), 'menguatkan' => 0, 'mengubah' => 0, 'membatalkan' => 0, 'tidak_dapat_diterima' => 0, 'belum_diputus' => 0];

        foreach ($upaya as $u) {
            $kategori = $u['putusan'] === null ? 'belum_diputus' : (self::KATEGORI_PUTUSAN[$u['putusan']] ?? null);

            if ($kategori !== null) {
                $n[$kategori]++;
            }
        }

        return $n;
    }

    /**
     * @param array<int, array<string, mixed>> $kasus
     * @param array<string, mixed>             $d
     *
     * @return array{sdm_selesai: int, sdm_total: int, blokir_aktif: int, potongan_tepat: int, potongan_total: int, koreksi_pemulihan: int}
     */
    private function kepatuhan(array $kasus, array $d): array
    {
        $sdm = array_filter($kasus, fn (array $k): bool => $this->terbukti($k, $d) && ($d['efektif'][$k['id']] ?? null) !== null);
        $keu = self::potongan($kasus, $d);

        return [
            'sdm_selesai'       => count(array_filter($sdm, static fn (array $k): bool => ($d['ek'][$k['id']]['sdm_selesai_at'] ?? null) !== null)),
            'sdm_total'         => count($sdm),
            'blokir_aktif'      => count(array_intersect_key($d['blokir'], $kasus)),
            'potongan_tepat'    => $keu['tepat'],
            'potongan_total'    => $keu['total'],
            'koreksi_pemulihan' => count(array_intersect_key($d['koreksi'], $kasus)),
        ];
    }

    /**
     * Potongan tepat periode: kasus dengan Tahap 8 selesai dan periode realisasi terisi; tepat = bulan efektif ≤ realisasi ≤ seharusnya
     * (CR-411).
     *
     * @param array<int, array<string, mixed>> $kasus
     * @param array<string, mixed>             $d
     *
     * @return array{tepat: int, total: int}
     */
    private static function potongan(array $kasus, array $d): array
    {
        $tepat = $total = 0;

        foreach ($kasus as $k) {
            $e = $d['ek'][$k['id']] ?? null;

            if ($e === null || $e['keuangan_selesai_at'] === null || ! is_string($e['periode_realisasi'])) {
                continue;
            }

            $total++;
            // CR-411: realisasi lebih awal dari bulan efektif bukan "tepat periode" (selisih periode, K-58 butir H).
            $tepat += is_string($e['periode_seharusnya'])
                && ! PenyampaianPenutupan::selisihPeriode($e['periode_realisasi'], $e['periode_seharusnya'], substr((string) ($d['efektif'][$k['id']] ?? ''), 0, 7)) ? 1 : 0;
        }

        return ['tepat' => $tepat, 'total' => $total];
    }

    private function rekonsiliasiLengkap(int $id): bool
    {
        $p = $this->db->table('dis_penutupan')->where('id_kasus', $id)->get()->getRowArray();

        if (! is_array($p)) {
            return false;
        }

        foreach ((new PenyampaianPenutupan($this->db, $this->config))->cekWajib($id) as $cek) {
            if ((int) ($p[$cek] ?? 0) !== 1) {
                return false;
            }
        }

        return true;
    }

    // ------------------------------------------------------------------ Berkas

    /**
     * @param array<string, mixed>|null $data
     * @param list<array<string, mixed>>|null $rincian
     *
     * @return array{acuan: string, kode: string, label: string, nilai: string|null, data: array<string, mixed>|null, rincian: list<array<string, mixed>>|null, catatan: string|null}
     */
    private static function indikator(string $acuan, string $kode, string $label, ?string $nilai, ?array $data = null, ?array $rincian = null, ?string $catatan = null): array
    {
        return ['acuan' => $acuan, 'kode' => $kode, 'label' => $label, 'nilai' => $nilai, 'data' => $data, 'rincian' => $rincian, 'catatan' => $catatan];
    }

    /**
     * @param array<string, mixed> $i
     */
    private static function teksRincian(array $i): string
    {
        if (is_array($i['rincian']) && $i['rincian'] !== []) {
            return implode('; ', array_map(static fn (array $r): string => isset($r['tahap'])
                ? $r['label'] . ': ' . $r['tepat'] . ' / ' . $r['selesai'] . ' tepat waktu'
                : $r['label'] . ': ' . $r['jumlah'], $i['rincian']));
        }

        return (string) ($i['catatan'] ?? '');
    }

    private static function cekFormat(string $format): void
    {
        if (! in_array($format, self::FORMAT, true)) {
            throw ValidationException::forField('format', 'Format harus xlsx atau pdf.');
        }
    }

    /**
     * XLSX (sel teks, AC-D09.4) atau PDF ber-kop.
     *
     * @param list<string>       $header
     * @param list<list<string>> $baris
     *
     * @return array{isi: string, nama: string, mime: string}
     */
    private function berkas(string $format, string $judul, string $periode, array $header, array $baris, string $catatan, string $nama, AksesKasus $akses): array
    {
        if ($format === 'xlsx') {
            $isi = EksporTabel::xlsx($header, $baris, 'Laporan', [
                ['teks' => $judul, 'gaya' => 'judul'],
                ['teks' => 'Periode: ' . $periode],
                ['teks' => $catatan, 'gaya' => 'wrap'],
                ['teks' => ''],
            ]);

            return ['isi' => $isi, 'nama' => $nama, 'mime' => EksporTabel::MIME[EksporTabel::XLSX]];
        }

        $html = view('pdf/disiplin_laporan', ['judul' => $judul, 'periode' => $periode, 'header' => $header, 'baris' => $baris, 'catatan' => $catatan]);
        $isi  = Pdf::renderer()->render(new DokumenPdf($judul, $html, KopDokumen::html(null, null, $this->db), RenderDokumenPdf::kaki($this->namaPencetak($akses))));

        return ['isi' => $isi, 'nama' => $nama, 'mime' => 'application/pdf'];
    }

    private function namaPencetak(AksesKasus $akses): string
    {
        $u = $akses->idPengguna === null ? null : $this->db->table('pengguna')->select('name, username')->where('id_pengguna', $akses->idPengguna)->get()->getRowArray();

        if (! is_array($u)) {
            return 'pengguna';
        }

        return trim((string) ($u['name'] ?? '')) !== '' ? trim((string) $u['name']) : (string) $u['username'];
    }

    /**
     * @param array<string, mixed> $after
     */
    private function catatUnduh(AksesKasus $akses, string $id, array $after): void
    {
        $idLog = (new AuditLogModel($this->db))->record(self::ENTITAS_UNDUH, $id, AuditLogModel::EVENT_CREATE, null, $after, $akses->idPengguna, $akses->nip);

        if ($idLog <= 0) {
            throw new RuntimeException('Catatan audit modul Disiplin gagal ditulis.');
        }
    }
}
