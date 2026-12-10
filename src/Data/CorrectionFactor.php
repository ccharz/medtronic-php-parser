<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\Data;

final readonly class CorrectionFactor
{
    public function __construct(
        public int $hour,

        public int $minute,

        public int $value,
    ) {}
}
