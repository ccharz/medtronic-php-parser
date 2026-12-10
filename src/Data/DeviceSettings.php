<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\Data;

use DateTimeInterface;

class DeviceSettings
{
    public function __construct(
        public ?string $device_settings_profile = null,

        public ?DateTimeInterface $date = null,

        public ?bool $smartguard_enabled = null,

        public ?bool $smartguard_autocorrection_enabled = null,

        public ?float $smartguard_target = null,

        public ?int $insulin_action_in_minutes = null,

        /** @var BasalProfile[] */
        public array $basal_profiles = [],

        /** @var CorrectionFactor[] */
        public array $correction_factors = [],

        /** @var CarbFactor[] */
        public array $carb_factors = [],

        /** @var TargetBloodGlucose[] */
        public array $target_blood_glucose = [],

        public string $version = '1.0.0',
    ) {}
}
