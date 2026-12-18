<?php

declare(strict_types=1);

namespace Tests\Database\Optimasi;

use App\Libraries\Kepegawaian\Kalkulasi\TanggalBisnis;
use App\Libraries\Presensi\Laporan\DataRekapBulan;
use Tests\Support\DatabaseTestCase;

/**
 * CR-318 — paritas rewrite sargable konket `absen_ijin`: `DATE(date_start) <= akhir AND DATE(date_end) >= awal` (lama) ≡
 * `date_start < hariBerikut(akhir) AND date_end >= awal` (baru) untuk kolom DATETIME, termasuk detik pertama/terakhir hari,
 * pergantian bulan/tahun, dan baris yang menjangkau seluruh periode. Predikat yang sama dipakai SumberHarianTukin (2×),
 * DataRekapBulan, LaporanTukinService, UangMakanSlipPresensi; di sini diuji lewat {@see DataRekapBulan::muat()}.
 *
 * @internal
 */
final class RentangKonketSargableTest extends DatabaseTestCase
{
    private const NIP = '199901012026011001';

    public function testPredikatBaruSamaDenganDateLama(): void
    {
        $this->db->table('pegawai')->insert(['nip' => self::NIP, 'nama' => 'Konket Uji', 'tgl_lahir' => '1999-01-01', 'status' => 1]);

        foreach ([
            ['2026-10-31 23:59:59', '2026-10-31 23:59:59'],
            ['2026-10-31 08:00:00', '2026-11-01 00:00:00'],
            ['2026-11-01 00:00:00', '2026-11-01 00:00:00'],
            ['2026-11-15 07:30:00', '2026-11-15 16:00:00'],
            ['2026-11-30 23:59:59', '2026-12-01 08:00:00'],
            ['2026-12-01 00:00:00', '2026-12-01 16:00:00'],
            ['2026-10-01 07:30:00', '2027-01-31 16:00:00'],
            ['2026-12-31 23:59:59', '2027-01-01 00:00:00'],
        ] as [$mulai, $akhir]) {
            $this->db->table('absen_ijin')->insert(['nip' => self::NIP, 'date_start' => $mulai, 'date_end' => $akhir, 'kategori' => 1, 'alasan' => 'Uji', 'status' => 'V']);
        }

        foreach ([['2026-11-01', '2026-11-30'], ['2026-11-30', '2026-11-30'], ['2026-12-01', '2026-12-31'], ['2027-01-01', '2027-01-31'], ['2026-10-31', '2026-10-31']] as [$awal, $akhir]) {
            $lama = array_map(
                static fn (array $r): string => $r['date_start'] . '|' . $r['date_end'],
                $this->db->table('absen_ijin')->select('date_start, date_end')->where('nip', self::NIP)->where('status', 'V')
                    ->where('DATE(date_start) <=', $akhir)->where('DATE(date_end) >=', $awal)
                    ->orderBy('date_start', 'ASC')->orderBy('id', 'ASC')->get()->getResultArray(),
            );
            $baru = array_map(
                static fn (array $k): string => $k['mulai'] . '|' . $k['akhir'],
                DataRekapBulan::muat($this->db, [self::NIP], $awal, $akhir)['konket'][self::NIP] ?? [],
            );

            $this->assertNotSame([], $lama, "{$awal}..{$akhir}: fixture tidak kosong");
            $this->assertSame($lama, $baru, "{$awal}..{$akhir}");
        }
    }

    public function testHariBerikut(): void
    {
        $this->assertSame(
            ['2026-11-02', '2026-12-01', '2027-01-01', '2028-02-29', '2028-03-01', '2027-03-01'],
            array_map(TanggalBisnis::hariBerikut(...), ['2026-11-01', '2026-11-30', '2026-12-31', '2028-02-28', '2028-02-29', '2027-02-28']),
        );
    }
}
