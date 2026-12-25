<?php

declare(strict_types=1);

namespace App\Libraries\Notifikasi\Pusat;

use App\Constants\Role;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeProsesInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Interfaces\Notifikasi\SumberNotifikasiInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Riwayat\AlurRiwayat;
use App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi;
use App\Libraries\Layanan\NamaPemroses;
use App\Libraries\Waktu\StempelUtc;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;

/**
 * S4 — histori approval per bulan (legacy `ah`, `L_notification.php:3346-4183`; Q7-35 kolom [K], presedensi diperbaiki).
 *
 * - Role 1: riwayat/usulan/Konket/biodata dengan `show_ua_biro` = 1 pada bulan `notif_date` (`LN:3379-3423`) + berita.
 * - Role 3: `show_ua_upt` (admin bersatker) / `show_ua_deputi` (tanpa satker) dalam lingkup proses (`LN:3554-3968`).
 *   Bug legacy `pegawai_hist` memakai `show_ua_deputi` untuk admin satker (`LN:3812`) tidak dibawa [V2].
 * - Role 2: LKH yang diverifikasi (`nip_atasan`, `status != 0`, `show_history_atasan` 1, bulan `updated_at`) dan cuti yang
 *   diputus sebagai AL (`status_al != 0`) atau PyB (`status_pyb != 0`) — OR legacy tanpa kurung (`LN:4002`) diperbaiki.
 *   Cuti memakai bulan `updated_at` karena alur cuti v2 tidak mengisi `notif_date` [V2]. TB/IB/PMK PIC belum: alur v2
 *   tidak mengisi `show_pl` / penanda pemroses (dicatat, tindak lanjut adapter).
 * - CR-241 (K-6/K-7, putusan Horii 09-12-2026): item aditif `jenis`, `id_baris`, `approver{nama}` (batch `NamaPemroses`, tanpa
 *   N+1), `reason_note`, `url_detail_fe` (= `/notifikasi/histori-approval/{jenis}/{id}` hanya bila jenis ∈
 *   `AntreanApproval::jenis(auth)`, selain itu null — FE tetap memakai `url_fe`). Role 1/3 juga memuat alur Admin yang
 *   boleh diproses (kp/jabatan/kgb/tanda-jasa; role 1 + ak), ikut legacy `LN:3351-3364`, `LN:3554-3572`, `LN:3770-3788`.
 * - CR-296: saringan `jenis` (kategori), `status` (label Disetujui/Ditolak/Revisi/Ditangguhkan → kode status per sumber), `unit|satker`
 *   (snapshot `pegawai_mutasi_jabatan`, pola antrean) dan rentang tanggal `mulai..akhir` (menggantikan bulan bila diisi).
 *   Hitungan per jenis (`jumlah_per_jenis`) memakai saringan yang sama kecuali `jenis`. Berita (sumber eksternal)
 *   tidak ikut bila saringan status/unit/satker/rentang dipakai (tidak bisa dicocokkan). Lanjutan (putusan Horii b):
 *   cuti kini berlabel keputusan pemanggil (AL `status_al` / PyB `status_pyb`) dan ikut saringan Status.
 * - CR-391 (P-B): LKH dan cuti ikut mengisi `approver` dan `reason_note`. LKH = `approved_by` dan `catatan` (hanya
 *   Ditolak/Revisi, alasan sama dengan CR-384); cuti = nama dan alasan tahap yang labelnya ditampilkan (AL atau PyB).
 */
final class HistoriApproval
{
    /**
     * Kunci CR-241 untuk sumber tanpa Detail Approval (LKH, cuti, berita); LKH dan cuti mengisi sendiri alasannya (CR-391).
     */
    private const TANPA_DETAIL = ['reason_note' => null, 'url_detail_fe' => null, '_approved_by' => null];

    /**
     * Label status saringan CR-296 (nilai `status` yang diterima endpoint).
     */
    public const STATUS = ['Disetujui', 'Ditolak', 'Revisi', 'Ditangguhkan'];

    private const LABEL_LKH = ['1' => 'Disetujui', '2' => 'Ditolak', '3' => 'Revisi'];

