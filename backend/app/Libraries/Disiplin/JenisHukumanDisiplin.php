<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ApiException;
use App\Exceptions\ValidationException;
use App\Libraries\ListQuery;
use App\Models\Disiplin\DisJenisHukumanModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Jenis hukuman modul Disiplin (FD-16, FD-17, K-5 = A, K-28, MAKE-503; `pengaturan/jenis-hukuman`).
 *
 * - Dikelola Super Admin: tambah, ubah, aktif/nonaktif (status 1/2; tanpa hapus). Unik (`untuk`, `nama`) → 422 `jenis_duplikat`.
 * - **Kunci K-5 = A**: jenis yang sudah dipakai kasus (`dis_keputusan.id_jenis_hukuman`, `dis_upaya_administratif.
 *   id_jenis_hukuman_semula`, `dis_koreksi.id_jenis_hukuman_pengganti`) tidak boleh diubah pada kolom `KOLOM_TERKUNCI`; perubahan
 *   pada kolom itu → 422 `jenis_terkunci` dengan `errors.<kolom>` (AC-D02.5). Kolom lain (dasar, keterangan keuangan, urutan, tautan
 *   `jenis_hukdis`, status) tetap boleh. Mengubah atribut = nonaktifkan lalu tambah jenis baru; kasus lama aman karena snapshot FD-17.
 * - `id_jenis_hukdis` = tautan ke master `jenis_hukdis` (K-28), boleh kosong.
 * - Perubahan lewat model beraudit (AC-D02.9).
 */
final class JenisHukumanDisiplin extends LayananDisiplin
{
    public const UNTUK = ['PNS', 'PPPK', 'KE'];

    public const TINGKAT = ['ringan', 'sedang', 'berat', 'sanksi_moral'];

    public const KELOMPOK = ['berlaku', 'ditunda'];

    public const UPAYA = ['keberatan', 'banding', 'tidak_ada', 'belum_ditetapkan'];

    /** Kolom yang terkunci bila jenis sudah dipakai kasus (FD-16 + K-5 = A). */
    public const KOLOM_TERKUNCI = [
        'untuk', 'tingkat', 'kelompok', 'nama', 'masa_bulan', 'persen_tunkin', 'upaya', 'blokir_kgb_pangkat', 'blokir_promosi',
        'berdampak_keuangan', 'pemberhentian',
    ];

    public const PESAN_TERKUNCI = 'Jenis hukuman ini sudah dipakai kasus; kolom ini tidak dapat diubah. Nonaktifkan lalu tambah jenis baru.';

    public const PESAN_DUPLIKAT = 'Jenis hukuman dengan nama ini sudah ada untuk kelompok pegawai tersebut.';

    /** Rujukan kasus ke jenis hukuman: tabel => kolom. */
    private const RUJUKAN = [
        'dis_keputusan'           => 'id_jenis_hukuman',
        'dis_upaya_administratif' => 'id_jenis_hukuman_semula',
        'dis_koreksi'             => 'id_jenis_hukuman_pengganti',
    ];

