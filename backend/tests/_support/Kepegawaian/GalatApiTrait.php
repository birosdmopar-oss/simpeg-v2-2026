<?php

declare(strict_types=1);

namespace Tests\Support\Kepegawaian;

use App\Exceptions\ApiException;

/**
 * Pemeriksa galat ApiException (status HTTP, `code` mesin envelope, kunci `errors`) — CR-228.
 */
trait GalatApiTrait
{
    /**
     * @param list<string> $errors kunci `errors` yang wajib ada
     */
    protected function assertGalatApi(int $status, ?string $kode, array $errors, callable $panggil): ApiException
    {
        try {
            $panggil();
        } catch (ApiException $e) {
            $this->assertSame($status, $e->getStatusCode(), $e->getMessage());
            $this->assertSame($kode, $e->getKode(), 'code');

            foreach ($errors as $k) {
                $this->assertArrayHasKey($k, $e->getErrors() ?? [], "errors.{$k}");
            }

            return $e;
        }

        $this->fail("Seharusnya {$status} {$kode}");
    }
}