    /**
     * CR-296 lanjutan (putusan Horii b): label keputusan pemanggil atas cuti — `status_al` bila ia atasan langsung,
     * `status_pyb` bila ia PyB (PyB yang sudah memutus didahulukan). Kode 4 "Ditangguhkan" (teks label =
     * Usulan) hanya ada pada cuti; sejak CR-390 ikut menjadi pilihan saringan Status.
     */
    private const LABEL_CUTI = ['1' => 'Disetujui', '2' => 'Ditolak', '4' => 'Ditangguhkan'];

    private readonly AntreanApproval $antrean;

    /**
     * CR-312: kolom per tabel (nama tanpa prefiks) untuk satu objek service — diisi SATU kueri `information_schema` untuk semua
     * tabel kandidat histori, menggantikan `tableExists` + `getFieldNames` per tabel (2 kueri × ±20 tabel per permintaan).
     * Selalu membaca skema terkini (tanpa cache daftar tabel CI4, CR-113).
     *
     * @var array<string, list<string>>|null
     */
    private ?array $skema = null;

    /**
     * Saringan CR-296 untuk pemanggilan `daftar()` yang sedang berjalan.
     *
     * @var array{jenis?: string, status?: string, unit?: int, satker?: int, mulai?: string, akhir?: string}
     */
    private array $saring = [];

    public function __construct(
        private readonly BaseConnection $db,
        private readonly RiwayatRegistryInterface $registry,
        private readonly PegawaiScopeInterface $scope,
        private readonly SumberNotifikasiInterface $berita,
        ?AntreanApproval $antrean = null,
    ) {
        $this->antrean = $antrean ?? new AntreanApproval($db, $registry, $scope);
    }

