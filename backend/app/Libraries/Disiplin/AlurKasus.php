<?php

declare(strict_types=1);

namespace App\Libraries\Disiplin;

use App\Exceptions\ApiException;
use App\Exceptions\ValidationException;
use App\Models\Disiplin\DisKasusModel;
use App\Models\Disiplin\DisPemeriksaanModel;
use App\Models\Disiplin\DisTahapLogModel;
use App\Models\Disiplin\DisVerifikasiModel;

/**
 * Isian tahap, penyelesaian tahap, dan buka kembali (D-03, MAKE-504; PRD Disiplin v1.1 §7.3, BPD-4, FD-19, FD-20).
 *
 * - `isian()`: simpan isian tahap berjalan sebagian (validasi format saja); Tahap 1 = data registrasi (`RegistrasiKasus`),
 *   Tahap 2 = `dis_verifikasi` + jalur + penanda itikad buruk (K-14); Tahap 3–5 = `PemeriksaanKeputusan` (MAKE-506); Tahap 6–9 =
 *   `PenyampaianPenutupan` (MAKE-508).
 * - `selesaikan()`: kunci baris kasus (FOR UPDATE), bandingkan `tahap` klien → 409 `tahap_berubah`; isian tidak konsisten → 422
 *   `isian_tidak_konsisten` per kolom; isian/dokumen wajib kurang → 422 `tahap_belum_lengkap` + `errors.kurang{isian[], dokumen[]}`.
 *   Tahap 1 → 2; Tahap 2 `lanjut` → 3, selain itu kasus Tidak dilanjutkan + nomor arsip (`gabung` menautkan kasus induk);
 *   Tahap 3 → 4 → 5 → 6 (Tahap 5: snapshot jenis hukuman FD-17, Tahap 6 fase `ba`); Tahap 6 fase `ba` → fase `masa` (tahap tetap)
 *   atau Tahap 9 bila tidak terbukti (AC-D07.15); fase `masa` → 7 atau 9 (dicabut/dibatalkan); 7 → 8 (berdampak keuangan) atau 9;
 *   8 → 9; Tahap 9 → keadaan `selesai` + nomor arsip. Notifikasi Tahap 6–9 di-enqueue sesudah commit.
 * - `bukaKembali()`: hanya kasus Tidak dilanjutkan → Tahap 2, isian Tahap 2 dikosongkan (jalur tetap), nomor arsip dan tautan induk
 *   dilepas, dokumen lama tetap sebagai riwayat versi (FD-20).
 * - Setiap perpindahan menutup baris `dis_tahap_log` tahap lama (hari kerja, lewat) dan membuka yang baru (batas = P02 untuk
 *   Tahap 5, P08 untuk tahap lain; AC-D05.8).
 * - MAKE-516: selama `mode = koreksi`, `isian()`, `kelengkapan()`, dan `selesaikan()` milik `KoreksiKasus` (FD-21).
 */
final class AlurKasus extends LayananDisiplin
{
    public const HASIL = ['lanjut', 'hentikan', 'alihkan', 'gabung'];

    public const BENTURAN_PIHAK = ['pic', 'calon_pemeriksa', 'pejabat', 'lainnya'];

    public const BENTURAN_TINDAK = ['diganti', 'mundur', 'dicatat'];

    public const PESAN_KODE_ETIK = 'Jalur Kode Etik belum tersedia (menunggu arahan pimpinan).';

    private const MAKS_TEKS = 500;

    private const MAKS_TUJUAN = 255;

    /** `dis_tahap_log.catatan` VARCHAR(500). */
    private const MAKS_CATATAN_LOG = 500;

    /** Tahap terakhir milik `PemeriksaanKeputusan` (MAKE-506); Tahap 6–9 milik `PenyampaianPenutupan` (MAKE-508). */
    private const TAHAP_KEPUTUSAN = 5;

    /** Dokumen wajib per tahap / hasil verifikasi. */
    private const DOKUMEN_TAHAP_1 = ['D1.2', 'D1.3'];

