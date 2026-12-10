<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser\DeviceSettingsProfiles;

use Ccharz\MedtronicParser\Data\BasalProfile;
use Ccharz\MedtronicParser\Data\BasalProfileValue;
use Ccharz\MedtronicParser\Data\CarbFactor;
use Ccharz\MedtronicParser\Data\CorrectionFactor;
use Ccharz\MedtronicParser\Data\TargetBloodGlucose;

final class DeviceSettingsProfileDeV2 extends DeviceSettingsProfile
{
    public static function identifier(): string
    {
        return 'de:v2';
    }

    /**
     * @param  array<int,array{
     *     array<int,mixed>,
     *     string
     * }>  $pdf_page_content
     */
    public static function detect(array $pdf_page_content): bool
    {
        return strpos($pdf_page_content[0][1] ?? '', 'Geräteeinstellungen ') === 0;
    }

    private function parseBasalProfile(string $name, int $index): BasalProfile
    {
        $cols = 2;
        $values = [];
        for ($row = 0; $row < 30; $row++) {
            $row_content = [];

            for ($col = 0; $col < $cols; $col++) {
                $table_index = $index + ($row * $cols) + $col;

                $row_content[] = $this->getPageText($table_index);
            }

            if ($row_content[0] === 'Zeit' && $row_content[1] === 'I.E./h') {
                break;
            }

            if ($row_content[0] === '--' && $row_content[1] === '--') {
                break;
            }

            $time = $this->parseTime($row_content[0]);
            $value = $this->parseFloat($row_content[1]);

            $values[] = new BasalProfileValue($time[0], $time[1], $value);
        }

        return new BasalProfile($name, $values);
    }

    /**
     * @param  array<int, array{array<int, mixed>, string}>  $pdf_page_content
     */
    public function parsePage(array $pdf_page_content): void
    {
        $this->pdf_page_content = $pdf_page_content;

        $basal_profiles = [];

        foreach ($this->pdf_page_content as $index => [, $text]) {
            $text = trim($text);

            if (strpos($text, 'Generiert: ') === 0) {
                $this->deviceSettings->date ??= $this->getDate(substr($text, 11));

                continue;
            }

            $segment = $this->getSegmentIdentifier($index);

            if (str_starts_with($segment, 'Geräteeinstellungen (1 von 2)')) {
                $basal_profiles = [
                    'Basal 1',
                    'Basal 2',
                    'Basal 3',
                ];

                continue;
            }

            if (str_starts_with($segment, 'Geräteeinstellungen (2 von 2)')) {
                $basal_profiles = [
                    'Basal 4',
                    'Basal 5',
                    'Arbeitstag',
                    'Urlaubstag',
                    'Krankheitstag',
                ];

                continue;
            }

            if (str_starts_with($segment, 'SmartGuard;SmartGuard;')) {
                $this->deviceSettings->smartguard_enabled = $this->parseBool($this->getPageText($index + 2));
                $this->deviceSettings->smartguard_target = $this->parseBloodGlucose($this->getPageText($index + 4));
                $this->deviceSettings->smartguard_autocorrection_enabled = $this->parseBool($this->getPageText($index + 6));

                continue;
            }

            if (str_starts_with($segment, 'Wirkdauer aktiv. Insul.;(h:mm);')) {
                $time = $this->parseTime($this->getPageText($index + 2));

                $this->deviceSettings->insulin_action_in_minutes = ($time[0] * 60) + $time[1];

                continue;
            }

            if (str_starts_with($segment, 'Kohlenhydratfaktor;(g/I.E.);Zeit')) {
                $this->deviceSettings->carb_factors = $this->parseTable($index + 4, 8, 2, function (array $cols): CarbFactor|false {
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
                $this->deviceSettings->correction_factors = $this->parseTable($index + 2, 8, 2, function (array $cols): CorrectionFactor|false {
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
                $this->deviceSettings->target_blood_glucose = $this->parseTable($index + 3, 8, 3, function (array $cols): TargetBloodGlucose|false {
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
            if (str_starts_with($segment, 'Zeit;I.E./h;')) {
                $this->deviceSettings->basal_profiles[] = $this->parseBasalProfile(array_shift($basal_profiles) ?? '', $index + 2);

                continue;
            }
        }
    }
}