    /**
     * @param array{jenis?: string, status?: string, unit?: int, satker?: int, mulai?: string, akhir?: string} $saring
     *
     * @return array{items: list<array<string, mixed>>, total: int, jumlah_per_jenis: array<string, int>, opsi_jenis: list<array{kode: string, label: string}>}
     */
    public function daftar(AuthContext $auth, string $bulan, int $batas, array $saring = []): array
    {
        $this->saring  = $saring;
        [$tahun, $bln] = array_map('intval', explode('-', $bulan));
        $role          = (int) $auth->role();
        $sumber        = [];
        // CR-241: jenis yang boleh dibuka Detail Approval (= antrean) — penentu `url_detail_fe` dan alur Admin (K-7).
        $detail = $this->antrean->jenis($auth);

        if (in_array($role, [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)) {
            $kolomUa = $role === Role::SUPER_ADMIN ? 'show_ua_biro' : (((string) ($auth->idSatker() ?? '')) !== '' ? 'show_ua_upt' : 'show_ua_deputi');

            foreach ($this->registry->semua() as $d) {
                $admin = $d->alur() === AlurRiwayat::Admin && array_key_exists($d->jenis(), $detail);

                if ($admin || in_array($d->alur(), [AlurRiwayat::SelfService, AlurRiwayat::Usulan], true)) {
                    $sumber[] = $this->sumberRiwayat($auth, $d, $kolomUa, $tahun, $bln, $detail);
                }
            }

            $sumber[] = $this->sumberTabel($auth, 'konket', 'Usulan Konket', 'absen_ijin', 'id', 'status', $kolomUa, $tahun, $bln, '/konket', ['V' => 'Disetujui', 'X' => 'Ditolak'], $detail);
            $sumber[] = $this->sumberTabel($auth, 'biodata', 'Pengajuan Perubahan Biodata', 'pegawai_hist', 'id_pegawai_hist', 'flag_update', $kolomUa, $tahun, $bln, '/pegawai/{nip}', ['3' => 'Disetujui', '2' => 'Ditolak'], $detail);
        } elseif ($role === Role::PEGAWAI && ($nip = (string) ($auth->nip() ?? '')) !== '') {
            $sumber[] = $this->sumberLkh($nip, $tahun, $bln);
            $sumber[] = $this->sumberCuti($nip, $tahun, $bln);
        }

        $items  = [];
        $total  = 0;
        $jumlah = [];
        $opsi   = [];
        $pilih  = $saring['jenis'] ?? null;

        foreach (array_filter($sumber) as [$hitung, $ambil, $kunci, $judul]) {
            $n              = $hitung()->countAllResults();
            $jumlah[$kunci] = ($jumlah[$kunci] ?? 0) + $n;
            $opsi[$kunci]   = $judul;

            if ($pilih !== null && $pilih !== $kunci) {
                continue;
            }

            $total += $n;

            if ($n > 0) {
                array_push($items, ...$ambil($batas));
            }
        }

        // Berita hanya bersaring bulan (sumber eksternal): ikut bila tidak ada saringan status/unit/satker/rentang.
        $beritaBoleh = array_intersect_key($saring, array_flip(['status', 'unit', 'satker', 'mulai', 'akhir'])) === [];

        if ($role === Role::SUPER_ADMIN && $this->berita->tersedia() && $beritaBoleh) {
            $kode        = $this->berita->kode();
            $opsi[$kode] = 'Berita';

            if ($pilih === null || $pilih === $kode) {
                $b             = $this->berita->histori($auth, $bulan, 1, $batas);
                $jumlah[$kode] = $b['total'];
                $total += $b['total'];

                foreach ($b['items'] as $i) {
                    $items[] = ['id' => $kode . ':' . (int) $i['id'], 'sumber' => $kode, 'jenis' => $kode, 'id_baris' => (int) $i['id']] + $i + self::TANPA_DETAIL;
                }
            } else {
                $jumlah[$kode] = $this->berita->histori($auth, $bulan, 1, 1)['total'];
            }
        }

        // CR-241 K-6: nama approver satu query untuk semua item (tanpa N+1).
        $nama = NamaPemroses::banyak($this->db, array_column($items, '_approved_by'), true);

        foreach ($items as &$item) {
            $id = $item['_approved_by'] ?? null;
            $item['approver'] ??= is_numeric($id) && isset($nama[(int) $id]) ? ['nama' => $nama[(int) $id]] : null;
            unset($item['_approved_by']);
        }

        unset($item);

        // CR-380: urutan sama dengan query per sumber (waktu, lalu id sebagai angka), supaya halaman tidak bertumpang tindih.
        usort($items, static fn (array $a, array $b): int => [$b['waktu'], $b['sumber'], $b['id_baris']] <=> [$a['waktu'], $a['sumber'], $a['id_baris']]);

        $opsiJenis = [];

        foreach ($opsi as $kode => $label) {
            $opsiJenis[] = ['kode' => (string) $kode, 'label' => $label];
        }

        usort($opsiJenis, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));
        $this->saring = [];

        return ['items' => $items, 'total' => $total, 'jumlah_per_jenis' => $jumlah, 'opsi_jenis' => $opsiJenis];
    }

