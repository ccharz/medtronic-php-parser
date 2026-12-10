<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\DeviceSettingsProfiles;

use Ccharz\MedtronicParser\Data\CarbFactor;
use Ccharz\MedtronicParser\Data\CorrectionFactor;
use Ccharz\MedtronicParser\Data\TargetBloodGlucose;

final class DeviceSettingsProfileDeV1 extends DeviceSettingsProfile
{
    public static function identifier(): string
    {
        return 'de:v1';
    }

    /**
     * @param  array<int, array{array<int, mixed>, string}>  $pdf_page_content
     */
    public static function detect(array $pdf_page_content): bool
    {
        return strpos($pdf_page_content[5][1] ?? '', 'Geräteeinstellungen ') === 0;
    }

    /**
     * @param  array<int, array{array<int, mixed>, string}>  $pdf_page_content
     */
    public function parsePage(array $pdf_page_content): void
    {
        $this->pdf_page_content = array_reverse($pdf_page_content);

        $basal_profiles = $this->basalProfileNames();

        foreach ($this->pdf_page_content as $index => [, $text]) {
            $text = trim($text);

            $segment = $this->getSegmentIdentifier($index);

            if (str_starts_with($segment, 'Geräteeinstellungen (1 von 2);')) {
                $this->deviceSettings->date = $this->getDate($this->getPageText($index - 1));

                continue;
            }

            if (str_starts_with($segment, 'SmartGuard;SmartGuard;')) {
                $this->deviceSettings->smartguard_enabled = $this->parseBool($this->getPageText($index + 2));
                $this->deviceSettings->smartguard_target = $this->parseBloodGlucose($this->getPageText($index + 4));
                $this->deviceSettings->smartguard_autocorrection_enabled = $this->parseBool($this->getPageText($index + 6));

                continue;
            }

            if (str_starts_with($segment, 'Wirkdauer aktiv. Insul.;')) {
                $time = $this->parseTime($this->getPageText($index + 1));

                $this->deviceSettings->insulin_action_in_minutes = ($time[0] * 60) + $time[1];

                continue;
            }

            if (str_starts_with($segment, 'Korrekturfaktor;Zeit;Verhältnis')) {
                $this->deviceSettings->carb_factors = $this->parseTable($index + 3, 8, 3, function (array $cols): CarbFactor|false {
                    if ($cols[0] === 'Zeit') {
                        return false;
                    }

                    $time = $this->parseTime($cols[0]);
                    $value = $this->parseFloat($cols[1]);

                    return new CarbFactor($time[0], $time[1], $value);
                });

                continue;
            }

            if (str_starts_with($segment, 'Zeit;K-Faktor;')) {
                $this->deviceSettings->correction_factors = $this->parseTable($index + 2, 8, 3, function (array $cols): CorrectionFactor|false {
                    if ($cols[0] === 'Zeit') {
                        return false;
                    }

                    $time = $this->parseTime($cols[0]);
                    $value = $this->parseInteger($cols[1]);

                    return new CorrectionFactor($time[0], $time[1], $value);
                });

                continue;
            }

            if (str_starts_with($segment, 'Zeit;Niedr.;Hoch')) {
                $this->deviceSettings->target_blood_glucose = $this->parseTable($index + 3, 8, 4, function (array $cols): TargetBloodGlucose|false {
                    if ($cols[0] === 'Voreingestellter Bolus') {
                        return false;
                    }

                    $time = $this->parseTime($cols[0]);
                    $low = $this->parseInteger($cols[1]);
                    $high = $this->parseInteger($cols[2]);

                    return new TargetBloodGlucose($time[0], $time[1], $low, $high);
                });

                continue;
            }

            /** Basal Profiles */
            if (str_starts_with($segment, 'Zeit;I.E./h;<>')) {
                $this->deviceSettings->basal_profiles[] = $this->parseBasalProfile(array_shift($basal_profiles) ?? '', $index + 3, 3);

                continue;
            }
        }
    }
}