    /**
     * `PATCH kasus/{id}/isian` (P).
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed> detail kasus
     */
    public function isian(AksesKasus $akses, int $id, array $in): array
    {
        $akses->wajibPetugas('pic');
        $akses->lihatKasus($id);
        $tahapKlien = $this->tahapKlien($in, false);
        $oleh       = (int) $akses->idPengguna;

        $this->dalamTransaksi(function () use ($id, $in, $tahapKlien, $oleh): void {
            $k = $this->kunciKasus($id, $tahapKlien);

            if ((string) $k['mode'] === 'koreksi') {
                (new KoreksiKasus($this->db, $this->config))->simpan($k, $in);
            } elseif ((int) $k['tahap'] === 1) {
                $this->simpanTahap1($k, $in);
            } elseif ((int) $k['tahap'] === 2) {
                $this->simpanTahap2($k, $in);
            } elseif ((int) $k['tahap'] <= self::TAHAP_KEPUTUSAN) {
                (new PemeriksaanKeputusan($this->db, $this->config))->simpan($k, $in);
            } else {
                (new PenyampaianPenutupan($this->db, $this->config))->simpan($k, $in, $oleh);
            }
        });

        return (new KasusDisiplin($this->db, $this->config))->detail($akses, $id);
    }

    /**
     * `POST kasus/{id}/selesaikan` `{tahap}` (P).
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed> detail kasus
     */
    public function selesaikan(AksesKasus $akses, int $id, array $in): array
    {
        $akses->wajibPetugas('pic');
        $akses->lihatKasus($id);
        $tahapKlien = $this->tahapKlien($in, true);
        $oleh       = (int) $akses->idPengguna;
        $akhir      = new PenyampaianPenutupan($this->db, $this->config);
        $koreksi    = new KoreksiKasus($this->db, $this->config);

        $this->dalamTransaksi(function () use ($id, $tahapKlien, $oleh, $akhir, $koreksi, $in): void {
            $k     = $this->kunciKasus($id, $tahapKlien);
            $tahap = (int) $k['tahap'];
            $cek   = $this->kelengkapan($k);

            if ($cek['galat'] !== []) {
                throw self::galatKode('isian_tidak_konsisten', (string) reset($cek['galat']), null, $cek['galat']);
            }

            if ($cek['kurang']['isian'] !== [] || $cek['kurang']['dokumen'] !== []) {
                throw new ApiException('Isian atau dokumen tahap ini belum lengkap.', 422, ['kurang' => $cek['kurang']], 'tahap_belum_lengkap');
            }

            $hariIni = self::hariIni();
            // CR-412 (asumsi 4 CR-409 ditambah Sahisnu): tahap yang diselesaikan saat peringatan masih aktif → teks peringatan
            // dicatat di `dis_tahap_log.catatan` (entri audit "Penyelesaian tahap" memuatnya; tab Riwayat menampilkannya).
            $catatan = self::catatanPeringatan($cek['peringatan']);

            if ((string) $k['mode'] === 'koreksi') {
                $koreksi->selesaikan($k, $oleh);

                return;
            }

            if ($tahap > self::TAHAP_KEPUTUSAN) {
                $this->selesaikanAkhir($k, $akhir, $hariIni, $oleh, $in, $catatan);

                return;
            }

            $this->tutupLog($k, $hariIni, $catatan);

            if ($tahap === 1) {
                $this->mulaiTahap($k, 2, $hariIni, $oleh);
                $this->kosongkanVerifikasi($id);

                return;
            }

            if ($tahap === 2) {
                $this->selesaikanVerifikasi($k, $hariIni, $oleh);

                return;
            }

            $lanjutan = new PemeriksaanKeputusan($this->db, $this->config);
            $lanjutan->akhiri($k);
            $this->mulaiTahap($k, $tahap + 1, $hariIni, $oleh);
            $lanjutan->awali($id, $tahap + 1);
        });

        if ($akhir->push() !== []) {
            service('notifikasiLayanan')->enqueuePush($akhir->push());
        }

        $koreksi->notif()->enqueue();

        return (new KasusDisiplin($this->db, $this->config))->detail($akses, $id);
    }

