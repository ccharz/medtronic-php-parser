<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\Data;

final readonly class TargetBloodGlucose
{
    public function __construct(
        public int $hour,

        public int $minute,

        public int $low,

        public int $high,
    ) {}
}
