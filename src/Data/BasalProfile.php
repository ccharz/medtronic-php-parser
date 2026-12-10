<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\Data;

final readonly class BasalProfile
{
    public function __construct(
        public string $name,

        /** @var BasalProfileValue[] */
        public array $values,
    ) {}
}