    /**
     * `POST kasus/{id}/buka-kembali` `{alasan}` (P, FD-20, AC-D03.8).
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed> detail kasus
     */
    public function bukaKembali(AksesKasus $akses, int $id, array $in): array
    {
        $akses->wajibPetugas('pic');
        $akses->lihatKasus($id);
        $errors = [];
        $alasan = self::teksDari($in, 'alasan', $errors);

        if (! isset($errors['alasan']) && $alasan === '') {
            $errors['alasan'] = 'Alasan buka kembali wajib diisi.';
        } elseif (! isset($errors['alasan']) && mb_strlen($alasan) > self::MAKS_TEKS) {
            $errors['alasan'] = 'Alasan maksimal 500 karakter.';
        }

        self::lemparBilaGalat($errors);
        $oleh = (int) $akses->idPengguna;

        $this->dalamTransaksi(function () use ($id, $alasan, $oleh): void {
            $k = $this->kunciKasus($id, null, false);

            if ((string) $k['keadaan'] !== 'tidak_dilanjutkan') {
                throw self::galatKode('bukan_tidak_dilanjutkan', 'Hanya kasus Tidak dilanjutkan yang dapat dibuka kembali.');
            }

            $hariIni = self::hariIni();
            $now     = self::sekarang();
            $log     = new DisTahapLogModel($this->db);
            $log->insert([
                'id_kasus'   => $id,
                'jenis'      => 'buka_kembali',
                'tahap'      => 2,
                'mulai'      => $hariIni,
                'selesai'    => $hariIni,
                'lewat'      => 0,
                'oleh'       => $oleh,
                'catatan'    => $alasan,
                'created_at' => $now,
            ]);

            (new DisKasusModel($this->db))->update($id, [
                'keadaan'              => 'berjalan',
                'nomor_arsip'          => null,
                'id_kasus_induk'       => null,
                'itikad_buruk'         => 0,
                'itikad_buruk_catatan' => null,
                'updated_at'           => $now,
            ]);
            $this->mulaiTahap($k, 2, $hariIni, $oleh);
            $this->kosongkanVerifikasi($id);
        });

        return (new KasusDisiplin($this->db, $this->config))->detail($akses, $id);
    }

    /**
     * Isian Tahap 2 tersimpan (null bila baris belum ada).
     *
     * @return array<string, mixed>|null
     */
    public function isianVerifikasi(int $id): ?array
    {
        $v = $this->db->table('dis_verifikasi')->where('id_kasus', $id)->get()->getRowArray();

        if (! is_array($v)) {
            return null;
        }

        return [
            'hasil'               => $v['hasil'],
            'kewenangan'          => $v['kewenangan'],
            'pola_perkiraan'      => $v['pola_perkiraan'] === null ? null : (int) $v['pola_perkiraan'],
            'pola_lainnya_uraian' => $v['pola_lainnya_uraian'],
            'kode_alasan'         => $v['kode_alasan'],
            'tujuan_pengalihan'   => $v['tujuan_pengalihan'],
            'benturan'            => $v['benturan'] === null ? null : ((int) $v['benturan'] === 1 ? 'ada' : 'tidak'),
            'benturan_pihak'      => $v['benturan_pihak'],
            'benturan_uraian'     => $v['benturan_uraian'],
            'benturan_tindak'     => $v['benturan_tindak'],
            'diubah_pada'         => self::iso($v['updated_at']),
        ];
    }

    /**
     * Kelengkapan tahap berjalan: `kurang` = isian/dokumen wajib yang belum ada; `galat` = isian yang tidak konsisten (per kolom,
     * menahan selesaikan); `peringatan` = aturan peraturan yang tidak dipenuhi menurut isian (FD prinsip peringatan, CR-409): daftar
     * `{kolom, pesan}` yang TIDAK menahan selesaikan — aplikasi mencatat kenyataan sesuai dokumen.
     *
     * @param array<string, mixed> $k baris `dis_kasus`
     *
     * @return array{kurang: array{isian: list<string>, dokumen: list<string>}, galat: array<string, string>, peringatan: list<array{kolom: string, pesan: string}>}
     */
    public function kelengkapan(array $k): array
    {
        if ((string) ($k['mode'] ?? 'normal') === 'koreksi') {
            return (new KoreksiKasus($this->db, $this->config))->kelengkapan($k) + ['peringatan' => []];
        }

        return $this->kelengkapanNormal($k) + ['peringatan' => $this->peringatan($k)];
    }

