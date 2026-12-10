<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\Data;

final readonly class TimedValue
{
    public function __construct(
        public string $time,

        public float $value,
    ) {}
}
