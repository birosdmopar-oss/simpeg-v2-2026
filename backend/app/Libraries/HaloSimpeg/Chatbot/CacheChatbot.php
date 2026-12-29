<?php

declare(strict_types=1);

namespace App\Libraries\HaloSimpeg\Chatbot;

use Closure;
use Config\Services;

final class CacheChatbot
{
    public const KORPUS   = 'chatbot_korpus_v1';
    public const FEEDBACK = 'chatbot_rekap_feedback_v1';

    /**
     * @template T of array
     *
     * @param Closure(): T $muat
     *
     * @return T
     */
    public static function ingat(string $kunci, int $ttl, Closure $muat): array
    {
        $cache = Services::cacheService();
        // Pembaca yang mulai sebelum invalidasi hanya bisa mengisi versi lama.
        $versi = $cache->get($kunci);
        if ($versi === null) {
            $versi = bin2hex(random_bytes(12));
            $cache->set($kunci, $versi, $ttl);
        }

        $data = $cache->get($kunci . '_data');
        if (($data['versi'] ?? null) === $versi) {
            return $data['nilai'];
        }

        $nilai = $muat();
        $cache->set($kunci . '_data', ['versi' => $versi, 'nilai' => $nilai], $ttl);

        return $nilai;
    }

    public static function buang(string $kunci): void
    {
        Services::cacheService()->invalidate($kunci);
    }
}
