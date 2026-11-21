<?php

namespace App\Services\Knowledge\Contracts;

use App\Exceptions\ApiException;

interface Embedder
{
    /** Model name recorded on documents; vectors are only comparable with the same model and dimensions. */
    public function model(): string;

    public function dimensions(): int;

    /**
     * @param  list<string>  $texts
     * @param  int  $waitMs  how long to wait for a free model slot
     * @param  int  $timeout  seconds for the HTTP call
     * @return list<list<float>> one vector per text, in order
     *
     * @throws ApiException when the service is unavailable, busy, slow, or answers invalid vectors
     */
    public function embed(array $texts, int $waitMs, int $timeout): array;
}