    /**
     * Peringatan tahap berjalan (tidak menahan selesaikan). Tahap 1: terlapor tidak aktif (K-58 butir K); Tahap 3: D2.2 diganti
     * dengan alasan selain K04 (penyisiran 4); Tahap 5: Plt/Plh (K-44);
     * Tahap 6: urutan tanggal, upaya administratif, masa upaya berjalan; Tahap 8: periode realisasi sebelum bulan efektif.
     *
     * @param array<string, mixed> $k
     *
     * @return list<array{kolom: string, pesan: string}>
     */
    public function peringatan(array $k): array
    {
        $tahap = (int) $k['tahap'];

        return match (true) {
            $tahap === 1                     => (new RegistrasiKasus($this->db, $this->config))->peringatan($k),
            $tahap === 3                     => (new KasusDisiplin($this->db, $this->config))->peringatanSuratTugas($k),
            $tahap === self::TAHAP_KEPUTUSAN => (new PemeriksaanKeputusan($this->db, $this->config))->peringatan($k),
            $tahap === 6                     => (new PenyampaianPenutupan($this->db, $this->config))->peringatan($k),
            $tahap === 8                     => (new PenyampaianPenutupan($this->db, $this->config))->peringatanKeuangan($k),
            default                          => [],
        };
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array{kurang: array{isian: list<string>, dokumen: list<string>}, galat: array<string, string>}
     */
    private function kelengkapanNormal(array $k): array
    {

        $isian = [];
        $galat = [];
        $wajib = [];

        if ((int) $k['tahap'] === 1) {
            foreach (['sumber', 'tgl_diterima', 'nip_terlapor', 'uraian', 'pelapor_jenis'] as $kolom) {
                if (($k[$kolom] ?? null) === null || $k[$kolom] === '') {
                    $isian[] = $kolom;
                }
            }

            if ($k['pelapor_jenis'] === 'anonim' && ($k['asal_bukti'] ?? '') === '') {
                $isian[] = 'asal_bukti';
            }

            $wajib = self::DOKUMEN_TAHAP_1;
        } elseif ((int) $k['tahap'] === 2) {
            [$isian, $galat, $wajib] = $this->kelengkapanVerifikasi($k);
        } elseif ((int) $k['tahap'] <= self::TAHAP_KEPUTUSAN) {
            [$isian, $galat, $wajib] = (new PemeriksaanKeputusan($this->db, $this->config))->kelengkapan($k);
        } else {
            [$isian, $galat, $wajib] = (new PenyampaianPenutupan($this->db, $this->config))->kelengkapan($k);
        }

        $ada = $wajib === [] ? [] : array_column($this->db->table('dis_dokumen')->distinct()->select('kode')->where('id_kasus', (int) $k['id_kasus'])
            ->whereIn('kode', $wajib)->get()->getResultArray(), 'kode');

        return [
            'kurang' => ['isian' => $isian, 'dokumen' => array_values(array_diff($wajib, $ada))],
            'galat'  => $galat,
        ];
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array{0: list<string>, 1: array<string, string>, 2: list<string>}
     */
    private function kelengkapanVerifikasi(array $k): array
    {
        $v     = $this->db->table('dis_verifikasi')->where('id_kasus', (int) $k['id_kasus'])->get()->getRowArray() ?? [];
        $hasil = $v['hasil'] ?? null;
        $kew   = $v['kewenangan'] ?? null;
        $isian = [];
        $galat = [];

        foreach (['hasil', 'kewenangan'] as $kolom) {
            if (($v[$kolom] ?? null) === null) {
                $isian[] = $kolom;
            }
        }

        if ($kew === 'instansi' && $hasil !== null && $hasil !== 'alihkan') {
            $galat['kewenangan'] = 'Kewenangan "Dialihkan ke instansi lain" hanya untuk hasil Dialihkan.';
        }

        if ($hasil === 'alihkan' && $kew !== null && $kew !== 'instansi') {
            $galat['hasil'] = 'Hasil Dialihkan wajib dengan kewenangan "Dialihkan ke instansi lain".';
        }

        if ($hasil !== null && $hasil !== 'lanjut') {
            $kode = $v['kode_alasan'] ?? null;

            if ($kode === null) {
                $isian[] = 'kode_alasan';
            } elseif ($this->db->table('dis_kode_alasan')->where('kode', $kode)->where('kelompok', $hasil)->where('status', self::STATUS_AKTIF)->countAllResults() === 0) {
                $galat['kode_alasan'] = 'Kode alasan tidak sesuai dengan hasil verifikasi.';
            }
        }

        if ($hasil === 'alihkan' && trim((string) ($v['tujuan_pengalihan'] ?? '')) === '') {
            $isian[] = 'tujuan_pengalihan';
        }

        if ($hasil === 'gabung') {
            $induk = $k['id_kasus_induk'] === null ? null
                : $this->db->table('dis_kasus')->select('id_kasus, keadaan')->where('id_kasus', (int) $k['id_kasus_induk'])->get()->getRowArray();

            if ($induk === null) {
                $isian[] = 'id_kasus_induk';
            } elseif ((int) $induk['id_kasus'] === (int) $k['id_kasus'] || $induk['keadaan'] !== 'berjalan') {
                $galat['id_kasus_induk'] = 'Kasus induk harus kasus aktif lain.';
            }
        }

        // K-46: perkiraan pola "Di luar Tabel 1 (lainnya)" wajib disertai uraian perbuatan (DBV-505).
        if (($v['pola_perkiraan'] ?? null) !== null && (int) $v['pola_perkiraan'] === ReferensiDisiplin::POLA_LAINNYA
            && trim((string) ($v['pola_lainnya_uraian'] ?? '')) === '') {
            $isian[] = 'pola_lainnya_uraian';
        }

        // K-29: pernyataan benturan kepentingan wajib dijawab eksplisit (NULL = belum dijawab, DBV-502).
        if (($v['benturan'] ?? null) === null) {
            $isian[] = 'benturan';
        } elseif ((int) $v['benturan'] === 1) {
            foreach (['benturan_pihak', 'benturan_uraian', 'benturan_tindak'] as $kolom) {
                if (trim((string) ($v[$kolom] ?? '')) === '') {
                    $isian[] = $kolom;
                }
            }
        }

        // K-31 + K-43: penanda itikad buruk Tahap 2 hanya untuk hasil hentikan dengan pelapor teridentifikasi; "Bukti dan dasar
        // penilaian" wajib, sama dengan Tahap 5 (PemeriksaanKeputusan).
        if ((int) $k['itikad_buruk'] === 1) {
            if ($hasil !== 'hentikan' || $k['pelapor_jenis'] === 'anonim') {
                $galat['itikad_buruk'] = 'Penanda itikad buruk hanya untuk kasus yang dihentikan dengan pelapor teridentifikasi.';
            } elseif (trim((string) ($k['itikad_buruk_catatan'] ?? '')) === '') {
                $isian[] = 'itikad_buruk_catatan';
            }
        }

        $wajib = ['D2.1'];

        if ($hasil === 'lanjut') {
            $wajib[] = 'D2.2';
        } elseif ($hasil !== null) {
            $wajib[] = 'D2.3';
        }

        return [$isian, $galat, $wajib];
    }

    /**
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    private function simpanTahap1(array $k, array $in): void
    {
        $kolom = (new RegistrasiKasus($this->db, $this->config))->kolom($in, $k);
        (new DisKasusModel($this->db))->update((int) $k['id_kasus'], $kolom + ['updated_at' => self::sekarang()]);
    }

    /**
     * Simpan isian Tahap 2 sebagian: hanya kunci yang dikirim; null/'' mengosongkan. Validasi format (konsistensi saat selesaikan).
     *
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in
     */
    private function simpanTahap2(array $k, array $in): void
    {
        $id     = (int) $k['id_kasus'];
        $errors = [];
        $v      = [];
        $kasus  = [];

        if (array_key_exists('jalur', $in)) {
            $jalur = self::teksDari($in, 'jalur', $errors);

            if (! isset($errors['jalur']) && $jalur !== 'disiplin') {
                $errors['jalur'] = $jalur === 'kode_etik' ? self::PESAN_KODE_ETIK : 'Jalur tidak valid.';
            }
        }

        $pilihan = [
            'hasil'           => [self::HASIL, 'Hasil verifikasi tidak valid.'],
            'kewenangan'      => [array_keys(ReferensiDisiplin::KEWENANGAN), 'Kewenangan tidak valid.'],
            'benturan_pihak'  => [self::BENTURAN_PIHAK, 'Pihak benturan kepentingan tidak valid.'],
            'benturan_tindak' => [self::BENTURAN_TINDAK, 'Tindak lanjut benturan kepentingan tidak valid.'],
        ];

        foreach ($pilihan as $kolom => [$boleh, $pesan]) {
            if (array_key_exists($kolom, $in)) {
                $nilai = self::teksDari($in, $kolom, $errors);

                if (! isset($errors[$kolom]) && $nilai !== '' && ! in_array($nilai, $boleh, true)) {
                    $errors[$kolom] = $pesan;
                }

                $v[$kolom] = $nilai === '' ? null : $nilai;
            }
        }

        if (array_key_exists('pola_perkiraan', $in)) {
            $v['pola_perkiraan'] = self::bulatDari($in, 'pola_perkiraan', 0, 13, null, 'Pola perbuatan tidak valid.', $errors);
            unset($errors['pola_perkiraan']);

            if ($in['pola_perkiraan'] !== null && $in['pola_perkiraan'] !== '' && $v['pola_perkiraan'] === null) {
                $errors['pola_perkiraan'] = 'Pola perbuatan tidak valid.';
            }
        }

        $tersimpan = $this->db->table('dis_verifikasi')->select('pola_perkiraan, pola_lainnya_uraian')->where('id_kasus', $id)->get()->getRowArray();
        $v += PemeriksaanKeputusan::uraianPolaDari($in, 'pola_perkiraan', $v, is_array($tersimpan) ? $tersimpan : [], $errors);

        if (array_key_exists('kode_alasan', $in)) {
            $kode = self::teksDari($in, 'kode_alasan', $errors);

            if (! isset($errors['kode_alasan']) && $kode !== '' && $this->db->table('dis_kode_alasan')->where('kode', $kode)
                ->whereIn('kelompok', ['hentikan', 'alihkan', 'gabung'])->where('status', self::STATUS_AKTIF)->countAllResults() === 0) {
                $errors['kode_alasan'] = 'Kode alasan tidak tersedia.';
            }

            $v['kode_alasan'] = $kode === '' ? null : $kode;
        }

        foreach (['tujuan_pengalihan' => self::MAKS_TUJUAN, 'benturan_uraian' => self::MAKS_TEKS] as $kolom => $maks) {
            if (array_key_exists($kolom, $in)) {
                $teks = self::teksDari($in, $kolom, $errors);

                if (! isset($errors[$kolom]) && mb_strlen($teks) > $maks) {
                    $errors[$kolom] = "Isian maksimal {$maks} karakter.";
                }

                $v[$kolom] = $teks === '' ? null : $teks;
            }
        }

        if (array_key_exists('benturan', $in)) {
            $b = $in['benturan'];

            if ($b === null || $b === '') {
                $v['benturan'] = null;
            } elseif (in_array($b, ['ada', true, 1, '1'], true)) {
                $v['benturan'] = 1;
            } elseif (in_array($b, ['tidak', false, 0, '0'], true)) {
                $v['benturan'] = 0;
            } else {
                $errors['benturan'] = 'Pernyataan benturan kepentingan tidak valid.';
            }
        }

        if (array_key_exists('id_kasus_induk', $in)) {
            $kasus['id_kasus_induk'] = $this->indukDari($in['id_kasus_induk'], $id, $errors);
        }

        $kasus += PemeriksaanKeputusan::itikadDari($in, $errors);

        self::lemparBilaGalat($errors);
        $now = self::sekarang();

        if ($v !== []) {
            (new DisVerifikasiModel($this->db))->update($id, $v + ['updated_at' => $now]);
        }

        if ($kasus !== []) {
            (new DisKasusModel($this->db))->update($id, $kasus + ['updated_at' => $now]);
        }
    }

    /**
     * @param array<string, string> $errors
     */
    private function indukDari(mixed $nilai, int $id, array &$errors): ?int
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }

        $s = is_int($nilai) ? (string) $nilai : (is_string($nilai) ? trim($nilai) : '');

        if (preg_match('/^[1-9][0-9]{0,9}\z/', $s) !== 1 || (int) $s === $id || $this->db->table('dis_kasus')->where('id_kasus', (int) $s)->countAllResults() === 0) {
            $errors['id_kasus_induk'] = 'Kasus induk harus kasus aktif lain.';

            return null;
        }

        return (int) $s;
    }

