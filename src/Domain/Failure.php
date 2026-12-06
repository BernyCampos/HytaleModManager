<?php

namespace HytaleTools\HytaleModManager\Domain;

use RuntimeException;

class Failure extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $context = [])
    {
        parent::__construct($reason);
    }
}
