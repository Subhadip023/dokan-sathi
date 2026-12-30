<?php

namespace App\Services\MyMoney;

use RuntimeException;

class MyMoneyException extends RuntimeException
{
    /** @param  bool  $stop  whether sending the other entries would fail too */
    public function __construct(string $message, public readonly bool $stop)
    {
        parent::__construct($message);
    }
}