    /**
     * Jenis yang mungkin muncul di histori pemanggil (untuk validasi `jenis`).
     *
     * @return list<string>
     */
    public function kodeJenis(AuthContext $auth): array
    {
        $role = (int) $auth->role();

        if ($role === Role::PEGAWAI) {
            return ['lkh', 'cuti'];
        }

        if (! in_array($role, [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)) {
            return [];
        }

        $detail = $this->antrean->jenis($auth);
        $kode   = ['konket', 'biodata'];

        foreach ($this->registry->semua() as $d) {
            if (($d->alur() === AlurRiwayat::Admin && array_key_exists($d->jenis(), $detail)) || in_array($d->alur(), [AlurRiwayat::SelfService, AlurRiwayat::Usulan], true)) {
                $kode[] = $d->jenis();
            }
        }

        if ($role === Role::SUPER_ADMIN && $this->berita->tersedia()) {
            $kode[] = $this->berita->kode();
        }

        return $kode;
    }

    /**
     * CR-296: periode (bulan, atau rentang `mulai..akhir` bila diisi) pada kolom tanggal.
     *
     * CR-312 (audit optimasi 17-12 P1-7): ditulis sebagai rentang setengah-terbuka `kolom >= awal AND kolom < akhir+1`
     * (sargable, indeks kolom tanggal terpakai) — hasil identik dengan `DATE(kolom) BETWEEN …` / `YEAR() = … AND MONTH() = …`
     * untuk kolom DATETIME (semua `notif_date` / `updated_at` sumber histori). CR-364: tanggal saringan = tanggal
     * WIB (sama dengan yang tampil), diubah ke UTC karena kolomnya UTC; NULL dan `0000-00-00` tetap tidak ikut.
     */
    private function periode(BaseBuilder $b, string $kolom, int $tahun, int $bln): void
    {
        if (isset($this->saring['mulai'], $this->saring['akhir'])) {
            [$awal, $akhir] = [StempelUtc::awalHari($this->saring['mulai']), StempelUtc::awalHariBerikut($this->saring['akhir'])];
        } else {
            $awal  = StempelUtc::awalHari(sprintf('%04d-%02d-01', $tahun, $bln));
            $akhir = StempelUtc::awalHari($bln === 12 ? sprintf('%04d-01-01', $tahun + 1) : sprintf('%04d-%02d-01', $tahun, $bln + 1));
        }

        $b->where("{$kolom} >=", $awal)->where("{$kolom} <", $akhir);
    }

    /**
     * CR-296 lanjutan: saringan Status pada cuti memakai keputusan pemanggil — PyB yang sudah memutus (`status_pyb`),
     * selain itu keputusan AL (`status_al`). Sama persis dengan {@see self::labelCuti()}.
     */
    private function saringStatusCuti(BaseBuilder $b, string $nip): void
    {
        if (! isset($this->saring['status'])) {
            return;
        }

        $kode = array_map('intval', array_keys(array_filter(self::LABEL_CUTI, fn (string $l): bool => $l === $this->saring['status'])));

        if ($kode === []) {
            $b->where('1 = 0', null, false);

            return;
        }

        $b->groupStart()
            ->groupStart()->where('t.nip_yang_menyetujui', $nip)->where('t.status_pyb !=', 0)->whereIn('t.status_pyb', $kode)->groupEnd()
            ->orGroupStart()
            ->where('t.nip_atasan_langsung', $nip)->where('t.status_al !=', 0)->whereIn('t.status_al', $kode)
            ->groupStart()->where('t.nip_yang_menyetujui !=', $nip)->orWhere('t.status_pyb', 0)->orWhere('t.status_pyb IS NULL', null, false)->groupEnd()
            ->groupEnd()
            ->groupEnd();
    }

    /**
     * @param array<string, mixed> $r
     */
    private static function labelCuti(array $r, string $nip): ?string
    {
        $kode = self::sebagaiPyb($r, $nip) ? (int) $r['status_pyb'] : ((string) ($r['nip_atasan_langsung'] ?? '') === $nip ? (int) ($r['status_al'] ?? 0) : 0);

        return self::LABEL_CUTI[(string) $kode] ?? null;
    }

    /**
     * Pemanggil dilihat sebagai PyB bila ia PyB yang sudah memutus; selain itu sebagai AL.
     *
     * @param array<string, mixed> $r
     */
    private static function sebagaiPyb(array $r, string $nip): bool
    {
        return (string) ($r['nip_yang_menyetujui'] ?? '') === $nip && (int) ($r['status_pyb'] ?? 0) !== 0;
    }

    /**
     * CR-391: nama penyetuju dan alasan pada tahap yang sama dengan {@see self::labelCuti()}. `reason_note` umum hanya diisi
     * keputusan tolak, jadi dipakai sebagai cadangan (data impor tanpa alasan per tahap) hanya saat tahap itu menolak.
     *
     * @param array<string, mixed> $r
     *
     * @return array{approver: array{nama: string}|null, reason_note: string|null}
     */
    private static function keputusanCuti(array $r, string $nip): array
    {
        $pyb    = self::sebagaiPyb($r, $nip);
        $nama   = trim((string) ($r[$pyb ? 'nama_yang_menyetujui' : 'nama_atasan_langsung'] ?? ''));
        $alasan = trim((string) ($r[$pyb ? 'reason_note_pyb' : 'reason_note_al'] ?? ''));

        if ($alasan === '' && (int) ($r[$pyb ? 'status_pyb' : 'status_al'] ?? 0) === 2) {
            $alasan = trim((string) ($r['reason_note'] ?? ''));
        }

        return ['approver' => $nama === '' ? null : ['nama' => $nama], 'reason_note' => $alasan === '' ? null : $alasan];
    }

    /**
     * CR-296: saringan status (kode status sumber yang berlabel sama) + unit/satker (snapshot pmj).
     *
     * @param array<int|string, string>|null $label null = sumber tanpa label status
     */
    private function saringBaris(BaseBuilder $b, string $kolomStatus, ?array $label, string $kolomNip = 't.nip', bool $denganStatus = true): void
    {
        if ($denganStatus && isset($this->saring['status'])) {
            $kode = $label === null ? [] : array_map('strval', array_keys(array_filter($label, fn (string $l): bool => $l === $this->saring['status'])));
            $kode === [] ? $b->where('1 = 0', null, false) : $b->whereIn($kolomStatus, $kode);
        }

        if (isset($this->saring['unit']) || isset($this->saring['satker'])) {
            $kolom = isset($this->saring['unit']) ? 'id_unit' : 'id_satker';
            $nilai = $this->saring['unit'] ?? $this->saring['satker'];
            $b->whereIn($kolomNip, static fn (BaseBuilder $s): BaseBuilder => $s->select('nip')->from('pegawai_mutasi_jabatan')->where($kolom, $nilai));
        }
    }

    /**
     * @return array{0: callable(): BaseBuilder, 1: callable(int): list<array<string, mixed>>, 2: string, 3: string}|null
     */
    /**
     * @param array<string, RiwayatDefinisi|null> $detail
     */
    private function sumberRiwayat(AuthContext $auth, RiwayatDefinisi $d, string $kolomUa, int $tahun, int $bln, array $detail): ?array
    {
        $url = $d->alur() === AlurRiwayat::Usulan ? "/karpeg-karis?jenis={$d->jenis()}" : '/pegawai/{nip}?tab=' . $d->jenis();

        return $this->sumberTabel($auth, $d->jenis(), $d->label(), $d->tabel(), $d->primaryKey(), $d->kolomStatus(), $kolomUa, $tahun, $bln, $url, ['1' => 'Disetujui', '2' => 'Ditolak'], $detail);
    }

    /**
     * Kolom tabel; null = tabel tidak ada.
     *
     * @return list<string>|null
     */
    private function kolomTabel(string $tabel): ?array
    {
        if ($this->skema === null || (! array_key_exists($tabel, $this->skema) && ! in_array($tabel, $this->kandidat(), true))) {
            $this->muatSkema(array_values(array_unique([...$this->kandidat(), $tabel])));
        }

        return $this->skema[$tabel] ?? null;
    }

    /**
     * Tabel yang mungkin dibaca histori: semua riwayat registry + konket + biodata.
     *
     * @return list<string>
     */
    private function kandidat(): array
    {
        return [...array_map(static fn (RiwayatDefinisi $d): string => $d->tabel(), $this->registry->semua()), 'absen_ijin', 'pegawai_hist'];
    }

    /**
     * @param list<string> $tabel nama tanpa prefiks
     */
    private function muatSkema(array $tabel): void
    {
        $peta = [];

        foreach ($tabel as $t) {
            $peta[strtolower($this->db->prefixTable($t))] = $t;
        }

        $rows = $this->db->query(
            'SELECT TABLE_NAME AS tabel, COLUMN_NAME AS kolom FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME IN ? ORDER BY TABLE_NAME, ORDINAL_POSITION',
            [$this->db->getDatabase(), array_keys($peta)],
        )->getResultArray();

        $skema = $this->skema ?? [];

        foreach ($rows as $r) {
            $nama = $peta[strtolower((string) $r['tabel'])] ?? null;

            if ($nama !== null) {
                $skema[$nama][] = (string) $r['kolom'];
            }
        }

        $this->skema = $skema;
    }

    /**
     * @param array<int|string, string>           $label
     * @param array<string, RiwayatDefinisi|null> $detail jenis yang boleh dibuka Detail Approval (CR-241)
     *
     * @return array{0: callable(): BaseBuilder, 1: callable(int): list<array<string, mixed>>, 2: string, 3: string}|null
     */
    private function sumberTabel(AuthContext $auth, string $kunci, string $judul, string $tabel, string $pk, string $kolomStatus, string $kolomUa, int $tahun, int $bln, string $url, array $label, array $detail): ?array
    {
        $kolom = $this->kolomTabel($tabel);

        if ($kolom === null || ! in_array($kolomUa, $kolom, true) || ! in_array('notif_date', $kolom, true) || ! in_array('nip', $kolom, true)) {
            return null;
        }

        $bangun = function () use ($auth, $tabel, $kolomUa, $tahun, $bln, $kolom, $kolomStatus, $label): BaseBuilder {
            $b = $this->db->table("{$tabel} t")->where("t.{$kolomUa}", 1);
            $this->periode($b, 't.notif_date', $tahun, $bln);
            $this->saringBaris($b, "t.{$kolomStatus}", $label);
            in_array('status', $kolom, true) && $b->where('t.status !=', '10');

            if ((int) $auth->role() !== Role::SUPER_ADMIN) {
                $this->scope instanceof PegawaiScopeProsesInterface
                    ? $this->scope->terapkanKeQueryProses($b, $auth, 't.nip')
                    : $this->scope->terapkanKeQuery($b, $auth, 't.nip');
            }

            return $b;
        };

        $ekstra    = (in_array('approved_by', $kolom, true) ? ', t.approved_by AS _approved_by' : '') . (in_array('reason_note', $kolom, true) ? ', t.reason_note AS _alasan' : '');
        $bolehBuka = array_key_exists($kunci, $detail);

        $ambil = static function (int $batas) use ($bangun, $kunci, $judul, $pk, $kolomStatus, $url, $label, $ekstra, $bolehBuka): array {
            $rows = $bangun()->select("t.{$pk} AS id, t.nip, t.{$kolomStatus} AS status_baris, t.notif_date AS waktu, p.nama{$ekstra}")
                ->join('pegawai p', 'p.nip = t.nip', 'left')
                ->orderBy('t.notif_date', 'DESC')->orderBy("t.{$pk}", 'DESC')->limit($batas)->get()->getResultArray();

            return array_map(static fn (array $r): array => [
                'id'           => $kunci . ':' . (int) $r['id'],
                'sumber'       => $kunci,
                'judul'        => $judul,
                'keterangan'   => $judul,
                'status_label' => $label[(string) $r['status_baris']] ?? null,
                'nip'          => (string) $r['nip'],
                'nama'         => $r['nama'] === null ? null : (string) $r['nama'],
                'url_fe'       => str_replace('{nip}', rawurlencode((string) $r['nip']), $url),
                'waktu'        => (string) ($r['waktu'] ?? ''),
                // CR-241 K-6 (aditif).
                'jenis'         => $kunci,
                'id_baris'      => (int) $r['id'],
                'reason_note'   => trim((string) ($r['_alasan'] ?? '')) === '' ? null : trim((string) $r['_alasan']),
                'url_detail_fe' => $bolehBuka ? "/notifikasi/histori-approval/{$kunci}/" . (int) $r['id'] : null,
                '_approved_by'  => $r['_approved_by'] ?? null,
            ], $rows);
        };

        return [$bangun, $ambil, $kunci, $judul];
    }

    /**
     * @return array{0: callable(): BaseBuilder, 1: callable(int): list<array<string, mixed>>, 2: string, 3: string}
     */
    private function sumberLkh(string $nip, int $tahun, int $bln): array
    {
        $bangun = function () use ($nip, $tahun, $bln): BaseBuilder {
            $b = $this->db->table('riwayat_lckh t')->where('t.nip_atasan', $nip)
                ->where('t.status !=', 0)->where('t.status !=', 10)->where('t.show_history_atasan', 1);
            $this->periode($b, 't.updated_at', $tahun, $bln);
            $this->saringBaris($b, 't.status', self::LABEL_LKH);

            return $b;
        };

        $ambil = static fn (int $batas): array => array_map(static fn (array $r): array => [
            'id'           => 'lkh:' . (int) $r['id_riwayat_lckh'],
            'sumber'       => 'lkh',
            'judul'        => 'Laporan Kinerja Harian',
            'keterangan'   => 'Verifikasi LKH',
            'status_label' => self::LABEL_LKH[(string) $r['status']] ?? null,
            'nip'          => (string) $r['nip'],
            'nama'         => $r['nama'] === null ? null : (string) $r['nama'],
            'url_fe'       => '/lkh/verifikasi?tab=verifikasi',
            'waktu'        => (string) ($r['updated_at'] ?? ''),
            'jenis'        => 'lkh',
            'id_baris'     => (int) $r['id_riwayat_lckh'],
            // Sama dengan CR-384: `catatan` tidak dikosongkan saat disetujui, jadi hanya milik Ditolak/Revisi.
            'reason_note'  => in_array((int) $r['status'], [2, 3], true) && trim((string) $r['catatan']) !== '' ? trim((string) $r['catatan']) : null,
            '_approved_by' => $r['approved_by'],
        ] + self::TANPA_DETAIL, $bangun()->select('t.id_riwayat_lckh, t.nip, t.nama, t.status, t.updated_at, t.catatan, t.approved_by')->orderBy('t.updated_at', 'DESC')->orderBy('t.id_riwayat_lckh', 'DESC')->limit($batas)->get()->getResultArray());

        return [$bangun, $ambil, 'lkh', 'Laporan Kinerja Harian'];
    }

    /**
     * @return array{0: callable(): BaseBuilder, 1: callable(int): list<array<string, mixed>>, 2: string, 3: string}
     */
    private function sumberCuti(string $nip, int $tahun, int $bln): array
    {
        $bangun = function () use ($nip, $tahun, $bln): BaseBuilder {
            $b = $this->db->table('riwayat_cuti t')
                ->groupStart()
                ->groupStart()->where('t.nip_atasan_langsung', $nip)->where('t.status_al !=', 0)->groupEnd()
                ->orGroupStart()->where('t.nip_yang_menyetujui', $nip)->where('t.status_pyb !=', 0)->groupEnd()
                ->groupEnd();
            $this->periode($b, 't.updated_at', $tahun, $bln);
            $this->saringStatusCuti($b, $nip);
            $this->saringBaris($b, 't.status', self::LABEL_CUTI, 't.nip', false);

            return $b;
        };

        $ambil = static fn (int $batas): array => array_map(static fn (array $r): array => [
            'id'           => 'cuti:' . (int) $r['id_riwayat_cuti'],
            'sumber'       => 'cuti',
            'judul'        => 'Cuti',
            'keterangan'   => 'Persetujuan cuti',
            'status_label' => self::labelCuti($r, $nip),
            'nip'          => (string) $r['nip'],
            'nama'         => $r['nama'] === null ? null : (string) $r['nama'],
            'url_fe'       => '/layanan/cuti/' . (int) $r['id_riwayat_cuti'],
            'waktu'        => (string) ($r['updated_at'] ?? ''),
            'jenis'        => 'cuti',
            'id_baris'     => (int) $r['id_riwayat_cuti'],
        ] + self::keputusanCuti($r, $nip) + self::TANPA_DETAIL, $bangun()->select('t.id_riwayat_cuti, t.nip, t.nama, t.updated_at, t.nip_atasan_langsung, t.nip_yang_menyetujui, t.status_al, t.status_pyb, t.nama_atasan_langsung, t.nama_yang_menyetujui, t.reason_note_al, t.reason_note_pyb, t.reason_note')->orderBy('t.updated_at', 'DESC')->orderBy('t.id_riwayat_cuti', 'DESC')->limit($batas)->get()->getResultArray());

        return [$bangun, $ambil, 'cuti', 'Cuti'];
    }
}