    /**
     * Tahap 2 selesai: `lanjut` → Tahap 3; lainnya → Tidak dilanjutkan + nomor arsip. Isian yang tidak berlaku untuk hasil dikosongkan.
     *
     * @param array<string, mixed> $k
     */
    private function selesaikanVerifikasi(array $k, string $hariIni, int $oleh): void
    {
        $id    = (int) $k['id_kasus'];
        $v     = (array) $this->db->table('dis_verifikasi')->where('id_kasus', $id)->get()->getRowArray();
        $hasil = (string) $v['hasil'];
        $now   = self::sekarang();

        $bersih = [
            'kode_alasan'       => $hasil === 'lanjut' ? null : $v['kode_alasan'],
            'tujuan_pengalihan' => $hasil === 'alihkan' ? $v['tujuan_pengalihan'] : null,
            'updated_at'        => $now,
        ];

        if ((int) $v['benturan'] !== 1) {
            $bersih += ['benturan_pihak' => null, 'benturan_uraian' => null, 'benturan_tindak' => null];
        }

        (new DisVerifikasiModel($this->db))->update($id, $bersih);

        if ($hasil === 'lanjut') {
            (new DisKasusModel($this->db))->update($id, ['id_kasus_induk' => null, 'updated_at' => $now]);
            $this->mulaiTahap($k, 3, $hariIni, $oleh);
            (new DisPemeriksaanModel($this->db))->insert(['id_kasus' => $id, 'updated_at' => $now]);

            return;
        }

        (new DisTahapLogModel($this->db))->insert([
            'id_kasus'   => $id,
            'jenis'      => 'tidak_lanjut',
            'tahap'      => 2,
            'mulai'      => $hariIni,
            'selesai'    => $hariIni,
            'lewat'      => 0,
            'oleh'       => $oleh,
            'catatan'    => $hasil . ($v['kode_alasan'] === null ? '' : ': ' . $v['kode_alasan']),
            'created_at' => $now,
        ]);

        (new DisKasusModel($this->db))->update($id, [
            'keadaan'        => 'tidak_dilanjutkan',
            'batas_tahap'    => null,
            'nomor_arsip'    => PenomoranDisiplin::nomorArsip((int) $k['tahun'], (int) $k['urut']),
            'id_kasus_induk' => $hasil === 'gabung' ? $k['id_kasus_induk'] : null,
            'updated_at'     => $now,
        ]);
    }

