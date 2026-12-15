<?php

declare(strict_types=1);

namespace App\Libraries\Notifikasi\Pusat;

use App\Constants\Role;
use App\Exceptions\ApiException;
use App\Interfaces\Kepegawaian\PegawaiScopeInterface;
use App\Interfaces\Kepegawaian\PegawaiScopeProsesInterface;
use App\Interfaces\Kepegawaian\RiwayatRegistryInterface;
use App\Interfaces\Notifikasi\SumberNotifikasiInterface;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Riwayat\AksiRiwayat;
use App\Libraries\Kepegawaian\Riwayat\AlurRiwayat;
use App\Libraries\Kepegawaian\Riwayat\RiwayatDefinisi;
use App\Libraries\Layanan\Ib\IbService;
use App\Libraries\Layanan\Pmk\PmkPengajuanService;
use App\Libraries\Layanan\Tb\TbService;
use Closure;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;

/**
 * S3 — antrean "Butuh Approval" per role (legacy `need_approval` + penghitung `tna`, `L_notification.php:1144-2457`).
 *
 * - Role 1: riwayat self-service status 0/3 (`status NOT IN (1,2,10)` `LN:1234-1252`), usulan Karpeg/Karis, pengajuan
 *   biodata (`flag_update` 1), Konket `W` induk (`id_parent IS NULL`), berita (adapter).
 * - Role 3: riwayat status 0, biodata, Konket — dalam lingkup jalur proses PegawaiScope (`LN:1260-1398`).
 * - Role 2: LKH atasan, cuti AL/PyB, TB/IB/PMK PIC (`LN:1144-1210`) — dihitung lewat service antrean modulnya
 *   (satu sumber kondisi dengan halaman modul, B-F8-1); bukan petugas/atasan → 0.
 *
 * Grup tanpa halaman antrean di v2 (riwayat lintas pegawai) mengembalikan daftar item; grup lain hanya jumlah + tautan.
 *
 * CR-240 (P-5, putusan Horii 09-12-2026): role 1/3 — biodata, riwayat, usulan Karpeg/Karis, dan riwayat alur Admin K-2
 * menjadi SATU grup `antrean` ("Butuh Approval") yang jumlahnya diturunkan dari hitungan UNION {@see AntreanApproval}
 * (sumber yang sama dengan daftar terpadu dan `jumlah_per_jenis`); Konket dan Berita tetap kartu (b-N5).
 * `aksesApproval()` = penanda menu Butuh/Histori Approval (K-5, legacy `MY_Controller:46-62`).
 */
final class ButuhApproval
{
    public const ROLE = [Role::SUPER_ADMIN, Role::PEGAWAI, Role::ADMIN_SATKER];

    /**
     * Batas gabungan item riwayat (paginasi gabungan lintas tabel, B-F8-5) [V2].
     */
    public const BATAS_GABUNGAN = 500;

    public const URL_ANTREAN = '/notifikasi/butuh-approval';

    private readonly AntreanApproval $antrean;

    /**
     * @param array<string, Closure(AuthContext): int> $penghitungLayanan kode => penghitung (default service modul)
     */
    public function __construct(
        private readonly BaseConnection $db,
        private readonly RiwayatRegistryInterface $registry,
        private readonly PegawaiScopeInterface $scope,
        private readonly SumberNotifikasiInterface $berita,
        private ?array $penghitungLayanan = null,
        ?AntreanApproval $antrean = null,
    ) {
        $this->antrean = $antrean ?? new AntreanApproval($db, $registry, $scope);
    }

    public function antrean(): AntreanApproval
    {
        return $this->antrean;
    }

