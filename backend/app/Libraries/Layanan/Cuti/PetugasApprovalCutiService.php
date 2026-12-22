<?php

declare(strict_types=1);

namespace App\Libraries\Layanan\Cuti;

use App\Constants\Role;
use App\Exceptions\ForbiddenException;
use App\Exceptions\NotFoundException;
use App\Exceptions\ValidationException;
use App\Libraries\Auth\AuthContext;
use App\Libraries\Kepegawaian\Struktur\StrukturService;
use App\Libraries\ListQuery;
use App\Models\Layanan\PaLayananModel;
use CodeIgniter\Database\BaseConnection;

/**
 * Petugas approval cuti (`pa_layanan`, PRD Fase 4 §6.4.8, legacy `C/Cuti.php:1009-1171`, `L:3958-4516`). Role route 1 dan 3:
 * role 1 semua baris; role 3 hanya `id_unit_pemohon` = unit pemanggil (daftar, ubah, hapus) dan wajib mengisi unit itu
 * saat tambah (422 `errors.id_unit_pemohon`; pembatasan dropdown legacy, bukan penjaga keamanan D19). Whitelist kolom
 * (bukan mass-assignment). Ubah hanya baris status 1 (status dipaksa 1). Hapus fisik + audit.
 */
class PetugasApprovalCutiService
{
    public const ID_JENIS_PA_CUTI = 1;

    private const GOL_GJ = [2, 3];

    /** Pilihan Gol. Ruang Pemohon PNS, sama dengan legacy (`L_cuti.php:3953` `listGR_pemohon`): I/II tanpa ruang. */
    private const GOL_RUANG_PNS = ['I', 'II', 'III/a', 'III/b', 'III/c', 'III/d', 'IV/a', 'IV/b', 'IV/c', 'IV/d', 'IV/e'];

    public function __construct(private readonly BaseConnection $db)
    {
    }