    /**
     * @param array<string, mixed> $query `untuk`, `status` (1/2), `q`, `page`, `per_page`
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function daftar(array $query): array
    {
        $p       = $this->listQuery($query, ['untuk', 'status', 'q']);
        $status  = self::filterStatus($p);
        $untuk   = $p->string('untuk');
        $q       = $p->string('q');
        $page    = $p->page();
        $perPage = $this->perHalaman($p);

        if ($untuk !== '' && ! in_array($untuk, self::UNTUK, true)) {
            throw ValidationException::forField('untuk', 'Kelompok pegawai tidak valid.');
        }

        $saring = function (BaseBuilder $b) use ($status, $untuk, $q): BaseBuilder {
            $b->where('status !=', self::STATUS_DIHAPUS);

            if ($status !== null) {
                $b->where('status', $status);
            }

            if ($untuk !== '') {
                $b->where('untuk', $untuk);
            }

            if ($q !== '') {
                $b->like('nama', ListQuery::likeLiteral($this->db, $q), 'both', null, true);
            }

            return $b;
        };

        $total = (int) $saring($this->db->table('dis_jenis_hukuman'))->countAllResults();
        $rows  = $saring($this->db->table('dis_jenis_hukuman'))
            ->orderBy("FIELD(untuk, 'PNS', 'PPPK', 'KE')", '', false)->orderBy('order', 'ASC')->orderBy('id_jenis_hukuman', 'ASC')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return ['items' => $this->susun($rows), 'total' => $total, 'page' => $page, 'per_page' => $perPage];
    }

    /**
     * Jenis aktif (untuk `referensi`), urut `untuk` lalu `order`.
     *
     * @return list<array<string, mixed>>
     */
    public function aktif(): array
    {
        $rows = $this->db->table('dis_jenis_hukuman')->where('status', self::STATUS_AKTIF)
            ->orderBy("FIELD(untuk, 'PNS', 'PPPK', 'KE')", '', false)->orderBy('order', 'ASC')->orderBy('id_jenis_hukuman', 'ASC')
            ->get()->getResultArray();

        return array_map(static fn (array $r): array => self::bentuk($r, false), $rows);
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function buat(array $in): array
    {
        $data = $this->validasi($in, null);
        $now  = self::sekarang();
        $id   = (int) $this->dalamTransaksi(
            fn (): int => (int) (new DisJenisHukumanModel($this->db))->insert($data + ['created_at' => $now, 'updated_at' => $now], true),
            self::galatDuplikat(...),
        );

        return $this->detail($id);
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function ubah(int $id, array $in): array
    {
        $lama = $this->ambil($id);
        $data = $this->validasi($in, $lama);

        $this->dalamTransaksi(function () use ($id, $data): void {
            // Kunci dibaca ulang di bawah kunci baris agar tidak dilangkahi keputusan yang baru memakai jenis ini.
            $this->kunci('dis_jenis_hukuman', 'id_jenis_hukuman', [$id]);
            $lama = $this->ambil($id);

            if ($this->dipakai($id)) {
                $this->wajibTidakMengubahKunci($lama, $data);
            }

            $berubah = [];

            foreach ($data as $k => $v) {
                if (! self::sama($lama[$k] ?? null, $v)) {
                    $berubah[$k] = $v;
                }
            }

            if ($berubah !== []) {
                (new DisJenisHukumanModel($this->db))->update($id, $berubah + ['updated_at' => self::sekarang()]);
            }
        }, self::galatDuplikat(...));

        return $this->detail($id);
    }

    /**
     * `PATCH pengaturan/jenis-hukuman/{id}/status` `{status: 1|2}`; status sama → tanpa tulis/audit.
     *
     * @return array<string, mixed>
     */
    public function setStatus(int $id, mixed $status): array
    {
        $lama = $this->ambil($id);
        $baru = self::statusDari($status) ?? throw self::galatStatus();

        if ($baru !== (int) $lama['status']) {
            (new DisJenisHukumanModel($this->db))->update($id, ['status' => $baru, 'updated_at' => self::sekarang()]);
        }

        return $this->detail($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id): array
    {
        return $this->susun([$this->ambil($id)])[0];
    }

    public function dipakai(int $id): bool
    {
        foreach (self::RUJUKAN as $tabel => $kolom) {
            if ($this->db->table($tabel)->where($kolom, $id)->countAllResults() > 0) {
                return true;
            }
        }

        return false;
    }

    // ------------------------------------------------------------------------------------------------------------

    /**
     * @param array<string, mixed> $lama
     * @param array<string, mixed> $baru
     */
    private function wajibTidakMengubahKunci(array $lama, array $baru): void
    {
        $errors = [];

        foreach (self::KOLOM_TERKUNCI as $k) {
            if (array_key_exists($k, $baru) && ! self::sama($lama[$k] ?? null, $baru[$k])) {
                $errors[$k] = self::PESAN_TERKUNCI;
            }
        }

        if ($errors !== []) {
            throw self::galatKode('jenis_terkunci', self::PESAN_TERKUNCI, null, $errors);
        }
    }

    /**
     * @param array<string, mixed>      $in
     * @param array<string, mixed>|null $lama
     *
     * @return array<string, mixed>
     */
    private function validasi(array $in, ?array $lama): array
    {
        $errors   = [];
        $untuk    = self::teksDari($in, 'untuk', $errors);
        $tingkat  = self::teksDari($in, 'tingkat', $errors);
        $kelompok = self::teksDari($in, 'kelompok', $errors);
        $nama     = self::teksDari($in, 'nama', $errors);
        $dasar    = self::teksDari($in, 'dasar', $errors);
        $upaya    = self::teksDari($in, 'upaya', $errors);
        $ketKeu   = self::teksDari($in, 'keterangan_keuangan', $errors);
        $maks     = $this->config->maksTeksHukuman;

        if (! isset($errors['untuk']) && ! in_array($untuk, self::UNTUK, true)) {
            $errors['untuk'] = 'Kelompok pegawai tidak valid.';
        }

        if (! isset($errors['tingkat']) && ! in_array($tingkat, self::TINGKAT, true)) {
            $errors['tingkat'] = 'Tingkat hukuman tidak valid.';
        }

        if (! isset($errors['kelompok']) && $kelompok !== '' && ! in_array($kelompok, self::KELOMPOK, true)) {
            $errors['kelompok'] = 'Kelompok hukuman tidak valid.';
        }

        foreach (['nama' => [$nama, 'Nama'], 'dasar' => [$dasar, 'Dasar hukum']] as $field => [$nilai, $label]) {
            if (isset($errors[$field])) {
                continue;
            }

            if ($nilai === '') {
                $errors[$field] = "{$label} wajib diisi.";
            } elseif (mb_strlen($nilai) > $maks) {
                $errors[$field] = "{$label} maksimal {$maks} karakter.";
            }
        }

        if (! isset($errors['upaya']) && ! in_array($upaya, self::UPAYA, true)) {
            $errors['upaya'] = 'Upaya administratif tidak valid.';
        }

        if (! isset($errors['keterangan_keuangan']) && mb_strlen($ketKeu) > $maks) {
            $errors['keterangan_keuangan'] = "Keterangan keuangan maksimal {$maks} karakter.";
        }

        $masa   = self::bulatDari($in, 'masa_bulan', 0, 255, $lama === null ? 0 : (int) $lama['masa_bulan'], 'Masa hukuman harus 0–255 bulan.', $errors);
        $persen = array_key_exists('persen_tunkin', $in) && $in['persen_tunkin'] !== null && $in['persen_tunkin'] !== ''
            ? self::bulatDari($in, 'persen_tunkin', 1, 100, null, 'Persentase tunjangan kinerja harus 1–100.', $errors)
            : null;
        $urutan = self::bulatDari($in, 'order', 1, 32767, $lama === null ? 1 : (int) $lama['order'], 'Urutan harus 1–32767.', $errors);
        $status = array_key_exists('status', $in) ? self::statusDari($in['status']) : ($lama === null ? self::STATUS_AKTIF : (int) $lama['status']);

        if ($status === null) {
            $errors['status'] = self::PESAN_STATUS;
        }

        $tanda = [];

        foreach (['blokir_kgb_pangkat', 'blokir_promosi', 'berdampak_keuangan', 'pemberhentian'] as $f) {
            $tanda[$f] = self::tandaDari($in, $f, $lama === null ? 0 : (int) $lama[$f], $errors);
        }

        $hukdis = $this->hukdisDari($in, $lama, $errors);
        self::lemparBilaGalat($errors);

        $dup = $this->db->table('dis_jenis_hukuman')->where('untuk', $untuk)->where('nama', $nama);

        if ($lama !== null) {
            $dup->where('id_jenis_hukuman !=', (int) $lama['id_jenis_hukuman']);
        }

        if ($dup->countAllResults() > 0) {
            throw self::galatKode('jenis_duplikat', self::PESAN_DUPLIKAT, 'nama');
        }

        return [
            'id_jenis_hukdis'     => $hukdis,
            'untuk'               => $untuk,
            'tingkat'             => $tingkat,
            'kelompok'            => $kelompok === '' ? null : $kelompok,
            'nama'                => $nama,
            'dasar'               => $dasar,
            'masa_bulan'          => (int) $masa,
            'persen_tunkin'       => $persen,
            'upaya'               => $upaya,
            'blokir_kgb_pangkat'  => (int) $tanda['blokir_kgb_pangkat'],
            'blokir_promosi'      => (int) $tanda['blokir_promosi'],
            'berdampak_keuangan'  => (int) $tanda['berdampak_keuangan'],
            'keterangan_keuangan' => $ketKeu === '' ? null : $ketKeu,
            'pemberhentian'       => (int) $tanda['pemberhentian'],
            'order'               => (int) $urutan,
            'status'              => (int) $status,
        ];
    }

    /** Nilai kolom sama (null hanya sama dengan null; selain itu dibandingkan sebagai teks). */
    private static function sama(mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return (string) $a === (string) $b;
    }

    /**
     * `id_jenis_hukdis`: kosong → null; selain itu wajib ada di master `jenis_hukdis`. Tidak dikirim saat ubah → nilai lama.
     *
     * @param array<string, mixed>      $in
     * @param array<string, mixed>|null $lama
     * @param array<string, string>     $errors
     */
    private function hukdisDari(array $in, ?array $lama, array &$errors): ?int
    {
        if (! array_key_exists('id_jenis_hukdis', $in)) {
            return $lama === null || $lama['id_jenis_hukdis'] === null ? null : (int) $lama['id_jenis_hukdis'];
        }

        $v = $in['id_jenis_hukdis'];

        if ($v === null || $v === '') {
            return null;
        }

        $s = is_int($v) ? (string) $v : (is_string($v) ? trim($v) : '');

        if (preg_match('/^[1-9][0-9]{0,9}\z/', $s) !== 1 || $this->db->table('jenis_hukdis')->where('id_jenis_hukdis', (int) $s)->countAllResults() === 0) {
            $errors['id_jenis_hukdis'] = 'Jenis hukdis tidak tersedia.';

            return null;
        }

        return (int) $s;
    }

    private static function galatDuplikat(DatabaseException $e): ?ApiException
    {
        return self::duplikatKunci($e, 'uk_dis_jenis_hukuman_untuk_nama') ? self::galatKode('jenis_duplikat', self::PESAN_DUPLIKAT, 'nama') : null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function susun(array $rows): array
    {
        return array_map(fn (array $r): array => self::bentuk($r, $this->dipakai((int) $r['id_jenis_hukuman'])), $rows);
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    private static function bentuk(array $r, bool $dipakai): array
    {
        return [
            'id'                  => (int) $r['id_jenis_hukuman'],
            'id_jenis_hukdis'     => $r['id_jenis_hukdis'] === null ? null : (int) $r['id_jenis_hukdis'],
            'untuk'               => (string) $r['untuk'],
            'tingkat'             => (string) $r['tingkat'],
            'kelompok'            => $r['kelompok'] === null ? null : (string) $r['kelompok'],
            'nama'                => (string) $r['nama'],
            'dasar'               => (string) $r['dasar'],
            'masa_bulan'          => (int) $r['masa_bulan'],
            'persen_tunkin'       => $r['persen_tunkin'] === null ? null : (int) $r['persen_tunkin'],
            'upaya'               => (string) $r['upaya'],
            'blokir_kgb_pangkat'  => (int) $r['blokir_kgb_pangkat'] === 1,
            'blokir_promosi'      => (int) $r['blokir_promosi'] === 1,
            'berdampak_keuangan'  => (int) $r['berdampak_keuangan'] === 1,
            'keterangan_keuangan' => $r['keterangan_keuangan'] === null ? null : (string) $r['keterangan_keuangan'],
            'pemberhentian'       => (int) $r['pemberhentian'] === 1,
            'order'               => (int) $r['order'],
            'status'              => (int) $r['status'],
            'terkunci'            => $dipakai,
            'kolom_terkunci'      => $dipakai ? self::KOLOM_TERKUNCI : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function ambil(int $id): array
    {
        $r = $this->db->table('dis_jenis_hukuman')->where('id_jenis_hukuman', $id)->where('status !=', self::STATUS_DIHAPUS)->get()->getRowArray();

        if (! is_array($r)) {
            throw self::tidakDitemukan();
        }

        return $r;
    }
}