    /**
     * Transisi Tahap 6–9: fase `ba` → `masa` tidak menutup log tahap; tahap berikut membuka log baru; Tahap 9 selesai menutup log
     * terakhir (kasus `selesai`).
     *
     * @param array<string, mixed> $k
     * @param array<string, mixed> $in      body selesaikan (CR-411: `tgl_efektif`, `alasan_tgl_efektif` Tahap 6 fase `masa`)
     * @param string|null          $catatan peringatan aktif saat diselesaikan (CR-412), dicatat di log tahap
     */
    private function selesaikanAkhir(array $k, PenyampaianPenutupan $akhir, string $hariIni, int $oleh, array $in, ?string $catatan): void
    {
        $ke = $akhir->selesaikan($k, $oleh, $in);

        if ($ke === null) {
            // Tahap 6 fase berita acara → fase masa: log tahap tetap terbuka; peringatan dicatat di baris log itu.
            if ($catatan !== null) {
                $this->catatLog($k, 'Fase berita acara: ' . $catatan);
            }

            return;
        }

        $this->tutupLog($k, $hariIni, $catatan);

        if ($ke === 0) {
            return;
        }

        $this->mulaiTahap($k, $ke, $hariIni, $oleh);
        $akhir->awali((int) $k['id_kasus'], $ke);
    }

