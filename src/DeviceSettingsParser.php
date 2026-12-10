<?php

declare(strict_types=1);

namespace Ccharz\MedtronicParser;

use DateTimeInterface;
use Ccharz\MedtronicParser\Data\DeviceSettings;
use Ccharz\MedtronicParser\DeviceSettingsProfiles\DeviceSettingsProfileDeV1;
use Ccharz\MedtronicParser\DeviceSettingsProfiles\DeviceSettingsProfileDeV2;
use DateTimeZone;
use Smalot\PdfParser\Parser;
use UnexpectedValueException;

class DeviceSettingsParser
{
    public function __construct(
        protected readonly string $filepath,
        protected readonly string $timezone
    ) {}

    public function parse(): DeviceSettings
    {
        $parser = new Parser;
        $pdf = $parser->parseFile($this->filepath);
        $pages = $pdf->getPages();
        $deviceSettingsProfile = null;
        $deviceSettings = new DeviceSettings;
        $timezone = new DateTimeZone($this->timezone);

        foreach ($pages as $page) {
            $page_content = $page->getDataTm();
            $is_device_settings_page = false;

            if (! isset($deviceSettingsProfile)) {
                foreach ([
                    DeviceSettingsProfileDeV2::class,
                    DeviceSettingsProfileDeV1::class,
                ] as $deviceSettingsProfileVersion) {
                    if ($deviceSettingsProfileVersion::detect($page_content)) {
                        $deviceSettingsProfile = new $deviceSettingsProfileVersion(
                            $deviceSettings,
                            $timezone
                        );
                        $is_device_settings_page = true;
                        break;
                    }
                }
            } elseif ($deviceSettingsProfile::detect($page_content)) {
                $is_device_settings_page = true;
            }

            if (! $is_device_settings_page || ! $deviceSettingsProfile) {
                continue;
            }

            $deviceSettingsProfile->parsePage($page_content);

        }

        if ($deviceSettings->device_settings_profile === null) {
            throw new UnexpectedValueException('PDF Version / Locale not detected');
        }

        $this->assertComplete($deviceSettings);

        return $deviceSettings;
    }

    /**
     * @throws UnexpectedValueException when a required section was not found in the report
     */
    private function assertComplete(DeviceSettings $deviceSettings): void
    {
        $missing = array_keys(array_filter([
            'creation date' => !$deviceSettings->date instanceof DateTimeInterface,
            'basal profiles' => $deviceSettings->basal_profiles === [],
            'correction factors' => $deviceSettings->correction_factors === [],
            'carb factors' => $deviceSettings->carb_factors === [],
            'target blood glucose' => $deviceSettings->target_blood_glucose === [],
            'active insulin time' => $deviceSettings->insulin_action_in_minutes === null,
        ]));

        if ($missing !== []) {
            throw new UnexpectedValueException('Missing '.implode(', ', $missing).' in device settings report');
        }
    }
}
