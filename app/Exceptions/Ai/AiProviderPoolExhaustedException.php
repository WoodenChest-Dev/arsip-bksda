<?php

namespace App\Exceptions\Ai;

use RuntimeException;

class AiProviderPoolExhaustedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Tidak ada kredensial AI aktif yang dapat digunakan.');
    }
}
