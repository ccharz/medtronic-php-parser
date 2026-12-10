<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\Data;

final readonly class BasalProfileValue
{
    public function __construct(
        public int $hour,

        public int $minute,

        public float $value,
    ) {}
}
