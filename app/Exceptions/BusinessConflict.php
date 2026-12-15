<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class BusinessConflict extends HttpException
{
    public function __construct(string $message)
    {
        parent::__construct(409, $message);
    }
}