    /**
     * @param array<string, mixed> $k
     */
    private function mulaiTahap(array $k, int $tahap, string $hariIni, int $oleh): void
    {
        $kasus = new KasusDisiplin($this->db, $this->config);
        $batas = $kasus->batasHari($tahap === 5 ? 'P02' : 'P08');

        (new DisKasusModel($this->db))->update((int) $k['id_kasus'], [
            'tahap'       => $tahap,
            'tahap_mulai' => $hariIni,
            'batas_tahap' => HariKerjaDisiplin::kalenderTambah($hariIni, $batas),
            'updated_at'  => self::sekarang(),
        ]);
        $kasus->bukaLog((int) $k['id_kasus'], $tahap, $hariIni, $batas, $oleh);
    }

    /**
     * Tutup baris log tahap berjalan: tanggal selesai, hari kerja (mulai, selesai], penanda lewat batas (K-20).
     *
     * @param array<string, mixed> $k
     */
    private function tutupLog(array $k, string $hariIni, ?string $catatan = null): void
    {
        $log = $this->logBerjalan($k);

        if ($log === null) {
            return;
        }

        (new DisTahapLogModel($this->db))->update((int) $log['id_tahap_log'], [
            'selesai'    => $hariIni,
            'hari_kerja' => HariKerjaDisiplin::kalenderSelisih((string) $log['mulai'], $hariIni),
            'lewat'      => is_string($k['batas_tahap']) && $hariIni > $k['batas_tahap'] ? 1 : 0,
        ] + ($catatan === null ? [] : ['catatan' => self::gabungCatatan($log['catatan'], $catatan)]));
    }