    /**
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    public function daftar(AuthContext $auth, array $query): array
    {
        $this->wajibRole($auth);

        $q      = ListQuery::from($query, ['page', 'per_page', 'search']);
        $bangun = fn (): \CodeIgniter\Database\BaseBuilder => $this->db->table('pa_layanan pa')
            ->select('pa.*, jp.jenis_pa, jpg.jenis_pegawai, u.unit AS unit_pemohon, gj.group_jabatan AS group_jabatan_pemohon, sgj.sub_group_jabatan AS sub_group_jabatan_pemohon, '
                . 'up.unit AS unit_petugas, sp.satker AS satker_petugas, gjp.group_jabatan AS group_jabatan_petugas, sgjp.sub_group_jabatan AS sub_group_jabatan_petugas, '
                . 'jb.jabatan AS jabatan_struktural, jk.jabatan AS jabatan_koordinasi')
            ->join('jenis_pa jp', 'jp.id_jenis_pa = pa.id_jenis_pa', 'left')
            ->join('jenis_pegawai jpg', 'jpg.id_jenis_pegawai = pa.id_jenis_pegawai', 'left')
            ->join('unit u', 'u.id_unit = pa.id_unit_pemohon', 'left')
            ->join('group_jabatan gj', 'gj.id_group_jabatan = pa.id_group_jabatan_pemohon', 'left')
            ->join('sub_group_jabatan sgj', 'sgj.id_sub_group_jabatan = pa.id_sub_group_jabatan_pemohon', 'left')
            ->join('unit up', 'up.id_unit = pa.id_unit_petugas', 'left')
            ->join('satker sp', 'sp.id_satker = pa.id_satker_petugas', 'left')
            ->join('group_jabatan gjp', 'gjp.id_group_jabatan = pa.id_group_jabatan_petugas', 'left')
            ->join('sub_group_jabatan sgjp', 'sgjp.id_sub_group_jabatan = pa.id_sub_group_jabatan_petugas', 'left')
            ->join('jabatan jb', 'jb.id_jabatan = pa.id_jabatan', 'left')
            ->join('jabatan_koordinasi jk', 'jk.id_jabatan_koordinasi = pa.id_jabatan_koord', 'left')
            ->where('pa.status', 1);

        $unit   = $this->unitPemanggil($auth);
        $search = $q->string('search');
        // Filter yang sama untuk hitung dan daftar: lingkup role 3 + pencarian (CR-253 K-5), sehingga `total` ikut tersaring.
        $saring = function (\CodeIgniter\Database\BaseBuilder $b) use ($auth, $unit, $search): \CodeIgniter\Database\BaseBuilder {
            if ((int) $auth->role() === Role::ADMIN_SATKER) {
                $unit === null ? $b->where('1 = 0', null, false) : $b->where('pa.id_unit_pemohon', $unit);
            }

            if ($search !== '') {
                $this->terapkanCari($b, $search);
            }

            return $b;
        };

        $total   = $saring($bangun())->countAllResults();
        $page    = $q->page();
        $perPage = $q->perPage(25, 100);
        $b       = $saring($bangun());

        $baris = $b->orderBy('pa.id_pa_layanan', 'DESC')->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return [
            'items'    => $this->denganPetugas($baris),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $perPage,
        ];
    }

    /**
     * Opsi form petugas approval cuti yang TIDAK tersedia di master options: jabatan koordinasi/sub koordinasi (`koord_<id>`),
     * jenis pemohon yang sah (PNS/PPPK), group jabatan yang memakai golongan/ruang, jenis layanan tetap, dan unit terkunci
     * untuk Admin Satker. Daftar lain memakai `GET master/{entitas}/options`: `unit`, `satker`, `group-jabatan`,
     * `sub-group-jabatan` (parent group), `jabatan` (`struk_<id>`); pegawai lain (`other_<nip>`) lewat
     * `GET pegawai?search=`.
     *
     * @return array<string, mixed>
     */
    public function opsi(AuthContext $auth): array
    {
        $this->wajibRole($auth);

        $jenisPegawai = $this->db->table('jenis_pegawai')->select('id_jenis_pegawai, jenis_pegawai')
            ->whereIn('id_jenis_pegawai', [AturanJenisCuti::ID_PNS, AturanJenisCuti::ID_PPPK])->orderBy('id_jenis_pegawai')->get()->getResultArray();

        $koordinasi = $this->db->table('jabatan_koordinasi')->select('id_jabatan_koordinasi, jabatan, jenis')
            ->where('status', 1)->orderBy('jabatan')->get()->getResultArray();

        $unitTerkunci = null;
        $unit         = $this->unitPemanggil($auth);

        if ((int) $auth->role() === Role::ADMIN_SATKER && $unit !== null) {
            $baris        = $this->db->table('unit')->select('id_unit, unit')->where('id_unit', $unit)->get()->getRowArray();
            $unitTerkunci = is_array($baris) ? ['id_unit' => (int) $baris['id_unit'], 'unit' => (string) $baris['unit']] : null;
        }

        return [
            'id_jenis_pa'             => self::ID_JENIS_PA_CUTI,
            'jenis_pegawai'           => array_map(static fn (array $r): array => ['id_jenis_pegawai' => (int) $r['id_jenis_pegawai'], 'jenis_pegawai' => (string) $r['jenis_pegawai']], $jenisPegawai),
            'group_jabatan_pakai_gol' => self::GOL_GJ,
            'gol_ruang_pemohon'       => [
                ['id_jenis_pegawai' => AturanJenisCuti::ID_PNS, 'pilihan' => $this->pilihanGol(AturanJenisCuti::ID_PNS)],
                ['id_jenis_pegawai' => AturanJenisCuti::ID_PPPK, 'pilihan' => $this->pilihanGol(AturanJenisCuti::ID_PPPK)],
            ],
            'jabatan_koordinasi' => array_map(static fn (array $r): array => ['id_jabatan_koordinasi' => (int) $r['id_jabatan_koordinasi'], 'jabatan' => (string) $r['jabatan'], 'jenis' => (int) $r['jenis']], $koordinasi),
            'unit_terkunci'      => $unitTerkunci,
        ];
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function tambah(AuthContext $auth, array $in): array
    {
        $this->wajibRole($auth);

        $data = $this->validasi($auth, $in, true);
        $id   = (new PaLayananModel())->insert($data + ['status' => 1, 'updated_by' => $auth->idPengguna()]);

        return $this->ambilItem((int) $id);
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    public function ubah(AuthContext $auth, int $id, array $in): array
    {
        $this->wajibRole($auth);

        $baris = $this->bolehKelola($auth, $id);

        if ((int) $baris['status'] !== 1) {
            throw ValidationException::forField('status', 'Hanya aturan petugas berstatus aktif yang dapat diubah.');
        }

        $data = $this->validasi($auth, $in, false);

        (new PaLayananModel())->update($id, $data + ['status' => 1, 'updated_by' => $auth->idPengguna()]);

        return $this->ambilItem($id);
    }

    /**
     * @return array{deleted: bool, id: int}
     */
    public function hapus(AuthContext $auth, int $id): array
    {
        $this->wajibRole($auth);
        $this->bolehKelola($auth, $id);

        (new PaLayananModel())->delete($id);

        return ['deleted' => true, 'id' => $id];
    }

    // ------------------------------------------------------------------

    /**
     * Pilihan `gol_ruang_pemohon` per jenis pegawai, dalam bentuk yang dicocokkan `PejabatBerwenangCuti`: PNS I/II = golongan,
     * selain itu gol/ruang; PPPK = `gol_pppk` aktif (legacy `listGR_pemohon` / `listGolPPPK`).
     *
     * @return list<string>
     */
    private function pilihanGol(int $jenisPegawai): array
    {
        if ($jenisPegawai !== AturanJenisCuti::ID_PPPK) {
            return self::GOL_RUANG_PNS;
        }

        $baris = $this->db->table('gol_pppk')->select('gol_pppk')->where('status', 1)
            ->orderBy('order', 'ASC')->orderBy('id_gol_pppk', 'ASC')->get()->getResultArray();

        return array_map(static fn (array $r): string => (string) $r['gol_pppk'], $baris);
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    private function validasi(AuthContext $auth, array $in, bool $tambah): array
    {
        $errors = [];
        $int    = fn (string $k): ?int => (isset($in[$k]) && (is_int($in[$k]) || (is_string($in[$k]) && ctype_digit($in[$k])))) ? (int) $in[$k] : null;

        $jenisPa  = $int('id_jenis_pa');
        $jenisPeg = $int('id_jenis_pegawai');
        $unit     = $int('id_unit_pemohon');
        $gj       = $int('id_group_jabatan_pemohon');
        $sgj      = $int('id_sub_group_jabatan_pemohon');
        $gol      = isset($in['gol_ruang_pemohon']) && is_string($in['gol_ruang_pemohon']) ? trim($in['gol_ruang_pemohon']) : '';

        $this->wajibAda($errors, 'id_jenis_pa', $jenisPa, 'jenis_pa', 'id_jenis_pa', 'Silahkan pilih layanan.');
        $this->wajibAda($errors, 'id_unit_pemohon', $unit, 'unit', 'id_unit', 'Silahkan pilih unit pemohon.');
        $this->wajibAda($errors, 'id_group_jabatan_pemohon', $gj, 'group_jabatan', 'id_group_jabatan', 'Silahkan pilih group jabatan pemohon.');

        if ($jenisPeg === null || ! in_array($jenisPeg, [AturanJenisCuti::ID_PNS, AturanJenisCuti::ID_PPPK], true)) {
            $errors['id_jenis_pegawai'] = 'Silahkan pilih jenis pemohon (PNS atau PPPK).';
        }

        if ($gj !== null && in_array($gj, self::GOL_GJ, true)) {
            if ($gol === '') {
                $errors['gol_ruang_pemohon'] = 'Silahkan isi golongan/ruang pemohon.';
            } elseif (! isset($errors['id_jenis_pegawai']) && ! in_array($gol, $this->pilihanGol((int) $jenisPeg), true)) {
                // CR-352: nilai ini dicocokkan apa adanya dengan golongan pemohon (`PejabatBerwenangCuti`).
                $errors['gol_ruang_pemohon'] = 'Golongan/ruang pemohon tidak valid untuk jenis pegawai ini.';
            }
        } else {
            $this->wajibAda($errors, 'id_sub_group_jabatan_pemohon', $sgj, 'sub_group_jabatan', 'id_sub_group_jabatan', 'Silahkan pilih sub group jabatan pemohon.');
        }

        $this->wajibAda($errors, 'id_unit_petugas', $int('id_unit_petugas'), 'unit', 'id_unit', 'Silahkan pilih unit petugas.');
        $this->wajibAda($errors, 'id_satker_petugas', $int('id_satker_petugas'), 'satker', 'id_satker', 'Silahkan pilih satker petugas.');
        $this->wajibAda($errors, 'id_group_jabatan_petugas', $int('id_group_jabatan_petugas'), 'group_jabatan', 'id_group_jabatan', 'Silahkan pilih group jabatan petugas.');
        $this->wajibAda($errors, 'id_sub_group_jabatan_petugas', $int('id_sub_group_jabatan_petugas'), 'sub_group_jabatan', 'id_sub_group_jabatan', 'Silahkan pilih sub group jabatan petugas.');

        $petugas = $this->urai(isset($in['petugas']) && is_string($in['petugas']) ? $in['petugas'] : '', $errors);

        if ((int) $auth->role() === Role::ADMIN_SATKER) {
            $unitSendiri = $this->unitPemanggil($auth);

            if ($unit === null || $unitSendiri === null || $unit !== $unitSendiri) {
                $errors['id_unit_pemohon'] = 'Unit pemohon harus unit Anda.';
            }
        }

        if ($errors !== []) {
            throw new ValidationException('Validasi gagal.', array_map(static fn (string $p): array => [$p], $errors));
        }

        $golDipakai = $gj !== null && in_array($gj, self::GOL_GJ, true);

        return [
            'id_jenis_pa'                  => $jenisPa,
            'id_jenis_pegawai'             => $jenisPeg,
            'id_unit_pemohon'              => $unit,
            'id_group_jabatan_pemohon'     => $gj,
            'id_sub_group_jabatan_pemohon' => $golDipakai ? null : $sgj,
            'gol_ruang_pemohon'            => $golDipakai ? $gol : null,
            'id_unit_petugas'              => $int('id_unit_petugas'),
            'id_satker_petugas'            => $int('id_satker_petugas'),
            'id_group_jabatan_petugas'     => $int('id_group_jabatan_petugas'),
            'id_sub_group_jabatan_petugas' => $int('id_sub_group_jabatan_petugas'),
            'id_jabatan'                   => $petugas['id_jabatan'],
            'id_jabatan_koord'             => $petugas['id_jabatan_koord'],
            'nip'                          => $petugas['nip'],
        ];
    }

    /**
     * `struk_<id_jabatan>` | `koord_<id_jabatan_koord>` | `other_<nip>`.
     *
     * @param array<string, string> $errors
     *
     * @return array{id_jabatan: int|null, id_jabatan_koord: int|null, nip: string|null}
     */
    private function urai(string $nilai, array &$errors): array
    {
        $kosong = ['id_jabatan' => null, 'id_jabatan_koord' => null, 'nip' => null];

        if (preg_match('/^(struk|koord|other)_(.+)$/', trim($nilai), $m) !== 1) {
            $errors['petugas'] = 'Silahkan pilih petugas.';

            return $kosong;
        }

        if ($m[1] === 'other') {
            if ($this->db->table('pegawai')->where('nip', $m[2])->countAllResults() === 0) {
                $errors['petugas'] = 'Pegawai petugas tidak ditemukan.';

                return $kosong;
            }

            return ['nip' => $m[2]] + $kosong;
        }

        if (! ctype_digit($m[2])) {
            $errors['petugas'] = 'Petugas tidak valid.';

            return $kosong;
        }

        $tabel = $m[1] === 'struk' ? ['jabatan', 'id_jabatan'] : ['jabatan_koordinasi', 'id_jabatan_koordinasi'];

        if ($this->db->table($tabel[0])->where($tabel[1], (int) $m[2])->countAllResults() === 0) {
            $errors['petugas'] = 'Jabatan petugas tidak ditemukan.';

            return $kosong;
        }

        return $m[1] === 'struk' ? ['id_jabatan' => (int) $m[2]] + $kosong : ['id_jabatan_koord' => (int) $m[2]] + $kosong;
    }

    /**
     * @param array<string, string> $errors
     */
    private function wajibAda(array &$errors, string $field, ?int $id, string $tabel, string $pk, string $pesan): void
    {
        if ($id === null || $id === 0) {
            $errors[$field] = $pesan;
        } elseif ($this->db->table($tabel)->where($pk, $id)->countAllResults() === 0) {
            $errors[$field] = 'Data tidak ditemukan.';
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function bolehKelola(AuthContext $auth, int $id): array
    {
        $baris = $this->db->table('pa_layanan')->where('id_pa_layanan', $id)->where('id_jenis_pa', self::ID_JENIS_PA_CUTI)->get()->getRowArray() ?? throw new NotFoundException();

        if ((int) $auth->role() === Role::ADMIN_SATKER) {
            $unit = $this->unitPemanggil($auth);

            if ($unit === null || (int) $baris['id_unit_pemohon'] !== $unit) {
                throw new ForbiddenException('Aturan petugas ini bukan milik unit Anda.');
            }
        }

        return $baris;
    }

    /**
     * @return array<string, mixed>
     */
    private function ambilItem(int $id): array
    {
        $baris = $this->db->table('pa_layanan')->where('id_pa_layanan', $id)->get()->getRowArray() ?? throw new NotFoundException();

        return $this->denganPetugas([$baris])[0];
    }

    /**
     * CR-253 K-5 (D-10 b-13) — `search` = kolom tampil legacy (`views/hr/officer/approval/list.php:99-111`, kotak cari
     * DataTables): Layanan, Jenis Pemohon, Unit/Group/Sub Group/Gol. Pemohon, Unit/Satker/Group/Sub Group Petugas,
     * Jabatan Petugas, serta Nama/NIP Petugas. Teks literal (`likeLiteral` + ESCAPE, `%`/`_`/`!` bukan wildcard).
     *
     * Nama/NIP petugas memakai semantik yang SAMA dengan `petugas()`: `pa.nip` bila terisi → pemegang jabatan koordinasi →
     * pemegang jabatan struktural; pemegang = mutasi jabatan terbaru (pegawai aktif, `tmtsk` DESC, `nip` ASC) dan PLT
     * aktif hanya bila mutasi kosong (`pemegangBanyak()`). Mantan pemegang dan PLT di samping pemegang definitif tidak cocok.
     */
    private function terapkanCari(\CodeIgniter\Database\BaseBuilder $b, string $search): void
    {
        $s    = ListQuery::likeLiteral($this->db, $search);
        $pola = $this->db->escape('%' . $s . '%') . " ESCAPE '" . $this->db->likeEscapeChar . "'";
        $nip  = $this->ekspresiNipPetugas();
        $pg   = $this->db->protectIdentifiers('pegawai', true);

        $b->groupStart();

        foreach (['jp.jenis_pa', 'jpg.jenis_pegawai', 'u.unit', 'gj.group_jabatan', 'sgj.sub_group_jabatan', 'pa.gol_ruang_pemohon',
            'up.unit', 'sp.satker', 'gjp.group_jabatan', 'sgjp.sub_group_jabatan', 'jb.jabatan', 'jk.jabatan'] as $i => $kolom) {
            $i === 0 ? $b->like($kolom, $s) : $b->orLike($kolom, $s);
        }

        $b->orWhere("({$nip}) LIKE {$pola}", null, false)
            ->orWhere("EXISTS (SELECT 1 FROM {$pg} px WHERE px.nip = ({$nip}) AND (px.nama LIKE {$pola} OR px.glr_awal LIKE {$pola} OR px.glr_akhir LIKE {$pola}))", null, false)
            ->groupEnd();
    }

    /**
     * Ekspresi SQL NIP petugas per baris `pa` — padanan `denganPetugas()` + `pemegangBanyak()`.
     */
    private function ekspresiNipPetugas(): string
    {
        $pmj = $this->db->protectIdentifiers('pegawai_mutasi_jabatan', true);
        $pg  = $this->db->protectIdentifiers('pegawai', true);
        $plt = $this->db->protectIdentifiers('pegawai_plt', true);

        $pemegang = static fn (string $kolomPa, string $kolomPmj, string $kolomPlt): string => 'COALESCE('
            . "(SELECT m.nip FROM {$pmj} m INNER JOIN {$pg} pm ON pm.nip = m.nip WHERE m.{$kolomPmj} = pa.{$kolomPa} AND pm.status = 1 ORDER BY m.tmtsk DESC, m.nip ASC LIMIT 1), "
            . "(SELECT t.nip_plt FROM {$plt} t WHERE t.{$kolomPlt} = pa.{$kolomPa} AND t.status = 1 ORDER BY t.id_pegawai_plt ASC LIMIT 1))";

        return "CASE WHEN pa.nip IS NOT NULL AND pa.nip <> '' THEN pa.nip"
            . ' WHEN pa.id_jabatan_koord IS NOT NULL THEN ' . $pemegang('id_jabatan_koord', 'id_jabatan_koord', 'id_jabatan_koord')
            . ' WHEN pa.id_jabatan IS NOT NULL THEN ' . $pemegang('id_jabatan', 'id_jabatan', 'id_jabatan')
            . ' END';
    }

    /**
     * Pemegang jabatan saat ini (Plt bila kosong) atau pegawai tertaut (`L:4000-4053`), untuk seluruh baris satu halaman.
     *
     * CR-320 (audit optimasi 17-12 P3): dulu per baris hingga 3 kueri (pemegang pmj, Plt, nama) — s.d. ±300 kueri per halaman.
     * Kini paling banyak 5 kueri per halaman: pemegang per jenis jabatan (`IN`), Plt untuk jabatan tanpa pemegang (`IN`), dan
     * nama pegawai (`IN`). Pemilihan per id identik dengan kueri lama: pemegang = `p.status = 1` urut `tmtsk DESC, nip ASC`
     * (tie-break PK, sama dengan `PejabatBerwenangCuti::aktifMenurut`, R1 B-3); Plt = `status = 1` urut `id_pegawai_plt ASC`.
     *
     * @param list<array<string, mixed>> $baris
     *
     * @return list<array<string, mixed>>
     */
    private function denganPetugas(array $baris): array
    {
        $idKoord = [];
        $idJab   = [];

        foreach ($baris as $r) {
            if (($r['nip'] ?? null) !== null && $r['nip'] !== '') {
                continue;
            }

            if (($r['id_jabatan_koord'] ?? null) !== null) {
                $idKoord[(int) $r['id_jabatan_koord']] = true;
            } elseif (($r['id_jabatan'] ?? null) !== null) {
                $idJab[(int) $r['id_jabatan']] = true;
            }
        }

        $pemegangKoord = $this->pemegangBanyak('id_jabatan_koord', array_keys($idKoord));
        $pemegangJab   = $this->pemegangBanyak('id_jabatan', array_keys($idJab));
        $nipBaris      = [];

        foreach ($baris as $k => $r) {
            $nipBaris[$k] = match (true) {
                ($r['nip'] ?? null) !== null && $r['nip'] !== '' => (string) $r['nip'],
                ($r['id_jabatan_koord'] ?? null) !== null        => $pemegangKoord[(int) $r['id_jabatan_koord']] ?? null,
                ($r['id_jabatan'] ?? null) !== null              => $pemegangJab[(int) $r['id_jabatan']] ?? null,
                default                                          => null,
            };
        }

        $nama = [];
        $nips = array_values(array_unique(array_filter($nipBaris, static fn (?string $n): bool => $n !== null)));

        if ($nips !== []) {
            foreach ($this->db->table('pegawai')->select('nip, glr_awal, nama, glr_akhir')->whereIn('nip', $nips)->get()->getResultArray() as $p) {
                $nama[(string) $p['nip']] = StrukturService::namaGelar($p['glr_awal'], (string) $p['nama'], $p['glr_akhir']);
            }
        }

        $hasil = [];

        foreach ($baris as $k => $r) {
            $nip     = $nipBaris[$k];
            $jabatan = (string) ($r['jabatan_koordinasi'] ?? $r['jabatan_struktural'] ?? '');
            $hasil[] = $r + ['petugas' => [
                'nip'     => $nip,
                'nama'    => $nip === null ? null : ($nama[$nip] ?? null),
                'jabatan' => $jabatan === '' ? null : $jabatan,
            ]];
        }

        return $hasil;
    }

    /**
     * NIP pemegang per id jabatan (kolom `id_jabatan` / `id_jabatan_koord`), Plt bila tanpa pemegang; id tanpa keduanya tidak
     * ada di hasil.
     *
     * @param list<int> $ids
     *
     * @return array<int, string>
     */
    private function pemegangBanyak(string $kolom, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $hasil = [];
        $rows  = $this->db->table('pegawai_mutasi_jabatan pmj')->select("pmj.{$kolom} AS id, p.nip")->join('pegawai p', 'p.nip = pmj.nip', 'inner')
            ->whereIn("pmj.{$kolom}", $ids)->where('p.status', 1)
            ->orderBy("pmj.{$kolom}", 'ASC')->orderBy('pmj.tmtsk', 'DESC')->orderBy('pmj.nip', 'ASC')->get()->getResultArray();

        foreach ($rows as $r) {
            $hasil[(int) $r['id']] ??= (string) $r['nip'];
        }

        $tanpa = array_values(array_diff($ids, array_keys($hasil)));

        if ($tanpa !== []) {
            $plt = $this->db->table('pegawai_plt plt')->select("plt.{$kolom} AS id, plt.nip_plt")->whereIn("plt.{$kolom}", $tanpa)->where('plt.status', 1)
                ->orderBy("plt.{$kolom}", 'ASC')->orderBy('plt.id_pegawai_plt', 'ASC')->get()->getResultArray();

            foreach ($plt as $r) {
                $hasil[(int) $r['id']] ??= (string) $r['nip_plt'];
            }
        }

        return $hasil;
    }

    private function unitPemanggil(AuthContext $auth): ?int
    {
        $unit = $auth->idUnit();

        return $unit !== null && ctype_digit($unit) ? (int) $unit : null;
    }

    private function wajibRole(AuthContext $auth): void
    {
        if (! in_array((int) $auth->role(), [Role::SUPER_ADMIN, Role::ADMIN_SATKER], true)) {
            throw new ForbiddenException();
        }
    }
}
