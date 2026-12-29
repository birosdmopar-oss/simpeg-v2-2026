<?php

declare(strict_types=1);

namespace App\Libraries\HaloSimpeg\Chatbot;

/**
 * TF-IDF + cosine chatbot Vanya — port apa adanya mesin legacy dev (`dev:libraries/Nlp_engine.php:7-96`, PRD Fase 8 §7.10.2
 * langkah 4–6, F8-34). Kelas murni tanpa DB.
 *
 * Semantik yang dipertahankan:
 * - tokenisasi `strtolower(trim())` (ASCII), buang selain `a-z0-9` dan spasi (tanpa /u: byte non-ASCII terbuang), pecah per
 *   spasi, `array_filter` tanpa callback (token kosong DAN token "0" terbuang);
 * - kesetaraan token = perbandingan longgar PHP dev (`in_array`/`==`): dua token string numerik ("01", "1", "1e1") sama bila
 *   nilainya sama; token lain dibandingkan sebagai string ({@see self::kunci()});
 * - dokumen = korpus + pesan sebagai dokumen ke-N; `idf = ln(N/df)`; `tf = kemunculan / jumlah token` (0 bila tanpa token);
 * - cosine = dot / (|pesan| × |dok|), 0 bila magnitudo 0; penjumlahan mengikuti urutan kosakata dev (urutan kemunculan
 *   pertama), sehingga hasil floating point identik dengan dev.
 * Struktur data: peta hash per dokumen (A9), bukan `in_array` O(kosakata).
 *
 * @phpstan-type Indeks array{dokumen: array<int, array<string, float>>, urutan: array<string, int>, idf: array<string, float>, idfPesan: array<string, float>}
 */
final class TfIdf
{
    /**
     * @param list<array{id_qna: int, teks: string}> $korpus urutan korpus (id menaik, seperti GROUP BY dev)
     *
     * @return list<array{id_qna: int, skor: float}> urutan sama dengan korpus
     */
    public static function skor(string $pesan, array $korpus): array
    {
        return self::skorIndeks($pesan, self::indeks($korpus));
    }

    /**
     * @param list<array{id_qna: int, teks: string}> $korpus
     *
     * @return Indeks
     */
    public static function indeks(array $korpus): array
    {
        $df      = [];
        $dokumen = [];

        foreach ($korpus as $q) {
            $tf = self::frekuensi($q['teks']);
            foreach ($tf as $k => $_) {
                $df[$k] = ($df[$k] ?? 0) + 1;
            }

            $dokumen[$q['id_qna']] = $tf;
        }

        $urutan = array_flip(array_keys($df));
        foreach ($dokumen as &$tf) {
            uksort($tf, static fn (string $a, string $b): int => $urutan[$a] <=> $urutan[$b]);
        }
        unset($tf);

        // Pesan selalu menjadi dokumen terakhir. Tiap istilah korpus hanya punya
        // dua kemungkinan IDF, bergantung pada kemunculannya di pesan tersebut.
        $nDok = count($dokumen) + 1;

        return [
            'dokumen'  => $dokumen,
            'urutan'   => $urutan,
            'idf'      => array_map(static fn (int $d): float => log($nDok / $d), $df),
            'idfPesan' => array_map(static fn (int $d): float => log($nDok / ($d + 1)), $df),
        ];
    }

    /** @return array<string, float> */
    private static function frekuensi(string $teks): array
    {
        $token    = self::token($teks);
        $jumlah   = count($token);
        $hitungan = array_count_values(array_map(self::kunci(...), $token));

        return array_map(static fn (int $n): float => $n / $jumlah, $hitungan);
    }

    /**
     * @param Indeks $indeks
     *
     * @return list<array{id_qna: int, skor: float}>
     */
    public static function skorIndeks(string $pesan, array $indeks): array
    {
        $vPesan = self::frekuensi($pesan);
        $urutan = $indeks['urutan'];
        // uksort stabil: token baru tetap di belakang sesuai urutan pesan.
        uksort($vPesan, static fn (string $a, string $b): int => ($urutan[$a] ?? PHP_INT_MAX) <=> ($urutan[$b] ?? PHP_INT_MAX));
        $idfBaru = log(count($indeks['dokumen']) + 1);
        foreach ($vPesan as $k => $tf) {
            $vPesan[$k] = $tf * ($indeks['idfPesan'][$k] ?? $idfBaru);
        }

        $magPesan = 0.0;

        foreach ($vPesan as $w) {
            $magPesan += pow($w, 2);
        }

        $hasil = [];

        foreach ($indeks['dokumen'] as $id => $vQ) {
            $dot  = 0.0;
            $magQ = 0.0;

            foreach ($vQ as $k => $tf) {
                if (isset($vPesan[$k])) {
                    $w = $tf * $indeks['idfPesan'][$k];
                    $dot += $vPesan[$k] * $w;
                } else {
                    $w = $tf * $indeks['idf'][$k];
                }
                $magQ += pow($w, 2);
            }

            $mag     = sqrt($magPesan) * sqrt($magQ);
            $hasil[] = ['id_qna' => $id, 'skor' => $mag > 0 ? $dot / $mag : 0.0];
        }

        return $hasil;
    }

    /**
     * Tokenisasi dev (`Nlp_engine::tokenize`).
     *
     * @return list<string>
     */
    public static function token(string $teks): array
    {
        $teks   = strtolower(trim($teks));
        $teks   = (string) preg_replace('/[^a-z0-9\s]/', '', $teks);
        $tokens = preg_split('/\s+/', $teks) ?: [];

        return array_values(array_filter($tokens));
    }

    /**
     * Kunci kesetaraan token setara `==` PHP dev untuk alfabet `[a-z0-9]`: string numerik (digit, atau digit dengan eksponen
     * `e`) dinormalisasi ke nilainya; selain itu string apa adanya (awalan `s:` agar tidak bertabrakan).
     *
     * BEDA YANG DIHARAPKAN (review CR W-5): `==` dev tidak transitif untuk bilangan ≥ 2^53, jadi tidak ada kunci hash yang
     * sempurna. Bilangan bulat digit-saja di jangkauan int64 dibandingkan sebagai int (sama dengan dev), tetapi pasangan
     * int-like vs bentuk eksponen ≥ 2^53 (mis. "9007199254740993" vs "9007199254740993e0", sama menurut `==` dev karena
     * dibandingkan sebagai float) mendapat kunci berbeda di sini. Kasus ini tidak realistis untuk pertanyaan kepegawaian dan
     * dikecualikan dari test pembanding.
     */
    public static function kunci(string $token): string
    {
        if (! is_numeric($token)) {
            return 's:' . $token;
        }

        if (ctype_digit($token)) {
            $int = ltrim($token, '0');
            $int = $int === '' ? '0' : $int;

            // Bilangan bulat di luar int64 dibandingkan PHP sebagai float.
            if (strlen($int) < 19 || (strlen($int) === 19 && strcmp($int, (string) PHP_INT_MAX) <= 0)) {
                return 'n:' . $int;
            }
        }

        $f = (float) $token;

        if (is_finite($f) && floor($f) === $f && abs($f) < 9.007199254740992E15) {
            return 'n:' . (string) (int) $f;
        }

        return 'f:' . var_export($f, true);
    }
}