    /**
     * Tambahkan catatan ke baris log tahap berjalan tanpa menutupnya (Tahap 6 fase berita acara, CR-412).
     *
     * @param array<string, mixed> $k
     */
    private function catatLog(array $k, string $catatan): void
    {
        $log = $this->logBerjalan($k);

        if ($log !== null) {
            (new DisTahapLogModel($this->db))->update((int) $log['id_tahap_log'], ['catatan' => self::gabungCatatan($log['catatan'], $catatan)]);
        }
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array<string, mixed>|null
     */
    private function logBerjalan(array $k): ?array
    {
        $log = $this->db->table('dis_tahap_log')->where('id_kasus', (int) $k['id_kasus'])->where('jenis', 'tahap')
            ->where('tahap', (int) $k['tahap'])->where('selesai', null)->orderBy('id_tahap_log', 'DESC')->limit(1)->get()->getRowArray();

        return is_array($log) ? $log : null;
    }

    /**
     * CR-412: teks peringatan aktif saat tahap diselesaikan, untuk `dis_tahap_log.catatan` (null bila tanpa peringatan).
     *
     * @param list<array{kolom: string, pesan: string}> $peringatan
     */
    public static function catatanPeringatan(array $peringatan): ?string
    {
        if ($peringatan === []) {
            return null;
        }

        return 'Diselesaikan dengan peringatan: ' . implode(' ', array_map(static fn (array $p): string => rtrim($p['pesan'], '.') . '.', $peringatan));
    }

    /** Gabung catatan lama + baru dengan " · ", dipotong ke batas kolom VARCHAR(500) (akhiran "…"). */
    private static function gabungCatatan(mixed $lama, string $baru): string
    {
        $teks = trim((is_string($lama) && trim($lama) !== '' ? trim($lama) . ' · ' : '') . $baru);

        return mb_strlen($teks) > self::MAKS_CATATAN_LOG ? mb_substr($teks, 0, self::MAKS_CATATAN_LOG - 1) . '…' : $teks;
    }

    private function kosongkanVerifikasi(int $id): void
    {
        $kosong = [
            'hasil'               => null,
            'kewenangan'          => null,
            'pola_perkiraan'      => null,
            'pola_lainnya_uraian' => null,
            'kode_alasan'         => null,
            'tujuan_pengalihan'   => null,
            'benturan'            => null,
            'benturan_pihak'      => null,
            'benturan_uraian'     => null,
            'benturan_tindak'     => null,
            'updated_at'          => self::sekarang(),
        ];
        $model = new DisVerifikasiModel($this->db);

        if ($this->db->table('dis_verifikasi')->where('id_kasus', $id)->countAllResults() === 0) {
            $model->insert(['id_kasus' => $id] + $kosong);

            return;
        }

        $model->update($id, $kosong);
    }

    /**
     * Kunci baris kasus lalu baca ulang (BPD-4). Kasus harus berjalan dan mode normal (`$wajibBerjalan`); `tahap` klien yang
     * berbeda → 409 `tahap_berubah`.
     *
     * @return array<string, mixed>
     */
    private function kunciKasus(int $id, ?int $tahapKlien, bool $wajibBerjalan = true): array
    {
        $this->kunci('dis_kasus', 'id_kasus', [$id]);
        $k = (array) $this->db->table('dis_kasus')->where('id_kasus', $id)->get()->getRowArray();

        // MAKE-516: kasus `mode = koreksi` tetap berjalan; isian/penyelesaiannya dialihkan ke `KoreksiKasus` oleh pemanggil.
        if ($wajibBerjalan && $k['keadaan'] !== 'berjalan') {
            throw KasusDisiplin::galatTahapBerubah();
        }

        if ($tahapKlien !== null && $tahapKlien !== (int) $k['tahap']) {
            throw KasusDisiplin::galatTahapBerubah();
        }

        return $k;
    }

    /**
     * `tahap` dari klien (1..9); wajib untuk `selesaikan`, opsional untuk `isian`.
     *
     * @param array<string, mixed> $in
     */
    private function tahapKlien(array $in, bool $wajib): ?int
    {
        $errors = [];
        $tahap  = self::bulatDari($in, 'tahap', 1, 9, null, 'Tahap tidak valid.', $errors);

        if (! $wajib && (! array_key_exists('tahap', $in) || $in['tahap'] === null || $in['tahap'] === '')) {
            return null;
        }

        if ($tahap === null) {
            throw ValidationException::forField('tahap', 'Tahap tidak valid.');
        }

        return $tahap;
    }
}
