<?php

namespace App\Exceptions;

class ProviderFailure extends \RuntimeException
{
    public function __construct(public readonly bool $retryable = true)
    {
        parent::__construct('Provider request failed.');
    }
}