    /**
     * K-5 (legacy `MY_Controller:46-62`): menu Butuh/Histori Approval. Role 1/3 selalu; role 2 bila atasan LKH (ada
     * `riwayat_lckh.nip_atasan` = NIP sendiri, status apa pun) ATAU petugas layanan aktif (`petugas_layanan` status 1
     * dengan `jenis_layanan` status 1). Cuti tidak ikut. Role lain (termasuk 7, legacy tidak pernah menampilkan) tidak.
     */
    public function aksesApproval(AuthContext $auth): bool
    {
        $role = (int) $auth->role();

        if (in_array($role, [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)) {
            return true;
        }

        $nip = (string) ($auth->nip() ?? '');

        if ($role !== Role::PEGAWAI || $nip === '') {
            return false;
        }

        if ($this->db->table('riwayat_lckh')->select('1', false)->where('nip_atasan', $nip)->limit(1)->get()->getRowArray() !== null) {
            return true;
        }

        return $this->db->table('petugas_layanan pl')->select('1', false)
            ->join('jenis_layanan jl', 'jl.id_jenis_layanan = pl.id_jenis_layanan')
            ->where('pl.nip', $nip)->where('pl.status', 1)->where('jl.status', 1)
            ->limit(1)->get()->getRowArray() !== null;
    }

    /**
     * @return list<array{kode: string, label: string, jumlah: int, url_fe: ?string}>
     */
    public function grup(AuthContext $auth): array
    {
        return $this->susunGrup($auth, true);
    }

    /**
     * CR-240 R2 (putusan Horii 09-12-2026): role 2 tanpa `aksesApproval()` (mis. atasan yang hanya menyetujui cuti) tidak
     * punya antrean sama sekali — grup kosong, total 0 — agar badge sama dengan halaman yang tertutup baginya (K-5).
     * Legacy hanya menghitung `tna` untuk petugas (`MY_Controller:127-165`). `$akses` = hasil `aksesApproval()` yang
     * sudah dihitung pemanggil (hemat query); null = hitung di sini.
     *
     * @return list<array{kode: string, label: string, jumlah: int, url_fe: ?string}>
     */
    private function susunGrup(AuthContext $auth, bool $denganUrl, ?bool $akses = null): array
    {
        $role = (int) $auth->role();

        if (! in_array($role, self::ROLE, true)) {
            return [];
        }

        if ($role === Role::PEGAWAI && ! ($akses ?? $this->aksesApproval($auth))) {
            return [];
        }

        $grup = [];

        if (in_array($role, [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)) {
            // CR-240 §3.3: satu hitungan UNION = badge = total daftar terpadu tanpa filter.
            $grup[] = ['kode' => 'antrean', 'label' => 'Butuh Approval', 'jumlah' => array_sum($this->antrean->hitung($auth)), 'url_fe' => self::URL_ANTREAN];
            $grup[] = ['kode' => 'konket', 'label' => 'Usulan Konket', 'jumlah' => $this->builderKonket($auth)->countAllResults(), 'url_fe' => '/konket'];

            if ($role === Role::SUPER_ADMIN && $this->berita->tersedia()) {
                // CR-159 (C-03): `url_fe` grup berita hanya dibutuhkan bila grupnya tampil (jumlah > 0) dan dimintai rincian;
                // lonceng (`total()`) cukup angkanya, jadi tidak lagi menjalankan daftarMenunggu (COUNT + SELECT) per poll.
                $jumlah = $this->berita->jumlahMenunggu($auth);
                $grup[] = ['kode' => $this->berita->kode(), 'label' => 'Berita', 'jumlah' => $jumlah, 'url_fe' => $denganUrl && $jumlah > 0 ? $this->berita->daftarMenunggu($auth, 1, 1)['url_fe'] : null];
            }
        } else {
            $grup[] = $this->grupLayanan($auth, 'lkh', 'Verifikasi LKH', '/lkh/verifikasi?tab=verifikasi');
            $grup[] = $this->grupLayanan($auth, 'cuti', 'Persetujuan Cuti', '/layanan/cuti?tab=monitoring&tindakan=1');
            $grup[] = $this->grupLayanan($auth, 'tb', 'Tugas Belajar', '/layanan/tb');
            $grup[] = $this->grupLayanan($auth, 'ib', 'Izin Belajar', '/layanan/ib');
            $grup[] = $this->grupLayanan($auth, 'pmk', 'PMK', '/layanan/pmk?tab=pic');
        }

        return array_values(array_filter($grup, static fn (array $g): bool => $g['jumlah'] > 0));
    }

    /**
     * @param bool|null $akses hasil `aksesApproval()` bila pemanggil sudah menghitungnya
     */
    public function total(AuthContext $auth, ?bool $akses = null): int
    {
        return array_sum(array_column($this->susunGrup($auth, false, $akses), 'jumlah'));
    }

    /**
     * Item riwayat menunggu proses (role 1/3), terbaru dulu.
     *
     * @deprecated CR-240: digantikan {@see AntreanApproval::daftar()} (`GET notifikasi/butuh-approval/antrean`); tetap ada
     *             selama transisi sampai FE CR-240 di main, lalu dibuang.
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function daftarRiwayat(AuthContext $auth, int $page, int $perPage): array
    {
        $role = (int) $auth->role();

        if (! in_array($role, [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)) {
            return ['items' => [], 'total' => 0, 'page' => $page, 'per_page' => $perPage];
        }

        $batas = min(self::BATAS_GABUNGAN, $page * $perPage);
        $items = [];
        $total = 0;

        foreach ($this->definisiRiwayat($role) as $d) {
            $total += $this->builderRiwayat($auth, $d)->countAllResults();
            $t    = 'r';
            $rows = $this->builderRiwayat($auth, $d)
                ->select("{$t}.{$d->primaryKey()} AS id, {$t}.nip, {$t}.{$d->kolomStatus()} AS status_baris, {$t}.updated_at, p.nama")
                ->join('pegawai p', "p.nip = {$t}.nip", 'left')
                ->orderBy("{$t}.updated_at", 'DESC')->orderBy("{$t}.{$d->primaryKey()}", 'DESC')->limit($batas)->get()->getResultArray();

            foreach ($rows as $r) {
                $items[] = [
                    'id'           => $d->jenis() . ':' . (int) $r['id'],
                    'sumber'       => $d->jenis(),
                    'judul'        => $d->label(),
                    'keterangan'   => (int) $r['status_baris'] === 3 ? 'Diproses, menunggu keputusan' : 'Menunggu proses',
                    'status_label' => (int) $r['status_baris'] === 3 ? 'Diproses' : 'Menunggu',
                    'nip'          => (string) $r['nip'],
                    'nama'         => $r['nama'] === null ? null : (string) $r['nama'],
                    'url_fe'       => '/pegawai/' . rawurlencode((string) $r['nip']) . '?tab=' . $d->jenis(),
                    'waktu'        => (string) ($r['updated_at'] ?? ''),
                ];
            }
        }

        usort($items, static fn (array $a, array $b): int => [$b['waktu'], $b['id']] <=> [$a['waktu'], $a['id']]);

        return [
            'items'    => array_slice($items, ($page - 1) * $perPage, $perPage),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Riwayat self-service yang boleh diproses role pemanggil.
     *
     * @return list<RiwayatDefinisi>
     */
    private function definisiRiwayat(int $role): array
    {
        return array_values(array_filter($this->registry->semua(), static fn (RiwayatDefinisi $d): bool => $d->alur() === AlurRiwayat::SelfService && $d->boleh(AksiRiwayat::Proses, $role)));
    }

    private function builderRiwayat(AuthContext $auth, RiwayatDefinisi $d): BaseBuilder
    {
        $b      = $this->db->table($d->tabel() . ' r');
        $status = 'r.' . $d->kolomStatus();
        (int) $auth->role() === Role::SUPER_ADMIN ? $b->whereIn($status, [0, 3]) : $b->where($status, 0);
        $this->lingkup($b, $auth, 'r.nip');

        return $b;
    }

    private function builderKonket(AuthContext $auth): BaseBuilder
    {
        $b = $this->db->table('absen_ijin a')->where('a.status', 'W')->where('a.id_parent', null);
        $this->lingkup($b, $auth, 'a.nip');

        return $b;
    }

    private function lingkup(BaseBuilder $b, AuthContext $auth, string $kolomNip): void
    {
        if ((int) $auth->role() === Role::SUPER_ADMIN) {
            return;
        }

        $this->scope instanceof PegawaiScopeProsesInterface
            ? $this->scope->terapkanKeQueryProses($b, $auth, $kolomNip)
            : $this->scope->terapkanKeQuery($b, $auth, $kolomNip);
    }

    /**
     * @return array{kode: string, label: string, jumlah: int, url_fe: ?string}
     */
    private function grupLayanan(AuthContext $auth, string $kode, string $label, string $url): array
    {
        $hitung = $this->penghitung()[$kode] ?? null;

        try {
            $n = $hitung === null ? 0 : $hitung($auth);
        } catch (ApiException) {
            // Bukan petugas/atasan modul itu (403/422 dari service modul) = tidak punya antrean.
            $n = 0;
        }

        return ['kode' => $kode, 'label' => $label, 'jumlah' => $n, 'url_fe' => $url];
    }

    /**
     * Penghitung bawaan memakai service antrean modul masing-masing (kondisi tunggal dengan halaman modul).
     *
     * @return array<string, Closure(AuthContext): int>
     */
    private function penghitung(): array
    {
        return $this->penghitungLayanan ??= [
            'lkh'  => static fn (AuthContext $a): int => (int) (service('lkhService')->verifikasi($a, ['status' => '0', 'per_page' => 1])['meta']['total'] ?? 0),
            'cuti' => static fn (AuthContext $a): int => (int) (service('cutiService')->daftar($a, ['mode' => 'persetujuan', 'per_page' => 1])['total'] ?? 0),
            'tb'   => static fn (AuthContext $a): int => (int) ((new TbService())->daftar($a, ['mode' => 'pic', 'per_page' => 1])['total']),
            'ib'   => static fn (AuthContext $a): int => (int) ((new IbService())->daftar($a, ['mode' => 'pic', 'per_page' => 1])['total']),
            'pmk'  => static fn (AuthContext $a): int => (int) ((new PmkPengajuanService())->daftar($a, ['mode' => 'pic', 'per_page' => 1])['total']),
        ];
    }
}
